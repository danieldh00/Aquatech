<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\MailFrame;
use App\Domains\Mail\MailLayout;
use App\Domains\Mail\MailLogo;
use App\Domains\Mail\RenderedMail;
use App\Domains\Mail\TestMail;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The mail layout (ADR 0113): the screen API (show, save, preview, test mail) and the frame around every mail that
 * leaves through the Graph transport.
 */
final class MailLayoutTest extends TestCase
{
    use RefreshDatabase;

    private const string PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function test_the_screen_needs_sign_in_and_beheer(): void
    {
        $this->getJson('/api/admin/mail-layout')->assertUnauthorized();
        $this->putJson('/api/admin/mail-layout', $this->layout())->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/mail-layout')->assertForbidden();
        $this->putJson('/api/admin/mail-layout', $this->layout())->assertForbidden();
        $this->postJson('/api/admin/mail-layout/preview', $this->layout())->assertForbidden();
        $this->postJson('/api/admin/mail-layout/test', $this->layout())->assertForbidden();
        $this->getJson('/api/admin/mail-layout/preview/'.str_repeat('a', 40))->assertForbidden();
    }

    public function test_saving_stores_the_layout_and_shows_the_colours_that_apply(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/mail-layout')->assertOk()->assertJsonPath('data.headerStyle', 'band')->assertJsonPath('effective.hasLogo', true);

        $this->putJson('/api/admin/mail-layout', $this->layout(['headerStyle' => 'plain', 'logoPosition' => 'center', 'buttonColor' => '#137a41', 'footerText' => 'Tot snel']))
            ->assertOk()->assertJsonPath('data.logoPosition', 'center')->assertJsonPath('effective.buttonColor', '#137a41')->assertJsonPath('effective.hasLogo', false);
        $this->assertSame('plain', (new MailLayout(new Settings))->get()['headerStyle']);
    }

