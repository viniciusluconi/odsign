<?php

namespace App\Services\Docs;

use App\Services\Ai\AiProvider;
use App\Services\Help\HelpCenter;
use App\Support\Brand;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Referência do produto para o assistente do WhatsApp, gerada a partir do código do app: uma página por área (telas,
 * botões e campos com o rótulo exato, regras, limites, mensagens de erro e o que fazer), em linguagem de cliente e
 * sem detalhes internos. Fica em resources/assistant/referencia (com o manifesto das fontes) e não é publicada.
 *
 * build() refaz só as áreas cujo código mudou (hash das fontes e da versão do roteiro). A geração é uso do próprio
 * operador sobre o código dele: roda pela conexão escolhida em Integrações › Anthropic (API key ou assinatura Claude
 * pelo Claude Code). Responder clientes com o resultado é sempre pela API (SupportAssistant).
 */
class ProductReference
{
    /** Muda quando o roteiro de geração muda (força refazer tudo). */
    public const PROMPT_VERSION = 1;

    /** Área => título e arquivos de origem (caminhos relativos à raiz do projeto, aceitam curingas). */
    public const AREAS = [
        'inicio-e-navegacao' => ['title' => 'Início, menu e busca', 'files' => ['resources/js/Pages/Home.vue', 'resources/js/Layouts/AppLayout.vue', 'resources/js/Layouts/WorkspaceLayout.vue', 'resources/js/Components/WorkspaceAppearance.vue', 'resources/js/Components/GlobalSearch.vue', 'app/Http/Controllers/HomeController.php', 'app/Http/Controllers/SearchController.php']],
        'envelopes-lista' => ['title' => 'Lista de envelopes, pastas e ações em lote', 'files' => ['resources/js/Pages/Envelopes/Index.vue', 'resources/js/Components/ui/UiPageTabs.vue', 'resources/js/Components/ui/UiPagination.vue', 'resources/js/Components/EnvelopeActions.ts', 'resources/js/Components/EnvelopeFilterFields.vue', 'resources/js/Components/EnvelopePeriodFilter.vue', 'resources/js/Components/VoidDialog.vue', 'app/Http/Controllers/FolderController.php', 'app/Http/Controllers/EnvelopeController.php']],
        'envelope-preparar' => ['title' => 'Preparar e enviar um envelope', 'files' => ['resources/js/Pages/Envelopes/Prepare.vue', 'app/Services/EnvelopeService.php', 'app/Http/Controllers/DocumentController.php']],
        'envelope-detalhes' => ['title' => 'Detalhes do envelope: acompanhar, reenviar, corrigir, anular e baixar', 'files' => ['resources/js/Pages/Envelopes/Show.vue', 'resources/js/Components/Proofs/*.vue', 'app/Services/Proofs/ProofPackage.php', 'app/Http/Controllers/EnvelopeController.php']],
        'modelos' => ['title' => 'Modelos de envelope', 'files' => ['resources/js/Pages/Templates/Index.vue', 'app/Http/Controllers/TemplateController.php']],
        'contatos' => ['title' => 'Contatos', 'files' => ['resources/js/Pages/Contacts/Index.vue', 'app/Http/Controllers/ContactController.php', 'app/Services/ContactBook.php']],
        'relatorios' => ['title' => 'Relatórios', 'files' => ['resources/js/Pages/Reports/Index.vue', 'app/Http/Controllers/ReportController.php']],
        'perfil-e-assinatura' => ['title' => 'Meu perfil, assinatura salva e comunicações', 'files' => ['resources/js/Pages/Settings/Profile.vue', 'resources/js/Pages/Settings/Signature.vue', 'resources/js/Pages/Settings/Security.vue', 'resources/js/Components/SignatureAdopt.vue', 'app/Http/Controllers/SettingsController.php']],
        'conta-e-usuarios' => ['title' => 'Dados da conta e usuários', 'files' => ['resources/js/Pages/Settings/Account.vue', 'resources/js/Pages/Settings/Users.vue', 'app/Http/Controllers/SettingsController.php']],
        'plano-e-cobranca' => ['title' => 'Plano, contratação e cobranças', 'files' => ['resources/js/Pages/Settings/Plan.vue', 'resources/js/Components/Plans/*.vue', 'resources/js/Pages/Settings/Checkout.vue', 'app/Http/Controllers/CheckoutController.php', 'app/Services/Billing/BillingService.php']],
        'api-e-webhooks' => ['title' => 'API: tokens de acesso e webhooks de saída', 'files' => ['resources/js/Pages/Settings/Api.vue', 'resources/js/Components/Settings/*.vue', 'app/Http/Controllers/SettingsController.php', 'app/Http/Middleware/AuthenticateToken.php']],
        'assinar-documento' => ['title' => 'Assinar um documento recebido', 'files' => ['resources/js/Pages/Signing/Show.vue', 'resources/js/Components/Signing/*.vue', 'app/Http/Controllers/SigningController.php', 'app/Services/SigningService.php']],
        'entrar-cadastro-senha' => ['title' => 'Entrar, criar conta, recuperar a senha e confirmar o celular', 'files' => ['resources/js/Pages/Auth/*.vue', 'app/Http/Controllers/Auth/*.php', 'app/Http/Controllers/SignupController.php', 'app/Services/SignupService.php']],
        'verificar-documento' => ['title' => 'Verificar um documento assinado', 'files' => ['resources/js/Pages/Verify.vue', 'app/Http/Controllers/VerifyController.php']],
        'avisos-e-mensagens' => ['title' => 'Avisos por e-mail, WhatsApp e SMS', 'files' => ['app/Services/Notifier.php', 'app/Services/WhatsApp/WhatsAppActions.php', 'app/Services/Sms/SmsActions.php']],
        'notificacoes' => ['title' => 'Notificações (sino do cabeçalho) e preferências', 'files' => ['resources/js/Components/Notifications/*.vue', 'resources/js/Pages/Notifications/Index.vue', 'resources/js/Pages/Settings/Notifications.vue', 'app/Services/Notifications/NotificationCatalog.php', 'app/Http/Controllers/NotificationController.php']],
        'planos-limites-funcionalidades' => ['title' => 'Planos, limites e funcionalidades', 'files' => ['app/Services/FeatureManager.php', 'app/Models/Plan.php', 'app/Models/Account.php', 'app/Services/Billing/PlanCatalog.php', 'config/plans.php']],
    ];

