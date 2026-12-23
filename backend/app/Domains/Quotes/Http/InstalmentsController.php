<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Instalments\InstalmentInvoicer;
use App\Domains\Quotes\Instalments\InstalmentPlans;
use App\Domains\Quotes\Instalments\QuoteInstalment;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The payment moments of a quote (ADR 0176), also for its sales order and work order. After the acceptance they change
 * here; before it they are saved with the quote. Asking one makes a draft invoice; mailing it stays a step of its own.
 */
final class InstalmentsController
{
    public function show(Request $request, Quote $quote, InstalmentPlans $plans): JsonResponse
    {
        QuoteAccess::check($request, $quote);

        return new JsonResponse(['data' => $plans->view($quote)]);
    }

    public function update(InstalmentsRequest $request, Quote $quote, InstalmentPlans $plans, QuoteBook $book, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $plans->change($quote, $request->schedule(), $request->string('method')->value(), $request->rows());
        $audit->record('offerte_betaalmomenten_gewijzigd', $user->id, ['quote' => $quote->id, 'number' => $quote->number]);

        return new JsonResponse(['data' => $plans->view($book->fresh($quote->id))]);
    }

    public function invoice(Request $request, Quote $quote, string $instalment, InstalmentInvoicer $invoicer): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $row = QuoteInstalment::query()->select(QuoteInstalment::COLUMNS)->where('quote_id', $quote->id)->whereKey($instalment)->first() ?? throw new NotFoundHttpException;

        return new JsonResponse(['invoice_id' => $invoicer->prepare($quote, $row, $user)['invoice_id']], 201);
    }
}
