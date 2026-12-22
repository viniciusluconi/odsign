<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Services\Billing\AccountUsage;
use App\Services\Billing\AsaasClient;
use App\Services\Billing\AsaasRequestException;
use App\Services\Billing\AsaasUncertainException;
use App\Services\Billing\BillingService;
use App\Services\Billing\CouponException;
use App\Services\Billing\Coupons;
use App\Services\Billing\OrderPaidException;
use App\Services\Billing\PlanCancellation;
use App\Services\Billing\PlanCatalog;
use App\Services\Billing\PriceChangedException;
use App\Services\Billing\Referrals;
use App\Services\Billing\TrialService;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\SignupOrigin;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Contratação online. Entrada única vinda do site (botões de odsign.com.br/planos): /contratar/{plano} leva ao
 * cadastro (quem não tem conta) ou a Configurações › Plano e cobrança (quem já entrou). Lá o administrador da conta
 * escolhe o plano (anual por padrão) e vai para a página de pagamento do próprio app (cartão, Pix ou boleto), que usa o
 * Asaas por trás sem tokenizar nem guardar o cartão; o plano muda quando o pagamento é confirmado
 * (BillingService::checkout / activatePending).
 */
class CheckoutController extends Controller
{
    public const SESSION = 'checkout.plan_id';

    /** Origem da contratação (/contratar/{plano} vindo de um e-mail, do WhatsApp ou de um anúncio): vai no pedido. */
    public const ORIGIN = 'checkout.origin';

    /** O BillingService é resolvido por requisição (a configuração do Asaas pode mudar pelo painel). */
    public function __construct(protected PlanCatalog $catalog) {}

    protected function billing(): BillingService
    {
        return app(BillingService::class);
    }

    /**
     * GET /contratar/{plan}: decide o caminho e guarda a escolha para depois do cadastro. Com ?cupom=CODIGO (links da
     * equipe), o código segue até a página de pagamento, que confere e aplica.
     */
    public function start(Request $request, Plan $plan): RedirectResponse
    {
        if (! $plan->active || ! $plan->is_public) {
            return $request->user() ? redirect()->route('settings.plan') : redirect()->away(self::siteUrl('/planos'));
        }
        $user = $request->user();
        $target = array_filter(['plano' => $plan->id, 'cupom' => self::couponParam($request)]);
        // A origem deste link (campanha, clique de anúncio, parceiro) fica na sessão até o pedido (subscriptions.origin).
        if (($origin = SignupOrigin::fromRequest($request)) && SignupOrigin::campaign($origin)) {
            $request->session()->put(self::ORIGIN, $origin + ['at' => now()->toIso8601String()]);
        }
        if (! $user) {
            // Quem já tem conta e entra pelo login também cai em Plano e cobrança com o plano escolhido.
            $request->session()->put(self::SESSION, $plan->id);
            $request->session()->put('url.intended', route('settings.plan', $target));

            // A origem (campanha UTM do site e endereço de chegada, SignupOrigin) segue até o cadastro.
            return redirect()->route('signup', ((float) $plan->price > 0 ? ['plano' => $plan->id] : []) + SignupOrigin::query($request));
        }
        if (! $user->isAdmin()) {
            return redirect()->route('home')->with('error', 'Só administradores da conta podem contratar ou mudar o plano. Fale com o administrador da sua conta.');
        }

        return redirect()->route('settings.plan', $target);
    }

    /** Código de cupom vindo pela URL (?cupom=), normalizado, ou null se o formato não for de cupom. */
    protected static function couponParam(Request $request): ?string
    {
        $code = Coupon::normalize(is_string($request->query('cupom')) ? $request->query('cupom') : null);
        if (preg_match(Coupon::CODE_PATTERN, $code)) {
            return $code;
        }

        return self::signupCoupon($request);
    }

    /**
     * Cupom que veio no link do cadastro (o do parceiro ou de uma campanha, guardado na origem da conta): vale na página
     * de pagamento até a conta usá-lo, para quem criou a conta por um link com cupom e só depois foi contratar.
     */
    protected static function signupCoupon(Request $request): ?string
    {
        $account = $request->user()?->account;
        $code = SignupOrigin::normalize($account?->settings['signup']['origin'] ?? null)['coupon'] ?? null;
        if (! $code || ! ($coupon = Coupon::where('code', $code)->first())) {
            return null;
        }

        return CouponRedemption::where('coupon_id', $coupon->id)->where('account_id', $account->id)->exists() ? null : $code;
    }

