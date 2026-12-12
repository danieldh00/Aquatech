<?php

namespace App\Domains\Planner\Recognition;

use App\Domains\Articles\Media\ImageCleaner;
use App\Domains\Planner\Plan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * The measuring corpus of the plan recognition (ADR 0118, `planCorpus` of the old application): with the setting on, an
 * approved plan keeps its drawing (encrypted with the app key, metadata removed) and the final plan in pixels of that
 * drawing, so the local recognition can be measured and improved with it. One row per plan (the row of source `plan`);
 * a new approval replaces the old corpus.
 */
final class PlanCorpus
{
    public const int MAX_BYTES = 8 * 1024 * 1024;

    public const int MAX_SIDE = 8000;

    private const array AREA_TYPES = ['lawn', 'bed', 'hedge', 'planter', 'wet', 'dry'];

    private const array ELEMENT_KINDS = ['source', 'controller', 'valvebox', 'outlet'];

    private const int MAX_AREAS = 100;

    private const int MAX_POINTS = 400;

    private const int MAX_ELEMENTS = 20;

    /**
     * Checks the drawing (a data URL of a picture): content, size and metadata.
     *
     * @return array{bytes: string, width: int, height: int}|null
     */
    public static function cleanImage(mixed $dataUrl): ?array
    {
        if (! is_string($dataUrl) || preg_match('#^data:image/(?:png|jpeg|webp);base64,([A-Za-z0-9+/]+={0,2})$#', $dataUrl, $match) !== 1) {
            return null;
        }
        $bytes = base64_decode($match[1], true);
        if ($bytes === false) {
            return null;
        }
        $image = ImageCleaner::clean($bytes, self::MAX_BYTES, self::MAX_SIDE);

        return $image === null ? null : ['bytes' => $image['bytes'], 'width' => $image['width'], 'height' => $image['height']];
    }

    /**
     * Checks the final plan the planner sends with an approved plan (coordinates in pixels of the drawing).
     *
     * @return array{areas: list<array{type: string, points: list<array{x: float, y: float}>}>, elements: list<array{kind: string, x: float, y: float}>, metersPerPixel: float|null}|null
     */
    public static function cleanFinalPlan(mixed $raw, int $width, int $height): ?array
    {
        if (! is_array($raw) || ! is_array($raw['areas'] ?? null) || count($raw['areas']) > self::MAX_AREAS) {
            return null;
        }
        $margin = max($width, $height);
        $coordinate = static fn (mixed $value, int $limit): ?float => (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= -$margin && $value <= $limit + $margin
            ? round((float) $value, 2) : null;
        $areas = [];
        foreach ($raw['areas'] as $area) {
            if (! is_array($area) || ! in_array($area['type'] ?? null, self::AREA_TYPES, true) || ! is_array($area['points'] ?? null)
                || count($area['points']) < 3 || count($area['points']) > self::MAX_POINTS) {
                return null;
            }
            $points = [];
            foreach ($area['points'] as $point) {
                $x = is_array($point) ? $coordinate($point['x'] ?? null, $width) : null;
                $y = is_array($point) ? $coordinate($point['y'] ?? null, $height) : null;
                if ($x === null || $y === null) {
                    return null;
                }
                $points[] = ['x' => $x, 'y' => $y];
            }
            $areas[] = ['type' => (string) $area['type'], 'points' => $points];
        }
        $elements = [];
        foreach (array_slice(is_array($raw['elements'] ?? null) ? array_values($raw['elements']) : [], 0, self::MAX_ELEMENTS) as $element) {
            $x = is_array($element) ? $coordinate($element['x'] ?? null, $width) : null;
            $y = is_array($element) ? $coordinate($element['y'] ?? null, $height) : null;
            if (is_array($element) && in_array($element['kind'] ?? null, self::ELEMENT_KINDS, true) && $x !== null && $y !== null) {
                $elements[] = ['kind' => (string) $element['kind'], 'x' => $x, 'y' => $y];
            }
        }
        $scale = $raw['metersPerPixel'] ?? null;

        return ['areas' => $areas, 'elements' => $elements, 'metersPerPixel' => (is_int($scale) || is_float($scale)) && $scale > 0 && $scale < 100 ? (float) $scale : null];
    }

    /**
     * Keeps the drawing and the final plan of an approved plan; a new approval replaces the earlier corpus.
     *
     * @param  array{bytes: string, width: int, height: int}  $image
     * @param  array<string, mixed>  $finalPlan
     */
    public function save(string $planId, ?string $userId, array $image, array $finalPlan): void
    {
        DB::transaction(function () use ($planId, $userId, $image, $finalPlan): void {
            // Locking the plan row lets two requests at once update one row instead of both inserting.
            Plan::query()->select(['id'])->whereKey($planId)->lockForUpdate()->first();
            $row = PlanRecognition::query()->select(['id'])->where('source', 'plan')->where('plan_id', $planId)->lockForUpdate()->first() ?? new PlanRecognition;
            $row->forceFill([
                'source' => 'plan', 'plan_id' => $planId, 'user_id' => $userId,
                'corpus_image' => Crypt::encryptString($image['bytes']), 'corpus_width' => $image['width'], 'corpus_height' => $image['height'],
                'corpus_final' => $finalPlan,
            ])->save();
        });
    }
}
