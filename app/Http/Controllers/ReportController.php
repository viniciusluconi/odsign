<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\NeedsAccount;
use App\Models\Envelope;
use App\Services\Reports\EnvelopeReport;
use App\Support\EnvelopeCsv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller implements HasMiddleware
{
    use NeedsAccount;

    public function __invoke(Request $request): Response
    {
        return Inertia::render('Reports/Index', EnvelopeReport::build($request->user(), EnvelopeReport::days($request->input('days'))));
    }

    /**
     * Exportar CSV dos Relatórios: exatamente os envelopes contados na tela (o mesmo período, pela data de criação, e o
     * mesmo recorte: o administrador vê a conta, os demais só o que enviaram), no formato da lista de envelopes.
     */
    public function export(Request $request): StreamedResponse
    {
        [$days, $q] = $this->period($request);

        return EnvelopeCsv::download($q->with(['recipients', 'sender'])->latest()->limit(5000)->get(), "relatorio-{$days}-dias");
    }

    /**
     * Período do relatório (7, 30, 90 ou 365 dias; 30 por padrão) e os envelopes dele.
     *
     * @return array{0: int, 1: Builder<Envelope>}
     */
    protected function period(Request $request): array
    {
        $days = EnvelopeReport::days($request->input('days'));

        return [$days, EnvelopeReport::query($request->user(), $days)];
    }
}
