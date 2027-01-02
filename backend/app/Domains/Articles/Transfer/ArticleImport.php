<?php

namespace App\Domains\Articles\Transfer;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Bulk\ArticleCostChanges;
use App\Domains\Articles\Category;
use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\Http\ArticleFields;
use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\Unit;
use App\Domains\Suppliers\SupplierDirectory;
use App\Domains\Team\SensitiveData;
use App\Domains\Webshop\KeywordLists;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Articles from an Excel file (.xlsx, never CSV). An article is found by its code (without capitals); an empty cell
 * leaves an existing article alone and old numbers are only added, never removed. The same rules as the article form
 * apply (ArticleFields). The file makes simple articles and changes existing ones; article groups and their
 * sub-articles keep to the screen (a group has no price of its own, a sub-article follows its group). First `plan`
 * checks everything and writes nothing; the same file with apply writes the good rows.
 *
 * The sheet "Leveranciers" (SupplierSheet) holds the suppliers of the same articles; what is wrong there counts for the article,
 * so an article is written as a whole or not at all. What did not change is not judged again: an exported file always reads back.
 *
 * @phpstan-import-type ImportRow from ArticleImportPlan
 * @phpstan-import-type ImportTarget from ArticleImportPlan
 * @phpstan-import-type SupplierPlan from SupplierSheet
 */
final class ArticleImport
{
    /** Headings of the export that only inform: they are not read, and not reported as unknown. */
    public const array INFO_HEADINGS = ['Soort', 'Artikelgroep', 'Status'];

    public const string SHEET = 'Artikelen';

    public const string CHOICES = 'Keuzes';

    /** At most this many articles in one file, both out and in, so that every exported file can be read back (TAK-0674). */
    public const int MAX_ROWS = 5000;

    /** An article has a few suppliers at most. */
    private const int MAX_SUPPLIER_ROWS = 4 * self::MAX_ROWS;

    /** Fields a sub-article takes over from its group; the file may not change them there. */
    private const array FOLLOWS_GROUP = ['unit', 'vat_rate', 'revenue_group', 'category'];

    /** Fields a group has no value for. */
    public const array NOT_FOR_GROUP = ['ean', 'cost_price', 'transport_cost', 'sale_price', 'business_price', 'price_mode', 'price_factor', 'weight_grams', 'unit_content', 'stock_managed', 'manufacturer_code', 'shop_pack', 'min_stock', 'max_stock'];

    /** Columns that only someone who sees purchase prices gets and may send. */
    public const array PRICE_FIELDS = ['cost_price', 'transport_cost', 'sale_price', 'business_price', 'price_mode', 'price_factor'];

    private const int MAX_ALIASES = 50;

    /** At most this many new articles in one file: every field of a new one is checked, which takes time. */
    private const int MAX_NEW = 2000;

    /** Rows checked at once. */
    private const int BLOCK = 500;

    /** Fields that the article form also holds against other records or each other (`ArticleFields::check`). */
    private const array CHECKED_IN_DATABASE = ['unit', 'ean', 'category_id', 'cost_price_cents', 'price_mode', 'stock_managed'];

    /** @var array<string, string> category id => path, archived ones too */
    private array $categoryPaths = [];

    /** @var array<string, list<string>> article id => its old numbers in lower case */
    private array $aliases = [];

    public function __construct(
        private readonly XlsxReader $reader,
        private readonly XlsxWriter $writer,
        private readonly PriceFactors $prices,
        private readonly ArticleCostChanges $costChanges,
        private readonly ArticleExtras $extras,
        private readonly SupplierSheet $supplierSheet,
    ) {}

    /**
     * @return list<TransferField>
     */
    public static function fields(): array
    {
        return [
            new TransferField('code', 'Code', ['artikelcode', 'artikelnummer'], 'UD.KBI.20.12', 'Verplicht. Hiermee wordt een bestaand artikel herkend; een nieuwe code bestaat uit letters, cijfers en . - _ /.', true),
            new TransferField('name', 'Naam', ['omschrijving kort', 'artikelnaam'], 'Kogelkraan 3/4" binnendraad', 'Verplicht voor een nieuw artikel, hoogstens 200 tekens.'),
            new TransferField('unit', 'Eenheid', ['eenh'], 'stuk', 'Verplicht voor een nieuw artikel; moet bestaan (Beheer > Eenheden).'),
            new TransferField('brand', 'Merk', [], 'Unidelta', 'Moet al bestaan (Beheer > Indeling, of in gebruik bij een artikel); kies uit de lijst.'),
            new TransferField('ean', 'EAN-code', ['ean', 'barcode'], '', 'De streepjescode: 8, 12, 13 of 14 cijfers met een kloppend controlecijfer.'),
            new TransferField('manufacturer_code', 'Fabrikantcode', [], '', 'De code van de fabrikant, één per artikel. De code van een leverancier staat op het tabblad Leveranciers.'),
            new TransferField('category', 'Categorie', ['categoriepad'], 'Beregening > Kranen', 'Het hele pad met > ertussen, vanaf het tweede niveau.'),
            new TransferField('vat_rate', 'Btw %', ['btw', 'btwtarief'], '21', '21, 9 of 0.'),
            new TransferField('revenue_group', 'Omzetgroep', [], 'producten', 'Leeg bij een nieuw artikel = producten.'),
            new TransferField('cost_price', 'Inkoopprijs (€)', ['inkoopprijs', 'kostprijs'], '8,50', 'Excl. btw, hoogstens twee decimalen.'),
            new TransferField('transport_cost', 'Transportkosten inkoop (€)', ['transportkosten', 'transport'], '0,35', 'Per eenheid, excl. btw, alleen intern; leeg = 0.'),
            new TransferField('sale_price', 'Verkoopprijs (€)', ['verkoopprijs'], '14,95', 'Excl. btw. Bij prijsmodus factor rekent het systeem hem zelf uit.'),
            new TransferField('business_price', 'Zakelijke prijs (€)', ['zakelijke prijs'], '', 'Excl. btw; leeg = geen eigen zakelijke prijs.'),
            new TransferField('price_mode', 'Prijsmodus', ['modus'], 'vast', 'vast of factor (dan is een inkoopprijs nodig).'),
            new TransferField('price_factor', 'Prijsfactor', ['factor'], '', 'Eigen factor tussen 0,01 en 1000; leeg = de factor van de categorie of de standaard.'),
            new TransferField('weight_grams', 'Gewicht (g)', ['gewicht'], '250', 'Hele grammen.'),
            new TransferField('unit_content', 'Inhoud per eenheid', ['inhoud'], '', 'Een getal groter dan 0.'),
            new TransferField('stock_managed', 'Voorraadbeheer', ['voorraad bijhouden'], 'ja', 'ja of nee.'),
            new TransferField('shop_pack', 'Bestellen per webshop', [], '1', 'Zo veel stuks tegelijk bestelt een klant in de webshop. Niet het aantal voor inkoop: dat staat op het tabblad Leveranciers.'),
            new TransferField('min_stock', 'Minimum voorraad', [], '10', 'Onder dit aantal komt het artikel in het besteladvies.'),
            new TransferField('max_stock', 'Maximum voorraad', [], '50', 'Tot dit aantal wordt aangevuld.'),
            new TransferField('aliases', 'Oude nummers', ['oude nummers aliassen', 'aliassen'], '', 'Gescheiden door ; . Worden toegevoegd, nooit verwijderd.'),
            new TransferField('description', 'Omschrijving', ['beschrijving'], '', 'Vrije tekst.'),
            new TransferField('notes', 'Notities', ['interne notitie'], '', 'Intern, hoogstens 2000 tekens.'),
            new TransferField('keywords', 'Zoekwoorden', ['zoektermen'], 'drukschakelaar, presflo', 'Gescheiden door komma\'s, hoogstens 500 tekens. De webshopzoekbalk vindt het artikel erop; klanten zien ze nergens. Leeg = laten staan.'),
            new TransferField('shipping_class', 'Verzendklasse', ['verzending'], 'Europallet', 'Naam van een klasse uit Beheer > Webshop > Verzenden; "automatisch" = uit gewicht en maten; "volgt" = de klasse van de artikelgroep of categorie volgen. Leeg = laten staan.'),
        ];
    }

