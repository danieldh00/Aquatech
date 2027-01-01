<?php

namespace App\Domains\Website\Images;

use App\Domains\Website\Builder\Blocks;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** The alt text of a photo in the texts of one page, service or project. */
final class DescribePhotoRequest extends FormRequest
{
    /** As in the page builder, see Html. */
    private const int MAX_ALT = 300;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'in:paginas,diensten,projecten'],
            'id' => ['required', 'uuid'],
            'path' => ['required', 'string', 'regex:'.Blocks::IMAGE],
            'alt' => ['nullable', 'string', 'max:'.self::MAX_ALT],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['alt' => 'alt-tekst'];
    }

    public function alt(): string
    {
        return Str::squish($this->string('alt')->toString());
    }
}
