<?php

namespace App\Domains\Webshop\StockAlerts;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Mail\MailAccount;
use App\Domains\Webshop\Orders\ShopAddress;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Mail me when it is back" (voorraadmelding, as the old shop had it): a visitor leaves an e-mail address at an article
 * that is out of stock and gets one mail when it can be ordered again. The row is deleted after the mail, or after half a
 * year; one address keeps at most ten alerts open. A failed mail keeps the row for the next round.
 */
final class StockAlerts
{
    /** Open alerts per e-mail address (against misuse of the form). */
    public const int MAX_PER_EMAIL = 10;

    /** Days after which an alert without a mail lapses. */
    public const int MAX_AGE_DAYS = 180;

    private const int PER_ROUND = 200;

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly StockAvailability $stock,
        private readonly MailAccount $mail,
        private readonly ShopAddress $shop,
    ) {}

    /**
     * @return string `ok`, `unknown_article` (404), `in_stock` (409) or `too_many` (429)
     */
    public function subscribe(string $code, string $email): string
    {
        $article = $this->articles->byCodes([$code])[mb_strtoupper($code)] ?? null;
        if ($article === null || $article['archived'] || $article['is_group']) {
            return 'unknown_article';
        }
        $free = $this->stock->available([$article['id']])[$article['id']] ?? 0;
        if (! $article['stock_managed'] || $free > 0) {
            return 'in_stock';
        }
        $address = Str::lower(trim($email));

        return DB::transaction(function () use ($article, $address): string {
            if (StockAlert::query()->where('article_id', $article['id'])->where('email', $address)->exists()) {
                return 'ok';
            }
            if (StockAlert::query()->where('email', $address)->count() >= self::MAX_PER_EMAIL) {
                return 'too_many';
            }
            $alert = new StockAlert;
            $alert->forceFill(['article_id' => $article['id'], 'email' => $address, 'created_at' => now()])->save();

            return 'ok';
        });
    }

    /**
     * Mails the alerts of articles that can be ordered again and deletes them; wipes the old ones.
     *
     * @return int the number of mails queued
     */
    public function send(): int
    {
        StockAlert::query()->where('created_at', '<', now()->subDays(self::MAX_AGE_DAYS))->delete();
        if ($this->mail->source() === 'none') {
            return 0;
        }
        $alerts = StockAlert::query()->orderBy('created_at')->limit(self::PER_ROUND)->get();
        if ($alerts->isEmpty()) {
            return 0;
        }
        $articleIds = array_values(array_unique(array_map(static fn (StockAlert $alert): string => $alert->article_id, $alerts->all())));
        $free = $this->stock->available($articleIds);
        $known = $this->articles->byIds($articleIds);
        $base = $this->shop->base();
        $sent = 0;
        foreach ($alerts as $alert) {
            $article = $known[$alert->article_id] ?? null;
            if ($article === null || $article['archived']) {
                $alert->delete();

                continue;
            }
            if (($free[$alert->article_id] ?? 0) <= 0) {
                continue;
            }
            try {
                $link = $base === null ? null : $base.'zoeken/?q='.rawurlencode($article['code']);
                Mail::to($alert->email)->queue(new StockAlertMail($article['name'], $article['code'], $link));
                $alert->delete();
                $sent++;
            } catch (Throwable $exception) {
                Log::warning('Webshop stock alert not queued', ['article' => $article['code'], 'error' => $exception::class]);
            }
        }

        return $sent;
    }
}
