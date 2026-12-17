<?php

namespace App\Domains\Backups;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Fetches a backup from Google Drive to the server so it can be restored (ADR 0156): the dump goes to
 * `update/request/herstelbestanden/<uuid>.dump.enc`, its `.hmac` next to it, and the original name in `.naam`. Runs in
 * the queue (a dump can be large); the state lives in the cache so the screen can follow it.
 *
 * @phpstan-type FetchState array{state: string, name: string, label: string, message: string, at: string}
 */
final class DriveFetch
{
    private const string KEY = 'backups.drive-fetch';

    public function __construct(private readonly DriveClient $client, private readonly BackupHost $host) {}

    /**
     * The last fetch, or null.
     *
     * @return FetchState|null
     */
    public function state(): ?array
    {
        $state = Cache::get(self::KEY);

        if (! is_array($state) || ! is_string($state['state'] ?? null)) {
            return null;
        }
        $text = static fn (mixed $value): string => is_string($value) ? $value : '';

        return ['state' => $state['state'], 'name' => $text($state['name'] ?? ''), 'label' => $text($state['label'] ?? ''), 'message' => $text($state['message'] ?? ''), 'at' => $text($state['at'] ?? '')];
    }

    /** Marks a fetch as started (before the job is queued), so a second click waits. */
    public function begin(string $name, string $label): void
    {
        $this->remember('bezig', $name, $label, '');
    }

    /** Whether a fetch is running (started less than an hour ago and not finished). */
    public function running(): bool
    {
        $state = $this->state();

        return $state !== null && $state['state'] === 'bezig' && strtotime($state['at']) > time() - 3600;
    }

    /**
     * Downloads the dump (and its .hmac when there is one) into the request directory. A file that is not an
     * encrypted dump is removed again.
     */
    public function fetch(string $fileId, ?string $hmacId, string $name, string $label): void
    {
        $directory = $this->host->filesDirectory();
        if ($directory === '') {
            $this->remember('mislukt', $name, $label, 'De map voor terug te zetten back-ups ontbreekt op de server (servertaak 0009).');

            return;
        }
        $partial = $directory.'/'.$name.'.deel';
        try {
            $this->client->download($fileId, $partial);
            $head = (string) file_get_contents($partial, false, null, 0, strlen(BackupHost::MAGIC));
            if ($head !== BackupHost::MAGIC) {
                File::delete($partial);
                $this->remember('mislukt', $name, $label, 'Dit bestand is geen versleutelde back-up.');

                return;
            }
            if ($hmacId !== null) {
                $hmacPath = $directory.'/'.$name.'.hmac.deel';
                $this->client->download($hmacId, $hmacPath);
                $mac = trim((string) file_get_contents($hmacPath, false, null, 0, 200));
                File::delete($hmacPath);
                if (preg_match('/^[0-9a-f]{64}/i', $mac, $match) === 1) {
                    file_put_contents($directory.'/'.$name.'.hmac', strtolower($match[0])."\n");
                }
            }
            file_put_contents($directory.'/'.$name.'.naam', mb_substr($label, 0, 120));
            rename($partial, $directory.'/'.$name);
            $this->remember('klaar', $name, $label, '');
        } catch (Throwable $error) {
            File::delete($partial);
            report($error);
            $this->remember('mislukt', $name, $label, $error instanceof DriveError ? $error->getMessage() : 'Ophalen van Google Drive is mislukt.');
        }
    }

    private function remember(string $state, string $name, string $label, string $message): void
    {
        Cache::put(self::KEY, ['state' => $state, 'name' => $name, 'label' => $label, 'message' => $message, 'at' => gmdate('Y-m-d\TH:i:s\Z')], now()->addDay());
    }
}
