<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Adres\AddressLookup;
use App\Domains\Adres\AddressUnavailable;
use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\CustomerRules;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use Illuminate\Support\Facades\Validator;

/**
 * maak_klant: a new private customer without sign-in, with the address from the BAG via postcode and house number.
 * Business customers are made by an employee in the app (they get business prices).
 */
final class CreateCustomerTool implements McpTool
{
    public function __construct(
        private readonly McpLookups $lookups,
        private readonly AddressLookup $addresses,
        private readonly CustomerRules $rules,
        private readonly AuditLog $audit,
    ) {}

    public function name(): string
    {
        return 'maak_klant';
    }

    public function scopes(): array
    {
        return ['klanten.aanmaken'];
    }

    public function rights(): array
    {
        return ['klanten.bewerken'];
    }

    public function kind(): string
    {
        return 'schrijft';
    }

    public function definition(): array
    {
        return [
            'title' => 'Klant aanmaken',
            'description' => 'Maakt een nieuwe particuliere klant (zonder inlog). Zoek eerst met zoek_klant of de klant al bestaat. Het adres komt uit de BAG via postcode en huisnummer; zakelijke klanten maakt de medewerker zelf in AquaTech.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'naam' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 80, 'description' => 'Voor- en achternaam.'],
                    'email' => ['type' => 'string', 'maxLength' => 200],
                    'telefoon' => ['type' => 'string', 'maxLength' => 25],
                    'postcode' => ['type' => 'string', 'maxLength' => 10, 'description' => 'Nederlandse postcode, bijv. 8071 AB.'],
                    'huisnummer' => ['type' => 'string', 'maxLength' => 10],
                    'toevoeging' => ['type' => 'string', 'maxLength' => 6],
                    'ookAlsNaamBestaat' => ['type' => 'boolean', 'description' => 'Alleen true als zoek_klant een andere klant met dezelfde naam vond en dit echt een nieuwe klant is.'],
                ],
                'required' => ['naam'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        $name = (string) preg_replace('/\s+/u', ' ', ToolInput::text($arguments['naam'] ?? null, 80));
        if ($name === '') {
            return ToolResult::error('Geef de naam van de klant.');
        }
        // The limit comes before the address lookup (an outside service) and the search for the same name.
        if (! ToolLimits::allow('klant', $call)) {
            return ToolResult::error('Te veel nieuwe klanten dit uur via de AI-koppeling. Probeer het later opnieuw.');
        }
        $sameName = array_values(array_filter($this->lookups->searchCustomers($name, 20, $call->user), static fn (Customer $customer): bool => ToolInput::fold($customer->name) === ToolInput::fold($name)));
        if ($sameName !== [] && ($arguments['ookAlsNaamBestaat'] ?? false) !== true) {
            return ToolResult::error('Er is al een klant met deze naam. Gebruik die (id), of zet ookAlsNaamBestaat op true als het echt een andere klant is.', [
                'bestaand' => array_map(static fn (Customer $customer): array => [
                    'id' => $customer->id, 'naam' => $customer->name, 'adres' => FindCustomerTool::address($customer->address), 'email' => $customer->email ?? '',
                ], $sameName),
            ]);
        }

        $email = CustomerRules::normalized('email', ToolInput::text($arguments['email'] ?? null, 200));
        $phone = ToolInput::text($arguments['telefoon'] ?? null, 25);
        $validator = Validator::make(
            ['name' => $name, 'email' => $email === '' ? null : $email, 'phone' => $phone === '' ? null : $phone],
            array_intersect_key($this->rules->for(null), array_flip(['name', 'email', 'phone'])),
            $this->rules->messages(),
        );
        if ($validator->fails()) {
            return ToolResult::error((string) $validator->errors()->first());
        }

        $address = null;
        $postcode = strtoupper((string) preg_replace('/\s+/', '', ToolInput::text($arguments['postcode'] ?? null, 10)));
        $houseNumber = ToolInput::text($arguments['huisnummer'] ?? null, 10);
        if ($postcode !== '' || $houseNumber !== '') {
            if (preg_match('/^\d{4}[A-Z]{2}$/', $postcode) !== 1 || preg_match('/^\d{1,5}$/', $houseNumber) !== 1) {
                return ToolResult::error('Ongeldige postcode of huisnummer.');
            }
            try {
                $found = $this->addresses->find($postcode, $houseNumber, ToolInput::text($arguments['toevoeging'] ?? null, 6));
            } catch (AddressUnavailable) {
                return ToolResult::error('Het adres kon nu niet worden opgezocht (BAG onbereikbaar). Maak de klant zonder adres of probeer het later opnieuw.');
            }
            if ($found === null) {
                return ToolResult::error('Dit adres bestaat niet volgens de BAG, of er hoort een toevoeging bij (bijv. A of 2). Controleer postcode, huisnummer en toevoeging.');
            }
            $address = $found->text();
        }

        $customer = new Customer;
        $customer->forceFill([
            'name' => $name, 'email' => $email === '' ? null : $email, 'phone' => $phone === '' ? null : $phone, 'address' => $address,
            'customer_group' => Customer::PRIVATE, 'document_language' => 'nl',
        ])->save();
        $this->audit->record('klanten.customer_created', $call->user->id, ['target' => $customer->id, 'group' => Customer::PRIVATE, 'via' => 'ai-koppeling']);

        return ToolResult::ok([
            'id' => $customer->id, 'naam' => $customer->name, 'adres' => FindCustomerTool::address($address), 'email' => $customer->email ?? '', 'telefoon' => $customer->phone ?? '',
        ]);
    }
}
