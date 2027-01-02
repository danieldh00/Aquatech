<?php

namespace App\Domains\Push;

use App\Domains\Purchasing\PurchasingAttention;
use App\Domains\Settings\Settings;

/**
 * "Aandacht nodig" of purchasing by push (Melding: TAK-0146): every few minutes the list of the start screen is
 * compared with the items already announced (setting `pushAttentionSeen`); a new item goes to everybody with the
 * rights `pwa` and `pwa.inkoop`. An item that leaves the list and comes back is announced again. The very first run
 * only remembers the list, so switching on never floods the phones with what was already there.
 */
final class AttentionPush
{
    /** At most this many notifications per round, so a burst stays readable. */
    private const int MAX_PER_ROUND = 5;

    public function __construct(
        private readonly PurchasingAttention $attention,
        private readonly Push $push,
        private readonly Settings $settings,
    ) {}

    /** @return int notifications put in the queue (per item, not per phone) */
    public function run(): int
    {
        if (! $this->push->topicOn(PushTopic::Attention)) {
            // Forget the list: switching on later starts with a fresh first round that only remembers.
            if ($this->settings->isStored('pushAttentionSeen')) {
                $this->settings->forget('pushAttentionSeen');
            }

            return 0;
        }
        $items = $this->attention->attention();
        $current = [];
        foreach ($items as $item) {
            $current[self::keyOf($item)] = $item;
        }
        $stored = $this->settings->get('pushAttentionSeen');
        $seen = is_array($stored) && is_array($stored['keys'] ?? null) ? array_values(array_filter($stored['keys'], 'is_string')) : null;
        if ($seen === null) {
            $this->settings->set('pushAttentionSeen', ['keys' => array_keys($current)]);

            return 0;
        }
        $new = array_slice(array_diff_key($current, array_flip($seen)), 0, self::MAX_PER_ROUND, true);
        // Remember only what is still current and what goes out now: items over the limit follow next round.
        $stillCurrent = array_values(array_intersect($seen, array_keys($current)));
        $this->settings->set('pushAttentionSeen', ['keys' => array_values(array_unique([...$stillCurrent, ...array_keys($new)]))]);
        if ($new === []) {
            return 0;
        }
        $recipients = $this->push->usersWithRights(['mobiel.app', ...PushTopic::Attention->rights()]);
        foreach ($new as $key => $item) {
            $this->push->notify($recipients, new PushMessage(
                PushTopic::Attention,
                $item['title'],
                $item['meta'],
                $item['order_id'] !== null ? '/inkooporders/'.$item['order_id'] : '/',
                'aandacht-'.$key,
            ));
        }

        return count($new);
    }

    /**
     * The same item keeps its key while its title changes (the free time counts down every day). The letter in front
     * keeps it a string array key: a key of digits only would become an int and drop out of the stored list.
     *
     * @param  array{kind: string, order_id: string|null, shipment_id: string|null}  $item
     */
    private static function keyOf(array $item): string
    {
        return 'a'.substr(hash('sha256', $item['kind'].'|'.($item['order_id'] ?? '').'|'.($item['shipment_id'] ?? '')), 0, 23);
    }
}
