<?php

namespace App\Domains\Articles\SubItems;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the rows of the Subartikelen list in one go (Melding: TAK-0643): all of them, or none when one row cannot be saved.
 * The rows are judged again under a lock on the main product.
 */
final readonly class SubItemSheetWriter
{
    public function __construct(private SubItemLinks $links, private NewSubItem $newSubItem) {}

    /**
     * @param  list<SubItemRow>  $rows
     * @return array{numbers: int, linked: int, created: int}
     */
    public function save(Article $article, array $rows, string $actorId): array
    {
        try {
            return DB::transaction(function () use ($article, $rows, $actorId): array {
                $group = Article::query()->lockForUpdate()->findOrFail($article->id);
                $sheet = new SubItemSheet($group);
                $judgements = $sheet->judge($rows);
                $this->refuseWhenOneFails($judgements);

                return $this->write($group, $sheet, $rows, $judgements, $actorId);
            });
        } catch (UniqueConstraintViolationException) {
            // Someone else used one of these numbers or codes at the same moment.
            throw ValidationException::withMessages(['rows' => ArticleText::get('sheet_changed')]);
        }
    }

    /**
     * @param  list<SubItemRow>  $rows
     * @param  list<SubItemJudgement>  $judgements
     * @return array{numbers: int, linked: int, created: int}
     */
    private function write(Article $group, SubItemSheet $sheet, array $rows, array $judgements, string $actorId): array
    {
        $attribute = SubItemLinks::attributeOf($group);
        $order = array_map(static fn (Article $sub): string => $sub->id, SubItemLinks::ordered(array_values($group->subItems()->get(['id', 'code', 'sub_sort'])->all())));
        $existing = array_values(array_filter(array_map(static fn (SubItemRow $row): ?string => $row->id, $rows)));
        // First empty: two sub-articles may swap their numbers.
        Article::query()->whereIn('id', $existing)->update(['manufacturer_code' => '']);
        $done = ['numbers' => count($existing), 'linked' => 0, 'created' => 0];
        foreach ($rows as $index => $row) {
            $number = ManufacturerNumber::clean($row->number);
            $judgement = $judgements[$index];
            if ($row->id !== null) {
                Article::query()->whereKey($row->id)->update(['manufacturer_code' => $number]);

                continue;
            }
            if ($judgement->action === SubItemJudgement::LINK && $judgement->article !== null) {
                $sub = Article::query()->lockForUpdate()->find($judgement->article->id);
                // Judged before this lock: someone may have put it under another main product in between.
                if ($sub === null || $sub->group_id !== null || $sub->is_group || $sub->archived_at !== null) {
                    throw ValidationException::withMessages(['rows' => ArticleText::get('sheet_changed')]);
                }
                // Read again: a new sub-article in an earlier row added its value to the main product.
                $this->links->attach($group->refresh(), [$sub], $attribute, [$sub->id => $row->value]);
                $done['linked']++;
            } else {
                $sub = $this->newSubItem->create(
                    $group,
                    ['code' => $judgement->code, 'name' => $sheet->nameOf($row), 'sub_values' => [$attribute => $row->value]],
                    fn (Article $locked): array => $this->links->optionsWith($locked, $attribute, $row->value),
                    $actorId,
                );
                $done['created']++;
            }
            // A linked article keeps the manufacturer number it already has.
            Article::query()->whereKey($sub->id)->where('manufacturer_code', '')->update(['manufacturer_code' => $number]);
            $order[] = $sub->id;
        }
        if ($done['linked'] + $done['created'] > 0) {
            $this->links->reorder($group, $order);
        }

        return $done;
    }

    /** @param  list<SubItemJudgement>  $judgements */
    private function refuseWhenOneFails(array $judgements): void
    {
        $errors = [];
        foreach ($judgements as $index => $judgement) {
            if (! $judgement->saves()) {
                $errors['rows.'.$index] = $judgement->message;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
