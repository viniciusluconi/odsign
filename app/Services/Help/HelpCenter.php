<?php

namespace App\Services\Help;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Artigos da central de ajuda, que fica fora deste app (no site): lidos de https://{site.docs_domain}/artigos.json, para
 * o chat de ajuda do app web (busca, categorias e o artigo na janela) e as ferramentas do assistente de IA dele
 * (docs/modulos/chat-de-ajuda.md); o endereço (url) serve também às jornadas e ao OAuth. Ficam 1 h em cache e numa cópia em
 * storage (help-center/artigos.json), usada quando a central não responde: falha nunca derruba o assistente (sem cópia
 * nenhuma, a central fica vazia). A busca é a mesma pontuação de antes (título > palavras-chave > subtítulos >
 * descrição > corpo, todos os termos precisam aparecer).
 */
class HelpCenter
{
    public const CACHE_KEY = 'help-center:articles';

    public const COPY = 'help-center/artigos.json';

    /** @var array{categories: list<array<string, mixed>>, articles: list<array<string, mixed>>}|null */
    protected ?array $data = null;

    /** @param  array{categories?: list<array<string, mixed>>, articles?: list<array<string, mixed>>}|null  $data  dados prontos (testes) */
    public function __construct(?array $data = null)
    {
        if ($data !== null) {
            $this->data = self::shape($data);
        }
    }

    /** A central a partir de um arquivo no formato do artigos.json (testes). */
    public static function fromFile(string $path): self
    {
        return new self((array) json_decode((string) file_get_contents($path), true));
    }

    /** Endereço da central (https://docs...), ou null sem o domínio configurado. */
    public static function url(string $path = ''): ?string
    {
        $domain = trim((string) config('site.docs_domain'));

        return $domain === '' ? null : 'https://'.$domain.($path === '' ? '' : '/'.ltrim($path, '/'));
    }

    /** A central tem artigos (o chat de ajuda só a oferece assim). */
    public function available(): bool
    {
        return $this->load()['articles'] !== [];
    }

    /** @return list<array<string, mixed>> categorias na ordem da central, com os artigos de cada uma */
    public function categories(): array
    {
        return $this->load()['categories'];
    }

    /** @return Collection<int, array<string, mixed>> todos os artigos (slug, title, description, url, category, category_title) */
    public function articles(): Collection
    {
        return collect($this->load()['articles'])->map(fn (array $a) => array_diff_key($a, array_flip(['markdown', 'text', 'headings'])));
    }

    public function bySlug(string $slug): ?array
    {
        return $this->articles()->firstWhere('slug', $slug);
    }

    /**
     * Busca: todos os termos precisam aparecer; título vale mais que palavras-chave, que valem mais que subtítulos,
     * descrição e corpo.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $query, int $limit = 30): array
    {
        $terms = array_values(array_filter(explode(' ', self::normalize($query)), fn ($t) => mb_strlen($t) >= 2));
        if (! $terms) {
            return [];
        }
        $fields = ['title' => 10, 'keywords' => 6, 'headings' => 4, 'description' => 3, 'text' => 1];
        $results = [];
        foreach ($this->load()['articles'] as $a) {
            $norm = [];
            foreach ($fields as $k => $w) {
                $norm[$k] = self::normalize(is_array($a[$k] ?? '') ? implode(' ', $a[$k]) : (string) ($a[$k] ?? ''));
            }
            $score = 0;
            foreach ($terms as $term) {
                $hit = 0;
                foreach ($fields as $k => $w) {
                    if (str_contains($norm[$k], $term)) {
                        $hit += $w * (preg_match('/\b'.preg_quote($term, '/').'/u', $norm[$k]) ? 2 : 1);
                    }
                }
                if ($hit === 0) {
                    continue 2;
                }
                $score += $hit;
            }
            $results[] = ['score' => $score] + array_diff_key($a, array_flip(['markdown', 'text', 'headings']));
        }
        usort($results, fn ($a, $b) => $b['score'] <=> $a['score'] ?: strcmp((string) $a['title'], (string) $b['title']));

        return array_slice($results, 0, $limit);
    }

    /**
     * Artigo em Markdown para leitura por máquina (assistente): links já resolvidos para endereços completos e sem as
     * capturas de tela (a central já entrega assim).
     *
     * @return array{title: string, url: string, category: string, markdown: string}|null
     */
    public function markdown(string $slug): ?array
    {
        $a = collect($this->load()['articles'])->firstWhere('slug', $slug);

        return $a ? ['title' => (string) $a['title'], 'url' => (string) $a['url'], 'category' => (string) $a['category'], 'markdown' => (string) ($a['markdown'] ?? '')] : null;
    }

    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'ë' => 'e', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);

        return trim((string) preg_replace('/[^a-z0-9]+/u', ' ', $text));
    }

    /** Esquece o que foi lido (a próxima leitura busca de novo na central). */
    public function refresh(): void
    {
        $this->data = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array{categories: list<array<string, mixed>>, articles: list<array<string, mixed>>} */
    protected function load(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        try {
            $data = Cache::get(self::CACHE_KEY);
        } catch (\Throwable) {
            $data = null;
        }
        if (! is_array($data)) {
            $data = $this->fetch() ?? $this->copy() ?? ['categories' => [], 'articles' => []];
            try {
                // Sem artigo nenhum (a central fora do ar e sem cópia), tenta de novo em 5 minutos.
                Cache::put(self::CACHE_KEY, $data, ($data['articles'] ?? []) === [] ? now()->addMinutes(5) : now()->addHour());
            } catch (\Throwable) {
                // Sem cache, a próxima leitura busca de novo.
            }
        }

        return $this->data = self::shape($data);
    }

    /** Busca na central e guarda a cópia; null quando ela não responde ou responde fora do formato. */
    protected function fetch(): ?array
    {
        $url = self::url('artigos.json');
        if (! $url) {
            return null;
        }
        try {
            $res = Http::timeout(8)->acceptJson()->get($url);
            $data = $res->successful() ? $res->json() : null;
            $data = is_array($data) ? self::shape($data) : null;
            if (empty($data['articles'])) {
                Log::warning('Central de ajuda sem artigos válidos.', ['status' => $res->status()]);

                return null;
            }
            Storage::disk('local')->put(self::COPY, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $data;
        } catch (\Throwable $e) {
            Log::warning('Não foi possível ler a central de ajuda.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** A última cópia boa guardada em storage. */
    protected function copy(): ?array
    {
        try {
            $raw = Storage::disk('local')->get(self::COPY);
        } catch (\Throwable) {
            return null;
        }
        $data = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($data) && is_array($data['articles'] ?? null) ? $data : null;
    }

    /** @return array{categories: list<array<string, mixed>>, articles: list<array<string, mixed>>} */
    protected static function shape(array $data): array
    {
        $articles = array_values(array_filter((array) ($data['articles'] ?? []), fn ($a) => is_array($a) && isset($a['slug'], $a['title'], $a['url'])));
        $categories = array_values(array_filter((array) ($data['categories'] ?? []), fn ($c) => is_array($c) && isset($c['slug'], $c['title'])));
        $categories = array_map(fn (array $c) => $c + ['articles' => []], $categories);

        return ['categories' => $categories, 'articles' => $articles];
    }
}
