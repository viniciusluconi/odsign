<?php

namespace App\Console\Commands;

use App\Services\Auth\PhoneLogin;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use App\Support\Phone;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Teste dos códigos da conta por SMS num celular de verdade (docs/integracoes/sms.md, "Testar com um número real"), antes de
 * ligar a rota nova para alguém: o PHONE_OTP_PROVIDER vale comtele só neste comando. Mede do pedido até a pessoa digitar o
 * código e, com o webhook já cadastrado, até a entrega confirmada. O código só aparece no celular. Cada SMS é pago.
 */
class SmsTestCode extends Command
{
    protected $signature = 'sms:test-code {celular : Celular com DDD de quem está testando}
        {--vezes=1 : Quantos SMS mandar, um depois do outro (até 10)}';

    protected $description = 'Manda um código pela Comtele para um celular de verdade e mede quanto ele leva para chegar';

    public function handle(SmsService $sms): int
    {
        $phone = Phone::fromWaId((string) Phone::normalize((string) $this->argument('celular')));
        config(['services.phone_otp.provider' => SmsProviders::OTP]);
        if (! $sms->providers()->client(SmsProviders::OTP)->configured()) {
            $this->error('Falta a chave da Comtele: COMTELE_API_KEY no .env ou Superadmin › SMS › Conexão.');

            return self::FAILURE;
        }
        $seconds = [];
        $times = max(1, min(10, (int) $this->option('vezes')));
        foreach (range(1, $times) as $_) {
            $sms->providers()->resume(SmsProviders::OTP);
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $start = microtime(true);
            try {
                $message = $sms->sendNow(PhoneLogin::ACTION, $phone, ['codigo' => $code], test: true);
            } catch (RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            if ($message->provider !== SmsProviders::OTP) {
                $this->error('A Comtele recusou, e o código foi pela reserva ('.SmsProviders::label($message->provider).'). '.($message->attempts[0]['detail'] ?? ''));

                return self::FAILURE;
            }
            $this->line($message->status === 'uncertain'
                ? 'A Comtele não respondeu a tempo: o SMS pode ter saído.'
                : 'Aceito pela Comtele em '.$this->since($start).' (envio '.($message->request_id ?? 'sem identificador').').');
            if ((string) $this->ask('Digite o código assim que ele chegar (só Enter se não chegar)') !== $code) {
                $this->warn('O código não chegou ou não é este.');

                continue;
            }
            $seconds[] = microtime(true) - $start;
            $delivered = $message->fresh()?->delivered_at;
            $this->info('Chegou e foi digitado em '.$this->since($start).'.'.($delivered ? ' Entrega confirmada em '.(int) $message->created_at->diffInSeconds($delivered).' s.' : ''));
        }
        if (! $seconds) {
            return self::FAILURE;
        }
        if ($times > 1) {
            $this->info(count($seconds)." de {$times} chegaram, em média em ".number_format(array_sum($seconds) / count($seconds), 1, ',', '.').' s (com o tempo de digitar).');
        }

        return self::SUCCESS;
    }

    protected function since(float $start): string
    {
        return number_format(microtime(true) - $start, 1, ',', '.').' s';
    }
}
