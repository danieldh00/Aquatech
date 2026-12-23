<?php

namespace App\Domains\Articles\Conversion;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\Brand;
use App\Domains\Articles\CodeChange\CodeChange;
use App\Domains\Articles\Kind;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Converts existing articles to speaking codes (ADR 0023, step 3): BRAND.KIND.DIAMETER.THREAD. A proposal reads kind,
 * diameter and thread from the name; applying gives the article its kind, brand and new code and keeps the old code as
 * an old number, so searches and old documents still find it. An issued code never changes again. A line that does not
 * hold (no kind, taken or double code) is reported and skipped; the rest goes through.
 *
 * @phpstan-type Taken array{codes: array<string, string>, aliases: array<string, true>}
 * @phpstan-type Built array{code?: string, error?: string, status?: string}
 */
final class CodeConversion
{
    /** Most articles in one proposal and in one apply. */
    public const int MAX_ROWS = 1000;

    public function __construct(private readonly Tenancy $tenancy, private readonly CodeChange $codeChange) {}

    /**
     * One series of proposals: at most MAX_ROWS articles without a kind, in code order, starting after the code `$after`
     * (the `next_after` of the previous series) so rows that cannot be converted do not block the ones behind them.
     *
     * @return array{items: list<array<string, mixed>>, converted: int, open: int, next_after: string|null, kinds: list<array{id: string, label: string}>}
     */
    public function proposals(?string $after = null): array
    {
        [$brands, $kinds] = $this->groups();
        $taken = $this->taken();
        $query = Article::query()->whereNull('sub_group_id')->whereNull('archived_at');
        $open = (clone $query)->count();
        if ($after !== null && $after !== '') {
            $query->where('code', '>', $after);
        }
        $rows = $query->select(['id', 'code', 'name', 'is_group', 'group_id', 'sub_values'])->orderBy('code')->limit(self::MAX_ROWS)->get();
        $batch = [];
        $items = [];
        foreach ($rows as $row) {
            $text = CodeReading::normalize($row->name.' '.implode(' ', array_map(strval(...), $row->sub_values)));
            $kind = CodeReading::kind($text, $kinds, $brands);
            $item = [
                'id' => $row->id, 'code' => $row->code, 'name' => $row->name, 'is_group' => $row->is_group, 'is_sub_item' => $row->group_id !== null,
                'sub_group_id' => $kind['id'] ?? '', 'diameter' => '', 'thread' => '', 'new_code' => '', 'status' => 'geen_soort', 'note' => 'Geen soort herkend in de naam; kies er een.',
            ];
            if ($kind !== null) {
                $diameter = $row->is_group ? '' : CodeReading::diameter($text);
                $thread = $row->is_group ? '' : CodeReading::thread($text);
                $built = $this->build($kind, $brands, $row->is_group, $diameter, $thread, $row->id, $row->code, $taken, $batch);
                $item = [...$item, 'diameter' => $diameter, 'thread' => $thread, 'new_code' => $built['code'] ?? '', 'status' => isset($built['code']) ? 'klaar' : ($built['status'] ?? 'fout'), 'note' => $built['error'] ?? ''];
                if (isset($built['code'])) {
                    $batch[Str::lower($built['code'])] = $row->id;
                }
            }
            $items[] = $item;
        }

        $brandCodes = array_column($brands, 'code', 'id');
        $options = array_map(static fn (array $kind): array => [
            'id' => $kind['id'],
            'label' => implode('.', array_filter([$kind['main_group_id'] === null ? '' : ($brandCodes[$kind['main_group_id']] ?? ''), $kind['code']], static fn (string $part): bool => $part !== '')).' – '.$kind['name'],
        ], $kinds);

        $next = count($rows) === self::MAX_ROWS ? $rows->last()?->code : null;

        return ['items' => $items, 'converted' => Article::query()->whereNotNull('sub_group_id')->count(), 'open' => $open, 'next_after' => $next, 'kinds' => $options];
    }

