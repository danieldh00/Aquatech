<?php

namespace Tests\Feature\Domains\StockCounts;

use App\Domains\Articles\Article;
use App\Domains\Stock\StockLevel;
use App\Domains\StockCounts\StockCountLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Jobs and orders with goods off the shelf, and counting them: ten pieces of KOP-25 in stock at 1,00.
 */
trait OffShelfTestHelpers
{
    private Article $article;

    private function setUpOffShelf(): void
    {
        Mail::fake();
        $this->withOnlinePayment();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'verkooporder-automatisch' => false]])->assertOk();
        $this->article = $this->shopArticle('KOP-25', 400);
        $this->receive($this->article, '10', 100);
    }

    private function later(): void
    {
        $this->travel(1)->minutes();
    }

    private function startCount(): string
    {
        return $this->idOf($this->postJson('/api/stock-counts', ['kind' => 'tussentijds', 'reference_date' => now('Europe/Amsterdam')->toDateString()])->assertCreated());
    }

    /**
     * @return TestResponse<Response>
     */
    private function counted(string $count, string $quantity, string $code = 'KOP-25'): TestResponse
    {
        $line = StockCountLine::query()->where('count_id', $count)->where('code', $code)->firstOrFail()->id;

        return $this->postJson("/api/stock-counts/{$count}/lines/{$line}/count", ['quantity' => $quantity, 'client_id' => (string) Str::uuid7()])->assertOk();
    }

    private function close(string $count, ?string $open = null): void
    {
        $this->postJson("/api/stock-counts/{$count}/close", ['password' => 'password', 'open' => $open, 'accept_recounts' => true])->assertOk();
    }

    private function job(?int $plannedHundredths = null): string
    {
        $materials = $plannedHundredths === null ? [] : [['article_id' => $this->article->id, 'code' => 'KOP-25', 'description' => 'Kop', 'quantity_hundredths' => $plannedHundredths, 'unit' => 'st']];

        return $this->idOf($this->postJson('/api/workorders', ['title' => 'Aanleg', 'data' => ['materials' => $materials]])->assertCreated());
    }

    private function register(string $job, int $hundredths, ?string $day = null, ?Article $article = null): string
    {
        return $this->idOf($this->postJson("/api/workorders/{$job}/materials", [
            'used_on' => $day ?? now('Europe/Amsterdam')->toDateString(), 'article_id' => ($article ?? $this->article)->id, 'quantity_hundredths' => $hundredths,
        ])->assertCreated());
    }

    private function finalizeJob(string $job): void
    {
        $this->putJson("/api/workorders/{$job}", ['status' => 'gereed'])->assertOk();
        $this->postJson("/api/workorders/{$job}/costing/finalize", ['revision' => 0])->assertOk();
    }

    private function ship(string $order, int $quantity): void
    {
        $line = DB::table('web_order_lines')->where('web_order_id', $order)->value('id');
        $this->postJson("/api/orderpick/orders/{$order}/pick", ['shipment_count' => 0, 'lines' => [['line_id' => $line, 'qty' => $quantity]]])->assertSuccessful();
    }

    private function onHand(?Article $article = null): float
    {
        return (float) StockLevel::query()->where('article_id', ($article ?? $this->article)->id)->sole()->on_hand;
    }

    /**
     * @param  TestResponse<covariant Response>  $response
     */
    private function idOf(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
