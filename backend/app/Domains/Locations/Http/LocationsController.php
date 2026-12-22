<?php

namespace App\Domains\Locations\Http;

use App\Domains\Locations\Locations;
use App\Domains\Portal\CustomerPortal;
use App\Domains\Settings\Modules;
use App\Domains\Settings\SettingsText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Installatiedossier per locatie (ADR 0101). Staff (right `werkorders`) see every location of the tenant; the quotes
 * with their totals only with the right `offertes`. A customer in Mijn portaal sees only their own work orders and
 * meldingen at the address; a key with nothing of theirs is a 404.
 */
final class LocationsController
{
    public function __construct(private readonly Locations $locations) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['items' => $this->locations->list()], 200, ['Cache-Control' => 'no-store']);
    }

    public function show(Request $request, string $key): JsonResponse
    {
        $user = $request->user();
        $dossier = $this->locations->get($key, null, $user instanceof User && $user->hasRight('offertes.inzien'));

        return $dossier === null ? throw new NotFoundHttpException : new JsonResponse($dossier, 200, ['Cache-Control' => 'no-store']);
    }

    public function portal(Request $request, string $key, CustomerPortal $portal, Modules $modules): JsonResponse
    {
        // Like the old app (configuration.blocked): with the part switched off, reading is refused too.
        if (! $modules->isOn('installatiedossier')) {
            return new JsonResponse(['message' => SettingsText::get('module_off'), 'code' => 'module_off'], 409);
        }
        $user = $request->user();
        if (! $user instanceof User) {
            throw new NotFoundHttpException;
        }
        $dossier = $this->locations->get($key, $portal->requireCustomer($user));

        return $dossier === null ? throw new NotFoundHttpException : new JsonResponse($dossier, 200, ['Cache-Control' => 'no-store']);
    }
}
