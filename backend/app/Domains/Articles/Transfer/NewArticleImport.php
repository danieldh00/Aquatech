<?php

namespace App\Domains\Articles\Transfer;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Bulk\ArticleCostChanges;
use App\Domains\Articles\Category;
use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\Http\ArticleFields;
use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\PurchasePrices;
use App\Domains\Articles\Unit;
use App\Domains\Suppliers\Supplier;
use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * The import for new articles (TAK-0019): a file of twelve fixed columns next to the full import of ArticleImport.
 * An unknown code makes a new article that is not in the webshop (no shop terms: not published); a known code keeps
 * everything except its purchase price. Unit, categories, brand and supplier must exist: nothing is made on the fly.
 * `plan` checks and writes nothing; `apply` writes the good rows, each in its own transaction.
 *
 * @phpstan-type NewRow array{line: int, status: string, code: string, name: string, problems: list<string>, changes: list<array{field: string, label: string, from: string, to: string}>, existing: Article|null, input: array<string, mixed>, costCents: int, brandId: string|null, supplierId: string|null, supplierSku: string}
 */
final class NewArticleImport
{
    /** The columns in the order of the file. */
    private const array COLUMNS = [
        'code' => 'Artikelcode intern',
        'name' => 'Omschrijving',
        'supplier_code' => 'Nummer leverancier',
        'supplier_sku' => 'Leverancierscode',
        'cost' => 'Inkoopprijs excl. btw',
        'unit' => 'Eenheid',
        'main' => 'Hoofdcategorie',
        'category' => 'Categorie',
        'brand' => 'Merk',
        'stock_status' => 'Voorraadstatus',
        'mode' => 'Prijsbepaling',
        'value' => 'Waarde',
    ];

    /** Headings of files from before the codes had one name everywhere (Melding: TAK-0676). */
    private const array OLDER = ['supplier_code' => ['leveranciersnummer'], 'supplier_sku' => ['artikelcodeleverancier', 'artikelnummerleverancier', 'artikelnrleverancier']];

    /** A heading the template had for a short while; headerKey() drops the brackets, and "Leverancier" is the name (Melding: TAK-0689). */
    private const string BRACKETED = 'leverancier (nummer)';

    private const array REQUIRED = ['code', 'name', 'cost', 'unit', 'main', 'category', 'mode', 'value'];

    public function __construct(
        private readonly XlsxReader $reader,
        private readonly XlsxWriter $writer,
        private readonly PriceFactors $factors,
        private readonly PurchasePrices $purchasePrices,
        private readonly ArticleCostChanges $costChanges,
    ) {}

    /**
     * The example file: the headings and a sheet that explains every column and lists the allowed values.
     */
    public function template(): string
    {
        $explain = [
            ['Artikelcode intern', 'ja', 'Eigen code; letters, cijfers en . - _ /. Een bestaande code wijzigt alleen de inkoopprijs.'],
            ['Omschrijving', 'ja', 'Naam van het artikel, hoogstens 200 tekens.'],
            ['Nummer leverancier', 'nee', 'Nummer van de leverancier zelf (Beheer > Leveranciers). Verplicht als een Leverancierscode is ingevuld.'],
            ['Leverancierscode', 'nee', 'De code die deze leverancier voor het artikel gebruikt. Niet de EAN-code en niet de Fabrikantcode.'],
            ['Inkoopprijs excl. btw', 'ja', 'Met komma of punt, hoogstens twee decimalen.'],
            ['Eenheid', 'ja', 'Moet bestaan; zie de lijst hieronder.'],
            ['Hoofdcategorie', 'ja', 'Eerste niveau; moet bestaan.'],
            ['Categorie', 'ja', 'Tweede niveau onder de hoofdcategorie; een dieper niveau met het pad, bijvoorbeeld Bronpompen > Complete bronpompen. Moet bestaan.'],
            ['Merk', 'nee', 'Naam of code van een bestaand merk.'],
            ['Voorraadstatus', 'nee', 'Nog niet beschikbaar: laat leeg.'],
            ['Prijsbepaling', 'ja', 'Factor of Vaste prijs.'],
            ['Waarde', 'ja', 'Bij Factor de prijsfactor (bijvoorbeeld 1,8), bij Vaste prijs de verkoopprijs excl. btw.'],
            ['', '', ''],
            ['Let op', '', 'Nieuwe artikelen staan niet in de webshop. Onbekende eenheid, categorie, merk of leverancier is een fout: er wordt niets aangemaakt.'],
        ];

        $units = [];
        foreach (Unit::query()->orderBy('name')->get(['name']) as $unit) {
            $units[] = [$unit->name];
        }
        $categories = [];
        foreach ($this->categoryPaths() as $path) {
            $categories[] = [$path['label']];
        }
        $brands = [];
        foreach (Brand::query()->whereNull('archived_at')->orderBy('name')->get(['name']) as $brand) {
            $brands[] = [$brand->name];
        }

        return $this->writer->build([
            ['name' => 'Artikelen', 'header' => array_values(self::COLUMNS), 'rows' => []],
            ['name' => 'Uitleg', 'header' => ['Kolom', 'Verplicht', 'Uitleg'], 'rows' => $explain],
            ['name' => 'Toegestane waarden', 'header' => ['Eenheden'], 'rows' => $units],
            ['name' => 'Categorieen', 'header' => ['Hoofdcategorie > Categorie'], 'rows' => $categories],
            ['name' => 'Merken', 'header' => ['Merk'], 'rows' => $brands],
        ]);
    }

