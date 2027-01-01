<?php

namespace App\Domains\Articles\CodeChange;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\SeriesVariants\SeriesVariant;
use App\Domains\Invoices\Invoice;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Quotes\Quote;
use App\Domains\StockCounts\StockCount;
use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes the code of an article (Melding: TAK-0083). Everything hangs on the article id, so only the text copies of the
 * code in documents that are still open follow: concept quotes and invoices, open purchase orders, new web orders and
 * running stock counts. Sent or final documents keep the code they were sent with. The old code becomes an old number
 * (`article_aliases`, kind oud), so a search on it still finds the article.
 */
final class CodeChange
{
    /**
     * Whether the code may be used for this article: free in the shared name space of codes and old numbers.
     */
    public static function free(string $code, string $articleId): bool
    {
        return ! CodeRegistry::taken($code, $articleId);
    }

    /**
     * Gives the article its new code, keeps the old one as old number and updates the open documents.
     *
     * @return array{old: string, new: string, documents: int}
     */
    public function change(Article $article, string $newCode, ?string $actorId): array
    {
        return DB::transaction(function () use ($article, $newCode, $actorId): array {
            // One code change at a time per organisation; the check is repeated under the lock, because the request
            // checked before it and two admins could meanwhile claim the same free code.
            DB::selectOne('select pg_advisory_xact_lock(hashtext(?))', ['article-code:'.app(Tenancy::class)->id()]);
            // Another change may have finished while this one waited: work with the code as it is now.
            $article->refresh();
            if (CodeRegistry::taken($newCode, $article->id)) {
                throw ValidationException::withMessages(['code' => [ArticleText::get('code_taken', ['code' => $newCode])]]);
            }
            $old = $article->code;
            // Nobody ever used the temporary code of a variant from a PDF, so it is no old number.
            $temporary = SeriesVariant::withTemporaryCode([$article->id => $old]) !== [];
            $article->forceFill(['code' => $newCode])->save();
            // A code that was an old number of this very article is promoted: it stops being an old number.
            ArticleAlias::query()->where('article_id', $article->id)->whereRaw('lower(alias) = ?', [mb_strtolower($newCode)])->delete();
            // A change of capitals only (a-1 to A-1) is no new old number: an old number never equals the own code.
            if (! $temporary && mb_strtolower($old) !== mb_strtolower($newCode)) {
                $alias = new ArticleAlias(['alias' => $old, 'kind' => 'oud']);
                $alias->forceFill(['article_id' => $article->id, 'created_by' => $actorId])->save();
            }

            return ['old' => $old, 'new' => $newCode, 'documents' => $this->followOpenDocuments($article->id, $old, $newCode)];
        });
    }

    /**
     * Updates the code copies in open documents; returns the number of lines changed. Also for the code conversion. Call
     * inside the caller's transaction.
     */
    public function followOpenDocuments(string $articleId, string $old, string $new): int
    {
        $tenant = app(Tenancy::class)->id();
        $count = 0;
        $targets = [
            ['quote_lines', 'quote_id', 'quotes', [Quote::DRAFT]],
            ['invoice_lines', 'invoice_id', 'invoices', [Invoice::DRAFT]],
            ['purchase_order_lines', 'order_id', 'purchase_orders', PurchaseOrder::OPEN_STATUSES],
            ['stock_count_lines', 'count_id', 'stock_counts', [StockCount::COUNTING]],
        ];
        foreach ($targets as [$lines, $foreign, $parents, $statuses]) {
            $count += DB::table($lines)
                ->where('tenant_id', $tenant)
                ->where('article_id', $articleId)
                ->where('code', $old)
                ->whereIn($foreign, DB::table($parents)->select('id')->where('tenant_id', $tenant)->whereIn('status', $statuses))
                ->update(['code' => $new]);
        }

        // An order at a work order is open until that work order is done, so not by status alone.
        $count += DB::table('web_order_lines')
            ->where('tenant_id', $tenant)
            ->where('article_id', $articleId)
            ->where('code', $old)
            ->whereIn('web_order_id', WebOrder::query()->select('id')->unfinished())
            ->update(['code' => $new]);

        // A packaging line has the cart code OLD@PACKAGING; the part before the @ is the article code.
        $packaged = DB::table('web_order_lines')
            ->where('tenant_id', $tenant)
            ->where('article_id', $articleId)
            ->where('code', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $old).'@%')
            ->whereIn('web_order_id', WebOrder::query()->select('id')->unfinished())
            ->get(['id', 'code']);
        foreach ($packaged as $line) {
            if (is_string($line->code)) {
                DB::table('web_order_lines')->where('tenant_id', $tenant)->where('id', $line->id)->update(['code' => $new.substr($line->code, strlen($old))]);
                $count++;
            }
        }
        // The base code of an order line is the article code without the packaging part.
        DB::table('web_order_lines')
            ->where('tenant_id', $tenant)
            ->where('article_id', $articleId)
            ->where('base_code', $old)
            ->whereIn('web_order_id', WebOrder::query()->select('id')->unfinished())
            ->update(['base_code' => $new]);

        return $count;
    }
}
