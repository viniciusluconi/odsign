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

    /** O que já está na hora de sair; o que volta para a fila espera a próxima chamada. */
    protected function work(): void
    {
        // --memory: na suíte inteira, o processo dos testes passa dos 128 MB em que o worker para depois de um job.
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--memory' => 4096, '--queue' => 'default,slow', '--tries' => 3, '--sleep' => 0]);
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
