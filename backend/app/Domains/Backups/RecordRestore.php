<?php

namespace App\Domains\Backups;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderRefused;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Restoring single records from a backup (ADR 0156). Servertaak 0009 restores the chosen backup as the read-only
 * schema `hub_herstelbron` next to the live schema (the app may only read it) and closes it after four hours. This
 * class searches that schema, shows the difference with the live record and copies one record back in one
 * transaction: the main row and, for kinds with lines, the lines are replaced as a whole. A line table with a `parent`
 * hangs below another line table (`key` points at that one) and comes after it in the list. A column in `optional` points
 * at a table that is not restored: it comes back empty when that record no longer exists. `emptied` marks lines that also go
 * when the backup is older than their table: the record had none then, and they would change the restored row. `never` stays as
 * it is on a live record; `never_new` is left out of a record that no longer exists at all. A live record under `undelete` only
 * gets out of the bin: what it holds is newer or more certain than the backup. `customer` is the column of the customer: a person
 * erased under the AVG never comes back (Melding: TAK-0531).
 *
 * Only the kinds in ENTITIES can come back; never invoices (bookkeeping), users, passwords, 2FA or tokens. Every query
 * filters on the own organisation. Table and column names come only from the register and from the catalogue of the
 * database, never from the request.
 *
 * @phpstan-type Entity array{label: string, table: string, search: list<string>, title: string, subtitle: string, never: list<string>, never_new: list<string>, children: list<array{table: string, key: string, label: string, parent?: string, optional?: array<string, string>, emptied?: bool}>, customer: string|null, lock: string|null, lock_message: string, undelete: string|null}
 * @phpstan-type Child array{table: string, key: string, label: string, parent?: string, optional?: array<string, string>, emptied?: bool}
 * @phpstan-type Field array{field: string, backup: string, current: string}
 */
final class RecordRestore
{
    /** The schema servertaak 0009 makes (the same name in the script). */
    public const string SOURCE_SCHEMA = 'hub_herstelbron';

    /** Columns that never come back over a live record (identity, organisation, timestamps of the row itself). */
    private const array NEVER = ['id', 'tenant_id', 'created_at', 'updated_at'];

    private const string ERASED = 'Deze klant is gewist op grond van de AVG. Zijn gegevens komen niet terug uit een back-up.';

    private const int MAX_RESULTS = 25;

    private const int MAX_SHOWN = 300;

    /** @var array<string, Entity> */
    public const array ENTITIES = [
        'klanten' => [
            'label' => 'Klant', 'table' => 'customers', 'search' => ['name', 'company_name', 'email'], 'title' => 'name', 'subtitle' => 'email',
            'never' => ['user_id'], 'never_new' => ['user_id'], 'children' => [], 'customer' => 'id', 'lock' => null, 'lock_message' => '', 'undelete' => null,
        ],
        'artikelen' => [
            'label' => 'Artikel', 'table' => 'articles', 'search' => ['code', 'name', 'ean'], 'title' => 'name', 'subtitle' => 'code',
            'never' => [], 'never_new' => [], 'children' => [
                ['table' => 'article_aliases', 'key' => 'article_id', 'label' => 'oude nummers'],
                ['table' => 'article_suppliers', 'key' => 'article_id', 'label' => 'leveranciers'],
                ['table' => 'article_supplier_packs', 'key' => 'article_supplier_id', 'label' => 'inkoopverpakkingen', 'parent' => 'article_suppliers'],
                ['table' => 'article_packagings', 'key' => 'article_id', 'label' => 'verpakkingen'],
                ['table' => 'article_components', 'key' => 'article_id', 'label' => 'onderdelen', 'emptied' => true],
            ], 'customer' => null, 'lock' => null, 'lock_message' => '', 'undelete' => null,
        ],
        'leveranciers' => [
            'label' => 'Leverancier', 'table' => 'suppliers', 'search' => ['name', 'code', 'email'], 'title' => 'name', 'subtitle' => 'city',
            'never' => [], 'never_new' => [], 'children' => [['table' => 'supplier_contacts', 'key' => 'supplier_id', 'label' => 'contactpersonen']], 'customer' => null, 'lock' => null, 'lock_message' => '', 'undelete' => null,
        ],
        'offertes' => [
            'label' => 'Offerte', 'table' => 'quotes', 'search' => ['number', 'title', 'customer_name'], 'title' => 'number', 'subtitle' => 'customer_name',
            'never' => ['share_hash', 'share_token_sealed', 'shared_at', 'viewed_at', 'last_viewed_at', 'view_count', 'acceptance', 'responded_at'],
            // The acceptance is the proof of the agreement, so a quote that is gone comes back with it.
            'never_new' => ['share_hash', 'share_token_sealed', 'shared_at', 'viewed_at', 'last_viewed_at', 'view_count'],
            'children' => [
                ['table' => 'quote_lines', 'key' => 'quote_id', 'label' => 'regels'],
                ['table' => 'quote_instalments', 'key' => 'quote_id', 'label' => 'betaalmomenten', 'optional' => ['invoice_id' => 'invoices']],
            ],
            'customer' => 'customer_id',
            'lock' => 'acceptance IS NOT NULL AND deleted_at IS NULL', 'lock_message' => 'Deze offerte is door de klant beantwoord; het akkoord blijft vastliggen en wordt niet overschreven.',
            'undelete' => 'acceptance IS NOT NULL AND deleted_at IS NOT NULL',
        ],
        'werkorders' => [
            'label' => 'Werkorder', 'table' => 'work_orders', 'search' => ['number', 'title', 'customer_name'], 'title' => 'number', 'subtitle' => 'customer_name',
            // The customer's link and answer stay as they are: a revoked link must not work again (ADR 0156).
            'never' => ['share_hash', 'share_token', 'shared_at', 'viewed_at', 'sent_at', 'sent_to', 'appointment'],
            'never_new' => ['share_hash', 'share_token', 'shared_at', 'viewed_at', 'sent_at', 'sent_to', 'appointment'],
            'children' => [], 'customer' => 'customer_id', 'lock' => null, 'lock_message' => '', 'undelete' => null,
        ],
    ];

