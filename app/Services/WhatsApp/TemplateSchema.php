<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappTemplate;
use Illuminate\Support\Str;

/**
 * Lê os parâmetros de um modelo da Meta (cabeçalho, corpo e botões) e monta os "components" do envio.
 *
 * Chaves dos parâmetros: header.<nome|n>, body.<nome|n> e button.<índice>. Modelos de autenticação têm o
 * código no corpo ({{1}}) e no botão de copiar (que a Meta devolve como botão URL com {{1}}). Modelos de
 * utilidade também podem levar o código (corpo ou botão "copiar código"), a pedido do Superadmin.
 */
final class TemplateSchema
{
    /** @return list<string> nomes/números dos {{...}} na ordem em que aparecem, sem repetir */
    public static function placeholders(?string $text): array
    {
        preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', (string) $text, $m);

        return array_values(array_unique($m[1] ?? []));
    }

    /**
     * @return list<array{key: string, component: string, name: string, label: string, index?: int, url?: string, kind?: string}>
     */
    public static function parameters(WhatsappTemplate $t): array
    {
        $params = [];
        $auth = $t->category === 'AUTHENTICATION';
        foreach ($t->components ?? [] as $c) {
            $type = strtoupper((string) ($c['type'] ?? ''));
            if ($type === 'HEADER' && strtoupper((string) ($c['format'] ?? 'TEXT')) === 'TEXT') {
                foreach (self::placeholders($c['text'] ?? '') as $p) {
                    $params[] = ['key' => "header.{$p}", 'component' => 'header', 'name' => $p, 'label' => 'Cabeçalho {{'.$p.'}}'];
                }
            }
            if ($type === 'HEADER' && strtoupper((string) ($c['format'] ?? '')) === 'IMAGE') {
                $params[] = ['key' => 'header.image', 'component' => 'header', 'name' => 'image', 'kind' => 'image', 'label' => 'Imagem do cabeçalho'];
            }
            if ($type === 'BODY') {
                $found = self::placeholders($c['text'] ?? '');
                // Na criação, o corpo do modelo de autenticação não tem texto (a Meta usa o texto padrão com {{1}}).
                if (! $found && $auth) {
                    $found = ['1'];
                }
                foreach ($found as $p) {
                    $params[] = ['key' => "body.{$p}", 'component' => 'body', 'name' => $p, 'label' => 'Corpo {{'.$p.'}}'];
                }
            }
            if ($type === 'BUTTONS') {
                foreach (array_values($c['buttons'] ?? []) as $i => $b) {
                    $bt = strtoupper((string) ($b['type'] ?? ''));
                    $kind = match (true) {
                        $bt === 'URL' && str_contains((string) ($b['url'] ?? ''), '{{') => 'url',
                        $bt === 'OTP' => 'url', // autenticação na criação: a Meta guarda como botão URL
                        $bt === 'COPY_CODE' => 'copy_code',
                        default => null,
                    };
                    if ($kind) {
                        $params[] = ['key' => "button.{$i}", 'component' => 'button', 'name' => (string) $i, 'index' => $i, 'kind' => $kind, 'label' => 'Botão "'.($b['text'] ?? ($kind === 'copy_code' ? 'Copiar código' : 'Link')).'"', 'url' => (string) ($b['url'] ?? '')];
                    }
                }
            }
        }

        return $params;
    }

