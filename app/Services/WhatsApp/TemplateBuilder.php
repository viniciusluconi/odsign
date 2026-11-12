<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappTemplate;
use Illuminate\Validation\Rule;

/**
 * Monta o corpo de criação/edição de modelo (POST /{waba}/message_templates e POST /{template-id}) a partir do
 * formulário do Superadmin.
 *
 * - Utilidade e Marketing: cabeçalho de texto ou com uma imagem da marca (public/whatsapp/{nome}.png), corpo,
 *   rodapé opcional e até 3 botões: link pessoal de assinatura (APP_URL/assinar/{{1}}), link de acompanhamento
 *   (APP_URL/w/{{1}}, que registra o clique e leva ao destino da etapa) e resposta rápida. No editor as variáveis têm
 *   nome ({{nome}}); na Meta viram parâmetros numerados ({{1}}, {{2}}...), o formato padrão e o único documentado
 *   junto com botão de link. A correspondência número => variável fica guardada no modelo (coluna variables) e
 *   associa os parâmetros nas ações; "@image" lembra qual imagem vai no cabeçalho.
 * - Autenticação: texto padrão da Meta ("{{1}} é seu código de verificação."), aviso de segurança opcional,
 *   validade do código no rodapé e botão "Copiar código" (o único que funciona sem app Android).
 */
final class TemplateBuilder
{
    public const LANGUAGES = ['pt_BR' => 'Português (Brasil)', 'en_US' => 'Inglês (EUA)', 'es' => 'Espanhol'];

    public const CATEGORIES = ['UTILITY', 'MARKETING', 'AUTHENTICATION'];

    /** track: link de acompanhamento; link: link pessoal de assinatura; reply: resposta rápida. */
    public const BUTTON_TYPES = ['track', 'link', 'reply'];

    /** Imagem da marca usada pelo editor quando se escolhe "imagem no cabeçalho". */
    public const BRAND_IMAGE = 'marca';

