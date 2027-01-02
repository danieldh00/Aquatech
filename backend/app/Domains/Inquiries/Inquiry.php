<?php

namespace App\Domains\Inquiries;

use App\Domains\Inquiries\Lessons\InquiryLesson;
use App\Domains\Klanten\Customer;
use App\Domains\Website\Statistics\Source;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An aanvraag (ADR 0191): what a visitor asked through the contact form of a site. `note` is internal and never goes to
 * the visitor. The e-mail address is what the visitor typed; nobody checked that it is theirs.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $site
 * @property int $sequence
 * @property string $kind
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string $reference
 * @property string $address
 * @property string|null $site_key the key of the site that passed it on; null for the form of the webshop
 * @property string|null $source where the visitor of the website came from (App\Domains\Website\Statistics\Source)
 * @property string|null $campaign of the advertisement, with source `ad`
 * @property string $message
 * @property string $status
 * @property string|null $customer_id
 * @property string|null $assigned_to
 * @property string $note
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Customer|null $customer
 * @property-read User|null $assignee
 * @property-read InquiryPhoto|null $photo
 * @property-read Collection<int, InquiryMessage> $messages
 * @property string|null $lesson_id
 * @property-read InquiryLesson|null $lesson
 * @property-read bool|null $photo_exists Only after withExists('photo')
 */
final class Inquiry extends Model
{
    use BelongsToTenant, HasUuids;

    public const string SHOP = 'aquatechshop';

    public const string SERVICE = 'aquatechservice';

    /** @var array<string, array{label: string, prefix: string, mailbox: string}> The sites an aanvraag comes from; the prefix starts its number. */
    public const array SITES = [
        self::SHOP => ['label' => 'Aquatechshop', 'prefix' => 'SH-', 'mailbox' => 'aanvraag@aquatechshop.nl'],
        self::SERVICE => ['label' => 'Aquatechservice', 'prefix' => 'AS-', 'mailbox' => 'aanvraag@aquatechservice.nl'],
    ];

    /** @var array<string, string> What it is about; a visitor of the shop picks one. */
    public const array SUBJECTS = [
        'bestelling' => 'Vraag over een bestelling',
        'product' => 'Vraag over een product',
        'advies' => 'Advies voor een project',
        'retour' => 'Retour of klacht',
        'anders' => 'Iets anders',
    ];

    /** What came in as a mail instead of a form (ADR 0193): the whole conversation then is in `messages`. */
    public const string MAIL = 'mail';

    /** @var array<string, string> Also the kinds of the forms of other sites. */
    public const array KINDS = self::SUBJECTS + ['aanvraag' => 'Aanvraag of vraag', 'zakelijk' => 'Zakelijk account', self::MAIL => 'E-mail'];

    /** The name of an aanvraag by mail without a sender's name; never the address, which not every role may see. */
    public const string UNKNOWN_SENDER = 'Onbekende afzender';

    public const string NEW = 'nieuw';

    public const string CLOSED = 'afgehandeld';

    /** @var array<string, string> */
    public const array STATUSES = [
        self::NEW => 'Nieuw', 'in_behandeling' => 'In behandeling', 'wacht_op_klant' => 'Wacht op klant', self::CLOSED => 'Afgehandeld',
    ];

    /** @var list<string> Statuses in which the visitor waits for us: the number in the menu. */
    public const array TO_ANSWER = [self::NEW, 'in_behandeling'];

    /** @var list<string> */
    protected $fillable = [];

    public function number(): string
    {
        return (self::SITES[$this->site]['prefix'] ?? '').$this->sequence;
    }

    /** Where the visitor came from, for staff; '' when that is not known. */
    public function origin(): string
    {
        $source = Source::tryFrom($this->source ?? '')?->label() ?? '';

        return $this->campaign === null ? $source : "{$source}, campagne {$this->campaign}";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sequence' => 'integer', 'closed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasOne<InquiryPhoto, $this> */
    public function photo(): HasOne
    {
        return $this->hasOne(InquiryPhoto::class);
    }

    /** @return BelongsTo<InquiryLesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(InquiryLesson::class, 'lesson_id');
    }

    /** @return HasMany<InquiryMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(InquiryMessage::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
