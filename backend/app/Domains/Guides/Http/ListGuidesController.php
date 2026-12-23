<?php

namespace App\Domains\Guides\Http;

use App\Domains\Guides\Guide;
use App\Domains\Guides\GuideLibrary;
use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\Modules;
use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The page Handleidingen: every guide, with per module and right whether this user has what the guide needs. */
final class ListGuidesController
{
    public function __invoke(Request $request, GuideLibrary $library, Modules $modules): JsonResponse
    {
        abort_unless($library->isOpen(), 404);
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse([
            'data' => array_map(static fn (Guide $guide): array => [
                'melding' => $guide->melding,
                'title' => $guide->title,
                'what' => $guide->what,
                'screens' => $guide->screens,
                'steps' => $guide->steps,
                'modules' => array_map(static fn (string $key): array => [
                    'label' => ModuleRegistry::find($key)->label ?? $key,
                    'ok' => $modules->isOn($key),
                ], $guide->modules),
                'rights' => array_map(static fn (string $key): array => [
                    'label' => Rights::label($key),
                    'ok' => $user->hasRight($key),
                ], $guide->rights),
                'settings' => $guide->settings,
            ], $library->all()),
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
