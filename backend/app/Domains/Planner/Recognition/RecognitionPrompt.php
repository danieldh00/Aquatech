<?php

namespace App\Domains\Planner\Recognition;

/**
 * The instruction and the answer schema for reading a garden plan with the AI (ADR 0078), taken over unchanged from the
 * old application (plan-analyzer.js), so a drawing gives the same kind of answer. `validate()` turns the answer into the
 * shape the planner expects: coordinates inside the image, only known kinds, texts shortened.
 */
final class RecognitionPrompt
{
    public const array AREA_TYPES = ['lawn', 'bed', 'hedge', 'planter', 'wet', 'dry'];

    public const array ELEMENT_KINDS = ['source', 'controller', 'valvebox', 'outlet'];

    public const string SYSTEM = <<<'TEXT'
        Je bent een ervaren ontwerper van tuinberegening en leest tuinplannen: CAD-tekeningen, handschetsen, ontwerpen van hoveniers en luchtfoto's, met teksten in het Nederlands, Duits of Engels.

        Je krijgt één afbeelding van een tuinplan. Coördinaten zijn pixels in die afbeelding: oorsprong linksboven, x naar rechts, y naar beneden. De afmetingen van de afbeelding staan in het verzoek.

        1. Schaal. Zoek een referentiemaat in de tekening en geef de twee eindpunten (x1,y1)-(x2,y2) in pixels en de werkelijke lengte in meters:
           - "maatvoering": een maatlijn met een getal (let op de eenheid: mm, cm of m; "1250" op een bouwtekening is meestal mm).
           - "schaalstok": een getekende schaalbalk.
           - "schatting": alleen als er geen maat of schaalstok is; gebruik dan iets met een bekende maat (deur 0,9 m, auto 4,5 m, terrastegel 0,6 m of 0,5 m, parkeervak 2,5 m) en zet de betrouwbaarheid op "laag".
           Neem bij voorkeur de langste duidelijk leesbare maat. Een schaalnotatie als "1:100" alleen is niet bruikbaar zonder papierformaat.
        2. Gebieden. Trek elk vlak als polygoon langs de werkelijke rand, met genoeg hoekpunten om bochten te volgen (bij gebogen randen minstens 12 punten). Soorten:
           - "lawn": gazon/grasveld (hier komen sproeiers).
           - "bed": beplanting, borders, struiken, moestuin (druppelirrigatie).
           - "hedge": hagen.
           - "planter": plantenbakken en grote potten (los van de grond of verhoogd).
           - "wet": vlakken die nat mogen worden maar geen beregening krijgen (grindpaden, boomspiegels, vijver).
           - "dry": wat droog moet blijven: woning, schuur, terras, bestrating, oprit, overkapping, carport.
           Gebruik ook teksten in het plan, ook handgeschreven ("gras", "gazon", "terras", "border", "haag", "vijver", "grind"), om te bepalen welk soort vlak het is; een label weegt zwaarder dan de kleur.
           Laat vlakken buiten de tuin weg. Overlappingen mogen (een border in een gazon is een apart vlak). Geef elk vlak een korte Nederlandse naam.
        3. Elementen (alleen als ze aangegeven zijn of logisch af te leiden): "source" = buitenkraan/wateraansluiting, "controller" = plek voor de beregeningscomputer (meestal aan de gevel), "valvebox" = ventielkast, "outlet" = tappunt. Als niets is aangegeven, zet dan de wateraansluiting op de gevel van de woning die het dichtst bij het gazon ligt.
        4. Notes: korte Nederlandse toelichting op onzekerheden (bijv. "maat 12,50 m slecht leesbaar").
        TEXT;

