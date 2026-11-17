<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Integration;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\WhatsappMessage;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Superadmin › WhatsApp e › SMS organizados do mesmo jeito: a Conexão (credenciais saídas de Integrações, com os links
 * antigos levando para lá) e os Envios com falha (ação, destino mascarado, conta, código e motivo, por período).
 */
class ChannelPagesTest extends TestCase
{
    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sa = User::factory()->superadmin()->create();
        $this->actingAs($this->sa);
    }

    public function test_channel_credentials_live_in_the_conexao_tab_and_old_links_still_work(): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => ['token' => 'EAAG-TOKEN-SECRETO', 'waba_id' => '111', 'phone_number_id' => '222']]);

        $this->get(route('superadmin.integrations.index', ['tab' => 'whatsapp']))->assertRedirect(route('superadmin.whatsapp.index', ['tab' => 'conexao']));
        $this->get(route('superadmin.integrations.index', ['tab' => 'smsmais']))->assertRedirect(route('superadmin.sms.index', ['tab' => 'conexao']));
        $this->get(route('superadmin.integrations.index', ['tab' => 'sms']))->assertRedirect(route('superadmin.sms.index', ['tab' => 'conexao']));
        $this->get(route('superadmin.integrations.index', ['tab' => 'asaas']))->assertOk()->assertInertia(fn ($p) => $p->where('tab', 'asaas'));

        $this->get(route('superadmin.whatsapp.index', ['tab' => 'conexao']))->assertOk()->assertInertia(fn ($p) => $p->where('tab', 'conexao')
            ->where('connection.credentials.token', '••••RETO')->where('connection.credentials.waba_id', '111')->where('connection.env_available', false));
        $this->get(route('superadmin.sms.index', ['tab' => 'conexao']))->assertOk()->assertInertia(fn ($p) => $p->where('tab', 'conexao')->has('providers', 2)
            ->where('providers', fn ($list) => collect($list)->every(fn ($row) => array_key_exists('env_available', $row) && array_key_exists('webhook', $row))));
        // A lista de Integrações continua mostrando a situação deles (o resto das credenciais fica lá).
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.whatsapp.active', true)->missing('whatsappWebhookUrl')->missing('smsApis'));
    }

    public function test_failed_whatsapp_sends_list_the_meta_error_with_the_destination_masked(): void
    {
        Carbon::setTestNow('2026-11-17 15:00:00');
        $account = Account::factory()->create(['name' => 'Souza Advocacia']);
        $failed = WhatsappMessage::create(['account_id' => $account->id, 'action' => 'signing_invite', 'template_name' => 'odsign_convite', 'to' => '5511987654321', 'status' => 'failed', 'error_code' => '131026', 'error' => 'O número não pode receber mensagens.', 'failed_at' => now()->subHour()]);
        $old = WhatsappMessage::create(['action' => 'signing_reminder', 'to' => '5511912345678', 'status' => 'failed', 'error_code' => '131049', 'error' => 'Limite de marketing.']);
        WhatsappMessage::whereKey($old->id)->update(['created_at' => now()->subDays(40)]);
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511955554444', 'status' => 'skipped', 'error' => 'Cota do plano esgotada.']);
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511955553333', 'status' => 'delivered']);

        $this->get(route('superadmin.whatsapp.index', ['tab' => 'falhas']))->assertOk()->assertInertia(fn ($p) => $p->where('tab', 'falhas')
            ->where('failureFilters', ['failure' => 'failed', 'period' => '30d'])->has('failures.data', 1)
            ->where('failures.data.0.id', $failed->id)->where('failures.data.0.to', '+55 11 •••••-4321')->where('failures.data.0.code', '131026')
            ->where('failures.data.0.error', 'O número não pode receber mensagens.')->where('failures.data.0.account.name', 'Souza Advocacia')
            ->where('failures.data.0.template', 'odsign_convite')->where('failures.data.0.conversation_id', $failed->fresh()->conversation_id)
            ->where('failures.meta.total', 1));
        $this->get(route('superadmin.whatsapp.index', ['tab' => 'falhas', 'period' => 'all']))->assertInertia(fn ($p) => $p->has('failures.data', 2));
        $this->get(route('superadmin.whatsapp.index', ['tab' => 'falhas', 'period' => 'month']))->assertInertia(fn ($p) => $p->has('failures.data', 1)->where('failureFilters.period', 'month'));
        $this->get(route('superadmin.whatsapp.index', ['tab' => 'falhas', 'failure' => 'skipped']))->assertInertia(fn ($p) => $p->has('failures.data', 1)->where('failures.data.0.error', 'Cota do plano esgotada.'));
        $this->get(route('superadmin.whatsapp.index', ['tab' => 'falhas', 'period' => 'sempre', 'failure' => 'outra']))->assertInertia(fn ($p) => $p->where('failureFilters', ['failure' => 'failed', 'period' => '30d']));
    }

    public function test_failed_sms_sends_list_with_the_provider_reason(): void
    {
        $account = Account::factory()->create(['name' => 'Lima e Filhos']);
        SmsMessage::create(['account_id' => $account->id, 'action' => 'signing_invite', 'to' => '5511987654321', 'provider' => 'smsmais', 'status' => 'failed', 'provider_status' => 'REJECTED', 'error' => 'Número inválido.', 'failed_at' => now()]);
        SmsMessage::create(['action' => 'phone_verification', 'to' => '5511912345678', 'status' => 'canceled', 'error' => 'Cota do plano esgotada.']);
        SmsMessage::create(['action' => 'phone_verification', 'to' => '5511911112222', 'status' => 'delivered']);

        $this->get(route('superadmin.sms.index', ['tab' => 'falhas']))->assertOk()->assertInertia(fn ($p) => $p->has('failures.data', 1)
            ->where('failures.data.0.to', '+55 11 •••••-4321')->where('failures.data.0.code', 'REJECTED')->where('failures.data.0.error', 'Número inválido.')
            ->where('failures.data.0.provider', 'SMS Mais')->where('failures.data.0.account.name', 'Lima e Filhos'));
        $this->get(route('superadmin.sms.index', ['tab' => 'falhas', 'failure' => 'skipped']))->assertInertia(fn ($p) => $p->has('failures.data', 1)->where('failures.data.0.error', 'Cota do plano esgotada.'));
        // O Histórico continua com todos os SMS.
        $this->get(route('superadmin.sms.index', ['tab' => 'messages']))->assertInertia(fn ($p) => $p->where('messages.meta.total', 3));
    }
}
