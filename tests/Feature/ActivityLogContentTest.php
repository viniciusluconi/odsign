<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Integration;
use App\Models\Partner;
use App\Models\User;
use App\Services\Auth\Totp;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Atividades: toda ação da equipe deixa quem, quando e o que mudou, e nenhum registro guarda senha, chave, token ou hash. */
class ActivityLogContentTest extends TestCase
{
    protected User $sa;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        $this->sa = User::factory()->superadmin()->create();
        $this->client = User::factory()->create(['name' => 'Ana']);
    }

    /** @return Collection<int, ActivityLog> o que $do registrou */
    protected function logged(callable $do): Collection
    {
        $last = (int) ActivityLog::max('id');
        $do();

        return ActivityLog::where('id', '>', $last)->orderBy('id')->get();
    }

    protected function person(array $changes): array
    {
        return array_replace(['name' => 'Ana', 'email' => $this->client->email, 'account_id' => $this->client->account_id, 'role' => 'admin', 'status' => 'active'], $changes);
    }

    public function test_each_action_of_the_team_leaves_a_record(): void
    {
        $this->actingAs($this->sa);
        $asaas = fn (array $credentials) => $this->put(route('superadmin.integrations.update', 'asaas'), ['active' => true, 'credentials' => $credentials]);
        $asaas(['api_key' => 'aact_ANTIGA1234', 'environment' => 'sandbox']);
        $actions = [
            'updated password' => fn () => $this->put(route('superadmin.users.update', $this->client), $this->person(['password' => 'senha-nova'])),
            'sessions_ended' => fn () => $this->post(route('superadmin.users.sessions', $this->client)),
            'sessions_ended ' => fn () => $this->post(route('superadmin.users.bulk'), ['action' => 'logout', 'ids' => [$this->client->id]]),
            'password_link_sent' => fn () => $this->post(route('superadmin.users.reset-link', $this->client)),
            'updated credentials' => fn () => $asaas(['api_key' => 'aact_NOVA5678', 'environment' => 'sandbox']),
            'setting_changed mail.from_address' => fn () => $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign', 'mail_from_address' => 'avisos@odsign.test']),
            'setting_changed billing.sms_reminders' => fn () => $this->put(route('superadmin.billing.reminders'), ['before_enabled' => true, 'before_days' => [3], 'overdue_enabled' => false, 'overdue_days' => []]),
            'setting_changed sms.providers.disabled' => fn () => $this->put(route('superadmin.sms.providers.update'), ['order' => ['smsmais'], 'disabled' => ['smsmais']]),
            'setting_changed sms.strip_accents' => fn () => $this->put(route('superadmin.sms.settings'), ['strip_accents' => false]),
            'channel_resumed' => fn () => $this->post(route('superadmin.sms.providers.resume', 'smsmais')),
            'created' => fn () => $this->post(route('superadmin.sms.actions.enable')),
            'updated body' => fn () => $this->put(route('superadmin.sms.actions.update', 'signing_code'), ['active' => true, 'body' => 'Seu token: {{codigo}}']),
            'setting_changed whatsapp.session_text' => fn () => $this->put(route('superadmin.whatsapp.session-text'), ['enabled' => true]),
            'channel_resumed ' => fn () => $this->post(route('superadmin.whatsapp.qr.resume')),
            'channel_disconnected' => fn () => $this->post(route('superadmin.whatsapp.qr.logout')),
        ];
        foreach ($actions as $expected => $do) {
            [$action, $field] = explode(' ', $expected.' ');
            $log = $this->logged($do)->first(fn (ActivityLog $l) => $l->action === $action && ($field === '' || isset($l->changes[$field])));
            $this->assertNotNull($log, $expected);
            $this->assertSame($this->sa->id, $log->user_id, $expected);
        }

        // Salvar sem mudar nada não vira registro.
        $this->assertCount(0, $this->logged(fn () => $this->put(route('superadmin.sms.settings'), ['strip_accents' => false])));
    }

    public function test_only_the_name_of_a_secret_is_recorded(): void
    {
        // Ativar as duas etapas tem o próprio registro, sem o segredo nem os hashes dos códigos de recuperação.
        $logs = $this->logged(function () {
            $this->actingAs($this->client)->post(route('settings.two-factor.start'), ['password' => 'password']);
            $this->post(route('settings.two-factor.confirm'), ['code' => Totp::code(session('two_factor.setup')['secret'])])->assertSessionHasNoErrors();
        });
        $this->assertSame(['two_factor_enabled'], $logs->pluck('action')->all());

        $this->actingAs($this->sa);
        $log = $this->logged(fn () => $this->put(route('superadmin.users.update', $this->client), $this->person(['password' => 'senha-nova'])))->firstWhere('action', 'updated');
        $this->assertSame(['password' => 'alterado'], $log->changes);

        $save = fn (array $credentials) => $this->put(route('superadmin.integrations.update', 'asaas'), ['active' => true, 'credentials' => $credentials]);
        $save(['api_key' => 'aact_ANTIGA1234', 'environment' => 'sandbox', 'webhook_token' => 'TOKENDOWEBHOOK']);
        $log = $this->logged(fn () => $save(['api_key' => 'aact_NOVA5678', 'environment' => 'production', 'webhook_token' => '••••HOOK']))->sole();
        $this->assertSame(['credentials' => 'api_key, environment'], $log->changes);
        $this->assertSame('aact_NOVA5678', Integration::where('type', 'asaas')->sole()->credential('api_key'));

        // CPF e CNPJ com parte oculta.
        $log = $this->logged(fn () => $this->client->account->update(['document' => '12345678000195']))->sole();
        $this->assertSame(['document' => '12.345.•••/••••-95'], $log->changes);
        $partner = Partner::create(['name' => 'Parceiro', 'code' => 'PARC', 'commission_pct' => 10, 'status' => 'active']);
        $this->assertSame(['document' => '•••.982.247-••'], $this->logged(fn () => $partner->update(['document' => '52998224725']))->sole()->changes);

        $everything = json_encode(ActivityLog::pluck('changes'));
        foreach (['senha-nova', 'NOVA5678', 'ANTIGA1234', 'TOKENDOWEBHOOK', $this->client->fresh()->two_factor_secret, $this->client->fresh()->password] as $secret) {
            $this->assertStringNotContainsString(trim((string) json_encode($secret), '"'), (string) $everything);
        }
    }

    public function test_signing_in_never_says_that_the_password_changed(): void
    {
        // O hash guardado tem outro custo e é refeito na entrada, com a mesma senha.
        DB::table('users')->where('id', $this->client->id)->update(['password' => $old = password_hash('password', PASSWORD_BCRYPT, ['cost' => 5])]);
        $logs = $this->logged(fn () => $this->post(route('login'), ['email' => $this->client->email, 'password' => 'password'])->assertSessionHasNoErrors());
        $this->assertAuthenticatedAs($this->client);
        $this->assertNotSame($old, $this->client->fresh()->password);
        $this->assertTrue(Hash::check('password', $this->client->fresh()->password));
        $this->assertSame(['login'], $logs->pluck('action')->all());
    }

    public function test_a_long_description_is_cut_and_the_record_stays(): void
    {
        foreach ([$this->client, $this->sa] as $user) {
            $user->update(['name' => str_repeat('Maria Aparecida ', 9)]);
        }
        $log = $this->logged(fn () => $this->actingAs($this->sa)->post(route('superadmin.impersonate', $this->client)))->firstWhere('action', 'impersonate_start');
        $this->assertNotNull($log);
        $this->assertStringEndsWith('…', $log->description);
        $this->assertLessThanOrEqual(255, mb_strlen($log->description));
    }

    /** As configurações da conta guardam também a origem do cadastro: no registro vai só o que mudou. */
    public function test_a_change_in_the_settings_records_only_what_changed(): void
    {
        $account = $this->client->account;
        $account->update(['settings' => ['signup' => ['origin' => ['click' => ['gclid' => 'CLIQUE']]], 'reminders' => ['days' => 3], 'timezone' => 'x']]);
        $log = $this->logged(fn () => $account->update(['settings' => ['signup' => ['origin' => ['click' => ['gclid' => 'CLIQUE']]], 'reminders' => ['days' => 5]]]))->sole();
        $this->assertSame(['settings' => ['reminders' => ['days' => 5], 'timezone' => null]], $log->changes);
    }

    public function test_the_migration_hides_the_secrets_of_old_records(): void
    {
        $row = fn (string $type, array $changes) => DB::table('activity_log')->insertGetId(['action' => 'updated', 'target_type' => $type, 'target_id' => '1', 'changes' => json_encode($changes), 'created_at' => now()]);
        $user = $row('User', ['two_factor_secret' => 'eyJpdiI6cifrado', 'two_factor_recovery_codes' => '["abc"]', 'name' => 'Ana']);
        $account = $row('Account', ['document' => '12.345.678/0001-95', 'name' => 'Empresa']);
        $masked = $row('Account', ['document' => '12.345.•••/••••-95']);
        $envelope = $row('Envelope', ['status' => 'voided']);

        (require database_path('migrations/2026_12_23_900010_hide_secrets_in_activity_log.php'))->up();

        $this->assertSame(['two_factor_secret' => 'alterado', 'two_factor_recovery_codes' => 'alterado', 'name' => 'Ana'], ActivityLog::find($user)->changes);
        $this->assertSame(['document' => '12.345.•••/••••-95', 'name' => 'Empresa'], ActivityLog::find($account)->changes);
        $this->assertSame(['document' => '12.345.•••/••••-95'], ActivityLog::find($masked)->changes);
        $this->assertSame(['status' => 'voided'], ActivityLog::find($envelope)->changes);
    }
}
