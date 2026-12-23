<?php

namespace App\Domains\Planner\Http;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A drawing from the planner: `{ data: { areas: [...], ... } }`. Ids and zone colours may only hold safe characters,
 * because the planner puts them in the page (same check as plan-fields.js of the old application, BV-01).
 */
final class PlanRequest extends FormRequest
{
    /** Largest drawing in characters of JSON, background included (the planner shrinks a photo before saving). */
    public const int MAX_CHARS = 7 * 1024 * 1024;

    private const string SAFE_ID = '/^[A-Za-z0-9_-]{1,64}$/';

    private const string SAFE_COLOR = '/^#[0-9a-fA-F]{3,8}$/';

    private const array LISTS = ['areas', 'elements', 'sprinklers', 'zones'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'data' => ['required', 'array'],
            'data.areas' => ['present', 'array'],
            // The revision the drawing was made on; a planner page from before TAK-0384 does not send it.
            'revision' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $data = $this->input('data');
            if (! is_array($data)) {
                return;
            }
            if (! self::safeDrawing($data)) {
                $validator->errors()->add('data', 'Ongeldig plan.');
            } elseif (strlen((string) json_encode($data)) > self::MAX_CHARS) {
                $validator->errors()->add('data', 'Het plan is te groot (maximaal 7 MB, inclusief de achtergrond).');
            }
        }];
    }

    /**
     * The drawing.
     *
     * @return array<string, mixed>
     */
    public function drawing(): array
    {
        // Not validated('data'): that keeps only the keys with a rule (data.areas), the drawing needs all of them.
        $data = $this->input('data');

        /** @var array<string, mixed> */
        return is_array($data) ? $data : [];
    }

    /** The revision of the plan this drawing was made on, or null when the page does not send it. */
    public function revision(): ?int
    {
        return $this->has('revision') ? $this->integer('revision') : null;
    }

    /**
     * True when every id and zone colour in the drawing uses safe characters.
     *
     * @param  array<mixed>  $data
     */
    public static function safeDrawing(array $data): bool
    {
        foreach (self::LISTS as $list) {
            if (! is_array($data[$list] ?? null)) {
                continue;
            }
            foreach ($data[$list] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                if (array_key_exists('id', $item) && ! (is_string($item['id']) || is_int($item['id']))) {
                    return false;
                }
                if (array_key_exists('id', $item) && preg_match(self::SAFE_ID, (string) $item['id']) !== 1) {
                    return false;
                }
                if (array_key_exists('color', $item) && (! is_string($item['color']) || preg_match(self::SAFE_COLOR, $item['color']) !== 1)) {
                    return false;
                }
            }
        }

        return true;
    }
}
