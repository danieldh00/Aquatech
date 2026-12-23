<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Articles\Media\PdfCheck;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The general terms as PDF (`file`), checked on its content (PdfCheck). */
final class QuoteTermsFileRequest extends FormRequest
{
    private string $bytes = '';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:'.QuoteTermsFiles::MAX_KILOBYTES]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file' => 'bestand'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $path = $this->file('file')?->getRealPath();
            $this->bytes = is_string($path) ? (string) file_get_contents($path) : '';
            $problem = PdfCheck::problem($this->bytes);
            if ($problem !== null) {
                $validator->errors()->add('file', (string) __('articles.'.$problem));
            }
        }];
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    /** The name of the attachment the customer gets: the uploaded name in plain characters. */
    public function fileName(): string
    {
        $name = (string) preg_replace('/\.pdf$/i', '', (string) $this->file('file')?->getClientOriginalName());
        $name = trim(mb_substr((string) preg_replace('/[^0-9A-Za-z._ -]+/', '-', $name), 0, 120), ' .-');

        return ($name !== '' ? $name : 'Algemene-voorwaarden').'.pdf';
    }
}
