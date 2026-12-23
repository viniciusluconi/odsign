<?php

namespace Tests\Support;

use App\Support\Dates;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Asaas de mentira, com estado: clientes, assinaturas que geram a mensalidade 40 dias antes do vencimento, cobranças e os
 * eventos do webhook numa fila, que o teste entrega quando e na ordem que quiser. Nenhuma chamada sai de verdade.
 */
class FakeAsaas
{
    /** O Asaas fez o que foi pedido, mas a resposta se perdeu. */
    public const LOST = 'lost';

    /** O pedido nem chegou ao Asaas. */
    public const DOWN = 'down';

    /** @var array<string, array<string, mixed>> */
    public array $customers = [];

    /** @var array<string, array<string, mixed>> */
    public array $subscriptions = [];

    /** @var array<string, array<string, mixed>> */
    public array $payments = [];

    /** @var list<array{event: string, payment: array<string, mixed>}> */
    public array $events = [];

    /** @var list<string> "MÉTODO /caminho" de cada chamada */
    public array $calls = [];

    /**
     * "MÉTODO /rota" (com {id}) => LOST, DOWN ou um código HTTP; numa lista, um por chamada (null = responde).
     *
     * @var array<string, string|int|list<string|int|null>>
     */
    public array $fail = [];

    /** O Asaas inteiro fora do ar. */
    public bool $offline = false;

    /** Chamado quando a resposta se perde, depois de o Asaas fazer o pedido (ex.: o webhook que chega antes da consulta). */
    public ?\Closure $whenLost = null;

    /** O que acontece enquanto o Asaas responde a "MÉTODO /rota" (uma vez cada): o webhook que chega no meio. @var array<string, \Closure> */
    public array $during = [];

    /** Situação da 1ª cobrança de uma assinatura no cartão. */
    public string $cardStatus = 'CONFIRMED';

    /** Quantas das próximas cobranças no cartão guardado o banco recusa. */
    public int $declines = 0;

    /**
     * Mudar uma cobrança vencida exige um vencimento novo, como o Asaas faz (visto no sandbox em 23/12/2026). Desligado para as
     * mensalidades: a troca da forma de pagamento da vencida (PaymentMethodChange) ainda não o manda.
     */
    public bool $strictDue = false;

    /** @var array<string, string> código do cartão guardado => cliente dele */
    public array $cards = [];

    protected int $sequence = 0;

    public static function install(): self
    {
        $fake = new self;
        config(['services.asaas.key' => '$aact_TESTE', 'services.asaas.environment' => 'sandbox', 'services.asaas.webhook_token' => 'tok-123']);
        Http::preventStrayRequests();
        Http::fake(fn (Request $r) => $fake->answer($r));

        return $fake;
    }

    // ---------------------------------------------------------------- o que o teste pergunta e faz

    /** Assinaturas que seguem cobrando. @return list<string> */
    public function charging(): array
    {
        return array_keys(array_filter($this->subscriptions, fn ($s) => ! $s['deleted'] && $s['status'] === 'ACTIVE'));
    }

    /** Cobranças em aberto. @return list<string> */
    public function open(): array
    {
        return array_keys(array_filter($this->payments, fn ($p) => ! $p['deleted'] && in_array($p['status'], ['PENDING', 'OVERDUE'], true)));
    }

    /** Total recebido. */
    public function received(): float
    {
        return round((float) array_sum(array_column(array_filter($this->payments, fn ($p) => in_array($p['status'], ['RECEIVED', 'CONFIRMED'], true)), 'value')), 2);
    }

    /** Cobranças da assinatura, sem as excluídas. @return list<string> */
    public function chargesOf(string $subscription): array
    {
        return array_keys(array_filter($this->payments, fn ($p) => ($p['subscription'] ?? null) === $subscription && ! $p['deleted']));
    }

