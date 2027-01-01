<?php

namespace Tests\Unit;

use App\Domains\Backups\RecordRestore;
use App\Domains\Purchasing\Parcels\Carriers;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Team\Rights;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Insights\SearchMisses;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\StockAlerts\StockAlerts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Lists that carry a rule, written out a second time (Melding: TAK-0547). The tests of the features read the constant itself
 * or try one entry, so an entry that disappears goes unseen there. Changing a rule on purpose means changing it here too.
 */
final class RuleConstantsTest extends TestCase
{
    /** Who can send mail as the organisation decides where every link and password reset goes. */
    public function test_the_mail_account_settings_are_only_for_a_beheerder(): void
    {
        $this->assertEqualsCanonicalizing(['mailGraphTenantId', 'mailGraphClientId', 'mailSender', 'mailGraphSecret', 'mailGraphSecretUntil', 'inquiryMailSecret', 'microsoftLoginTenantId', 'microsoftLoginClientId', 'microsoftLoginSecret', 'microsoftLoginSecretUntil', 'microsoftLoginTrustMfa'], SettingsRegistry::ADMIN_ONLY);
    }

    /** The app chooses from its own copy of the carriers of Track & trace (Melding: TAK-0649). */
    public function test_the_app_knows_the_same_carriers(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3).'/frontend/src/api/parcels.ts');
        $this->assertSame(1, preg_match('/CARRIERS[^{]*\{(.*?)\n\}/s', $source, $list));
        preg_match_all("/'([a-z-]+)': '([^']+)'/", $list[1] ?? '', $found);
        $this->assertSame(array_map(static fn (array $carrier): string => $carrier['name'], Carriers::ALL), array_combine($found[1], $found[2]));
    }

    public function test_purchase_prices_and_margins_are_only_for_a_beheerder(): void
    {
        $this->assertEqualsCanonicalizing([
            'inkoop.inzien', 'inkoop.bewerken', 'inkoop.volledig', 'inkoop.versturen', 'mobiel.inkoop', 'gegevens.inkoopprijzen', 'gegevens.marges', 'gegevens.nacalculatie',
        ], Rights::ADMIN_ONLY);
    }

    /**
     * What never comes back from a backup: the sign-in account of a customer, and every link, answer and proof of the customer.
     *
     * @param  list<string>  $overLive  not over a record that still exists
     * @param  list<string>  $asNew  not with a record that was gone
     */
    #[DataProvider('neverRestored')]
    public function test_a_restore_from_a_backup_leaves_these_columns_alone(string $kind, array $overLive, array $asNew): void
    {
        $this->assertEqualsCanonicalizing($overLive, RecordRestore::ENTITIES[$kind]['never'] ?? null);
        $this->assertEqualsCanonicalizing($asNew, RecordRestore::ENTITIES[$kind]['never_new'] ?? null);
    }

    /**
     * @return array<string, array{string, list<string>, list<string>}>
     */
    public static function neverRestored(): array
    {
        $link = ['share_hash', 'share_token_sealed', 'shared_at', 'viewed_at', 'last_viewed_at', 'view_count'];
        $workOrder = ['share_hash', 'share_token', 'shared_at', 'viewed_at', 'sent_at', 'sent_to', 'appointment'];

        return [
            'klanten' => ['klanten', ['user_id'], ['user_id']],
            'artikelen' => ['artikelen', [], []],
            'leveranciers' => ['leveranciers', [], []],
            'offertes' => ['offertes', [...$link, 'acceptance', 'responded_at'], $link],
            'werkorders' => ['werkorders', $workOrder, $workOrder],
        ];
    }

    public function test_only_these_kinds_can_come_back_from_a_backup(): void
    {
        $this->assertSame(array_keys(self::neverRestored()), array_keys(RecordRestore::ENTITIES));
    }

    /** How long personal data stays: default, least and most days. The privacy statement names these terms. */
    #[DataProvider('retention')]
    public function test_the_retention_terms_are_the_agreed_ones(string $setting, int $default, int $least, int $most): void
    {
        $definition = SettingsRegistry::all()[$setting];
        $this->assertSame([$default, $least, $most], [$definition->default, $definition->min, $definition->max]);
    }

    /**
     * @return array<string, array{string, int, int, int}>
     */
    public static function retention(): array
    {
        return [
            'audit log' => ['auditRetentionDays', 365, 30, 3650],
            'application log' => ['logRetentionDays', 14, 1, 90],
            'error lines' => ['logErrorRetentionDays', 30, 1, 180],
            'IP addresses' => ['ipRetentionDays', 90, 1, 3650],
            'orders and drawings of guests' => ['guestOrderRetentionDays', 730, 0, 3650],
        ];
    }

    public function test_the_fixed_terms_of_the_webshop_are_the_agreed_ones(): void
    {
        $this->assertSame(
            ['stock alerts' => 180, 'searches without a result' => 90, 'visits' => 400, 'idle sign-in' => 30, 'sign-in' => 90],
            ['stock alerts' => StockAlerts::MAX_AGE_DAYS, 'searches without a result' => SearchMisses::MAX_AGE_DAYS, 'visits' => ShopFunnel::MAX_AGE_DAYS, 'idle sign-in' => ShopSessions::IDLE_DAYS, 'sign-in' => ShopSessions::MAX_DAYS],
        );
    }
}
