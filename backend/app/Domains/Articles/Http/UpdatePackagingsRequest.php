<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Ean;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The packagings of an article (the list replaces the old one). A packaging holds a number of base units (`factor`),
 * or a number of another packaging in the list (`parent_code` + `parent_qty`), at most three levels deep. The factor
 * of a nested packaging is derived here, so all stock logic stays in the base unit.
 */
final class UpdatePackagingsRequest extends FormRequest
{
    /** @var list<array<string, mixed>> */
    private array $resolved = [];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $cents = ['nullable', 'integer', 'min:0', 'max:10000000000'];

        return [
            'packagings' => ['present', 'array', 'max:10'],
            'packagings.*' => ['array:id,code,name,parent_code,parent_qty,factor,sale_price_cents,business_price_cents,ean,audience,active,location'],
            'packagings.*.id' => ['nullable', 'uuid'],
            'packagings.*.code' => ['required', 'string', 'regex:/^[A-Za-z0-9._-]{1,40}$/'],
            'packagings.*.name' => ['required', 'string', 'max:60'],
            'packagings.*.parent_code' => ['nullable', 'string', 'max:40'],
            'packagings.*.parent_qty' => ['nullable', 'integer', 'min:2', 'max:100000'],
            'packagings.*.factor' => ['nullable', 'integer', 'min:2', 'max:1000000'],
            'packagings.*.sale_price_cents' => $cents,
            'packagings.*.business_price_cents' => $cents,
            'packagings.*.ean' => ['nullable', 'string', 'max:20'],
            'packagings.*.audience' => ['required', 'string', Rule::in(ArticlePackaging::AUDIENCES)],
            'packagings.*.active' => ['nullable', 'boolean'],
            'packagings.*.location' => ['nullable', 'string', 'max:60'],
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
                if ($this->article()->is_group) {
                    $validator->errors()->add('packagings', ArticleText::get('not_for_group'));

                    return;
                }
                $problem = $this->resolve();
                if ($problem !== null) {
                    $validator->errors()->add('packagings', $problem);
                }
            },
        ];
    }

    /** Reads the list, follows the nesting and checks EAN codes. Returns a Dutch problem or null. */
    private function resolve(): ?string
    {
        $rows = [];
        foreach ($this->array('packagings') as $row) {
            if (! is_array($row)) {
                continue;
            }
            $code = Str::upper(self::text($row['code'] ?? ''));
            if (isset($rows[$code])) {
                return ArticleText::get('packaging_code_double', ['code' => $code]);
            }
            $rows[$code] = $row;
        }

        $factors = [];
        foreach ($rows as $code => $row) {
            $factor = 1;
            $current = (string) $code;
            for ($depth = 1; ; $depth++) {
                if ($depth > ArticlePackaging::MAX_LEVELS) {
                    return ArticleText::get('packaging_nesting');
                }
                $parent = Str::upper(self::text($rows[$current]['parent_code'] ?? ''));
                if ($parent === '') {
                    $own = $rows[$current]['factor'] ?? null;
                    if (! is_int($own)) {
                        return ArticleText::get('packaging_factor', ['code' => $current]);
                    }
                    $factor *= $own;
                    break;
                }
                if (! isset($rows[$parent])) {
                    return ArticleText::get('packaging_parent_unknown', ['code' => $current]);
                }
                $quantity = $rows[$current]['parent_qty'] ?? null;
                if (! is_int($quantity)) {
                    return ArticleText::get('packaging_factor', ['code' => $current]);
                }
                $factor *= $quantity;
                $current = $parent;
            }
            $factors[$code] = $factor;
        }

        $eans = [];
        foreach ($rows as $code => $row) {
            $ean = null;
            $raw = trim(self::text($row['ean'] ?? ''));
            if ($raw !== '') {
                $ean = Ean::clean($raw);
                if ($ean === null) {
                    return ArticleText::get('ean_invalid');
                }
                if (isset($eans[$ean]) || $ean === $this->article()->ean || ArticleFields::eanTaken($ean, $this->article()->id, $this->article()->id)) {
                    return ArticleText::get('ean_taken');
                }
                $eans[$ean] = true;
            }
            $parent = Str::upper(self::text($row['parent_code'] ?? ''));
            $id = Str::lower(self::text($row['id'] ?? ''));
            $this->resolved[] = [
                'id' => $id === '' ? null : $id,
                'code' => (string) $code,
                'name' => trim(self::text($row['name'] ?? '')),
                'parent_code' => $parent === '' ? null : $parent,
                'parent_qty' => $parent === '' ? null : ($row['parent_qty'] ?? null),
                'factor' => $factors[$code],
                'sale_price_cents' => is_int($row['sale_price_cents'] ?? null) ? $row['sale_price_cents'] : null,
                'business_price_cents' => is_int($row['business_price_cents'] ?? null) ? $row['business_price_cents'] : null,
                'ean' => $ean,
                'audience' => self::text($row['audience'] ?? 'iedereen'),
                'active' => filter_var($row['active'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'location' => trim(self::text($row['location'] ?? '')),
            ];
        }

        return null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * The packagings with their derived factor, in the order given. Only after validation.
     *
     * @return list<array<string, mixed>>
     */
    public function packagings(): array
    {
        return $this->resolved;
    }

    public function article(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }
}
