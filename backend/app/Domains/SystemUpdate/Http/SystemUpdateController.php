<?php

namespace App\Domains\SystemUpdate\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\SystemUpdate\SystemUpdate;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beheer > Systeem > Updates (ADR 0147), right `systeem`: what runs and what is available, "Nu controleren", "Nu updaten"
 * (own password again), automatic updating and the roll-out window. The app only writes request files; the host does
 * the work (servertaak 0006).
 */
final class SystemUpdateController
{
    public function __construct(private readonly SystemUpdate $update, private readonly AuditLog $audit) {}

    /** GET /api/admin/system-update */
    public function show(): JsonResponse
    {
        return $this->answer();
    }

    /** POST /api/admin/system-update: install the build the screen showed. */
    public function install(InstallRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        $running = $this->update->runningBuild();
        $out = $this->update->requestInstall($request->build(), $actor->id, $actor->name);
        if (isset($out['error'])) {
            return $this->refused($out);
        }
        $this->audit->record('update.aangevraagd', $actor->id, ['versie' => $request->build(), 'van' => $running]);

        return $this->answer(202);
    }

    /** POST /api/admin/system-update/check: look for a new version, install nothing. */
    public function check(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $out = $this->update->requestCheck($actor->id, $actor->name);
        if (isset($out['error'])) {
            return $this->refused($out);
        }
        if (($out['started'] ?? false) === true) {
            $this->audit->record('update.controle', $actor->id);
        }

        return $this->answer(202);
    }

    /** DELETE /api/admin/system-update/request: withdraw a request the host has not picked up yet. */
    public function cancel(Request $request): JsonResponse
    {
        $pending = $this->update->pending();
        if (! $this->update->cancel()) {
            return new JsonResponse(['message' => 'Er staat geen aanvraag open (misschien is de update al begonnen).'], 404);
        }
        $this->audit->record('update.ingetrokken', $this->actor($request)->id, ['versie' => $pending['version'] ?? null]);

        return $this->answer();
    }

    /** PUT /api/admin/system-update/auto */
    public function auto(AutoRequest $request): JsonResponse
    {
        if (! $this->update->configured()) {
            return $this->refused(['error' => 'not_configured', 'message' => 'Updaten vanuit de app is op deze server niet ingericht.', 'status' => 501]);
        }
        $this->update->setAuto($request->boolean('auto'));
        $this->audit->record('update.automatisch', $this->actor($request)->id, ['aan' => $request->boolean('auto')]);

        return $this->answer();
    }

    /** PUT /api/admin/system-update/window */
    public function window(WindowRequest $request): JsonResponse
    {
        if (! $this->update->configured()) {
            return $this->refused(['error' => 'not_configured', 'message' => 'Updaten vanuit de app is op deze server niet ingericht.', 'status' => 501]);
        }
        $this->update->setWindow($request->boolean('enabled'), $request->string('start')->toString(), $request->string('end')->toString());
        $this->audit->record('update.uitrolvenster', $this->actor($request)->id, [
            'aan' => $request->boolean('enabled'), 'van' => $request->string('start')->toString(), 'tot' => $request->string('end')->toString(),
        ]);

        return $this->answer();
    }

    private function answer(int $status = 200): JsonResponse
    {
        return new JsonResponse($this->update->view(), $status, ['Cache-Control' => 'no-store']);
    }

    /**
     * @param  array<string, mixed>  $out
     */
    private function refused(array $out): JsonResponse
    {
        return new JsonResponse(['error' => $out['error'], 'message' => $out['message']], is_int($out['status'] ?? null) ? $out['status'] : 400);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