    /**
     * The example file: only the headings (so nothing in it can be imported by accident) and a sheet that explains
     * every column.
     */
    public function template(?User $viewer = null): string
    {
        $fields = array_values(array_filter(self::fields(), static fn (TransferField $field): bool => ! in_array($field->key, self::PRICE_FIELDS, true) || ! SensitiveData::hides(SensitiveData::PURCHASE, $viewer)));
        $explain = [];
        foreach ($fields as $field) {
            $explain[] = [$field->label, $field->required ? 'ja' : 'nee', $field->example, $field->hint];
        }
        $suppliers = ! SensitiveData::hides(SensitiveData::PURCHASE, $viewer);
        foreach ($suppliers ? SupplierSheet::fields() : [] as $field) {
            $explain[] = [SupplierSheet::NAME.': '.$field->label, $field->required ? 'ja' : 'nee', $field->example, $field->hint];
        }
        $explain[] = ['', '', '', ''];
        $explain[] = ['Let op', '', '', ArticleText::get('import_note')];

        $sheets = [['name' => self::SHEET, 'header' => array_map(static fn (TransferField $field): string => $field->label, $fields), 'rows' => []]];
        if ($suppliers) {
            $sheets[] = ['name' => SupplierSheet::NAME, 'header' => SupplierSheet::header(), 'rows' => []];
        }

        return $this->writer->build([...self::withChoices($sheets, $suppliers), ['name' => 'Uitleg', 'header' => ['Kolom', 'Verplicht', 'Voorbeeld', 'Uitleg'], 'rows' => $explain]]);
    }

    /**
     * The sheets with a sheet "Keuzes" after them (the brands, suppliers, units and categories that can be filled in) and
     * those lists as a dropdown in the columns.
     *
     * @param  list<array{name: string, header: list<string>, rows: list<list<bool|float|int|string|null>>}>  $sheets
     * @return list<array{name: string, header: list<string>, rows: list<list<bool|float|int|string|null>>, lists?: array<int, string>}>
     */
    public static function withChoices(array $sheets, bool $withSuppliers): array
    {
        $choices = ['Merk' => array_values(ArticleExtras::brands())];
        if ($withSuppliers) {
            $names = [];
            foreach (app(SupplierDirectory::class)->choices() as $supplier) {
                if (! $supplier['archived']) {
                    $names[] = $supplier['name'];
                }
            }
            $choices['Leverancier'] = $names;
            $choices['Voorkeur'] = ['ja', 'nee'];
        }
        $choices['Eenheid'] = array_values(array_filter(Unit::query()->orderBy('name')->pluck('name')->all(), is_string(...)));
        $paths = [];
        foreach (Category::paths() as $category) {
            if (! $category['archived'] && $category['level'] >= Category::MIN_ARTICLE_LEVEL) {
                $paths[] = $category['path'];
            }
        }
        sort($paths, SORT_NATURAL | SORT_FLAG_CASE);
        $choices['Categorie'] = $paths;
        $choices = array_filter($choices, static fn (array $list): bool => $list !== []);

        $columns = array_keys($choices);
        $rows = [];
        for ($index = 0; $index < max([0, ...array_map(count(...), $choices)]); $index++) {
            $rows[] = array_map(static fn (string $column): string => $choices[$column][$index] ?? '', $columns);
        }
        foreach ($sheets as $position => $sheet) {
            $lists = [];
            foreach ($sheet['header'] as $index => $heading) {
                $column = array_search($heading, $columns, true);
                if ($column !== false) {
                    $letter = chr(65 + $column);
                    $lists[$index] = self::CHOICES.'!$'.$letter.'$2:$'.$letter.'$'.(count($choices[$heading] ?? []) + 1);
                }
            }
            $sheets[$position]['lists'] = $lists;
        }

        return $columns === [] ? $sheets : [...$sheets, ['name' => self::CHOICES, 'header' => $columns, 'rows' => $rows]];
    }

