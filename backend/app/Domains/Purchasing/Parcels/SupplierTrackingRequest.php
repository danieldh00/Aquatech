<?php

namespace App\Domains\Purchasing\Parcels;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The parcels a supplier sends (Melding: TAK-0650): one to ten https links, each with the tracking number when the link does
 * not hold it (Melding: TAK-0649). The messages are English, as the page is.
 */
final class SupplierTrackingRequest extends FormRequest
{
    public const int MAX_PARCELS = 10;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'parcels' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_PARCELS], 'parcels.*' => ['required', 'array:link,number'],
            'parcels.*.link' => ['required', 'string', 'max:'.TrackingLink::MAX], 'parcels.*.number' => ['nullable', 'string', 'max:60'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'parcels.required' => 'Paste at least one tracking link.', 'parcels.max' => 'You can send at most '.self::MAX_PARCELS.' parcels at once.', 'parcels.*' => 'Paste at least one tracking link.',
            'parcels.*.link.required' => 'Paste a tracking link.', 'parcels.*.link.string' => 'This is not a valid link.', 'parcels.*.link.max' => 'This link is too long.', 'parcels.*.number.*' => 'This is not a tracking number.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->rows() as $index => $row) {
                if ($row['url'] === null) {
                    $validator->errors()->add('parcels.'.$index.'.link', 'This is not a valid link. It must start with https://');
                } elseif ($row['number'] === '') {
                    $validator->errors()->add('parcels.'.$index.'.number', match (true) {
                        TrackingLink::mailCode($row['typed']) => 'This is a code from an email, not a tracking number. Open the link: the tracking number is on that page.',
                        $row['typed'] !== '' => 'This is not a tracking number. It has 5 to 50 letters and digits.',
                        default => 'We cannot find the tracking number in this link. Please enter it here.',
                    });
                }
            }
        }];
    }

    /** @return list<array{url: string, number: string, carrier: string}> */
    public function parcels(): array
    {
        return array_map(static fn (array $row): array => ['url' => (string) $row['url'], 'number' => $row['number'], 'carrier' => $row['carrier']], $this->rows());
    }

    /**
     * What is sent, with the number and the carrier that are read from it. A typed number wins: the supplier knows it.
     *
     * @return list<array{url: string|null, number: string, carrier: string, typed: string}>
     */
    private function rows(): array
    {
        $rows = [];
        foreach (array_values($this->array('parcels')) as $parcel) {
            $text = static fn (string $key): string => is_array($parcel) && is_string($parcel[$key] ?? null) ? trim($parcel[$key]) : '';
            $typed = $text('number');
            $url = TrackingLink::clean($text('link'));
            $read = $url === null ? ['number' => '', 'carrier' => ''] : TrackingLink::read($url, TrackingLink::number($typed));
            $rows[] = ['url' => $url, 'number' => $typed === '' ? $read['number'] : TrackingLink::number($typed), 'carrier' => $read['carrier'], 'typed' => $typed];
        }

        return $rows;
    }
}
