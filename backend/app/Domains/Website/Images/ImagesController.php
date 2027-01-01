<?php

namespace App\Domains\Website\Images;

use App\Domains\Audit\AuditLog;
use App\Domains\Website\Transfer\WebsiteImport;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** The images to choose from for a page, and uploading a new one. They show under /storage/. */
final readonly class ImagesController
{
    public function __construct(private ImageLibrary $images, private AuditLog $audit) {}

    /** GET /api/website/images */
    public function index(): JsonResponse
    {
        return new JsonResponse(['images' => $this->images->paths()]);
    }

    /** POST /api/website/images */
    public function store(UploadImageRequest $request): JsonResponse
    {
        WebsiteImport::mustBeDone();
        /** @var User $actor */
        $actor = $request->user();
        $photo = $request->photo();
        $path = $this->images->add((string) $photo->get(), $photo->getClientOriginalName());
        $this->audit->record('website.image_added', $actor->id, ['name' => $path]);

        return new JsonResponse(['path' => $path], 201);
    }
}
