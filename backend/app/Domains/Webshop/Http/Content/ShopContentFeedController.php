<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Settings\Modules;
use App\Domains\Webshop\Content\ShopContent;
use App\Domains\Webshop\Content\ShopImages;
use App\Domains\Webshop\MeasurementSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The webshop content for the server-rendered shop (ADR 0138), server to server with the shop key: the published
 * blocks, menu tree and pages (with `?preview=1` the drafts first, for a staff preview the shop decides on) and the
 * uploaded pictures. `measurement` has the Google Analytics and Clarity IDs, only for a tool whose module is on. The shop cleans what it reads again and falls back on its own defaults when a part is null.
 * `features` carries the Beheer > Modules switches that only the shop front end can follow (planner in the shop,
 * Google Analytics, Microsoft Clarity), so a switch that is off also hides that part in the shop (ADR 0143).
 */
final class ShopContentFeedController
{
    /** GET /api/shop/content */
    public function show(Request $request, ShopContent $content, Modules $modules, MeasurementSettings $measurement): JsonResponse
    {
        $features = [
            'planner' => $modules->isOn('webshop-planner'),
            'analytics' => $modules->isOn('webshop-analytics'),
            'clarity' => $modules->isOn('webshop-clarity'),
        ];

        return new JsonResponse([...$content->forShop($request->boolean('preview')), 'features' => $features, 'measurement' => $measurement->forShop()], 200, ['Cache-Control' => 'no-store']);
    }

    /** GET /api/shop/content/images/{image} */
    public function image(string $image, ShopImages $images): Response
    {
        $file = $images->file($image);
        if ($file === null) {
            abort(404);
        }

        // A picture never changes under its id: the shop may keep it.
        return ShopImageResponse::of($file, 'private, max-age=86400, immutable');
    }
}
