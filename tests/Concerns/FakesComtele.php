<?php

namespace Tests\Concerns;

use App\Models\SmsAction;
use App\Services\Sms\PhoneOtpService;
use App\Services\Sms\SmsService;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Promise\Create;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

/** Comtele de mentira, nos dois painéis: aceita os envios (ou responde o que o teste pedir) e guarda o que recebeu. */
trait FakesComtele
{
    protected const COMTELE_KEY = '11111111-2222-3333-4444-555555555555';

    protected const COMTELE_HOOK = 'TokenDoWebhookDaComtele1234567890abcd';

    /** Rota Premium da conta falsa, entre a de Marketing e a de RCS. */
    protected const PREMIUM = 23;

    /** Resposta ao envio, trocada pelo teste; null: aceita. @var \Closure(HttpRequest): mixed|null */
    protected ?\Closure $comteleSend = null;

    /** Saldo da conta falsa, em R$ (Painel Novo) ou em créditos (Antigo). */
    protected float $comteleBalance = 50.4;

    /** @var list<array<string, mixed>> rotas que a conta falsa tem */
    protected array $comteleRoutes = [
        ['id' => 17, 'displayName' => 'Marketing', 'farePrice' => 0.10, 'productName' => 'SMS', 'productId' => 1, 'replyFarePrice' => 0],
        ['id' => 31, 'displayName' => 'RCS Premium', 'farePrice' => 0.15, 'productName' => 'RCS', 'productId' => 2, 'replyFarePrice' => 0],
        ['id' => self::PREMIUM, 'displayName' => 'Premium', 'farePrice' => 0.12, 'productName' => 'SMS', 'productId' => 1, 'replyFarePrice' => 0],
    ];

    /**
     * A Comtele com a chave no .env e as ações da conta ligadas.
     *
     * @param  array<string, mixed>  $config  o que muda em config('services.comtele')
     */
    protected function comteleReady(array $config = []): void
    {
        config([
            'services.comtele' => $config + ['api_key' => self::COMTELE_KEY, 'api' => 'v4', 'sender' => 'ODSign', 'route' => null, 'webhook_token' => self::COMTELE_HOOK],
        ]);
        foreach (PhoneOtpService::PURPOSES as $action) {
            SmsAction::updateOrCreate(['action' => $action], ['active' => true]);
        }
        app(SmsService::class)->forget();
        $this->fakeComtele();
    }

    protected function fakeComtele(): void
    {
        $id = '3fa85f64-5717-4562-b3fc-2c963f66afa6';
        Http::fake([
            'api.comtele.com.br/messages/sms/send' => fn (HttpRequest $r) => $this->comteleSend ? ($this->comteleSend)($r) : Http::response(['hasError' => false, 'message' => null, 'totalRecords' => 1, 'errors' => null, 'object' => ['requestId' => $id, 'status' => 'queued']]),
            'api.comtele.com.br/routes' => fn () => Http::response(['hasError' => false, 'message' => null, 'totalRecords' => count($this->comteleRoutes), 'object' => $this->comteleRoutes]),
            'api.comtele.com.br/balance' => fn () => Http::response(['hasError' => false, 'message' => null, 'totalRecords' => 1, 'object' => ['balance' => $this->comteleBalance]]),
            'sms.comtele.com.br/api/v2/send' => fn (HttpRequest $r) => $this->comteleSend ? ($this->comteleSend)($r) : Http::response(['Success' => true, 'Object' => ['requestUniqueId' => $id], 'Message' => 'A requisicao de envio foi encaminhada para processamento com sucesso.']),
            'sms.comtele.com.br/api/v2/credits' => Http::response(['Success' => true, 'Object' => 420, 'Message' => null]),
        ]);
    }

    /** Tempo de resposta esgotado depois do pedido enviado: o SMS pode ter saído. */
    protected function comteleTimesOut(): \Closure
    {
        return fn (HttpRequest $r) => Create::rejectionFor(new NetworkTimeoutException('cURL error 28: Operation timed out', $r->toPsrRequest()));
    }

    /** @return list<HttpRequest> envios feitos à Comtele */
    protected function comteleSends(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $r) => str_contains($r->url(), 'comtele.com.br') && str_ends_with($r->url(), '/send'))->values()->all();
    }

    /** @return list<string> textos enviados à Comtele */
    protected function comteleTexts(): array
    {
        return array_map(fn (HttpRequest $r) => (string) ($r['message'] ?? $r['Content'] ?? ''), $this->comteleSends());
    }

    /** Código do último SMS da Comtele. */
    protected function comteleCode(): string
    {
        return preg_match('/seu código é (\d{6})\b/u', (string) collect($this->comteleTexts())->last(), $m) ? $m[1] : '';
    }
}