    public function __construct(private readonly BackupHost $host, private readonly Tenancy $tenancy, private readonly WorkOrderBook $workOrders, private readonly Compositions $compositions) {}

    /** Whether a source is open: the host says so and the schema exists. */
    public function available(): bool
    {
        if ($this->host->source()['state'] !== 'open') {
            return false;
        }

        return DB::selectOne('SELECT 1 AS present FROM information_schema.schemata WHERE schema_name = ?', [self::SOURCE_SCHEMA]) !== null;
    }

    /**
     * Records of one kind in the backup that match the search, with whether they still exist live and differ.
     *
     * @return list<array{id: string, title: string, subtitle: string, live: bool}>
     */
    public function search(string $kind, string $query): array
    {
        $entity = self::ENTITIES[$kind];
        $source = self::name(self::SOURCE_SCHEMA).'.'.self::name($entity['table']);
        $live = self::name($this->liveSchema()).'.'.self::name($entity['table']);
        $bindings = [$this->tenancy->id()];
        $where = 'source.tenant_id = ?';
        $query = trim($query);
        if ($query !== '') {
            $like = '%'.addcslashes(mb_substr($query, 0, 100), '%_\\').'%';
            $parts = [];
            foreach ($entity['search'] as $column) {
                $parts[] = 'source.'.self::name($column).'::text ILIKE ?';
                $bindings[] = $like;
            }
            $where .= ' AND ('.implode(' OR ', $parts).')';
        }
        if ($entity['customer'] !== null) {
            $where .= ' AND NOT EXISTS (SELECT 1 FROM '.self::name($this->liveSchema()).'.customers erased
                WHERE erased.tenant_id = source.tenant_id AND erased.id = source.'.self::name($entity['customer']).' AND erased.anonymized_at IS NOT NULL)';
        }
        // A record in the bin is not in the app any more either.
        $there = $this->hasBin($entity) ? ' AND live.deleted_at IS NULL' : '';
        $title = 'source.'.self::name($entity['title']);
        $subtitle = 'source.'.self::name($entity['subtitle']);
        $rows = DB::select(
            "SELECT source.id::text AS id, COALESCE({$title}::text, '') AS title, COALESCE({$subtitle}::text, '') AS subtitle,
                    EXISTS (SELECT 1 FROM {$live} live WHERE live.tenant_id = source.tenant_id AND live.id = source.id{$there}) AS live
             FROM {$source} source WHERE {$where} ORDER BY {$title} LIMIT ".self::MAX_RESULTS,
            $bindings,
        );

