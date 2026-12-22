<?php

namespace Tests\Unit\Domains\Team;

use App\Domains\Team\Rights;
use App\Domains\Team\RoleTemplates;
use PHPUnit\Framework\TestCase;

final class RightsTest extends TestCase
{
    public function test_every_domain_has_the_three_levels_and_its_actions(): void
    {
        foreach (Rights::DOMAINS as $domain => $info) {
            foreach (['inzien', 'bewerken', 'volledig', ...array_keys($info['actions'])] as $part) {
                $this->assertTrue(Rights::exists("$domain.$part"), "$domain.$part");
            }
            $this->assertSame($info['mobile'], Rights::exists("mobiel.$domain"), $domain);
            $this->assertArrayHasKey($info['group'], Rights::GROUPS);
        }
        $this->assertCount(16, Rights::DOMAINS);
        foreach (['uitbesteden', 'hoofdbeheer', 'voorraad', 'pwa', 'pwa.inkoop', 'nacalculatie'] as $gone) {
            $this->assertFalse(Rights::exists($gone), $gone);
        }
    }

    public function test_every_needed_right_exists(): void
    {
        foreach (Rights::all() as $info) {
            foreach ($info['needs'] as $needed) {
                $this->assertTrue(Rights::exists($needed), $needed);
            }
        }
        foreach (Rights::FORMER as $new) {
            $this->assertTrue(Rights::exists($new), $new);
        }
    }

    public function test_a_level_brings_the_lower_levels_and_an_action_brings_edit(): void
    {
        $this->assertSame(['nieuws.inzien', 'nieuws.bewerken', 'nieuws.volledig'], Rights::withNeeds(['nieuws.volledig']));
        $this->assertSame(['voorraad.inzien', 'voorraad.bewerken', 'voorraad.correctie'], Rights::withNeeds(['voorraad.correctie']));
        $this->assertSame(['plannen.inzien', 'plannen.bewerken', 'plannen.alle', 'plannen.goedkeuren'], Rights::withNeeds(['plannen.goedkeuren']));
        $this->assertSame(['voorraad.inzien', 'mobiel.app', 'mobiel.voorraad'], Rights::withNeeds(['mobiel.voorraad']));
    }

    public function test_changing_a_record_brings_the_sensitive_data_it_holds(): void
    {
        $this->assertContains('gegevens.inkoopprijzen', Rights::withNeeds(['inkoop.bewerken']));
        $this->assertContains('gegevens.inkoopprijzen', Rights::withNeeds(['artikelen.prijzen']));
        $this->assertNotContains('gegevens.inkoopprijzen', Rights::withNeeds(['inkoop.inzien', 'artikelen.volledig', 'voorraad.volledig', 'magazijn.volledig']));
        $this->assertNotContains('gegevens.marges', Rights::withNeeds(['inkoop.volledig', 'offertes.volledig']));
    }

    public function test_with_needs_drops_unknown_keys_and_duplicates(): void
    {
        $this->assertSame(['klanten.inzien'], Rights::withNeeds(['klanten.inzien', 'klanten.inzien', 'uitbesteden', 12, null]));
        $this->assertSame([], Rights::withNeeds([]));
    }

    public function test_for_kind_gives_the_selectable_rights_without_locked_ones(): void
    {
        $staff = Rights::forKind(Rights::KIND_STAFF);
        $this->assertContains('plannen.inzien', $staff);
        $this->assertContains('gegevens.marges', $staff);
        $this->assertNotContains('beheer', $staff);
        $this->assertNotContains('portaal', $staff);
        $this->assertNotContains('plannen', $staff);

        $this->assertSame(['plannen', 'offertes.klant', 'portaal'], Rights::forKind(Rights::KIND_CUSTOMER));
        $this->assertSame([], Rights::forKind('onbekend'));
    }

    public function test_beheer_is_locked_and_labels_fall_back_to_the_key(): void
    {
        $this->assertTrue(Rights::isLocked('beheer'));
        $this->assertFalse(Rights::isLocked('plannen.inzien'));
        $this->assertFalse(Rights::isLocked('onbekend'));
        $this->assertSame('Planning: inzien', Rights::label('planning.inzien'));
        $this->assertSame('onbekend', Rights::label('onbekend'));
    }

    public function test_for_route_picks_the_level_by_method(): void
    {
        $this->assertSame(['inkoop.inzien'], Rights::forRoute('inkoop', 'GET'));
        $this->assertSame(['inkoop.bewerken'], Rights::forRoute('inkoop', 'DELETE'));
        $this->assertSame(['inkoop.inzien', 'magazijn.inzien'], Rights::forRoute('inkoop|magazijn', 'HEAD'));
        $this->assertSame(['inkoop.volledig'], Rights::forRoute('inkoop.volledig', 'GET'));
        // A customer has the plain key for the own plans.
        $this->assertSame(['plannen.bewerken', 'plannen'], Rights::forRoute('plannen', 'POST'));
    }

    public function test_two_factor_is_needed_for_beheer_settings_and_system(): void
    {
        foreach (['beheer', 'instellingen.inzien', 'systeem.volledig'] as $right) {
            $this->assertTrue(Rights::requiresTwoFactor($right), $right);
        }
        $this->assertFalse(Rights::requiresTwoFactor('klanten.volledig'));
    }

    public function test_templates_are_complete_and_the_picker_sees_no_cost_or_margin(): void
    {
        $templates = array_column(RoleTemplates::all(), null, 'key');
        $this->assertSame(['verkoop', 'installateur', 'planner', 'magazijn', 'inkoper', 'boekhouding'], array_keys($templates));
        foreach ($templates as $key => $template) {
            $this->assertSame(Rights::withNeeds($template['rights']), $template['rights'], $key);
            $this->assertNotContains('beheer', $template['rights']);
        }
        foreach (['inkoopprijzen', 'marges', 'verkoopprijzen'] as $group) {
            $this->assertNotContains("gegevens.$group", $templates['magazijn']['rights']);
        }
        $this->assertNotContains('gegevens.inkoopprijzen', $templates['verkoop']['rights']);
    }
}
