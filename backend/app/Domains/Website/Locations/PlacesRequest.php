<?php

namespace App\Domains\Website\Locations;

use Illuminate\Validation\Validator;

/** The example, and the places that get a page: one on a line. */
final class PlacesRequest extends ExampleRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'places' => ['required', 'string', 'max:20000']];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($validator->errors()->has('places')) {
                return;
            }
            $count = count($this->places());
            $error = match (true) {
                $count === 0 => 'Vul minstens één plaatsnaam in.',
                $count > LocationCopies::MAX_PLACES => 'Vul hoogstens '.LocationCopies::MAX_PLACES.' plaatsnamen tegelijk in.',
                $validator->errors()->isEmpty() && LocationCopies::isTooMuch($this->example(), $count) => 'De voorbeeldpagina is te groot voor zoveel kopieën tegelijk. Vul minder plaatsnamen in.',
                default => null,
            };
            if ($error !== null) {
                $validator->errors()->add('places', $error);
            }
        }];
    }

    /** @return list<string> */
    public function places(): array
    {
        return array_values(array_filter(
            preg_split('/\R/', $this->string('places')->toString()) ?: [],
            static fn (string $line): bool => LocationCopies::place($line) !== '',
        ));
    }
}
