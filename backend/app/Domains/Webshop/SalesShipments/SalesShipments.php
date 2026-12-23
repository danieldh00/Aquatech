<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Domains\Mail\MailAccount;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\Orders\WebOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Makes and changes the shipments of sales orders and mails the customer at each moment (Melding: TAK-0034): planned,
 * underway, date changed, delivered. A moment is mailed at most once per planned date (a log row with a unique key), only
 * when that mail is switched on for the shipment, and never for a shipment on a quote (no customer yet).
 */
final class SalesShipments
{
    public function __construct(private readonly MailAccount $mail, private readonly CompanyProfile $company) {}

    /**
     * An address or contact left empty comes from the order.
     *
     * @param  array<string, mixed>  $input  validated fields
     */
    public function create(?WebOrder $order, ?string $quoteId, array $input, ?string $actorId): SalesShipment
    {
        $shipment = DB::transaction(function () use ($order, $quoteId, $input, $actorId): SalesShipment {
            // Locked: a work order that takes the order over, or a cancellation, at the same moment waits, and then sees this shipment (Melding: TAK-0404, TAK-0440).
            $refusal = match ($order === null ? null : WebOrder::query()->whereKey($order->id)->lockForUpdate()->value('status')) {
                WebOrder::WORK_ORDER => 'Deze bestelling loopt via een werkorder; daar kun je geen zending voor maken.',
                WebOrder::CANCELLED => 'Deze bestelling is geannuleerd; daar kun je geen zending voor maken.',
                default => null,
            };
            if ($refusal !== null) {
                throw ValidationException::withMessages(['web_order_id' => $refusal]);
            }
            $defaults = $order === null ? [] : $this->orderDefaults($order);
            $shipment = new SalesShipment([
                ...$input, ...array_filter($defaults, static fn (string $key): bool => ($input[$key] ?? '') === '', ARRAY_FILTER_USE_KEY),
                'web_order_id' => $order?->id, 'quote_id' => $order === null ? $quoteId : null,
                'number' => $this->nextNumber(), 'status' => SalesShipment::PLANNED, 'created_by' => $actorId,
            ]);
            $shipment->save();

            // Read back so the column defaults (the four mail switches) are on the model.
            return $shipment->refresh();
        });
        if ($shipment->planned_on !== null) {
            $this->notify($shipment, 'ingepland');
        }

        return $shipment;
    }

    /**
     * Changes a shipment and mails what that means for the customer: a new date, or a new status.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(SalesShipment $shipment, array $input): SalesShipment
    {
        $oldStatus = $shipment->status;
        $oldDate = $shipment->planned_on?->toDateString();
        if ($oldStatus === SalesShipment::DELIVERED || $oldStatus === SalesShipment::CANCELLED) {
            throw ValidationException::withMessages(['status' => 'Een afgeleverde of geannuleerde zending kan niet meer worden gewijzigd.']);
        }
        $shipment->fill($input);
        if ($shipment->status === SalesShipment::DELIVERED) {
            $shipment->delivered_at = now()->toImmutable();
        }
        $shipment->save();

        $newDate = $shipment->planned_on?->toDateString();
        if ($shipment->status !== $oldStatus && $shipment->status === SalesShipment::UNDERWAY) {
            $this->notify($shipment, 'onderweg');
        } elseif ($shipment->status !== $oldStatus && $shipment->status === SalesShipment::DELIVERED) {
            $this->notify($shipment, 'afgeleverd');
        } elseif ($newDate !== $oldDate && $newDate !== null) {
            $this->notify($shipment, $oldDate === null ? 'ingepland' : 'datum_gewijzigd');
        }

        return $shipment;
    }

    /** A shipment that went out is kept for the history; a planned one can be removed while no transport order was sent to a carrier. */
    public function delete(SalesShipment $shipment): void
    {
        if (! in_array($shipment->status, [SalesShipment::PLANNED, SalesShipment::CANCELLED], true)) {
            throw ValidationException::withMessages(['status' => 'Een zending die onderweg is of is afgeleverd kan niet worden verwijderd.']);
        }
        $booked = TransportOrder::query()->where('sales_shipment_id', $shipment->id)->where('kind', TransportOrder::KIND_ORDER)
            ->where(fn ($query) => $query->whereNotNull('mail_sent_at')->orWhere('status', '!=', TransportOrder::CONCEPT))->exists();
        if ($booked) {
            throw ValidationException::withMessages(['status' => 'Er is al een transportopdracht naar de transporteur gestuurd. Annuleer die eerst.']);
        }
        $shipment->delete();
    }

