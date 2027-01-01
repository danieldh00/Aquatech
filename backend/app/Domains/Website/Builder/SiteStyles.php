<?php

namespace App\Domains\Website\Builder;

/** The stylesheets of the website in the order of website.blade.php, and the marks of the editor: the page builder shows a page in a frame. */
final class SiteStyles
{
    private const array ENTRIES = ['src/website/app.ts', 'src/website/pages/BuiltPage.vue'];

    /** @return list<string> */
    public static function urls(): array
    {
        $file = public_path('build/manifest.json');
        /** @var array<string, array{file: string, css?: list<string>, imports?: list<string>}> $manifest */
        $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [];
        $styles = $seen = [];
        $collect = static function (string $name) use (&$collect, &$styles, &$seen, $manifest): void {
            if (isset($seen[$name]) || ! isset($manifest[$name])) {
                return;
            }
            $seen[$name] = true;
            foreach ($manifest[$name]['imports'] ?? [] as $import) {
                $collect($import);
            }
            array_push($styles, ...($manifest[$name]['css'] ?? []));
        };
        array_map($collect, self::ENTRIES);
        // The browser keeps the files with a fixed name for a day.
        $version = '?v='.rawurlencode(config()->string('app.version'));

        return [
            "/fonts/fonts.css{$version}", '/css/style.css?v=6',
            ...array_map(static fn (string $path): string => "/build/{$path}", array_values(array_unique($styles))),
            "/css/bewerken.css{$version}",
        ];
    }
}