    /** Quantas chamadas foram feitas a "MÉTODO /rota" (com {id}). */
    public function count(string $route): int
    {
        return count(array_filter($this->calls, fn ($c) => self::route($c) === $route));
    }

    /** O cliente paga a cobrança. A já excluída (boleto pago no banco) é restaurada e recebida. */
    public function pay(string $id, string $event = 'PAYMENT_RECEIVED'): void
    {
        if ($this->payments[$id]['deleted']) {
            $this->payments[$id]['deleted'] = false;
            $this->event('PAYMENT_RESTORED', $id);
        }
        $this->payments[$id]['status'] = $event === 'PAYMENT_CONFIRMED' ? 'CONFIRMED' : 'RECEIVED';
        $this->payments[$id]['paymentDate'] = Dates::today();
        $this->event($event, $id);
    }

    public function event(string $event, string $payment): void
    {
        $this->events[] = ['event' => $event, 'payment' => $this->payments[$payment]];
    }

    /** O dia passa no Asaas: gera as mensalidades que vencem em até 40 dias e marca as vencidas. */
    public function day(): void
    {
        $this->generate();
        foreach ($this->payments as $id => $p) {
            if (! $p['deleted'] && $p['status'] === 'PENDING' && $p['dueDate'] < Dates::today()) {
                $this->payments[$id]['status'] = 'OVERDUE';
                $this->event('PAYMENT_OVERDUE', $id);
            }
        }
    }

    // ---------------------------------------------------------------- respostas

    protected static function route(string $call): string
    {
        return (string) preg_replace('#/(cus|sub|pay)_[^/]+#', '/{id}', $call);
    }

