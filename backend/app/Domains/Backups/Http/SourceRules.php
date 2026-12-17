<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\BackupHost;
use App\Domains\Backups\ServerBackups;
use Illuminate\Validation\Validator;

/**
 * The choice of a backup to restore from: a server dump, an uploaded or fetched file, or a backup in a physical chain.
 * The name must fit the kind and the file must exist (as far as the app can see).
 */
trait SourceRules
{
    /**
     * @return array<string, list<string>>
     */
    protected function sourceRules(): array
    {
        return [
            'source' => ['required', 'string', 'in:'.implode(',', BackupHost::SOURCES)],
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    /** Adds an error when the name does not fit the source or the backup is unknown. */
    protected function checkSource(Validator $validator): void
    {
        $name = $this->string('name')->toString();
        $known = match ($this->string('source')->toString()) {
            'server' => preg_match(BackupHost::DUMP_NAME, $name) === 1 && app(ServerBackups::class)->path($name) !== null,
            'bestand' => preg_match(BackupHost::FILE_NAME, $name) === 1 && app(BackupHost::class)->upload($name) !== null,
            'keten' => preg_match(BackupHost::CHAIN_NAME, $name) === 1 && in_array($name, array_merge(...array_map(static fn (array $chain): array => array_column($chain['backups'], 'id'), app(BackupHost::class)->backups()['chains'])), true),
            default => false,
        };
        if (! $known) {
            $validator->errors()->add('name', 'Deze back-up bestaat niet (meer).');
        }
    }

    /** The label for the report: what the screen showed. */
    public function label(): string
    {
        return $this->string('name')->toString();
    }
}
