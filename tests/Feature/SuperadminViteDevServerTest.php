<?php

namespace Tests\Feature;

use App\Http\Middleware\SuperadminViteDevServer;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class SuperadminViteDevServerTest extends TestCase
{
    private string $storage;

    /** @var resource|null */
    private $server = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Pasta própria: o storage real pode ter o vite.hot do HMR ligado na VPS.
        $this->storage = sys_get_temp_dir().'/ods-hmr-'.uniqid();
        File::ensureDirectoryExists($this->storage.'/framework');
        $this->app->useStoragePath($this->storage);
        File::put(storage_path(SuperadminViteDevServer::HOT_FILE), 'https://app.odsign.test');
        $this->server = stream_socket_server('tcp://127.0.0.1:0');
        config(['hosting.hmr.key' => str_repeat('k', 32), 'hosting.hmr.server' => stream_socket_get_name($this->server, false)]);
    }

    protected function tearDown(): void
    {
        if ($this->server) {
            fclose($this->server);
        }
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    public function test_superadmin_gets_the_dev_server_in_the_app_and_in_the_superadmin_with_the_cookie(): void
    {
        $this->withVite();
        $sa = User::factory()->create(['is_superadmin' => true, 'role' => 'admin']);

        foreach ([route('home'), route('superadmin.dashboard')] as $url) {
            $this->actingAs($sa)->get($url)->assertOk()
                ->assertSee('https://app.odsign.test/@vite/client', false)
                ->assertPlainCookie(SuperadminViteDevServer::COOKIE, str_repeat('k', 32));
        }
    }

    public function test_everyone_else_stays_on_the_build_and_loses_a_leftover_cookie(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($user)->withUnencryptedCookie(SuperadminViteDevServer::COOKIE, 'velho')->get(route('home'))->assertOk();
        $this->assertNotSame(storage_path(SuperadminViteDevServer::HOT_FILE), Vite::hotFile());
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === SuperadminViteDevServer::COOKIE);
        $this->assertTrue($cookie?->isCleared());
    }

    public function test_superadmin_stays_on_the_build_without_the_key_or_with_the_server_down(): void
    {
        $sa = User::factory()->create(['is_superadmin' => true, 'role' => 'admin']);

        config(['hosting.hmr.key' => 'curta']);
        $this->actingAs($sa)->get(route('home'))->assertOk()->assertCookieMissing(SuperadminViteDevServer::COOKIE);

        $this->assertNotSame(storage_path(SuperadminViteDevServer::HOT_FILE), Vite::hotFile());

        config(['hosting.hmr.key' => str_repeat('k', 32)]);
        fclose($this->server);
        $this->server = null;
        $this->actingAs($sa)->get(route('home'))->assertOk()->assertCookieMissing(SuperadminViteDevServer::COOKIE);
        $this->assertNotSame(storage_path(SuperadminViteDevServer::HOT_FILE), Vite::hotFile());
    }
}