    /**
     * Palpite do que é cada parâmetro pelo texto em volta ("Olá, {{1}}" = nome; 'documento "{{2}}"' = documento;
     * "código {{2}}" = código...) e pelo endereço dos botões. Serve para modelos criados fora do app.
     *
     * @return array<string, string>
     */
    public static function guess(WhatsappTemplate $t): array
    {
        $map = [];
        foreach (self::parameters($t) as $p) {
            if ($t->category === 'AUTHENTICATION') {
                $map[$p['key']] = 'codigo';

                continue;
            }
            if (($p['kind'] ?? null) === 'image') {
                $map[$p['key']] = 'imagem';

                continue;
            }
            if ($p['component'] === 'button') {
                $var = $p['kind'] === 'copy_code' ? 'codigo' : WhatsAppActions::buttonVariable($p['url'] ?? '');
                if ($var) {
                    $map[$p['key']] = $var;
                }

                continue;
            }
            if (isset(WhatsAppActions::VARIABLES[$p['name']]) && empty(WhatsAppActions::VARIABLES[$p['name']]['button'])) {
                $map[$p['key']] = $p['name']; // parâmetro nomeado com o mesmo nome de uma variável

                continue;
            }
            $text = (string) ($t->component(strtoupper($p['component']))['text'] ?? '');
            $before = Str::lower(Str::ascii(Str::before($text, '{{'.$p['name'].'}}')));
            $before = mb_substr(rtrim($before, " \t\"'*:_~"), -40);
            // Primeiro a palavra logo antes do parâmetro; por fim, "código" em qualquer ponto da mesma frase
            // ("Seu código de verificação no ODSign é {{2}}").
            $var = match (true) {
                (bool) preg_match('/(^|[\s.!?,])(ola|oi|prezad[oa]|car[oa]|bom dia|boa tarde|boa noite),?$/', $before) => 'nome',
                (bool) preg_match('/(remetente|enviado por|enviada por)$/', $before) => 'remetente',
                (bool) preg_match('/(documento|envelope|contrato|arquivo)$/', $before) => 'documento',
                (bool) preg_match('/(expira em|expira|ate|prazo|vence em|data)$/', $before) => 'prazo',
                (bool) preg_match('/(empresa|conta)$/', $before) => 'empresa',
                (bool) preg_match('/\b(codigo|code|token|senha|otp)\b[^.!?]{0,60}$/', $before) => 'codigo',
                (bool) preg_match('/\bpor$/', $before) => 'remetente',
                default => null,
            };
            if ($var) {
                $map[$p['key']] = $var;
            }
        }

        return $map;
    }

