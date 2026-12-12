<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Modules;
use App\Domains\Settings\SettingsText;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `module:<key>`: while the module (or the module it is part of or needs) is off, a writing request
 * gets 409 with code `module_off`. Reading keeps working, so stored data stays visible.
 */
final class EnsureModuleOn
{
    public function __construct(private readonly Modules $modules) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! $request->isMethodSafe() && ! $this->modules->isOn($module)) {
            return new JsonResponse(['message' => SettingsText::get('module_off'), 'code' => 'module_off'], 409);
        }

        return $next($request);
    }
}