    /** @return array<string, mixed> */
    public static function rules(bool $editing = false): array
    {
        return [
            'name' => [$editing ? 'nullable' : 'required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'language' => [$editing ? 'nullable' : 'required', Rule::in(array_keys(self::LANGUAGES))],
            'category' => [$editing ? 'nullable' : 'required', Rule::in(self::CATEGORIES)],
            'header' => ['nullable', 'string', 'max:60'],
            'header_image' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'body' => ['nullable', 'string', 'max:1024'],
            'footer' => ['nullable', 'string', 'max:60'],
            'button_text' => ['nullable', 'string', 'max:25'],
            'buttons' => ['nullable', 'array', 'max:3'],
            'buttons.*.type' => ['required', Rule::in(self::BUTTON_TYPES)],
            'buttons.*.text' => ['required', 'string', 'max:25'],
            'security_recommendation' => ['boolean'],
            'code_expiration_minutes' => ['nullable', 'integer', 'min:1', 'max:90'],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return ['name' => 'nome', 'language' => 'idioma', 'category' => 'categoria', 'header' => 'cabeçalho', 'header_image' => 'imagem do cabeçalho', 'body' => 'texto', 'footer' => 'rodapé', 'button_text' => 'texto do botão', 'buttons' => 'botões', 'buttons.*.type' => 'tipo do botão', 'buttons.*.text' => 'texto do botão', 'code_expiration_minutes' => 'validade do código'];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['name.regex' => 'Use só letras minúsculas, números e _ (ex.: lembrete_assinatura).'];
    }

    /**
     * Regras da Meta para o texto (erros por campo; vazio = ok).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function problems(array $data): array
    {
        if (! in_array($data['category'] ?? '', ['UTILITY', 'MARKETING'], true)) {
            return [];
        }
        $errors = [];
        if (trim((string) ($data['body'] ?? '')) === '') {
            $errors['body'] = 'Escreva o texto da mensagem.';
        }
        if (($image = trim((string) ($data['header_image'] ?? ''))) !== '' && ! is_file(WhatsAppActions::headerImagePath($image))) {
            $errors['header_image'] = 'Imagem do cabeçalho não encontrada no app (public/whatsapp/'.$image.'.png).';
        }
        $buttons = self::buttons($data);
        $urls = array_filter($buttons, fn ($b) => $b['type'] !== 'reply');
        if (count($buttons) > 3) {
            $errors['buttons'] = 'Use no máximo 3 botões: com mais, o WhatsApp esconde parte deles.';
        } elseif (count($urls) > 2) {
            $errors['buttons'] = 'A Meta aceita no máximo 2 botões de link.';
        } elseif (count(array_filter($buttons, fn ($b) => $b['type'] === 'link')) > 1) {
            $errors['buttons'] = 'Só um botão pode levar o link pessoal de assinatura.';
        } elseif (count(array_unique(array_map(fn ($b) => mb_strtolower($b['text']), $buttons))) < count($buttons)) {
            $errors['buttons'] = 'Cada botão precisa de um texto diferente.';
        }
        $known = array_keys(array_filter(WhatsAppActions::VARIABLES, fn ($v) => empty($v['button']) && empty($v['media'])));
        foreach (['header' => 1, 'body' => 20] as $field => $max) {
            $text = trim((string) ($data[$field] ?? ''));
            if ($text === '') {
                continue;
            }
            preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', $text, $m);
            $vars = $m[1];
            if (substr_count($text, '{{') !== count($vars) || substr_count($text, '}}') !== count($vars)) {
                $errors[$field] = 'Confira as chaves: cada variável fica entre {{ e }}.';
            } elseif ($unknown = array_diff(array_unique($vars), $known)) {
                $errors[$field] = 'Variável desconhecida: {{'.implode('}}, {{', $unknown).'}}. Use os botões de variável.';
            } elseif (count($vars) > $max) {
                $errors[$field] = $field === 'header' ? 'O cabeçalho aceita no máximo 1 variável.' : 'Use no máximo 20 variáveis.';
            } elseif ($field === 'body' && (preg_match('/^\s*\{\{/', $text) || preg_match('/\}\}[\s.!?…]*$/u', $text))) {
                $errors[$field] = 'A Meta não aceita variável no começo ou no fim do texto: comece e termine com texto.';
            } elseif (preg_match('/\}\}\s*\{\{/', $text)) {
                $errors[$field] = 'Separe as variáveis com texto (a Meta não aceita duas variáveis seguidas).';
            } elseif ($field === 'body' && $vars && mb_strlen(trim((string) preg_replace('/\{\{[^}]+\}\}/', '', $text))) < count($vars) * 10) {
                $errors[$field] = 'Texto curto demais para a quantidade de variáveis: a Meta recusa modelos assim.';
            }
        }
        if (str_contains((string) ($data['footer'] ?? ''), '{{')) {
            $errors['footer'] = 'O rodapé não aceita variáveis.';
        }

        return $errors;
    }

    /**
     * Corpo do POST de criação e a correspondência parâmetro => variável.
     *
     * @param  array<string, mixed>  $data  validado por rules()
     * @return array{payload: array<string, mixed>, variables: array<string, string>}
     */
    public static function build(array $data): array
    {
        $components = self::components($data);

        return [
            'payload' => ['name' => $data['name'], 'language' => $data['language'], 'category' => $data['category']]
                + ($data['category'] === 'AUTHENTICATION' ? ['message_send_ttl_seconds' => self::ttl($data)] : [])
                + ['components' => $components['components']],
            'variables' => $components['variables'],
        ];
    }

    /** Mensagem de código não entregue dentro da validade é descartada pela Meta (30 a 900 s). */
    protected static function ttl(array $data): int
    {
        return min(900, max(30, self::minutes($data) * 60));
    }

    protected static function minutes(array $data): int
    {
        return (int) ($data['code_expiration_minutes'] ?? 0) ?: WhatsAppCodes::TTL_MINUTES;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{components: list<array<string, mixed>>, variables: array<string, string>}
     */
    public static function components(array $data): array
    {
        if (($data['category'] ?? '') === 'AUTHENTICATION') {
            return ['variables' => ['body.1' => 'codigo', 'button.0' => 'codigo'], 'components' => [
                ['type' => 'BODY', 'add_security_recommendation' => (bool) ($data['security_recommendation'] ?? true)],
                ['type' => 'FOOTER', 'code_expiration_minutes' => self::minutes($data)],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE', 'text' => trim((string) ($data['button_text'] ?? '')) ?: 'Copiar código']]],
            ]];
        }

        $components = [];
        $variables = [];
        if (($image = trim((string) ($data['header_image'] ?? ''))) !== '') {
            // Mídia no cabeçalho: a Meta exige uma amostra enviada antes (header_handle, pela Resumable Upload API).
            $c = ['type' => 'HEADER', 'format' => 'IMAGE'];
            if (! empty($data['header_handle'])) {
                $c['example'] = ['header_handle' => [(string) $data['header_handle']]];
            }
            $components[] = $c;
            $variables['header.image'] = 'imagem';
            $variables['@image'] = $image;
        } elseif ($header = trim((string) ($data['header'] ?? ''))) {
            [$text, $vars] = self::positional($header);
            $c = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $text];
            if ($vars) {
                $c['example'] = ['header_text' => array_map(fn ($v) => self::example($v), $vars)];
                foreach ($vars as $i => $v) {
                    $variables['header.'.($i + 1)] = $v;
                }
            }
            $components[] = $c;
        }
        [$text, $vars] = self::positional(trim((string) ($data['body'] ?? '')));
        $c = ['type' => 'BODY', 'text' => $text];
        if ($vars) {
            $c['example'] = ['body_text' => [array_map(fn ($v) => self::example($v), $vars)]];
            foreach ($vars as $i => $v) {
                $variables['body.'.($i + 1)] = $v;
            }
        }
        $components[] = $c;
        if ($footer = trim((string) ($data['footer'] ?? ''))) {
            $components[] = ['type' => 'FOOTER', 'text' => $footer];
        }
        $buttons = [];
        foreach (self::buttons($data) as $i => $b) {
            if ($b['type'] === 'reply') {
                $buttons[] = ['type' => 'QUICK_REPLY', 'text' => $b['text']];

                continue;
            }
            // Variável só no fim da URL; o exemplo é o sufixo (como nos exemplos da Meta).
            $variable = $b['type'] === 'link' ? 'link' : 'rastreio';
            $base = $b['type'] === 'link' ? WhatsAppActions::linkBase() : WhatsAppActions::trackBase();
            $buttons[] = ['type' => 'URL', 'text' => $b['text'], 'url' => $base.'{{1}}', 'example' => [WhatsAppActions::VARIABLES[$variable]['example']]];
            $variables['button.'.$i] = $variable;
        }
        if ($buttons) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => $buttons];
        }

        return ['components' => $components, 'variables' => $variables];
    }

