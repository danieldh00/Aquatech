<?php

namespace Tests\Feature\Domains\Guides;

use App\Domains\Guides\Guide;
use App\Domains\Guides\GuideLibrary;
use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\Modules;
use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The guides of the test environment (Melding: TAK-0401). */
final class GuidesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.testdata' => true]);
    }

    public function test_guest_gets_401_and_a_customer_403(): void
    {
        $this->getJson('/api/guides')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('klant')->create())->getJson('/api/guides')->assertForbidden();
    }

    public function test_outside_the_test_environment_there_are_no_guides(): void
    {
        config(['app.testdata' => false]);
        $this->actingAs(User::factory()->withRole('planner')->create());

        $this->getJson('/api/guides')->assertNotFound();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('guides', []);
    }

    public function test_a_guide_says_which_module_is_off_and_which_right_is_missing(): void
    {
        app(Modules::class)->update(['werkorders' => false]);
        $this->actingAs(User::factory()->withRole('planner')->create());

        $answer = $this->getJson('/api/guides')->assertOk();

        $margin = $this->indexOf('TAK-0403');
        $answer->assertJsonPath("data.{$margin}.modules", [
            ['label' => 'Werkorders', 'ok' => false],
            // Needs Werkorders, so it does not work either.
            ['label' => 'Nacalculatie', 'ok' => false],
        ])->assertJsonPath("data.{$margin}.rights", [['label' => 'Nacalculatie & winst', 'ok' => false]]);
        $answer->assertJsonPath('data.'.$this->indexOf('TAK-0407').'.modules.0', ['label' => 'Artikelen en voorraad', 'ok' => true]);
    }

    public function test_me_lists_the_screens_of_each_guide_for_the_button_in_the_top_bar(): void
    {
        $guides = $this->actingAs(User::factory()->withRole('planner')->create())->getJson('/api/me')->assertOk()->json('guides');

        $this->assertIsArray($guides);
        $this->assertCount(count(app(GuideLibrary::class)->all()), $guides);
        $this->assertContains(['/werkorders/resultaten'], $guides);
    }

    public function test_every_guide_is_complete_and_names_modules_and_rights_that_exist(): void
    {
        $guides = app(GuideLibrary::class)->all();
        $this->assertSame(count($guides), count(array_unique(array_map(static fn (Guide $guide): string => $guide->melding, $guides))), 'One guide per melding');

        foreach ($guides as $guide) {
            $this->assertMatchesRegularExpression('/^TAK-\d{4}$/', $guide->melding);
            $this->assertNotSame('', $guide->title);
            $this->assertNotSame('', $guide->what);
            $this->assertNotSame([], $guide->screens, $guide->melding);
            $this->assertNotSame([], $guide->steps, $guide->melding);
            foreach ($guide->screens as $screen) {
                $this->assertStringStartsWith('/', $screen);
            }
            foreach ($guide->modules as $module) {
                $this->assertNotNull(ModuleRegistry::find($module), "{$guide->melding}: {$module}");
            }
            foreach ($guide->rights as $right) {
                $this->assertTrue(Rights::exists($right), "{$guide->melding}: {$right}");
            }
        }
    }

    /** Place of a guide in the list. */
    private function indexOf(string $melding): int
    {
        $index = array_search($melding, array_map(static fn (Guide $guide): string => $guide->melding, app(GuideLibrary::class)->all()), true);
        $this->assertIsInt($index);

        return $index;
    }
}
