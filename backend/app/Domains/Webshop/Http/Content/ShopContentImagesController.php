<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Content\ShopImages;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pictures of Beheer > Webshop-inhoud (ADR 0138): upload, show (for the editor) and delete an unused one.
 */
final class ShopContentImagesController
{
    public function __construct(private readonly ShopImages $images, private readonly AuditLog $audit) {}

    /** POST /api/webshop/content/images */
    public function store(UploadShopImageRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $image = $this->images->add($request->bytes(), $request->fileName(), $actor->id);
        $this->audit->record('webshop.image_added', $actor->id, ['image' => $image['id'], 'name' => $image['name']]);

        return new JsonResponse(['image' => $image, 'images' => $this->images->list()], 201);
    }

    /** GET /api/webshop/content/images/{image} */
    public function show(string $image): Response
    {
        $file = $this->images->file($image);
        if ($file === null) {
            abort(404);
        }

        return ShopImageResponse::of($file, 'private, max-age=3600');
    }

    /** DELETE /api/webshop/content/images/{image} */
    public function destroy(Request $request, string $image): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->images->remove($image);
        $this->audit->record('webshop.image_deleted', $actor->id, ['image' => $image]);

        return new JsonResponse(['images' => $this->images->list()]);
    }
}
