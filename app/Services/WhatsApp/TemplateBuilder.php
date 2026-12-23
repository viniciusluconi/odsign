<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappTemplate;
use Illuminate\Validation\Rule;

/**
 * Monta o corpo de criação/edição de modelo (POST /{waba}/message_templates e POST /{template-id}) a partir do
 * formulário do Superadmin.
 *
 * - Utilidade: cabeçalho de texto, corpo, rodapé opcional e um botão opcional com o link pessoal de assinatura
 *   (APP_URL/assinar/{{1}}). No editor as variáveis têm nome ({{nome}}); na Meta viram parâmetros numerados ({{1}},
 *   {{2}}...), o formato padrão e o único documentado junto com botão de link. A correspondência número => variável fica
 *   guardada no modelo (coluna variables) e associa os parâmetros nas ações.
 * - Utilidade com documento (assinatura pelo WhatsApp, 11/12/2026): o PDF no cabeçalho (o exemplo da aprovação sobe pela
 *   Resumable Upload API e entra como header_handle) e botões de resposta rápida (até 3), sem botão de link: misturar os
 *   dois faz o modelo não abrir no WhatsApp Desktop.
 * - Autenticação: texto padrão da Meta ("{{1}} é seu código de verificação."), aviso de segurança opcional,
 *   validade do código no rodapé e botão "Copiar código" (o único que funciona sem app Android).
 */
final class TemplateBuilder
{
    public const LANGUAGES = ['pt_BR' => 'Português (Brasil)', 'en_US' => 'Inglês (EUA)', 'es' => 'Espanhol'];

    public const CATEGORIES = ['UTILITY', 'AUTHENTICATION'];

    /** A palavra que fez a Meta recusar um modelo de Utilidade em 11/12/2026 (INCORRECT_CATEGORY); o editor mostra o mesmo texto. */
    public const CODE_WORD = 'A Meta lê "código" como código de acesso, da categoria Autenticação, e pode recusar ou reclassificar o modelo. Use outra palavra, como "identificação".';

