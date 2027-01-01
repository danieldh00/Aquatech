<?php

namespace App\Domains\Website\Admin\Http;

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Field;
use App\Domains\Website\Builder\Html;
use App\Domains\Website\Images\ImageLibrary;
use App\Domains\Website\Images\NoPastedPhoto;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\ProjectPhoto;
use App\Domains\Website\Models\Service;
use App\Domains\Website\Models\ServicePhoto;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/** What someone filled in for a page, service, project, step or review. The kind in the address says which fields there are. */
final class SaveContentRequest extends FormRequest
{
    private ?ContentKind $kind = null;

    private Model|false|null $item = false;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $item = $this->item();
        $more = $this->kind()->rules($item);
        $rules = ['version' => ['nullable', 'string', 'max:64']];
        foreach ($this->fields() as $field) {
            $current = $item?->getAttribute($field->name);
            $own = match ($field->type) {
                'html' => [new NoPastedPhoto(is_string($current) ? $current : null)],
                'image' => [self::known(...(is_string($current) ? [$current] : []))],
                default => [],
            };
            $rules[$field->name] = ['bail', $field->required ? 'required' : 'nullable', ...$field->rules, ...$own, ...($more[$field->name] ?? [])];
        }
        if ($this->kind()->photos() !== null) {
            $images = array_column($this->currentPhotos(), 'image');
            $texts = implode("\n", array_column($this->currentPhotos(), 'text'));
            $rules += [
                'photos' => ['present', 'array', 'list', 'max:100'],
                'photos.*' => ['array:id,image,text'],
                'photos.*.id' => ['nullable', 'uuid'],
                'photos.*.image' => ['bail', 'required', 'string', 'max:255', self::known(...$images)],
                'photos.*.text' => ['nullable', 'string', 'max:20000', new NoPastedPhoto($texts)],
            ];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...array_column(array_map(static fn (Field $field): array => [$field->name, $field->label], $this->fields()), 1, 0), 'photos' => "foto's", 'photos.*.image' => 'foto', 'photos.*.text' => 'tekst bij de foto'];
    }

    public function kind(): ContentKind
    {
        $name = $this->route('kind');

        return $this->kind ??= ContentKind::of(is_string($name) ? $name : '');
    }

    /** The item in the address; null for a new one. */
    public function item(): ?Model
    {
        if ($this->item === false) {
            $id = $this->route('item');
            $this->item = is_string($id) ? $this->kind()->query()->findOrFail($id) : null;
        }

        return $this->item;
    }

    /** What the form showed when it was opened; null saves over whatever is there. */
    public function version(): ?string
    {
        $version = $this->validated('version');

        return is_string($version) ? $version : null;
    }

    /**
     * The fields to save. A text that did not change stays exactly as it is, a new one is cleaned.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];
        foreach ($this->fields() as $field) {
            $value = $this->validated($field->name);
            if ($field->type === 'html' && is_string($value)) {
                $value = self::text($value, [$this->item()?->getAttribute($field->name)]);
            }
            $values[$field->name] = $value;
        }

        return $values;
    }

    /** @return list<array{id: string|null, image: string, text: string|null}> */
    public function photos(): array
    {
        $photos = [];
        $texts = array_column($this->currentPhotos(), 'text');
        foreach ((array) $this->validated('photos', []) as $photo) {
            if (is_array($photo) && is_string($photo['image'] ?? null)) {
                $text = $photo['text'] ?? null;
                $photos[] = ['id' => is_string($photo['id'] ?? null) ? $photo['id'] : null, 'image' => $photo['image'], 'text' => is_string($text) ? self::text($text, $texts) : null];
            }
        }

        return $photos;
    }

    /**
     * A text as it is stored: cleaned, and exactly as it was when nobody changed what the form showed.
     *
     * @param  array<mixed>  $stored
     */
    private static function text(string $value, array $stored): string
    {
        $value = Html::clean($value);

        return array_find(array_filter($stored, is_string(...)), static fn (string $old): bool => Html::clean($old) === $value) ?? $value;
    }

    /** @return list<array{image: string, text: string}> The photos the item has now. */
    private function currentPhotos(): array
    {
        $item = $this->item();
        if (! $item instanceof Service && ! $item instanceof Project) {
            return [];
        }

        return array_values($item->photos()->get()->map(static fn (ServicePhoto|ProjectPhoto $photo): array => [
            'image' => $photo->image, 'text' => $photo instanceof ProjectPhoto ? $photo->text ?? '' : '',
        ])->all());
    }

    /** @return list<Field> */
    private function fields(): array
    {
        return array_values(array_filter($this->kind()->fields(), fn (Field $field): bool => $this->item() === null || ! $this->kind()->locked($field)));
    }

    /** An image of the library, or one that the item has already. */
    private static function known(string ...$current): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($current): void {
            if (is_string($value) && ! in_array($value, $current, true) && ! app(ImageLibrary::class)->has($value)) {
                $fail('Deze afbeelding is er niet meer. Kies een andere.');
            }
        };
    }
}
