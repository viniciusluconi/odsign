<?php

namespace Tests\Feature;

use App\Http\Middleware\ReadOnlyImpersonation;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** "Acessar como" só consulta: a equipe vê e não grava nada no lugar do cliente. */
class ReadOnlyImpersonationTest extends TestCase
{
    use RunsTheQueue, SendsEnvelopes;

    protected User $team;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = User::factory()->superadmin()->create();
        $this->client = User::factory()->create(['phone_verified_at' => now()]);
    }

    protected function enter(): void
    {
        $this->actingAs($this->team)->post(route('superadmin.impersonate', $this->client))->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->client);
    }

    public function test_every_route_that_changes_something_is_refused(): void
    {
        $this->enter();
        $writes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r) => in_array('web', $r->gatherMiddleware(), true)
            && ! array_intersect($r->methods(), ['GET', 'HEAD']) && ! $r->named(...ReadOnlyImpersonation::ALLOWED) && $r->getDomain() === null);
        $this->assertGreaterThan(100, $writes->count());
        $before = ActivityLog::count();
        foreach ($writes as $route) {
            Cache::flush(); // o limite por minuto vem antes
            $url = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $m[1] === 'envelope' ? (string) Str::uuid() : '1', $route->uri());
            // Um registro que não existe responde 404 antes, e o que é do Superadmin segue fechado: nada disso grava.
            $status = $this->json($route->methods()[0], $url)->getStatusCode();
            $this->assertContains($status, [403, 404], $route->methods()[0].' '.$route->uri());
        }
        $this->assertSame($before, ActivityLog::count());
        $this->assertAuthenticatedAs($this->client);
    }

    public function test_the_team_cannot_sign_send_void_delete_or_create_a_token_for_the_client(): void
    {
        $env = $this->sent($this->client, [$this->person('Cliente', $this->client->email), $this->person('Bia', 'bia@teste.test')]);
        $draft = $this->draft($this->client);
        $token = $this->tokenFrom($this->mailsTo($this->client->email)->last());
        $trail = $env->auditEvents()->count();
        $this->enter();

        foreach ([
            fn () => $this->post(route('envelopes.sign-now', $env)),
            fn () => $this->post(route('envelopes.void', $env), ['reason' => 'teste']),
            fn () => $this->delete(route('envelopes.destroy', $env)),
            fn () => $this->post(route('envelopes.store')),
            fn () => $this->post(route('settings.tokens.store'), ['name' => 'da equipe']),
            fn () => $this->post(route('settings.signature.save'), ['type' => 'typed', 'text' => 'X']),
            fn () => $this->sendFromScreen($draft, [$this->person('Caio', 'caio@teste.test')]),
            // Nem pelo link do convite: só de abrir, a trilha diria que o cliente viu o documento.
            fn () => $this->get(route('signing.show', $token)),
            fn () => $this->post(route('signing.finish', $token)),
        ] as $i => $try) {
            $this->assertSame(403, $try()->getStatusCode(), "tentativa {$i}");
        }
        // Na tela, a pessoa continua onde estava e lê o motivo.
        $this->from(route('envelopes.show', $env))->post(route('envelopes.void', $env), ['reason' => 'teste'], ['X-Inertia' => 'true'])
            ->assertRedirect(route('envelopes.show', $env))->assertSessionHas('error', ReadOnlyImpersonation::MESSAGE);
        $this->assertSame(['sent', 'created', 0, 2, $trail], [$env->fresh()->status, $draft->fresh()->status, ApiToken::count(), Envelope::withoutGlobalScopes()->count(), $env->auditEvents()->count()]);

        // Ver e baixar, sim: quem baixou foi a equipe, e a trilha não diz que foi o cliente.
        $this->get(route('envelopes.show', $env))->assertOk();
        $this->get(route('settings.plan'))->assertOk();
        $this->get(route('envelopes.download', [$env, 'original']))->assertOk();
        $this->assertSame($trail, $env->auditEvents()->count());
        $this->assertSame([$this->team->id, $this->client->account_id], array_values(ActivityLog::where('action', 'envelope_downloaded')->sole()->only(['impersonator_id', 'account_id'])));

        // Sair continua funcionando, e fora dele tudo volta a valer.
        $this->post(route('impersonate.stop'))->assertSessionHas('success');
        $this->assertAuthenticatedAs($this->team);
        $this->actingAs($this->client->fresh())->post(route('envelopes.void', $env), ['reason' => 'Dados errados'])->assertSessionHasNoErrors();
        $this->assertSame('voided', $env->fresh()->status);
    }
}
