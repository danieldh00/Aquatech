<?php

namespace App\Domains\Website\Images;

use App\Domains\Website\Builder\Blocks;
use Illuminate\Foundation\Http\FormRequest;

/** A photo of the website, by its path inside /storage/. */
class PhotoPathRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['path' => ['required', 'string', 'regex:'.Blocks::IMAGE]];
    }

    public function photoPath(): string
    {
        return $this->string('path')->toString();
    }
}
