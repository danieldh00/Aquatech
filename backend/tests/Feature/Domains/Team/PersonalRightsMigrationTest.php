<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Migration 0655 (ADR 0171): locked rights leave the roles, the sales amounts split, two roles get their starting values. */
final class PersonalRightsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_locked_rights_go_and_the_sales_prices_split(): void
    {
        $rights = $this->convert(['klanten.volledig', 'inkoop.volledig', 'inkoop.versturen', 'mobiel.inkoop', 'artikelen.volledig', 'artikelen.prijzen', 'gegevens.inkoopprijzen', 'gegevens.marges', 'gegevens.nacalculatie', 'gegevens.verkoopprijzen']);
        $this->assertEqualsCanonicalizing(['klanten.volledig', 'artikelen.volledig', 'gegevens.artikelprijzen', 'gegevens.projectbedragen'], $rights);

        // Who saw articles without the sales prices of jobs keeps seeing the price of an article, and nothing more.
        $this->assertEqualsCanonicalizing(['artikelen.inzien', 'gegevens.artikelprijzen'], $this->convert(['artikelen.inzien']));
        $this->assertSame(['nieuws.inzien'], $this->convert(['nieuws.inzien']));
    }

    public function test_installer_and_picker_start_with_the_chosen_rights_and_the_others_keep_theirs(): void
    {
        $this->migrate();
        $has = fn (string $role): array => Rights::ofRole($this->stored($role));

        $installer = $has('installateur');
        foreach (['werkorders.bewerken', 'planning.inzien', 'klanten.inzien', 'artikelen.inzien', 'plannen.bewerken', 'gegevens.artikelprijzen'] as $right) {
            $this->assertContains($right, $installer);
        }
        foreach (['werkorders.volledig', 'planning.bewerken', 'klanten.bewerken', 'artikelen.bewerken', 'offertes.inzien', 'gegevens.projectbedragen'] as $right) {
            $this->assertNotContains($right, $installer);
        }
        $picker = $has('picker');
        foreach (['magazijn.bewerken', 'artikelen.inzien', 'gegevens.artikelprijzen'] as $right) {
            $this->assertContains($right, $picker);
        }
        foreach (['voorraad.inzien', 'artikelen.bewerken', 'gegevens.projectbedragen'] as $right) {
            $this->assertNotContains($right, $picker);
        }
        $this->assertContains('planning.volledig', $has('planner'));
        $this->assertSame(Rights::forAdmin(), $has('beheerder'));
    }

    public function test_down_gives_the_one_sales_prices_right_back(): void
    {
        DB::table('roles')->where('key', 'planner')->update(['rights' => json_encode(['artikelen.inzien', 'gegevens.artikelprijzen', 'gegevens.projectbedragen'])]);
        DB::table('roles')->where('key', 'picker')->update(['rights' => json_encode(['artikelen.inzien', 'gegevens.artikelprijzen'])]);
        $migration = require database_path('migrations/0655_add_rights_per_person_and_lock_purchasing.php');
        $this->assertIsObject($migration);
        $this->assertTrue(method_exists($migration, 'down'));
        $migration->down();

        $this->assertFalse(Schema::hasColumn('users', 'right_changes'));
        $this->assertSame(['artikelen.inzien', 'gegevens.verkoopprijzen'], $this->stored('planner'));
        $this->assertSame(['artikelen.inzien'], $this->stored('picker'));
    }

    /**
     * @param  list<string>  $old
     * @return list<string>
     */
    private function convert(array $old): array
    {
        DB::table('roles')->where('key', 'planner')->update(['rights' => json_encode($old)]);
        $this->migrate();

        return $this->stored('planner');
    }

    private function migrate(): void
    {
        Schema::table('users', static fn (Blueprint $table) => $table->dropColumn('right_changes'));
        $migration = require database_path('migrations/0655_add_rights_per_person_and_lock_purchasing.php');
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
