<?php

namespace Tests\Concerns;

use App\Models\Integration;
use App\Services\IntegrationConfigurator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

/** Fila de verdade (tabela jobs), com um processo só e as opções da produção, e o e-mail pela API da Hostinger simulada. */
trait RunsTheQueue
{
    protected function useQueue(): void
    {
        config(['queue.default' => 'database']);
    }

    /**
     * O que já está na hora de sair; o que volta para a fila espera a próxima chamada. Limite de memória folgado: com o de
     * 128 MB, o processo da suíte inteira pararia a fila no primeiro job.
     */
    protected function work(): void
    {
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => 'codes,default,slow,webhooks', '--tries' => 3, '--sleep' => 0, '--memory' => 4096]);
    }

    /** Integração de e-mail Hostinger ligada, sem o Mail::fake do TestCase: o e-mail passa pelo transporte (Http::fake). */
    protected function hostingerMail(array $credentials = []): void
    {
        Integration::create(['type' => 'mail', 'active' => true, 'credentials' => $credentials + [
            'driver' => 'hostinger', 'api_token' => 'tok', 'mailbox_id' => 'cx1', 'address' => 'noreply@odsign.test', 'from_name' => 'ODSign',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        Mail::swap(Mail::getFacadeRoot()->manager);
    }
}