    /**
     * Checks a file. Writes nothing.
     *
     * @return list<NewRow>
     *
     * @throws SpreadsheetException when the file cannot be read or has no usable headings
     */
    public function plan(string $bytes): array
    {
        $table = $this->reader->read($bytes);
        $columns = $this->mapColumns($table['headers']);
        $missing = [];
        foreach (self::REQUIRED as $key) {
            if (! isset($columns[$key])) {
                $missing[] = self::COLUMNS[$key];
            }
        }
        if ($missing !== []) {
            throw new SpreadsheetException(ArticleText::get('import_missing_columns', ['columns' => implode(', ', $missing)]));
        }

        $codes = [];
        foreach ($table['rows'] as $line) {
            $codes[] = Str::lower(trim($line['cells'][$columns['code']] ?? ''));
        }
        $lookups = $this->lookups($codes);
        $seen = [];
        $rows = [];
        foreach ($table['rows'] as $line) {
            $values = [];
            foreach (self::COLUMNS as $key => $_) {
                $values[$key] = isset($columns[$key]) ? trim($line['cells'][$columns[$key]] ?? '') : '';
            }
            $rows[] = $this->checkRow($line['line'], $values, $lookups, $seen);
        }

        return $rows;
    }

    /**
     * Writes the new rows and the price changes; every row on its own, so one failure stops no other.
     *
     * @param  list<NewRow>  $rows
     * @return array{created: int, updated: int, failed: list<array{line: int, message: string}>}
     */
    public function apply(array $rows, string $actorId): array
    {
        $created = 0;
        $updated = 0;
        $failed = [];
        foreach ($rows as $row) {
            if (! in_array($row['status'], [ArticleImportPlan::NEW, ArticleImportPlan::CHANGED], true)) {
                continue;
            }
            try {
                DB::transaction(fn () => $this->write($row, $actorId));
                $row['status'] === ArticleImportPlan::NEW ? $created++ : $updated++;
            } catch (Throwable $exception) {
                report($exception);
                $failed[] = ['line' => $row['line'], 'message' => ArticleText::get('import_row_failed')];
            }
        }

        return ['created' => $created, 'updated' => $updated, 'failed' => $failed];
    }

    /**
     * The overview of rows with a problem as an Excel file, to correct and send again.
     *
     * @param  list<NewRow>  $rows
     */
    public function errorsFile(array $rows): string
    {
        $table = [];
        foreach ($rows as $row) {
            if ($row['status'] === ArticleImportPlan::WRONG) {
                $table[] = [$row['line'], $row['code'], $row['name'], implode(' ', $row['problems'])];
            }
        }

        return $this->writer->build([['name' => 'Fouten', 'header' => ['Regel', 'Artikelcode', 'Omschrijving', 'Reden'], 'rows' => $table]]);
    }

