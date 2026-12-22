<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SigningTestLinks;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/** Links públicos de teste do documento pessoal e da selfie com documento (docs/modulos/auth-document.md). */
class SigningTestLinksCommand extends Command
{
    protected $signature = 'signing:test-links {remetente : E-mail do usuário em nome de quem os envelopes de teste saem}';

    protected $description = 'Cria (ou mostra de novo) os links de teste do documento pessoal e da selfie com documento';

    public function handle(SigningTestLinks $links): int
    {
        Tenant::clear();
        $sender = User::where('email', mb_strtolower(trim((string) $this->argument('remetente'))))->where('status', 'active')->first();
        if (! $sender?->account_id) {
            $this->error('Não há usuário ativo com este e-mail.');

            return self::FAILURE;
        }
        try {
            $urls = $links->ensure($sender);
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }
        $this->line('Documento pessoal:    '.$urls['document']);
        $this->line('Selfie com documento: '.$urls['selfie']);

        return self::SUCCESS;
    }
}
