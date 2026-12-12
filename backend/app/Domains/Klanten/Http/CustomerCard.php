<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\Debtor;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The answer of the customer card routes: the customer, its debtor (only with the right `facturen`) and whether the
 * visitor may change the administrator-only parts.
 */
final class CustomerCard
{
    /**
     * @return array{customer: array<string, mixed>, debtor: array{id: string, number: int}|null, may_manage: bool}
     */
    public static function of(Request $request, Customer $customer): array
    {
        $user = $request->user();
        $debtor = null;
        if ($user instanceof User && $user->hasRight('facturen')) {
            $row = Debtor::query()->select(['id', 'number'])->where('customer_id', $customer->id)->first();
            $debtor = $row === null ? null : ['id' => $row->id, 'number' => $row->number];
        }

        return [
            'customer' => CustomerData::from($customer),
            'debtor' => $debtor,
            'may_manage' => AdminOnly::may($request),
        ];
    }
}
