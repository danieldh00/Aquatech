<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpCall;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * An AI that gets no answer in time calls the same tool again: the second call must not make a second quote or work order
 * (Melding: TAK-0531). The same user, title and customer within a few minutes is asked back, like booking hours twice. The calls
 * of one user wait for each other, so a repeat that comes in while the first one still runs is seen too.
 */
final class DuplicateDraft
{
    /**
     * Makes the record, unless this user made the same one just now; then the earlier record.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $drafts  the records of this kind, not deleted
     * @param  \Closure(): T  $make
     * @return array{record: T, duplicate: bool}
     */
    public static function guard(McpCall $call, Builder $drafts, string $title, ?string $customerId, string $customerName, bool $anyway, \Closure $make): array
    {
        return DB::transaction(static function () use ($call, $drafts, $title, $customerId, $customerName, $anyway, $make): array {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['mcp-draft:'.$call->user->id]);
            $earlier = $anyway ? null : $drafts->select(['id', 'number'])->where('owner_id', $call->user->id)
                ->where('created_at', '>=', now()->subMinutes(WorkOrderTarget::DUPLICATE_MINUTES))
                ->whereRaw('lower(title) = ?', [mb_strtolower($title)])
                ->when($customerId !== null, static fn (Builder $query): Builder => $query->where('customer_id', $customerId))
                ->when($customerId === null, static fn (Builder $query): Builder => $query->whereNull('customer_id')->whereRaw('lower(customer_name) = ?', [mb_strtolower($customerName)]))
                ->latest()->first();

            return $earlier !== null ? ['record' => $earlier, 'duplicate' => true] : ['record' => $make(), 'duplicate' => false];
        });
    }

    /**
     * The answer "nothing made, ask the user"; `$kind` is `offerte` or `werkorder`.
     *
     * @return array<string, mixed>
     */
    public static function askBack(string $kind, string $number): array
    {
        return ToolResult::ok(['status' => 'terugvragen', 'aangemaakt' => false, 'bestaandNummer' => $number,
            'vragen' => [['onderwerp' => 'dubbel', 'vraag' => "Er is zojuist al een {$kind} gemaakt met deze titel en klant: {$number}. Wil de gebruiker echt een tweede? Zo ja, zet ookAlsHetDubbelLijkt=true."]],
            'melding' => "Er is geen tweede {$kind} gemaakt. Was dit een herhaalde aanroep, dan is {$number} het resultaat."]);
    }
}
