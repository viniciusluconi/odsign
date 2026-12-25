<?php

namespace App\Console\Commands;

use App\Services\Auth\PhoneLogin;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use App\Support\Phone;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Teste dos códigos da conta por SMS num celular de verdade (docs/integracoes/sms.md, "Testar com um número real"), pela SMS
 * Mais ou pela Comtele, a reserva. Mede do pedido até a pessoa digitar o código, que é o que ela espera, e, na SMS Mais, até o
 * SMS sair dela para a operadora: o resto é a rota. A hora da entrega que o provedor informa é a da confirmação, que pode vir
 * minutos depois do SMS, e não entra na conta. O código só aparece no celular. Cada SMS é pago.
 */
class SmsTestCode extends Command
{
    protected $signature = 'sms:test-code {celular : Celular com DDD de quem está testando}
        {--provedor=smsmais : smsmais ou comtele}
        {--vezes=1 : Quantos SMS mandar, um depois do outro (até 10)}';

    protected $description = 'Manda um código por SMS para um celular de verdade e mede quanto ele leva para chegar';

    public function handle(SmsService $sms): int
    {
        $phone = Phone::fromWaId((string) Phone::normalize((string) $this->argument('celular')));
        $provider = (string) $this->option('provedor');
        if (! isset(SmsProviders::PROVIDERS[$provider])) {
            $this->error('Provedor desconhecido. Use '.implode(' ou ', array_keys(SmsProviders::PROVIDERS)).'.');

            return self::FAILURE;
        }
        $label = SmsProviders::label($provider);
        $client = $sms->providers()->client($provider);
        if (! $client->configured()) {
            $this->error("Falta a chave da {$label}: Superadmin › SMS › Conexão ou o .env.");

            return self::FAILURE;
        }
        $seconds = $waits = [];
        $times = max(1, min(10, (int) $this->option('vezes')));
        foreach (range(1, $times) as $_) {
            $sms->providers()->resume($provider);
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $start = microtime(true);
            try {
                $message = $sms->sendNow(PhoneLogin::ACTION, $phone, ['codigo' => $code], test: true, prefer: $provider);
            } catch (RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            if ($message->provider !== $provider) {
                $this->error("A {$label} recusou, e o código foi pela reserva (".SmsProviders::label($message->provider).'). '.($message->attempts[0]['detail'] ?? ''));

                return self::FAILURE;
            }
            $this->line($message->status === 'uncertain'
                ? "A {$label} não respondeu a tempo: o SMS pode ter saído."
                : "Aceito pela {$label} em ".$this->since($start).' (envio '.($message->request_id ?? 'sem identificador').').');
            if ((string) $this->ask('Digite o código assim que ele chegar (só Enter se não chegar)') !== $code) {
                $this->warn('O código não chegou ou não é este.');

                continue;
            }
            $seconds[] = $took = microtime(true) - $start;
            $left = $client->supportsLookup() ? rescue(function () use ($sms, $message) {
                $sms->check($message->fresh());

                return $message->fresh()->sent_at;
            }, report: false) : null;
            if ($left) {
                $waits[] = max(0, (int) $message->created_at->diffInSeconds($left));
            }
            $this->info('Chegou e foi digitado em '.self::seconds($took).($left ? " (saiu da {$label} aos ".end($waits).' s)' : '').'.');
        }
        if (! $seconds) {
            return self::FAILURE;
        }
        if ($times > 1) {
            $this->info(count($seconds)." de {$times} chegaram, em média em ".self::seconds(array_sum($seconds) / count($seconds)).' (com o tempo de digitar)'
                .($waits ? "; saíram da {$label}, em média, aos ".self::seconds(array_sum($waits) / count($waits)) : '').'.');
        }

        return self::SUCCESS;
    }

    protected function since(float $start): string
    {
        return self::seconds(microtime(true) - $start);
    }

    protected static function seconds(float $seconds): string
    {
        return number_format($seconds, 1, ',', '.').' s';
    }
}
