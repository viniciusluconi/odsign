<?php

namespace Tests\Concerns;

use App\Models\Integration;
use App\Models\SmsAction;
use App\Services\IntegrationConfigurator;
use App\Services\Sms\SmsService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

/** SMS Mais de mentira: aceita tudo e guarda os textos. */
trait FakesSms
{
    /** @param  list<string>  $actions  ações ligadas (SmsActions) */
    protected function smsReady(array $actions, bool $long = false): void
    {
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => 'sms-token', 'long_sms' => $long, 'webhook_token' => str_repeat('a', 30)]]);
        app(IntegrationConfigurator::class)->apply();
        foreach ($actions as $action) {
            SmsAction::create(['action' => $action, 'active' => true]);
        }
        app(SmsService::class)->forget();
        Http::fake(['smsmais.com/send' => fn (HttpRequest $r) => Http::response([['id' => 1001, 'schedule' => null, 'nome' => '', 'to' => $r['messages'][0]['destinations'][0]['to'], 'msg' => $r['messages'][0]['msg'], 'externalId' => $r['messages'][0]['id']]])]);
    }

    /** @return list<string> textos que saíram por SMS */
    protected function smsTexts(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'smsmais.com/send'))->map(fn (HttpRequest $r) => (string) $r['messages'][0]['msg'])->values()->all();
    }

    /** Código de 6 dígitos do último SMS. */
    protected function smsCode(): string
    {
        return preg_match('/\b(\d{6})\b/', (string) collect($this->smsTexts())->last(), $m) ? $m[1] : '';
    }
}
