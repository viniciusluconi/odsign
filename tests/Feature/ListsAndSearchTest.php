<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ContactBook;
use App\Services\EnvelopeService;
use App\Support\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Listas e pesquisas: cada registro aparece uma vez só ao percorrer as páginas, a pesquisa acha a pessoa como em Contatos no
 * site, no cabeçalho, nos apps e na API, e os filtros da lista só mostram o que a pessoa pode ver.
 */
class ListsAndSearchTest extends TestCase
{
    /** @return array<string, string> cabeçalhos com o token da pessoa */
    private function token(User $user, string $kind = 'personal'): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.ApiToken::issue($user, 'Teste', $kind)[1]];
    }

    private function draft(User $user, array $attributes, ?array $recipient = null, bool $template = false): Envelope
    {
        Tenant::set($user->account_id);
        $envelope = app(EnvelopeService::class)->createDraft($user, $template);
        $envelope->update($attributes);
        if ($recipient) {
            app(EnvelopeService::class)->syncRecipients($envelope, [$recipient + ['type' => 'signer', 'auth_method' => 'link']], false);
        }
        Tenant::clear();

        return $envelope;
    }

    private function batch(User $user, string $name): EnvelopeBatch
    {
        Tenant::set($user->account_id);
        $batch = EnvelopeBatch::create(['user_id' => $user->id, 'name' => $name, 'status' => 'done']);
        Tenant::clear();

        return $batch;
    }

    // ---------------------------------------------------------------- páginas

    /** @return array<string, array{string, string}> */
    public static function lists(): array
    {
        return [
            'API, envelopes' => ['/api/v1/envelopes?per_page=20', 'data'],
            'API, modelos' => ['/api/v1/templates?per_page=20', 'data'],
            'apps, envelopes' => ['/api/app/envelopes?per_page=20', 'data'],
            'apps, modelos' => ['/api/app/templates?', 'data'],
            'site, envelopes' => ['/envelopes?per_page=25&date=all', 'envelopes.data'],
            'site, envelopes pela situação' => ['/envelopes?per_page=25&date=all&sort=status&dir=asc', 'envelopes.data'],
            'site, modelos' => ['/modelos?', 'templates.data'],
        ];
    }

    #[DataProvider('lists')]
    public function test_walking_the_pages_brings_each_one_once(string $url, string $data): void
    {
        $user = User::factory()->create();
        $template = str_contains($url, 'templates') || str_contains($url, 'modelos');
        // Como num envio em massa: muitos envelopes com a mesma última alteração.
        $now = now()->startOfSecond();
        $ids = collect(range(1, 90))->map(fn () => (string) Str::uuid())->shuffle();
        DB::table('envelopes')->insert($ids->map(fn ($id, $i) => ['id' => $id, 'account_id' => $user->account_id, 'sender_id' => $user->id, 'is_template' => $template, 'status' => 'created', 'subject' => "Contrato {$i}", 'template_name' => $template ? "Modelo {$i}" : null, 'created_at' => $now, 'updated_at' => $now])->all());
        $headers = str_starts_with($url, '/api/v1') ? $this->token($user) : (str_starts_with($url, '/api/app') ? $this->token($user, 'device') : []);
        if (! $headers) {
            $this->actingAs($user);
        }

        $seen = collect();
        // No site são 4 páginas: a seguinte abre a última de novo (ListPage), e não uma lista vazia, como na API.
        for ($page = 1; $page <= ($headers ? 5 : 4); $page++) {
            $res = $this->get("{$url}&page={$page}", $headers)->assertOk();
            $rows = data_get($headers ? $res->json() : $res->viewData('page')['props'], $data);
            $seen = $seen->concat(array_column($rows, 'id'));
        }

        $this->assertCount(90, $seen);
        $this->assertSame([], $ids->diff($seen)->values()->all(), 'nenhum fica de fora');
        $this->assertSame([], $seen->duplicates()->values()->all(), 'nenhum se repete');
    }

    /** O SQLite devolve sempre a mesma ordem; no PostgreSQL, só o desempate garante. Por isso, a ordem é conferida na consulta. */
    public function test_every_paged_list_breaks_ties_by_id(): void
    {
        $user = User::factory()->create();
        $super = User::factory()->superadmin()->create();
        // Uma linha em cada lista: vazia, a página não consulta nada.
        $this->draft($user, ['subject' => 'Contrato']);
        $this->draft($user, ['template_name' => 'Modelo'], template: true);
        Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Ana']);
        $this->batch($user, 'Lote');
        $subscription = Subscription::create(['account_id' => $user->account_id, 'plan_id' => Plan::factory()->create()->id, 'status' => 'active', 'value' => 10]);
        Payment::create(['account_id' => $user->account_id, 'subscription_id' => $subscription->id, 'value' => 10, 'due_date' => '2026-12-05', 'status' => 'pending']);
        SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'queued']);
        $orders = [];
        DB::listen(function (QueryExecuted $q) use (&$orders) {
            if (preg_match('/ order by (.+) limit \d+ offset \d+$/', $q->sql, $m)) {
                $orders[] = $m[1];
            }
        });
        $visit = function (User $as, string $url) use (&$orders) {
            $orders = [];
            $this->app['auth']->forgetGuards();
            $this->actingAs($as)->get($url)->assertOk();
            $this->assertNotSame([], $orders, "{$url}: sem lista paginada");
            foreach ($orders as $order) {
                $this->assertMatchesRegularExpression('/"id" (asc|desc)$/', $order, $url);
            }
        };

        foreach (['/envelopes', '/modelos', '/contatos', '/envios-em-massa'] as $url) {
            $visit($user, $url);
        }
        foreach (['superadmin.accounts.index', 'superadmin.users.index', 'superadmin.billing.index', 'superadmin.activity', 'superadmin.sms.index'] as $name) {
            $visit($super, route($name));
        }
        foreach (['name', 'login', 'users', 'activity'] as $sort) {
            $visit($super, route('superadmin.accounts.index', ['sort' => $sort]));
            $visit($super, route('superadmin.users.index', ['sort' => $sort]));
        }
    }

    // ---------------------------------------------------------------- pesquisa

    public function test_envelopes_are_found_by_the_person_as_in_contacts(): void
    {
        $user = User::factory()->create();
        $joao = $this->draft($user, ['subject' => 'Contrato de Locação 100%'], ['name' => 'João D’Ávila Souza', 'email' => 'cliente@teste.test']);
        $other = $this->draft($user, ['subject' => 'Contrato 1000'], ['name' => 'Joana Prado', 'email' => 'joana@teste.test']);
        $this->draft($user, ['subject' => 'Procuração'], ['name' => 'Bia Lima', 'email' => 'bia@teste.test']);
        $search = [
            'site' => fn (string $q) => array_column($this->actingAs($user)->get('/envelopes?'.http_build_query(['q' => $q]))->assertOk()->viewData('page')['props']['envelopes']['data'], 'id'),
            'cabeçalho' => fn (string $q) => array_column($this->actingAs($user)->getJson(route('search', ['q' => $q]))->assertOk()->json('envelopes'), 'id'),
            'apps' => fn (string $q) => array_column($this->getJson('/api/app/envelopes?'.http_build_query(['q' => $q]), $this->token($user, 'device'))->assertOk()->json('data'), 'id'),
        ];
        foreach ($search as $where => $find) {
            foreach (['joao', 'JOÃO', 'souza joão', 'davila' => false, "d'avila", 'd’ávila', 'locacao contrato', '100%', $joao->id] as $text => $found) {
                [$text, $found] = is_bool($found) ? [$text, $found] : [$found, true];
                if ($where === 'apps' && $text === $joao->id) {
                    continue; // o app não mostra o ID
                }
                $this->assertSame($found ? [$joao->id] : [], $find($text), "{$where}: {$text}");
            }
            // % e _ são texto, e não "qualquer coisa".
            $this->assertSame([], $find('jo_o'), $where);
            $this->assertSame([], $find('%%'), $where);
            // Uma letra só também filtra (na busca do cabeçalho, a partir de duas).
            $this->assertEqualsCanonicalizing($where === 'cabeçalho' ? [] : [$joao->id, $other->id], $find('0'), $where);
        }
    }

    public function test_templates_are_found_by_the_words_of_the_name_or_the_description(): void
    {
        $user = User::factory()->create();
        $template = $this->draft($user, ['template_name' => 'Locação residencial', 'template_description' => 'Com fiança e 2 testemunhas'], template: true);
        $this->draft($user, ['template_name' => 'Procuração'], template: true);
        $search = [
            'site' => fn (string $q) => array_column($this->actingAs($user)->get('/modelos?'.http_build_query(['q' => $q]))->assertOk()->viewData('page')['props']['templates']['data'], 'id'),
            'cabeçalho' => fn (string $q) => array_column($this->actingAs($user)->getJson(route('search', ['q' => $q]))->assertOk()->json('templates'), 'id'),
            'API' => fn (string $q) => array_column($this->getJson('/api/v1/templates?'.http_build_query(['q' => $q]), $this->token($user))->assertOk()->json('data'), 'id'),
            'apps' => fn (string $q) => array_column($this->getJson('/api/app/templates?'.http_build_query(['q' => $q]), $this->token($user, 'device'))->assertOk()->json('data'), 'id'),
        ];
        foreach ($search as $where => $find) {
            foreach (['locacao', 'residencial locação', 'fianca'] as $text) {
                $this->assertSame([$template->id], $find($text), "{$where}: {$text}");
            }
            $this->assertSame([], $find('locacao%residencial'), $where);
        }
    }

    /** O endereço pode trazer qualquer coisa no lugar do texto: a lista abre, sem resultado. */
    public function test_a_search_text_that_is_not_text_does_not_break_the_list(): void
    {
        $user = User::factory()->create();
        $this->draft($user, ['subject' => 'Ávila'], ['name' => 'Ana', 'email' => 'ana@teste.test']);
        foreach (['/envelopes', '/modelos', '/contatos', '/contatos/buscar', '/buscar'] as $path) {
            foreach (['q=%E1vila', 'q[]=ana', 'q=ana%00'] as $query) {
                $url = ($path === '/buscar' ? route('search') : url($path)).'?'.$query;
                $this->actingAs($user)->get($url, ['Accept' => $path === '/buscar' ? 'application/json' : '*/*'])->assertOk();
            }
        }
        foreach (['/api/app/envelopes', '/api/app/templates', '/api/app/contacts', '/api/v1/templates'] as $path) {
            $this->getJson("{$path}?q=%E1vila", $this->token($user, str_starts_with($path, '/api/app') ? 'device' : 'personal'))->assertOk();
        }
    }

    public function test_the_apostrophe_the_phone_types_is_the_same_name(): void
    {
        $user = User::factory()->create();
        $contact = Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Ana D’Ávila', 'email' => 'ana@teste.test']);

        foreach (["Ana D'Ávila", 'ANA D’AVILA', 'Ana D‘Ávila'] as $name) {
            $this->assertSame($contact->id, app(ContactBook::class)->match($user->account_id, $name, 'ana@teste.test', null)?->id, $name);
        }
        $this->assertNull(app(ContactBook::class)->match($user->account_id, 'Ana Davila', 'ana@teste.test', null));
    }

    // ---------------------------------------------------------------- filtros

    public function test_the_filters_only_show_what_the_person_can_see(): void
    {
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $this->draft($admin, ['subject' => 'Do administrador', 'category' => 'Diretoria']);
        $this->draft($sender, ['subject' => 'Do remetente', 'category' => 'Vendas']);
        $batch = $this->batch($admin, 'Modelo do administrador');
        $props = fn (User $as): array => $this->actingAs($as)->get("/envelopes?lote={$batch->id}")->assertOk()->viewData('page')['props'];

        $this->assertSame([['Vendas'], null], [collect($props($sender)['categories'])->all(), $props($sender)['batch']]);
        $this->assertSame([['Diretoria', 'Vendas'], 'Modelo do administrador'], [collect($props($admin)['categories'])->all(), $props($admin)['batch']]);
    }
}
