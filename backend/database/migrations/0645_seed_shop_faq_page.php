<?php

use App\Domains\Webshop\Content\ContentSanitizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The page "Veelgestelde vragen" (slug veelgestelde-vragen) that the footer and the contact page link to. The old app had
 * no default for it, so a shop that never wrote it showed "Pagina niet gevonden". Every organisation that keeps webshop
 * content gets a published page, made only from the published terms and the right of withdrawal (no invented facts).
 * An existing page is never touched. Pickup is deliberately not mentioned.
 */
return new class extends Migration
{
    private const KEY = 'page:veelgestelde-vragen';

    public function up(): void
    {
        $page = ContentSanitizer::page('veelgestelde-vragen', [
            'title' => 'Veelgestelde vragen',
            'description' => 'Antwoorden over bezorgen, retourneren, btw en klachten bij Aquatechshop.nl.',
            'type' => 'informatie',
            'column' => 'niet',
            'blocks' => [['type' => 'faq', 'title' => '', 'items' => $this->items()]],
        ]);
        $json = json_encode($page, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $tenants = DB::table('shop_content')->distinct()->pluck('tenant_id');
        foreach ($tenants as $tenantId) {
            if (DB::table('shop_content')->where('tenant_id', $tenantId)->where('key', self::KEY)->exists()) {
                continue;
            }
            DB::table('shop_content')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'key' => self::KEY,
                'draft' => $json, 'published' => $json, 'published_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Only the pages this migration made: nobody edited or published them (no user on the row).
        DB::table('shop_content')->where('key', self::KEY)->whereNull('updated_by')->whereNull('published_by')->delete();
    }

    /** @return list<array{question: string, answer: string}> */
    private function items(): array
    {
        return [
            ['question' => 'Hoe worden bestellingen bezorgd?', 'answer' => 'Wij leveren aan het adres dat je bij het afrekenen opgeeft, via DPD. De verzendkosten staan bij het afrekenen vermeld voordat je bestelt. Genoemde levertijden zijn indicatief.'],
            ['question' => 'Zijn de prijzen inclusief btw?', 'answer' => 'Voor consumenten zijn de prijzen inclusief btw. Zakelijke klanten zien en betalen de prijzen exclusief btw, waarna de btw bij het afrekenen wordt opgeteld of, voor een levering aan een btw-plichtige in een ander EU-land, wordt verlegd.'],
            ['question' => 'Kan ik een bestelling retourneren?', 'answer' => 'Consumenten mogen een bestelling binnen 14 dagen na ontvangst zonder opgave van reden herroepen. Log in op je account, open de bestelling onder Mijn bestellingen en kies Retour aanvragen. Alle details en het modelformulier staan op de pagina Herroepingsrecht. Zakelijke klanten hebben geen herroepingsrecht.'],
            ['question' => 'Wie betaalt het terugsturen en wanneer krijg ik mijn geld terug?', 'answer' => 'De kosten van het terugsturen zijn voor jou. Wij betalen het aankoopbedrag, inclusief de standaard verzendkosten van de heenzending, binnen 14 dagen terug nadat wij je herroeping hebben ontvangen. We mogen wachten tot we de artikelen terug hebben of je hebt aangetoond dat je ze hebt teruggestuurd.'],
            ['question' => 'Wat als een artikel defect is?', 'answer' => "Wij staan ervoor in dat de artikelen aan de overeenkomst beantwoorden en geschikt zijn voor normaal gebruik. Constateer je een gebrek, meld het ons dan binnen een redelijke termijn nadat je het hebt ontdekt, bij voorkeur met foto's. Gelden er fabrieksgaranties, dan lopen die via de fabrikant."],
            ['question' => 'Wat als een artikel niet leverbaar blijkt?', 'answer' => 'Wij mogen een bestelling weigeren, bijvoorbeeld als een artikel niet leverbaar blijkt. Dan laten we het je zo snel mogelijk weten.'],
            ['question' => 'Ik heb een klacht, wat nu?', 'answer' => 'Mail of bel ons, dan reageren wij binnen 14 dagen inhoudelijk.'],
            ['question' => 'Hoe bereik ik jullie?', 'answer' => 'Mail naar info@aquatechshop.nl of bel 06 47212019. Meer opties staan op de pagina Contact.'],
        ];
    }
};
