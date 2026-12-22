<?php

namespace App\Domains\CustomerNotes;

use App\Domains\Klanten\Customer;
use App\Domains\Push\Push;
use App\Domains\Push\PushMessage;
use App\Domains\Push\PushTopic;
use App\Domains\Settings\Settings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Customer notes from the mobile app (Melding: TAK-0343): a colleague records what was said or agreed at a customer,
 * optionally for the colleague who handles it (who gets a push notification), and the handler marks it done. The
 * customer card (pc and app) shows the notes of one customer; Klanten > Notities is the inbox of all of them.
 */
final class CustomerNotes
{
    /** At most this many notes per customer on the card, newest first. */
    public const int CARD_LIMIT = 100;

    /** At most this many notes in the inbox. */
    public const int INBOX_LIMIT = 200;

    public const array FILTERS = ['mine', 'open', 'handled'];

    public function __construct(private readonly Push $push, private readonly Settings $settings) {}

    /**
     * Records a note and tells the colleague it is for.
     *
     * @throws ValidationException when the colleague cannot handle customer notes
     */
    public function add(User $author, Customer $customer, string $kind, string $body, ?string $forUserId): CustomerNote
    {
        $recipient = null;
        if ($forUserId !== null) {
            $recipient = User::query()->with('role')->whereKey($forUserId)->first();
            if (! $recipient instanceof User || ! self::mayHandle($recipient)) {
                throw ValidationException::withMessages(['for_user_id' => 'Deze collega kan geen klantnotities ontvangen.']);
            }
        }
        $note = new CustomerNote;
        $note->customer_id = $customer->id;
        $note->author_id = $author->id;
        $note->kind = $kind;
        $note->body = trim($body);
        $note->for_user_id = $recipient?->id;
        $note->status = CustomerNote::NEW;
        $note->save();

        if ($recipient instanceof User && $recipient->id !== $author->id) {
            $this->push->notify([$recipient->id], new PushMessage(
                PushTopic::CustomerNotes,
                'Klantnotitie: '.self::customerName($customer),
                // Only who and what kind: the text itself stays out of the push service and off a locked screen.
                $author->name.' heeft een notitie ('.mb_strtolower(CustomerNote::KINDS[$kind] ?? $kind).') voor je gemaakt.',
                '/klanten/'.$customer->id,
                'klantnotitie-'.$note->id,
            ));
        }

        return $note->load(['customer', 'author', 'forUser', 'handledBy']);
    }

    /**
     * The notes of one customer, open ones first, then newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function forCustomer(Customer $customer): array
    {
        $notes = CustomerNote::query()->with(['customer', 'author', 'forUser', 'handledBy'])->where('customer_id', $customer->id)
            ->orderByRaw("status = 'nieuw' DESC")->orderByDesc('created_at')->orderByDesc('id')->limit(self::CARD_LIMIT)->get();

        return array_values($notes->map(fn (CustomerNote $note): array => self::describe($note))->all());
    }

    /**
     * The inbox: `mine` = open and for this user, `open` = all open, `handled` = the last handled ones.
     *
     * @return list<array<string, mixed>>
     */
    public function inbox(User $user, string $filter): array
    {
        $query = CustomerNote::query()->with(['customer', 'author', 'forUser', 'handledBy']);
        if ($filter === 'handled') {
            $query->where('status', CustomerNote::HANDLED)->orderByDesc('handled_at');
        } else {
            $query->where('status', CustomerNote::NEW)->orderByDesc('created_at');
            if ($filter === 'mine') {
                $query->where('for_user_id', $user->id);
            }
        }
        $notes = $query->orderByDesc('id')->limit(self::INBOX_LIMIT)->get();

        return array_values($notes->map(fn (CustomerNote $note): array => self::describe($note))->all());
    }

    /**
     * What the menu counter and the filters show: open notes for this user and all open notes.
     *
     * @return array{mine: int, open: int}
     */
    public function counts(User $user): array
    {
        return ['mine' => self::mine($user), 'open' => CustomerNote::query()->where('status', CustomerNote::NEW)->count()];
    }

    /** The open notes for this user: the badge in the menu (one count query). */
    public static function mine(User $user): int
    {
        return CustomerNote::query()->where('status', CustomerNote::NEW)->where('for_user_id', $user->id)->count();
    }

    /** Marks a note handled (a note that is handled already stays as it was). */
    public function handle(CustomerNote $note, User $user): CustomerNote
    {
        if ($note->status !== CustomerNote::HANDLED) {
            $note->status = CustomerNote::HANDLED;
            $note->handled_at = CarbonImmutable::now();
            $note->handled_by_id = $user->id;
            $note->save();
        }

        return $note->load(['customer', 'author', 'forUser', 'handledBy']);
    }

    /**
     * The colleagues a note can be for, and the one the form selects first (setting `customerNoteDefaultUser`).
     *
     * @return array{users: list<array{id: string, name: string}>, default_id: string|null}
     */
    public function colleagues(): array
    {
        $users = [];
        foreach (User::query()->with('role')->whereNull('disabled_at')->whereNotNull('role_id')->orderBy('name')->get(['id', 'name', 'role_id', 'right_changes', 'disabled_at']) as $user) {
            if (self::mayHandle($user)) {
                $users[] = ['id' => $user->id, 'name' => $user->name];
            }
        }
        $default = $this->settings->string('customerNoteDefaultUser');

        return ['users' => $users, 'default_id' => in_array($default, array_column($users, 'id'), true) ? $default : null];
    }

    /** @return array<string, mixed> */
    public static function describe(CustomerNote $note): array
    {
        return [
            'id' => $note->id,
            'customer_id' => $note->customer_id,
            'customer_name' => self::customerName($note->customer),
            'kind' => $note->kind,
            'kind_label' => CustomerNote::KINDS[$note->kind] ?? $note->kind,
            'body' => $note->body,
            'author_name' => $note->author?->name,
            'for_user_id' => $note->for_user_id,
            'for_name' => $note->forUser?->name,
            'status' => $note->status,
            'status_label' => $note->status === CustomerNote::HANDLED ? 'Afgehandeld' : 'Nieuw',
            'created_at' => $note->created_at?->toIso8601String(),
            'handled_at' => $note->handled_at?->toIso8601String(),
            'handled_by_name' => $note->handledBy?->name,
        ];
    }

    /** A colleague a note can be for: active, handles notes (`klanten.bewerken`) and gets the push of the topic (`mobiel.klanten`). */
    private static function mayHandle(User $user): bool
    {
        return ! $user->isDisabled() && $user->hasRight('klanten.bewerken') && $user->hasRight('mobiel.klanten');
    }

    private static function customerName(Customer $customer): string
    {
        $company = $customer->company_name;

        return $company !== null && $company !== '' ? $company : $customer->name;
    }
}
