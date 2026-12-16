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
    public const SUMMARY = 'Entrada na conta conferida pelo Firebase Authentication, do Google.';

    public const LINES = [
        'Publicamos a versão 2.18 da Política de privacidade do ODSign, em vigor desde 16/12/2026. O Acordo de tratamento de dados e os Termos de uso não mudaram.',
        'A entrada no site e nos apps do ODSign passa a ser conferida pelo Firebase Authentication, do Google. Para isso, o Google guarda de cada usuário o e-mail, o nome, o hash da senha (nunca a senha em si) e o vínculo com o Google ou a Apple, quando usado, e recebe o endereço IP e os dados do navegador ou do aparelho a cada entrada.',
        'Nada muda no jeito de entrar: a senha de cada pessoa continua a mesma. O celular, a empresa, o CPF ou CNPJ e os dados dos envelopes não vão ao Google por essa entrada.',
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
