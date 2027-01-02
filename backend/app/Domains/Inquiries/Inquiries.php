<?php

namespace App\Domains\Inquiries;

use App\Domains\Inquiries\Mail\InquiryConversation;
use App\Domains\Klanten\CustomerFinder;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aanvragen (ADR 0191, Melding: TAK-0620): keeps what visitors ask through the contact form of a site, and lets staff
 * handle it: status, who handles it, the customer it belongs to and an internal note.
 */
final class Inquiries
{
    /** Months an aanvraag stays after it was closed. */
    public const int KEEP_MONTHS = 12;

    /** The number the first aanvraag of a site gets. */
    private const int FIRST = 1001;

    private const array SEARCHED = ['name', 'email', 'phone', 'address', 'reference', 'message'];

    public function __construct(private readonly Tenancy $tenancy, private readonly CustomerFinder $customers) {}

    /**
     * Keeps a new aanvraag and links the customer with the same e-mail address, if there is one.
     *
     * @param  array{kind: string, name: string, email: string, phone: ?string, reference: ?string, message: string, address?: string, source?: ?string, campaign?: ?string}  $input
     */
    public function receive(string $site, array $input, ?string $siteKey = null, ?CarbonImmutable $sentAt = null): Inquiry
    {
        return DB::transaction(function () use ($site, $input, $siteKey, $sentAt): Inquiry {
            $inquiry = new Inquiry;
            $inquiry->forceFill([
                'site' => $site,
                'sequence' => $this->nextNumber($site),
                'kind' => $input['kind'],
                'name' => $input['name'],
                'email' => $input['email'],
                'phone' => $input['phone'] ?? '',
                'reference' => $input['reference'] ?? '',
                'address' => $input['address'] ?? '',
                'message' => $input['message'],
                'source' => $input['source'] ?? null,
                'campaign' => $input['campaign'] ?? null,
                'site_key' => $siteKey,
                'created_at' => $sentAt ?? CarbonImmutable::now(),
                'status' => Inquiry::NEW,
                'customer_id' => $this->customers->idByEmail($input['email']),
            ])->save();

            return $inquiry;
        });
    }

