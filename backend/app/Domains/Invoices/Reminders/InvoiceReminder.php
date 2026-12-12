<?php

namespace App\Domains\Invoices\Reminders;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One step of the payment reminders of an invoice (ADR 0053): sent, skipped on purpose or failed in the queue.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $invoice_id
 * @property string $step_key
 * @property string $status
 * @property CarbonImmutable $sent_at
 * @property string|null $sent_to
 * @property string|null $reason
 * @property int $days_overdue
 */
final class InvoiceReminder extends Model
{
    use BelongsToTenant, HasUuids;

    public const string SENT = 'verstuurd';

    public const string SKIPPED = 'overgeslagen';

    public const string FAILED = 'mislukt';

    public const array COLUMNS = ['id', 'invoice_id', 'step_key', 'status', 'sent_at', 'sent_to', 'reason', 'days_overdue'];

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime', 'days_overdue' => 'integer'];
    }
}