    /**
     * Associação automática parâmetro => variável: o que o app guardou ao criar o modelo, código nos modelos de
     * autenticação, nomes iguais e, por fim, o palpite pelo texto. Só variáveis que a ação oferece.
     *
     * @param  list<string>  $variables  variáveis oferecidas pela ação
     * @return array<string, string>
     */
    public static function autoMapping(WhatsappTemplate $t, array $variables): array
    {
        $map = [];
        $hint = $t->variables ?? [];
        $guess = self::guess($t);
        foreach (self::parameters($t) as $p) {
            foreach ([$hint[$p['key']] ?? null, $guess[$p['key']] ?? null] as $candidate) {
                if ($candidate && in_array($candidate, $variables, true)) {
                    $map[$p['key']] = $candidate;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Problemas que impedem usar o modelo numa ação (vazio = pode usar).
     *
     * @param  list<string>  $variables
     * @param  array<string, string>  $mapping
     * @return list<string>
     */
    public static function issues(WhatsappTemplate $t, string $category, array $variables, array $mapping): array
    {
        $issues = [];
        $codeAction = $category === 'AUTHENTICATION';
        if (! $codeAction && $t->category === 'AUTHENTICATION') {
            $issues[] = 'Modelos de autenticação só enviam códigos.';
        }
        $params = self::parameters($t);
        foreach ($params as $p) {
            $var = $mapping[$p['key']] ?? null;
            $isButtonVar = $var && ! empty(WhatsAppActions::VARIABLES[$var]['button']);
            $isMedia = $var && ! empty(WhatsAppActions::VARIABLES[$var]['media']);
            if (! $var) {
                $issues[] = "Associe uma informação ao parâmetro {$p['label']}.";
            } elseif (! in_array($var, $variables, true)) {
                $issues[] = "A informação escolhida para {$p['label']} não existe nesta ação.";
            } elseif (($p['kind'] ?? null) === 'image') {
                if (! $isMedia) {
                    $issues[] = 'O cabeçalho do modelo é uma imagem: associe a imagem do cabeçalho.';
                }
            } elseif ($p['component'] === 'button' && $t->category !== 'AUTHENTICATION') {
                if (($p['kind'] ?? 'url') === 'copy_code') {
                    if ($var !== 'codigo') {
                        $issues[] = "O botão {$p['label']} copia um código: associe o código de verificação.";
                    }
                } elseif (! $isButtonVar) {
                    $issues[] = "O botão {$p['label']} abre um link: associe o link do botão.";
                } elseif (WhatsAppActions::buttonVariable($p['url'] ?? '') !== $var) {
                    $bases = WhatsAppActions::buttonBases()[$var] ?? [];
                    $issues[] = 'O botão do modelo precisa apontar para '.implode(' ou ', array_map(fn ($b) => $b.'{{1}}', $bases)).'.';
                }
            } elseif ($isButtonVar && $p['component'] !== 'button') {
                $issues[] = 'Links só podem ir no botão do modelo.';
            } elseif ($isMedia) {
                $issues[] = 'A imagem só pode ir no cabeçalho de imagem do modelo.';
            }
        }
        if ($codeAction && $params && ! in_array('codigo', array_map(fn ($p) => $mapping[$p['key']] ?? null, $params), true)) {
            $issues[] = 'O código de verificação precisa ir em um dos parâmetros do modelo.';
        }
        if ($codeAction && ! $params) {
            $issues[] = 'O modelo não tem parâmetro para o código de verificação.';
        }

        return array_values(array_unique($issues));
    }

    /**
     * Avisos que não impedem o envio (mostrados na configuração da ação).
     *
     * @return list<string>
     */
    public static function warnings(WhatsappTemplate $t, string $category): array
    {
        $warnings = [];
        if ($category === 'AUTHENTICATION' && $t->category !== 'AUTHENTICATION') {
            $warnings[] = 'A Meta exige a categoria Autenticação para códigos de verificação. Um modelo de '.(WhatsappTemplate::CATEGORY_LABELS[$t->category] ?? $t->category).' com código pode ser recusado ou reclassificado pela Meta, e o uso repetido pode restringir os modelos de utilidade da conta.';
        }
        if ($category === 'UTILITY' && $t->category === 'MARKETING') {
            $warnings[] = 'A Meta classificou este modelo como Marketing: custa mais, pode não ser entregue a quem não aceita promoções e deixa de funcionar pela Cloud API em 2027.';
        }

        return $warnings;
    }

    /**
     * Components do envio (POST /{phone-number-id}/messages, type=template).
     *
     * @param  array<string, string>  $mapping
     * @param  array<string, string|null>  $values  valores das variáveis da ação
     * @return list<array<string, mixed>>
     */
    public static function components(WhatsappTemplate $t, array $mapping, array $values): array
    {
        $named = strtoupper((string) $t->parameter_format) === 'NAMED';
        $groups = ['header' => [], 'body' => []];
        $buttons = [];
        foreach (self::parameters($t) as $p) {
            $variable = $mapping[$p['key']] ?? '';
            if (($p['kind'] ?? null) === 'image') {
                // A imagem do cabeçalho sai por link; sem um link no valor, vai a imagem escolhida ao criar o modelo.
                $link = (string) ($values[$variable] ?? '');
                $link = str_starts_with($link, 'https://') ? $link : WhatsAppActions::headerImageUrl((string) (($t->variables ?? [])['@image'] ?? TemplateBuilder::BRAND_IMAGE));
                $groups['header'][] = ['type' => 'image', 'image' => ['link' => $link]];

                continue;
            }
            $value = self::clean($values[$variable] ?? null, $p['component'] === 'button' ? 2000 : 500);
            if ($p['component'] === 'button') {
                // Link de acompanhamento: o mesmo código da mensagem com o número do botão no fim (cada botão, um destino).
                if ($variable === 'rastreio') {
                    $value .= (string) $p['index'];
                }
                $buttons[] = ($p['kind'] ?? 'url') === 'copy_code' && $t->category !== 'AUTHENTICATION'
                    ? ['type' => 'button', 'sub_type' => 'copy_code', 'index' => (string) $p['index'], 'parameters' => [['type' => 'coupon_code', 'coupon_code' => mb_substr($value, 0, 20)]]]
                    : ['type' => 'button', 'sub_type' => 'url', 'index' => (string) $p['index'], 'parameters' => [['type' => 'text', 'text' => $value]]];

                continue;
            }
            $param = ['type' => 'text', 'text' => $value];
            if ($named && ! ctype_digit($p['name'])) {
                $param['parameter_name'] = $p['name'];
            }
            $groups[$p['component']][] = $param;
        }
        $out = [];
        foreach (['header', 'body'] as $type) {
            if ($groups[$type]) {
                $out[] = ['type' => $type, 'parameters' => $groups[$type]];
            }
        }

        return array_merge($out, $buttons);
    }

    /** Texto aceito pela Meta num parâmetro: sem quebras de linha, tabulações ou espaços em sequência, nunca vazio. */
    public static function clean(?string $value, int $max = 500): string
    {
        $v = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $v === '' ? '-' : mb_substr($v, 0, $max);
    }

    /**
     * Texto como a pessoa recebeu (cabeçalho de texto e corpo com os valores do envio), para o Chat. Código e links
     * pessoais saem mascarados: o histórico nunca guarda o que abre a conta ou o documento.
     *
     * @param  array<string, string>  $mapping  parâmetro do modelo => variável da ação
     * @param  array<string, string|null>  $values
     */
    public static function render(WhatsappTemplate $t, array $mapping, array $values): string
    {
        $fill = fn (?string $text, string $component) => preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function ($m) use ($component, $mapping, $values, $t) {
            $variable = $mapping["{$component}.{$m[1]}"] ?? null;
            if ($t->category === 'AUTHENTICATION' || in_array($variable, ['codigo', 'link', 'rastreio'], true)) {
                return '••••••';
            }

            return $variable !== null ? self::clean($values[$variable] ?? null) : $m[0];
        }, (string) $text);
        $header = $t->component('HEADER');
        $title = $header && strtoupper((string) ($header['format'] ?? 'TEXT')) === 'TEXT' && trim((string) ($header['text'] ?? '')) !== '' ? '*'.$fill($header['text'], 'header').'*' : null;

        return trim(implode("\n\n", array_filter([$title, $fill($t->component('BODY')['text'] ?? '', 'body')])));
    }

    /** Texto de exemplo do modelo com as variáveis trocadas pelos exemplos (prévia nas telas). */
    public static function preview(WhatsappTemplate $t): array
    {
        $examples = collect(WhatsAppActions::VARIABLES)->map(fn ($v) => $v['example'])->all();
        $hint = ($t->variables ?? []) + self::guess($t);
        $fill = fn (?string $text, string $prefix) => preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function ($m) use ($examples, $hint, $prefix, $t) {
            $var = $hint["{$prefix}.{$m[1]}"] ?? $m[1];

            return $examples[$var] ?? ($t->category === 'AUTHENTICATION' ? $examples['codigo'] : '{{'.$m[1].'}}');
        }, (string) $text);
        $header = $t->component('HEADER');
        $buttons = collect($t->component('BUTTONS')['buttons'] ?? [])->map(fn ($b) => ['type' => strtoupper((string) ($b['type'] ?? '')), 'text' => (string) ($b['text'] ?? '')])->values()->all();

        $image = $header && strtoupper((string) ($header['format'] ?? '')) === 'IMAGE';

        return [
            'header' => $header && strtoupper((string) ($header['format'] ?? 'TEXT')) === 'TEXT' ? $fill($header['text'] ?? '', 'header') : null,
            'image' => $image ? WhatsAppActions::headerImageUrl((string) (($t->variables ?? [])['@image'] ?? TemplateBuilder::BRAND_IMAGE)) : null,
            'body' => $fill($t->component('BODY')['text'] ?? '', 'body'),
            'footer' => $t->component('FOOTER')['text'] ?? null,
            'buttons' => $buttons,
        ];
    }
}
