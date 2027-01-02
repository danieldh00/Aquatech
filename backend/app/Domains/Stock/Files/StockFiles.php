<?php

namespace App\Domains\Stock\Files;

use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Stock\Booking\BulkBooking;
use App\Domains\Stock\Freight\FreightInvoice;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockText;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder as FileQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Files with receipts, purchase orders and freight invoices (Melding: TAK-0677), purchase (`inkoop`) and freight (`vracht`)
 * apart. A receipt of a purchase order has the files of that order, and a receipt of "Voorraad boeken" those of the whole
 * booking. The files of a freight invoice also show at the receipts it was booked on.
 *
 * @phpstan-type FileView array{id: string, block: string, kind: string, name: string, size: int, created_at: string, by: string, freight_invoice: string|null}
 */
final class StockFiles
{
    /** What files can be asked for: a movement, a booking of "Voorraad boeken" (its batch key), an order or a freight invoice. */
    public const array OWNERS = ['movements', 'bookings', 'orders', 'freight-invoices'];

    public const int MAX_PER_OWNER = 20;

    private const string ORDER_SOURCE = 'inkoop:';

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly PurchaseOrders $orders,
    ) {}

    /** The owner behind an address; null when it does not exist here or is no receipt. */
    public function owner(string $type, string $id): ?StockFileOwner
    {
        if ($type === 'bookings') {
            $source = BulkBooking::SOURCE_PREFIX.$id;

            return StockMovement::query()->where('source', $source)->where('kind', StockMovement::RECEIPT)->exists() ? new StockFileOwner('batch', $id, $source) : null;
        }
        if (! Str::isUuid($id)) {
            return null;
        }
        if ($type === 'orders') {
            $number = $this->orders->numberOf($id);

            return $number === null ? null : new StockFileOwner('order_id', $id, self::ORDER_SOURCE.$number);
        }
        if ($type === 'freight-invoices') {
            return FreightInvoice::query()->whereKey($id)->exists() ? new StockFileOwner('freight_invoice_id', $id) : null;
        }
        $movement = StockMovement::query()->select(['id', 'kind', 'source'])->find($id);

        return $movement === null ? null : ($this->ownersOf([$movement])[$movement->id] ?? null);
    }

    /**
     * The files of an owner, oldest first, with those of the freight invoices on it.
     *
     * @return list<FileView>
     */
    public function list(StockFileOwner $owner): array
    {
        $files = StockFile::query()->select(StockFile::COLUMNS)->where(function (FileQuery $match) use ($owner): void {
            $match->where($owner->column, $owner->id);
            if ($owner->column !== 'freight_invoice_id') {
                $match->orWhereIn('freight_invoice_id', $this->receiptInvoices()
                    ->where($owner->source === null ? 'm.id' : 'm.source', $owner->source ?? $owner->id)->select('fl.invoice_id'));
            }
        })->orderBy('created_at')->orderBy('id')->get();
        $users = User::query()->whereIn('id', $files->pluck('created_by')->filter()->unique())->pluck('name', 'id');
        $numbers = FreightInvoice::query()->whereIn('id', $files->pluck('freight_invoice_id')->filter()->unique())->pluck('invoice_number', 'id');

        $views = [];
        foreach ($files as $file) {
            $by = $users[$file->created_by ?? ''] ?? '';
            $number = $numbers[$file->freight_invoice_id ?? ''] ?? null;
            $views[] = [
                'id' => $file->id, 'block' => $file->block, 'kind' => $file->kind, 'name' => $file->name, 'size' => $file->size,
                'created_at' => $file->created_at->toIso8601String(), 'by' => is_string($by) ? $by : '', 'freight_invoice' => is_string($number) ? $number : null,
            ];
        }

        return $views;
    }

    /**
     * Keeps a file with an owner. The same file in the same block again adds nothing, so a repeated upload is safe.
     *
     * @return bool false when the file was there already
     *
     * @throws ValidationException
     */
    public function add(StockFileOwner $owner, string $block, string $kind, string $originalName, string $bytes, User $actor): bool
    {
        $file = StockFileCheck::check($bytes);
        $hash = hash('sha256', $file['bytes']);

        return DB::transaction(function () use ($owner, $block, $kind, $originalName, $file, $hash, $actor): bool {
            // One upload per owner at a time, so the maximum holds and a double click adds one file.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['stock-files:'.$this->tenancy->id().':'.$owner->id]);
            if (StockFile::query()->where($owner->column, $owner->id)->where('block', $block)->where('content_hash', $hash)->exists()) {
                return false;
            }
            if (StockFile::query()->where($owner->column, $owner->id)->count() >= self::MAX_PER_OWNER) {
                throw ValidationException::withMessages(['file' => [StockText::get('file_limit', ['max' => self::MAX_PER_OWNER])]]);
            }
            StockFile::query()->create([
                $owner->column => $owner->id, 'block' => $block, 'kind' => $kind,
                'name' => StockFileCheck::name($originalName, $file['extension']), 'mime' => $file['mime'],
                'size' => strlen($file['bytes']), 'content_hash' => $hash, 'data' => Crypt::encryptString($file['bytes']), 'created_by' => $actor->id,
            ]);

            return true;
        });
    }

    /**
     * How many files each receipt in the log has, counted as `list` shows them. Movements that are no receipt are left out.
     *
     * @param  list<StockMovement>  $movements
     * @return array<string, int> by movement id
     */
    public function counts(array $movements): array
    {
        $owners = $this->ownersOf($movements);
        $ids = [];
        $sources = [];
        $loose = [];
        foreach ($owners as $owner) {
            $ids[$owner->column][$owner->id] = $owner->id;
            if ($owner->source === null) {
                $loose[$owner->id] = $owner->id;
            } else {
                $sources[$owner->source] = $owner->source;
            }
        }
        $found = [];
        foreach ($ids as $column => $wanted) {
            $found += $this->countedBy(StockFile::query()->whereIn($column, array_values($wanted))->toBase(), $column, '*');
        }
        $freight = [];
        foreach (['m.source' => $sources, 'm.id' => $loose] as $column => $wanted) {
            if ($wanted !== []) {
                $freight += $this->countedBy($this->receiptInvoices()->join('stock_files as f', fn (JoinClause $join) => $join->on('f.freight_invoice_id', '=', 'fl.invoice_id')->on('f.tenant_id', '=', 'fl.tenant_id'))
                    ->whereIn($column, array_values($wanted)), $column, 'distinct f.id');
            }
        }

        return array_map(static fn (StockFileOwner $owner): int => ($found[$owner->id] ?? 0) + ($freight[$owner->source ?? $owner->id] ?? 0), $owners);
    }

    /**
     * The number of files per booked freight invoice; an invoice without files is left out.
     *
     * @return array<string, int>
     */
    public function invoiceCounts(): array
    {
        return $this->countedBy(StockFile::query()->whereNotNull('freight_invoice_id')->toBase(), 'freight_invoice_id', '*');
    }

    /**
     * @param  literal-string  $column
     * @param  literal-string  $what
     * @return array<string, int>
     */
    private function countedBy(Builder $query, string $column, string $what): array
    {
        $counts = [];
        foreach ($query->groupBy($column)->selectRaw("{$column} as owner, count({$what}) as files")->get() as $row) {
            /** @var object{owner: string, files: int|string} $row */
            $counts[$row->owner] = (int) $row->files;
        }

        return $counts;
    }

    /**
     * @param  list<StockMovement>  $movements
     * @return array<string, StockFileOwner> by movement id; only receipts
     */
    private function ownersOf(array $movements): array
    {
        $receipts = array_filter($movements, static fn (StockMovement $movement): bool => $movement->kind === StockMovement::RECEIPT);
        $numbers = [];
        foreach ($receipts as $movement) {
            if (str_starts_with($movement->source, self::ORDER_SOURCE)) {
                $numbers[] = substr($movement->source, strlen(self::ORDER_SOURCE));
            }
        }
        $orderIds = $this->orders->idsByNumber(array_values(array_unique($numbers)));
        $owners = [];
        foreach ($receipts as $movement) {
            $source = $movement->source;
            $orderId = str_starts_with($source, self::ORDER_SOURCE) ? ($orderIds[substr($source, strlen(self::ORDER_SOURCE))] ?? null) : null;
            $owners[$movement->id] = match (true) {
                $orderId !== null => new StockFileOwner('order_id', $orderId, $source),
                str_starts_with($source, BulkBooking::SOURCE_PREFIX) => new StockFileOwner('batch', substr($source, strlen(BulkBooking::SOURCE_PREFIX)), $source),
                default => new StockFileOwner('movement_id', $movement->id),
            };
        }

        return $owners;
    }

    /** The freight invoices with the movements (`m`) of the receipts they were booked on. */
    private function receiptInvoices(): Builder
    {
        return DB::table('freight_invoice_layers as fl')
            ->join('stock_layers as l', fn (JoinClause $join) => $join->on('l.id', '=', 'fl.layer_id')->on('l.tenant_id', '=', 'fl.tenant_id'))
            ->join('stock_movements as m', fn (JoinClause $join) => $join->on('m.id', '=', 'l.movement_id')->on('m.tenant_id', '=', 'l.tenant_id'))
            ->where('fl.tenant_id', $this->tenancy->id());
    }
}
