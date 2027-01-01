<?php

namespace App\Domains\Articles\SeriesVariants;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The last answer of the AI about the PDFs of a main product (Melding: TAK-0639). It is kept as it came: what is missing is
 * worked out again each time, so a variant that was added or marked "Niet voeren" meanwhile is not in the list.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $group_id the main product
 * @property array<mixed> $answer
 * @property array<string, string> $files name of each PDF by its key in the answer
 * @property array<string, string> $documents id of each PDF by its key in the answer
 * @property array<string, string> $articles article id by its key in the answer
 * @property Carbon $read_at when the reading started: a PDF that is newer was not in it
 */
final class SeriesReading extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'series_readings';

    /** @var list<string> */
    protected $fillable = ['group_id', 'answer', 'files', 'documents', 'articles', 'read_at'];

    /** @var array<string, string> */
    protected $casts = ['answer' => 'array', 'files' => 'array', 'documents' => 'array', 'articles' => 'array', 'read_at' => 'datetime'];
}