    public function test_a_wrong_layout_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/mail-layout', $this->layout(['headerColor' => '#ffee00']))->assertUnprocessable()->assertJsonValidationErrors('headerColor');
        $this->putJson('/api/admin/mail-layout', $this->layout(['buttonColor' => '#ffffcc']))->assertUnprocessable()->assertJsonValidationErrors('buttonColor');
        $this->putJson('/api/admin/mail-layout', $this->layout(['accentColor' => 'rood']))->assertUnprocessable()->assertJsonValidationErrors('accentColor');
        $this->putJson('/api/admin/mail-layout', $this->layout(['logoMode' => 'custom', 'logo' => '']))->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->putJson('/api/admin/mail-layout', $this->layout(['logoMode' => 'custom', 'logo' => 'data:image/png;base64,AAAA']))->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->putJson('/api/admin/mail-layout', $this->layout(['footerText' => str_repeat('x', 301)]))->assertUnprocessable()->assertJsonValidationErrors('footerText');
        $this->putJson('/api/admin/mail-layout', $this->layout(['logoPosition' => 'rechts']))->assertUnprocessable()->assertJsonValidationErrors('logoPosition');
        $this->putJson('/api/admin/mail-layout', $this->layout(['logoMode' => 'custom', 'logo' => self::PNG]))->assertOk();
    }

    public function test_the_preview_is_a_page_for_the_asking_user_only(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $url = $this->postJson('/api/admin/mail-layout/preview', $this->layout(['footerText' => 'Voet <b>regel</b>', 'headerColor' => '#102040']))->assertOk()->json('url');
        $this->assertIsString($url);

        $page = $this->get($url)->assertOk();
        $page->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $this->assertStringContainsString('sandbox', (string) $page->headers->get('Content-Security-Policy'));
        $html = (string) $page->getContent();
        $this->assertStringContainsString('bgcolor="#102040"', $html);
        $this->assertStringContainsString('Voet &lt;b&gt;regel&lt;/b&gt;', $html);
        $this->assertStringContainsString('Offerte bekijken', $html);

        $this->actingAs(User::factory()->admin()->create());
        $this->get($url)->assertNotFound();
    }

    public function test_the_hosted_logo_is_public_png_and_only_the_current_one(): void
    {
        $hash = (new MailLayout(new Settings))->style()['logo']['hash'] ?? '';
        $this->assertSame(40, strlen($hash));

        $response = $this->get('/api/mail-logo/'.$hash.'.png');
        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", (string) $response->getContent());
        $this->get('/api/mail-logo/'.str_repeat('a', 40).'.png')->assertNotFound();

        // The same on the address of the website, for its mails (Melding: TAK-0696).
        $onSite = $this->get(MailLogo::url($hash, 'https://aquatechservice.nl'));
        $onSite->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($response->getContent(), $onSite->getContent());
        $this->assertSame([], $onSite->headers->getCookies());
        $this->get(MailLogo::url(str_repeat('a', 40), 'https://aquatechservice.nl'))->assertNotFound();
    }

    public function test_the_test_mail_goes_to_the_own_address_with_the_form_layout(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 't', 'services.microsoft_graph.client_id' => 'c', 'services.microsoft_graph.client_secret' => 's', 'mail.from.address' => 'hub@example.test']);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->postJson('/api/admin/mail-layout/test', $this->layout(['footerText' => 'Testvoet']))->assertAccepted();
        Mail::assertQueued(RenderedMail::class, fn (RenderedMail $mail): bool => $mail->hasTo($admin->email) && str_contains($mail->content()->htmlString ?? '', 'Testvoet'));
    }

    public function test_every_graph_mail_gets_the_frame_and_a_whole_document_is_left_alone(): void
    {
        config([
            'mail.default' => 'graph', 'mail.from.address' => 'hub@example.test', 'services.microsoft_graph.tenant_id' => 'tenant-1',
            'services.microsoft_graph.client_id' => 'client-1', 'services.microsoft_graph.client_secret' => 'secret-1',
        ]);
        $this->app->forgetInstance(GraphTokenProvider::class);
        (new Settings)->set('quoteProfile', ['companyName' => 'Tuinbeheer BV', 'phone' => '0612345678']);
        (new MailLayout(new Settings))->save(['headerStyle' => 'band', 'headerColor' => '#102040', 'footerText' => 'Eigen voet']);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);

        Mail::to('klant@example.test')->send(new TestMail);
        Mail::to('klant@example.test')->send(new RenderedMail('Los', '<!doctype html><html><body>Eigen document</body></html>'));

        $contents = [];
        Http::assertSent(function (Request $request) use (&$contents): bool {
            if (str_contains($request->url(), 'sendMail')) {
                $content = data_get($request->data(), 'message.body.content');
                $contents[] = is_string($content) ? $content : '';
            }

            return true;
        });
        $this->assertCount(2, $contents);
        $this->assertStringContainsString('De mailkoppeling van AquaTech Hub werkt.', $contents[0]);
        $this->assertStringContainsString('bgcolor="#102040"', $contents[0]);
        $this->assertStringContainsString('Tuinbeheer BV · 0612345678', $contents[0]);
        $this->assertStringContainsString('Eigen voet', $contents[0]);
        $this->assertStringNotContainsString('data:image', $contents[0], 'no inline base64 logo: it is scored as junk');
        $this->assertMatchesRegularExpression('#<img src="[^"]+/api/mail-logo/[a-f0-9]{40}\.png"#', $contents[0], 'the standard white logo on the band, hosted');
        $this->assertSame('<!doctype html><html><body>Eigen document</body></html>', $contents[1]);
    }

    public function test_the_colours_follow_the_layout_then_documentopmaak_then_the_theme(): void
    {
        $settings = new Settings;
        $layout = new MailLayout($settings);
        $this->assertSame(['#172f5e', '#137a41', '#2cb0c0'], $this->colours($layout));

        $settings->set('theme', ['navy' => '#0a2540']);
        (new DocumentLayout($settings))->save([...DocumentLayout::DEFAULTS, 'headerColor' => '#222222', 'accentColor' => '#33aacc']);
        $this->assertSame(['#222222', '#137a41', '#33aacc'], $this->colours($layout));

        $layout->save(['headerColor' => '#102040', 'buttonColor' => '#006633', 'accentColor' => '#ff9900']);
        $this->assertSame(['#102040', '#006633', '#ff9900'], $this->colours($layout));
    }

    public function test_a_plain_header_without_own_logo_shows_the_company_name_and_the_footer_can_be_empty(): void
    {
        $settings = new Settings;
        $settings->set('quoteProfile', ['companyName' => 'Tuin & Co']);
        $layout = new MailLayout($settings);
        $layout->save(['headerStyle' => 'plain', 'showCompanyInFooter' => false]);

        $html = app(MailFrame::class)->wrap('<p>Hallo</p>');
        $this->assertStringContainsString('<span style="font-size:18px;font-weight:700;color:#172f5e">Tuin &amp; Co</span>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('font-size:0;line-height:0', $html);
    }

    /**
     * @return list<string>
     */
    private function colours(MailLayout $layout): array
    {
        $style = $layout->style();

        return [$style['headerColor'], $style['buttonColor'], $style['accentColor']];
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private function layout(array $change = []): array
    {
        return [...[
            'logoMode' => 'document', 'logo' => '', 'logoPosition' => 'left', 'logoHeight' => 40, 'headerStyle' => 'band',
            'headerColor' => '', 'buttonColor' => '', 'accentColor' => '', 'showCompanyInFooter' => true, 'footerText' => '',
        ], ...$change];
    }
}
