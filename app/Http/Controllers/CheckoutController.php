<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\WhatsappMessage;
use App\Services\Billing\AsaasClient;
use App\Services\Billing\BillingService;
use App\Services\Site\PlanCatalog;
use App\Support\Dates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Contratação online. Entrada única vinda do site (botões de odsign.com.br/planos): /contratar/{plano} leva ao
 * cadastro (quem não tem conta) ou a Configurações › Plano e cobrança (quem já entrou). Lá o administrador da conta
 * escolhe o plano (anual por padrão) e é levado à página de pagamento do Asaas; o plano muda quando o pagamento
 * é confirmado (BillingService::checkout / activatePending).
 */
class CheckoutController extends Controller
{
    public const SESSION = 'checkout.plan_id';

    /** O BillingService é resolvido por requisição (a configuração do Asaas pode mudar pelo painel). */
    public function __construct(protected PlanCatalog $catalog) {}

    protected function billing(): BillingService
    {
        return app(BillingService::class);
    }

    /** GET /contratar/{plan}: decide o caminho e guarda a escolha para depois do cadastro. */
    public function start(Request $request, Plan $plan): RedirectResponse
    {
        if (! $plan->active || ! $plan->is_public) {
            return $request->user() ? redirect()->route('settings.plan') : redirect()->away(self::siteUrl('/planos'));
        }
        $user = $request->user();
        if (! $user) {
            // Quem já tem conta e entra pelo login também cai em Plano e cobrança com o plano escolhido.
            $request->session()->put(self::SESSION, $plan->id);
            $request->session()->put('url.intended', route('settings.plan', ['plano' => $plan->id]));

            return redirect()->route('signup', (float) $plan->price > 0 ? ['plano' => $plan->id] : []);
        }
        if (! $user->isAdmin()) {
            return redirect()->route('home')->with('error', 'Só administradores da conta podem contratar ou mudar o plano. Fale com o administrador da sua conta.');
        }

        return redirect()->route('settings.plan', ['plano' => $plan->id]);
    }

    /** GET /configuracoes/plano */
    public function show(Request $request): Response
    {
        $account = $request->user()->account;
        $account->loadMissing('plan');
        $request->session()->forget(self::SESSION);
        $current = $account->subscription;
        $pending = $account->pendingSubscription?->load('plan');
        $month = now()->startOfMonth();
        $selected = Plan::where('active', true)->where('is_public', true)->find((int) $request->query('plano'));

        return Inertia::render('Settings/Plan', [
            'account' => ['name' => $account->name, 'has_document' => (bool) preg_replace('/\D/', '', (string) $account->document)],
            'plan' => $account->plan ? ['id' => $account->plan->id, 'name' => $account->plan->name, 'cycle' => $account->plan->cycle, 'price' => (float) $account->plan->price, 'free' => (float) $account->plan->price <= 0] : null,
            'subscription' => $current && $current->status !== 'canceled' ? [
                'status' => $current->status,
                'status_label' => Subscription::STATUS_LABELS[$current->status] ?? $current->status,
                'value' => $current->effectiveValue(),
                'next_due_date' => $current->next_due_date?->toDateString(),
                'courtesy' => $current->courtesy,
            ] : null,
            'pending' => $pending ? [
                'id' => $pending->id,
                'plan' => $pending->plan?->name,
                'cycle' => $pending->plan?->cycle,
                'value' => (float) $pending->value,
                'created_at' => $pending->created_at?->toIso8601String(),
                'invoice_url' => $this->billing()->firstInvoiceUrl($pending),
            ] : null,
            'usage' => [
                'envelopes' => ['used' => Envelope::withoutGlobalScopes()->where('account_id', $account->id)->where('is_template', false)->whereNotNull('sent_at')->where('sent_at', '>=', $month)->count(), 'limit' => $account->limit('max_envelopes_month')],
                'users' => ['used' => $account->users()->count(), 'limit' => $account->limit('max_users')],
                'whatsapp' => ['used' => WhatsappMessage::countingQuota($account->id)->count(), 'limit' => $account->limit('max_whatsapp_month')],
                'sms' => ['used' => SmsMessage::countingQuota($account->id)->count(), 'limit' => $account->limit('max_sms_month')],
            ],
            'payments' => $account->payments()->latest('due_date')->limit(12)->get()->map(fn ($p) => [
                'id' => $p->id,
                'description' => $p->description,
                'value' => (float) $p->value,
                'due_date' => $p->due_date?->toDateString(),
                'status' => $p->status,
                'status_label' => Payment::STATUS_LABELS[$p->status] ?? $p->status,
                'invoice_url' => in_array($p->status, ['pending', 'overdue'], true) ? $p->invoice_url : null,
            ]),
            'catalog' => $this->catalog->toArray(),
            'selected' => $selected ? ['plan_id' => $selected->id, 'cycle' => $selected->cycle] : null,
            'checkoutAvailable' => AsaasClient::fromConfig()->configured(),
            'supportUrl' => self::supportUrl(),
            'today' => Dates::today(),
        ]);
    }

