<?php

namespace App\Domains\Mail;

/**
 * Accepted shapes of the Microsoft Graph settings, as in the old app (hub/backend/src/platform/mail-graph.js).
 */
final class MailPatterns
{
    public const string GUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** A GUID or a domain name of the Entra tenant. */
    public const string TENANT = '/^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+)$/i';

    /** A plain mailbox address (no display name). */
    public const string ADDRESS = '/^[^\s@<>"]+@[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/i';
}
