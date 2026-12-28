<?php

namespace App\Domains\ServiceRequests;

use App\Domains\Articles\Media\ImageCleaner;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\Customer;
use App\Domains\Locations\Locations;
use App\Domains\Logboek\AppLog;
use App\Domains\Mail\MailAccount;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderPhotos;
use App\Domains\WorkOrders\WorkOrderRefused;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Meldingen (ADR 0100), as in the old app (`uitvoering/service-requests.js`): a customer reports in the portal, with
 * up to six photos; staff answer, set the status or make a work order of it (the photos go along as photos "voor").
 * The company gets a mail on a new melding, the customer when staff answer.
 */
final class ServiceRequests
{
    public const int MAX_PHOTOS = 6;

    private const string PREFIX = 'M-';

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly WorkOrderBook $workOrders,
        private readonly WorkOrderPhotos $workOrderPhotos,
        private readonly InvoiceSettings $invoiceSettings,
        private readonly MailAccount $mail,
    ) {}

    /**
     * A new melding of a customer.
     *
     * @param  array{kind: string, urgent: bool, subject: string, description: string, address: string, phone: string, email: string, preferred: string, installation_id: string|null}  $input
     *
     * @throws ServiceRequestRefused
     */
    public function create(Customer $customer, User $account, array $input): ServiceRequest
    {
        $installationId = $input['installation_id'];
        if ($installationId !== null && ! WorkOrder::query()->whereKey($installationId)->where('customer_id', $customer->id)->whereNull('deleted_at')->exists()) {
            throw ServiceRequestRefused::because('invalid_installation');
        }
        $request = DB::transaction(function () use ($customer, $account, $input, $installationId): ServiceRequest {
            $request = new ServiceRequest;
            $request->forceFill([
                'number' => $this->nextNumber(CarbonImmutable::now('Europe/Amsterdam')->year),
                'customer_id' => $customer->id,
                'customer_name' => mb_substr($customer->name, 0, 200),
                'kind' => $input['kind'],
                'urgent' => $input['kind'] !== 'overig' && $input['urgent'],
                'subject' => $input['subject'],
                'description' => $input['description'],
                'address' => $input['address'],
                'phone' => $input['phone'],
                'email' => $input['email'] !== '' ? $input['email'] : mb_substr($account->email, 0, 200),
                'preferred' => $input['preferred'],
                'installation_id' => $installationId,
                'status' => 'nieuw',
            ])->save();

            return $request;
        });
        $this->notifyNew($request);
        ServiceRequestCreated::dispatch($request->id, $request->number, $request->subject, $request->urgent);

        return $request;
    }

    /**
     * Adds a photo to a running melding of this customer.
     *
     * @throws ServiceRequestRefused
     */
    public function addPhoto(ServiceRequest $request, string $bytes, ?string $thumbBytes): ServiceRequestPhoto
    {
        $image = ImageCleaner::clean($bytes);
        if ($image === null) {
            throw ServiceRequestRefused::because('invalid_photo');
        }
        $thumb = $thumbBytes !== null && strlen($thumbBytes) <= WorkOrderPhotos::MAX_THUMB_BYTES ? ImageCleaner::clean($thumbBytes) : null;
        if ($thumb === null || $thumb['width'] > WorkOrderPhotos::MAX_THUMB_SIDE || $thumb['height'] > WorkOrderPhotos::MAX_THUMB_SIDE) {
            throw ServiceRequestRefused::because('invalid_thumb');
        }

        return DB::transaction(function () use ($request, $image, $thumb): ServiceRequestPhoto {
            // The lock makes the status and the limit hold for two uploads at the same time.
            $locked = ServiceRequest::query()->select(['id', 'status'])->whereKey($request->id)->lockForUpdate()->first();
            if ($locked === null || ! $locked->isOpen()) {
                throw ServiceRequestRefused::because('closed');
            }
            if (ServiceRequestPhoto::query()->where('request_id', $request->id)->count() >= self::MAX_PHOTOS) {
                throw ServiceRequestRefused::because('too_many_photos');
            }
            $photo = new ServiceRequestPhoto;
            $photo->forceFill([
                'request_id' => $request->id,
                'mime' => $image['mime'],
                'width' => $image['width'],
                'height' => $image['height'],
                'size_bytes' => strlen($image['bytes']),
                'image' => Crypt::encryptString($image['bytes']),
                'thumb' => Crypt::encryptString($thumb['bytes']),
            ])->save();
            ServiceRequest::query()->whereKey($request->id)->update(['updated_at' => now()]);

            return $photo;
        });
    }

    /**
     * @throws ServiceRequestRefused
     */
    public function removePhoto(ServiceRequest $request, string $photoId): void
    {
        if (! $request->isOpen()) {
            throw ServiceRequestRefused::because('closed');
        }
        if (ServiceRequestPhoto::query()->where('request_id', $request->id)->whereKey($photoId)->delete() === 0) {
            throw ServiceRequestRefused::because('photo_not_found');
        }
    }

    /**
     * The picture or thumbnail of a photo of this melding, decrypted; null when it is not there.
     *
     * @return array{bytes: string, mime: string}|null
     */
    public function photoFile(ServiceRequest $request, string $photoId, bool $thumb): ?array
    {
        $photo = ServiceRequestPhoto::query()->where('request_id', $request->id)->whereKey($photoId)->first(['id', 'mime', $thumb ? 'thumb' : 'image']);
        if ($photo === null) {
            return null;
        }
        $bytes = Crypt::decryptString($thumb ? $photo->thumb : $photo->image);
        $info = @getimagesizefromstring($bytes);

        return ['bytes' => $bytes, 'mime' => $info !== false ? $info['mime'] : $photo->mime];
    }

    /**
     * The customer withdraws a running melding.
     *
     * @throws ServiceRequestRefused
     */
    public function withdraw(ServiceRequest $request): ServiceRequest
    {
        $changed = ServiceRequest::query()->whereKey($request->id)->whereIn('status', ServiceRequest::OPEN)->update(['status' => 'ingetrokken', 'updated_at' => now()]);
        if ($changed === 0) {
            throw ServiceRequestRefused::because('closed');
        }

        return $this->fresh($request->id);
    }

    /**
     * Staff: status, answer to the customer and internal note. A changed answer is mailed to the customer.
     *
     * @param  array{status?: string, reply?: string, note?: string}  $input
     *
     * @throws ServiceRequestRefused
     */
    public function update(ServiceRequest $request, array $input, User $actor): ServiceRequest
    {
        // Under a row lock, like toWorkOrder(): a work order made meanwhile is seen before the status is written.
        [$locked, $oldReply] = DB::transaction(function () use ($request, $input, $actor): array {
            $locked = ServiceRequest::query()->select(ServiceRequest::COLUMNS)->whereKey($request->id)->lockForUpdate()->first();
            if ($locked === null) {
                throw ServiceRequestRefused::because('not_found');
            }
            $status = $input['status'] ?? $locked->status;
            if ($status !== $locked->status && $locked->work_order_id !== null && in_array($status, ServiceRequest::OPEN, true)) {
                throw ServiceRequestRefused::because('has_work_order');
            }
            $oldReply = $locked->reply;
            $locked->forceFill([
                'status' => $status,
                'reply' => $input['reply'] ?? $locked->reply,
                'note' => $input['note'] ?? $locked->note,
                'handled_by' => $actor->id,
                'handled_by_name' => mb_substr($actor->name, 0, 200),
            ])->save();

            return [$locked, $oldReply];
        });
        if ($locked->reply !== '' && $locked->reply !== $oldReply) {
            $this->notifyReply($locked);
        }

        return $this->fresh($locked->id);
    }

    /**
     * Makes a work order of a melding: customer, description and (for a melding about an installation) its design and
     * zones go along; the photos of the customer become photos "voor".
     *
     * @return array{request: ServiceRequest, work_order_id: string, photos_copied: int}
     *
     * @throws ServiceRequestRefused
     * @throws WorkOrderRefused
     */
    public function toWorkOrder(ServiceRequest $request, ?string $assigneeId, User $actor): array
    {
        return DB::transaction(function () use ($request, $assigneeId, $actor): array {
            $locked = ServiceRequest::query()->select(ServiceRequest::COLUMNS)->whereKey($request->id)->lockForUpdate()->first();
            if ($locked === null) {
                throw ServiceRequestRefused::because('not_found');
            }
            if ($locked->work_order_id !== null) {
                throw ServiceRequestRefused::because('has_work_order');
            }
            if (in_array($locked->status, ['ingetrokken', 'afgewezen'], true)) {
                throw ServiceRequestRefused::because('withdrawn');
            }
            $installation = $locked->installation_id !== null
                ? WorkOrder::query()->select(['id', 'number', 'title', 'customer', 'data'])->whereKey($locked->installation_id)->whereNull('deleted_at')->first()
                : null;
            $kind = ServiceRequest::KINDS[$locked->kind] ?? 'Melding';
            $steps = $locked->kind === 'onderhoud'
                ? [['phase' => 'uitvoering', 'title' => 'Onderhoud uitvoeren (controle sproeiers, zones en besturing)', 'hours' => 1.5]]
                : [['phase' => 'uitvoering', 'title' => 'Storing opsporen en verhelpen', 'details' => $locked->subject, 'hours' => 1]];
            $steps[] = ['phase' => 'oplevering', 'title' => 'Installatie testen en de klant informeren', 'hours' => 0.5];
            $lines = ['Melding '.$locked->number.' ('.$kind.($locked->urgent ? ', spoed' : '').'): '.$locked->subject, '', $locked->description];
            if ($locked->preferred !== '') {
                array_push($lines, '', 'Voorkeur van de klant: '.$locked->preferred);
            }
            $data = ['steps' => $steps, 'materials' => []];
            $known = [];
            if ($installation !== null) {
                array_push($lines, '', 'Installatie: werkorder '.$installation->number.' ('.$installation->title.').');
                $data = [...$installation->data, 'steps' => $steps, 'materials' => [], 'other_costs' => [], 'posts' => [], 'travel' => null, 'workshop_hours' => null, 'crew_days' => [], 'report' => []];
                $known = $installation->customer;
            }
            $input = [
                'title' => mb_substr($kind.': '.$locked->subject, 0, 200),
                'customer' => [
                    'name' => $locked->customer_name !== '' ? $locked->customer_name : ($known['name'] ?? ''),
                    'address' => $locked->address !== '' ? $locked->address : ($known['address'] ?? ''),
                    'email' => $locked->email,
                    'phone' => $locked->phone,
                ],
                'customer_id' => $locked->customer_id,
                'instructions' => implode("\n", $lines),
                'data' => $data,
            ];
            if ($assigneeId !== null) {
                $input['assignee_id'] = $assigneeId;
            }
            $workOrder = $this->workOrders->standalone($input, $actor);
            $locked->forceFill([
                'status' => 'ingepland', 'work_order_id' => $workOrder->id,
                'handled_by' => $actor->id, 'handled_by_name' => mb_substr($actor->name, 0, 200),
            ])->save();

            $copied = 0;
            foreach (ServiceRequestPhoto::query()->where('request_id', $locked->id)->orderBy('created_at')->orderBy('id')->pluck('id') as $photoId) {
                $image = is_string($photoId) ? $this->photoFile($locked, $photoId, false) : null;
                $thumb = is_string($photoId) ? $this->photoFile($locked, $photoId, true) : null;
                if ($image === null || $thumb === null) {
                    continue;
                }
                try {
                    $this->workOrderPhotos->add($workOrder, $image['bytes'], $thumb['bytes'], [
                        'kind' => 'voor', 'caption' => 'Foto van de klant (melding '.$locked->number.')', 'customer_visible' => true,
                    ], $actor);
                    $copied++;
                } catch (WorkOrderRefused) {
                    // An old photo with a thumbnail that is too big: the melding keeps it, the work order goes on without.
                }
            }

            return ['request' => $this->fresh($locked->id), 'work_order_id' => $workOrder->id, 'photos_copied' => $copied];
        });
    }

    public function fresh(string $id): ServiceRequest
    {
        return ServiceRequest::query()->select(ServiceRequest::COLUMNS)->whereKey($id)->firstOrFail();
    }

    /**
     * A melding for the API. `note` only for staff; photos as a list of ids with their size.
     *
     * @return array<string, mixed>
     */
    public static function describe(ServiceRequest $request, bool $staff): array
    {
        $photos = ServiceRequestPhoto::query()->select(ServiceRequestPhoto::DESCRIPTION)->where('request_id', $request->id)->orderBy('created_at')->orderBy('id')->get()
            ->map(static fn (ServiceRequestPhoto $photo): array => [
                'id' => $photo->id, 'mime' => $photo->mime, 'width' => $photo->width, 'height' => $photo->height,
                'size_bytes' => $photo->size_bytes, 'created_at' => $photo->created_at?->toIso8601String(),
            ])->all();
        $item = [
            ...self::summary($request),
            'description' => $request->description,
            'address' => $request->address,
            'phone' => $request->phone,
            'email' => $request->email,
            'preferred' => $request->preferred,
            'installation_id' => $request->installation_id,
            'reply' => $request->reply,
            'handled_by_name' => $request->handled_by_name,
            'photos' => array_values($photos),
            'open' => $request->isOpen(),
            'location' => Locations::keyOf($request->address),
        ];
        if ($staff) {
            $item['note'] = $request->note;
        }

        return $item;
    }

    /**
     * @return array{id: string, number: string, customer_id: string|null, customer_name: string, kind: string, kind_label: string, urgent: bool, subject: string, status: string, status_label: string, work_order_id: string|null, created_at: string|null, updated_at: string|null}
     */
    public static function summary(ServiceRequest $request): array
    {
        return [
            'id' => $request->id,
            'number' => $request->number,
            'customer_id' => $request->customer_id,
            'customer_name' => $request->customer_name,
            'kind' => $request->kind,
            'kind_label' => ServiceRequest::KINDS[$request->kind] ?? $request->kind,
            'urgent' => $request->urgent,
            'subject' => $request->subject,
            'status' => $request->status,
            'status_label' => ServiceRequest::STATUSES[$request->status] ?? $request->status,
            'work_order_id' => $request->work_order_id,
            'created_at' => $request->created_at?->toIso8601String(),
            'updated_at' => $request->updated_at?->toIso8601String(),
        ];
    }

    /** Next number of the year (`M-<year>-0001`); a number never comes back. */
    private function nextNumber(int $year): string
    {
        $head = self::PREFIX.$year.'-';
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['service-requests:'.$this->tenancy->id().':'.$head]);
        $max = 0;
        foreach (ServiceRequest::query()->where('number', 'like', $head.'%')->pluck('number') as $number) {
            $rest = is_string($number) ? substr($number, strlen($head)) : '';
            if (preg_match('/^\d+$/', $rest) === 1) {
                $max = max($max, (int) $rest);
            }
        }

        return $head.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    private function notifyNew(ServiceRequest $request): void
    {
        $to = $this->invoiceSettings->profile()['email'];
        $kind = mb_strtolower(ServiceRequest::KINDS[$request->kind] ?? $request->kind);
        $details = array_filter([$request->address !== '' ? 'Adres: '.$request->address : '', $request->phone !== '' ? 'Telefoon: '.$request->phone : '']);
        $this->send($to, ($request->urgent ? 'SPOED: ' : '').'Melding '.$request->number.': '.$request->subject, [
            'Nieuwe melding '.$request->number.' van '.($request->customer_name !== '' ? $request->customer_name : 'een klant').($request->urgent ? ' (spoed)' : '').': '.$kind.'.',
            'Onderwerp: '.$request->subject,
            $request->description,
            implode("\n", $details),
            'Bekijk en behandel de melding in de module Meldingen.',
        ]);
    }

    private function notifyReply(ServiceRequest $request): void
    {
        $this->send($request->email, 'Reactie op uw melding '.$request->number, [
            'Er is gereageerd op uw melding '.$request->number.' ('.$request->subject.'). Status: '.(ServiceRequest::STATUSES[$request->status] ?? $request->status).'.',
            $request->reply,
            'U vindt de melding ook in uw klantportaal.',
        ]);
    }

    /**
     * Mails via the queue; without a mail account or a valid address nothing is sent (the melding stays).
     *
     * @param  list<string>  $paragraphs
     */
    private function send(string $to, string $subject, array $paragraphs): void
    {
        if ($this->mail->source() === 'none' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        try {
            Mail::to($to)->queue(new ServiceRequestMail($subject, implode("\n\n", array_values(array_filter($paragraphs, static fn (string $text): bool => trim($text) !== '')))));
        } catch (Throwable $exception) {
            Log::warning('Mail about a melding not queued: '.AppLog::describe($exception));
        }
    }
}
