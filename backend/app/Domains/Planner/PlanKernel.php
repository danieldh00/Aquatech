<?php

namespace App\Domains\Planner;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Runs the planner core (frontend/src/planner/kern, ADR 0075) in a Node process with a time limit: the same calculation
 * as the planner screen, so an AI-made plan and a drawn plan come out the same. At most `planner.concurrent`
 * calculations run at once; the rest get a readable "busy" answer instead of waiting.
 *
 * Every answer is either the result or `['problems' => [...]]` with sentences the AI can pass on to the user.
 */
final class PlanKernel
{
    /**
     * Builds a plan from the input of the AI (vlakken, elementen, druk, debiet, ...).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function build(array $input, PlannerData $data): array
    {
        return $this->run('buildPlan', [$input, $data->forKernel()]);
    }

    /**
     * The same report as build for a stored plan.
     *
     * @param  array<string, mixed>  $planData
     * @return array<string, mixed>
     */
    public function summarize(array $planData, PlannerData $data): array
    {
        return $this->run('summarizePlan', [$planData, $data->forKernel()]);
    }

    /**
     * Quote lines from a stored plan with the same core as the planner (material from the bill of materials, labour by the
     * fixed norms, call-out fee): `['lines' => [...], 'summary' => [...], 'warnings' => [...]]` with amounts in euros, or
     * `['problems' => [...]]`. Offertes turns the amounts into cents (QuoteFromPlan).
     *
     * @param  array<string, mixed>  $planData
     * @param  array{hourlyRate: float, markupPct: float, vatRate: int, callOutFee: float}  $profile
     * @return array<string, mixed>
     */
    public function quoteLines(array $planData, PlannerData $data, array $profile): array
    {
        unset($planData['background']);

        return $this->run('quoteLinesFromPlan', [$planData, $data->forKernel(), $profile]);
    }

    /**
     * Zones, design and nozzle settings of a stored plan for a work order (WorkOrderData shape), or
     * `['problems' => [...]]` when the core could not run.
     *
     * @param  array<string, mixed>  $planData
     * @return array<string, mixed>
     */
    public function workOrderZones(array $planData, PlannerData $data): array
    {
        unset($planData['background']);

        return $this->run('workOrderZones', [$planData, $data->forKernel()]);
    }

    /**
     * Checks an uploaded sprinkler library with the rules of the planner core and keeps only what differs from the
     * standard. `['problems' => [...]]` when the core could not run.
     *
     * @return array<string, mixed>
     */
    public function sanitizeLibrary(mixed $raw): array
    {
        return $this->run('sanitizeLibrary', [$raw]);
    }

    /**
     * @param  list<mixed>  $args
     * @return array<string, mixed>
     */
    private function run(string $method, array $args): array
    {
        $lock = $this->slot();
        if ($lock === null) {
            return ['problems' => ['Er worden nu veel plannen berekend. Probeer het over een minuut opnieuw.']];
        }
        try {
            $timeout = max(1, Config::integer('planner.timeout'));
            $result = Process::timeout($timeout)
                ->env(['NODE_OPTIONS' => '--max-old-space-size=256'])
                ->input((string) json_encode(['method' => $method, 'args' => $args], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION))
                ->run([Config::string('planner.node'), Config::string('planner.cli'), Config::string('planner.kern')]);
            $answer = json_decode($result->output(), true);
            if (! $result->successful() || ! is_array($answer) || ! is_array($answer['result'] ?? null)) {
                Log::warning('planner: rekenkern mislukt', ['method' => $method, 'exit' => $result->exitCode(), 'message' => is_array($answer) ? ($answer['message'] ?? null) : null]);

                return ['problems' => ['Het plan kon niet verwerkt worden: de gegevens in het plan kloppen niet.']];
            }

            /** @var array<string, mixed> $value */
            $value = $answer['result'];

            return $value;
        } catch (Throwable $exception) {
            Log::warning('planner: rekenkern te traag of niet te starten', ['method' => $method, 'error' => $exception::class]);

            return ['problems' => ['Het plan kon niet berekend worden: te groot of te veel rekentijd. Maak de vlakken kleiner of splits het plan.']];
        } finally {
            $lock->release();
        }
    }

    /** One of the free calculation slots, or null when all are taken. */
    private function slot(): ?Lock
    {
        $slots = max(1, Config::integer('planner.concurrent'));
        $seconds = max(1, Config::integer('planner.timeout')) + 10;
        for ($slot = 0; $slot < $slots; $slot++) {
            $lock = Cache::lock("planner:rekenen:{$slot}", $seconds);
            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }
}