    /**
     * Botões do formulário na ordem da Meta: links primeiro, respostas rápidas depois (a Meta recusa os grupos
     * misturados). Sem a lista, vale o formato antigo (um botão com o link pessoal em button_text).
     *
     * @return list<array{type: string, text: string}>
     */
    public static function buttons(array $data): array
    {
        if (! array_key_exists('buttons', $data) || ! is_array($data['buttons'])) {
            $text = trim((string) ($data['button_text'] ?? ''));

            return $text !== '' ? [['type' => 'link', 'text' => $text]] : [];
        }
        $list = [];
        foreach ($data['buttons'] as $b) {
            $type = is_array($b) ? (string) ($b['type'] ?? '') : '';
            $text = is_array($b) ? trim((string) ($b['text'] ?? '')) : '';
            if (in_array($type, self::BUTTON_TYPES, true) && $text !== '') {
                $list[] = ['type' => $type, 'text' => $text];
            }
        }
        usort($list, fn ($a, $b) => ($a['type'] === 'reply') <=> ($b['type'] === 'reply'));

        return $list;
    }

    /**
     * {{nome}} ... {{documento}} => {{1}} ... {{2}} (cada ocorrência ganha o próximo número).
     *
     * @return array{0: string, 1: list<string>}
     */
    public static function positional(string $text): array
    {
        $vars = [];
        $out = preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function ($m) use (&$vars) {
            $vars[] = strtolower($m[1]);

            return '{{'.count($vars).'}}';
        }, $text);

