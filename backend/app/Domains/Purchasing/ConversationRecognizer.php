<?php

namespace App\Domains\Purchasing;

use App\Domains\Suppliers\Supplier;
use App\Domains\Suppliers\SupplierContact;

/**
 * Recognises the supplier of a conversation shared from WhatsApp or pasted in the mobile app (Melding: TAK-0036): by the
 * number of an open order in the text, a phone number of the supplier or one of its contact persons, the supplier name or the name
 * of a contact person. Gives the best candidates with their open orders, so the user only has to pick.
 */
final class ConversationRecognizer
{
    private const int MAX_SUPPLIERS = 5;

    private const int MAX_ORDERS = 20;

    /** How strongly each kind of hit points at a supplier. */
    private const array SCORES = ['gekozen' => 1000, 'bestelnummer' => 100, 'telefoon' => 50, 'naam' => 30, 'contactpersoon' => 20];

    /** Legal forms left out of a supplier name before it is looked for in the text. */
    private const string LEGAL_FORMS = '/(?<![\p{L}\p{N}])(b\.?\s?v\.?|n\.?\s?v\.?|v\.?o\.?f\.?|gmbh|ltd\.?|bvba|sa|srl|s\.?p\.?a\.?)(?![\p{L}\p{N}])/u';

    /**
     * The suppliers the text points at, best first, each with why and its open orders. A chosen supplier (the user
     * picked it by hand) always comes first.
     *
     * @return list<array{id: string, name: string, reasons: list<string>, orders: list<array<string, mixed>>}>
     */
    public function recognize(string $text, ?Supplier $chosen): array
    {
        $lower = mb_strtolower($text);
        $phones = $this->phonesIn($text);
        /** @var array<string, array{score: int, reasons: list<string>}> $hits */
        $hits = [];
        $add = static function (string $supplierId, string $reason) use (&$hits): void {
            $hit = $hits[$supplierId] ?? ['score' => 0, 'reasons' => []];
            if (! in_array($reason, $hit['reasons'], true)) {
                $hit['reasons'][] = $reason;
                $hit['score'] += self::SCORES[$reason];
            }
            $hits[$supplierId] = $hit;
        };

        $mentioned = $this->mentionedOrders($text);
        foreach ($mentioned as $supplierId) {
            $add($supplierId, 'bestelnummer');
        }
        $names = [];
        $suppliers = Supplier::query()->whereNull('archived_at')->get(['id', 'name', 'phone']);
        foreach ($suppliers as $supplier) {
            $names[$supplier->id] = $supplier->name;
            if ($phones !== [] && in_array($this->phoneKey($supplier->phone), $phones, true)) {
                $add($supplier->id, 'telefoon');
            }
            if ($this->mentionsName($lower, $supplier->name, true)) {
                $add($supplier->id, 'naam');
            }
        }
        $contacts = SupplierContact::query()
            ->whereIn('supplier_id', Supplier::query()->whereNull('archived_at')->select('id'))
            ->get(['supplier_id', 'name', 'phone', 'mobile']);
        foreach ($contacts as $contact) {
            if ($phones !== [] && (in_array($this->phoneKey($contact->phone), $phones, true) || in_array($this->phoneKey($contact->mobile), $phones, true))) {
                $add($contact->supplier_id, 'telefoon');
            }
            if ($this->mentionsName($lower, $contact->name, false)) {
                $add($contact->supplier_id, 'contactpersoon');
            }
        }
        if ($chosen !== null) {
            $hits[$chosen->id] = ['score' => self::SCORES['gekozen'], 'reasons' => ['gekozen']];
            $names[$chosen->id] = $chosen->name;
        }
        // A hit on a supplier that is not active (an order number of an archived supplier) is no candidate.
        $hits = array_intersect_key($hits, $names);

        $ids = array_keys($hits);
        usort($ids, static fn (string $left, string $right): int => [$hits[$right]['score'], $names[$left] ?? ''] <=> [$hits[$left]['score'], $names[$right] ?? '']);
        $ids = array_slice($ids, 0, self::MAX_SUPPLIERS);
        $orders = $this->openOrders($ids, array_keys($mentioned));

        return array_map(static fn (string $id): array => [
            'id' => $id,
            'name' => $names[$id] ?? '',
            'reasons' => $hits[$id]['reasons'],
            'orders' => $orders[$id] ?? [],
        ], $ids);
    }

