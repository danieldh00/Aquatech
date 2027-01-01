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
        $this->assertCount(17, Rights::DOMAINS);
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
        $this->assertContains('gegevens.projectbedragen', $staff);
        foreach (Rights::ADMIN_ONLY as $locked) {
            $this->assertNotContains($locked, $staff);
        }
        // Out of reach because it needs a locked right.
        $this->assertNotContains('artikelen.prijzen', $staff);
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

    public function test_two_factor_is_needed_for_customers_sales_invoices_and_the_system(): void
    {
        foreach (['beheer', 'instellingen.inzien', 'systeem.volledig', 'klanten.inzien', 'offertes.inzien', 'verkooporders.inzien', 'facturen.inzien', 'mobiel.facturen'] as $right) {
            $this->assertTrue(Rights::requireTwoFactor(Rights::withNeeds([$right])), $right);
        }
        $this->assertFalse(Rights::requireTwoFactor([]));
        $this->assertFalse(Rights::requireTwoFactor(Rights::withNeeds(['werkorders.volledig', 'planning.volledig', 'magazijn.volledig', 'voorraad.correctie', 'artikelen.volledig', 'nieuws.bewerken'])));
    }

    public function test_a_fitter_may_view_customers_without_two_factor_but_nothing_more(): void
    {
        $fitter = ['werkorders.uitvoerder', 'klanten.inzien', 'mobiel.klanten'];
        $this->assertFalse(Rights::requireTwoFactor(Rights::withNeeds($fitter)));
        foreach (['klanten.bewerken', 'offertes.inzien', 'verkooporders.inzien', 'facturen.inzien', 'instellingen.inzien'] as $extra) {
            $this->assertTrue(Rights::requireTwoFactor(Rights::withNeeds([...$fitter, $extra])), $extra);
        }
    }

    public function test_the_templates_for_fitter_and_picker_do_not_ask_for_two_factor_and_the_office_does(): void
    {
        $asks = array_map(Rights::requireTwoFactor(...), array_column(RoleTemplates::all(), 'rights', 'key'));
        $this->assertSame(['verkoop' => true, 'installateur' => false, 'planner' => true, 'magazijn' => false, 'boekhouding' => true], $asks);
    }

    public function test_templates_are_complete_and_the_picker_sees_no_cost_or_margin(): void
    {
        $templates = array_column(RoleTemplates::all(), null, 'key');
        $this->assertSame(['verkoop', 'installateur', 'planner', 'magazijn', 'boekhouding'], array_keys($templates));
        foreach ($templates as $key => $template) {
            $this->assertSame(Rights::withNeeds($template['rights']), $template['rights'], $key);
            $this->assertSame([], array_filter($template['rights'], Rights::isLocked(...)), $key);
        }
        foreach (['installateur', 'magazijn'] as $key) {
            $this->assertContains('gegevens.artikelprijzen', $templates[$key]['rights']);
            $this->assertNotContains('gegevens.projectbedragen', $templates[$key]['rights']);
        }
    }

    public function test_beheerder_has_every_right_also_one_that_was_added_after_the_role_was_stored(): void
    {
        $this->assertSame(Rights::forAdmin(), Rights::ofRole(['nieuws.inzien', 'beheer']));
        $this->assertSame([], array_diff([...Rights::forKind(Rights::KIND_STAFF), ...Rights::ADMIN_ONLY, 'artikelen.prijzen', 'beheer'], Rights::forAdmin()));
        // Differences do nothing for Beheerder.
        $this->assertSame(Rights::forAdmin(), Rights::ofPerson(['beheer'], [], ['voorraad.bewerken', 'gegevens.marges']));
    }

    public function test_a_locked_right_that_another_role_still_holds_does_not_count(): void
    {
        $this->assertSame(['voorraad.inzien'], Rights::ofRole(['voorraad.inzien', 'inkoop.volledig', 'gegevens.marges', 'gegevens.nacalculatie']));
        $this->assertSame(['nieuws.inzien'], Rights::ofPerson(['nieuws.inzien'], ['inkoop.inzien', 'gegevens.nacalculatie', 'beheer'], []));
    }

    public function test_the_rights_of_a_person_are_the_role_plus_and_minus_the_differences(): void
    {
        $picker = ['magazijn.bewerken'];
        $this->assertSame(['voorraad.inzien', 'voorraad.bewerken', 'magazijn.inzien', 'magazijn.bewerken'], Rights::ofPerson($picker, ['voorraad.bewerken'], []));
        // Taking a right away takes what needs it along, and wins from what is added later to the role.
        $this->assertSame(['voorraad.inzien'], Rights::ofPerson(['voorraad.correctie', 'mobiel.voorraad'], [], ['voorraad.bewerken', 'mobiel.app']));
        $this->assertSame([], Rights::ofPerson($picker, [], ['magazijn.inzien']));
    }

    public function test_differences_are_what_of_person_reads_back(): void
    {
        $role = ['voorraad.correctie', 'nieuws.inzien'];
        $wanted = ['voorraad.inzien', 'nieuws.bewerken'];
        $changes = Rights::differences($role, $wanted);
        $this->assertSame(['added' => ['nieuws.bewerken'], 'removed' => ['voorraad.bewerken', 'voorraad.correctie']], $changes);
        $this->assertSame(Rights::withNeeds($wanted), Rights::ofPerson($role, $changes['added'], $changes['removed']));
        $this->assertSame(['added' => [], 'removed' => []], Rights::differences($role, Rights::withNeeds($role)));
    }
}
