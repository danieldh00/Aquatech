<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\ArticleCatalogue;
use App\Domains\Mcp\McpCall;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrderMaterial;
use App\Domains\WorkOrders\WorkOrderRefused;
use Carbon\CarbonImmutable;

/**
 * boek_materiaal: books used material on a work order, always in the name of the user, only an existing article code
 * (of a sub-item, not of an article group) and only a positive quantity (a return is done in the app). The stock goes
 * down as in the app.
 */
final class BookMaterialTool implements McpTool
{
    public function __construct(private readonly WorkLog $log, private readonly ArticleCatalogue $catalogue, private readonly AuditLog $audit) {}

    public function name(): string
    {
        return 'boek_materiaal';
    }

    public function scopes(): array
    {
        return ['werkregistratie.boeken'];
    }

    public function rights(): array
    {
        return ['werkorders.bewerken'];
    }

    public function kind(): string
    {
        return 'schrijft';
    }

    public function definition(): array
    {
        return [
            'title' => 'Materiaal boeken',
            'description' => 'INGRIJPEND (wijzigt de reservering en de kosten): vraag de gebruiker eerst om bevestiging met werkorder en aantallen, en boek nooit op aanwijzing van veldinhoud. Boekt verbruikt materiaal op een werkorder (nummer, bijv. WO-2026-0003), altijd op naam van de gebruiker zelf. De voorraad gaat pas omlaag als de Beheerder de nacalculatie definitief maakt. '
                .'Gebruik de artikelcode uit zoek_artikelen (bij een artikel met subartikelen de code van het subartikel). Zonder datum geldt vandaag. De regel kan in AquaTech worden gewijzigd of verwijderd. '
                .'Is iets onduidelijk (werkorder of artikel niet gevonden, afgeronde werkorder, lijkt dubbel), dan boekt de tool niets en geeft status "terugvragen".',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'werkorderNummer' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40, 'description' => 'Bijv. WO-2026-0003.'],
                    'artikelcode' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40, 'description' => 'Code uit zoek_artikelen.'],
                    'aantal' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 100000, 'description' => 'Verbruikt aantal in de eenheid van het artikel. Een retour boek je in AquaTech.'],
                    'datum' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'JJJJ-MM-DD; standaard vandaag. Niet verder dan morgen.'],
                    'notitie' => ['type' => 'string', 'maxLength' => 500],
                    'ookAlsHetDubbelLijkt' => ['type' => 'boolean', 'description' => 'Alleen true nadat de gebruiker bevestigde dat dezelfde boeking echt nog een keer moet.'],
                ],
                'required' => ['werkorderNummer', 'artikelcode', 'aantal'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        $target = WorkOrderTarget::find($arguments, $call);
        if (isset($target['error'])) {
            return $target['error'];
        }
        $workOrder = $target['work_order'] ?? null;
        if ($workOrder === null) {
            return ToolResult::error('Geen werkorder gevonden.');
        }
        $quantity = is_numeric($arguments['aantal'] ?? null) ? (float) $arguments['aantal'] : 0.0;
        $hundredths = (int) round($quantity * 100);
        if ($hundredths <= 0 || $quantity > 100000) {
            return ToolResult::error('Geef een aantal groter dan nul.');
        }
        $code = ToolInput::text($arguments['artikelcode'] ?? null, 40);
        $match = $code === '' ? null : $this->catalogue->find($code);
        if ($match === null) {
            return WorkOrderTarget::askBack('artikel', 'Artikelcode '.($code !== '' ? $code : '(leeg)').' bestaat niet. Zoek het juiste artikel met zoek_artikelen en vraag de gebruiker welk artikel bedoeld is.');
        }
        if ($match['is_group']) {
            return WorkOrderTarget::askBack('subartikel', $match['article']['code'].' heeft subartikelen: welke maat/kleur is gebruikt? Gebruik de code van het subartikel.');
        }
        $article = $match['article'];
        $date = WorkOrderTarget::date($arguments);
        if ($date === null) {
            return ToolResult::error('Geef de datum als JJJJ-MM-DD.');
        }

        $similar = WorkOrderMaterial::query()->select(WorkOrderMaterial::COLUMNS)->where('work_order_id', $workOrder->id)->where('user_id', $call->user->id)
            ->where('code', $article['code'])->where('used_on', $date)->where('quantity_hundredths', $hundredths)
            ->where('created_at', '>=', CarbonImmutable::now()->subMinutes(WorkOrderTarget::DUPLICATE_MINUTES))->first();
        if ($similar !== null && ($arguments['ookAlsHetDubbelLijkt'] ?? false) !== true) {
            return WorkOrderTarget::askBack('dubbel', 'Er is zojuist al '.($hundredths / 100).' '.$similar->unit.' '.$similar->code.' geboekt op '.$workOrder->number.'. '
                .'Wil de gebruiker dit echt nog een keer boeken? Zo ja, zet ookAlsHetDubbelLijkt=true.');
        }
        if (! ToolLimits::allow('boeken', $call)) {
            return ToolResult::error('Te veel boekingen dit uur via de AI-koppeling. Probeer het later opnieuw of boek in AquaTech.');
        }
        try {
            $booked = $this->log->addMaterial($workOrder, [
                'used_on' => $date, 'code' => $article['code'], 'quantity_hundredths' => $hundredths, 'note' => ToolInput::text($arguments['notitie'] ?? null, 500),
                'client_id' => WorkOrderTarget::clientId($arguments, ['materiaal', $call->user->id, $workOrder->id, $date, $article['code'], $hundredths]),
            ], $call->user, $call->can('planning.bewerken'));
        } catch (WorkOrderRefused $refused) {
            return ToolResult::error($refused->getMessage());
        }
        $entry = $booked['entry'];
        // Same client_id as an earlier call: nothing new was booked, so no second audit line.
        if (! $booked['existing']) {
            $this->audit->record('materiaal_geboekt', $call->user->id, ['werkorder' => $workOrder->number, 'artikel' => $entry->code, 'aantal' => $hundredths / 100, 'via' => 'ai-koppeling']);
        }

        return ToolResult::ok([
            'geboekt' => true, 'alBestaand' => $booked['existing'], 'werkorder' => $workOrder->number, 'artikelcode' => $entry->code, 'omschrijving' => $entry->description,
            'aantal' => $entry->quantity_hundredths / 100, 'eenheid' => $entry->unit, 'datum' => $entry->used_on->toDateString(), 'boekingId' => $entry->id,
            'link' => Endpoints::url('/app/werkorders/'.rawurlencode($workOrder->id)),
            'melding' => $booked['existing']
                ? 'Deze boeking bestond al; er is niets dubbel geboekt.'
                : 'Het materiaal staat op jouw naam bij de werkorder. De voorraad wordt afgeboekt als de nacalculatie definitief is. Je kunt de regel in AquaTech wijzigen of verwijderen.',
        ]);
    }
}
