<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Partner;
use App\Services\Marketing\PartnerCommissions;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\TaxId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Superadmin › Planos › Parceiros (mesma permissão de Planos e Cupons): os parceiros que indicam clientes, com o link,
 * o cupom ligado, o percentual de comissão e o relatório do mês (PartnerCommissions), com CSV. Excluir vai para a
 * lixeira, com Desfazer; as contas seguem ligadas ao parceiro.
 */
class PartnerController extends Controller
{
    public function index(Request $request, PartnerCommissions $commissions): Response
    {
        $month = $this->month($request);
        $report = collect($commissions->month($month))->keyBy('partner_id');

        return Inertia::render('Superadmin/Partners/Index', [
            'month' => $month,
            'months' => collect(range(0, 11))->map(fn ($i) => now()->timezone(Dates::tz())->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m'))->values(),
            'partners' => Partner::with('coupon')->orderBy('name')->get()->map(fn (Partner $p) => [
                'id' => $p->id, 'name' => $p->name, 'document' => $p->document, 'email' => $p->email, 'phone' => $p->phone, 'code' => $p->code,
                'coupon_id' => $p->coupon_id, 'coupon' => $p->coupon?->code, 'commission_pct' => (float) $p->commission_pct, 'status' => $p->status,
                'notes' => $p->notes, 'link' => $p->link(), 'report' => $report[$p->id] ?? null,
            ]),
            'coupons' => Coupon::orderBy('code')->get(['id', 'code', 'discount_pct'])->map(fn (Coupon $c) => ['value' => $c->id, 'label' => "{$c->code} ({$c->discount_pct}%)"]),
            'totals' => ['revenue' => round($report->sum('revenue'), 2), 'commission' => round($report->sum('commission'), 2), 'accounts' => $report->sum('accounts')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Partner::create($this->validated($request));

        return back()->with('success', 'Parceiro cadastrado.');
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        $partner->update($this->validated($request, $partner));

        return back()->with('success', 'Parceiro atualizado.');
    }

    public function destroy(Partner $partner): RedirectResponse
    {
        $partner->delete();

        return back()->with('success', 'Parceiro excluído.')->with('undo', ['url' => route('superadmin.partners.restore', $partner->id), 'label' => 'Desfazer']);
    }

    public function restore(int $partner): RedirectResponse
    {
        Partner::onlyTrashed()->findOrFail($partner)->restore();

        return back()->with('success', 'Parceiro restaurado.');
    }

    /** CSV da comissão do mês (pagamento manual). */
    public function export(Request $request, PartnerCommissions $commissions): StreamedResponse
    {
        $month = $this->month($request);
        $rows = $commissions->month($month);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Parceiro', 'Código', 'Comissão (%)', 'Contas indicadas', 'Contas que pagaram', 'Pagamentos', 'Receita (R$)', 'Comissão (R$)'], ';');
            foreach ($rows as $r) {
                fputcsv($out, [$r['name'], $r['code'], number_format($r['pct'], 2, ',', ''), $r['accounts'], $r['paying'], $r['payments'], number_format($r['revenue'], 2, ',', ''), number_format($r['commission'], 2, ',', '')], ';');
            }
            fclose($out);
        }, "comissao-parceiros-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function month(Request $request): string
    {
        $month = (string) $request->query('mes', '');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : now()->timezone(Dates::tz())->format('Y-m');
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?Partner $partner = null): array
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'document' => ['nullable', 'string', 'max:20', function ($a, $v, $fail) {
                if ($v !== null && $v !== '' && ! TaxId::valid((string) $v)) {
                    $fail('Informe um CPF ou CNPJ válido.');
                }
            }],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30', Phone::rule()],
            'code' => ['required', 'regex:'.Coupon::CODE_PATTERN, Rule::unique('partners', 'code')->ignore($partner?->id)],
            'coupon_id' => ['nullable', 'integer', Rule::exists('coupons', 'id')->whereNull('deleted_at')],
            'commission_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'status' => ['required', Rule::in(array_keys(Partner::STATUSES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['code.regex' => 'Use de 3 a 30 letras, números, _ ou -, como nos cupons.'], ['name' => 'nome', 'document' => 'CPF ou CNPJ', 'code' => 'código', 'coupon_id' => 'cupom', 'commission_pct' => 'comissão', 'notes' => 'observações']);
        $data['document'] = ($doc = TaxId::normalize($data['document'] ?? null)) !== '' ? $doc : null;
        $data['phone'] = Phone::normalize($data['phone'] ?? null);

        return $data;
    }
}
