<?php

namespace App\Domains\Webshop\Content;

use App\Domains\Articles\Media\ImageCleaner;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use App\Support\Legacy\LegacySchema;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Takes the webshop content of the old app over (ADR 0138): the blocks, the menu tree and the pages with their draft,
 * published and previous version, and the uploaded pictures with the same id (so every `media:<id>` keeps working).
 * Every version is cleaned again with the rules of this app; a version that is no longer valid is left out and counted.
 * The pictures are sealed with the master key of the old app: without it they wait (`images_waiting`) and the next
 * start tries again. Safe to run more than once: a part or picture that is here already is left alone.
 */
final class LegacyShopContentImport
{
    /**
     * @return array{parts: int, parts_existing: int, versions_dropped: int, images: int, images_existing: int, images_unreadable: int, images_waiting: int}
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun, ?string $masterKey): array
    {
        $counts = ['parts' => 0, 'parts_existing' => 0, 'versions_dropped' => 0, 'images' => 0, 'images_existing' => 0, 'images_unreadable' => 0, 'images_waiting' => 0];
        DB::beginTransaction();
        try {
            // Pictures first: content that points to them is then complete as soon as it is here.
            if ($legacy->has('shop_images')) {
                $this->images($legacy, $legacyTenantId, $masterKey, $counts);
            }
            if ($legacy->has('shop_content')) {
                $this->parts($legacy, $legacyTenantId, $counts);
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        return [
            'parts' => $counts['parts'], 'parts_existing' => $counts['parts_existing'], 'versions_dropped' => $counts['versions_dropped'],
            'images' => $counts['images'], 'images_existing' => $counts['images_existing'], 'images_unreadable' => $counts['images_unreadable'],
            'images_waiting' => $counts['images_waiting'],
        ];
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function parts(LegacySchema $legacy, string $legacyTenantId, array &$counts): void
    {
        $here = ShopContentItem::query()->pluck('key')->flip()->all();
        $users = DB::table('users')->pluck('id')->flip()->all();
        $rows = $legacy->table('shop_content')->where('tenant_id', $legacyTenantId)->orderBy('key')
            ->get(['key', 'draft', 'published', 'previous', 'updated_at', 'updated_by', 'published_at', 'published_by']);
        foreach ($rows as $row) {
            $key = is_string($row->key) ? $row->key : '';
            if (isset($here[$key])) {
                $counts['parts_existing']++;

                continue;
            }
            $versions = [];
            foreach (['draft', 'published', 'previous'] as $version) {
                $versions[$version] = $this->clean($key, $row->{$version} ?? null, $counts);
            }
            if ($versions['draft'] === null && $versions['published'] === null) {
                continue;
            }
            $item = new ShopContentItem;
            $item->forceFill([
                'key' => $key, ...$versions,
                'updated_by' => $this->user($row->updated_by ?? null, $users),
                'published_by' => $this->user($row->published_by ?? null, $users),
                'published_at' => $versions['published'] !== null && is_string($row->published_at ?? null) ? $row->published_at : null,
                'updated_at' => is_string($row->updated_at ?? null) ? $row->updated_at : now(),
            ])->save();
            $counts['parts']++;
        }
    }

    /**
     * One stored version cleaned with the rules of this app; null when there is none or it is no longer valid.
     *
     * @param  array<string, int>  $counts
     * @return array<string, mixed>|null
     */
    private function clean(string $key, mixed $json, array &$counts): ?array
    {
        if (! is_string($json) || $json === '') {
            return null;
        }
        $data = json_decode($json, true);
        try {
            return match (true) {
                ! is_array($data) => throw ContentRefused::because('not_found'),
                $key === ShopContent::SITE => ContentSanitizer::site($data),
                $key === ShopContent::MENU => ['roots' => ContentSanitizer::tree($data['roots'] ?? null)],
                str_starts_with($key, ShopContent::PAGE_PREFIX) => ContentSanitizer::page(substr($key, strlen(ShopContent::PAGE_PREFIX)), $data),
                default => throw ContentRefused::because('not_found'),
            };
        } catch (ContentRefused) {
            $counts['versions_dropped']++;

            return null;
        }
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function images(LegacySchema $legacy, string $legacyTenantId, ?string $masterKey, array &$counts): void
    {
        $here = ShopImage::query()->pluck('id')->flip()->all();
        $users = DB::table('users')->pluck('id')->flip()->all();
        $ids = $legacy->table('shop_images')->where('tenant_id', $legacyTenantId)->orderBy('created_at')->orderBy('id')->pluck('id')->all();
        foreach (array_chunk($ids, 20) as $chunk) {
            $rows = $legacy->table('shop_images')->where('tenant_id', $legacyTenantId)->whereIn('id', $chunk)
                ->get(['id', 'name', 'data', 'created_at', 'created_by']);
            foreach ($rows as $row) {
                $id = is_scalar($row->id) ? strtolower((string) $row->id) : '';
                if (isset($here[$id])) {
                    $counts['images_existing']++;

                    continue;
                }
                if ($masterKey === null) {
                    $counts['images_waiting']++;

                    continue;
                }
                $bytes = is_string($row->data) ? LegacyWorkOrderImport::openFile($row->data, $masterKey, $legacyTenantId.':shop-afbeelding:'.$id) : null;
                $image = $bytes !== null ? ImageCleaner::clean($bytes, ShopImages::MAX_BYTES, ShopImages::MAX_SIDE) : null;
                if ($image === null || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
                    $counts['images_unreadable']++;

                    continue;
                }
                $name = ContentSanitizer::text(is_string($row->name) ? $row->name : '', 80);
                $picture = new ShopImage;
                $picture->forceFill([
                    'id' => $id, 'name' => $name === '' ? 'afbeelding' : $name, 'mime' => $image['mime'], 'width' => $image['width'], 'height' => $image['height'],
                    'size_bytes' => strlen($image['bytes']), 'data' => Crypt::encryptString($image['bytes']),
                    'created_by' => $this->user($row->created_by ?? null, $users),
                    'created_at' => is_string($row->created_at ?? null) ? $row->created_at : now(),
                ])->save();
                $counts['images']++;
            }
        }
    }

    /**
     * @param  array<array-key, int>  $users
     */
    private function user(mixed $id, array $users): ?string
    {
        return is_string($id) && isset($users[$id]) ? $id : null;
    }
}
