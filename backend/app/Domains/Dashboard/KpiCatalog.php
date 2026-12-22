<?php

namespace App\Domains\Dashboard;

/**
 * The fixed KPIs of the dashboard and the periods they can follow (as kpi-catalog.js of the old application). A new
 * KPI is one line in `all()` and one `match` arm in `KpiValues`; Beheer and the dashboard follow by themselves.
 */
final class KpiCatalog
{
    /** Periods for KPIs that cover a stretch of time. */
    public const array PERIODS = [
        'week' => 'Deze week',
        'maand' => 'Deze maand',
        '30dagen' => 'Laatste 30 dagen',
        'jaar' => 'Dit jaar',
    ];

    public const string DEFAULT_PERIOD = 'maand';

    /** @var list<KpiDefinition>|null */
    private static ?array $all = null;

    /**
     * @return list<KpiDefinition>
     */
    public static function all(): array
    {
        return self::$all ??= [
            new KpiDefinition('openstaand', 'Openstaand bedrag', 'Totaal van alle definitieve, nog niet betaalde facturen.', 'facturen', ['facturen.inzien', 'gegevens.projectbedragen'], '/facturen', enabled: true),
            new KpiDefinition('vervallen', 'Vervallen facturen', 'Aantal definitieve facturen dat over de vervaldatum is.', 'facturen', ['facturen.inzien'], '/facturen', enabled: true),
            new KpiDefinition('omzet', 'Gefactureerd', 'Omzet excl. btw van definitieve en betaalde facturen (credits afgetrokken) in de gekozen periode.', 'facturen', ['facturen.inzien', 'gegevens.projectbedragen'], '/facturen', periodic: true, enabled: true),
            new KpiDefinition('offertes', 'Open offertes', 'Verzonden offertes die nog op antwoord wachten.', 'offertes', ['offertes.inzien'], '/offertes', enabled: true),
            new KpiDefinition('offertes_akkoord', 'Geaccepteerde offertes', 'Offertes waarop de klant in de gekozen periode akkoord gaf.', 'offertes', ['offertes.inzien'], '/offertes', periodic: true),
            new KpiDefinition('werkorders_open', 'Open werkorders', 'Werkorders die nog niet gereed of geannuleerd zijn.', 'werkorders', ['werkorders.inzien'], '/werkorders'),
            new KpiDefinition('webshop_nieuw', 'Te verzenden bestellingen', 'Webshopbestellingen met status Nieuw.', 'webshop', ['verkooporders.inzien'], '/bestellingen'),
            new KpiDefinition('webshop_omzet', 'Webshop-omzet', 'Totaal van de webshopbestellingen (zonder geannuleerde) in de gekozen periode.', 'webshop', ['verkooporders.inzien', 'gegevens.projectbedragen'], '/bestellingen', periodic: true),
            new KpiDefinition('winst', 'Brutowinst', 'Omzet excl. btw min kosten in de gekozen periode: webshopartikelen tegen FIFO-inkoopwaarde, plus werkorders met een definitieve factuur (materiaal tegen inkoopprijs, uren tegen de kostprijs per uur). Wat geen bekende kostprijs heeft telt niet mee en wordt apart gemeld.', 'facturen', ['gegevens.nacalculatie', 'gegevens.projectbedragen'], '/facturen', periodic: true, enabled: true),
            new KpiDefinition('marge', 'Marge', 'Brutowinst als percentage van de omzet met bekende kostprijs, in de gekozen periode.', 'facturen', ['gegevens.nacalculatie'], '/facturen', periodic: true, enabled: true),
            new KpiDefinition('voorraad_minimum', 'Onder minimumvoorraad', 'Artikelen met een minimumvoorraad waarvan de voorraad daaronder zit.', 'voorraad', ['voorraad.inzien'], '/artikelen/voorraad'),
            new KpiDefinition('inkooporders_open', 'Inkooporders onderweg', 'Bestelde en deels ontvangen inkooporders.', 'voorraad', ['inkoop.inzien'], '/inkooporders'),
            new KpiDefinition('bezetting', 'Bezetting deze week', 'Ingeplande werkorders deze week en het aantal uitvoerders (voor later, standaard uit).', 'planning', ['planning.inzien'], '/planning'),
        ];
    }

    public static function find(string $key): ?KpiDefinition
    {
        foreach (self::all() as $definition) {
            if ($definition->key === $key) {
                return $definition;
            }
        }

        return null;
    }
}
