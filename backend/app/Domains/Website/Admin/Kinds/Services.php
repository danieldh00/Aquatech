<?php

namespace App\Domains\Website\Admin\Kinds;

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Field;
use App\Domains\Website\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Services extends ContentKind
{
    use HasSlug;

    /** @return Builder<Service> */
    public function query(): Builder
    {
        return Service::query();
    }

    public function singular(): string
    {
        return 'Dienst';
    }

    public function columns(): array
    {
        return ['image' => 'Foto', 'title' => 'Titel', 'slug' => 'URL'];
    }

    public function listed(): array
    {
        return ['image', 'title', 'slug'];
    }

    public function row(Model $item): array
    {
        return $item instanceof Service ? ['image' => $item->image, 'title' => $item->title, 'slug' => $item->slug] : [];
    }

    public function name(Model $item): string
    {
        return $item instanceof Service ? $item->title : '';
    }

    public function address(Model $item): ?string
    {
        return $item instanceof Service ? "/diensten/{$item->slug}" : null;
    }

    public function fields(): array
    {
        return [
            Field::text('title', 'Titel', required: true),
            Field::slug(),
            Field::text('intro', 'Intro'),
            ...Field::texts(),
            Field::image('image', 'Foto 1'),
            Field::image('image2', 'Foto 2'),
            Field::image('image3', 'Foto 3'),
            Field::image('image4', 'Foto 4'),
            ...Field::meta(),
        ];
    }

    public function photos(): bool
    {
        return false;
    }
}
