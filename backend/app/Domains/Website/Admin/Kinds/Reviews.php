<?php

namespace App\Domains\Website\Admin\Kinds;

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Field;
use App\Domains\Website\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class Reviews extends ContentKind
{
    /** @return Builder<Review> */
    public function query(): Builder
    {
        return Review::query();
    }

    public function singular(): string
    {
        return 'Review';
    }

    public function columns(): array
    {
        return ['name' => 'Naam', 'text' => 'Review'];
    }

    public function listed(): array
    {
        return ['name', 'text'];
    }

    public function row(Model $item): array
    {
        return $item instanceof Review ? ['name' => $item->name, 'text' => Str::limit(Str::squish($item->text), 120)] : [];
    }

    public function name(Model $item): string
    {
        return $item instanceof Review ? $item->name : '';
    }

    public function fields(): array
    {
        return [Field::text('name', 'Naam', required: true), Field::area('text', 'Review', required: true)];
    }
}
