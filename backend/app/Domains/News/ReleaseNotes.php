<?php

namespace App\Domains\News;

use App\Domains\Team\Rights;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Reads the version log for one user: only the items that user may see (an item with `for` needs one of those
 * rights), newest version first, versions without a visible item left out. Same rules as the old page Nieuws.
 */
final class ReleaseNotes
{
    /**
     * Sort key of a version ('1.77.8' → 100770008). A part above 9999 is cut to 9999.
     */
    public static function ordering(string $version): int
    {
        $parts = array_map(static fn (string $part): int => min(9999, (int) $part), explode('.', $version));

        return $parts[0] * 100_000_000 + ($parts[1] ?? 0) * 10_000 + ($parts[2] ?? 0);
    }

    /**
     * The whole log for this user.
     *
     * @return list<array{version: string, date: string, title: string, items: list<array{text: string}>}>
     */
    public function visibleFor(User $user): array
    {
        $rights = $user->rights();
        $log = [];
        foreach (ReleaseNote::query()->orderByDesc('ordering')->get(['version', 'released_on', 'title', 'items']) as $note) {
            $items = self::visibleItems($note->items, $rights);
            if ($items !== []) {
                $log[] = ['version' => $note->version, 'date' => $note->released_on->toDateString(), 'title' => $note->title, 'items' => $items];
            }
        }

        return $log;
    }

    /**
     * The version to show in Mijn profiel. A build of the new stack carries `0.0.0-<commit>`; the number users know
     * is then the newest version of the log, with the build behind it ("1.77.8 (build 1a2b3c4)").
     */
    public function displayVersion(string $build): string
    {
        $latest = str_starts_with($build, '0.0.0') ? $this->latestVersion() : null;
        if ($latest === null) {
            return $build;
        }
        $commit = substr($build, 6, 7);

        return $commit === '' ? $latest : "{$latest} (build {$commit})";
    }

    /**
     * Label of a build for the Updates screen: the version number users know with the build behind it
     * ("1.77.9 (build 35dd972)"); only the build while the log is empty. Meant for the build that runs: its image
     * carries the log up to that build.
     */
    public function buildLabel(string $build): string
    {
        $latest = $this->latestVersion();

        return $latest === null ? $build : "{$latest} (build {$build})";
    }

    /** The newest version of the log (also one without a visible item), or null while the log is empty. */
    public function latestVersion(): ?string
    {
        $version = ReleaseNote::query()->orderByDesc('ordering')->value('version');

        return is_string($version) ? $version : null;
    }

    /**
     * How many versions are new for this user: those after the version they last saw. Without a seen version: one
     * when the newest visible version came out on or after the day the account was made (as before), otherwise none.
     */
    public function unreadCount(User $user, ?string $seenRelease, ?CarbonImmutable $accountCreated): int
    {
        $rights = $user->rights();
        $query = ReleaseNote::query()->orderByDesc('ordering');
        if ($seenRelease !== null && $seenRelease !== '') {
            $count = 0;
            foreach ($query->where('ordering', '>', self::ordering($seenRelease))->get(['items']) as $note) {
                $count += self::visibleItems($note->items, $rights) === [] ? 0 : 1;
            }

            return $count;
        }
        foreach ($query->cursor() as $note) {
            if (self::visibleItems($note->items, $rights) !== []) {
                return $accountCreated !== null && $note->released_on->toDateString() >= $accountCreated->toDateString() ? 1 : 0;
            }
        }

        return 0;
    }

    /**
     * @param  list<array{text: string, for?: list<string>}>  $items
     * @param  list<string>  $rights
     * @return list<array{text: string}>
     */
    private static function visibleItems(array $items, array $rights): array
    {
        foreach (Rights::FORMER as $former => $right) {
            if (in_array($right, $rights, true)) {
                $rights[] = $former;
            }
        }
        $visible = [];
        foreach ($items as $item) {
            $needed = $item['for'] ?? [];
            if ($needed === [] || array_intersect($needed, $rights) !== []) {
                $visible[] = ['text' => $item['text']];
            }
        }

        return $visible;
    }
}
