<?php

namespace Tests\Feature\Pariteit;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Parity of "who may call which route" with the old app. The golden file holds every signed-in API route that both
 * apps have, with the outcome per default role in the old app (scripts/omzetting/pariteit/rechten.mjs): denied
 * (401/403), allowed (anything else) or unknown (404: the old route looked the record up first). This test calls the
 * same routes in the new stack with one account per role and the same missing record id, and requires the same
 * outcome wherever both sides are decisive. Known, accepted differences are listed with their reason.
 *
 * @phpstan-type Outcome 'allowed'|'denied'|'unknown'
 * @phpstan-type RouteCase array{method: string, uri: string, outcome: array<string, Outcome>}
 */
final class RechtenPerRolTest extends TestCase
{
    use RefreshDatabase;

    private const string BACKUPS = 'Old: only a main admin (canUpdate/platform_admin); the new stack has no main admin (ADR 0017), beheer is the top right.';

    private const string PLAN = 'Old API was open to every signed-in user, the old UI showed the planner only with right plannen; the new API follows that right.';

    private const string QUOTES_KLANT = 'A customer sees his quotes in the portal (api/portal/quotes, right portaal), not in the staff list.';

    private const string QUOTES = 'Old list was open to every signed-in user and came back empty without offertes; the new API asks the right offertes.';

    private const string COUNT = 'Old answers a close without password with 403 (wrong password); the new stack with 422. Both refuse; not a rights difference.';

    private const string PICKER = 'The picker got the domain Voorraad with Bewerken, without cost prices (ADR 0168).';

    private const string RECEIPTS = 'Booking a delivery belongs to the domain Voorraad as well as Magazijn (ADR 0168).';

    /**
     * Differences that are deliberate, as "METHOD uri role" => reason. Only shorter: a new entry needs a reason that
     * the old behaviour was a flaw or moved elsewhere.
     *
     * @var array<string, string>
     */
    private const array ACCEPTED = [
        'GET api/admin/backups beheerder' => self::BACKUPS,
        'GET api/admin/backups/drive beheerder' => self::BACKUPS,
        'PUT api/admin/backups/drive beheerder' => self::BACKUPS,
        'POST api/admin/backups/drive/connect beheerder' => self::BACKUPS,
        'POST api/admin/backups/drive/disconnect beheerder' => self::BACKUPS,
        'POST api/admin/backups/drive/sync beheerder' => self::BACKUPS,
        'POST api/admin/backups/drive/test beheerder' => self::BACKUPS,
        'GET api/catalog planner' => self::PLAN,
        'GET api/catalog picker' => self::PLAN,
        'POST api/plan/analyze planner' => self::PLAN,
        'POST api/plan/analyze picker' => self::PLAN,
        'POST api/plan/corpus planner' => self::PLAN,
        'POST api/plan/corpus picker' => self::PLAN,
        'POST api/plan/learn planner' => self::PLAN,
        'POST api/plan/learn picker' => self::PLAN,
        'GET api/plan/learned planner' => self::PLAN,
        'GET api/plan/learned picker' => self::PLAN,
        'GET api/plan/status planner' => self::PLAN,
        'GET api/plan/status picker' => self::PLAN,
        'GET api/orderpick/receipts installateur' => self::RECEIPTS,
        'GET api/orderpick/receipts/lookup installateur' => self::RECEIPTS,
        'GET api/stock picker' => self::PICKER,
        'GET api/stock-counts picker' => self::PICKER,
        'POST api/stock-counts picker' => self::PICKER,
        'POST api/stock-counts/{count}/recount picker' => self::PICKER,
        'GET api/stock/movements picker' => self::PICKER,
        'GET api/stock/reservations picker' => self::PICKER,
        'GET api/suppliers picker' => self::PICKER,
        'GET api/plans planner' => self::PLAN,
        'GET api/plans picker' => self::PLAN,
        'GET api/quotes planner' => self::QUOTES,
        'GET api/quotes picker' => self::QUOTES,
        'GET api/quotes klant' => self::QUOTES_KLANT,
        'GET api/sprinkler-library planner' => self::PLAN,
        'GET api/sprinkler-library picker' => self::PLAN,
        'POST api/stock-counts/{count}/close beheerder' => self::COUNT,
        'POST api/stock-counts/{count}/close installateur' => self::COUNT,
    ];

    public function test_every_role_gets_the_same_answer_as_in_the_old_app(): void
    {
        /** @var array{param: string, cases: list<RouteCase>} $golden */
        $golden = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/rechten.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($golden['cases']);
        $users = [];
        foreach (array_keys($golden['cases'][0]['outcome']) as $role) {
            // Two-factor is set up, as the old run had it switched off: this test is about rights, not about 2FA.
            $users[$role] = User::factory()->withRole($role)->withTwoFactor()->create();
        }

        $found = [];
        $compared = 0;
        foreach ($golden['cases'] as $case) {
            $uri = '/'.preg_replace('/\{[^}]+\}/', $golden['param'], $case['uri']);
            foreach ($case['outcome'] as $role => $old) {
                $status = $this->actingAs($users[$role])->json($case['method'], (string) $uri)->getStatusCode();
                $new = $status === 401 || $status === 403 ? 'denied' : ($status === 404 ? 'unknown' : 'allowed');
                if ($old === 'unknown' || $new === 'unknown') {
                    continue;
                }
                $compared++;
                $key = $case['method'].' '.$case['uri'].' '.$role;
                // TAK-0170: a webshop customer no longer uses the app at all (old: portal, planner, own profile in /app).
                $customerClosed = $role === 'klant' && $new === 'denied';
                if ($old !== $new && ! isset(self::ACCEPTED[$key]) && ! $customerClosed) {
                    $found[] = $key.": old {$old}, new {$new} ({$status})";
                }
            }
        }

        $this->assertGreaterThan(300, $compared, 'too few routes compared');
        $this->assertSame([], $found, "Rights differ from the old app:\n".implode("\n", $found));
    }
}