    protected function answer(Request $r)
    {
        $path = (string) preg_replace('#^/v3#', '', (string) parse_url($r->url(), PHP_URL_PATH));
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);
        $this->calls[] = $call = $r->method().' '.$path;
        $fail = $this->fail[self::route($call)] ?? null;
        if (is_array($fail)) {
            $fail = array_shift($this->fail[self::route($call)]);
        }
        if ($this->offline || $fail === self::DOWN) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }
        if (is_int($fail)) {
            return self::error($fail, 'falha simulada');
        }
        $response = $this->handle($r->method(), $path, $query, $r->data());
        if ($meanwhile = $this->during[self::route($call)] ?? null) {
            unset($this->during[self::route($call)]);
            $meanwhile();
        }
        if ($fail === self::LOST) {
            if ($this->whenLost) {
                ($this->whenLost)();
            }
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        return $response;
    }

    protected static function error(int $status, string $description)
    {
        return Http::response(['errors' => [['code' => 'invalid_action', 'description' => $description]]], $status);
    }

    protected function id(string $prefix): string
    {
        return $prefix.'_'.(++$this->sequence);
    }

    protected function handle(string $method, string $path, array $query, array $data)
    {
        if ($method === 'POST' && $path === '/customers') {
            $id = $this->id('cus');

            return Http::response($this->customers[$id] = ['id' => $id] + $data);
        }
        if ($method === 'PUT' && preg_match('#^/customers/(\w+)$#', $path, $m)) {
            return Http::response($this->customers[$m[1]] = $data + ($this->customers[$m[1]] ?? []) + ['id' => $m[1]]);
        }
        if ($method === 'POST' && $path === '/creditCard/tokenizeCreditCard') {
            if (str_starts_with($data['creditCard']['number'], '5184')) {
                return self::error(400, 'Transação não autorizada. Verifique os dados do cartão de crédito e tente novamente.');
            }
            $this->cards[$token = $this->id('tok_SECRETO')] = $data['customer'];

            return Http::response(['creditCardNumber' => substr($data['creditCard']['number'], -4), 'creditCardBrand' => 'VISA', 'creditCardToken' => $token]);
        }
        if ($method === 'POST' && $path === '/subscriptions') {
            return $this->createSubscription($data);
        }
        if ($method === 'GET' && in_array($path, ['/subscriptions', '/payments'], true)) {
            $rows = $path === '/payments' ? $this->payments : $this->subscriptions;

            return Http::response(['data' => array_values(array_filter($rows, fn ($row) => ! $row['deleted']
                && $row['customer'] === ($query['customer'] ?? $row['customer']) && ($row['externalReference'] ?? null) === ($query['externalReference'] ?? $row['externalReference'] ?? null)))]);
        }
        if (preg_match('#^/subscriptions/(\w+)/payments$#', $path, $m)) {
            return Http::response(['data' => array_values(array_filter($this->payments, fn ($p) => ($p['subscription'] ?? null) === $m[1] && ! $p['deleted'] && $p['status'] === ($query['status'] ?? $p['status'])))]);
        }
        if (preg_match('#^/subscriptions/(\w+)$#', $path, $m)) {
            return $this->subscription($method, $m[1], $data);
        }
        if ($method === 'POST' && $path === '/payments') {
            $id = $this->id('pay');
            $this->payments[$id] = ['id' => $id, 'status' => 'PENDING', 'deleted' => false, 'invoiceUrl' => 'https://asaas.test/i/'.$id] + $data;
            $this->event('PAYMENT_CREATED', $id);

            return Http::response($this->payments[$id]);
        }
        if (preg_match('#^/payments/(\w+)(?:/(\w+))?$#', $path, $m)) {
            return $this->payment($method, $m[1], $m[2] ?? '', $data);
        }

        return self::error(500, 'rota inesperada: '.$method.' '.$path);
    }

    protected function createSubscription(array $d)
    {
        $id = $this->id('sub');
        $this->subscriptions[$id] = ['id' => $id, 'customer' => $d['customer'], 'value' => $d['value'], 'cycle' => $d['cycle'], 'billingType' => $d['billingType'], 'status' => 'ACTIVE', 'deleted' => false,
            'externalReference' => $d['externalReference'] ?? null, 'description' => $d['description'] ?? null, 'nextDueDate' => $d['nextDueDate'], 'day' => (int) substr($d['nextDueDate'], 8, 2)];
        $this->charge($id, isset($d['creditCard']) && $d['nextDueDate'] <= Dates::today() ? $this->cardStatus : 'PENDING');

        return Http::response(['id' => $id, 'status' => 'ACTIVE', 'creditCard' => isset($d['creditCard']) ? ['creditCardToken' => 'tok_SECRETO'] : null]);
    }

    protected function subscription(string $method, string $id, array $d)
    {
        $sub = $this->subscriptions[$id] ?? null;
        if (! $sub) {
            return self::error(404, 'Assinatura não encontrada.');
        }
        if ($method !== 'GET' && $sub['deleted']) {
            return self::error(400, 'Assinatura já removida.');
        }
        if ($method === 'DELETE') {
            $this->subscriptions[$id] = ['deleted' => true, 'status' => 'INACTIVE'] + $sub;
            foreach (array_intersect($this->open(), $this->chargesOf($id)) as $pay) {
                $this->payments[$pay]['deleted'] = true;
                $this->event('PAYMENT_DELETED', $pay);
            }

            return Http::response(['deleted' => true, 'id' => $id]);
        }
        if ($method === 'PUT') {
            $this->subscriptions[$id] = array_intersect_key($d, ['status' => 1, 'nextDueDate' => 1, 'value' => 1, 'description' => 1, 'billingType' => 1]) + $sub;
            if ($d['updatePendingPayments'] ?? false) {
                foreach ($this->chargesOf($id) as $pay) {
                    if ($this->payments[$pay]['status'] === 'PENDING') {
                        $this->payments[$pay] = array_intersect_key($d, ['value' => 1, 'description' => 1, 'billingType' => 1]) + $this->payments[$pay];
                        $this->event('PAYMENT_UPDATED', $pay);
                    }
                }
            }
            $this->generate();
        }

        return Http::response($this->subscriptions[$id]);
    }

    protected function payment(string $method, string $id, string $action, array $d)
    {
        $pay = $this->payments[$id] ?? null;
        if (! $pay) {
            return self::error(404, 'Cobrança não encontrada.');
        }
        if ($action === 'pixQrCode') {
            return Http::response(['encodedImage' => 'iVBORw0KGgo=', 'payload' => 'PIX-'.$id, 'expirationDate' => '2027-12-31 23:59:59']);
        }
        if ($action === 'identificationField') {
            return Http::response(['identificationField' => '34191.79001 01043.510047 91020.150008 1 '.$id]);
        }
        if ($action === 'payWithCreditCard') {
            // Recusado, de outro cliente ou já paga: o mesmo erro, como no Asaas.
            if (($this->cards[$d['creditCardToken']] ?? null) !== $pay['customer'] || $pay['deleted'] || ! in_array($pay['status'], ['PENDING', 'OVERDUE'], true) || $this->declines-- > 0) {
                return self::error(400, 'Transação não autorizada.');
            }
            $this->pay($id, 'PAYMENT_CONFIRMED');

            return Http::response($this->payments[$id]);
        }
        if ($action === 'receiveInCash') {
            $this->payments[$id]['status'] = 'RECEIVED_IN_CASH';

            return Http::response($this->payments[$id]);
        }
        if ($method === 'DELETE') {
            if ($pay['deleted'] || ! in_array($pay['status'], ['PENDING', 'OVERDUE'], true)) {
                return self::error(400, 'Só cobranças em aberto podem ser removidas.');
            }
            $this->payments[$id]['deleted'] = true;
            $this->event('PAYMENT_DELETED', $id);

            return Http::response(['deleted' => true, 'id' => $id]);
        }
        if ($method === 'PUT') {
            if ($this->strictDue && $pay['status'] === 'OVERDUE' && ($d['dueDate'] ?? '') < Dates::today()) {
                return self::error(400, 'A data mínima de vencimento para novas cobranças é '.Dates::date(Dates::today()).'.');
            }
            $this->payments[$id] = $d + (isset($d['dueDate']) ? ['status' => 'PENDING'] : []) + $pay;
        }

        return Http::response($this->payments[$id] + ['bankSlipUrl' => 'https://asaas.test/b/'.$id]);
    }

    /** Mensalidade no próximo vencimento da assinatura, que passa para o ciclo seguinte (o dia do mês é mantido). */
    protected function charge(string $id, string $status = 'PENDING'): void
    {
        $sub = $this->subscriptions[$id];
        $pay = $this->id('pay');
        $this->payments[$pay] = ['id' => $pay, 'subscription' => $id, 'customer' => $sub['customer'], 'value' => $sub['value'], 'dueDate' => $sub['nextDueDate'], 'status' => $status, 'deleted' => false,
            'billingType' => $sub['billingType'], 'description' => $sub['description'], 'externalReference' => $sub['externalReference'], 'invoiceUrl' => 'https://asaas.test/i/'.$pay];
        $due = Carbon::parse($sub['nextDueDate']);
        $next = $sub['cycle'] === 'YEARLY' ? $due->addYearNoOverflow() : $due->startOfMonth()->addMonth();
        $this->subscriptions[$id]['nextDueDate'] = ($sub['cycle'] === 'YEARLY' ? $next : $next->day(min($sub['day'], $next->daysInMonth)))->toDateString();
        $this->event('PAYMENT_CREATED', $pay);
        if ($status === 'CONFIRMED') {
            $this->event('PAYMENT_CONFIRMED', $pay);
        }
    }

    protected function generate(): void
    {
        $limit = Carbon::parse(Dates::today())->addDays(40)->toDateString();
        foreach ($this->charging() as $id) {
            while ($this->subscriptions[$id]['nextDueDate'] <= $limit) {
                $this->charge($id);
            }
        }
    }
}
