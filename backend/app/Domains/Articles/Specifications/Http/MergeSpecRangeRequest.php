<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Specifications\SpecAttribute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Two number attributes with the same unit and the name of the range they become (Melding: TAK-0640). Without `fingerprint` it
 * is a preview; with the one of that preview it is the join itself.
 */
final class MergeSpecRangeRequest extends FormRequest
{
    private ?SpecAttribute $low = null;

    private ?SpecAttribute $high = null;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'low' => ['required', 'uuid'],
            'high' => ['required', 'uuid', 'different:low'],
            'name' => ['required', 'string', 'max:80'],
            'fingerprint' => ['nullable', 'string', 'size:64'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                foreach (['low', 'high'] as $field) {
                    $this->{$field} = SpecAttribute::query()->whereKey($this->string($field)->toString())->where('type', SpecAttribute::NUMBER)->first();
                    if ($this->{$field} === null) {
                        $validator->errors()->add($field, ArticleText::get('spec_merge_number_only'));
                    }
                }
                if ($this->low === null || $this->high === null) {
                    return;
                }
                if (mb_strtolower($this->low->unit) !== mb_strtolower($this->high->unit)) {
                    $validator->errors()->add('high', ArticleText::get('spec_merge_other_unit'));
                }
                if (SpecAttribute::query()->whereRaw('lower(name) = ? and lower(unit) = ?', [mb_strtolower($this->name()), mb_strtolower($this->low->unit)])->whereKeyNot($this->low->id)->whereKeyNot($this->high->id)->exists()) {
                    $validator->errors()->add('name', ArticleText::get('spec_attribute_taken'));
                }
            },
        ];
    }

    public function low(): SpecAttribute
    {
        return $this->low ?? throw new \LogicException('Only after validation.');
    }

    public function high(): SpecAttribute
    {
        return $this->high ?? throw new \LogicException('Only after validation.');
    }

    public function name(): string
    {
        return $this->string('name')->squish()->toString();
    }

    public function fingerprint(): string
    {
        return $this->string('fingerprint')->toString();
    }
}