        return [(string) $out, $vars];
    }

    protected static function example(string $variable): string
    {
        return WhatsAppActions::VARIABLES[$variable]['example'] ?? $variable;
    }

    /**
     * Formulário a partir de um modelo existente (duplicar ou editar). Null quando o modelo tem recursos que o
     * editor não monta (vídeo ou documento no cabeçalho, botão de telefone, link para outro endereço...): edite no
     * WhatsApp Manager.
     *
     * @return array<string, mixed>|null
     */
    public static function form(WhatsappTemplate $t): ?array
    {
        $base = ['name' => $t->name, 'language' => $t->language, 'category' => $t->category];
        if ($t->category === 'AUTHENTICATION') {
            $body = $t->component('BODY') ?? [];
            $footer = $t->component('FOOTER') ?? [];
            $button = $t->component('BUTTONS')['buttons'][0] ?? [];
            preg_match('/(\d+)/', (string) ($footer['text'] ?? ''), $m);

            return $base + [
                'security_recommendation' => (bool) ($body['add_security_recommendation'] ?? mb_substr_count((string) ($body['text'] ?? ''), '.') > 1),
                'code_expiration_minutes' => (int) ($footer['code_expiration_minutes'] ?? ($m[1] ?? WhatsAppCodes::TTL_MINUTES)),
                'button_text' => (string) ($button['text'] ?? 'Copiar código'),
                'header' => '', 'header_image' => '', 'body' => '', 'footer' => '', 'buttons' => [],
            ];
        }
        if ($t->category !== 'UTILITY' && $t->category !== 'MARKETING') {
            return null;
        }
        $hint = $t->variables ?? [];
        $named = fn (string $prefix, string $text) => preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', fn ($m) => '{{'.($hint["{$prefix}.{$m[1]}"] ?? (ctype_digit($m[1]) ? 'variavel_'.$m[1] : $m[1])).'}}', $text);
        $header = $t->component('HEADER');
        $format = $header ? strtoupper((string) ($header['format'] ?? 'TEXT')) : null;
        if ($format && ! in_array($format, ['TEXT', 'IMAGE'], true)) {
            return null;
        }
        $buttons = [];
        foreach ($t->component('BUTTONS')['buttons'] ?? [] as $b) {
            $type = strtoupper((string) ($b['type'] ?? ''));
            $url = (string) ($b['url'] ?? '');
            $kind = match (true) {
                $type === 'QUICK_REPLY' => 'reply',
                $type === 'URL' && str_starts_with($url, WhatsAppActions::trackBase()) => 'track',
                $type === 'URL' && WhatsAppActions::buttonVariable($url) === 'link' => 'link',
                default => null,
            };
            if (! $kind) {
                return null;
            }
            $buttons[] = ['type' => $kind, 'text' => (string) ($b['text'] ?? '')];
        }
        if (count($buttons) > 3) {
            return null;
        }

        return $base + [
            'category' => $t->category === 'MARKETING' ? 'MARKETING' : 'UTILITY',
            'header' => $format === 'TEXT' ? $named('header', (string) ($header['text'] ?? '')) : '',
            'header_image' => $format === 'IMAGE' ? (string) ($hint['@image'] ?? self::BRAND_IMAGE) : '',
            'body' => $named('body', (string) ($t->component('BODY')['text'] ?? '')),
            'footer' => (string) ($t->component('FOOTER')['text'] ?? ''),
            'buttons' => $buttons,
            'button_text' => (string) (collect($buttons)->firstWhere('type', 'link')['text'] ?? ''),
            'security_recommendation' => true,
            'code_expiration_minutes' => WhatsAppCodes::TTL_MINUTES,
        ];
    }
}