    /**
     * Converts the confirmed lines in one transaction; each line is checked again against the current codes.
     *
     * @param  list<array{id: string, sub_group_id: string, diameter: string, thread: string}>  $lines
     * @return array{converted: int, results: list<array<string, mixed>>}
     */
    public function apply(array $lines): array
    {
        return DB::transaction(function () use ($lines): array {
            // One conversion at a time per organisation: the taken codes below are read after the lock, so two
            // applies cannot both hand out the same code.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['article-code-conversion:'.$this->tenancy->id()]);
            [$brands, $kinds] = $this->groups();
            $taken = $this->taken();
            $batch = [];
            $results = [];
            foreach ($lines as $line) {
                $article = Article::query()->select(['id', 'code', 'is_group', 'sub_group_id'])->whereKey($line['id'])->lockForUpdate()->first();
                $kind = null;
                foreach ($kinds as $candidate) {
                    if ($candidate['id'] === $line['sub_group_id']) {
                        $kind = $candidate;
                    }
                }
                $thread = ArticleCode::threadCode($line['thread']);
                if ($article === null) {
                    $results[] = self::rejected($line['id'], 'Artikel niet gevonden.', 'fout');

                    continue;
                }
                if ($article->sub_group_id !== null) {
                    $results[] = self::rejected($line['id'], 'Dit artikel heeft al een soort en een uitgegeven code.', 'al_omgezet');

                    continue;
                }
                if ($kind === null) {
                    $results[] = self::rejected($line['id'], 'Kies een soort.', 'geen_soort');

                    continue;
                }
                if (isset($thread['error'])) {
                    $results[] = self::rejected($line['id'], $thread['error'], 'fout');

                    continue;
                }
                $built = $this->build($kind, $brands, $article->is_group, trim($line['diameter']), $thread['code'] ?? '', $article->id, $article->code, $taken, $batch);
                if (! isset($built['code'])) {
                    $results[] = self::rejected($line['id'], $built['error'] ?? 'De code kan niet worden gemaakt.', $built['status'] ?? 'fout');

                    continue;
                }
                $batch[Str::lower($built['code'])] = $article->id;
                $oldCode = $article->code;
                $article->forceFill(['code' => $built['code'], 'main_group_id' => $kind['main_group_id'], 'sub_group_id' => $kind['id']])->save();
                $result = ['id' => $line['id'], 'ok' => true, 'code' => $built['code'], 'old_code' => $oldCode];
                if ($oldCode !== $built['code']) {
                    if (isset($taken['aliases'][Str::lower($oldCode)])) {
                        $result['warning'] = 'De oude code '.$oldCode.' was al een zoeknaam van een ander artikel en is niet bewaard.';
                    } else {
                        $article->aliases()->create(['alias' => $oldCode, 'kind' => 'oud']);
                        $taken['aliases'][Str::lower($oldCode)] = true;
                    }
                    $taken['codes'][Str::lower($built['code'])] = $article->id;
                    $this->codeChange->followOpenDocuments($article->id, $oldCode, $built['code']);
                }
                $results[] = $result;
            }

            return ['converted' => count(array_filter($results, static fn (array $result): bool => $result['ok'])), 'results' => $results];
        });
    }

    /**
     * The result of a line that was not converted.
     *
     * @return array{id: string, ok: false, error: string, status: string}
     */
    private static function rejected(string $id, string $error, string $status): array
    {
        return ['id' => $id, 'ok' => false, 'error' => $error, 'status' => $status];
    }

    /**
     * The code for a line and whether it is free.
     *
     * @param  array{id: string, code: string, name: string, main_group_id: string|null}  $kind
     * @param  list<array{id: string, code: string, name: string}>  $brands
     * @param  Taken  $taken
     * @param  array<string, string>  $batch  codes given earlier in this round (code => article id)
     * @return Built
     */
    private function build(array $kind, array $brands, bool $isGroup, string $diameter, string $thread, string $articleId, string $oldCode, array $taken, array $batch): array
    {
        $brand = '';
        foreach ($brands as $candidate) {
            if ($candidate['id'] === $kind['main_group_id']) {
                $brand = $candidate['code'];
            }
        }
        if (! $isGroup && $diameter === '') {
            return ['error' => 'Vul een diameter in.', 'status' => 'geen_diameter'];
        }
        $built = ArticleCode::build($brand, $kind['code'], $isGroup ? '' : $diameter, $isGroup ? '' : $thread);
        if (! isset($built['code'])) {
            return ['error' => $built['error'] ?? 'De code kan niet worden gemaakt.', 'status' => 'fout'];
        }
        $key = Str::lower($built['code']);
        if (isset($taken['codes'][$key]) && $taken['codes'][$key] !== $articleId) {
            return ['error' => 'De code '.$built['code'].' is al van een ander artikel.', 'status' => 'bezet'];
        }
        if (isset($taken['aliases'][$key]) && $key !== Str::lower($oldCode)) {
            return ['error' => 'De code '.$built['code'].' is een oud nummer van een ander artikel.', 'status' => 'bezet'];
        }
        if (isset($batch[$key]) && $batch[$key] !== $articleId) {
            return ['error' => 'De code '.$built['code'].' komt in dit voorstel twee keer voor.', 'status' => 'dubbel'];
        }

        return ['code' => $built['code']];
    }

    /**
     * The active brands and kinds.
     *
     * @return array{0: list<array{id: string, code: string, name: string}>, 1: list<array{id: string, code: string, name: string, main_group_id: string|null}>}
     */
    private function groups(): array
    {
        $brands = Brand::query()->select(['id', 'code', 'name'])->whereNull('archived_at')->orderBy('sort')->orderBy('code')->get()
            ->map(static fn (Brand $brand): array => ['id' => $brand->id, 'code' => $brand->code, 'name' => $brand->name])->all();
        $kinds = Kind::query()->select(['id', 'code', 'name', 'main_group_id'])->whereNull('archived_at')->orderBy('sort')->orderBy('code')->get()
            ->map(static fn (Kind $kind): array => ['id' => $kind->id, 'code' => $kind->code, 'name' => $kind->name, 'main_group_id' => $kind->main_group_id])->all();

        return [array_values($brands), array_values($kinds)];
    }

    /**
     * Every code and old number in use, without capitals.
     *
     * @return Taken
     */
    private function taken(): array
    {
        $codes = [];
        foreach (Article::query()->select(['id', 'code'])->get() as $article) {
            $codes[Str::lower($article->code)] = $article->id;
        }
        $aliases = [];
        foreach (ArticleAlias::query()->select(['alias'])->get() as $alias) {
            $aliases[Str::lower($alias->alias)] = true;
        }

        return ['codes' => $codes, 'aliases' => $aliases];
    }
}