    /**
     * What an empty field of a new shipment gets from the order: our warehouse as the loading address, the delivery address and contact of the order.
     *
     * @return array<string, string>
     */
    public function orderDefaults(WebOrder $order): array
    {
        $address = $order->address;
        $text = static fn (string $key): string => trim($address[$key] ?? '');

        return [
            'pickup_address' => $this->company->get()['name']."\n".$this->company->get()['address'],
            'delivery_address' => trim(implode("\n", array_filter([$text('company'), trim($text('street').' '.$text('house_number')), trim($text('postcode').' '.$text('city'))]))),
            'contact_name' => $order->contact_person ?? $order->name,
            'contact_phone' => (string) $order->phone,
        ];
    }

    /**
     * Mails the customer about a moment, once. Not for a quote shipment, an own switch that is off, a missing address or
     * a mail server that is not set up (then nothing is logged, so a later change can still send).
     */
    public function notify(SalesShipment $shipment, string $moment): bool
    {
        $switch = match ($moment) {
            'ingepland' => $shipment->mail_planned, 'onderweg' => $shipment->mail_underway,
            'datum_gewijzigd' => $shipment->mail_rescheduled, default => $shipment->mail_delivered,
        };
        if (! $switch || $shipment->web_order_id === null || $this->mail->source() === 'none') {
            return false;
        }
        $order = WebOrder::query()->select(['id', 'number', 'name', 'email'])->find($shipment->web_order_id);
        if ($order === null || trim($order->email) === '') {
            return false;
        }
        $key = in_array($moment, ['ingepland', 'datum_gewijzigd'], true) ? ($shipment->planned_on?->toDateString() ?? '').' '.$shipment->window_from.'-'.$shipment->window_to : '';

        return DB::transaction(function () use ($shipment, $moment, $order, $key): bool {
            SalesShipment::query()->lockForUpdate()->whereKey($shipment->id)->first();
            if (SalesShipmentMailLog::query()->where('sales_shipment_id', $shipment->id)->where('moment', $moment)->where('planned_key', $key)->exists()) {
                return false;
            }
            $window = $shipment->window_from !== '' && $shipment->window_to !== '' ? $shipment->window_from.' en '.$shipment->window_to : '';
            $place = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/\R/', ', ', $shipment->delivery_address)));
            $text = SalesShipmentText::customer([
                'number' => $order->number, 'name' => $order->name, 'moment' => $moment, 'planned_on' => $shipment->planned_on?->toDateString(),
                'window' => $window, 'place' => $place, 'tracking_url' => $shipment->transport_mode === 'eigen' ? '' : $shipment->tracking_url,
            ]);
            $email = $this->company->get()['email'];
            Mail::to($order->email)->queue(new SalesShipmentMail($text['subject'], $text['paragraphs'], filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null));
            SalesShipmentMailLog::query()->create(['sales_shipment_id' => $shipment->id, 'moment' => $moment, 'sent_to' => mb_substr($order->email, 0, 320), 'planned_key' => $key]);

            return true;
        });
    }

    /** The next number ZV<year>-0001; an advisory lock keeps two shipments at the same moment apart. */
    public function nextNumber(): string
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['sales-shipment-number']);
        $prefix = 'ZV'.now('Europe/Amsterdam')->format('Y').'-';
        $last = SalesShipment::query()->where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');
        $sequence = is_string($last) ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
