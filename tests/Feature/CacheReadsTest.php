<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Setting;
use App\Models\User;
use App\Services\FeatureManager;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** O cache fica no banco: configurações e funcionalidades são lidas dele uma vez por requisição, e a mudança vale na hora. */
class CacheReadsTest extends TestCase
{
    public function test_a_page_does_not_read_the_same_cache_over_and_over(): void
    {
        config(['cache.default' => 'database']);
        $this->actingAs(User::factory()->create())->get(route('envelopes.index'))->assertOk();
        $this->app->forgetScopedInstances();
        $keys = [];
        DB::listen(function ($query) use (&$keys) {
            if (str_starts_with($query->sql, 'select * from "cache"')) {
                array_push($keys, ...$query->bindings);
            }
        });

        $this->get(route('envelopes.index'))->assertOk();

        foreach (['settings.all', 'features.data'] as $key) {
            $this->assertCount(1, array_filter($keys, fn ($read) => str_ends_with((string) $read, $key)), $key);
        }
    }

    public function test_a_change_is_valid_at_once(): void
    {
        Setting::put('exemplo.chave', 'antes');
        $this->assertSame('antes', Setting::get('exemplo.chave'));
        Setting::put('exemplo.chave', 'depois');
        $this->assertSame('depois', Setting::get('exemplo.chave'));

        $features = app(FeatureManager::class);
        $user = User::factory()->create();
        Feature::where('key', 'docx_conversion')->update(['default_enabled' => true]);
        $features->flush();
        $before = $features->enabled('docx_conversion', $user);
        Feature::where('key', 'docx_conversion')->update(['default_enabled' => ! $before]);
        $features->flush();
        $this->assertNotSame($before, $features->enabled('docx_conversion', $user));
    }
}
