<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Inquiries\Inquiry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * An aanvraag that a site passes on (Melding: TAK-0622). The site checked its form already and the visitor is gone, so a
 * long name or phone number is cut off instead of refused, and a photo we cannot keep is left out.
 */
final class ReceiveInquiryRequest extends FormRequest
{
    /** Days a site may be late; an older or future moment counts as now. */
    private const int DAYS_LATE = 60;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'regex:/^[A-Za-z0-9._:-]{1,64}$/'],
            'kind' => ['required', 'string', Rule::in(array_diff(array_keys(Inquiry::KINDS), [Inquiry::MAIL]))],
            'name' => ['required', 'string', 'max:1000'],
            'email' => ['required', 'string', 'email:rfc,filter', 'max:254'],
            'phone' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'reference' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:20000'],
            'sent_at' => ['nullable', 'date'],
            // One that is too large or no photo is left out (InquiryPhoto::typeOf), and the message still arrives.
            'photo' => ['nullable', 'file'],
        ];
    }

    public function key(): string
    {
        return $this->string('key')->toString();
    }

    /**
     * @return array{kind: string, name: string, email: string, phone: string, address: string, reference: string, message: string}
     */
    public function inquiry(): array
    {
        return [
            'kind' => $this->string('kind')->toString(),
            'name' => $this->line('name', 120),
            'email' => mb_strtolower($this->line('email', 254)),
            'phone' => $this->line('phone', 40),
            'address' => $this->line('address', 255),
            'reference' => $this->line('reference', 40),
            'message' => $this->text('message'),
        ];
    }

    /** When the visitor sent it, which can be earlier when the Hub was away. */
    public function sentAt(): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        $sent = $this->filled('sent_at') ? CarbonImmutable::parse($this->string('sent_at')->toString()) : $now;

        return $sent->isAfter($now) || $sent->isBefore($now->subDays(self::DAYS_LATE)) ? $now : $sent;
    }

    public function photoBytes(): ?string
    {
        $photo = $this->file('photo');
        $bytes = $photo instanceof UploadedFile ? $photo->getContent() : '';

        return $bytes === '' ? null : $bytes;
    }

    private function line(string $field, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $this->text($field))), 0, $max);
    }

    /** Without broken characters, which would empty the whole field, and without control characters, which PostgreSQL or a screen cannot hold; line breaks stay. */
    private function text(string $field): string
    {
        $text = (string) preg_replace('/\r\n?/', "\n", mb_scrub($this->string($field)->toString(), 'UTF-8'));

        return trim((string) preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', ' ', $text));
    }
}
