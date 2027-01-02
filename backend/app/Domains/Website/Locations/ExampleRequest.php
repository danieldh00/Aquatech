<?php

namespace App\Domains\Website\Locations;

use App\Domains\Website\Models\Page;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The location page to copy, and the place name in it that gets another one. */
abstract class ExampleRequest extends FormRequest
{
    private ?Page $example = null;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['example' => ['required', 'uuid'], 'place' => ['required', 'string', 'max:60']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['example' => 'voorbeeldpagina', 'place' => 'te vervangen plaatsnaam', 'places' => 'nieuwe plaatsnamen', 'new' => 'plaatsnaam'];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['example', 'place'])) {
                return;
            }
            $this->example = LocationCopies::examples()->whereKey($this->string('example')->toString())->first();
            $old = $this->givenPlace();
            if ($this->example === null) {
                $validator->errors()->add('example', 'Deze voorbeeldpagina bestaat niet meer.');
            } elseif (preg_match(LocationCopies::PLACE, $old) !== 1 || PlaceSwap::key($old) === '') {
                $validator->errors()->add('place', 'Dit is geen plaatsnaam.');
            } elseif ((new PlaceSwap($old, 'x'))->name($this->example->name) === null) {
                $validator->errors()->add('place', 'Deze plaatsnaam staat niet in het webadres van de voorbeeldpagina.');
            }
        }];
    }

    public function example(): Page
    {
        return $this->example ?? abort(422);
    }

    /** The place name as the example writes it. */
    public function oldPlace(): string
    {
        $example = $this->example();

        return PlaceSwap::asWritten($this->givenPlace(), "{$example->title} {$example->title2} {$example->meta_title}");
    }

    private function givenPlace(): string
    {
        return LocationCopies::place($this->string('place')->toString());
    }
}
