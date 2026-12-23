<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\EnvelopeCertificate;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Storage\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Links públicos de teste do documento pessoal e da selfie, com o Começar de novo (App\Services\SigningTestLinks). */
class SigningTestLinksTest extends TestCase
{
    /** @return array{0: string, 1: Recipient} token e destinatário do link de teste da forma pedida */
    protected function link(User $sender, string $kind): array
    {
        $code = Artisan::call('signing:test-links', ['remetente' => $sender->email]);
        $output = Artisan::output();
        $this->assertSame(0, $code, $output);
        $this->assertSame(2, preg_match_all('#/assinar/([A-Za-z0-9]+)#', $output, $m), $output);
        $token = $m[1][$kind === 'document' ? 0 : 1];

        return [$token, Recipient::findByToken($token)];
    }

    protected function photo(string $side): UploadedFile
    {
        $im = imagecreatetruecolor(1200, 760);
        imagefill($im, 0, 0, imagecolorallocate($im, 40, 38, 36));
        imagefilledrectangle($im, 54, 34, 1146, 726, imagecolorallocate($im, 214, 232, 214));
        $ink = imagecolorallocate($im, 25, 30, 40);
        for ($y = 110; $y < 670; $y += 42) {
            for ($x = 100; $x < 1100; $x += 30) {
                imagefilledrectangle($im, $x, $y, $x + 13, $y + 18, $ink);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'card').'.jpg';
        imagejpeg($im, $path, 90);

        return new UploadedFile($path, "{$side}.jpg", 'image/jpeg', null, true);
    }

    protected function sign(string $token): void
    {
        $this->post(route('signing.consent', $token));
        $this->postJson(route('signing.tax-id', $token), ['tax_id' => '529.982.247-25'])->assertOk();
        foreach (['front', 'back'] as $side) {
            $this->post(route('signing.identity.store', $token), ['side' => $side, 'document_type' => 'rg', 'image' => $this->photo($side)], ['Accept' => 'application/json'])
                ->assertOk()->assertJson(['accepted' => true]);
        }
        $this->post(route('signing.finish', $token))->assertSessionHasNoErrors();
    }

    public function test_command_creates_one_link_per_camera_method_and_prints_the_same_links_again(): void
    {
        Mail::fake();
        $sender = User::factory()->create();
        [$token, $r] = $this->link($sender, 'document');
        [$selfie, $s] = $this->link($sender, 'selfie');

        $this->assertSame([['document'], ['selfie']], [$r->authMethods(), $s->authMethods()]);
        $this->assertSame(2, Envelope::withoutGlobalScopes()->where('test_link', true)->count(), 'rodar de novo não cria outros');
        $this->assertTrue($r->requiresTaxId());
        $this->assertTrue($r->share_token_expires_at->gt(now()->addDays(360)));
        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('testLink', true)->where('state', 'sign')->where('auth.method', 'document'));
        $this->get(route('signing.show', $selfie))->assertInertia(fn ($p) => $p->where('testLink', true)->where('auth.method', 'selfie'));

        $this->assertSame(1, Artisan::call('signing:test-links', ['remetente' => 'ninguem@teste.test']));
    }

    public function test_restart_erases_the_round_and_the_same_link_signs_again_without_any_notice(): void
    {
        Mail::fake();
        $sender = User::factory()->create();
        [$token, $r] = $this->link($sender, 'document');
        $base = "envelopes/{$sender->account_id}/{$r->envelope_id}";
        $disk = app(DocumentStorage::class)->disk();
        $before = $disk->allFiles($base);
        Cache::put("identity-blur:{$r->id}:front", 2, 3600);
        Cache::put("identity-selfie-card:{$r->id}", 2, 3600);

        foreach ([1, 2] as $round) {
            $this->get(route('signing.show', $token))->assertOk();
            $this->sign($token);
            $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('state', 'completed')->where('testLink', true));
            $this->assertGreaterThan(count($before), count($disk->allFiles($base)));
            $this->get(route('signing.download', [$token, 'certificate']))->assertOk();
            $this->assertSame(1, EnvelopeCertificate::count());

            $this->post(route('signing.restart', $token))->assertRedirect(route('signing.show', $token));

            $this->assertSame(0, IdentityDocument::where('recipient_id', $r->id)->count());
            $this->assertSame(0, EnvelopeCertificate::count(), 'o comprovante desta rodada não existe mais');
            $this->assertEqualsCanonicalizing($before, $disk->allFiles($base), 'só o documento enviado fica guardado');
            $this->assertNull(Cache::get("identity-blur:{$r->id}:front"));
            $this->assertNull(Cache::get("identity-selfie-card:{$r->id}"));
            $this->assertEqualsCanonicalizing(['created', 'sent', 'sent'], AuditEvent::where('envelope_id', $r->envelope_id)->pluck('action')->all());
            $e = $r->envelope()->withoutGlobalScopes()->first();
            $this->assertSame(['sent', null, null, null], [$e->status, $e->completed_at, $e->final_document_path, $e->final_sha256]);
            $this->assertSame(0, $e->proofs()->withoutGlobalScopes()->count());
            $fresh = $r->fresh();
            $this->assertSame(['sent', null, null, null, null], [$fresh->status, $fresh->tax_id, $fresh->consent_at, $fresh->signed_at, $fresh->signed_ip]);
        }
        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('state', 'sign')->where('needsConsent', true)->where('auth.document.front', null)->where('taxId.value', null));

        Mail::assertNothingOutgoing();
        $this->assertSame(0, UserNotification::query()->count());
    }

    public function test_restart_works_after_declining_and_waits_for_the_signed_document(): void
    {
        Mail::fake();
        [$token, $r] = $this->link(User::factory()->create(), 'selfie');
        $this->get(route('signing.show', $token));
        $this->post(route('signing.decline', $token), ['reason' => 'Teste'])->assertSessionHasNoErrors();
        $this->post(route('signing.restart', $token))->assertSessionHasNoErrors();
        $this->assertSame(['sent', null], [$r->fresh()->status, $r->fresh()->decline_reason]);

        // Assinado e ainda sem o documento final: recomeçar tiraria as fotos da conclusão em andamento.
        $r->fresh()->update(['status' => 'signed']);
        $this->post(route('signing.restart', $token))->assertSessionHasErrors('restart');
        $this->assertSame('signed', $r->fresh()->status);
    }

    public function test_real_envelopes_have_no_restart(): void
    {
        [, $r] = $this->link(User::factory()->create(), 'document');
        $r->envelope()->withoutGlobalScopes()->first()->update(['test_link' => false]);
        $token = $r->issueToken();
        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('testLink', false));
        $this->post(route('signing.restart', $token))->assertNotFound();
        $this->post(route('signing.restart', Str::random(11)))->assertNotFound();
    }
}
