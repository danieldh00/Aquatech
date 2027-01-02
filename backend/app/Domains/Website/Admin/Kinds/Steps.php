<?php

namespace App\Domains\Website\Admin\Kinds;

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Field;
use App\Domains\Website\Models\Step;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Steps extends ContentKind
{
    /** @return Builder<Step> */
    public function query(): Builder
    {
        return Step::query();
    }

    public function singular(): string
    {
        return 'Stap';
    }

    public function columns(): array
    {
        return ['number' => 'Nummer', 'title' => 'Titel'];
    }

    public function listed(): array
    {
        return ['number', 'title'];
    }

    public function row(Model $item): array
    {
        return $item instanceof Step ? ['number' => (string) $item->number, 'title' => $item->title] : [];
    }

    public function name(Model $item): string
    {
        return $item instanceof Step ? $item->title : '';
    }

    public function sort(Builder $query): void
    {
        $query->orderBy('number')->orderBy('id');
    }

    public function fields(): array
    {
        return [Field::number('number', 'Nummer'), Field::text('title', 'Titel', required: true), Field::area('description', 'Omschrijving')];
    }
}
