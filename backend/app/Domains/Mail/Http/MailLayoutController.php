<?php

namespace App\Domains\Mail\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailAccount;
use App\Domains\Mail\MailFrame;
use App\Domains\Mail\MailLayout;
use App\Domains\Mail\MailSample;
use App\Domains\Mail\RenderedMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Beheer > Mail-opmaak (ADR 0113, right `beheer`): show and save the layout, a preview of a layout that is not saved
 * yet, and a test mail to the own address. The preview is a small page the screen shows in a sandboxed frame (the
 * screen itself may not carry inline styles); it is kept for five minutes, only for the user who asked for it.
 */
final class MailLayoutController
{
    private const int PREVIEW_SECONDS = 300;

    public function show(MailLayout $layout): JsonResponse
    {
        return $this->view($layout);
    }

    public function update(MailLayoutRequest $request, MailLayout $layout, AuditLog $audit): JsonResponse
    {
        $saved = $layout->save($request->layout());
        $audit->record('mailopmaak_gewijzigd', self::user($request)->id, ['logo' => $saved['logoMode'], 'kop' => $saved['headerStyle']]);

        return $this->view($layout);
    }

    public function preview(MailLayoutRequest $request, MailFrame $frame): JsonResponse
    {
        $token = Str::random(40);
        Cache::put($this->previewKey(self::user($request), $token), $frame->preview(MailLayout::clean($request->layout())), self::PREVIEW_SECONDS);

        return new JsonResponse(['subject' => MailSample::SUBJECT, 'url' => '/api/admin/mail-layout/preview/'.$token]);
    }

    public function previewPage(Request $request, string $token): Response
    {
        $html = Cache::get($this->previewKey(self::user($request), $token));
        if (! is_string($html)) {
            throw new NotFoundHttpException;
        }

        return new Response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; frame-ancestors 'self'; sandbox",
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function test(MailLayoutRequest $request, MailFrame $frame, MailAccount $account, AuditLog $audit): JsonResponse
    {
        $user = self::user($request);
        if ($account->source() === 'none') {
            return new JsonResponse(['code' => 'mail_not_configured', 'message' => __('mail.not_configured')], 409);
        }
        Mail::to($user->email)->queue(new RenderedMail('Test: '.MailSample::SUBJECT, $frame->preview(MailLayout::clean($request->layout()))));
        $audit->record('mailopmaak_testmail', $user->id);

        return new JsonResponse(['message' => __('mail.test_queued', ['address' => $user->email])], 202);
    }

    private function view(MailLayout $layout): JsonResponse
    {
        $style = $layout->style();

        return (new JsonResponse([
            'data' => $layout->get(),
            'defaults' => MailLayout::DEFAULTS,
            'effective' => ['headerColor' => $style['headerColor'], 'buttonColor' => $style['buttonColor'], 'accentColor' => $style['accentColor'], 'hasLogo' => $style['logo'] !== null],
        ]))->header('Cache-Control', 'no-store');
    }

    private function previewKey(User $user, string $token): string
    {
        return 'mail-layout-preview:'.$user->id.':'.preg_replace('/[^A-Za-z0-9]/', '', $token);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new NotFoundHttpException;
        }

        return $user;
    }
}
