<?php

namespace App\Domains\Articles\SubItems;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\Http\ArticleFields;
use App\Domains\Articles\Kind;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Judges the rows of the Subartikelen list with their manufacturer numbers (Melding: TAK-0643). A number that exists
 * anywhere in the catalogue (as manufacturer number or as article number of a supplier) never leads to a second article:
 * a loose article is linked, any other is only reported. The screen asks while typing, saving asks again under a lock.
 */
final class SubItemSheet
{
    private const array COLUMNS = [
        'id', 'code', 'name', 'manufacturer_code', 'is_group', 'group_id', 'archived_at', 'unit', 'vat_rate', 'revenue_group', 'sub_values', 'description', 'category_id', 'sub_sort',
    ];

    /** A shorter name says too little to call two articles alike. */
    private const int ALIKE_MIN = 4;

    /** @var array<string, string> the number each sub-article in the list gets, by article id */
    private array $given = [];

    /** @var array<string, list<Article>> articles by manufacturer number */
    private array $byNumber = [];

    /** @var array<string, list<Article>> articles by the article number of a supplier */
    private array $bySupplier = [];

    /** @var list<Article> articles without a number that may be the same as a new row */
    private array $alike = [];

    /** @var array<string, list<string>> article ids by old number */
    private array $aliases = [];

    /** @var array<string, Article> articles the user chose to link */
    private array $chosen = [];

    /** @var array<string, string> codes of the sub-articles of the group by option value (lower case) */
    private array $values = [];

    private ?Kind $kind = null;

    private string $attribute;

    public function __construct(private readonly Article $group)
    {
        $this->attribute = SubItemLinks::attributeOf($group);
    }

    /**
     * @param  list<SubItemRow>  $rows
     * @return list<SubItemJudgement>
     */
    public function judge(array $rows): array
    {
        $this->load($rows);
        $result = [];
        $numbers = [];
        $linked = [];
        $codes = [];
        foreach ($rows as $row) {
            $key = ManufacturerNumber::key($row->number);
            $judgement = match (true) {
                $key !== '' && isset($numbers[$key]) => self::refuse('sheet_twice'),
                $key === '' && trim($row->number) !== '' => self::refuse('sheet_number_invalid'),
                mb_strlen(ManufacturerNumber::clean($row->number)) > ManufacturerNumber::MAX => self::refuse('sheet_number_long', ['max' => ManufacturerNumber::MAX]),
                $row->id !== null => $this->judgeExisting($row, $key),
                default => $this->judgeNew($row, $key),
            };
            if ($key !== '') {
                $numbers[$key] = true;
            }
            // Two new rows must not take the same article, code or value either.
            if ($judgement->action === SubItemJudgement::LINK && $judgement->article !== null) {
                $judgement = isset($linked[$judgement->article->id]) ? self::refuse('sheet_linked_twice', ['code' => $judgement->article->code]) : $judgement;
                $linked[$judgement->article->id ?? ''] = true;
            }
            if ($judgement->action === SubItemJudgement::CREATE) {
                $code = Str::lower($judgement->code);
                $judgement = isset($codes[$code]) ? self::refuse('code_taken', ['code' => $judgement->code]) : $judgement;
                $codes[$code] = true;
            }
            if ($row->id === null && $judgement->saves()) {
                $this->values[Str::lower($row->value)] = $judgement->code !== '' ? $judgement->code : ($judgement->article->code ?? '');
            }
            $result[] = $judgement;
        }

        return $result;
    }

    private function judgeExisting(SubItemRow $row, string $key): SubItemJudgement
    {
        $others = array_values(array_filter($this->byNumber[$key] ?? [], fn (Article $article): bool => $article->id !== $row->id && ! $this->losesNumber($article, $key)));
        if ($others !== []) {
            return self::refuse('sheet_number_of_other', ['article' => self::label($others[0])], $others[0]);
        }
        $suppliers = array_values(array_filter($this->bySupplier[$key] ?? [], static fn (Article $article): bool => $article->id !== $row->id));
        // A wholesaler may use the same number for something else, so this only warns.
        $message = $suppliers === [] ? '' : ArticleText::get('sheet_supplier_number', ['article' => self::label($suppliers[0])]);

        return new SubItemJudgement(SubItemJudgement::SAVE, $message, $suppliers[0] ?? null);
    }

    private function judgeNew(SubItemRow $row, string $key): SubItemJudgement
    {
        if ($key === '') {
            return self::refuse('sheet_number_missing');
        }
        $found = [];
        foreach ([...$this->byNumber[$key] ?? [], ...$this->bySupplier[$key] ?? []] as $article) {
            if (! $this->losesNumber($article, $key)) {
                $found[$article->id] = $article;
            }
        }
        $found = array_values($found);
        if (count($found) > 1) {
            return self::refuse('sheet_number_of_more', ['articles' => implode(', ', array_map(static fn (Article $article): string => $article->code, array_slice($found, 0, 5)))]);
        }
        if ($found !== []) {
            return $this->link($found[0], $row, 'sheet_exists_linked');
        }
        if ($row->linkId !== null) {
            $article = $this->chosen[$row->linkId] ?? null;

            return $article === null ? self::refuse('sheet_link_gone') : $this->link($article, $row, 'sheet_linked');
        }
        $alike = $row->confirmed ? null : $this->alike($row, $key);
        if ($alike !== null) {
            $inThisGroup = $alike->group_id === $this->group->id;

            return new SubItemJudgement(
                SubItemJudgement::ASK,
                ArticleText::get($inThisGroup ? 'sheet_alike_here' : 'sheet_alike', ['article' => self::label($alike)]),
                $alike,
                linkable: $this->linkProblem($alike) === null,
            );
        }

        return $this->create($row);
    }

