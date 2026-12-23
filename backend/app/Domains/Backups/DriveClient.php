<?php

namespace App\Domains\Backups;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Google Drive with the own Google app of the organisation (ADR 0115): OAuth 2 (scope `drive.file`, so the app only
 * sees files and folders it made itself), the folder for the back-ups, a resumable upload as a stream, listing,
 * removing and downloading as a stream. Fixed Google addresses only (the `uitgang` allowlist); never a token, secret
 * or the body of an answer in a message or log. Ported from hub/backend/src/platform/drive-backup.js.
 *
 * @phpstan-type DriveFile array{id: string, name: string, size: int, sha256: string}
 */
final class DriveClient
{
    public const string AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const string TOKEN = 'https://oauth2.googleapis.com/token';

    public const string REVOKE = 'https://oauth2.googleapis.com/revoke';

    public const string API = 'https://www.googleapis.com/drive/v3';

    public const string UPLOAD = 'https://www.googleapis.com/upload/drive/v3';

    public const string SCOPE = 'https://www.googleapis.com/auth/drive.file';

    private const string FOLDER_MIME = 'application/vnd.google-apps.folder';

    private const int TIMEOUT_SECONDS = 30;

    private const int TRANSFER_SECONDS = 1800;

    /** Pages of 1000 files read at most when listing the folder; a year of WAL files is about 70 pages. */
    private const int MAX_LIST_PAGES = 200;

    /** Largest file the app fetches back from Drive (the check). */
    public const int MAX_DOWNLOAD_BYTES = 4 * 1024 * 1024 * 1024;

    public function __construct(private readonly DriveSettings $settings) {}

    /**
     * Fetches tokens at Google with the own client id and secret.
     *
     * @param  array<string, string>  $form
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     *
     * @throws DriveError
     */
    public function tokenRequest(array $form): array
    {
        $response = $this->send(fn (): Response => Http::asForm()->timeout(self::TIMEOUT_SECONDS)->withoutRedirecting()
            ->post(self::TOKEN, [...$form, 'client_id' => $this->settings->config()['client_id'], 'client_secret' => $this->settings->clientSecret()]));
        $access = $response->json('access_token');
        if (! $response->successful() || ! is_string($access) || $access === '') {
            if ($response->json('error') === 'invalid_grant') {
                throw new DriveError('reconnect', 'De verbinding met Google is verlopen of ingetrokken: verbind opnieuw.', 409);
            }

            throw new DriveError('token_rejected', 'Google weigert de aanmelding (controleer client ID, secret en redirect URI).');
        }
        $refresh = $response->json('refresh_token');
        $expires = $response->json('expires_in');

        return ['access_token' => $access, 'refresh_token' => is_string($refresh) ? $refresh : '', 'expires_in' => is_int($expires) ? $expires : 3600];
    }

