<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\Partner;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Services\Reports\EnvelopeReport;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Planilhas CSV e Relatórios: saem todos os envelopes do filtro, com o contato de cada pessoa, o texto aparece como foi
 * escrito, e os dias são os do horário de Brasília.
 */
class SpreadsheetExportTest extends TestCase
{
    /** @return list<list<string>> as linhas do arquivo, como o Excel as lê */
    private function rows(string $csv): array
    {
        $this->assertStringStartsWith(Csv::BOM, $csv);
        $file = fopen('php://temp', 'w+');
        fwrite($file, substr($csv, 3));
        rewind($file);
        $rows = [];
        while (($row = fgetcsv($file, null, ';', '"', '')) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }

    private function envelope(User $user, array $attributes, array $recipients = []): Envelope
    {
        Tenant::set($user->account_id);
        $envelope = app(EnvelopeService::class)->createDraft($user);
        app(EnvelopeService::class)->syncRecipients($envelope, array_map(fn ($r) => $r + ['type' => 'signer', 'auth_method' => 'link'], $recipients), false);
        $envelope->forceFill($attributes)->save();
        Tenant::clear();

        return $envelope;
    }

    public function test_every_envelope_goes_out_in_the_order_of_the_list_and_in_blocks(): void
    {
        $user = User::factory()->create();
        $other = $this->envelope(User::factory()->create(), ['subject' => 'De outra conta']);
        $now = now()->startOfSecond();
        $ids = array_map(fn () => (string) Str::uuid7(), range(1, 6000));
        foreach (array_chunk($ids, 1000) as $block) {
            DB::table('envelopes')->insert(array_map(fn ($id) => ['id' => $id, 'account_id' => $user->account_id, 'sender_id' => $user->id, 'status' => 'completed', 'subject' => 'Contrato', 'created_at' => $now, 'updated_at' => $now], $block));
        }
        $loaded = [];
        DB::listen(function (QueryExecuted $q) use (&$loaded) {
            if (str_starts_with($q->sql, 'select * from "envelopes"')) {
                $loaded[] = count($q->bindings);
            }
        });
        rsort($ids);

        foreach ([route('envelopes.export', ['date' => 'all']), route('reports.export', ['days' => 7])] as $url) {
            $loaded = [];
            $response = $this->actingAs($user)->get($url)->assertOk();
            Tenant::clear(); // o arquivo sai depois do pedido
            $csv = $response->streamedContent();

            $this->assertSame($ids, array_column(array_slice($this->rows($csv), 1), 0), $url);
            $this->assertStringNotContainsString($other->id, $csv);
            $this->assertCount(12, $loaded, 'em blocos');
            $this->assertLessThanOrEqual(500, max($loaded));
        }
    }

    public function test_the_people_come_with_the_contact_they_receive_by(): void
    {
        $user = User::factory()->create();
        $this->envelope($user, ['subject' => 'Contrato'], [['name' => 'Ana', 'email' => 'ana@teste.test'], ['name' => 'Maria', 'phone' => '11987654321', 'channel' => 'whatsapp']]);

        foreach (['envelopes.export', 'reports.export'] as $route) {
            $this->assertSame('Ana <ana@teste.test>, Maria <+55 11 98765-4321>', $this->rows($this->actingAs($user)->get(route($route))->streamedContent())[1][5]);
        }
    }

    public function test_text_that_starts_like_a_formula_stays_text(): void
    {
        $user = User::factory()->create();
        $this->envelope($user, ['subject' => '=Contrato', 'category' => '@Vendas'], [['name' => '+Ana', 'email' => 'ana@teste.test']]);
        Tenant::set($user->account_id);
        $batch = EnvelopeBatch::create(['user_id' => $user->id, 'name' => 'Lote', 'status' => 'done']);
        $batch->rows()->create(['line' => 2, 'status' => 'failed', 'error' => '-Motivo', 'data' => ['people' => [['role' => '=Cliente', 'name' => 'Ana', 'channel' => 'email', 'email' => 'ana@teste.test']]]]);
        Partner::create(['name' => "\t=Parceiro", 'code' => 'PARCEIRO', 'commission_pct' => 10]);
        Tenant::clear();
        $row = fn (string $url, ?User $as = null) => $this->rows($this->actingAs($as ?? $user)->get($url)->assertOk()->streamedContent())[1];

        $this->assertSame(["'=Contrato", "'@Vendas", "'+Ana <ana@teste.test>"], array_values(array_intersect_key($row(route('envelopes.export')), [1 => 0, 3 => 0, 5 => 0])));
        $this->assertSame(["'=Cliente: Ana <ana@teste.test>", "'-Motivo"], array_values(array_intersect_key($row(route('batches.report', $batch)), [2 => 0, 5 => 0])));
        $this->assertSame("'\t=Parceiro", $row(route('superadmin.partners.export'), User::factory()->superadmin()->create())[0]);

        // Número continua número, e o texto comum não muda.
        $file = fopen('php://memory', 'w+');
        Csv::put($file, ['-1.234,56', '+10', 7, null, 'a-b', 'Fulano "Beltrano"; \\ fim']);
        rewind($file);
        $this->assertSame('-1.234,56;+10;7;;a-b;"Fulano ""Beltrano""; \\ fim"'."\n", stream_get_contents($file));
    }

    public function test_the_report_counts_the_days_of_brasilia(): void
    {
        $user = User::factory()->create();
        $at = fn (string $time) => Carbon::parse($time, 'America/Sao_Paulo')->utc();
        $this->travelTo($at('2026-12-10 22:30'));
        foreach (['2026-12-10 22:10', '2026-12-09 21:30', '2026-12-04 00:10', '2026-12-03 23:50'] as $time) {
            $this->envelope($user, ['status' => 'sent', 'sent_at' => $at($time), 'created_at' => $at($time)]);
        }

        $report = EnvelopeReport::build($user, 7);

        $this->assertSame(3, $report['totals']['sent'], 'o período começa à meia-noite daqui');
        $this->assertSame(['date' => '2026-12-10', 'sent' => 1, 'completed' => 0], $report['series'][6]);
        $this->assertSame(['date' => '2026-12-09', 'sent' => 1, 'completed' => 0], $report['series'][5]);
        $this->assertSame(['date' => '2026-12-04', 'sent' => 1, 'completed' => 0], $report['series'][0]);
    }

    /** Os totais, o gráfico e o CSV contam os mesmos dias, hoje e os anteriores, em todo período, no site e nos apps. */
    public function test_the_totals_the_chart_and_the_sheet_cover_the_same_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 12:00', 'America/Sao_Paulo')->utc());
        $user = User::factory()->create();
        for ($i = 0; $i <= 40; $i++) {
            $this->envelope($user, ['status' => $i % 2 ? 'sent' : 'completed', 'sent_at' => now()->subDays($i), 'completed_at' => $i % 2 ? null : now()->subDays($i), 'created_at' => now()->subDays($i)]);
        }
        [, $token] = ApiToken::issue($user, 'App do celular (Android)', 'device');

        foreach ([7 => [7, 4], 30 => [30, 15]] as $days => $expected) {
            $site = $this->actingAs($user)->get(route('reports.index', ['days' => $days]))->assertOk()->viewData('page')['props'];
            $this->assertSame($expected, [$site['totals']['sent'], $site['totals']['completed']], "{$days} dias");
            $this->assertSame($expected, [array_sum(array_column($site['series'], 'sent')), array_sum(array_column($site['series'], 'completed'))]);
            $this->assertCount($days, $site['series']);
            $this->assertCount($days, array_slice($this->rows($this->get(route('reports.export', ['days' => $days]))->streamedContent()), 1));
            $app = $this->withHeaders(['Authorization' => "Bearer {$token}"])->getJson("/api/app/reports?days={$days}")->assertOk()->json('data');
            $this->assertSame([$site['totals']['sent'], $site['series']], [$app['totals']['sent'], $app['series']]);
        }
    }
}
