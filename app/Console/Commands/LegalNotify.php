<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Mobile\ReviewAccount;
use App\Services\Notifications\AccountAlerts;
use App\Services\Notifier;
use App\Services\SignupService;
use App\Support\LegalInfo;
use Illuminate\Console\Command;

/**
 * Aviso de mudança da Política de privacidade e do Acordo de tratamento de dados aos administradores (Política, seção
 * 16; docs/legal): o e-mail e o sino (`account.legal_changed`), uma vez por pessoa e por versão. Roda sozinho na
 * migração da versão publicada (2026_12_11_140000_go_live_ai_whatsapp_signing) e pode ser repetido sem duplicar o sino;
 * o e-mail só sai de novo com --resend. A conta de demonstração da Apple fica de fora.
 */
class LegalNotify extends Command
{
    protected $signature = 'legal:notify {--dry-run : Só conta quem receberia} {--resend : Manda o e-mail também a quem já recebeu o sino desta versão}';

    protected $description = 'Avisa os administradores da versão nova da Política de privacidade e do Acordo de tratamento de dados';

    /** Texto da versão atual (LegalInfo::VERSION). */
    public const SUMMARY = 'Os códigos por SMS da sua conta passam a ser enviados pela Comtele.';

    public const LINES = [
        'Publicamos a versão 2.18.3 da Política de privacidade do ODSign, em vigor desde 25/12/2026. Nesta versão, o Acordo de tratamento de dados e os Termos de uso não mudaram.',
        'Os códigos por SMS da sua conta (para entrar, confirmar o celular e criar uma nova senha) passam a ser gerados e conferidos por nós e enviados pela Comtele, que recebe só o número do celular e o texto do SMS. Se ela não conseguir enviar, o código sai pela SMS Mais.',
        'Os códigos de quem assina os envelopes continuam como antes.',
        'Se tiver dúvidas, fale conosco pelo canal de privacidade indicado na Política.',
    ];

    public function handle(Notifier $notifier, AccountAlerts $alerts): int
    {
        $version = LegalInfo::VERSION;
        $privacy = app(SignupService::class)->privacyUrl();
        $sent = 0;
        Account::query()->orderBy('id')->each(function (Account $account) use ($notifier, $alerts, $version, $privacy, &$sent) {
            $admins = User::where('account_id', $account->id)->where('role', 'admin')->where('status', 'active')
                ->where('email', '!=', ReviewAccount::EMAIL)->get();
            if ($admins->isEmpty()) {
                return;
            }
            foreach ($admins as $admin) {
                $already = UserNotification::where('user_id', $admin->id)->where('type', 'account.legal_changed')->where('group_key', "legal:{$version}")->exists();
                if ($already && ! $this->option('resend')) {
                    continue;
                }
                $sent++;
                if (! $this->option('dry-run')) {
                    $notifier->plain($admin->email, 'Mudança na Política de privacidade do ODSign', 'Política de privacidade '.$version, self::LINES, $privacy ? 'Ler a Política de privacidade' : null, $privacy);
                }
            }
            if (! $this->option('dry-run')) {
                $alerts->legalChanged($account, $version, self::SUMMARY);
            }
        });
        $this->info(($this->option('dry-run') ? 'Receberiam' : 'Avisados').": {$sent} administradores (versão {$version}).");

        return self::SUCCESS;
    }
}