    /** @return array<string, mixed> */
    public static function rules(bool $editing = false): array
    {
        return [
            'name' => [$editing ? 'nullable' : 'required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'language' => [$editing ? 'nullable' : 'required', Rule::in(array_keys(self::LANGUAGES))],
            'category' => [$editing ? 'nullable' : 'required', Rule::in(self::CATEGORIES)],
            'header' => ['nullable', 'string', 'max:60'],
            'body' => ['nullable', 'string', 'max:1024'],
            'footer' => ['nullable', 'string', 'max:60'],
            'button_text' => ['nullable', 'string', 'max:25'],
            'header_type' => ['nullable', Rule::in(['text', 'document'])],
            'quick_replies' => ['nullable', 'array', 'max:3'],
            'quick_replies.*' => ['string', 'max:25'],
            'security_recommendation' => ['boolean'],
            'code_expiration_minutes' => ['nullable', 'integer', 'min:1', 'max:90'],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return ['name' => 'nome', 'language' => 'idioma', 'category' => 'categoria', 'header' => 'cabeçalho', 'body' => 'texto', 'footer' => 'rodapé', 'button_text' => 'texto do botão', 'code_expiration_minutes' => 'validade do código'];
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
        if (($data['category'] ?? '') !== 'UTILITY') {
            return [];
        }
        $errors = [];
        if (trim((string) ($data['body'] ?? '')) === '') {
            $errors['body'] = 'Escreva o texto da mensagem.';
        }
        $known = array_keys(array_filter(WhatsAppActions::VARIABLES, fn ($v) => empty($v['button'])));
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
        // O código de acesso de verdade ({{codigo}}) em Utilidade é uma escolha, com o aviso próprio do editor.
        if (! preg_match('/\{\{\s*codigo\s*\}\}/i', ($data['header'] ?? '').($data['body'] ?? ''))) {
            foreach (['header', 'body', 'footer', 'button_text'] as $field) {
                if (! isset($errors[$field]) && self::speaksOfCode((string) ($data[$field] ?? ''))) {
                    $errors[$field] = self::CODE_WORD;
                }
            }
        }
        if (self::quickReplies($data) && trim((string) ($data['button_text'] ?? '')) !== '') {
            $errors['button_text'] = 'Use botões de resposta ou o botão de link, não os dois: misturados, o modelo não abre no WhatsApp Desktop.';
        }
        if (self::isDocument($data) && trim((string) ($data['header'] ?? '')) !== '') {
            $errors['header'] = 'Com o documento no cabeçalho, o cabeçalho não tem texto.';
        }

        return $errors;
    }

    /** O texto diz "código" (fora das variáveis)? */
    protected static function speaksOfCode(string $text): bool
    {
        return preg_match('/\bc[oó]digos?\b/iu', (string) preg_replace('/\{\{[^}]*\}\}/', '', $text)) === 1;
    }

    /**
     * Corpo do POST de criação e a correspondência parâmetro => variável.
     *
     * @param  array<string, mixed>  $data  validado por rules()
     * @return array{payload: array<string, mixed>, variables: array<string, string>}
     */
    public static function build(array $data, ?string $documentExample = null): array
    {
        $components = self::components($data, $documentExample);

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
    public static function components(array $data, ?string $documentExample = null): array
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
        if (self::isDocument($data)) {
            // O PDF de cada envio entra no envio (TemplateSchema::components); aqui, só o exemplo da aprovação.
            $components[] = ['type' => 'HEADER', 'format' => 'DOCUMENT'] + ($documentExample ? ['example' => ['header_handle' => [$documentExample]]] : []);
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
        if ($replies = self::quickReplies($data)) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => array_map(fn ($text) => ['type' => 'QUICK_REPLY', 'text' => $text], $replies)];
        } elseif ($button = trim((string) ($data['button_text'] ?? ''))) {
            // Variável só no fim da URL; o exemplo é o sufixo (como nos exemplos da Meta).
            $components[] = ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => $button, 'url' => WhatsAppActions::linkBase().'{{1}}', 'example' => [self::example('link')]]]];
            $variables['button.0'] = 'link';
        }

        return ['components' => $components, 'variables' => $variables];
    }

    /** O modelo leva o documento (PDF) no cabeçalho. */
    public static function isDocument(array $data): bool
    {
        return ($data['header_type'] ?? 'text') === 'document';
    }

    /** @return list<string> textos dos botões de resposta rápida, sem os vazios */
    public static function quickReplies(array $data): array
    {
        return array_values(array_filter(array_map(fn ($t) => trim((string) $t), (array) ($data['quick_replies'] ?? [])), fn ($t) => $t !== ''));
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
     * editor não monta (imagem no cabeçalho, mais de um botão, link para outro endereço...): edite no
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
                'header' => '', 'body' => '', 'footer' => '',
            ];
        }
        if ($t->category !== 'UTILITY') {
            return null;
        }
        $hint = $t->variables ?? [];
        $named = fn (string $prefix, string $text) => preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', fn ($m) => '{{'.($hint["{$prefix}.{$m[1]}"] ?? (ctype_digit($m[1]) ? 'variavel_'.$m[1] : $m[1])).'}}', $text);
        $header = $t->component('HEADER');
        $format = $header ? strtoupper((string) ($header['format'] ?? 'TEXT')) : null;
        if ($format && $format !== 'TEXT') {
            return null;
        }
        $buttons = $t->component('BUTTONS')['buttons'] ?? [];
        if (count($buttons) > 1 || ($buttons && (strtoupper((string) ($buttons[0]['type'] ?? '')) !== 'URL' || WhatsAppActions::buttonVariable((string) ($buttons[0]['url'] ?? '')) !== 'link'))) {
            return null;
        }

        return $base + [
            'header' => $format === 'TEXT' ? $named('header', (string) ($header['text'] ?? '')) : '',
            'body' => $named('body', (string) ($t->component('BODY')['text'] ?? '')),
            'footer' => (string) ($t->component('FOOTER')['text'] ?? ''),
            'button_text' => (string) ($buttons[0]['text'] ?? ''),
            'security_recommendation' => true,
            'code_expiration_minutes' => WhatsAppCodes::TTL_MINUTES,
        ];
    }
}