    /**
     * Keeps an aanvraag that a site passed on, once per key (Melding: TAK-0622): the site tries again until it gets an answer,
     * also when that answer was lost on the way. A photo we cannot keep is left out; the message always arrives.
     *
     * @param  array{kind: string, name: string, email: string, phone: string, address: string, reference: string, message: string, source?: ?string, campaign?: ?string}  $input
     */
    public function receiveOnce(string $site, string $key, array $input, CarbonImmutable $sentAt, ?string $photo): Inquiry
    {
        $type = $photo === null ? null : InquiryPhoto::typeOf($photo);
        $encrypted = $photo === null || $type === null ? null : Crypt::encryptString($photo);

        return DB::transaction(function () use ($site, $key, $input, $sentAt, $photo, $type, $encrypted): Inquiry {
            // The same aanvraag twice at the same moment: the second one waits here and then finds the first.
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['inquiry:'.$this->tenancy->id().":{$site}:{$key}"]);
            $known = Inquiry::query()->where('site', $site)->where('site_key', $key)->first();
            if ($known !== null) {
                return $known;
            }
            $inquiry = $this->receive($site, $input, $key, $sentAt);
            if ($encrypted !== null) {
                $kept = new InquiryPhoto;
                $kept->forceFill(['inquiry_id' => $inquiry->id, 'mime' => $type, 'size_bytes' => strlen((string) $photo), 'image' => $encrypted])->save();
            }

            return $inquiry;
        });
    }

    /** The next number of a site; two forms at the same moment get two numbers, and a deleted number never comes back. */
    private function nextNumber(string $site): int
    {
        $number = DB::scalar(
            'insert into inquiry_numbers (id, tenant_id, site, last_number) values (?, ?, ?, ?)
             on conflict (tenant_id, site) do update set last_number = inquiry_numbers.last_number + 1 returning last_number',
            [(string) Str::uuid7(), $this->tenancy->id(), $site, self::FIRST],
            useReadPdo: false,
        );

        return is_numeric($number) ? (int) $number : self::FIRST;
    }

    /**
     * One page of the list: new ones first, then the newest.
     *
     * @param  array{site: string, status: string, kind: string, words: list<string>, page: int, per_page: int}  $filter
     * @return LengthAwarePaginator<int, Inquiry>
     */
    public function page(array $filter, ?User $user): LengthAwarePaginator
    {
        $query = Inquiry::query()->select(['id', 'tenant_id', 'site', 'sequence', 'kind', 'name', 'message', 'status', 'customer_id', 'assigned_to', 'created_at'])
            ->with(['customer:id,name,company_name', 'assignee:id,name'])
            ->when($filter['site'] !== '', static fn (Builder $query) => $query->where('site', $filter['site']))
            ->when($filter['kind'] !== '', static fn (Builder $query) => $query->where('kind', $filter['kind']));
        if ($filter['status'] === 'open') {
            $query->where('status', '!=', Inquiry::CLOSED);
        } elseif ($filter['status'] !== 'alles') {
            $query->where('status', $filter['status']);
        }
        $columns = SensitiveData::searchable(self::SEARCHED, $user);
        foreach ($filter['words'] as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $query->where(static function (Builder $match) use ($word, $pattern, $columns): void {
                foreach ($columns as $column) {
                    $match->orWhereLike($column, $pattern);
                }
                // The number as the screen shows it, for example AS-1042, or only its digits.
                if (preg_match('/^([a-z]{2}-)?(\d{1,9})$/i', $word, $number) === 1) {
                    $sites = array_keys(array_filter(Inquiry::SITES, static fn (array $site): bool => $number[1] === '' || strcasecmp($site['prefix'], $number[1]) === 0));
                    $match->orWhere(static fn (Builder $exact) => $exact->where('sequence', (int) $number[2])->whereIn('site', $sites));
                }
            });
        }

        return $query->orderByRaw('status = ? desc', [Inquiry::NEW])->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(perPage: $filter['per_page'], page: $filter['page']);
    }

    /**
     * What staff change. Whoever takes a new aanvraag further handles it, unless somebody was chosen.
     *
     * @param  array{status?: string, assigned_to?: ?string, customer_id?: ?string, note?: string, note_loaded?: string}  $input
     *
     * @throws ValidationException
     * @throws NoteChanged
     */
    public function update(Inquiry $inquiry, array $input, User $actor): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $input, $actor): Inquiry {
            $locked = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            if (array_key_exists('customer_id', $input)) {
                if ($input['customer_id'] !== null && $this->customers->find($input['customer_id']) === null) {
                    throw ValidationException::withMessages(['customer_id' => 'Deze klant bestaat niet (meer).']);
                }
                $locked->customer_id = $input['customer_id'];
            }
            if (array_key_exists('assigned_to', $input)) {
                if ($input['assigned_to'] !== null && ! in_array($input['assigned_to'], array_column(self::people(), 'id'), true)) {
                    throw ValidationException::withMessages(['assigned_to' => 'Deze collega kan geen aanvragen behandelen.']);
                }
                $locked->assigned_to = $input['assigned_to'];
            }
            if (array_key_exists('note', $input)) {
                // A colleague changed the note meanwhile: never overwrite it unseen.
                if (array_key_exists('note_loaded', $input) && $input['note_loaded'] !== $locked->note && $input['note'] !== $locked->note) {
                    throw new NoteChanged;
                }
                $locked->note = $input['note'];
            }
            $status = $input['status'] ?? $locked->status;
            if ($status !== $locked->status) {
                if ($locked->status === Inquiry::NEW && $locked->assigned_to === null && ! array_key_exists('assigned_to', $input)) {
                    $locked->assigned_to = $actor->id;
                }
                $locked->status = $status;
                $locked->closed_at = $status === Inquiry::CLOSED ? CarbonImmutable::now() : null;
            }
            $locked->save();

            return $locked;
        });
    }

    /**
     * Who can handle an aanvraag: active staff with `klanten.bewerken`.
     *
     * @return list<array{id: string, name: string}>
     */
    public static function people(): array
    {
        $people = [];
        foreach (User::query()->with('role')->whereNull('disabled_at')->whereNotNull('role_id')->orderBy('name')->get(['id', 'name', 'role_id', 'right_changes', 'disabled_at']) as $user) {
            if ($user->hasRight('klanten.bewerken')) {
                $people[] = ['id' => $user->id, 'name' => $user->name];
            }
        }

        return $people;
    }

    /**
     * Per site how many aanvragen wait for us: the numbers in the menu (one query).
     *
     * @return array<string, int>
     */
    public static function toAnswer(): array
    {
        $counts = array_fill_keys(array_keys(Inquiry::SITES), 0);
        $totals = Inquiry::query()->whereIn('status', Inquiry::TO_ANSWER)->selectRaw('site, count(*) as total')->groupBy('site')->pluck('total', 'site');
        foreach (array_keys($counts) as $site) {
            $total = $totals->get($site);
            $counts[$site] = is_numeric($total) ? (int) $total : 0;
        }

        return $counts;
    }

    /** Removes what was closed more than KEEP_MONTHS ago. */
    public function prune(): int
    {
        $deleted = Inquiry::query()->where('closed_at', '<', CarbonImmutable::now()->subMonths(self::KEEP_MONTHS))->delete();

        return is_int($deleted) ? $deleted : 0;
    }

    /**
     * A row of the list.
     *
     * @return array<string, mixed>
     */
    public static function summary(Inquiry $inquiry): array
    {
        $customer = $inquiry->customer;

        return [
            'id' => $inquiry->id,
            'number' => $inquiry->number(),
            'site' => $inquiry->site,
            'site_label' => Inquiry::SITES[$inquiry->site]['label'] ?? $inquiry->site,
            'kind' => $inquiry->kind,
            'kind_label' => Inquiry::KINDS[$inquiry->kind] ?? $inquiry->kind,
            'name' => $inquiry->name,
            'excerpt' => mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $inquiry->message)), 0, 120, '…'),
            'status' => $inquiry->status,
            'status_label' => Inquiry::STATUSES[$inquiry->status] ?? $inquiry->status,
            'assigned_to' => $inquiry->assigned_to,
            'assignee_name' => $inquiry->assignee?->name,
            'customer_id' => $inquiry->customer_id,
            'customer_name' => $customer === null ? null : ($customer->company_name !== null && $customer->company_name !== '' ? $customer->company_name : $customer->name),
            'created_at' => $inquiry->created_at?->toIso8601String(),
        ];
    }

    /**
     * One aanvraag with everything the screen shows.
     *
     * @return array<string, mixed>
     */
    public static function describe(Inquiry $inquiry): array
    {
        $inquiry->load(['lesson', 'customer:id,name,company_name', 'assignee:id,name', 'photo:id,tenant_id,inquiry_id,mime']);

        return [
            ...self::summary($inquiry),
            'email' => $inquiry->email,
            'phone' => $inquiry->phone,
            'address' => $inquiry->address,
            'reference' => $inquiry->reference,
            'origin' => $inquiry->origin(),
            // The type of the photo, null without one: a browser cannot show every type.
            'photo' => $inquiry->photo?->mime,
            'message' => $inquiry->message,
            'note' => $inquiry->note,
            'closed_at' => $inquiry->closed_at?->toIso8601String(),
            'lesson' => $inquiry->lesson?->describe(),
            'messages' => self::conversation($inquiry),
        ];
    }

    /**
     * The mails of an aanvraag, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    private static function conversation(Inquiry $inquiry): array
    {
        $messages = [];
        foreach ($inquiry->messages()->with('files:id,tenant_id,inquiry_message_id,name,size_bytes')->orderBy('sent_at')->orderBy('id')->get() as $message) {
            $files = [];
            foreach ($message->files as $file) {
                $files[] = ['id' => $file->id, 'name' => $file->name, 'size_bytes' => $file->size_bytes];
            }
            $messages[] = [
                'id' => $message->id, 'direction' => $message->direction, 'name' => $message->name, 'email' => $message->email, 'subject' => $message->subject, 'body' => $message->body,
                'status' => $message->status, 'error' => $message->error, 'automatic' => $message->automatic, 'can_retry' => InquiryConversation::canRetry($message),
                'sent_at' => $message->sent_at->toIso8601String(), 'files' => $files,
            ];
        }

        return $messages;
    }
}