    /** Tamanho máximo das fontes de uma área (caracteres) e de cada arquivo. */
    protected const MAX_AREA_CHARS = 260_000;

    protected const MAX_FILE_CHARS = 90_000;

    public function __construct(protected ?string $dir = null, protected ?string $root = null)
    {
        $this->dir ??= resource_path('assistant/referencia');
        $this->root ??= base_path();
    }

    /** @return Collection<int, array{slug: string, ref: string, title: string, summary: string, path: string}> páginas já geradas */
    public function pages(): Collection
    {
        $manifest = $this->manifest();

        return collect(self::AREAS)->keys()->filter(fn ($slug) => is_file("{$this->dir}/{$slug}.md"))->map(fn ($slug) => [
            'slug' => $slug,
            'ref' => "ref:{$slug}",
            'title' => self::AREAS[$slug]['title'],
            'summary' => (string) ($manifest[$slug]['summary'] ?? ''),
            'path' => "{$this->dir}/{$slug}.md",
        ])->values();
    }

    /** @return array{slug: string, title: string, markdown: string}|null */
    public function find(string $ref): ?array
    {
        $slug = Str::after(trim($ref), 'ref:');
        $page = $this->pages()->firstWhere('slug', $slug);

        return $page ? ['slug' => $page['ref'], 'title' => $page['title'], 'markdown' => Brand::apply((string) file_get_contents($page['path']))] : null;
    }

