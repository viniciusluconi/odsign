<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\ShortUrl;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MakesShortLinks;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Endereço, número ou texto fora do formato é "não encontrado", erro no campo ou o mais parecido com o que a pessoa quis,
 * nunca falha do servidor. O SQLite aceita quase tudo: no PostgreSQL (TEST_PGSQL_DATABASE) é que cada caso é recusado.
 */
class OddInputTest extends TestCase
{
    use MakesShortLinks, SendsEnvelopes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->superadmin()->create());
        $this->linksOn();
    }

    /** O pedido num ponto de retorno: no PostgreSQL, uma consulta recusada abortaria a transação do teste. */
    protected function answer(string $method, string $uri): int
    {
        DB::beginTransaction();
        try {
            return $this->call($method, $uri)->getStatusCode();
        } finally {
            DB::rollBack();
        }
    }

    public function test_a_key_that_is_not_a_number_is_not_found(): void
    {
        foreach (['abc', '99999999999999999999', '1.5', '-1'] as $key) {
            foreach (['GET /superadmin/contas/%s', 'GET /superadmin/usuarios/%s', 'DELETE /superadmin/planos/%s', 'DELETE /superadmin/planos/cupons/%s', 'DELETE /superadmin/planos/parceiros/%s',
                'POST /superadmin/cobrancas/%s/pagar', 'POST /superadmin/sistema/versoes/%s/cancelar', 'POST /superadmin/sistema/provas/%s/reemitir', 'POST /superadmin/sms/mensagens/%s/consultar',
                'DELETE /superadmin/whatsapp/modelos/%s', 'POST /superadmin/integracoes/oauth/%s/ativo', 'GET /contratar/%s', 'GET /email/descadastrar/%s/envelope.viewed', 'GET /criar-senha/%s/'.str_repeat('a', 32),
                'GET /confirmar-email/%s/'.str_repeat('a', 32), 'POST /confirmar-email/%s/'.str_repeat('a', 32), 'DELETE /assinar/abc/documentos-pedidos/%s',
                'DELETE /links-curtos/%s', 'POST /superadmin/links-curtos/%s/bloqueio'] as $route) {
                [$method, $uri] = explode(' ', sprintf($route, $key));
                $this->assertSame(404, $this->answer($method, $uri), "{$method} {$uri}");
            }
        }
    }

    public function test_a_filter_or_a_list_of_ids_out_of_the_format_never_breaks_the_screen(): void
    {
        foreach (['contas?q[]=a&view[]=a', 'usuarios?q[]=a&role[]=a', 'atividades?q[]=a&type[]=a', 'cobrancas?q[]=a&period[]=a', 'sms?tab=messages&q[]=a&provider[]=a', 'whatsapp?tab=falhas&period[]=a', 'origem?period[]=a', 'links-curtos?q[]=a&view[]=a', 'buscar?q[]=a'] as $list) {
            $this->assertSame(200, $this->answer('GET', '/superadmin/'.$list), $list);
        }
        foreach (['abc', '99999999999999999999'] as $value) {
            $this->assertSame(200, $this->answer('GET', '/superadmin/contas?plan='.$value));
            foreach (['superadmin.accounts.bulk' => 'suspend', 'superadmin.users.bulk' => 'block'] as $route => $action) {
                $this->post(route($route), ['action' => $action, 'ids' => [$value]])->assertSessionHasErrors('ids.0');
            }
            $this->post(route('superadmin.billing.one-off'), ['account_id' => $value])->assertSessionHasErrors('account_id');
        }
    }

    public function test_a_list_in_place_of_a_filter_never_breaks_the_envelopes(): void
    {
        foreach (['folder[]=1', 'category[]=1', 'sender[]=me', 'date[]=1', 'q[]=a', 'sort[]=a&dir[]=a', 'lote[]=1', 'status[0][x]=sent', 'status=sent', 'status[]=inprogress'] as $filter) {
            $this->assertSame(200, $this->answer('GET', '/envelopes?'.$filter), $filter);
            $this->assertSame(200, $this->answer('GET', '/envelopes/exportar?'.$filter), $filter);
        }
    }

    public function test_accents_from_an_old_windows_address_still_find_and_a_null_character_is_dropped(): void
    {
        $account = Account::factory()->create(['name' => 'Prestação de Serviços']);
        $found = fn (string $q) => collect($this->get('/superadmin/contas?q='.$q)->assertOk()->viewData('page')['props']['accounts']['data'])->pluck('id')->all();
        $this->assertSame([$account->id], $found('Presta%E7%E3o'));
        $this->assertSame([$account->id], $found('Presta%C3%A7%C3%A3o'));
        $this->assertSame([$account->id], $found('Presta%00%E7%E3o'));

        // Pelo formulário, pelo nome do arquivo e pelo navegador, que fica na sessão e na trilha.
        $this->withHeader('User-Agent', "Navegador Portugu\xEAs\0")->put(route('superadmin.accounts.update', $account), ['name' => "Constru\xE7\xE3o Civil"])->assertSessionHasNoErrors();
        $this->assertSame('Construção Civil', $account->fresh()->name);
        $this->assertSame('Navegador Português', request()->userAgent());
        $envelope = Envelope::forceCreate(['account_id' => auth()->user()->account_id, 'sender_id' => auth()->id(), 'status' => 'created']);
        $file = new UploadedFile(base_path('tests/Fixtures/contrato-teste.pdf'), "contrato de presta\xE7\xE3o.pdf", 'application/pdf', null, true);
        $this->postJson(route('documents.store', $envelope), ['files' => [$file]])->assertOk();
        $this->assertSame('contrato de prestação.pdf', $envelope->documents()->sole()->name);
    }

    /** Todas as rotas, com uma lista no lugar de cada texto: a resposta é um aviso, nunca a tela de erro do servidor. */
    public function test_a_list_in_place_of_a_text_breaks_no_route(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $sent = $this->sent($admin, [$this->person('Ana', 'ana@teste.test'), $this->person('Bia', 'bia@teste.test')]);
        $partner = Partner::create(['name' => 'Parceiro', 'code' => 'PARCEIRO', 'commission_pct' => 10, 'status' => 'active']);
        $ids = ['envelope' => $sent->id, 'token' => $sent->recipients[0]->shareToken(), 'recipient' => $sent->recipients[0]->id, 'document' => $sent->documents[0]->id, 'account' => $admin->account_id, 'user' => $admin->id, 'partner' => $partner->id,
            'link' => ShortUrl::create(['account_id' => $admin->account_id, 'user_id' => $admin->id, 'code' => 'promocao', 'custom' => true, 'url' => 'https://exemplo.com.br/'])->id];
        $keys = 'email password password_confirmation current_password token code name phone tax_id reason message client_id client_secret grant_type refresh_token q page per_page filter sort dir state credential nonce '
            .'plan plan_id coupon value type action ids signature typed company url events role subject files folder_id mode kind period tab view date category sender status channel recipients documents fields send items '
            .'ending price blocked link_cap short_links account_id user_id modules admin_email admin_name document notes description discount_pct commission_pct starts_at timezone settings credentials text body';
        $body = array_fill_keys(explode(' ', $keys), ['x' => ['y']]);
        $people = ['ninguém' => null, 'administrador' => $admin, 'Superadmin' => auth()->user(), 'API' => ApiToken::issue($admin, 'teste')[1], 'app' => ApiToken::issue($admin, 'App do celular (iPhone)', 'device')[1]];
        foreach (Route::getRoutes() as $route) {
            $url = '/'.preg_replace_callback('/\{([^}?:]+)[^}]*\}/', fn ($m) => (string) ($ids[$m[1]] ?? 1), $route->uri());
            foreach ($people as $who => $as) {
                if (is_string($as) !== str_starts_with($route->uri(), 'api/') && $as) {
                    continue;
                }
                foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                    DB::beginTransaction();
                    auth()->forgetGuards();
                    $this->flushSession();
                    $as instanceof User && $this->actingAs($as->fresh());
                    $status = $this->flushHeaders()->withHeaders(is_string($as) ? ['Authorization' => "Bearer {$as}", 'Accept' => 'application/json'] : [])->call($method, $url, $body)->getStatusCode();
                    DB::rollBack();
                    $this->assertTrue($status < 500 || $status === 503, "{$who}: {$method} {$url} respondeu {$status}");
                }
            }
        }
    }

    public function test_a_list_in_place_of_a_phone_number_is_an_error_in_the_field(): void
    {
        $this->post(route('contacts.store'), ['name' => 'Ana', 'phone' => ['11987654321']])->assertSessionHasErrors('phone');
        $this->put(route('superadmin.users.update', User::factory()->create()), ['name' => 'Ana', 'phone' => ['11987654321']])->assertSessionHasErrors('phone');
    }

    public function test_the_empty_ones_stay_at_the_end_of_the_list_in_any_order(): void
    {
        $user = auth()->user();
        foreach (['Ana' => 'Acme', 'Bia' => null, 'Caio' => 'Zeta', 'Davi' => null] as $name => $company) {
            Contact::forceCreate(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => $name, 'email' => strtolower($name).'@x.test', 'company' => $company]);
        }
        $names = fn (string $dir) => collect($this->get(route('contacts.index', ['sort' => 'company', 'dir' => $dir]))->viewData('page')['props']['contacts']['data'])->pluck('name')->all();
        $this->assertSame([['Ana', 'Caio', 'Bia', 'Davi'], ['Caio', 'Ana', 'Bia', 'Davi']], [$names('asc'), $names('desc')]);

        // Superadmin › Contas por Última atividade: quem nunca entrou fica depois de quem entrou.
        $plan = Plan::factory()->create();
        foreach (['Nunca A' => null, 'Ontem' => now()->subDay(), 'Agora' => now(), 'Nunca B' => null] as $name => $at) {
            $account = Account::factory()->create(['name' => $name, 'plan_id' => $plan->id]);
            User::factory()->create(['account_id' => $account->id])->forceFill(['last_login_at' => $at])->saveQuietly();
        }
        $order = collect($this->get(route('superadmin.accounts.index', ['sort' => 'activity', 'plan' => $plan->id]))->viewData('page')['props']['accounts']['data'])->pluck('name')->all();
        $this->assertSame(['Agora', 'Ontem'], array_slice($order, 0, 2));
    }
}
