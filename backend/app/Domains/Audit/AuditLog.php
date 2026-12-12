<?php

namespace App\Domains\Audit;

use Illuminate\Support\Str;

/**
 * The only way other domains write to the audit log.
 */
final class AuditLog
{
    /**
     * @param  array<string, scalar|null>  $context  never secrets, passwords or codes
     */
    public function record(string $event, ?string $userId = null, array $context = []): void
    {
        // Resolved per call: the subscriber holding this service lives longer than one request.
        $request = request();
        $userAgent = $request->userAgent();

        AuditEntry::query()->create([
            'event' => $event,
            'user_id' => $userId,
            'ip_address' => $request->ip(),
            'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 509),
            'context' => $context === [] ? null : $context,
            'occurred_at' => now(),
        ]);
    }
}