    /** POST /configuracoes/plano: cria o pedido e leva à página de pagamento. */
    public function store(Request $request): RedirectResponse|HttpResponse
    {
        $account = $request->user()->account;
        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('active', true)->where('is_public', true)],
            'document' => [Rule::requiredIf(! preg_replace('/\D/', '', (string) $account->document)), 'nullable', 'string', 'max:20', function ($attr, $value, $fail) {
                if ($value !== null && $value !== '' && ! self::validDocument((string) $value)) {
                    $fail('Informe um CPF ou CNPJ válido.');
                }
            }],
        ], [], ['plan_id' => 'plano', 'document' => 'CPF ou CNPJ']);
        if (! empty($data['document'])) {
            $account->update(['document' => self::formatDocument($data['document'])]);
        }
        try {
            [$sub, $url] = $this->billing()->checkout($account->fresh(), Plan::findOrFail($data['plan_id']));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Não foi possível gerar a cobrança agora. Tente de novo em alguns minutos.');
        }

        return $url
            ? Inertia::location($url)
            : redirect()->route('settings.plan')->with('success', 'Pedido criado. O link de pagamento aparece aqui em instantes.');
    }

    /** POST /configuracoes/plano/cancelar: desiste do pedido ainda não pago. */
    public function cancel(Request $request): RedirectResponse
    {
        $pending = $request->user()->account->pendingSubscription;
        if ($pending) {
            $this->billing()->cancelPending($pending);
        }

        return redirect()->route('settings.plan')->with('success', 'Pedido cancelado. Seu plano atual continua o mesmo.');
    }

    public static function siteUrl(string $path = '/'): string
    {
        return 'https://'.config('site.domain').$path;
    }

    /** Canal de suporte configurado em Superadmin › Configurações gerais (página ou e-mail). */
    public static function supportUrl(): ?string
    {
        $v = trim((string) Setting::get('mail.support_url', ''));
        if ($v === '') {
            return null;
        }

        return filter_var($v, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$v : $v;
    }

    /** CPF (11) ou CNPJ (14) com dígitos verificadores corretos. */
    public static function validDocument(string $value): bool
    {
        $d = preg_replace('/\D/', '', $value);
        if (! in_array(strlen($d), [11, 14], true) || preg_match('/^(\d)\1+$/', $d)) {
            return false;
        }
        if (strlen($d) === 11) {
            for ($t = 9; $t < 11; $t++) {
                $sum = 0;
                for ($i = 0; $i < $t; $i++) {
                    $sum += (int) $d[$i] * (($t + 1) - $i);
                }
                if ((int) $d[$t] !== ((10 * $sum) % 11) % 10) {
                    return false;
                }
            }

            return true;
        }
        foreach ([12, 13] as $t) {
            $sum = 0;
            $weight = $t - 7;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $d[$i] * $weight--;
                if ($weight < 2) {
                    $weight = 9;
                }
            }
            $digit = $sum % 11 < 2 ? 0 : 11 - $sum % 11;
            if ((int) $d[$t] !== $digit) {
                return false;
            }
        }

        return true;
    }

    public static function formatDocument(string $value): string
    {
        $d = preg_replace('/\D/', '', $value);

        return strlen($d) === 11
            ? preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $d)
            : preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $d);
    }
}
