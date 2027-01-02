<?php

namespace App\Domains\Stock\Files\Http;

use App\Domains\Stock\Files\StockFile;
use App\Domains\Stock\Files\StockFileCheck;
use App\Domains\Stock\StockText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** One file for a receipt, order or freight invoice, with its block and what it is. */
final class StoreStockFileRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $block = $this->input('block');

        return [
            'block' => ['required', 'string', Rule::in(array_keys(StockFile::KINDS))],
            'kind' => ['required', 'string', Rule::in(StockFile::KINDS[is_string($block) ? $block : ''] ?? [])],
            'file' => ['required', 'file', 'max:'.StockFileCheck::MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['file.max' => StockText::get('file_size'), 'file.uploaded' => StockText::get('file_size')];
    }

    /** The bytes of the uploaded file; empty when it cannot be read. */
    public function bytes(): string
    {
        $path = $this->file('file')?->getRealPath();
        $bytes = is_string($path) ? file_get_contents($path) : false;

        return is_string($bytes) ? $bytes : '';
    }

    public function originalName(): string
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file->getClientOriginalName() : '';
    }
}
