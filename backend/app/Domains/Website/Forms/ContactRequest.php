<?php

namespace App\Domains\Website\Forms;

use App\Domains\Inquiries\VisitorText;
use App\Domains\Website\Statistics\Source;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

/** The fields of the contact and the quote form of the website. Its pages have no session, so a wrong field is answered here. */
final class ContactRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->isFromProgram() ? [] : [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc,filter', 'max:254'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'postcode' => ['nullable', 'string', 'max:10'],
            'house_number' => ['nullable', 'string', 'max:10'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,heic,heif', 'max:10240'],
            'message' => ['required', 'string', 'max:10000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'first_name' => 'voornaam',
            'last_name' => 'achternaam',
            'phone' => 'telefoon',
            'address' => 'adres',
            'house_number' => 'huisnummer',
            'suffix' => 'toevoeging',
            'photo' => 'foto',
            'message' => 'uw bericht',
        ];
    }

    /** Nobody sees this field, so only a program fills it in. */
    public function isFromProgram(): bool
    {
        return $this->typed('my_name') !== '';
    }

    /**
     * What goes in the aanvraag.
     *
     * @return array{kind: string, name: string, email: string, phone: string, address: string, reference: string, message: string, source: ?string, campaign: ?string}
     */
    public function inquiry(AddressHelp $addresses): array
    {
        $source = Source::fromRequest($this);

        return [
            'kind' => 'aanvraag',
            'name' => VisitorText::line($this->typed('first_name').' '.$this->typed('last_name'), 120),
            'email' => mb_strtolower($this->typed('email')),
            'phone' => VisitorText::line($this->typed('phone'), 40),
            'address' => VisitorText::line($this->address($addresses), 255),
            'reference' => '',
            'message' => VisitorText::text($this->typed('message')),
            'source' => $source?->value,
            'campaign' => $source === Source::Ad ? $this->campaign() : null,
        ];
    }

    public function photo(): ?UploadedFile
    {
        $photo = $this->file('photo');

        return $photo instanceof UploadedFile ? $photo : null;
    }

    /** @param  array<string, list<string>>  $errors */
    public function refuse(array $errors, int $status): JsonResponse|Response
    {
        // Without JavaScript the visitor must hear that the form did not arrive. With the back button the form is still filled in.
        return $this->expectsJson()
            ? response()->json(['errors' => $errors], $status)
            : response('Uw bericht is niet verstuurd. '.implode(' ', array_merge(...array_values($errors))), $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    protected function failedValidation(Validator $validator): never
    {
        /** @var array<string, list<string>> $errors */
        $errors = $validator->errors()->toArray();

        throw new HttpResponseException($this->refuse($errors, 422));
    }

    private function typed(string $name): string
    {
        return $this->string($name)->toString();
    }

    /** What the visitor typed as an address, or else the one of the postcode. Never a reason to refuse the form. */
    private function address(AddressHelp $addresses): string
    {
        if ($this->filled('address')) {
            return $this->typed('address');
        }
        $typed = array_map($this->typed(...), ['postcode', 'house_number', 'suffix']);
        $found = $typed[0] !== '' && $typed[1] !== '' ? $addresses->find(...$typed)['address'] : null;

        return $found ?? implode(' ', array_filter($typed, static fn (string $part): bool => $part !== ''));
    }

    /** From the address of the advertisement. Never a reason to refuse the form. */
    private function campaign(): ?string
    {
        $campaign = trim($this->typed('campaign'));

        return preg_match('/^[\pL\pN _.,:+|()-]{1,100}$/Du', $campaign) === 1 ? $campaign : null;
    }
}