    /**
     * Checks a file against the articles that exist. Writes nothing.
     *
     * @param  int  $from  the rows before this one were handled by an earlier request and stay out (`next` of apply)
     *
     * @throws SpreadsheetException when the file cannot be read
     */
    public function plan(string $bytes, ?User $viewer = null, int $from = 0): ArticleImportPlan
    {
        $names = $this->reader->sheetNames($bytes);
        $find = static fn (string $wanted): ?string => array_values(array_filter($names, static fn (string $name): bool => Str::lower(trim($name)) === Str::lower($wanted)))[0] ?? null;
        $supplierName = $find(SupplierSheet::NAME);
        $articleName = $find(self::SHEET) ?? ($names[0] ?? null);
        // A file with only the sheet of the suppliers is fine too.
        $table = $articleName !== null && $articleName === $supplierName ? ['headers' => ['Code'], 'rows' => []] : $this->reader->read($bytes, self::MAX_ROWS, $articleName);
        [$columns, $unknown, $missing] = $this->mapColumns($table['headers'], self::fields());
        SensitiveData::refuseMoneyColumns($table['headers'], $viewer, array_values(array_intersect_key($columns, array_flip(self::PRICE_FIELDS))));
        if ($missing !== []) {
            throw new SpreadsheetException(ArticleText::get('import_missing_columns', ['columns' => implode(', ', $missing)]));
        }
        [$supplierLines, $unknownSupplier] = $supplierName === null ? [[], []] : $this->supplierLines($bytes, $supplierName, $viewer);

        $categories = [];
        $this->categoryPaths = [];
        foreach (Category::paths() as $id => $category) {
            $this->categoryPaths[$id] = $category['path'];
            if (! $category['archived'] && $category['level'] >= Category::MIN_ARTICLE_LEVEL) {
                $categories[Str::lower($category['path'])] = $id;
            }
        }
        $numbers = $columns['manufacturer_code'] ?? null;
        $this->extras->loadChoices($numbers === null ? [] : array_map(static fn (array $line): string => trim($line['cells'][$numbers] ?? ''), $table['rows']));
        $classIds = $this->shippingClassIds();
        $seen = [];
        $rows = [];
        $groups = [];
        $costPrices = [];
        $targets = [];
        $new = 0;
        // In blocks, so of a large file only a few hundred articles are in memory at once.
        foreach (array_chunk($table['rows'], self::BLOCK) as $block) {
            $lines = [];
            foreach ($block as $line) {
                $lines[] = ['line' => $line['line'], 'values' => array_map(static fn (int $index): string => trim($line['cells'][$index] ?? ''), $columns)];
            }
            $existing = $this->existing(array_map(static fn (array $line): string => Str::lower($line['values']['code'] ?? ''), $lines));
            $this->loadAliases($existing);
            $codes = [];
            foreach ($existing as $key => $article) {
                $codes[$article->id] = $article->manufacturer_code;
                $targets[$key] = self::target($article);
            }
            $this->extras->load($codes);
            $keywordsOf = $this->currentKeywords($existing);
            foreach ($lines as $line) {
                $row = $this->checkRow($line['line'], $line['values'], $existing, $categories, $seen, $keywordsOf, $classIds, $viewer === null || $viewer->hasRight('voorraad.bewerken'), count($rows) >= $from || ($existing[Str::lower($line['values']['code'] ?? '')]->is_group ?? false));
                if ($row['code'] !== '' && $seen[Str::lower($row['code'])] === $row['line']) {
                    $cost = $row['input']['cost_price_cents'] ?? $row['existing']['cost_price_cents'] ?? null;
                    $costPrices[Str::lower($row['code'])] = is_int($cost) ? $cost : null;
                }
                if ($row['existing'] === null && ++$new > self::MAX_NEW) {
                    throw new SpreadsheetException(ArticleText::get('import_too_many_new', ['max' => self::MAX_NEW]));
                }
                $row['existing']['group'] ?? false ? $groups[] = $row : $rows[] = $row;
            }
        }
        // Article groups last: they change their sub-articles too, and the rows of those are judged against what they had before.
        $rows = [...$rows, ...$groups];
        $others = array_diff(array_map(static fn (array $line): string => Str::lower($line['values']['code'] ?? ''), $supplierLines), array_map(strval(...), array_keys($targets)));
        foreach (array_chunk($others, self::BLOCK) as $block) {
            foreach ($this->existing($block) as $key => $article) {
                $targets[$key] = self::target($article);
            }
        }

        return new ArticleImportPlan([...$unknown, ...$unknownSupplier], $this->withSuppliers($rows, $this->supplierSheet->plan($supplierLines, $targets, $costPrices), $targets, $seen))->from($from);
    }

    /**
     * What the plan keeps of an existing article.
     *
     * @return ImportTarget
     */
    private static function target(Article $article): array
    {
        return ['id' => $article->id, 'code' => $article->code, 'name' => $article->name, 'group' => (bool) $article->is_group, 'archived' => $article->archived_at !== null, 'cost_price_cents' => $article->cost_price_cents];
    }