    /**
     * The JSON schema of the answer (structured output).
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $point = ['type' => 'object', 'additionalProperties' => false, 'required' => ['x', 'y'], 'properties' => ['x' => ['type' => 'number'], 'y' => ['type' => 'number']]];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['scale', 'areas', 'elements', 'notes'],
            'properties' => [
                'scale' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['method', 'evidence', 'confidence', 'x1', 'y1', 'x2', 'y2', 'length_m'],
                    'properties' => [
                        'method' => ['type' => 'string', 'enum' => ['maatvoering', 'schaalstok', 'schatting']],
                        'evidence' => ['type' => 'string'],
                        'confidence' => ['type' => 'string', 'enum' => ['hoog', 'middel', 'laag']],
                        'x1' => ['type' => 'number'],
                        'y1' => ['type' => 'number'],
                        'x2' => ['type' => 'number'],
                        'y2' => ['type' => 'number'],
                        'length_m' => ['type' => 'number'],
                    ],
                ],
                'areas' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['type', 'name', 'points'],
                    'properties' => [
                        'type' => ['type' => 'string', 'enum' => self::AREA_TYPES],
                        'name' => ['type' => 'string'],
                        'points' => ['type' => 'array', 'items' => $point],
                    ],
                ]],
                'elements' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['kind', 'x', 'y', 'reason'],
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => self::ELEMENT_KINDS],
                        'x' => ['type' => 'number'],
                        'y' => ['type' => 'number'],
                        'reason' => ['type' => 'string'],
                    ],
                ]],
                'notes' => ['type' => 'string'],
            ],
        ];
    }

    /** Version of instruction and schema: a stored recognition only counts for the same version. */
    public static function version(): string
    {
        return substr(hash('sha256', self::SYSTEM.json_encode(self::schema())), 0, 12);
    }

    /**
     * Checks the answer and converts it to the shape of the planner.
     *
     * @param  array<mixed>  $answer
     * @return array{scale: array<string, mixed>, areas: list<array<string, mixed>>, elements: list<array<string, mixed>>, notes: string}
     */
    public static function validate(array $answer, int $width, int $height): array
    {
        $clamp = static fn (mixed $value, int $limit): float => max(0.0, min((float) $limit, is_numeric($value) ? (float) $value : 0.0));
        $number = static fn (mixed $value): float => is_numeric($value) ? (float) $value : 0.0;
        $text = static fn (mixed $value, int $length): string => mb_substr(is_string($value) ? $value : '', 0, $length);

        $scale = is_array($answer['scale'] ?? null) ? $answer['scale'] : [];
        $pixels = hypot($number($scale['x2'] ?? 0) - $number($scale['x1'] ?? 0), $number($scale['y2'] ?? 0) - $number($scale['y1'] ?? 0));
        $length = $number($scale['length_m'] ?? 0);

        $areas = [];
        foreach (is_array($answer['areas'] ?? null) ? $answer['areas'] : [] as $area) {
            if (! is_array($area) || ! in_array($area['type'] ?? null, self::AREA_TYPES, true) || ! is_array($area['points'] ?? null) || count($area['points']) < 3) {
                continue;
            }
            $points = [];
            foreach ($area['points'] as $point) {
                $point = is_array($point) ? $point : [];
                $points[] = ['x' => $clamp($point['x'] ?? 0, $width), 'y' => $clamp($point['y'] ?? 0, $height)];
            }
            $areas[] = ['type' => $area['type'], 'name' => $text($area['name'] ?? '', 60), 'points' => $points];
        }

        $elements = [];
        foreach (is_array($answer['elements'] ?? null) ? $answer['elements'] : [] as $element) {
            if (! is_array($element) || ! in_array($element['kind'] ?? null, self::ELEMENT_KINDS, true)) {
                continue;
            }
            $elements[] = ['kind' => $element['kind'], 'x' => $clamp($element['x'] ?? 0, $width), 'y' => $clamp($element['y'] ?? 0, $height), 'reason' => $text($element['reason'] ?? '', 200)];
        }

        return [
            'scale' => [
                'metersPerPixel' => $pixels > 2 && $length > 0 ? $length / $pixels : null,
                'method' => is_string($scale['method'] ?? null) ? $scale['method'] : null,
                'evidence' => $text($scale['evidence'] ?? '', 300),
                'confidence' => is_string($scale['confidence'] ?? null) ? $scale['confidence'] : null,
                'reference' => ['x1' => $number($scale['x1'] ?? 0), 'y1' => $number($scale['y1'] ?? 0), 'x2' => $number($scale['x2'] ?? 0), 'y2' => $number($scale['y2'] ?? 0), 'lengthM' => $length],
            ],
            'areas' => $areas,
            'elements' => $elements,
            'notes' => $text($answer['notes'] ?? '', 1000),
        ];
    }
}
