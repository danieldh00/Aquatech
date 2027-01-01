<?php

namespace App\Domains\Website\Seo;

use App\Domains\Website\Images\ImageLibrary;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\Service;
use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Pages\OldLinks;
use App\Domains\Website\Pages\SitemapController;
use App\Domains\Website\WebsiteAddress;
use Uri\WhatWg\Url;

/** Finds out where a link in a text leads, without a request: through the content, the fixed redirects and the files of the website. */
final class Links
{
    /** @var array<string, array{state: 'ok'|'broken'|'redirect', to: string, key: string|null}> */
    private array $known = [];

    /** @var array<string, int>|null */
    private ?array $files = null;

    public function __construct(private readonly DatabasePages $site, private readonly ImageLibrary $library) {}

    /**
     * Null for a link that does not go to a page or file of the website.
     *
     * @param  string  $from  Address of the page with the link
     * @return array{state: 'ok'|'broken'|'redirect', to: string, key: string|null} `to` is the address, `key` that of the ContentPage
     */
    public function target(string $href, string $from): ?array
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#')) {
            return null;
        }
        $base = Url::parse(SitemapController::ORIGIN.implode('/', array_map(rawurlencode(...), explode('/', $from))));
        $url = Url::parse($href, $base);
        if ($url === null) {
            return ['state' => 'broken', 'to' => $href, 'key' => null];
        }
        $hosts = [...WebsiteAddress::hosts(), ...config()->array('website.real_hosts')];
        if (! in_array($url->getScheme(), ['http', 'https'], true) || ! in_array($url->getAsciiHost(), $hosts, true)) {
            return null;
        }

        return $this->known[$url->getPath()] ??= $this->look($url->getPath());
    }

    /** The size in bytes of a file of the website, by its path such as "storage/images/pomp.jpg"; null when it is not there. */
    public function size(string $path): ?int
    {
        // All at once: a page can show tens of photos.
        $this->files ??= $this->library->files();

        return $this->files[$path] ?? null;
    }

    /** @return array{state: 'ok'|'broken'|'redirect', to: string, key: string|null} */
    private function look(string $address): array
    {
        $path = trim(rawurldecode($address), '/');
        if (! mb_check_encoding($path, 'UTF-8')) {
            // Such as /caf%E9: no page or file has such an address, and these bytes cannot be in an answer.
            return ['state' => 'broken', 'to' => $address, 'key' => null];
        }
        $to = "/{$path}";
        if (preg_match('~^(img|pdf|storage)/~', $path) === 1) {
            return ['state' => $this->size($path) === null ? 'broken' : 'ok', 'to' => $to, 'key' => null];
        }
        if (isset(OldLinks::REDIRECTS[$to])) {
            return ['state' => 'redirect', 'to' => OldLinks::REDIRECTS[$to], 'key' => null];
        }
        if (in_array($path, [DatabasePages::THANKS, 'sitemap.xml'], true)) {
            return ['state' => 'ok', 'to' => $to, 'key' => null];
        }

        // An old address that does have a page is fine: visitors get the new one, see OldLinks.
        $item = $this->site->item($path);

        return ['state' => $item === null ? 'broken' : 'ok', 'to' => $to, 'key' => $item === null ? null : self::key($item)];
    }

    private static function key(Page|Service|Project $item): string
    {
        return match (true) {
            $item instanceof Page => 'paginas',
            $item instanceof Service => 'diensten',
            default => 'projecten',
        }.":{$item->id}";
    }
}