    /**
     * The filled rows of the sheet "Leveranciers". Who does not see purchase prices cannot change suppliers either, like on
     * the article screen; such a file is refused as a whole, so nobody thinks that it was taken over.
     *
     * @return array{0: list<array{line: int, values: array<string, string>}>, 1: list<string>} the rows and the unknown headings
     */
    private function supplierLines(string $bytes, string $name, ?User $viewer): array
    {
        $table = $this->reader->read($bytes, self::MAX_SUPPLIER_ROWS, $name);
        [$columns, $unknown] = $this->mapColumns($table['headers'], SupplierSheet::fields(), ['Naam']);
        if ($table['rows'] === []) {
            return [[], []];
        }
        if (SensitiveData::hides(SensitiveData::PURCHASE, $viewer)) {
            throw new SpreadsheetException(ArticleText::get('import_supplier_rights'));
        }
        $missing = array_keys(array_diff_key(['code' => 'Code', 'supplier' => 'Leverancier'], $columns));
        if ($missing !== []) {
            throw new SpreadsheetException(ArticleText::get('import_supplier_columns'));
        }
        $lines = [];
        foreach ($table['rows'] as $line) {
            $lines[] = ['line' => $line['line'], 'values' => array_map(static fn (int $index): string => trim($line['cells'][$index] ?? ''), $columns)];
        }

        return [$lines, array_map(static fn (string $heading): string => $heading.' ('.SupplierSheet::NAME.')', $unknown)];
    }

    /**
     * Puts the suppliers with the row of their article; an article that is only on the sheet "Leveranciers" gets its own row.
     *
     * @param  list<ImportRow>  $rows
     * @param  array<string, SupplierPlan>  $plans
     * @param  array<string, ImportTarget>  $existing
     * @param  array<string, int>  $seen  line of the first row by lower case code
     * @return list<ImportRow>
     */
    private function withSuppliers(array $rows, array $plans, array $existing, array $seen): array
    {
        foreach ($rows as $index => $row) {
            $key = Str::lower($row['code']);
            if (isset($plans[$key]) && ($seen[$key] ?? null) === $row['line']) {
                $rows[$index] = self::addSuppliers($row, $plans[$key]);
                unset($plans[$key]);
            }
        }
        foreach ($plans as $key => $plan) {
            $article = $existing[$key] ?? null;
            $row = ['line' => $plan['line'], 'status' => ArticleImportPlan::UNCHANGED, 'code' => $article['code'] ?? (string) $key, 'name' => $article['name'] ?? '', 'problems' => [], 'changes' => [], 'existing' => $article, 'input' => [], 'aliases' => [], 'keywords' => null, 'shipping_class' => null, 'sheet' => SupplierSheet::NAME];
            $rows[] = self::addSuppliers($row, $plan);
        }

        return $rows;
    }

    /**
     * @param  ImportRow  $row
     * @param  SupplierPlan  $plan
     * @return ImportRow
     */
    private static function addSuppliers(array $row, array $plan): array
    {
        $row['problems'] = [...$row['problems'], ...$plan['problems']];
        if (($row['existing']['archived'] ?? false) && $plan['changes'] !== [] && ! in_array(ArticleText::get('import_archived'), $row['problems'], true)) {
            $row['problems'][] = ArticleText::get('import_archived');
        }
        if ($row['problems'] !== []) {
            return [...$row, 'status' => ArticleImportPlan::WRONG, 'changes' => []];
        }
        $row['suppliers'] = $plan['writes'];
        // A new article shows its suppliers too.
        $row['changes'] = [...$row['changes'], ...$plan['changes']];
        if ($row['status'] === ArticleImportPlan::UNCHANGED && $plan['changes'] !== []) {
            $row['status'] = ArticleImportPlan::CHANGED;
        }

        return $row;
    }

    /**
     * Writes the new and changed rows without problems; every row on its own, so one failure stops no other. A large file
     * does not fit in one request: after `$seconds` it stops and `next` says where the same file goes on
     * (`$from` of plan), so no row is ever written twice. The counts are about the rows of this part only.
     *
     * @param  bool  $tellWrong  a wrong row is a failed one: in a later part nobody saw it in the check
     * @return array{created: int, updated: int, unchanged: int, skipped: int, remaining: int, next: int|null, failed: list<array{line: int, message: string}>}
     */
    public function apply(ArticleImportPlan $plan, string $actorId, float $seconds, bool $tellWrong = false): array
    {
        $done = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'remaining' => 0, 'next' => null, 'failed' => []];
        $start = microtime(true);
        foreach ($plan->rows as $index => $row) {
            $writes = in_array($row['status'], [ArticleImportPlan::NEW, ArticleImportPlan::CHANGED], true);
            // At least one row per request, so every part gets further.
            if ($writes && $done['created'] + $done['updated'] + count($done['failed']) > 0 && microtime(true) - $start > $seconds) {
                $left = array_slice($plan->rows, $index);
                $done['next'] = $plan->start + $index;
                $done['remaining'] = count(array_filter($left, static fn (array $row): bool => in_array($row['status'], [ArticleImportPlan::NEW, ArticleImportPlan::CHANGED], true)));

                break;
            }
            if ($tellWrong && $row['status'] === ArticleImportPlan::WRONG) {
                $done['failed'][] = ['line' => $row['line'], 'message' => $row['problems'][0] ?? ArticleText::get('import_row_failed')];

                continue;
            }
            if (! $writes) {
                $row['status'] === ArticleImportPlan::WRONG ? $done['skipped']++ : $done['unchanged']++;

                continue;
            }
            try {
                DB::transaction(fn () => $this->write($row, $actorId));
                $row['status'] === ArticleImportPlan::NEW ? $done['created']++ : $done['updated']++;
            } catch (Throwable $exception) {
                report($exception);
                $done['failed'][] = ['line' => $row['line'], 'message' => ArticleText::get('import_row_failed')];
            }
        }

