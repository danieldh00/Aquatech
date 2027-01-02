<?php

namespace App\Domains\Stock\Http;

use App\Domains\Stock\Booking\BulkBooking;
use App\Domains\Stock\StockText;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Check or book stock for many articles (Melding: TAK-0322): the lines of the page as JSON `rows`, or the filled-in
 * Excel file (multipart `file`). Without apply only the check comes back.
 *
 * @phpstan-import-type BookRow from BulkBooking
 */
final class BulkBookRequest extends FormRequest
{
    /** Booking a receipt is part of Bewerken; a correction, write-off or count takes the extra action (Melding: TAK-0350), and adding freight needs the purchase prices too. */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($this->input('kind') === BulkBooking::RECEIPT) {
            return true;
        }

        return $user instanceof User && $user->hasRight('voorraad.correctie')
            && ($this->input('kind') !== BulkBooking::TRANSPORT || ! SensitiveData::hides(SensitiveData::PURCHASE, $user));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(BulkBooking::KINDS)],
            'reason' => ['nullable', 'string', Rule::in(BulkBooking::REASONS)],
            'note' => ['nullable', 'string', 'max:200'],
            'file' => ['required_without:rows', 'file', 'max:4096'],
            'rows' => ['required_without:file', 'array', 'min:1', 'max:'.BulkBooking::MAX_ROWS],
            'rows.*' => ['array'],
            'rows.*.code' => ['nullable', 'string', 'max:60'],
            'rows.*.quantity' => ['nullable', 'max:40'],
            'rows.*.cost_price' => ['nullable', 'max:40'],
            'batch' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{8,64}$/'],
            'apply' => ['nullable', 'boolean'],
            'skip_errors' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && $this->kind() === BulkBooking::WRITE_OFF && $this->reason() === '') {
                    $validator->errors()->add('reason', StockText::get('book_reason'));
                }
            },
        ];
    }

    public function kind(): string
    {
        return $this->string('kind')->toString();
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }

    public function note(): string
    {
        return $this->string('note')->trim()->toString();
    }

    /**
     * @return list<BookRow>
     */
    public function rows(): array
    {
        $rows = [];
        $input = $this->input('rows');
        foreach (is_array($input) ? $input : [] as $row) {
            $cells = is_array($row) ? $row : [];
            $rows[] = [
                'code' => self::text($cells['code'] ?? null),
                'quantity' => self::text($cells['quantity'] ?? null),
                'cost_price' => self::text($cells['cost_price'] ?? null),
                'transport' => '',
                'supplier_code' => '',
                'manufacturer_code' => '',
                'min_qty' => '',
                'max_qty' => '',
                'order_qty' => '',
                'supplier' => '',
            ];
        }

        return $rows;
    }

    /** The uploaded Excel file as bytes, or null when the rows came as JSON. */
    public function fileBytes(): ?string
    {
        $file = $this->file('file');

        return $file === null || is_array($file) ? null : (string) file_get_contents($file->getRealPath());
    }

    /** Key of one booking attempt; the same key again books nothing twice (Melding: TAK-0333). */
    public function batch(): ?string
    {
        $batch = $this->string('batch')->toString();

        return $batch === '' ? null : $batch;
    }

    public function applies(): bool
    {
        return $this->boolean('apply');
    }

    public function skipErrors(): bool
    {
        return $this->boolean('skip_errors');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : '';
    }
}