    /** Keeps an access token (encrypted, in the cache) until shortly before it expires. */
    public function rememberAccess(#[\SensitiveParameter] string $token, int $expiresIn): void
    {
        Cache::put($this->accessKey(), Crypt::encryptString($token), max(60, $expiresIn - 60));
    }

    public function forgetAccess(): void
    {
        Cache::forget($this->accessKey());
    }

    /** Withdraws a refresh token at Google (best effort): true when Google confirmed. */
    public function revoke(#[\SensitiveParameter] string $token): bool
    {
        try {
            return Http::asForm()->timeout(self::TIMEOUT_SECONDS)->withoutRedirecting()->post(self::REVOKE, ['token' => $token])->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    /** The e-mail address of the connected Google account, or empty. */
    public function account(): string
    {
        try {
            $response = $this->api('GET', self::API.'/about', ['fields' => 'user(emailAddress)']);
            $address = $response->successful() ? $response->json('user.emailAddress') : null;

            return is_string($address) ? mb_substr($address, 0, 200) : '';
        } catch (DriveError) {
            return '';
        }
    }

    /**
     * The folder for the back-ups (found or made); a changed folder name gives a new folder.
     *
     * @throws DriveError
     */
    public function ensureFolder(): string
    {
        $name = $this->settings->config()['folder_name'];
        $state = $this->settings->state();
        if ($state['folder_id'] !== '' && $state['folder_name'] === $name) {
            $check = $this->api('GET', self::API.'/files/'.rawurlencode($state['folder_id']), ['fields' => 'id,trashed']);
            if ($check->successful() && $check->json('trashed') !== true) {
                return $state['folder_id'];
            }
        }
        $found = $this->api('GET', self::API.'/files', [
            'q' => "name='".self::escape($name)."' and mimeType='".self::FOLDER_MIME."' and trashed=false and 'root' in parents",
            'fields' => 'files(id)', 'pageSize' => '1', 'spaces' => 'drive',
        ]);
        $this->ensureOk($found, 'zoeken naar de map');
        $folderId = $found->json('files.0.id');
        if (! is_string($folderId) || $folderId === '') {
            $made = $this->api('POST', self::API.'/files?fields=id', ['name' => $name, 'mimeType' => self::FOLDER_MIME]);
            $this->ensureOk($made, 'aanmaken van de map');
            $folderId = $made->json('id');
        }
        if (! is_string($folderId) || preg_match('/^[\w-]{1,120}$/', $folderId) !== 1) {
            throw new DriveError('google_error', 'Google gaf geen map terug.');
        }
        $this->settings->saveState(['folder_id' => $folderId, 'folder_name' => $name]);

        return $folderId;
    }

    /**
     * A subfolder of the back-up folder (`wal` or `base`, ADR 0165), found or made. Looked up every round, so a folder
     * removed by hand comes back.
     *
     * @throws DriveError
     */
    public function ensureSubfolder(string $parentId, string $name): string
    {
        $found = $this->api('GET', self::API.'/files', [
            'q' => "name='".self::escape($name)."' and mimeType='".self::FOLDER_MIME."' and trashed=false and '".self::escape($parentId)."' in parents",
            'fields' => 'files(id)', 'pageSize' => '1', 'spaces' => 'drive',
        ]);
        $this->ensureOk($found, 'zoeken naar de map');
        $folderId = $found->json('files.0.id');
        if (! is_string($folderId) || $folderId === '') {
            $made = $this->api('POST', self::API.'/files?fields=id', ['name' => $name, 'mimeType' => self::FOLDER_MIME, 'parents' => [$parentId]]);
            $this->ensureOk($made, 'aanmaken van de map');
            $folderId = $made->json('id');
        }
        if (! is_string($folderId) || preg_match('/^[\w-]{1,120}$/', $folderId) !== 1) {
            throw new DriveError('google_error', 'Google gaf geen map terug.');
        }

        return $folderId;
    }

    /**
     * Puts one file in the folder with a resumable upload; the file is sent as a stream, never read whole.
     *
     * @return array{drive_id: string, size: int}
     *
     * @throws DriveError
     */
    public function upload(string $path, string $name, string $folderId): array
    {
        $size = (int) filesize($path);
        $start = $this->api('POST', self::UPLOAD.'/files?uploadType=resumable&fields=id,size', ['name' => $name, 'parents' => [$folderId], 'appProperties' => ['aquatech' => 'backup']], [
            'X-Upload-Content-Type' => 'application/octet-stream', 'X-Upload-Content-Length' => (string) $size,
        ]);
        $this->ensureOk($start, 'uploaden');
        $location = $start->header('Location');
        // The session address must belong to the upload address of Google; never call another host.
        if (! str_starts_with($location, self::UPLOAD.'/')) {
            throw new DriveError('google_error', 'Google gaf een onverwacht uploadadres.');
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new DriveError('unreadable', 'De back-up kon niet worden gelezen.', 500);
        }
        try {
            $sent = $this->send(fn (): Response => Http::timeout(self::TRANSFER_SECONDS)->withoutRedirecting()
                ->withHeaders(['Content-Length' => (string) $size])
                ->withBody(Utils::streamFor($handle), 'application/octet-stream')->put($location));
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
        $this->ensureOk($sent, 'uploaden');
        $id = $sent->json('id');
        if (! is_string($id) || $id === '') {
            throw new DriveError('google_error', 'Google bevestigde de upload niet.');
        }

        return ['drive_id' => $id, 'size' => $size];
    }

    /**
     * The back-ups in the folder (dumps and their .hmac), newest first by name; follows Drive's pages. With
     * `$archive` the WAL files or base backups of that subfolder instead (ADR 0165).
     *
     * @param  'wal'|'base'|null  $archive
     * @return list<DriveFile>
     *
     * @throws DriveError
     */
    public function list(string $folderId, ?string $archive = null): array
    {
        $listed = [];
        $pageToken = null;
        for ($page = 0; ; $page++) {
            // Half a list is worse than none: files that are not seen would be uploaded again and never cleaned up.
            if ($page >= self::MAX_LIST_PAGES) {
                throw new DriveError('too_many_files', 'De map op Google Drive bevat te veel bestanden om te lezen. Verkort de bewaartermijn of ruim de map op.');
            }
            $query = ['q' => "'".self::escape($folderId)."' in parents and trashed=false", 'pageSize' => '1000', 'fields' => 'nextPageToken,files(id,name,size,sha256Checksum)'];
            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }
            $response = $this->api('GET', self::API.'/files', $query);
            $this->ensureOk($response, 'ophalen van de lijst');
            array_push($listed, ...array_values((array) $response->json('files', [])));
            $next = $response->json('nextPageToken');
            if (! is_string($next) || $next === '') {
                break;
            }
            $pageToken = $next;
        }
        $files = [];
        foreach ($listed as $file) {
            if (! is_array($file) || ! is_string($file['name'] ?? null) || ! is_string($file['id'] ?? null)) {
                continue;
            }
            $dump = str_ends_with($file['name'], '.hmac') ? substr($file['name'], 0, -5) : $file['name'];
            if ($archive === null ? ServerBackups::madeAt($dump) === null : CloudArchive::kindOf($dump) !== $archive) {
                continue;
            }
            $sha256 = $file['sha256Checksum'] ?? '';
            $files[] = ['id' => $file['id'], 'name' => $file['name'], 'size' => is_numeric($file['size'] ?? null) ? (int) $file['size'] : 0, 'sha256' => is_string($sha256) ? $sha256 : ''];
        }
        usort($files, static fn (array $left, array $right): int => strcmp($right['name'], $left['name']));

        return $files;
    }

    /** Removes one file; true when it is gone (also when it was gone already). */
    public function delete(string $fileId): bool
    {
        try {
            $response = $this->api('DELETE', self::API.'/files/'.rawurlencode($fileId));
        } catch (DriveError) {
            return false;
        }

        return $response->successful() || $response->status() === 404;
    }

    /**
     * Fetches one file into a local path as a stream (never whole in memory), with a hard upper size.
     *
     * @throws DriveError
     */
    public function download(string $fileId, string $target): int
    {
        $response = $this->api('GET', self::API.'/files/'.rawurlencode($fileId), ['alt' => 'media'], [], $target);
        if (! $response->successful()) {
            File::delete($target);
            $this->ensureOk($response, 'ophalen van de back-up');
        }
        $size = is_file($target) ? (int) filesize($target) : 0;
        if ($size > self::MAX_DOWNLOAD_BYTES) {
            File::delete($target);

            throw new DriveError('too_large', 'Deze back-up is te groot om op te halen.', 413);
        }

        return $size;
    }

    /**
     * One call to the Drive API with a valid access token; a 401 asks a fresh token once.
     *
     * @param  array<string, mixed>  $data  query (GET/DELETE) or JSON body
     * @param  array<string, string>  $headers
     *
     * @throws DriveError
     */
    private function api(string $method, string $url, array $data = [], array $headers = [], ?string $sink = null, bool $retried = false): Response
    {
        $token = $this->accessToken();
        $response = $this->send(function () use ($method, $url, $data, $headers, $token, $sink): Response {
            $request = Http::withToken($token)->withHeaders($headers)->withoutRedirecting()
                ->timeout($sink !== null ? self::TRANSFER_SECONDS : self::TIMEOUT_SECONDS);
            if ($sink !== null) {
                $request = $request->sink($sink);
            }

            return $this->call($request, $method, $url, $data);
        });
        if ($response->status() === 401 && ! $retried) {
            $this->forgetAccess();

            return $this->api($method, $url, $data, $headers, $sink, true);
        }
        if ($response->status() === 401) {
            $this->settings->saveState(['needs_reconnect' => true]);

            throw new DriveError('reconnect', 'De verbinding met Google is verlopen of ingetrokken: verbind opnieuw.', 409);
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function call(PendingRequest $request, string $method, string $url, array $data): Response
    {
        return match ($method) {
            'POST' => $request->asJson()->post($url, $data),
            'DELETE' => $request->delete($url),
            default => $request->get($url, $data),
        };
    }

    /**
     * A valid access token: from the cache or fresh with the refresh token.
     *
     * @throws DriveError
     */
    private function accessToken(): string
    {
        $sealed = Cache::get($this->accessKey());
        if (is_string($sealed)) {
            try {
                return Crypt::decryptString($sealed);
            } catch (\Throwable) {
                $this->forgetAccess();
            }
        }
        $refresh = $this->settings->refreshToken();
        if ($refresh === '') {
            throw new DriveError('not_connected', 'Er is geen verbinding met Google Drive.', 409);
        }
        try {
            $granted = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);
        } catch (DriveError $error) {
            if ($error->reason === 'reconnect') {
                $this->settings->saveState(['needs_reconnect' => true]);
            }

            throw $error;
        }
        $this->rememberAccess($granted['access_token'], $granted['expires_in']);
        if ($this->settings->state()['needs_reconnect']) {
            $this->settings->saveState(['needs_reconnect' => false]);
        }

        return $granted['access_token'];
    }

    /**
     * @param  callable(): Response  $call
     *
     * @throws DriveError
     */
    private function send(callable $call): Response
    {
        try {
            return $call();
        } catch (ConnectionException $error) {
            throw new DriveError('unreachable', 'Google Drive is niet bereikbaar. Probeer het later opnieuw.', 502, $error);
        }
    }

    /**
     * A refusal of Google as a readable message, without the body of the answer.
     *
     * @throws DriveError
     */
    private function ensureOk(Response $response, string $action): void
    {
        if ($response->successful()) {
            return;
        }
        $reason = $response->json('error.errors.0.reason');
        $reason = is_string($reason) ? $reason : '';
        if ($response->status() === 403 && str_contains(strtolower($reason), 'quota')) {
            throw new DriveError('quota', 'Je Google Drive is vol: maak ruimte vrij of verlaag het aantal dagen dat back-ups op Drive blijven.', 507);
        }
        if (in_array($response->status(), [403, 404], true)) {
            throw new DriveError('forbidden', "Google weigert het {$action} ({$response->status()}). Controleer de toestemming en de map.");
        }

        throw new DriveError('google_error', "Google gaf een fout bij het {$action} ({$response->status()}).");
    }

    private function accessKey(): string
    {
        return 'backups:drive-access';
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $text);
    }
}