        return $done;
    }

    /**
     * @param  ImportRow  $row
     */
    private function write(array $row, string $actorId): void
    {
        $article = $row['existing'] === null ? new Article : Article::query()->findOrFail($row['existing']['id']);
        $ids = $row['existing'] === null || ($row['fields'] ?? false) ? $this->writeFields($row, $article, $actorId) : [$article->id];
        foreach ($row['aliases'] as $alias) {
            $article->aliases()->create(['alias' => $alias, 'kind' => 'oud']);
        }
        if ($row['shipping_class'] !== null) {
            Article::query()->whereKey($article->id)->update(['shipping_class_id' => $row['shipping_class']['id'], 'shipping_class_auto' => $row['shipping_class']['auto']]);
        }
        if ($row['keywords'] !== null) {
            // One terms row per article; a new row starts unpublished like the article form's first save.
            $terms = ShopArticleTerms::query()->where('article_id', $article->id)->first() ?? new ShopArticleTerms;
            $terms->forceFill(['article_id' => $article->id, 'keywords' => $row['keywords']])->save();
        }
        $this->extras->write($article->id, $row['extras'] ?? []);
        // Before the price: the preferred supplier can give the factor.
        $this->supplierSheet->write($article->id, $row['suppliers'] ?? []);
        // A new article gets its factor price at once; an existing one shows the difference as a proposal (TAK-0165).
        $this->prices->reprice($actorId, 'import', $ids, direct: $row['existing'] === null);
    }

    /**
     * The fields of the article form.
     *
     * @param  ImportRow  $row
     * @return list<string> the articles whose price can follow: the article itself, or the sub-articles of a group
     */
    private function writeFields(array $row, Article $article, string $actorId): array
    {
        $request = FormRequest::create('/', 'POST', $row['existing'] === null ? $row['input'] : [...$this->currentInput($article), ...$row['input']]);
        $isGroup = (bool) $article->is_group;
        $oldCost = $article->cost_price_cents;
        // With the id, so a composed product keeps its price from the parts and its fixed amount (Melding: TAK-0385).
        $article->fill(ArticleFields::values($request, $isGroup, $row['existing']['id'] ?? null));
        if ($row['existing'] === null) {
            $article->forceFill(['code' => $row['code'], 'is_group' => false, 'sub_values' => []]);
        }
        $article->save();
        if ($article->cost_price_cents !== $oldCost) {
            ArticleCostHistory::note($article->id, $oldCost, $article->cost_price_cents, 'import', $actorId);
            // The price of the file replaces one that was planned for later, like a bulk change does.
            $this->costChanges->cancel([$article->id]);
        }
        if (! $isGroup) {
            return [$article->id];
        }
        $inherited = [];
        foreach (['unit', 'vat_rate', 'revenue_group', 'category_id'] as $field) {
            $inherited[$field] = $article->getAttribute($field);
        }
        Article::query()->where('group_id', $article->id)->update($inherited);
        $ids = [];
        foreach (Article::query()->where('group_id', $article->id)->get(['id']) as $subItem) {
            $ids[] = $subItem->id;
        }

        return $ids;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<TransferField>  $fields
     * @param  list<string>  $infoHeadings  headings that are known but not read
     * @return array{0: array<string, int>, 1: list<string>, 2: list<string>} column per field, unknown headings, missing required fields
     */
    private function mapColumns(array $headers, array $fields, array $infoHeadings = self::INFO_HEADINGS): array
    {
        $byKey = [];
        foreach ($fields as $field) {
            $byKey[TransferField::headerKey($field->label)] = $field->key;
            foreach ($field->aliases as $alias) {
                $byKey[TransferField::headerKey($alias)] = $field->key;
            }
        }
        $info = array_map(TransferField::headerKey(...), $infoHeadings);
        $columns = [];
        $unknown = [];
        foreach ($headers as $index => $heading) {
            $key = TransferField::headerKey($heading);
            if ($key === '' || in_array($key, $info, true)) {
                continue;
            }
            $field = $byKey[$key] ?? null;
            if ($field === null || isset($columns[$field])) {
                $unknown[] = $heading;

                continue;
            }
            $columns[$field] = $index;
        }
        $missing = isset($columns['code']) ? [] : ['Code'];

        return [$columns, $unknown, $missing];
    }

    /**
     * The Zoekwoorden of the existing articles of the file, by article id.
     *
     * @param  array<string, Article>  $existing
     * @return array<string, string>
     */
    private function currentKeywords(array $existing): array
    {
        $ids = array_values(array_map(static fn (Article $article): string => $article->id, $existing));
        $found = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (ShopArticleTerms::query()->whereIn('article_id', $chunk)->whereNotNull('keywords')->pluck('keywords', 'article_id') as $articleId => $keywords) {
                $found[(string) $articleId] = is_string($keywords) ? $keywords : '';
            }
        }

        return $found;
    }

    /**
     * The shipping classes of the tenant: id by lower case name.
     *
     * @return array<string, string>
     */
    private function shippingClassIds(): array
    {
        $ids = [];
        foreach (ShippingClass::query()->get(['id', 'name']) as $class) {
            $ids[Str::lower(trim($class->name))] = $class->id;
        }

        return $ids;
    }

    /**
     * The Verzendklasse cell: a class name, "automatisch" (from weight and measures, TAK-0153), "volgt" (follow group or
     * category) or empty (leave alone, null).
     *
     * @param  array<string, string>  $classIds
     * @param  list<string>  $problems
     * @return array{id: string|null, auto: bool}|null
     */
    private function parseShippingClass(string $cell, array $classIds, array &$problems): ?array
    {
        $name = Str::lower(trim($cell));
        if ($name === '') {
            return null;
        }
        if (isset($classIds[$name])) {
            return ['id' => $classIds[$name], 'auto' => false];
        }
        if ($name === 'volgt') {
            return ['id' => null, 'auto' => false];
        }
        if ($name === 'automatisch') {
            return ['id' => null, 'auto' => true];
        }
        $problems[] = ArticleText::get('import_shipping_class_unknown', ['value' => $cell]);

        return null;
    }

    /**
     * The change line of the Verzendklasse column, or null when the article already has that class.
     *
     * @param  array{id: string|null, auto: bool}|null  $wanted
     * @return array{field: string, label: string, from: string, to: string}|null
     */
    private function shippingClassChange(Article $article, ?array $wanted): ?array
    {
        $current = self::shippingClassCell($article->shipping_class_id, $article->shipping_class_auto, []);
        if ($wanted === null || self::shippingClassCell($wanted['id'], $wanted['auto'], []) === $current && $wanted['id'] === $article->shipping_class_id) {
            return null;
        }
        $names = [];
        foreach (ShippingClass::query()->get(['id', 'name']) as $class) {
            $names[$class->id] = $class->name;
        }

        return ['field' => 'shipping_class', 'label' => 'Verzendklasse', 'from' => self::shippingClassCell($article->shipping_class_id, $article->shipping_class_auto, $names), 'to' => self::shippingClassCell($wanted['id'], $wanted['auto'], $names)];
    }

    /**
     * How a shipping class reads in the Excel column: the class name, "automatisch" or "volgt".
     *
     * @param  array<string, string>  $names  class id => name
     */
    public static function shippingClassCell(?string $classId, bool $auto, array $names): string
    {
        if ($classId !== null) {
            return $names[$classId] ?? $classId;
        }

        return $auto ? 'automatisch' : 'volgt';
    }

    /**
     * The existing articles of the file by lower case code.
     *
     * @param  list<string>  $codes
     * @return array<string, Article>
     */
    private function existing(array $codes): array
    {
        $found = [];
        $codes = array_values(array_unique(array_filter($codes, static fn (string $code): bool => $code !== '')));
        foreach (array_chunk($codes, 500) as $chunk) {
            foreach (Article::query()->whereIn(DB::raw('lower(code)'), $chunk)->get() as $article) {
                $found[Str::lower($article->code)] = $article;
            }
        }

        return $found;
    }

    /**
     * The old numbers of the existing articles of the file.
     *
     * @param  array<string, Article>  $existing
     */
    private function loadAliases(array $existing): void
    {
        $this->aliases = [];
        foreach (array_chunk(array_values(array_map(static fn (Article $article): string => $article->id, $existing)), 1000) as $chunk) {
            foreach (ArticleAlias::query()->whereIn('article_id', $chunk)->get(['article_id', 'alias']) as $alias) {
                $this->aliases[$alias->article_id][] = Str::lower($alias->alias);
            }
        }
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<string, Article>  $existing
     * @param  array<string, string>  $categories
     * @param  array<string, int>  $seen
     * @param  array<string, string>  $keywordsOf  the Zoekwoorden of the existing articles by article id
     * @param  array<string, string>  $classIds  shipping class id by lower case name
     * @param  bool  $maySetStock  whether the viewer may change the stock limits
     * @param  bool  $judge  false for a row that was handled before: it only counts for double codes
     * @return ImportRow
     */
    private function checkRow(int $line, array $values, array $existing, array $categories, array &$seen, array $keywordsOf = [], array $classIds = [], bool $maySetStock = true, bool $judge = true): array
    {
        $code = $values['code'] ?? '';
        $key = Str::lower($code);
        $article = $existing[$key] ?? null;
        $problems = [];
        $row = ['line' => $line, 'status' => ArticleImportPlan::WRONG, 'code' => $code, 'name' => $values['name'] ?? ($article->name ?? ''), 'problems' => [], 'changes' => [], 'existing' => $article === null ? null : self::target($article), 'input' => [], 'aliases' => [], 'keywords' => null, 'shipping_class' => null];

        if ($code === '') {
            $row['problems'] = [ArticleText::get('import_code_missing')];

            return $row;
        }
        if (isset($seen[$key])) {
            $row['problems'] = [ArticleText::get('import_code_double', ['line' => $seen[$key]])];

            return $row;
        }
        $seen[$key] = $line;
        if ($article === null && preg_match(ArticleCode::FREE_CODE_PATTERN, $code) !== 1) {
            $problems[] = ArticleText::get('code_invalid');
        } elseif ($article === null && CodeRegistry::taken($code)) {
            $problems[] = ArticleText::get('code_taken', ['code' => $code]);
        }
        if ($article !== null && implode(' > ', array_map(trim(...), explode('>', Str::lower($values['category'] ?? '')))) === Str::lower($this->categoryPaths[$article->category_id ?? ''] ?? '')) {
            // The category it has already, also when that one is archived by now.
            unset($values['category']);
        }

        $current = $article === null ? $this->defaults() : $this->currentInput($article);
        $input = $current;
        foreach ($this->parse($values, $categories, $problems) as $field => $value) {
            $input[$field] = $value;
        }
        $problems = [...$problems, ...$this->restrictions($article, $values, $input, $current)];

        $row['aliases'] = $this->newAliases($values['aliases'] ?? '', $code, $article, $problems);
        $keywords = null;
        if (($values['keywords'] ?? '') !== '') {
            $keywords = KeywordLists::clean($values['keywords']);
            if (mb_strlen($keywords) > KeywordLists::MAX_LENGTH) {
                $problems[] = ArticleText::get('import_keywords_long', ['max' => KeywordLists::MAX_LENGTH]);
            }
        }
        $row['keywords'] = $keywords;
        $row['shipping_class'] = $this->parseShippingClass($values['shipping_class'] ?? '', $classIds, $problems);
        $row['extras'] = $this->extras->parse($values, $article, $line, $problems);
        // The same right as on the stock card; an exported value that did not change is fine.
        if (! $maySetStock && array_intersect_key($row['extras'], ['min_stock' => true, 'max_stock' => true]) !== []) {
            $problems[] = ArticleText::get('import_stock_rights');
        }
        $row['input'] = $input;
        $fieldChanges = $article === null ? [] : $this->fieldChanges($current, $input);
        $row['fields'] = $fieldChanges !== [];
        if ($article === null) {
            $row['name'] = is_string($input['name'] ?? null) ? $input['name'] : '';
        }
        // Only what the file changes is judged: an article that no longer fits a newer rule still reads back unchanged.
        if ($judge && $problems === [] && ($article === null || $fieldChanges !== [])) {
            $problems = $this->validate($input, $article, array_column($fieldChanges, 'field'));
        }
        $changes = $article === null || $problems !== [] ? [] : [...$fieldChanges, ...$this->extras->changes($article->id, $row['extras'])];
        if ($article !== null && $problems === [] && $row['aliases'] !== []) {
            $changes[] = ['field' => 'aliases', 'label' => 'Oude nummers', 'from' => '', 'to' => implode('; ', $row['aliases'])];
        }
        $before = $article === null ? '' : KeywordLists::clean($keywordsOf[$article->id] ?? '');
        if ($article !== null && $problems === [] && $keywords !== null && $keywords !== $before) {
            $changes[] = ['field' => 'keywords', 'label' => 'Zoekwoorden', 'from' => $before, 'to' => $keywords];
        }
        $classChange = $article !== null && $problems === [] ? $this->shippingClassChange($article, $row['shipping_class']) : null;
        if ($classChange !== null) {
            $changes[] = $classChange;
        }
        if ($article?->archived_at !== null && $changes !== []) {
            $problems[] = ArticleText::get('import_archived');
            $changes = [];
        }
        $row['problems'] = $problems;
        $row['changes'] = array_map(ArticleImportPlan::packed(...), $changes);
        if ($article !== null) {
            // Only what changes; the rest comes from the article when it is written.
            $row['input'] = array_intersect_key($input, array_flip(array_column($fieldChanges, 'field')));
        }
        $row['status'] = match (true) {
            $problems !== [] => ArticleImportPlan::WRONG,
            $article === null => ArticleImportPlan::NEW,
            $changes !== [] => ArticleImportPlan::CHANGED,
            default => ArticleImportPlan::UNCHANGED,
        };

        return $row;
    }

    /**
     * The values of a new article before the file fills them.
     *
     * @return array<string, mixed>
     */
    private function defaults(): array
    {
        return [
            'name' => '', 'unit' => '', 'ean' => '', 'description' => '', 'notes' => '', 'category_id' => null, 'options' => [],
            'vat_rate' => 21, 'revenue_group' => 'producten', 'cost_price_cents' => null, 'sale_price_cents' => null,
            'business_price_cents' => null, 'price_mode' => Article::PRICE_FIXED, 'price_factor' => null, 'weight_grams' => null,
            'unit_content' => null, 'stock_managed' => true, 'specifications' => [], 'transport_cost_cents' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function currentInput(Article $article): array
    {
        $input = [];
        foreach (Article::EDITABLE as $field) {
            $input[$field] = $article->getAttribute($field);
        }
        $input['ean'] = $article->ean ?? '';
        $input['options'] = $article->options ?? [];
        $input['specifications'] = $article->specifications ?? [];

        return $input;
    }

    /**
     * The cells that are filled, as the fields of the article form. A wrong cell becomes a problem.
     *
     * @param  array<string, string>  $values
     * @param  array<string, string>  $categories
     * @param  list<string>  $problems
     * @return array<string, mixed>
     */
    private function parse(array $values, array $categories, array &$problems): array
    {
        $out = [];
        foreach (['name', 'unit', 'description', 'notes', 'revenue_group', 'ean'] as $field) {
            if (($values[$field] ?? '') !== '') {
                $out[$field] = $values[$field];
            }
        }
        if (($values['category'] ?? '') !== '') {
            $path = implode(' > ', array_map(static fn (string $part): string => Str::lower(trim($part)), explode('>', $values['category'])));
            if (isset($categories[$path])) {
                $out['category_id'] = $categories[$path];
            } else {
                $problems[] = ArticleText::get('import_category_unknown', ['value' => $values['category']]);
            }
        }
        foreach (['cost_price' => 'cost_price_cents', 'transport_cost' => 'transport_cost_cents', 'sale_price' => 'sale_price_cents', 'business_price' => 'business_price_cents'] as $field => $target) {
            if (($values[$field] ?? '') === '') {
                continue;
            }
            $cents = self::cents($values[$field]);
            if ($cents === null) {
                $problems[] = ArticleText::get('import_number_invalid', ['column' => $this->label($field), 'value' => $values[$field]]);
            } else {
                $out[$target] = $cents;
            }
        }
        $whole = ['vat_rate' => 'vat_rate', 'weight_grams' => 'weight_grams'];
        foreach ($whole as $field => $target) {
            if (($values[$field] ?? '') === '') {
                continue;
            }
            $number = trim(str_replace('%', '', $values[$field]));
            if (preg_match('/^\d{1,9}$/', $number) === 1) {
                $out[$target] = (int) $number;
            } else {
                $problems[] = ArticleText::get('import_number_invalid', ['column' => $this->label($field), 'value' => $values[$field]]);
            }
        }
        foreach (['price_factor', 'unit_content'] as $field) {
            if (($values[$field] ?? '') === '') {
                continue;
            }
            $number = str_replace(',', '.', $values[$field]);
            if (preg_match('/^\d{1,7}(\.\d{1,4})?$/', $number) === 1) {
                $out[$field] = $number;
            } else {
                $problems[] = ArticleText::get('import_number_invalid', ['column' => $this->label($field), 'value' => $values[$field]]);
            }
        }
        if (($values['price_mode'] ?? '') !== '') {
            $mode = Str::lower($values['price_mode']);
            // The export writes `onderdelen` for a composed product; the import leaves that choice as it is (Melding: TAK-0373).
            match (true) {
                $mode === Article::PRICE_PARTS => null,
                in_array($mode, [Article::PRICE_FIXED, Article::PRICE_FACTOR], true) => $out['price_mode'] = $mode,
                default => $problems[] = ArticleText::get('import_number_invalid', ['column' => $this->label('price_mode'), 'value' => $values['price_mode']]),
            };
        }
        if (($values['stock_managed'] ?? '') !== '') {
            $answer = Str::lower($values['stock_managed']);
            if (in_array($answer, ['ja', 'j', '1', 'waar', 'true', 'yes'], true)) {
                $out['stock_managed'] = true;
            } elseif (in_array($answer, ['nee', 'n', '0', 'onwaar', 'false', 'no'], true)) {
                $out['stock_managed'] = false;
            } else {
                $problems[] = ArticleText::get('import_number_invalid', ['column' => $this->label('stock_managed'), 'value' => $values['stock_managed']]);
            }
        }

        return $out;
    }

    /**
     * Amounts as the file may have them: 12,50 and 12.50, with or without a euro sign; never more than two decimals.
     */
    public static function cents(string $text): ?int
    {
        $number = trim(str_replace(['€', ' '], '', $text));
        $number = str_contains($number, ',') ? str_replace(',', '.', str_replace('.', '', $number)) : $number;
        if (preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $number, $match) !== 1) {
            return null;
        }

        return (int) $match[1] * 100 + (int) str_pad($match[2] ?? '', 2, '0');
    }

    private function label(string $key): string
    {
        foreach (self::fields() as $field) {
            if ($field->key === $key) {
                return preg_replace('/\s*\([^)]*\)/', '', $field->label) ?? $field->label;
            }
        }

        return $key;
    }

    /**
     * What the file may not do to a group or a sub-article.
     *
     * @param  array<string, string>  $values
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $current
     * @return list<string>
     */
    private function restrictions(?Article $article, array $values, array $input, array $current): array
    {
        if ($article === null) {
            return [];
        }
        $problems = [];
        if ($article->is_group) {
            foreach (self::NOT_FOR_GROUP as $field) {
                if (($values[$field] ?? '') !== '') {
                    $problems[] = ArticleText::get('import_group_field', ['column' => $this->label($field)]);
                }
            }
        }
        if ($article->group_id !== null) {
            $map = ['unit' => 'unit', 'vat_rate' => 'vat_rate', 'revenue_group' => 'revenue_group', 'category' => 'category_id'];
            foreach (self::FOLLOWS_GROUP as $field) {
                $target = $map[$field];
                if (($values[$field] ?? '') !== '' && $input[$target] !== $current[$target]) {
                    $problems[] = ArticleText::get('import_follows_group', ['column' => $this->label($field)]);
                }
            }
        }

        return $problems;
    }

    /**
     * @param  list<string>  $problems
     * @return list<string>
     */
    private function newAliases(string $cell, string $code, ?Article $article, array &$problems): array
    {
        if ($cell === '') {
            return [];
        }
        $aliases = [];
        foreach (explode(';', $cell) as $alias) {
            $alias = trim($alias);
            if ($alias === '' || Str::lower($alias) === Str::lower($code)) {
                continue;
            }
            $own = in_array(Str::lower($alias), $this->aliases[$article->id ?? ''] ?? [], true);
            if ($own || in_array(Str::lower($alias), array_map(Str::lower(...), $aliases), true)) {
                continue;
            }
            if (mb_strlen($alias) > 40 || CodeRegistry::taken($alias, $article?->id)) {
                $problems[] = ArticleText::get('import_alias_taken', ['alias' => $alias]);

                continue;
            }
            $aliases[] = $alias;
        }
        if ($aliases !== [] && count($aliases) + count($this->aliases[$article->id ?? ''] ?? []) > self::MAX_ALIASES) {
            $problems[] = ArticleText::get('import_alias_many', ['max' => self::MAX_ALIASES]);
        }

        return $aliases;
    }

    /**
     * The rules of the article form on the merged values.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>  $changed  the changed fields of an existing article; thousands of rows do not need all the rules
     * @return list<string>
     */
    private function validate(array $input, ?Article $article, array $changed): array
    {
        $rules = $article === null ? ArticleFields::rules() : array_intersect_key(ArticleFields::rules(), array_flip($changed));
        $validator = Validator::make($input, $rules);
        if ($validator->fails()) {
            return array_values(array_unique($validator->errors()->all()));
        }
        if ($article !== null && array_intersect($changed, self::CHECKED_IN_DATABASE) === []) {
            return [];
        }
        $validator = Validator::make($input, []);
        ArticleFields::check(FormRequest::create('/', 'POST', $input), $validator, $article !== null && $article->is_group, $article?->id);

        return array_values(array_unique($validator->errors()->all()));
    }

    /**
     * What changes in an existing article, as text.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $input
     * @return list<array{field: string, label: string, from: string, to: string}>
     */
    private function fieldChanges(array $current, array $input): array
    {
        $columns = [
            'name' => 'Naam', 'unit' => 'Eenheid', 'ean' => 'EAN-code', 'category_id' => 'Categorie', 'vat_rate' => 'Btw %',
            'revenue_group' => 'Omzetgroep', 'cost_price_cents' => 'Inkoopprijs', 'transport_cost_cents' => 'Transportkosten inkoop', 'sale_price_cents' => 'Verkoopprijs',
            'business_price_cents' => 'Zakelijke prijs', 'price_mode' => 'Prijsmodus', 'price_factor' => 'Prijsfactor',
            'weight_grams' => 'Gewicht', 'unit_content' => 'Inhoud per eenheid', 'stock_managed' => 'Voorraadbeheer',
            'description' => 'Omschrijving', 'notes' => 'Notities',
        ];
        $names = $this->categoryPaths;
        $show = static function (string $field, mixed $value) use ($names): string {
            return match (true) {
                $value === null => '',
                ! is_scalar($value) => '',
                str_ends_with($field, '_cents') => number_format((int) $value / 100, 2, ',', ''),
                $field === 'category_id' => (string) ($names[(string) $value] ?? ''),
                $field === 'stock_managed' => $value ? 'ja' : 'nee',
                in_array($field, ['price_factor', 'unit_content'], true) => rtrim(rtrim((string) $value, '0'), '.'),
                // A cell never has a Windows line end or spaces around the text.
                default => trim(str_replace("\r", '', (string) $value)),
            };
        };
        $changes = [];
        foreach ($columns as $field => $label) {
            $from = $show($field, $current[$field] ?? null);
            $to = $show($field, $input[$field] ?? null);
            if ($from !== $to) {
                $changes[] = ['field' => $field, 'label' => $label, 'from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }
}
