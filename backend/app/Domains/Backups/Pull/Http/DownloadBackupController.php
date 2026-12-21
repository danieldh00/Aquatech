<?php

namespace App\Domains\Backups\Pull\Http;

use App\Domains\Backups\DriveError;
use App\Domains\Backups\Pull\BackupPull;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /api/backups/files/{name} (pull API, ADR 0165): one encrypted backup file or its `.hmac`, streamed. Only the
 * names of the app's dumps, WAL files and base backups; anything else is a 404, like a file that exists nowhere.
 */
final class DownloadBackupController
{
    public function __invoke(string $name, BackupPull $pull): BinaryFileResponse|JsonResponse
    {
        try {
            $file = BackupPull::allowed($name) ? $pull->open($name) : null;
        } catch (DriveError $error) {
            return new JsonResponse(['message' => $error->getMessage(), 'code' => 'drive_error'], 502, ['Cache-Control' => 'no-store']);
        }
        if ($file === null) {
            return new JsonResponse(['message' => 'Dit bestand bestaat niet.', 'code' => 'not_found'], 404, ['Cache-Control' => 'no-store']);
        }
        $response = new BinaryFileResponse($file['path'], 200, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store'], false);
        $response->setContentDisposition('attachment', $name);

        return $file['temporary'] ? $response->deleteFileAfterSend() : $response;
    }
}
