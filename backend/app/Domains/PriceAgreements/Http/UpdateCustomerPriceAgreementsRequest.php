<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleDirectory;
use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\CustomerAgreements;
use App\Domains\PriceAgreements\CustomerPriceAgreement;
use App\Domains\PriceAgreements\PriceAgreementText;
use App\Domains\PriceAgreements\PriceGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The price group and the full list of custom agreements of a business customer. A line targets a category
 * (category_id) or an article (article_code); kind korting/opslag takes value_bp, netto takes net_price_cents.
 *
 * @phpstan-import-type AgreementInput from CustomerAgreements
 */
final class UpdateCustomerPriceAgreementsRequest extends FormRequest
{
    /** @var array<string, string> article id by code in capitals, filled by after() */
    private array $articleIds = [];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'price_group_id' => ['present', 'nullable', 'uuid'],
            'agreements' => ['present', 'array', 'max:'.CustomerAgreements::MAX_LINES],
            'agreements.*' => ['array:category_id,article_code,kind,value_bp,net_price_cents,project,valid_until,note'],
            'agreements.*.category_id' => ['nullable', 'uuid'],
            'agreements.*.article_code' => ['nullable', 'string', 'max:60'],
            'agreements.*.kind' => ['required', Rule::in(CustomerPriceAgreement::KINDS)],
            'agreements.*.value_bp' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'agreements.*.net_price_cents' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'agreements.*.project' => ['nullable', 'string', 'max:120'],
            'agreements.*.valid_until' => ['nullable', 'date_format:Y-m-d'],
            'agreements.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'price_group_id' => 'prijsgroep', 'agreements.*.category_id' => 'categorie', 'agreements.*.article_code' => 'artikelcode',
            'agreements.*.kind' => 'soort', 'agreements.*.value_bp' => 'percentage', 'agreements.*.net_price_cents' => 'nettoprijs',
            'agreements.*.project' => 'project', 'agreements.*.valid_until' => 'geldig t/m', 'agreements.*.note' => 'notitie',
        ];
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
            $customer = $this->route('customer');
            if ($customer instanceof Customer && $customer->customer_group !== 'zakelijk') {
                $validator->errors()->add('price_group_id', PriceAgreementText::get('not_business'));

                return;
            }
            $groupId = $this->priceGroupId();
            if ($groupId !== null && ! PriceGroup::query()->whereKey($groupId)->exists()) {
                $validator->errors()->add('price_group_id', PriceAgreementText::get('group_unknown'));
            }
            $this->checkLines($validator);
        }];
    }

    private function checkLines(Validator $validator): void
    {
        $lines = $this->lines();
        $codes = array_values(array_filter(array_column($lines, 'article_code'), fn ($code): bool => is_string($code) && $code !== ''));
        $this->articleIds = [];
        if ($codes !== []) {
            foreach (Article::query()->select(['id', 'code'])->whereIn(DB::raw('upper(code)'), $codes)->where('is_group', false)->get() as $article) {
                $this->articleIds[mb_strtoupper($article->code)] = $article->id;
            }
        }
        $categories = app(ArticleDirectory::class)->categories();
        foreach ($lines as $index => $line) {
            $code = $line['article_code'];
            $hasCategory = $line['category_id'] !== null;
            if (($code === null) === ! $hasCategory) {
                $validator->errors()->add("agreements.{$index}.category_id", PriceAgreementText::get('target_required'));

                continue;
            }
            if ($hasCategory && ! isset($categories[(string) $line['category_id']])) {
                $validator->errors()->add("agreements.{$index}.category_id", PriceAgreementText::get('category_unknown'));
            }
            if ($code !== null && ! isset($this->articleIds[$code])) {
                $validator->errors()->add("agreements.{$index}.article_code", PriceAgreementText::get('article_unknown', ['code' => $code]));
            }
            if ($line['kind'] === CustomerPriceAgreement::NET) {
                if ($code === null) {
                    $validator->errors()->add("agreements.{$index}.kind", PriceAgreementText::get('net_needs_article'));
                } elseif ($line['net_price_cents'] === null) {
                    $validator->errors()->add("agreements.{$index}.net_price_cents", __('validation.required', ['attribute' => 'nettoprijs']));
                }
            } else {
                $max = $line['kind'] === CustomerPriceAgreement::DISCOUNT ? 9000 : 10000;
                if ($line['value_bp'] === null || $line['value_bp'] > $max) {
                    $validator->errors()->add("agreements.{$index}.value_bp", __('validation.between.numeric', ['attribute' => 'percentage', 'min' => '0,01', 'max' => (string) ($max / 100)]));
                }
            }
        }
    }

    public function priceGroupId(): ?string
    {
        $value = $this->input('price_group_id');

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The lines as typed, normalized (code in capitals, empty text as null).
     *
     * @return list<array{category_id: string|null, article_code: string|null, kind: string, value_bp: int|null, net_price_cents: int|null, project: string|null, valid_until: string|null, note: string|null}>
     */
    private function lines(): array
    {
        $text = static function (mixed $value): ?string {
            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        };
        $number = static fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null;
        $lines = [];
        foreach ((array) $this->input('agreements', []) as $line) {
            if (! is_array($line)) {
                continue;
            }
            $code = $text($line['article_code'] ?? null);
            $lines[] = [
                'category_id' => $text($line['category_id'] ?? null),
                'article_code' => $code === null ? null : mb_strtoupper($code),
                'kind' => (string) $text($line['kind'] ?? null),
                'value_bp' => $number($line['value_bp'] ?? null),
                'net_price_cents' => $number($line['net_price_cents'] ?? null),
                'project' => $text($line['project'] ?? null),
                'valid_until' => $text($line['valid_until'] ?? null),
                'note' => $text($line['note'] ?? null),
            ];
        }

        return $lines;
    }

    /**
     * The validated lines as rows to store.
     *
     * @return list<AgreementInput>
     */
    public function agreements(): array
    {
        $rows = [];
        foreach ($this->lines() as $line) {
            $net = $line['kind'] === CustomerPriceAgreement::NET;
            $rows[] = [
                'category_id' => $line['article_code'] === null ? $line['category_id'] : null,
                'article_id' => $line['article_code'] === null ? null : ($this->articleIds[$line['article_code']] ?? null),
                'kind' => $line['kind'],
                'value_bp' => $net ? null : $line['value_bp'],
                'net_price_cents' => $net ? $line['net_price_cents'] : null,
                'project' => $line['project'],
                'valid_until' => $line['valid_until'],
                'note' => $line['note'],
            ];
        }

        return $rows;
    }
}
