<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\ModuleRoutes;
use App\Domains\Settings\Modules;
use App\Domains\Settings\SettingsText;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API middleware: applies ModuleRoutes to every request. A request on an address of a module that is off gets 409
 * `module_off` (for a `write` rule only writing requests). Runs after authentication and the right check, so a
 * visitor without access never learns whether a module is on.
 */
final class EnforceModuleRoutes
{
    public function __construct(private readonly Modules $modules) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach (ModuleRoutes::RULES as $rule) {
            if ($rule['scope'] === 'write' && $request->isMethodSafe()) {
                continue;
            }
            if (! $request->is(...$rule['paths']) || $request->is(...($rule['except'] ?? []))) {
                continue;
            }
            if (! $this->modules->isOn($rule['module'])) {
                return new JsonResponse(['message' => SettingsText::get('module_off'), 'code' => 'module_off'], 409);
            }
        }

        return $next($request);
    }
}
