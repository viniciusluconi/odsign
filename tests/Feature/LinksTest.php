<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FeatureManager;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Proofs\ProofPackage;
use App\Support\SiteLinks;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Nenhum link quebrado: os do app, os dos e-mails e mensagens (que saem das mesmas rotas) e os que ficam nos PDFs. */
class LinksTest extends TestCase
{
    use SendsEnvelopes;

    /** Páginas do site (fora deste repositório) para onde o app e os PDFs mandam a pessoa. Mudou aqui, confira lá. */
    protected const SITE_PAGES = ['/', '/termos-de-uso', '/privacidade', '/contato', '/ajuda/api'];

    /** Endereços de fora que podem ficar num PDF para sempre. */
    protected const PDF_HOSTS = ['www.planalto.gov.br', 'validar.iti.gov.br', 'freetsa.org', 'www.digicert.com'];

    public function test_every_route_named_in_the_screens_exists(): void
    {
        $known = collect(Route::getRoutes()->getRoutesByName())->keys();
        // Outros nomes com ponto que não são rota: funcionalidades e tipos de notificação.
        $other = collect(FeatureManager::CATALOG)->pluck('key')->merge(array_keys(NotificationCatalog::TYPES));
        $prefixes = $known->map(fn (string $name) => explode('.', $name)[0])->unique()->all();
        $missing = [];
        foreach (File::allFiles(resource_path('js')) as $file) {
            if (! in_array($file->getExtension(), ['vue', 'ts'], true)) {
                continue;
            }
            $code = $file->getContents();
            preg_match_all("/\\broute\\(\\s*'([^']+)'/", $code, $direct);
            // Arquivo que chama route() com uma variável: os nomes estão em algum texto entre aspas do próprio arquivo.
            preg_match('/\broute\(\s*[a-zA-Z_]/', $code) ? preg_match_all("/'([a-z0-9-]+(?:\\.[a-z0-9_-]+)+)'/", $code, $indirect) : $indirect = [1 => []];
            foreach ($direct[1] as $name) {
                $known->contains($name) ?: $missing[] = $file->getRelativePathname().': '.$name;
            }
            foreach (array_diff($indirect[1], $direct[1]) as $name) {
                if (in_array(explode('.', $name)[0], $prefixes, true) && ! $known->contains($name) && ! $other->contains($name)) {
                    $missing[] = $file->getRelativePathname().': '.$name;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }

    public function test_every_route_named_in_the_server_and_in_the_messages_exists(): void
    {
        $missing = [];
        foreach ([app_path(), resource_path('views'), base_path('routes'), base_path('bootstrap')] as $dir) {
            foreach (File::allFiles($dir) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                preg_match_all("/(?:(?<!->)\\broute|redirect\\(\\)->route|to_route|Notifier::url|[sS]ignedRoute|self::path)\\(\\s*'([a-z0-9_-]+(?:\\.[a-z0-9_-]+)*)'/", $file->getContents(), $m);
                foreach ($m[1] as $name) {
                    Route::has($name) ?: $missing[] = str_replace(base_path().'/', '', $file->getPathname()).': '.$name;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }

    public function test_site_pages_the_app_points_to_are_known(): void
    {
        $code = collect([app_path(), resource_path('js'), resource_path('views')])->flatMap(fn (string $dir) => File::allFiles($dir))
            ->filter(fn ($f) => in_array($f->getExtension(), ['php', 'vue', 'ts'], true))->map(fn ($f) => $f->getContents())->implode("\n");
        preg_match_all("/SiteLinks::url\\('([^']*)'/", $code, $links);
        preg_match_all("~\\\$site\\.'(/[a-z0-9/-]*)'~", $code, $built);
        $pages = collect([...$links[1], ...$built[1]])->map(fn (string $p) => '/'.ltrim($p, '/'))
            ->merge([SiteLinks::terms(), SiteLinks::privacy(), SiteLinks::contact('privacidade')])->map(fn (string $p) => parse_url($p, PHP_URL_PATH) ?: '/')->unique();

        $this->assertSame([], $pages->diff(self::SITE_PAGES)->values()->all());
    }

    public function test_links_inside_the_signed_document_and_the_certificate_open(): void
    {
        $envelope = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', 'bruno@teste.test')]);
        foreach (['ana@teste.test', 'bruno@teste.test'] as $email) {
            $this->signAs($this->tokenFrom($this->mailsTo($email)->first()));
        }
        $envelope->refresh();
        $this->assertSame('completed', $envelope->status);
        $package = app(ProofPackage::class);
        $seen = 0;
        foreach (['documento assinado' => $package->signed($envelope)['content'], 'comprovante' => Storage::disk('local')->get($envelope->certificate_path)] as $name => $pdf) {
            foreach ($this->pdfLinks($pdf) as $url) {
                $seen++;
                $host = (string) parse_url($url, PHP_URL_HOST);
                if ($host === config('site.domain')) {
                    $this->assertContains(parse_url($url, PHP_URL_PATH) ?: '/', self::SITE_PAGES, "{$name}: {$url}");
                } elseif (in_array($host, [config('site.verify_domain'), parse_url((string) config('app.url'), PHP_URL_HOST)], true)) {
                    $this->get($url)->assertOk();
                } else {
                    $this->assertContains($host, self::PDF_HOSTS, "{$name}: {$url}");
                    $this->assertStringStartsWith('https://', $url);
                }
            }
        }
        $this->assertGreaterThan(4, $seen);
    }

    /** @return list<string> endereços dos links de um PDF */
    protected function pdfLinks(string $pdf): array
    {
        $in = sys_get_temp_dir().'/'.uniqid('odt', true).'.pdf'; // no Ubuntu do CI, o qpdf só abre nomes terminados em .pdf
        file_put_contents($in, $pdf);
        $process = new Process(['qpdf', '--qdf', '--object-streams=disable', $in, '-']);
        $process->run();
        @unlink($in);
        $this->assertContains($process->getExitCode(), [0, 3], $process->getErrorOutput()); // 3: aberto com avisos
        preg_match_all('~/URI \((.*?)(?<!\\\\)\)~s', $process->getOutput(), $m);

        return array_values(array_unique(array_map(fn (string $u) => stripslashes($u), $m[1])));
    }
}