    private function create(SubItemRow $row): SubItemJudgement
    {
        if ($this->kind !== null) {
            if ($row->diameter === '' || $row->value === '') {
                return new SubItemJudgement(SubItemJudgement::INCOMPLETE, ArticleText::get('sheet_new_kind'));
            }
            $built = CodeRegistry::forKind($this->kind, $row->diameter, $row->thread, false);
            if (! isset($built['code'])) {
                return new SubItemJudgement(SubItemJudgement::REFUSE, $built['error'] ?? ArticleText::get('code_invalid'));
            }
            $code = $built['code'];
            $taken = $built['taken'] ?? false;
        } else {
            $code = $row->code;
            if ($code === '' || $row->value === '') {
                return new SubItemJudgement(SubItemJudgement::INCOMPLETE, ArticleText::get('sheet_new'));
            }
        }
        if (preg_match(ArticleCode::FREE_CODE_PATTERN, $code) !== 1) {
            return self::refuse('code_invalid');
        }
        if ($taken ?? CodeRegistry::taken($code)) {
            return self::refuse('code_taken', ['code' => $code]);
        }
        if (mb_strlen($this->nameOf($row)) > ArticleFields::NAME_MAX) {
            return self::refuse('sub_name_too_long', ['max' => ArticleFields::NAME_MAX]);
        }

        return $this->valueProblem($row) ?? new SubItemJudgement(SubItemJudgement::CREATE, ArticleText::get('sheet_new_ready'), code: $code);
    }

    /** The existing article comes under this main product, or the reason why it cannot. */
    private function link(Article $article, SubItemRow $row, string $message): SubItemJudgement
    {
        $problem = $this->linkProblem($article);
        if ($problem !== null) {
            return new SubItemJudgement(SubItemJudgement::REFUSE, $problem, $article);
        }
        if ($row->value === '') {
            return new SubItemJudgement(SubItemJudgement::INCOMPLETE, ArticleText::get('sheet_link_value', ['article' => self::label($article)]), $article);
        }
        // Found by the number of a supplier or chosen by the user: its own manufacturer number stays.
        if ($article->manufacturer_code !== '' && ManufacturerNumber::key($article->manufacturer_code) !== ManufacturerNumber::key($row->number)) {
            $message = 'sheet_linked_keeps';
        }

        return $this->valueProblem($row) ?? new SubItemJudgement(SubItemJudgement::LINK, ArticleText::get($message, ['article' => self::label($article), 'number' => $article->manufacturer_code]), $article, linkable: true);
    }

    private function linkProblem(Article $article): ?string
    {
        $label = ['article' => self::label($article)];

        return match (true) {
            $article->is_group => ArticleText::get('sheet_is_group', $label),
            $article->group_id === $this->group->id => ArticleText::get('sheet_in_list', $label),
            $article->group_id !== null => ArticleText::get('sheet_other_group', [...$label, 'group' => (string) $article->articleGroup?->name]),
            $article->archived_at !== null => ArticleText::get('sheet_archived', $label),
            $article->unit !== $this->group->unit || $article->vat_rate !== $this->group->vat_rate || $article->revenue_group !== $this->group->revenue_group => ArticleText::get('sheet_unlike', $label),
            default => null,
        };
    }

    private function valueProblem(SubItemRow $row): ?SubItemJudgement
    {
        $taken = $this->values[Str::lower($row->value)] ?? null;

        return match (true) {
            mb_strlen($row->value) > ArticleFields::VALUE_MAX => self::refuse('sheet_value_long', ['max' => ArticleFields::VALUE_MAX]),
            $taken !== null => self::refuse('sheet_value_taken', ['value' => $row->value, 'code' => $taken]),
            default => null,
        };
    }

    /** An article without a number with the same name, or with this number as its code or old number. */
    private function alike(SubItemRow $row, string $key): ?Article
    {
        $names = $this->plainNames($row);
        foreach ($this->alike as $article) {
            $sameNumber = ManufacturerNumber::key($article->code) === $key || in_array($article->id, $this->aliases[$key] ?? [], true);
            if (($sameNumber || in_array(self::plain($article->name), $names, true)) && ! isset($this->given[$article->id])) {
                return $article;
            }
        }

        return null;
    }

    /** The name of the new article: as typed, or the main product with the option value. */
    public function nameOf(SubItemRow $row): string
    {
        return $row->name !== '' ? $row->name : trim($this->group->name.' '.$row->value);
    }