    /**
     * What the screen shows.
     *
     * @param  list<NewRow>  $rows
     * @return array{unknown: list<string>, counts: array<string, int>, rows: list<array<string, mixed>>}
     */
    public function preview(array $rows): array
    {
        $counts = ['nieuw' => 0, 'wijzigt' => 0, 'ongewijzigd' => 0, 'fout' => 0];
        $out = [];
        foreach ($rows as $row) {
            $counts[$row['status']]++;
            $out[] = ['line' => $row['line'], 'status' => $row['status'], 'code' => $row['code'], 'name' => $row['name'], 'problems' => $row['problems'], 'changes' => $row['changes']];
        }

        return ['unknown' => [], 'counts' => $counts, 'rows' => $out];
    }

    /**
     * @param  NewRow  $row
     */
    private function write(array $row, string $actorId): void
    {
        if ($row['existing'] !== null) {
            if ($this->purchasePrices->recordCostPrice($row['existing']->id, $row['costCents'], $actorId, 'import')) {
                $this->costChanges->cancel([$row['existing']->id]);
            }

            return;
        }
        $article = new Article;
        $article->fill(ArticleFields::values(FormRequest::create('/', 'POST', $row['input']), false));
        $article->forceFill(['code' => $row['code'], 'is_group' => false, 'sub_values' => [], 'main_group_id' => $row['brandId']]);
        $article->save();
        if ($row['supplierId'] !== null) {
            $this->purchasePrices->saveSupplierPrice($article->id, $row['supplierId'], $row['supplierSku'], $row['costCents'], null, null);
        }
        // A new article gets its factor price at once (TAK-0165); the supplier above can give the factor.
        $this->factors->reprice($actorId, 'import', [$article->id], direct: true);
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    private function mapColumns(array $headers): array
    {
        $byKey = [];
        foreach (self::COLUMNS as $key => $label) {
            $byKey[TransferField::headerKey($label)] = $key;
            $byKey += array_fill_keys(self::OLDER[$key] ?? [], $key);
        }
        $columns = [];
        foreach ($headers as $index => $heading) {
            $field = Str::lower(trim($heading)) === self::BRACKETED ? 'supplier_code' : ($byKey[TransferField::headerKey($heading)] ?? null);
            if ($field !== null && ! isset($columns[$field])) {
                $columns[$field] = $index;
            }
        }

        return $columns;
    }

    /**
     * Everything a row is checked against, read once.
     *
     * @param  list<string>  $codes  lower case codes of the file
     * @return array{existing: array<string, Article>, units: array<string, string>, categories: array<string, string>, brands: array<string, string>, suppliers: array<string, string>}
     */
    private function lookups(array $codes): array
    {
        $existing = [];
        $codes = array_values(array_unique(array_filter($codes, static fn (string $code): bool => $code !== '')));
        foreach (array_chunk($codes, 500) as $chunk) {
            foreach (Article::query()->whereIn(DB::raw('lower(code)'), $chunk)->get() as $article) {
                $existing[Str::lower($article->code)] = $article;
            }
        }
        $units = [];
        foreach (Unit::query()->get(['name']) as $unit) {
            $units[Str::lower($unit->name)] = $unit->name;
        }
        $categories = [];
        foreach ($this->categoryPaths() as $key => $path) {
            $categories[$key] = $path['id'];
        }
        $brands = [];
        foreach (Brand::query()->whereNull('archived_at')->get(['id', 'code', 'name']) as $brand) {
            $brands[Str::lower($brand->name)] = $brand->id;
            $brands[Str::lower($brand->code)] = $brand->id;
        }
        $suppliers = [];
        foreach (Supplier::query()->whereNull('archived_at')->get(['id', 'code']) as $supplier) {
            if (trim($supplier->code) !== '') {
                $suppliers[Str::lower(trim($supplier->code))] = $supplier->id;
            }
        }

        return ['existing' => $existing, 'units' => $units, 'categories' => $categories, 'brands' => $brands, 'suppliers' => $suppliers];
    }

    /**
     * Active categories from the second level on by lower case "main > category" (deeper levels with their whole
     * path, "main > second > third").
     *
     * @return array<string, array{id: string, label: string}>
     */
    private function categoryPaths(): array
    {
        $all = [];
        foreach (Category::query()->whereNull('archived_at')->get(['id', 'parent_id', 'name', 'level']) as $category) {
            $all[$category->id] = $category;
        }
        $paths = [];
        foreach ($all as $category) {
            if ($category->level < Category::MIN_ARTICLE_LEVEL) {
                continue;
            }
            $names = [];
            for ($step = $category, $guard = 0; $step !== null && $guard < Category::MAX_LEVEL; $step = $all[$step->parent_id ?? ''] ?? null, $guard++) {
                array_unshift($names, trim($step->name));
            }
            if (count($names) !== $category->level) {
                // A parent is archived: the path is not complete, so the category cannot be chosen here.
                continue;
            }
            $label = implode(' > ', $names);
            $paths[Str::lower($label)] = ['id' => $category->id, 'label' => $label];
        }
        ksort($paths);

        return $paths;
    }

    /**
     * @param  array<string, string>  $values
     * @param  array{existing: array<string, Article>, units: array<string, string>, categories: array<string, string>, brands: array<string, string>, suppliers: array<string, string>}  $lookups
     * @param  array<string, int>  $seen
     * @return NewRow
     */
    private function checkRow(int $line, array $values, array $lookups, array &$seen): array
    {
        $code = $values['code'];
        $key = Str::lower($code);
        $article = $lookups['existing'][$key] ?? null;
        $row = [
            'line' => $line, 'status' => ArticleImportPlan::WRONG, 'code' => $code, 'name' => $values['name'], 'problems' => [], 'changes' => [],
            'existing' => $article, 'input' => [], 'costCents' => 0, 'brandId' => null, 'supplierId' => null, 'supplierSku' => $values['supplier_sku'],
        ];
        if ($code === '') {
            $row['problems'] = [ArticleText::get('import_code_missing')];

            return $row;
        }
        if (isset($seen[$key])) {
            $row['problems'] = [ArticleText::get('import_code_double', ['line' => $seen[$key]])];

            return $row;
        }
        $seen[$key] = $line;

        $problems = [];
        $cents = ArticleImport::cents($values['cost']);
        if ($cents === null) {
            $problems[] = ArticleText::get('import_number_invalid', ['column' => self::COLUMNS['cost'], 'value' => $values['cost']]);
        } else {
            $row['costCents'] = $cents;
        }
        if ($article !== null) {
            // A known article keeps all its fields; only the purchase price is read, so the other columns are not judged.
            $row['name'] = $article->name;
            if ($article->archived_at !== null) {
                $problems[] = ArticleText::get('import_archived');
            }
            if ($article->is_group) {
                $problems[] = ArticleText::get('import_group_field', ['column' => self::COLUMNS['cost']]);
            }
            $row['problems'] = $problems;
            if ($problems === []) {
                $row['changes'] = $article->cost_price_cents === $row['costCents']
                    ? []
                    : [['field' => 'cost_price_cents', 'label' => 'Inkoopprijs', 'from' => $this->euros($article->cost_price_cents), 'to' => $this->euros($row['costCents'])]];
                $row['status'] = $row['changes'] === [] ? ArticleImportPlan::UNCHANGED : ArticleImportPlan::CHANGED;
            }

            return $row;
        }

        foreach (self::REQUIRED as $field) {
            if ($values[$field] === '' && $field !== 'cost') {
                $problems[] = ArticleText::get('import_required', ['column' => self::COLUMNS[$field]]);
            }
        }
        if (preg_match(ArticleCode::FREE_CODE_PATTERN, $code) !== 1) {
            $problems[] = ArticleText::get('code_invalid');
        } elseif (CodeRegistry::taken($code)) {
            $problems[] = ArticleText::get('code_taken', ['code' => $code]);
        }
        $input = $this->input($values, $lookups, $row, $problems);
        if ($problems === []) {
            $problems = $this->validate($input);
        }
        $row['input'] = $input;
        $row['problems'] = array_values(array_unique($problems));
        $row['status'] = $row['problems'] === [] ? ArticleImportPlan::NEW : ArticleImportPlan::WRONG;

        return $row;
    }

    /**
     * The fields of the article form for a new article; a wrong lookup becomes a problem.
     *
     * @param  array<string, string>  $values
     * @param  array{existing: array<string, Article>, units: array<string, string>, categories: array<string, string>, brands: array<string, string>, suppliers: array<string, string>}  $lookups
     * @param  NewRow  $row
     * @param  list<string>  $problems
     * @return array<string, mixed>
     */
    private function input(array $values, array $lookups, array &$row, array &$problems): array
    {
        $input = [
            'name' => $values['name'], 'unit' => '', 'ean' => '', 'description' => '', 'notes' => '', 'category_id' => null, 'options' => [],
            'vat_rate' => 21, 'revenue_group' => 'producten', 'cost_price_cents' => $row['costCents'], 'sale_price_cents' => null,
            'business_price_cents' => null, 'price_mode' => Article::PRICE_FIXED, 'price_factor' => null, 'weight_grams' => null,
            'unit_content' => null, 'stock_managed' => true, 'specifications' => [],
        ];
        if ($values['unit'] !== '') {
            $unit = $lookups['units'][Str::lower($values['unit'])] ?? null;
            $unit === null ? $problems[] = ArticleText::get('import_unknown', ['column' => self::COLUMNS['unit'], 'value' => $values['unit']]) : $input['unit'] = $unit;
        }
        if ($values['main'] !== '' && $values['category'] !== '') {
            // A deeper level comes with its path below the main category: "Bronpompen > Complete bronpompen".
            $parts = array_map('trim', [$values['main'], ...explode('>', $values['category'])]);
            $path = Str::lower(implode(' > ', $parts));
            $id = $lookups['categories'][$path] ?? null;
            $id === null ? $problems[] = ArticleText::get('import_category_unknown', ['value' => trim($values['main']).' > '.trim($values['category'])]) : $input['category_id'] = $id;
        }
        if ($values['brand'] !== '') {
            $brandId = $lookups['brands'][Str::lower($values['brand'])] ?? null;
            $brandId === null ? $problems[] = ArticleText::get('import_unknown', ['column' => self::COLUMNS['brand'], 'value' => $values['brand']]) : $row['brandId'] = $brandId;
        }
        if ($values['supplier_code'] !== '') {
            $supplierId = $lookups['suppliers'][Str::lower($values['supplier_code'])] ?? null;
            $supplierId === null ? $problems[] = ArticleText::get('import_unknown', ['column' => self::COLUMNS['supplier_code'], 'value' => $values['supplier_code']]) : $row['supplierId'] = $supplierId;
        } elseif ($values['supplier_sku'] !== '') {
            $problems[] = ArticleText::get('import_supplier_needed');
        }
        if ($values['stock_status'] !== '') {
            $problems[] = ArticleText::get('import_unknown', ['column' => self::COLUMNS['stock_status'], 'value' => $values['stock_status']]);
        }
        $mode = Str::lower($values['mode']);
        if (in_array($mode, ['factor', 'vaste prijs'], true)) {
            $this->price($mode === 'factor', $values['value'], $input, $problems);
        } elseif ($values['mode'] !== '') {
            $problems[] = ArticleText::get('import_unknown', ['column' => self::COLUMNS['mode'], 'value' => $values['mode']]);
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $problems
     */
    private function price(bool $factor, string $value, array &$input, array &$problems): void
    {
        if ($value === '') {
            return;
        }
        if ($factor) {
            $number = str_replace(',', '.', $value);
            if (preg_match('/^\d{1,4}(\.\d{1,4})?$/', $number) === 1) {
                $input['price_mode'] = Article::PRICE_FACTOR;
                $input['price_factor'] = $number;
            } else {
                $problems[] = ArticleText::get('import_number_invalid', ['column' => self::COLUMNS['value'], 'value' => $value]);
            }

            return;
        }
        $cents = ArticleImport::cents($value);
        $cents === null ? $problems[] = ArticleText::get('import_number_invalid', ['column' => self::COLUMNS['value'], 'value' => $value]) : $input['sale_price_cents'] = $cents;
    }

    /**
     * The rules of the article form on the values.
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function validate(array $input): array
    {
        $validator = Validator::make($input, ArticleFields::rules());
        if ($validator->fails()) {
            return array_values(array_unique($validator->errors()->all()));
        }
        $validator = Validator::make($input, []);
        ArticleFields::check(FormRequest::create('/', 'POST', $input), $validator, false, null);

        return array_values(array_unique($validator->errors()->all()));
    }

    private function euros(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, ',', '');
    }
}