    /** GET /configuracoes/plano */
    public function show(Request $request): Response
    {
        $account = $request->user()->account;
        $account->loadMissing('plan');
        $request->session()->forget(self::SESSION);
        $current = $account->subscription;
        $pending = $account->pendingSubscription?->load('plan');
        $selected = Plan::where('active', true)->where('is_public', true)->find((int) $request->query('plano'));
        $trials = app(TrialService::class);
        $trial = $current?->status === 'trial' ? $current : null;
        $cancellation = app(PlanCancellation::class);
        $cancelable = $cancellation->cancelable($account);
        $canceled = $current?->canceledButActive() ? $current : null;

        return Inertia::render('Settings/Plan', [
            'account' => ['name' => $account->name, 'has_document' => (bool) preg_replace('/\D/', '', (string) $account->document)],
            // Preço do plano atual: o que a assinatura em vigor cobra (com o desconto da época) ou o do plano hoje.
            'plan' => $account->plan ? ['id' => $account->plan->id, 'name' => $account->plan->name, 'cycle' => $account->plan->cycle, 'price' => $current && in_array($current->status, ['active', 'overdue'], true) ? $current->effectiveValue() : $account->plan->effectivePrice(), 'free' => (float) $account->plan->price <= 0] : null,
            'subscription' => $current && $current->status !== 'canceled' ? [
                'status' => $current->status,
                'status_label' => Subscription::STATUS_LABELS[$current->status] ?? $current->status,
                'value' => $current->effectiveValue(),
                'next_due_date' => $current->next_due_date?->toDateString(),
                'courtesy' => $current->courtesy,
                // Cupom da contratação: vale em todas as renovações enquanto plano e ciclo forem mantidos.
                'coupon' => self::couponInfo($current),
            ] : null,
            // Cancelar plano (administrador, plano pago com renovação): a cobrança recorrente para na hora e o plano segue
            // até o último dia do período pago (ends_at); com a mensalidade vencida (unpaid), até hoje. fallback = o plano
            // gratuito para onde a conta iria (dias grátis ainda valendo); null = suspensa até contratar.
            'cancellation' => $cancelable ? [
                'ends_at' => PlanCancellation::endsAt($cancelable),
                'unpaid' => PlanCancellation::unpaid($cancelable),
                'fallback' => TrialService::freePlanFor($account, Carbon::parse(PlanCancellation::endsAt($cancelable))->addDay()->toDateString(), (int) $cancelable->plan_id)?->name,
                'pending' => $pending?->plan?->name,
            ] : null,
            // Plano já cancelado, ainda em vigor: até quando, o que acontece depois e o desfazer (até o último dia), com o
            // valor e o vencimento da próxima cobrança se a renovação voltar.
            'canceled' => $canceled ? [
                'plan' => $canceled->plan?->name,
                'until' => $canceled->ends_at?->toDateString(),
                'canceled_at' => $canceled->canceled_at?->toIso8601String(),
                'fallback' => $cancellation->fallbackPlan($canceled)?->name,
                'resumable' => (bool) $cancellation->resumable($account),
                'resume_due' => PlanCancellation::resumeDue($canceled),
                'value' => $canceled->effectiveValue(),
            ] : null,
            // Teste grátis em andamento (com os dias que faltam e para onde a conta volta sem assinar), encerrado sem
            // assinatura (envios pausados) e se a conta ainda pode começar um.
            'trial' => $trial ? [
                'plan_id' => $trial->plan_id,
                'plan' => $trial->plan?->name,
                'cycle' => $trial->plan?->cycle,
                'until' => $trial->trial_ends_at?->toDateString(),
                'days_left' => $trial->trialDaysLeft(),
                'fallback' => $trials->fallbackPlan($trial)?->name,
            ] : null,
            'trialEnded' => $account->trialEnded() ? ['plan' => $account->plan?->name] : null,
            // Suspensa aguardando um plano pago (fim do período grátis ou do teste): só reativa contratando.
            'awaitingPlan' => $account->awaitingPlan() ? ['reason' => $account->setting(Account::AWAITING_PLAN.'.reason'), 'plan' => $account->setting(Account::AWAITING_PLAN.'.plan')] : null,
            // Período grátis do plano de entrada (só no cadastro, sem renovação): até quando vale ou se já terminou.
            'freePeriod' => $account->free_until && $account->onFreePlan() && ! $account->freeExempt() ? [
                'until' => $account->free_until->toDateString(),
                'days_left' => $account->freeDaysLeft(),
                'ended' => $account->freeEnded(),
            ] : null,
            'trialAvailable' => $trials->accountBlocker($account) === null,
            // Chegou por uma indicação que vale no primeiro pagamento: o aviso do mês grátis (Indique e ganhe).
            'referralWelcome' => $this->referralWelcome($account),
            'pending' => $pending ? [
                'id' => $pending->id,
                'plan' => $pending->plan?->name,
                'cycle' => $pending->plan?->cycle,
                'method' => self::method($pending),
                'value' => $pending->effectiveValue(),
                'coupon' => self::couponInfo($pending),
                'created_at' => $pending->created_at?->toIso8601String(),
                'invoice_url' => $this->billing()->firstInvoiceUrl($pending),
            ] : null,
            // Uso do mês: a mesma conta do GET /api/v1/account e da tela de consentimento dos aplicativos.
            'usage' => app(AccountUsage::class)->usage($account),
            'payments' => $account->payments()->latest('due_date')->limit(12)->get()->map(fn ($p) => [
                'id' => $p->id,
                'description' => $p->description,
                'value' => (float) $p->value,
                'due_date' => $p->due_date?->toDateString(),
                'status' => $p->status,
                'status_label' => Payment::STATUS_LABELS[$p->status] ?? $p->status,
                'invoice_url' => in_array($p->status, ['pending', 'overdue'], true) ? $p->invoice_url : null,
                // Cobrança do pedido em aberto: paga pela página de pagamento do app (cartão, Pix ou boleto).
                'checkout' => $pending && (int) $p->subscription_id === (int) $pending->id && in_array($p->status, ['pending', 'overdue'], true),
            ]),
            'catalog' => $this->catalog->toArray(),
            'selected' => $selected ? ['plan_id' => $selected->id, 'cycle' => $selected->cycle] : null,
            // Cupom vindo de um link (?cupom=): segue para a página de pagamento, que confere e aplica.
            'coupon' => self::couponParam($request),
            'checkoutAvailable' => AsaasClient::fromConfig()->configured(),
            'supportUrl' => self::supportUrl(),
            'today' => Dates::today(),
        ]);
    }

