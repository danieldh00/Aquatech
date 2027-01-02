<?php

namespace App\Domains\Website\Transfer;

/** What comes over from the website, table by table (ADR 0196). The website has the same list: App\Domains\Transfer\TransferExport. */
final class WebsiteTables
{
    /**
     * The columns of each table as the website sends them; the table here has the same name with `site_` in front. `id` becomes
     * `old_id`. Parents come before their children.
     *
     * @var array<string, list<string>>
     */
    public const array ROWS = [
        'pages' => ['id', 'name', 'meta_title', 'meta_description', 'meta_keywords', 'meta_author', 'title', 'title2', 'title3', 'text1', 'text2', 'text3', 'text4', 'text5', 'text6',
            'image1', 'image2', 'image3', 'image4', 'image5', 'image6', 'is_draft', 'on_sitemap', 'created_at', 'updated_at', 'deleted_at'],
        'page_layouts' => ['id', 'page_id', 'draft', 'published', 'previous', 'live', 'version', 'published_at', 'created_at', 'updated_at'],
        'services' => ['id', 'meta_description', 'meta_keywords', 'meta_author', 'title', 'slug', 'intro', 'text1', 'text2', 'text3', 'text4', 'text5', 'text6',
            'image', 'image2', 'image3', 'image4', 'created_at', 'updated_at', 'deleted_at'],
        'service_photos' => ['id', 'service_id', 'image', 'created_at', 'updated_at', 'deleted_at'],
        'projects' => ['id', 'meta_description', 'meta_keywords', 'meta_author', 'title', 'slug', 'author', 'intro', 'place', 'text1', 'text2', 'text3', 'text4', 'text5', 'text6',
            'image', 'created_at', 'updated_at', 'deleted_at'],
        'project_photos' => ['id', 'project_id', 'image', 'text', 'created_at', 'updated_at', 'deleted_at'],
        'steps' => ['id', 'number', 'title', 'description', 'created_at', 'updated_at', 'deleted_at'],
        'reviews' => ['id', 'name', 'text', 'created_at', 'updated_at', 'deleted_at'],
        'lighter_photos' => ['id', 'heavy', 'lighter', 'created_at', 'updated_at'],
        'page_views' => ['day', 'path', 'source', 'views'],
        'cookie_answers' => ['day', 'event', 'times'],
        'contact_clicks' => ['day', 'event', 'times'],
        'clarity_days' => ['day', 'path', 'sessions', 'scroll', 'seconds', 'dead_clicks', 'rage_clicks', 'quick_backs', 'errors'],
    ];

    /** @var array<string, string> The column that points to another table of the website, with that table. */
    public const array PARENTS = ['page_id' => 'pages', 'service_id' => 'services', 'project_id' => 'projects'];

    /** @var array<string, list<string>> The columns with HTML. */
    public const array TEXTS = [
        'site_pages' => self::EDITOR, 'site_services' => self::EDITOR, 'site_projects' => self::EDITOR, 'site_project_photos' => ['text'],
    ];

    /** @var list<string> */
    private const array EDITOR = ['text1', 'text2', 'text3', 'text4', 'text5', 'text6'];

    /** @var list<string> */
    public const array SETTING = ['name', 'value', 'secret'];

    /** @var list<string> */
    public const array FILE = ['path', 'sha256', 'size'];

    /** @return list<string> Every table of the website here, children first. */
    public static function here(): array
    {
        return array_map(static fn (string $table): string => 'site_'.$table, [...array_reverse(array_keys(self::ROWS)), 'settings', 'files']);
    }
}