    /**
     * Open orders (placed, not all received) of the suppliers, numbers mentioned in the text first.
     *
     * @param  list<string>  $supplierIds
     * @param  list<string>  $mentionedIds  order ids named in the text
     * @return array<string, list<array<string, mixed>>>
     */
    private function openOrders(array $supplierIds, array $mentionedIds): array
    {
        if ($supplierIds === []) {
            return [];
        }
        $rows = PurchaseOrder::query()
            ->whereIn('supplier_id', $supplierIds)
            ->whereIn('status', [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED])
            ->orderByDesc('number')
            ->get(['id', 'supplier_id', 'number', 'status', 'milestone', 'supplier_reference', 'expected_on', 'confirmed_on', 'ready_on', 'shipped_on']);
        $orders = [];
        foreach ($rows as $order) {
            $orders[$order->supplier_id][] = [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'milestone' => $order->milestone,
                'supplier_reference' => $order->supplier_reference,
                'dates' => PurchaseOrderTimeline::datesOf($order),
                'mentioned' => in_array($order->id, $mentionedIds, true),
            ];
        }
        foreach ($orders as $supplierId => $list) {
            usort($list, static fn (array $left, array $right): int => $right['mentioned'] <=> $left['mentioned']);
            $orders[$supplierId] = array_slice($list, 0, self::MAX_ORDERS);
        }

        return $orders;
    }

    /**
     * Open orders whose number (IO2026-0012) is in the text: order id => supplier id.
     *
     * @return array<string, string>
     */
    private function mentionedOrders(string $text): array
    {
        preg_match_all('/(?<![A-Za-z0-9])[A-Za-z]{1,4}\d{4}-\d{3,6}(?![0-9])/', $text, $matches);
        $numbers = array_values(array_unique(array_map('strtoupper', $matches[0])));
        if ($numbers === []) {
            return [];
        }
        $mentioned = [];
        $orders = PurchaseOrder::query()
            ->whereIn('number', $numbers)
            ->whereIn('status', [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED])
            ->get(['id', 'supplier_id']);
        foreach ($orders as $order) {
            $mentioned[$order->id] = $order->supplier_id;
        }

        return $mentioned;
    }

    /**
     * Whether the text names the supplier or contact: as a whole word, case-insensitive. A supplier name is also found
     * without its legal form (Irriplast B.V. in "Irriplast"). Short names are skipped, they hit too often.
     */
    private function mentionsName(string $lowerText, string $name, bool $withoutLegalForm): bool
    {
        $candidates = [trim(mb_strtolower($name))];
        if ($withoutLegalForm) {
            $candidates[] = trim((string) preg_replace([self::LEGAL_FORMS, '/[\s,.]+$/u'], '', $candidates[0]));
        }
        foreach (array_unique($candidates) as $candidate) {
            if (mb_strlen($candidate) >= 4 && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($candidate, '/').'(?![\p{L}\p{N}])/u', $lowerText) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The phone numbers in a text, as comparison keys.
     *
     * @return list<string>
     */
    private function phonesIn(string $text): array
    {
        preg_match_all('/\+?\d[\d \-().\/]{6,}\d/', $text, $matches);

        return array_values(array_filter(array_unique(array_map(fn (string $phone): string => $this->phoneKey($phone), $matches[0])), static fn (string $key): bool => $key !== ''));
    }

    /**
     * A phone number reduced to its last nine digits, so 06-12345678, +31 6 1234 5678 and 0031612345678 match. Fewer than
     * nine digits is no phone number: empty.
     */
    private function phoneKey(string $phone): string
    {
        $digits = (string) preg_replace('/\D/', '', $phone);

        return strlen($digits) < 9 ? '' : substr($digits, -9);
    }
}