    /** Campos do cartão: nunca voltam para a sessão (old input), para o log nem para o banco. */
    public const CARD_FIELDS = ['card_number', 'card_expiry', 'card_cvv', 'card_name'];

    /** Forma de pagamento da página ↔ billingType do Asaas. */
    public const METHODS = ['credit_card' => 'CREDIT_CARD', 'pix' => 'PIX', 'boleto' => 'BOLETO'];

    /**
     * GET /configuracoes/plano/pagamento?plano=ID: página de pagamento do app (checkout próprio). Resumo do pedido ao
     * lado e, à esquerda, a forma de pagamento (cartão, Pix ou boleto). Sem plano na URL, retoma o pedido pendente, também o
     * de um plano que saiu de venda depois: ele vale como foi feito.
     */
    public function payment(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $account = $user->account;
        $account->loadMissing('plan');
        $pending = $account->pendingSubscription?->load('plan');
        $plan = $request->query('plano') ? Plan::find((int) $request->query('plano')) : $pending?->plan;
        $resuming = $pending && $plan && (int) $pending->plan_id === (int) $plan->id;
        if (! $plan || (! $plan->selfServiceAvailable() && ! $resuming)) {
            return redirect()->route('settings.plan')->with('error', 'Escolha um dos planos para contratar.');
        }
        if (! AsaasClient::fromConfig()->configured()) {
            return redirect()->route('settings.plan')->with('error', 'A contratação online está indisponível no momento. Fale com o suporte.');
        }
        $current = $account->subscription;
        if ((int) $account->plan_id === (int) $plan->id && $current && ! in_array($current->status, ['canceled', 'trial'], true)) {
            return redirect()->route('settings.plan')->with('error', $current->canceledButActive()
                ? 'O plano '.$plan->name.' continua com você até '.Dates::date($current->ends_at?->toDateString()).', sem renovação. Para continuar com ele, desfaça o cancelamento em Plano e cobrança.'
                : 'Sua conta já está neste plano.');
        }
        // Pedido pendente do mesmo plano: a página abre direto no Pix/boleto/confirmação dele.
        $order = $resuming ? $this->orderState($pending) : null;
        $order = in_array($order['state'] ?? null, ['awaiting', 'processing', 'paid'], true) ? $order : null;
        $offer = collect($this->catalog->offers())
            ->first(fn ($o) => in_array($plan->id, [$o['monthly']['plan_id'] ?? null, $o['yearly']['plan_id'] ?? null], true)) ?? ($order ? $this->catalog->single($plan) : null);
        if (! $offer || (! $order && ! $plan->selfServiceAvailable())) {
            return redirect()->route('settings.plan')->with('error', 'Escolha um dos planos para contratar.');
        }

        return Inertia::render('Settings/Checkout', [
            'account' => ['name' => $account->name, 'document' => $account->document, 'has_document' => (bool) preg_replace('/\D/', '', (string) $account->document)],
            'payer' => ['phone' => $user->phone],
            'offer' => collect($offer)->only(['key', 'name', 'description', 'badge', 'monthly', 'yearly', 'highlights'])->all(),
            'planId' => $plan->id,
            // Fora de venda, só dá para pagar ou cancelar o pedido já feito.
            'onSale' => $plan->selfServiceAvailable(),
            // Quando a renovação começa, por plano e forma de pagamento: a data que vai na cobrança.
            'renewals' => collect(['monthly', 'yearly'])->filter(fn ($cycle) => $offer[$cycle] ?? null)
                ->mapWithKeys(fn ($cycle) => [$offer[$cycle]['plan_id'] => array_map(fn ($type) => BillingService::nextDue(BillingService::firstDue($type), $cycle), self::METHODS)]),
            'currentPlan' => $account->plan ? ['name' => $account->plan->name, 'free' => (float) $account->plan->price <= 0] : null,
            'order' => $order,
            'otherPending' => $pending && ! $resuming ? ['plan' => $pending->plan?->name, 'cycle' => $pending->plan?->cycle] : null,
            // No teste grátis: pagar encerra o teste e a assinatura começa no dia.
            'trial' => $current?->status === 'trial' ? ['plan_id' => $current->plan_id, 'plan' => $current->plan?->name, 'until' => $current->trial_ends_at?->toDateString()] : null,
            // Cupom vindo de um link (?cupom=): a página confere e aplica ao abrir (mesma conferência do campo).
            'couponCode' => self::couponParam($request),
            'supportUrl' => self::supportUrl(),
        ]);
    }

