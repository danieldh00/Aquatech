<?php

namespace Tests\Support;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ties real answers of the API to the Zod schemas of the frontend (Melding: TAK-0380). The answer is compared with the
 * recorded file in `frontend/src/api/__tests__/contracts/`; `contracts.spec.ts` parses that same file with the schema of
 * the screen. A changed answer fails here until it is recorded again, and then fails there when the screen refuses it.
 *
 * Record again: `UPDATE_CONTRACTS=1 php artisan test --filter=contract`.
 */
trait RecordsApiContract
{
    /**
     * @param  TestResponse<covariant Response>  $response
     */
    protected function assertContract(string $name, TestResponse $response): void
    {
        $response->assertSuccessful();
        $file = base_path("../frontend/src/api/__tests__/contracts/{$name}.json");
        // Decoded as objects: an empty object must not turn into an empty list.
        $actual = json_encode($this->stable(json_decode((string) $response->getContent(), false, 512, JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n";
        if (getenv('UPDATE_CONTRACTS') === '1') {
            file_put_contents($file, $actual);
        }
        $this->assertFileExists($file, 'Record it: UPDATE_CONTRACTS=1 php artisan test --filter=contract');
        $this->assertSame(file_get_contents($file), $actual, "The answer of {$name} changed. Record it again (UPDATE_CONTRACTS=1 php artisan test --filter=contract) and run the frontend tests.");
    }

    /** The answer with a fixed value for what differs per run: ids, moments, days, numbers with a year and fingerprints. */
    private function stable(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->stable(...), $value);
        }
        if ($value instanceof \stdClass) {
            foreach (get_object_vars($value) as $key => $item) {
                $value->{$key} = $this->stable($item);
            }

            return $value;
        }
        if (! is_string($value)) {
            return $value;
        }
        if (Str::isUuid($value)) {
            return '00000000-0000-4000-8000-000000000000';
        }

        return (string) preg_replace(
            ['/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}/', '/\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})/', '/\b\d{4}-\d{2}-\d{2}\b/', '/\b([A-Z]{1,4}-?)20\d{2}-/', '/^[0-9a-f]{64}$/'],
            ['00000000-0000-4000-8000-000000000000', '2026-01-01T12:00:00+00:00', '2026-01-01', '${1}2026-', str_repeat('0', 64)],
            $value,
        );
    }
}