    /**
     * Busca por palavras (todas precisam aparecer): título vale mais que o resumo, que vale mais que o texto. Devolve o
     * trecho onde a busca aparece, para a IA decidir o que ler.
     *
     * @return list<array{slug: string, titulo: string, resumo: string, trecho: string}>
     */
    public function search(string $query, int $limit = 5): array
    {
        $terms = array_values(array_filter(explode(' ', self::normalize($query)), fn ($t) => mb_strlen($t) >= 3));
        if (! $terms) {
            return [];
        }
        $hits = [];
        foreach ($this->pages() as $p) {
            $body = (string) file_get_contents($p['path']);
            $fields = ['t' => [self::normalize($p['title']), 8], 's' => [self::normalize($p['summary']), 4], 'b' => [self::normalize($body), 1]];
            $score = 0;
            foreach ($terms as $term) {
                $hit = 0;
                foreach ($fields as [$text, $weight]) {
                    $hit += substr_count($text, $term) ? $weight * min(5, substr_count($text, $term)) : 0;
                }
                if (! $hit) {
                    continue 2;
                }
                $score += $hit;
            }
            $hits[] = ['score' => $score, 'slug' => $p['ref'], 'titulo' => $p['title'], 'resumo' => $p['summary'], 'trecho' => $this->excerpt($body, $terms)];
        }
        usort($hits, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_map(fn ($h) => array_diff_key($h, ['score' => true]), array_slice($hits, 0, $limit));
    }

    /** Normalização da central de ajuda, com "e-mail" e "email" iguais. */
    protected static function normalize(string $text): string
    {
        return str_replace(' e mail ', ' email ', ' '.HelpCenter::normalize($text).' ');
    }

    /** Parágrafo com mais termos da busca. */
    protected function excerpt(string $body, array $terms): string
    {
        $best = '';
        $bestScore = -1;
        foreach (preg_split('/\n\s*\n/', $body) ?: [] as $par) {
            $norm = self::normalize($par);
            $score = count(array_filter($terms, fn ($t) => str_contains($norm, $t)));
            if ($score > $bestScore) {
                [$best, $bestScore] = [$par, $score];
            }
        }

        return Str::limit(trim((string) preg_replace('/\s+/', ' ', $best)), 400);
    }

    // ---------------------------------------------------------------- geração

    /** @return list<string> arquivos de origem da área (existentes, em ordem) */
    public function sources(string $slug): array
    {
        $files = [];
        foreach (self::AREAS[$slug]['files'] ?? [] as $pattern) {
            foreach (glob("{$this->root}/{$pattern}") ?: [] as $file) {
                if (is_file($file)) {
                    $files[] = Str::after($file, rtrim($this->root, '/').'/');
                }
            }
        }

        return array_values(array_unique($files));
    }

    public function hash(string $slug): string
    {
        $parts = [self::PROMPT_VERSION];
        foreach ($this->sources($slug) as $file) {
            $parts[] = $file.':'.md5_file("{$this->root}/{$file}");
        }

        return md5(implode('|', $parts));
    }

    /** @return list<string> áreas sem página ou com o código mudado desde a última geração */
    public function stale(): array
    {
        $manifest = $this->manifest();

        return array_values(array_filter(array_keys(self::AREAS), fn ($slug) => ! is_file("{$this->dir}/{$slug}.md") || ($manifest[$slug]['hash'] ?? null) !== $this->hash($slug)));
    }

    /**
     * Gera as páginas pedidas (ou as desatualizadas). $log recebe o andamento. Devolve as áreas geradas.
     *
     * @param  list<string>|null  $only
     * @param  callable(string): void|null  $log
     * @return list<string>
     */
    public function build(AiProvider $ai, ?array $only = null, bool $force = false, ?callable $log = null): array
    {
        if (! $ai->configured()) {
            throw new RuntimeException('Configure a integração Anthropic (Superadmin › Integrações) para gerar a referência do produto.');
        }
        $targets = $only ?: ($force ? array_keys(self::AREAS) : $this->stale());
        File::ensureDirectoryExists($this->dir);
        $done = [];
        foreach ($targets as $slug) {
            if (! isset(self::AREAS[$slug])) {
                throw new RuntimeException("Área desconhecida: {$slug}.");
            }
            $log && $log("Gerando {$slug}…");
            $text = $ai->complete($this->system(), $this->prompt($slug), 16000);
            [$summary, $markdown] = $this->parse($text, self::AREAS[$slug]['title']);
            File::put("{$this->dir}/{$slug}.md", $markdown."\n");
            $manifest = $this->manifest();
            $manifest[$slug] = ['hash' => $this->hash($slug), 'summary' => $summary, 'generated_at' => now()->toIso8601String(), 'sources' => $this->sources($slug)];
            ksort($manifest);
            File::put("{$this->dir}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $done[] = $slug;
        }

        return $done;
    }

    protected function system(): string
    {
        return <<<'TXT'
Você escreve a referência interna do produto ODSign (plataforma de assinatura eletrônica) usada pelo assistente de atendimento que conversa com clientes pelo WhatsApp. Você recebe o código de uma área do app e descreve, para um cliente, tudo o que ele vê e pode fazer ali.

Regras:
- Escreva em português do Brasil, para clientes: sem nomes de classes, arquivos, rotas, tabelas, variáveis, endpoints internos ou detalhes de implementação.
- Use os rótulos exatamente como aparecem na tela (botões, menus, campos, abas, avisos), em negrito com **.
- Cubra: para que serve, onde fica (caminho no menu), cada ação e campo, regras e limites (inclusive de plano e permissões por perfil: administrador, remetente, visualizador), o que acontece depois de cada ação, mensagens de erro e aviso com o texto exato e como resolver cada uma, e situações comuns de dúvida.
- Descreva só o que o código mostra. Não invente funcionalidade, valor, prazo ou regra. Preços vêm do cadastro de planos: não cite valores.
- Nunca inclua segredos, chaves, tokens, endereços internos, detalhes de segurança que ajudem a burlar o sistema, nem telas exclusivas do Superadmin.

Formato da resposta: a primeira linha é "Resumo: " seguido de uma frase (até 160 caracteres) dizendo o que a página cobre; depois, a página em Markdown começando por "# " e o título da área, com seções curtas (##) e listas.
TXT;
    }

    protected function prompt(string $slug): string
    {
        $out = 'Área: '.self::AREAS[$slug]['title']."\n\nCódigo da área:\n";
        $total = 0;
        foreach ($this->sources($slug) as $file) {
            $content = Str::limit((string) file_get_contents("{$this->root}/{$file}"), self::MAX_FILE_CHARS, "\n[... arquivo cortado ...]");
            if ($total + strlen($content) > self::MAX_AREA_CHARS) {
                break;
            }
            $total += strlen($content);
            $out .= "\n===== {$file} =====\n{$content}\n";
        }

        return $out;
    }

    /** @return array{0: string, 1: string} resumo e Markdown */
    protected function parse(string $text, string $title): array
    {
        $text = trim($text);
        $summary = '';
        if (preg_match('/^Resumo:\s*(.+)$/m', $text, $m)) {
            $summary = Str::limit(trim($m[1]), 160, '');
            $text = trim(str_replace($m[0], '', $text));
        }
        if (! str_starts_with($text, '#')) {
            $text = "# {$title}\n\n{$text}";
        }

        return [$summary, $text];
    }

    /** @return array<string, array<string, mixed>> */
    protected function manifest(): array
    {
        $data = json_decode((string) @file_get_contents("{$this->dir}/manifest.json"), true);

        return is_array($data) ? $data : [];
    }
}
