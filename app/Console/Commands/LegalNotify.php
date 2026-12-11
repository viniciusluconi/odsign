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
    public const SUMMARY = 'Envio com IA (Anthropic), assinatura pelo WhatsApp (Meta) e fim do chat e do atendimento pelo WhatsApp.';

    public const LINES = [
        'Publicamos a versão 2.17 da Política de privacidade, do Acordo de tratamento de dados e dos Termos de uso do ODSign, em vigor desde 11/12/2026.',
        'Envio com IA: quando alguém da sua conta escolhe Enviar com IA ou Preencher com IA, o documento é lido por uma inteligência artificial da Anthropic, dos Estados Unidos, só para sugerir quem assina. O envio sem IA continua igual, e o administrador pode desligar as opções com IA em Configurações › Dados da empresa.',
        'Assinatura pelo WhatsApp: quando o remetente escolhe essa forma, quem assina recebe o documento no WhatsApp e assina pelos botões, com o CPF. Para isso, a Meta recebe o documento e o CPF digitado.',
        'O chat e o atendimento pelo WhatsApp foram encerrados: o suporte é pelo Fale conosco e pelo e-mail, e não lemos o que chega ao nosso número do WhatsApp.',
        'A Anthropic, para o envio com IA, e a Meta, para a assinatura pelo WhatsApp, estão na lista de suboperadores do Acordo. Se não concordar, fale conosco: você pode desligar a IA da conta ou cancelar o plano sem multa, com reembolso proporcional.',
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