    /**
     * POST /configuracoes/plano/cupom (JSON): confere o cupom digitado na página de pagamento para o plano escolhido
     * (código, ativo, vigência, limite de usos, uma vez por conta, plano e ciclo) e devolve os valores com ele. A conferência
     * vale de novo ao gerar a cobrança (BillingService::checkout). Limitado por minuto (nada de testar códigos em massa).
     */
    public function coupon(Request $request, Coupons $coupons): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'plan_id' => ['required', 'integer'],
        ], [], ['code' => 'cupom', 'plan_id' => 'plano']);
        $plan = Plan::find((int) $data['plan_id']);
        if (! $plan || ! $plan->selfServiceAvailable()) {
            return response()->json(['message' => 'Escolha um dos planos para contratar.'], 422);
        }
        try {
            $coupon = $coupons->check($data['code'], $request->user()->account, $plan);
        } catch (CouponException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['coupon' => [$e->getMessage()]]], 422);
        }

        return response()->json(['coupon' => Coupons::summary($plan, $coupon)]);
    }

    /** Forma de pagamento do pedido para as telas ("other": o cliente escolhe na página do Asaas). */
    protected static function method(Subscription $sub): string
    {
        return array_search($sub->billing_type, self::METHODS, true) ?: 'other';
    }

    /** Cupom de uma assinatura ou pedido para as telas (código, % e desconto por ciclo), ou null. */
    protected static function couponInfo(Subscription $sub): ?array
    {
        $coupon = $sub->coupon_id ? $sub->coupon : null;

        return $coupon ? ['code' => $coupon->code, 'pct' => (int) $coupon->discount_pct, 'discount' => (float) $sub->coupon_discount] : null;
    }

    /**
     * POST /configuracoes/plano/pagamento (JSON): cria o pedido na forma escolhida. Cartão: dados do cartão e do
     * titular vão direto para o Asaas e são descartados (sem tokenização, nada gravado). Pix e boleto: devolve o QR
     * Code ou a linha digitável para a página mostrar.
     */
    public function pay(Request $request): JsonResponse
    {
        $account = $request->user()->account;
        $card = $request->input('method') === 'credit_card';
        $document = function (string $attr, mixed $value, \Closure $fail) {
            if ($value !== null && $value !== '' && ! self::validDocument((string) $value)) {
                $fail('Informe um CPF ou CNPJ válido.');
            }
        };
        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('active', true)->where('is_public', true)],
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'document' => [Rule::requiredIf(! preg_replace('/\D/', '', (string) $account->document)), 'nullable', 'string', 'max:20', $document],
            'card_number' => [Rule::requiredIf($card), 'nullable', 'string', 'max:30', function ($a, $v, $fail) {
                if ($v !== null && ! self::validCardNumber((string) $v)) {
                    $fail('Confira o número do cartão.');
                }
            }],
            'card_expiry' => [Rule::requiredIf($card), 'nullable', 'string', 'max:7', function ($a, $v, $fail) {
                if ($v !== null && ! self::parseExpiry((string) $v)) {
                    $fail('Validade inválida ou vencida (use MM/AA).');
                }
            }],
            'card_cvv' => [Rule::requiredIf($card), 'nullable', 'string', 'regex:/^\d{3,4}$/'],
            'card_name' => [Rule::requiredIf($card), 'nullable', 'string', 'max:100'],
            'holder_document' => [Rule::requiredIf($card), 'nullable', 'string', 'max:20', $document],
            'holder_postal_code' => [Rule::requiredIf($card), 'nullable', 'string', 'max:10', 'regex:/^\d{5}-?\d{3}$/'],
            'holder_address_number' => [Rule::requiredIf($card), 'nullable', 'string', 'max:10'],
            'holder_phone' => [Rule::requiredIf($card), 'nullable', 'string', 'max:25', Phone::rule()],
            'coupon' => ['nullable', 'string', 'max:40'],
            'total' => ['nullable', 'numeric'],
        ], [
            'card_cvv.regex' => 'O código de segurança tem 3 ou 4 dígitos.',
            'holder_postal_code.regex' => 'Informe um CEP válido (8 dígitos).',
        ], [
            'plan_id' => 'plano', 'method' => 'forma de pagamento', 'document' => 'CPF ou CNPJ', 'card_number' => 'número do cartão',
            'card_expiry' => 'validade', 'card_cvv' => 'código de segurança', 'card_name' => 'nome impresso no cartão',
            'holder_document' => 'CPF ou CNPJ do titular', 'holder_postal_code' => 'CEP', 'holder_address_number' => 'número', 'holder_phone' => 'celular',
            'coupon' => 'cupom',
        ]);

        // Cartões recusados seguidos na mesma conta: pausa (proteção contra teste de cartões).
        $refusals = 'checkout-card-refused:'.$account->id;
        if ($card && RateLimiter::tooManyAttempts($refusals, 5)) {
            return response()->json(['message' => 'Muitas tentativas recusadas no cartão. Tente de novo mais tarde ou pague por Pix ou boleto.'], 429);
        }
        if (! empty($data['document'])) {
            $changed = preg_replace('/\D/', '', (string) $account->document) !== preg_replace('/\D/', '', $data['document']);
            $account->update(['document' => self::formatDocument($data['document'])]);
            $account->refresh();
            // Cliente do Asaas criado antes, sem o documento: recebe o CPF ou CNPJ agora (sem ele não há cobrança). Se falhar, a
            // própria contratação mostra o erro do Asaas.
            if ($changed) {
                rescue(fn () => $this->billing()->syncCustomer($account), report: false);
            }
        }
        $plan = Plan::findOrFail($data['plan_id']);
        $user = $request->user();
        $cardData = null;
        if ($card) {
            [$month, $year] = self::parseExpiry($data['card_expiry']);
            $phone = (string) Phone::normalize($data['holder_phone']);
            $national = str_starts_with($phone, '55') ? substr($phone, 2) : $phone;
            $cardData = [
                'creditCard' => [
                    'holderName' => trim($data['card_name']),
                    'number' => preg_replace('/\D/', '', $data['card_number']),
                    'expiryMonth' => $month,
                    'expiryYear' => $year,
                    'ccv' => $data['card_cvv'],
                ],
                'creditCardHolderInfo' => [
                    'name' => trim($data['card_name']),
                    'email' => $user->email,
                    'cpfCnpj' => preg_replace('/\D/', '', $data['holder_document']),
                    'postalCode' => preg_replace('/\D/', '', $data['holder_postal_code']),
                    'addressNumber' => trim($data['holder_address_number']),
                    'phone' => $national,
                    'mobilePhone' => $national,
                ],
            ];
        }

        try {
            [$sub] = $this->billing()->checkout($account, $plan, self::METHODS[$data['method']], $cardData, $request->ip(), $data['coupon'] ?? null,
                SignupOrigin::normalize($request->session()->get(self::ORIGIN)), isset($data['total']) ? (float) $data['total'] : null);
        } catch (PriceChangedException $e) {
            // O preço mudou com a página aberta: nada foi cobrado, e a página recarrega os valores.
            return response()->json(['message' => $e->getMessage(), 'errors' => ['total' => [$e->getMessage()]]], 422);
        } catch (CouponException $e) {
            // Cupom que deixou de valer (ou digitado sem conferir): nada foi cobrado; o erro volta no campo do cupom.
            return response()->json(['message' => $e->getMessage(), 'errors' => ['coupon' => [$e->getMessage()]]], 422);
        } catch (AsaasUncertainException) {
            // Sem resposta do Asaas: a página espera a confirmação do pedido e consulta a situação (nada de repetir).
            $sub = Subscription::where('account_id', $account->id)->latest('id')->first();
        } catch (OrderPaidException $e) {
            // O pedido anterior já estava pago. Se era deste plano, a página mostra o pagamento confirmado; se era de outro, diz
            // qual foi ativado.
            if ((int) $e->order->plan_id !== (int) $plan->id) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            $sub = $e->order;
        } catch (RuntimeException $e) {
            // Recusa do cartão = o Asaas recusou os dados (400/422). Chave inválida (401/403), registro de outro ambiente (404),
            // limite de requisições ou falta de rede não são culpa do cartão: não contam para a pausa.
            $refused = $card && $e instanceof AsaasRequestException && in_array($e->status, [400, 422], true);
            if ($refused) {
                RateLimiter::hit($refusals, 3600);
            }

            return response()->json(['message' => self::userMessage($e, $refused)], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Não foi possível gerar a cobrança agora. Tente de novo em alguns minutos.'], 500);
        } finally {
            unset($cardData);
        }

        return response()->json(['order' => $sub ? $this->orderState($sub) : null]);
    }

    /** GET /configuracoes/plano/pagamento/situacao?pedido=ID (JSON): a página consulta enquanto espera o pagamento. */
    public function status(Request $request): JsonResponse
    {
        $sub = Subscription::where('account_id', $request->user()->account_id)->find((int) $request->query('pedido'));
        if (! $sub) {
            return response()->json(['order' => null], 404);
        }
        $this->billing()->refreshPending($sub);

        return response()->json(['order' => $this->orderState($sub)]);
    }

    /**
     * Situação do pedido para a página de pagamento: paid (plano ativo), awaiting (Pix/boleto em aberto),
     * processing (cartão sendo confirmado) ou canceled (substituído ou não concluído).
     */
    protected function orderState(Subscription $sub): array
    {
        $sub->refresh()->load('plan');
        $billing = $this->billing();
        $payment = $sub->asaas_subscription_id ? $billing->firstPayment($sub) : null;
        $method = self::method($sub);
        $state = match (true) {
            in_array($sub->status, ['active', 'overdue'], true) => 'paid',
            $sub->status !== 'pending' => 'canceled',
            $method === 'credit_card' => 'processing',
            default => 'awaiting',
        };
        $open = $state === 'awaiting' && $payment && in_array($payment->status, ['pending', 'overdue'], true);

        return [
            'id' => $sub->id,
            'state' => $state,
            'method' => $method,
            'plan' => ['id' => $sub->plan_id, 'name' => $sub->plan?->name, 'cycle' => $sub->plan?->cycle],
            'value' => $sub->effectiveValue(),
            'list_value' => (float) $sub->value,
            // Desconto total; a parte do cupom e o cupom à parte (o do plano é a diferença).
            'discount' => (float) $sub->discount,
            'coupon' => self::couponInfo($sub),
            'due_date' => $payment?->due_date?->toDateString(),
            'pix' => $open && $method === 'pix' ? $billing->pixFor($payment) : null,
            'boleto' => $open && $method === 'boleto' ? $billing->boletoFor($payment) : null,
            'invoice_url' => $open ? $payment->invoice_url : null,
            // Pedido sem resposta do Asaas: ainda não dá para trocar de forma nem cancelar (evita cobrança dupla).
            'confirming' => $sub->status === 'pending' && ! $sub->asaas_subscription_id,
        ];
    }

    /**
     * Mensagem do Asaas para a pessoa: sem o prefixo técnico, com inicial maiúscula; falha de configuração, de rede ou do
     * serviço vira um texto genérico (nada de "HTTP", "API key" ou "servidor"); só a recusa do cartão leva a orientação.
     */
    protected static function userMessage(RuntimeException $e, bool $cardRefused): string
    {
        $message = $e->getMessage();
        if (! str_starts_with($message, 'Asaas: ')) {
            return $message;
        }
        $text = trim(substr($message, 7));
        // Só a recusa com uma regra do Asaas (4xx com descrição) é mostrada; o resto (sem resposta, 429, 5xx, resposta
        // inesperada) não diz nada útil à pessoa.
        $unavailable = ! $e instanceof AsaasRequestException || $e->status === 0 || $e->status === 429 || $e->status >= 500;
        if ($text === '' || $unavailable || str_contains($text, 'HTTP ') || str_contains($text, 'API key')) {
            return 'Não foi possível processar o pagamento agora. Tente de novo em alguns minutos.';
        }
        $text = mb_ucfirst($text);

        return $cardRefused ? rtrim($text, '.').'. Confira os dados ou use outro cartão, Pix ou boleto.' : $text;
    }

    /** Número de cartão: 13 a 19 dígitos com dígito verificador (Luhn) correto. */
    public static function validCardNumber(string $value): bool
    {
        $d = preg_replace('/\D/', '', $value);
        if (strlen($d) < 13 || strlen($d) > 19) {
            return false;
        }
        $sum = 0;
        foreach (array_reverse(str_split($d)) as $i => $digit) {
            $n = (int) $digit * ($i % 2 ? 2 : 1);
            $sum += $n > 9 ? $n - 9 : $n;
        }

        return $sum % 10 === 0;
    }

    /** "MM/AA" ou "MM/AAAA" ainda válido → ['MM', 'AAAA']; vencido ou inválido → null. */
    public static function parseExpiry(string $value): ?array
    {
        if (! preg_match('/^\s*(\d{1,2})\s*\/\s*(\d{2}|\d{4})\s*$/', $value, $m)) {
            return null;
        }
        $month = (int) $m[1];
        $year = (int) (strlen($m[2]) === 2 ? '20'.$m[2] : $m[2]);
        if ($month < 1 || $month > 12) {
            return null;
        }
        $now = Carbon::parse(Dates::today());
        if ($year < $now->year || ($year === $now->year && $month < $now->month) || $year > $now->year + 20) {
            return null;
        }

        return [str_pad((string) $month, 2, '0', STR_PAD_LEFT), (string) $year];
    }

    /** POST /configuracoes/plano/teste: começa o teste grátis do plano (sem cartão, um por conta). */
    public function trial(Request $request, TrialService $trials): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'integer']], [], ['plan_id' => 'plano']);
        $plan = Plan::find((int) $data['plan_id']);
        if (! $plan) {
            return redirect()->route('settings.plan')->with('error', 'Escolha um dos planos.');
        }
        try {
            $sub = $trials->start($request->user()->account, $plan);
        } catch (RuntimeException $e) {
            return redirect()->route('settings.plan')->with('error', $e->getMessage());
        } catch (LockTimeoutException) {
            return redirect()->route('settings.plan')->with('error', 'Estamos ativando o teste. Confira em instantes.');
        }

        return redirect()->route('settings.plan')->with('success', 'Teste grátis do plano '.$plan->name.' ativado até '.Dates::date($sub->trial_ends_at?->toDateString()).'. Aproveite!');
    }

    /**
     * POST /configuracoes/plano/cancelar-plano: o administrador cancela o plano quando quiser. A cobrança recorrente é
     * cancelada na hora (a assinatura sai do Asaas) e o plano segue até o fim do período pago (PlanCancellation). No
     * "acessar como", não: cancelar é decisão do próprio cliente.
     */
    public function cancelPlan(Request $request, PlanCancellation $cancellation): RedirectResponse
    {
        if ($request->session()->has('impersonator_id')) {
            return redirect()->route('settings.plan')->with('error', 'No acesso como, só o administrador da conta pode cancelar o plano.');
        }
        try {
            $sub = $cancellation->cancel($request->user()->account, $request->user());
        } catch (RuntimeException $e) {
            return redirect()->route('settings.plan')->with('error', $e->getMessage());
        } catch (LockTimeoutException) {
            return redirect()->route('settings.plan')->with('error', 'Estamos cancelando o plano. Confira em instantes.');
        }

        return redirect()->route('settings.plan')->with('success', 'Plano '.$sub->plan?->name.' cancelado. A cobrança recorrente já foi cancelada e você continua com acesso ao plano até '.Dates::date($sub->ends_at?->toDateString()).'.');
    }

    /**
     * POST /configuracoes/plano/desfazer-cancelamento: até o último dia do plano cancelado, a renovação volta como antes
     * (PlanCancellation::resume). No "acessar como", não.
     */
    public function resumePlan(Request $request, PlanCancellation $cancellation): RedirectResponse
    {
        if ($request->session()->has('impersonator_id')) {
            return redirect()->route('settings.plan')->with('error', 'No acesso como, só o administrador da conta pode desfazer o cancelamento.');
        }
        try {
            [$sub, $viaLink] = $cancellation->resume($request->user()->account, $request->user());
        } catch (RuntimeException $e) {
            return redirect()->route('settings.plan')->with('error', $e->getMessage());
        } catch (LockTimeoutException) {
            return redirect()->route('settings.plan')->with('error', 'Estamos atualizando o plano. Confira em instantes.');
        }
        $due = Dates::date($sub->next_due_date?->toDateString());
        $value = 'R$ '.number_format($sub->effectiveValue(), 2, ',', '.');

        return redirect()->route('settings.plan')->with('success', 'Cancelamento desfeito. O plano '.$sub->plan?->name.' volta a renovar automaticamente: a próxima cobrança, de '.$value.', vence em '.$due
            .($viaLink ? ' e chega com um link para pagar (cartão, Pix ou boleto).' : '.'));
    }

    /**
     * POST /configuracoes/plano/cancelar: desiste do pedido ainda não pago. Ele é conferido no Asaas antes: o já pago (o
     * webhook pode estar atrasado) ativa o plano em vez de sair, e o que ficou sem resposta espera, porque cancelar só aqui
     * deixaria lá uma assinatura que talvez já tenha cobrado.
     */
    public function cancel(Request $request): RedirectResponse
    {
        $pending = $request->user()->account->pendingSubscription;
        if (! $pending) {
            return redirect()->route('settings.plan')->with('error', 'Não há pedido aguardando pagamento.');
        }
        $billing = $this->billing();
        if (! $billing->confirmPending($pending) && ! $pending->asaas_subscription_id) {
            return redirect()->route('settings.plan')->with('error', BillingService::waiting($pending));
        }
        $done = $billing->cancelPending($pending);
        if (in_array($pending->status, ['active', 'overdue'], true)) {
            return redirect()->route('settings.plan')->with('success', 'O pagamento foi aprovado e o plano '.$pending->plan?->name.' já está ativo.');
        }

        return redirect()->route('settings.plan')->with('success', 'Pedido cancelado. Seu plano atual continua o mesmo.'
            .($done === false ? ' O sistema de pagamentos não respondeu agora, e a cobrança sai de lá em alguns minutos: se ela ainda chegar, não precisa pagar.' : ''));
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

    /** Aviso do mês grátis para a conta indicada (nunca impede a tela). */
    protected function referralWelcome(Account $account): bool
    {
        try {
            return app(Referrals::class)->pendingWelcome($account);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
