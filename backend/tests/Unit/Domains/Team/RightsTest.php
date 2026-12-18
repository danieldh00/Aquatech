<?php

namespace Tests\Unit\Domains\Team;

use App\Domains\Team\Rights;
use PHPUnit\Framework\TestCase;

final class RightsTest extends TestCase
{
    public function test_catalogue_has_the_old_keys_without_the_dropped_rights(): void
    {
        $this->assertSame([
            'plannen', 'plannen.alle', 'plannen.goedkeuren', 'offertes', 'offertes.alle', 'klanten', 'werkorders',
            'planning', 'uitvoerder', 'nieuws', 'voorraad', 'orderpick', 'nacalculatie', 'facturen', 'pwa', 'pwa.inkoop', 'pwa.ontvangst', 'pwa.artikel',
            'pwa.planning', 'pwa.werkbon', 'pwa.klanten', 'pwa.offerte', 'pwa.notities', 'pwa.facturen',
            'offertes.klant', 'portaal', 'beheer',
        ], Rights::keys());
        $this->assertFalse(Rights::exists('uitbesteden'));
        $this->assertFalse(Rights::exists('hoofdbeheer'));
    }

    public function test_every_needed_right_exists(): void
    {
        foreach (Rights::all() as $info) {
            foreach ($info['needs'] as $needed) {
                $this->assertTrue(Rights::exists($needed), $needed);
            }
        }
    }

    public function test_with_needs_adds_what_a_right_needs_in_catalogue_order(): void
    {
        $this->assertSame(['werkorders', 'planning'], Rights::withNeeds(['planning']));
        $this->assertSame(['offertes', 'offertes.alle', 'werkorders', 'nacalculatie'], Rights::withNeeds(['nacalculatie', 'offertes.alle']));
    }

    public function test_with_needs_follows_the_whole_chain(): void
    {
        $this->assertSame(['plannen', 'plannen.alle', 'plannen.goedkeuren'], Rights::withNeeds(['plannen.goedkeuren']));
    }

    public function test_with_needs_drops_unknown_keys_and_duplicates(): void
    {
        $this->assertSame(['klanten'], Rights::withNeeds(['klanten', 'klanten', 'uitbesteden', 12, null]));
        $this->assertSame([], Rights::withNeeds([]));
    }

    public function test_for_kind_gives_the_selectable_rights_without_locked_ones(): void
    {
        $staff = Rights::forKind(Rights::KIND_STAFF);
        $this->assertContains('plannen', $staff);
        $this->assertContains('facturen', $staff);
        $this->assertNotContains('beheer', $staff);
        $this->assertNotContains('portaal', $staff);

        $this->assertSame(['plannen', 'offertes.klant', 'portaal'], Rights::forKind(Rights::KIND_CUSTOMER));
        $this->assertSame([], Rights::forKind('onbekend'));
    }

    public function test_beheer_is_locked_and_labels_fall_back_to_the_key(): void
    {
        $this->assertTrue(Rights::isLocked('beheer'));
        $this->assertFalse(Rights::isLocked('plannen'));
        $this->assertFalse(Rights::isLocked('onbekend'));
        $this->assertSame('Planning', Rights::label('planning'));
        $this->assertSame('onbekend', Rights::label('onbekend'));
    }
}