    /** @return list<string> */
    private function plainNames(SubItemRow $row): array
    {
        $names = $row->name === '' && $row->value === '' ? [] : [self::plain($this->nameOf($row)), self::plain($this->group->name.' '.$row->value)];

        return array_values(array_unique(array_filter($names, fn (string $name): bool => mb_strlen($name) >= self::ALIKE_MIN && $name !== self::plain($this->group->name))));
    }

    /** A name without spaces, punctuation and capitals, so "S4 4/15" and "s4-4/15" are alike. */
    private static function plain(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($name));
    }

    /** Whether this article gets another number in the same list, so the number comes free. */
    private function losesNumber(Article $article, string $key): bool
    {
        return isset($this->given[$article->id]) && ManufacturerNumber::key($article->manufacturer_code) === $key && $this->given[$article->id] !== $key;
    }

    /** @param  list<SubItemRow>  $rows */
    private function load(array $rows): void
    {
        $keys = [];
        $names = [];
        $chosen = [];
        foreach ($rows as $row) {
            $key = ManufacturerNumber::key($row->number);
            if ($key !== '') {
                $keys[$key] = true;
            }
            if ($row->id !== null) {
                $this->given[$row->id] = $key;
            } else {
                $names = [...$names, ...$this->plainNames($row)];
                $chosen = [...$chosen, ...array_filter([$row->linkId])];
            }
        }
        $keys = array_map(strval(...), array_keys($keys));
        $this->loadNumbers($keys);
        foreach (ArticleAlias::query()->select(['article_id', 'alias'])->whereIn(self::raw(ManufacturerNumber::sqlKey('alias')), $keys)->get() as $alias) {
            $this->aliases[ManufacturerNumber::key($alias->alias)][] = $alias->article_id;
        }
        $this->alike = array_values(Article::query()->select(self::COLUMNS)->with('articleGroup:id,name')
            ->where('manufacturer_code', '')->where('is_group', false)
            ->where(fn ($query) => $query->whereIn(self::raw(ManufacturerNumber::sqlKey('code')), $keys)
                ->orWhereIn('id', array_merge(...array_values($this->aliases), ...[[]]))
                ->orWhereIn(self::raw("regexp_replace(lower(name), '[^a-z0-9]+', '', 'g')"), array_values(array_unique($names))))
            ->orderBy('code')->limit(200)->get()->all());
        foreach ($chosen === [] ? [] : Article::query()->select(self::COLUMNS)->with('articleGroup:id,name')->whereIn('id', $chosen)->get() as $article) {
            $this->chosen[$article->id] = $article;
        }
        foreach (Article::query()->select(['id', 'code', 'sub_values'])->where('group_id', $this->group->id)->get() as $sub) {
            $this->values[Str::lower((string) ($sub->sub_values[$this->attribute] ?? ''))] = $sub->code;
        }
        $this->kind = $this->group->sub_group_id === null ? null : Kind::query()->with('brand')->find($this->group->sub_group_id);
    }

    /** @param  list<string>  $keys */
    private function loadNumbers(array $keys): void
    {
        $suppliers = [];
        $links = ArticleSupplier::query()->leftJoin('article_supplier_packs as pack', 'pack.article_supplier_id', '=', 'article_suppliers.id')
            ->select(['article_suppliers.article_id', 'article_suppliers.supplier_sku', 'pack.supplier_sku as pack_sku'])
            ->where(fn ($query) => $query->whereIn(self::raw(ManufacturerNumber::sqlKey('article_suppliers.supplier_sku')), $keys)
                ->orWhereIn(self::raw(ManufacturerNumber::sqlKey('pack.supplier_sku')), $keys))->get();
        foreach ($links as $link) {
            foreach ([$link->supplier_sku, $link->getAttribute('pack_sku')] as $sku) {
                $key = is_string($sku) ? ManufacturerNumber::key($sku) : '';
                if (in_array($key, $keys, true)) {
                    $suppliers[$link->article_id][$key] = true;
                }
            }
        }
        $articles = Article::query()->select(self::COLUMNS)->with('articleGroup:id,name')
            ->where(fn ($query) => $query->where(fn ($own) => $own->where('manufacturer_code', '!=', '')->whereIn(self::raw(ManufacturerNumber::sqlKey('manufacturer_code')), $keys))
                ->orWhereIn('id', array_keys($suppliers)))->orderBy('code')->get();
        foreach ($articles as $article) {
            $own = ManufacturerNumber::key($article->manufacturer_code);
            if ($own !== '') {
                $this->byNumber[$own][] = $article;
            }
            foreach (array_keys($suppliers[$article->id] ?? []) as $key) {
                $this->bySupplier[$key][] = $article;
            }
        }
    }

    /** @param  literal-string  $sql */
    private static function raw(string $sql): Expression
    {
        return DB::raw($sql);
    }

    private static function label(Article $article): string
    {
        return $article->code.' '.$article->name;
    }

    /** @param  array<string, string|int>  $replace */
    private static function refuse(string $key, array $replace = [], ?Article $article = null): SubItemJudgement
    {
        return new SubItemJudgement(SubItemJudgement::REFUSE, ArticleText::get($key, $replace), $article);
    }
}
