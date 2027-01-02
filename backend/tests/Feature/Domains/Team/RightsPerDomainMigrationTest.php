<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Migration 0653 (ADR 0168): the flat rights of a staff role become rights per domain, and nobody loses access. */
final class RightsPerDomainMigrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{list<string>, list<string>, list<string>}> old rights, expected, never given
     */
    public static function roles(): array
    {
        return [
            'stock' => [['voorraad'], ['artikelen.volledig', 'artikelen.prijzen', 'artikelen.importexport', 'voorraad.volledig', 'voorraad.correctie', 'inkoop.volledig', 'inkoop.versturen', 'gegevens.inkoopprijzen', 'gegevens.marges', 'gegevens.verkoopprijzen'], ['magazijn.inzien', 'verkooporders.inzien', 'gegevens.nacalculatie', 'beheer']],
            'picker' => [['orderpick'], ['magazijn.volledig', 'magazijn.labels'], ['verkooporders.inzien', 'voorraad.inzien', 'gegevens.klantcontact', 'gegevens.inkoopprijzen', 'gegevens.marges', 'gegevens.verkoopprijzen', 'inkoop.inzien', 'mobiel.app']],
            'picker with the app' => [['orderpick', 'pwa'], ['mobiel.app', 'mobiel.magazijn'], ['voorraad.inzien', 'gegevens.inkoopprijzen', 'mobiel.klanten']],
            'planner needs work orders' => [['planning'], ['planning.volledig', 'werkorders.volledig', 'gegevens.verkoopprijzen'], ['klanten.inzien']],
            'installer' => [['uitvoerder', 'pwa', 'pwa.werkbon', 'pwa.planning'], ['werkorders.volledig', 'werkorders.uitvoerder', 'mobiel.werkorders', 'mobiel.planning'], ['gegevens.inkoopprijzen']],
            'costing' => [['nacalculatie'], ['werkorders.volledig', 'gegevens.nacalculatie', 'gegevens.klantcontact'], ['inkoop.inzien']],
            'sales' => [['plannen.goedkeuren', 'offertes.alle', 'klanten'], ['plannen.bewerken', 'plannen.alle', 'plannen.goedkeuren', 'offertes.volledig', 'offertes.versturen', 'offertes.alle', 'klanten.volledig', 'klanten.exporteren'], ['gegevens.inkoopprijzen', 'plannen.volledig']],
            'invoices' => [['facturen', 'pwa', 'pwa.facturen'], ['facturen.volledig', 'facturen.crediteren', 'facturen.boekhouding', 'mobiel.facturen'], ['gegevens.marges']],
            'editor' => [['nieuws'], ['nieuws.volledig'], ['gegevens.verkoopprijzen']],
            'nothing' => [[], ['nieuws.inzien'], ['gegevens.verkoopprijzen', 'nieuws.bewerken']],
        ];
    }

    /**
     * @param  list<string>  $old
     * @param  list<string>  $expected
     * @param  list<string>  $never
     */
    #[DataProvider('roles')]
    public function test_old_rights_become_domain_rights(array $old, array $expected, array $never): void
    {
        $rights = $this->convert('planner', $old);

        foreach ($expected as $right) {
            $this->assertContains($right, $rights);
        }
        foreach ($never as $right) {
            $this->assertNotContains($right, $rights);
        }
        // Everyone read the news.
        $this->assertContains('nieuws.inzien', $rights);
    }

    public function test_every_new_key_exists_and_an_admin_role_gets_the_whole_catalogue(): void
    {
        // The rights of the website and of the figures in the mobile app came after this migration; the admin role has those without being stored (Rights::ofRole).
        $catalogue = array_values(array_filter(Rights::forAdmin(), static fn (string $right): bool => $right !== 'mobiel.rapportages' && ! str_starts_with($right, 'website.')));
        $this->assertSame([...$catalogue, 'gegevens.verkoopprijzen'], $this->convert('beheerder', ['plannen', 'beheer']));

        $all = ['plannen.goedkeuren', 'offertes.alle', 'klanten', 'planning', 'uitvoerder', 'nieuws', 'voorraad', 'orderpick', 'nacalculatie', 'facturen', 'pwa', 'pwa.inkoop', 'pwa.ontvangst', 'pwa.artikel', 'pwa.planning', 'pwa.werkbon', 'pwa.klanten', 'pwa.offerte', 'pwa.notities', 'pwa.facturen'];
        DB::table('roles')->where('key', 'planner')->update(['rights' => json_encode($all)]);
        $this->migrate();
        foreach ($this->stored('planner') as $right) {
            // 0655 splits the sales prices in two.
            $this->assertTrue(Rights::exists($right) || $right === 'gegevens.verkoopprijzen', $right);
        }
    }

    public function test_a_customer_role_keeps_its_rights(): void
    {
        $before = $this->stored('klant');
        $this->migrate();

        $this->assertSame($before, $this->stored('klant'));
        $this->assertContains('plannen', $before);
    }

    /**
     * @param  list<string>  $old
     * @return list<string>
     */
    private function convert(string $role, array $old): array
    {
        DB::table('roles')->where('key', $role)->update(['rights' => json_encode($old)]);
        $this->migrate();

        return $this->withNeeds($this->stored($role));
    }

    /**
     * Rights::withNeeds() that also keeps the key 0655 split later (gegevens.verkoopprijzen).
     *
     * @param  list<string>  $stored
     * @return list<string>
     */
    private function withNeeds(array $stored): array
    {
        return [...Rights::withNeeds($stored), ...array_values(array_diff($stored, Rights::keys()))];
    }

    private function migrate(): void
    {
        $migration = require database_path('migrations/0653_convert_roles_to_rights_per_domain.php');
        $this->assertIsObject($migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
    }

    /**
     * @return list<string>
     */
    private function stored(string $key): array
    {
        return Role::query()->select(['id', 'rights'])->where('key', $key)->sole()->rights;
    }
}