        $found = [];
        foreach (self::plain($rows) as $row) {
            $found[] = [
                'id' => self::string($row['id'] ?? ''),
                'title' => mb_substr(self::string($row['title'] ?? ''), 0, 200),
                'subtitle' => mb_substr(self::string($row['subtitle'] ?? ''), 0, 200),
                'live' => ($row['live'] ?? false) === true,
            ];
        }

        return $found;
    }

    /**
     * One record: the fields that differ between backup and live, the number of lines on both sides and whether the
     * record may come back. Null when the backup does not have it.
     *
     * @return array{id: string, title: string, live: bool, fields: list<Field>, children: list<array{label: string, backup: int, current: int}>, locked: string}|null
     */
    public function show(string $kind, string $id): ?array
    {
        $entity = self::ENTITIES[$kind];
        $backup = $this->row(self::SOURCE_SCHEMA, $entity['table'], $id);
        if ($backup === null) {
            return null;
        }
        $current = $this->row($this->liveSchema(), $entity['table'], $id);
        $undelete = $this->matches($entity, $entity['undelete'], $id);
        $fields = [];
        foreach ($undelete ? ['deleted_at'] : $this->columns($entity, $current === null) as $column) {
            $old = self::shown($backup[$column] ?? null);
            $now = $current === null ? '' : self::shown($current[$column] ?? null);
            if ($current === null || $old !== $now) {
                $fields[] = ['field' => $column, 'backup' => $old, 'current' => $now];
            }
        }
        $children = [];
        foreach ($undelete ? [] : $this->children($entity) as $child) {
            $children[] = ['label' => $child['label'], 'backup' => $this->childCount(self::SOURCE_SCHEMA, $entity, $child, $id), 'current' => $this->childCount($this->liveSchema(), $entity, $child, $id)];
        }

        foreach ($undelete ? [] : $this->emptied($entity) as $child) {
            $children[] = ['label' => $child['label'], 'backup' => 0, 'current' => $this->childCount($this->liveSchema(), $entity, $child, $id)];
        }

        return [
            'id' => $id,
            'title' => self::shown($backup[$entity['title']] ?? ''),
            'live' => $current !== null && ($current['deleted_at'] ?? null) === null,
            'fields' => $fields,
            'children' => $children,
            'locked' => $this->refusal($entity, $id) ?? '',
        ];
    }

    /**
     * Copies one record (and its lines) from the backup back into the live data, in one transaction.
     *
     * @return array{restored: bool, created: bool}|array{error: string, message: string}
     */
    public function restore(string $kind, string $id): array
    {
        $entity = self::ENTITIES[$kind];
        $live = $this->liveSchema();
        if ($this->row(self::SOURCE_SCHEMA, $entity['table'], $id) === null) {
            return ['error' => 'not_found', 'message' => 'Dit record staat niet in de back-up.'];
        }
        $refusal = $this->refusal($entity, $id);
        if ($refusal !== null) {
            return ['error' => 'locked', 'message' => $refusal];
        }
        $tenant = $this->tenancy->id();
        $created = false;
        try {
            $refusal = DB::transaction(function () use ($kind, $entity, $live, $id, $tenant, &$created): ?string {
                $target = self::name($live).'.'.self::name($entity['table']);
                $source = self::name(self::SOURCE_SCHEMA).'.'.self::name($entity['table']);
                if ($kind === 'artikelen') {
                    // Nobody saves a composition between the check at the end and the commit. Before the row lock, the order of saving an article.
                    $this->compositions->lock();
                }
                $exists = DB::selectOne("SELECT 1 AS present FROM {$target} WHERE tenant_id = ? AND id = ? FOR UPDATE", [$tenant, $id]) !== null;
                // The customer can answer, or be erased, between the check above and the row lock.
                $refusal = $this->refusal($entity, $id, lock: true);
                if ($refusal !== null) {
                    return $refusal;
                }
                if ($exists && $this->matches($entity, $entity['undelete'], $id)) {
                    DB::update("UPDATE {$target} SET deleted_at = NULL, updated_at = now() WHERE tenant_id = ? AND id = ?", [$tenant, $id]);

                    return null;
                }
                $children = $this->children($entity);
                $kept = $this->keptBelow($entity, $children, $id);
                // The live lines go before the main row changes: the database gives an article that still has parts the cost
                // price of those parts, not the one of the backup (Melding: TAK-0445).
                foreach (array_reverse([...$children, ...$this->emptied($entity)]) as $child) {
                    DB::delete('DELETE FROM '.self::name($live).'.'.self::name($child['table']).' WHERE tenant_id = ? AND '.$this->ofRecord($live, $entity, $child), [$tenant, $id]);
                }
                if ($exists) {
                    $columns = $this->columns($entity);
                    $list = implode(', ', array_map(self::name(...), $columns));
                    $select = implode(', ', array_map(static fn (string $column): string => 'source.'.self::name($column), $columns));
                    $touch = in_array('updated_at', $this->tableColumns($live, $entity['table']), true) ? ', updated_at = now()' : '';
                    DB::update("UPDATE {$target} SET ({$list}) = (SELECT {$select} FROM {$source} source WHERE source.tenant_id = ? AND source.id = ?){$touch} WHERE tenant_id = ? AND id = ?", [$tenant, $id, $tenant, $id]);
                } else {
                    $columns = array_values(array_diff($this->shared($entity['table']), $entity['never_new']));
                    $list = implode(', ', array_map(self::name(...), $columns));
                    DB::insert("INSERT INTO {$target} ({$list}) SELECT {$list} FROM {$source} WHERE tenant_id = ? AND id = ?", [$tenant, $id]);
                    $created = true;
                }
                foreach ($children as $child) {
                    $childTarget = self::name($live).'.'.self::name($child['table']);
                    $childSource = self::name(self::SOURCE_SCHEMA).'.'.self::name($child['table']);
                    $columns = $this->shared($child['table']);
                    $list = implode(', ', array_map(self::name(...), $columns));
                    $values = implode(', ', array_map(static fn (string $column): string => isset($child['optional'][$column])
                        ? '(SELECT kept.id FROM '.self::name($live).'.'.self::name($child['optional'][$column]).' kept WHERE kept.tenant_id = source.tenant_id AND kept.id = source.'.self::name($column).')'
                        : 'source.'.self::name($column), $columns));
                    DB::insert("INSERT INTO {$childTarget} ({$list}) SELECT {$values} FROM {$childSource} source WHERE tenant_id = ? AND ".$this->ofRecord(self::SOURCE_SCHEMA, $entity, $child), [$tenant, $id]);
                }
                $this->putBack($live, $kept, $tenant);
                if ($kind === 'werkorders') {
                    $this->reconcileWorkOrder($id);
                }
                if ($kind === 'artikelen') {
                    $this->checkComposition($id);
                }

                return null;
            });
        } catch (RecordConflict $conflict) {
            return ['error' => 'conflict', 'message' => 'Terugzetten lukte niet: '.$conflict->getMessage()];
        } catch (QueryException $error) {
            report($error);

            return ['error' => 'conflict', 'message' => 'Terugzetten lukte niet: het record verwijst naar iets dat niet meer bestaat of botst met een ander record (bijvoorbeeld een nummer of code die nu door iets anders wordt gebruikt).'];
        }

        if ($refusal !== null) {
            return ['error' => 'locked', 'message' => $refusal];
        }

        return ['restored' => true, 'created' => $created];
    }

    /**
     * The condition (one `?`: the record id) for the lines of one record in a line table.
     *
     * @param  Entity  $entity
     * @param  Child  $child
     */
    private function ofRecord(string $schema, array $entity, array $child): string
    {
        $key = self::name($child['key']);
        foreach ($entity['children'] as $parent) {
            if ($parent['table'] === ($child['parent'] ?? null)) {
                return "{$key} IN (SELECT id FROM ".self::name($schema).'.'.self::name($parent['table']).' WHERE '.self::name($parent['key']).' = ?)';
            }
        }

        return "{$key} = ?";
    }

    /**
     * Live lines below a line table that is about to be replaced, for a table the backup does not have (an older
     * version): replacing the parent lines would delete them with it.
     *
     * @param  Entity  $entity
     * @param  list<Child>  $children  the line tables that come back
     * @return list<array{table: string, key: string, parent: string, rows: string}>
     */
    private function keptBelow(array $entity, array $children, string $id): array
    {
        $kept = [];
        $live = $this->liveSchema();
        foreach ($entity['children'] as $child) {
            if (! isset($child['parent']) || in_array($child, $children, true) || $this->tableColumns($live, $child['table']) === []) {
                continue;
            }
            $found = self::plain(DB::select('SELECT COALESCE(jsonb_agg(to_jsonb(line)), \'[]\'::jsonb)::text AS data FROM '.self::name($live).'.'.self::name($child['table']).' line WHERE tenant_id = ? AND '.$this->ofRecord($live, $entity, $child), [$this->tenancy->id(), $id]));
            $kept[] = ['table' => $child['table'], 'key' => $child['key'], 'parent' => $child['parent'], 'rows' => self::string($found[0]['data'] ?? '[]')];
        }

        return $kept;
    }

    /**
     * Puts the kept lines back below the parent lines that still exist after the restore.
     *
     * @param  list<array{table: string, key: string, parent: string, rows: string}>  $kept
     */
    private function putBack(string $live, array $kept, string $tenant): void
    {
        foreach ($kept as $lines) {
            $target = self::name($live).'.'.self::name($lines['table']);
            $list = implode(', ', array_map(self::name(...), $this->tableColumns($live, $lines['table'])));
            DB::insert("INSERT INTO {$target} ({$list}) SELECT {$list} FROM jsonb_populate_recordset(NULL::{$target}, ?::jsonb) line
                WHERE line.tenant_id = ? AND EXISTS (SELECT 1 FROM ".self::name($live).'.'.self::name($lines['parent']).' parent WHERE parent.id = line.'.self::name($lines['key']).')
                ON CONFLICT DO NOTHING', [$lines['rows'], $tenant]);
        }
    }

    /**
     * A restored work order brings its status back, so the material of its sales order and its reservations must follow it
     * (TAK-0192, F-08; Melding: TAK-0422).
     */
    private function reconcileWorkOrder(string $workOrderId): void
    {
        try {
            $this->workOrders->reconcileRestored($workOrderId);
        } catch (WorkOrderRefused $refused) {
            report($refused);
        }
    }

    /**
     * The parts of the backup must still be allowed: by now one of them can be composed itself, or the article can be a part
     * of another one (ADR 0174). An active composed article never has an archived part, whichever of the two comes back
     * (Melding: TAK-0454).
     *
     * @throws RecordConflict
     */
    private function checkComposition(string $articleId): void
    {
        $article = Article::query()->select(['id', 'is_group', 'archived_at'])->whereKey($articleId)->firstOrFail();
        $parts = $this->compositions->partsOf([$articleId])[$articleId] ?? [];
        $problem = $this->compositions->problem($articleId, $article->is_group, $parts);
        if ($article->archived_at === null) {
            $problem ??= $this->compositions->restoreProblems([$articleId])[$articleId] ?? null;
        } elseif (($users = $this->compositions->usedIn([$articleId])[$articleId] ?? []) !== []) {
            $problem ??= ArticleText::get('composition_in_use', ['codes' => implode(', ', $users)]);
        }
        if ($problem !== null) {
            throw new RecordConflict($problem);
        }
    }

    /**
     * The columns that come back over a live record, or in a new one: in both schemas, minus identity and the entity's protected ones.
     *
     * @param  Entity  $entity
     * @return list<string>
     */
    private function columns(array $entity, bool $new = false): array
    {
        return array_values(array_diff($this->shared($entity['table']), self::NEVER, $entity[$new ? 'never_new' : 'never']));
    }

    /**
     * The line tables that exist in the backup too: a backup of an older version can miss a newer table, and then the
     * live lines stay as they are (except `emptied`).
     *
     * @param  Entity  $entity
     * @return list<Child>
     */
    private function children(array $entity): array
    {
        return array_values(array_filter($entity['children'], fn (array $child): bool => $this->shared($child['table']) !== []));
    }

    /**
     * The line tables marked `emptied` that the backup does not have.
     *
     * @param  Entity  $entity
     * @return list<Child>
     */
    private function emptied(array $entity): array
    {
        return array_values(array_filter($entity['children'], fn (array $child): bool => ($child['emptied'] ?? false) && $this->shared($child['table']) === []));
    }

    /**
     * Columns a table has both live and in the backup (a backup of an older version can miss newer columns).
     *
     * @return list<string>
     */
    private function shared(string $table): array
    {
        return array_values(array_intersect($this->tableColumns($this->liveSchema(), $table), $this->tableColumns(self::SOURCE_SCHEMA, $table)));
    }

    /**
     * @return list<string>
     */
    private function tableColumns(string $schema, string $table): array
    {
        $rows = DB::select('SELECT column_name FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND is_generated = ? ORDER BY ordinal_position', [$schema, $table, 'NEVER']);

        $columns = [];
        foreach (self::plain($rows) as $row) {
            $columns[] = self::string($row['column_name'] ?? '');
        }

        return $columns;
    }

    /**
     * One row of the own organisation as column => value, or null.
     *
     * @return array<string, mixed>|null
     */
    private function row(string $schema, string $table, string $id): ?array
    {
        $found = self::plain(DB::select('SELECT to_jsonb(record)::text AS data FROM '.self::name($schema).'.'.self::name($table).' record WHERE tenant_id = ? AND id = ?', [$this->tenancy->id(), $id]));
        if ($found === []) {
            return null;
        }
        $data = json_decode(self::string($found[0]['data'] ?? ''), true);
        if (! is_array($data)) {
            return null;
        }
        $row = [];
        foreach ($data as $column => $value) {
            $row[(string) $column] = $value;
        }

        return $row;
    }

    /**
     * @param  Entity  $entity
     * @param  Child  $child
     */
    private function childCount(string $schema, array $entity, array $child, string $id): int
    {
        $found = self::plain(DB::select('SELECT COUNT(*) AS total FROM '.self::name($schema).'.'.self::name($child['table']).' WHERE tenant_id = ? AND '.$this->ofRecord($schema, $entity, $child), [$this->tenancy->id(), $id]));
        $total = $found[0]['total'] ?? 0;

        return is_int($total) ? $total : (int) self::string($total);
    }

    /**
     * Why this record may not come back, or null: its customer was erased, or the live record is locked (an answered quote).
     * With `$lock` the row of the customer stays locked until the end of the transaction, so nobody is erased meanwhile.
     *
     * @param  Entity  $entity
     */
    private function refusal(array $entity, string $id, bool $lock = false): ?string
    {
        if ($entity['customer'] !== null) {
            $live = self::name($this->liveSchema());
            $table = self::name($entity['table']);
            $column = self::name($entity['customer']);
            $customers = self::plain(DB::select("SELECT customer.anonymized_at IS NOT NULL AS erased FROM {$live}.customers customer
                WHERE customer.tenant_id = ? AND (customer.id IN (SELECT {$column} FROM ".self::name(self::SOURCE_SCHEMA).".{$table} WHERE tenant_id = ? AND id = ?)
                    OR customer.id IN (SELECT {$column} FROM {$live}.{$table} WHERE tenant_id = ? AND id = ?))".($lock ? ' FOR SHARE OF customer' : ''),
                [$this->tenancy->id(), $this->tenancy->id(), $id, $this->tenancy->id(), $id]));
            if (in_array(true, array_column($customers, 'erased'), true)) {
                return self::ERASED;
            }
        }

        return $this->matches($entity, $entity['lock'], $id) ? $entity['lock_message'] : null;
    }

    /**
     * Whether the live record meets a condition of the register.
     *
     * @param  Entity  $entity
     */
    private function matches(array $entity, ?string $condition, string $id): bool
    {
        return $condition !== null
            && DB::selectOne('SELECT 1 AS present FROM '.self::name($this->liveSchema()).'.'.self::name($entity['table']).' WHERE tenant_id = ? AND id = ? AND ('.$condition.')', [$this->tenancy->id(), $id]) !== null;
    }

    /**
     * Whether deleted records of this kind stay in the table for a while.
     *
     * @param  Entity  $entity
     */
    private function hasBin(array $entity): bool
    {
        return in_array('deleted_at', $this->tableColumns($this->liveSchema(), $entity['table']), true);
    }

    private function liveSchema(): string
    {
        $found = self::plain(DB::select('SELECT current_schema() AS name'));
        $name = self::string($found[0]['name'] ?? '');

        return $name === '' ? 'public' : $name;
    }

    /**
     * Database rows as plain arrays.
     *
     * @param  array<mixed>  $rows
     * @return list<array<string, mixed>>
     */
    private static function plain(array $rows): array
    {
        $plain = [];
        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }
            $fields = [];
            foreach (get_object_vars($row) as $column => $value) {
                $fields[(string) $column] = $value;
            }
            $plain[] = $fields;
        }

        return $plain;
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** A quoted identifier. */
    private static function name(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }

    /** A value as the screen shows it: text, cut short; structures as JSON. */
    private static function shown(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'ja' : 'nee';
        }
        $text = is_array($value) ? (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) (is_scalar($value) ? $value : '');

        return mb_substr($text, 0, self::MAX_SHOWN);
    }
}
