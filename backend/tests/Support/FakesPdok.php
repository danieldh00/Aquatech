<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A fake PDOK Locatieserver for tests: a small BAG with a few addresses, so no test ever calls the real service.
 * Addresses: 8071 AB 1 Hoofdstraat Nunspeet; 8071 AB 12 has 12A and 12B only (an addition is needed);
 * 3811 AB 5 Amersfoortseweg Amersfoort; 6000 AA 9 does not exist.
 */
trait FakesPdok
{
    /** Set to true to let the fake PDOK answer with an error. */
    protected bool $pdokDown = false;

    protected function fakePdok(): void
    {
        $bag = [
            '8071AB|1' => [['straatnaam' => 'Hoofdstraat', 'huisnummer' => 1, 'huisletter' => '', 'huisnummertoevoeging' => '', 'postcode' => '8071AB', 'woonplaatsnaam' => 'Nunspeet']],
            '8071AB|12' => [
                ['straatnaam' => 'Hoofdstraat', 'huisnummer' => 12, 'huisletter' => 'A', 'huisnummertoevoeging' => '', 'postcode' => '8071AB', 'woonplaatsnaam' => 'Nunspeet'],
                ['straatnaam' => 'Hoofdstraat', 'huisnummer' => 12, 'huisletter' => 'B', 'huisnummertoevoeging' => '', 'postcode' => '8071AB', 'woonplaatsnaam' => 'Nunspeet'],
            ],
            '3811AB|5' => [['straatnaam' => 'Amersfoortseweg', 'huisnummer' => 5, 'huisletter' => '', 'huisnummertoevoeging' => '', 'postcode' => '3811AB', 'woonplaatsnaam' => 'Amersfoort']],
        ];

        Http::fake(['api.pdok.nl/*' => function (Request $request) use ($bag) {
            if ($this->pdokDown) {
                return Http::response('', 500);
            }
            preg_match('/postcode%3A(\w+)/', $request->url(), $postcode);
            preg_match('/huisnummer%3A(\d+)/', $request->url(), $number);

            return Http::response(['response' => ['docs' => $bag[($postcode[1] ?? '').'|'.($number[1] ?? '')] ?? []]]);
        }]);
    }
}
