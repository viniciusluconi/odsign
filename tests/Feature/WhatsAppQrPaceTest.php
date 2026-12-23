<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\WhatsappMessage;
use App\Services\Notifications\QueuedNotices;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Ritmo do número conectado por QR Code, com a fila de verdade e um processo só: entre dois avisos que saem passa o intervalo
 * configurado (20 a 40 s), também quando vários vencem juntos.
 */
class WhatsAppQrPaceTest extends TestCase
{
    use RunsTheQueue, SendsEnvelopes;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->freezeTime();
        $this->useQueue();
        $this->whatsappReady();
        $i = Integration::where('type', 'whatsapp_qr')->first();
        $i->update(['credentials' => ['min_interval' => 20] + $i->credentials]);
        app(QrConnection::class)->forget();
    }

    protected function invites(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            app(WhatsAppService::class)->queue('signing_invite', '5511980'.str_pad((string) $i, 6, '0', STR_PAD_LEFT), ['nome' => "Pessoa {$i}", 'documento' => 'Contrato', 'link' => 'abcdefghijk']);
        }
    }

    /**
     * Roda a fila até o último aviso sair.
     *
     * @return array{0: list<int>, 1: list<string>, 2: int} segundos entre um envio e o seguinte, celulares na ordem e quantas vezes um job rodou
     */
    protected function drain(): array
    {
        $runs = 0;
        while ($next = DB::table('jobs')->min('available_at')) {
            $this->travelTo(Carbon::createFromTimestamp(max((int) $next, now()->timestamp)));
            $runs += DB::table('jobs')->where('available_at', '<=', now()->timestamp)->count();
            $this->work();
        }
        $sent = WhatsappMessage::where('status', 'accepted')->orderBy('sent_at')->get();
        $at = $sent->map(fn ($m) => $m->sent_at->timestamp)->all();

        return [array_map(fn ($a, $b) => $b - $a, array_slice($at, 0, -1), array_slice($at, 1)), $sent->pluck('to')->all(), $runs];
    }

    protected function assertPace(int $n): void
    {
        [$gaps, $order, $runs] = $this->drain();
        $this->assertCount($n, $order, 'todos saem');
        $this->assertGreaterThanOrEqual(20, min($gaps));
        $this->assertLessThanOrEqual(45, array_sum($gaps) / count($gaps), 'sem andar mais devagar que o ritmo');
        $this->assertLessThanOrEqual($n * 5, $runs, 'e sem acordar a fila à toa');
    }

    public function test_normal_queue_keeps_the_pace(): void
    {
        $this->invites(30);
        $this->assertPace(30);
    }

    public function test_after_the_queue_stopped(): void
    {
        $this->invites(40);
        $this->travel(2)->hours();
        $this->assertPace(40);
        // Quem esperava há mais tempo sai antes.
        $first = WhatsappMessage::orderBy('sent_at')->limit(10)->pluck('id');
        $this->assertLessThan(20, $first->max() - WhatsappMessage::min('id'));
    }

    public function test_after_a_temporary_block(): void
    {
        app(QrConnection::class)->remember(['paused_until' => now()->addHours(6)->toIso8601String(), 'pause_reason' => 'bloqueio']);
        $this->invites(40);
        $this->assertPace(40);
    }

    /** O bloqueio acabou antes do previsto e a equipe clica em Retomar agora: o que dormia até o fim da pausa sai já, no mesmo ritmo. */
    public function test_resuming_wakes_the_waiting_invites(): void
    {
        app(QrConnection::class)->remember(['paused_until' => now()->addHours(20)->toIso8601String(), 'pause_reason' => 'bloqueio']);
        $this->invites(10);
        $this->travel(1)->hours();
        $this->work();
        $this->assertSame(0, WhatsappMessage::where('status', 'accepted')->count());
        $start = now()->copy();
        app(QrConnection::class)->resume();

        $this->assertPace(10);
        $this->assertLessThan(10, $start->diffInMinutes(WhatsappMessage::max('sent_at')));
    }

    public function test_after_the_session_came_back(): void
    {
        app(QrConnection::class)->remember(['status' => 'FAILED']);
        $this->invites(40);
        for ($m = 0; $m < 60; $m++) {
            $this->travel(1)->minutes();
            $this->work();
        }
        $this->assertSame(0, WhatsappMessage::where('status', 'accepted')->count());
        app(QrConnection::class)->remember(['status' => 'WORKING']);
        [$gaps, $order] = $this->drain();
        $this->assertCount(40, $order);
        $this->assertGreaterThanOrEqual(20, min($gaps));
    }

    /** Lembrete automático que esperou a vez até a noite: sai às 8h. O convite e o Lembrar saem a qualquer hora. */
    public function test_an_automatic_reminder_does_not_leave_the_queue_at_night(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 21:00', Dates::tz())->utc());
        foreach ([QueuedNotices::SCHEDULED, QueuedNotices::REMINDER, QueuedNotices::INVITE] as $i => $notice) {
            app(WhatsAppService::class)->queue('signing_reminder', "551198000000{$i}", ['nome' => 'Ana', 'documento' => 'Contrato', 'link' => 'abcdefghijk'], [], $notice);
        }
        $this->drain();
        $this->assertSame(['02 08', '01 21', '01 21'], WhatsappMessage::orderBy('id')->get()->map(fn ($m) => Dates::local($m->sent_at)->format('d H'))->all());
    }
}
