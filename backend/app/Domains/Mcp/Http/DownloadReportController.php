<?php

namespace App\Domains\Mcp\Http;

use App\Domains\Mcp\ReportDownloads;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Hands out an Excel report the AI app made. Only the signed-in user who asked for it gets it; anyone else (or after
 * 15 minutes, or once the rights of that user changed) gets 404, so a link that leaks is worth nothing.
 */
final class DownloadReportController
{
    public function __invoke(Request $request, ReportDownloads $downloads, string $token): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $report = $downloads->get($user, $token);
        abort_if($report === null, 404);

        return new Response($report['content'], 200, [
            'Content-Type' => ReportDownloads::XLSX_TYPE,
            'Content-Disposition' => 'attachment; filename="'.$report['fileName'].'"',
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
