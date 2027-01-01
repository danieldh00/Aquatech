<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\SubItems\ManufacturerNumber;
use App\Domains\Articles\SubItems\SubItemRow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The changed and new rows of the Subartikelen list of one main product (Melding: TAK-0643). */
final class SubItemRowsRequest extends FormRequest
{
    public const int MAX_ROWS = 200;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_ROWS],
            'rows.*' => ['required', 'array:id,number,code,name,value,diameter,thread,link_id,confirmed'],
            'rows.*.id' => ['nullable', 'uuid', 'distinct'],
            // Wider than the fields may be, so the row itself can say what is wrong.
            'rows.*.number' => ['present', 'nullable', 'string', 'max:255'],
            'rows.*.code' => ['nullable', 'string', 'max:255'],
            'rows.*.name' => ['nullable', 'string', 'max:255'],
            'rows.*.value' => ['nullable', 'string', 'max:255'],
            'rows.*.diameter' => ['nullable', 'string', 'max:255'],
            'rows.*.thread' => ['nullable', 'string', 'max:255'],
            'rows.*.link_id' => ['nullable', 'uuid'],
            'rows.*.confirmed' => ['nullable', 'boolean'],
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
            $group = $this->route('article');
            if (! $group instanceof Article || ! $group->is_group || $group->archived_at !== null) {
                $validator->errors()->add('article', ArticleText::get('link_group_invalid'));

                return;
            }
            $ids = array_values(array_filter(array_map(static fn (SubItemRow $row): ?string => $row->id, $this->subItemRows())));
            if (Article::query()->where('group_id', $group->id)->whereIn('id', $ids)->count() !== count($ids)) {
                $validator->errors()->add('rows', ArticleText::get('reorder_invalid'));
            }
        }];
    }

    /**
     * @return list<SubItemRow>
     */
    public function subItemRows(): array
    {
        $rows = [];
        foreach ($this->array('rows') as $row) {
            $row = is_array($row) ? $row : [];
            $text = static fn (string $key): string => is_string($row[$key] ?? null) ? trim($row[$key]) : '';
            $rows[] = new SubItemRow(
                id: $text('id') === '' ? null : $text('id'),
                number: ManufacturerNumber::clean($text('number')),
                code: $text('code'),
                name: $text('name'),
                value: $text('value'),
                diameter: $text('diameter'),
                thread: $text('thread'),
                linkId: $text('link_id') === '' ? null : $text('link_id'),
                confirmed: filter_var($row['confirmed'] ?? false, FILTER_VALIDATE_BOOL),
            );
        }

        return $rows;
    }
}
