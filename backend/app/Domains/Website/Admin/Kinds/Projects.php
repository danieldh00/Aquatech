<?php

namespace App\Domains\Website\Admin\Kinds;

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Field;
use App\Domains\Website\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Projects extends ContentKind
{
    use HasSlug;

    /** @return Builder<Project> */
    public function query(): Builder
    {
        return Project::query();
    }

    public function singular(): string
    {
        return 'Project';
    }

    public function columns(): array
    {
        return ['image' => 'Foto', 'title' => 'Titel', 'place' => 'Plaats', 'intro' => 'Intro'];
    }

    public function listed(): array
    {
        return ['image', 'title', 'place', 'intro', 'slug'];
    }

    public function row(Model $item): array
    {
        return $item instanceof Project ? ['image' => $item->image, 'title' => $item->title, 'place' => $item->place, 'intro' => $item->intro] : [];
    }

    public function name(Model $item): string
    {
        return $item instanceof Project ? $item->title : '';
    }

    public function address(Model $item): ?string
    {
        return $item instanceof Project ? "/project/{$item->slug}" : null;
    }

    public function fields(): array
    {
        return [
            Field::text('title', 'Titel', required: true),
            Field::slug(),
            Field::text('author', 'Auteur'),
            Field::text('intro', 'Intro'),
            Field::text('place', 'Plaats'),
            ...Field::texts(),
            Field::image('image', 'Foto'),
            ...Field::meta(),
        ];
    }

    public function photos(): bool
    {
        return true;
    }
}
