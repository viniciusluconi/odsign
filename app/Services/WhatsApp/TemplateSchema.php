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
            if ($type === 'HEADER' && strtoupper((string) ($c['format'] ?? 'TEXT')) === 'DOCUMENT') {
                // O PDF de cada envio, preenchido pelo app (assinatura pelo WhatsApp): não se associa a uma variável.
                $params[] = ['key' => 'header.document', 'component' => 'header', 'name' => 'document', 'label' => 'Cabeçalho (documento PDF)', 'kind' => 'document'];
            }
            if ($type === 'HEADER' && strtoupper((string) ($c['format'] ?? 'TEXT')) === 'TEXT') {
                foreach (self::placeholders($c['text'] ?? '') as $p) {
                    $params[] = ['key' => "header.{$p}", 'component' => 'header', 'name' => $p, 'label' => 'Cabeçalho {{'.$p.'}}'];
                }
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
                        $bt === 'QUICK_REPLY' => 'quick_reply',
                        default => null,
                    };
                    if ($kind) {
                        $params[] = ['key' => "button.{$i}", 'component' => 'button', 'name' => (string) $i, 'index' => $i, 'kind' => $kind, 'label' => 'Botão "'.($b['text'] ?? match ($kind) {
                            'copy_code' => 'Copiar código',
                            'quick_reply' => 'Resposta',
                            default => 'Link',
                        }).'"', 'url' => (string) ($b['url'] ?? '')];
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
            if (self::filledByApp($p)) {
                continue;
            }
            if ($t->category === 'AUTHENTICATION') {
                $map[$p['key']] = 'codigo';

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
                // Pelo texto logo depois: "{{2}} enviou o documento" (o remetente abre a frase).
                (bool) preg_match('/^[\s*_~]*(enviou|te enviou|enviou para|solicitou|pediu)\b/', Str::lower(Str::ascii(Str::after($text, '{{'.$p['name'].'}}')))) => 'remetente',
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
        $hint = self::hint($t);
        $guess = self::guess($t);
        foreach (self::parameters($t) as $p) {
            foreach ([$hint[$p['key']] ?? null, $guess[$p['key']] ?? null] as $candidate) {
                // "Código de verificação" numa ação sem código de acesso é o código do documento (assinatura pelo WhatsApp).
                if ($candidate === 'codigo' && ! in_array('codigo', $variables, true) && in_array('verificacao', $variables, true)) {
                    $candidate = 'verificacao';
                }
                if ($candidate && in_array($candidate, $variables, true)) {
                    $map[$p['key']] = $candidate;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Correspondência parâmetro => variável guardada ao criar o modelo pelo app. Sem ela (modelo criado de novo na Meta,
     * sincronizado antes de o app gravar), a do modelo recomendado de mesmo nome, desde que o texto seja o mesmo.
     *
     * @return array<string, string>
     */
    public static function hint(WhatsappTemplate $t): array
    {
        if ($t->variables) {
            return $t->variables;
        }
        $data = WhatsAppActions::recommended()[$t->name] ?? null;
        if (! $data || ($data['category'] ?? null) !== $t->category || $t->category === 'AUTHENTICATION') {
            return [];
        }
        $built = TemplateBuilder::components(['name' => $t->name, 'language' => $t->language] + $data);
        $body = collect($built['components'])->firstWhere('type', 'BODY')['text'] ?? null;

        return $body !== null && $body === ($t->component('BODY')['text'] ?? null) ? $built['variables'] : [];
    }

    /** Parâmetro que o app preenche sozinho (o PDF do cabeçalho e os botões de resposta), sem associação a uma variável. */
    public static function filledByApp(array $p): bool
    {
        return in_array($p['kind'] ?? null, ['document', 'quick_reply'], true);
    }

    /**
     * Problemas que impedem usar o modelo numa ação (vazio = pode usar).
     *
     * @param  list<string>  $variables
     * @param  array<string, string>  $mapping
     * @param  array<string, mixed>  $def  definição da ação (WhatsAppActions::ACTIONS): document e replies
     * @return list<string>
     */
    public static function issues(WhatsappTemplate $t, string $category, array $variables, array $mapping, array $def = []): array
    {
        $issues = [];
        $codeAction = $category === 'AUTHENTICATION';
        if (! $codeAction && $t->category === 'AUTHENTICATION') {
            $issues[] = 'Modelos de autenticação só enviam códigos.';
        }
        $format = strtoupper((string) ($t->component('HEADER')['format'] ?? 'TEXT'));
        if (! empty($def['document'])) {
            if ($format !== 'DOCUMENT') {
                $issues[] = 'O modelo precisa ter o documento (PDF) no cabeçalho.';
            }
        } elseif (! in_array($format, ['', 'TEXT'], true)) {
            $issues[] = 'O cabeçalho do modelo precisa ser de texto.';
        }
        $params = self::parameters($t);
        $quick = array_values(array_filter($params, fn ($p) => ($p['kind'] ?? null) === 'quick_reply'));
        $replies = $def['replies'] ?? [];
        if ($replies) {
            $buttons = $t->component('BUTTONS')['buttons'] ?? [];
            if (count($quick) !== count($replies) || count($buttons) !== count($replies)) {
                $issues[] = 'O modelo precisa de '.count($replies).' botões de resposta rápida, nesta ordem: Assinar e Recusar (sem botão de link).';
            }
        } elseif ($quick) {
            $issues[] = 'Botões de resposta rápida só servem para a assinatura pelo WhatsApp.';
        }
        foreach ($params as $p) {
            if (self::filledByApp($p)) {
                continue;
            }
            $var = $mapping[$p['key']] ?? null;
            $isButtonVar = $var && ! empty(WhatsAppActions::VARIABLES[$var]['button']);
            if (! $var) {
                $issues[] = "Associe uma informação ao parâmetro {$p['label']}.";
            } elseif (! in_array($var, $variables, true)) {
                $issues[] = "A informação escolhida para {$p['label']} não existe nesta ação.";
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
     * @param  array{document?: array{id: string, filename: string}, replies?: list<string>}  $extras  o PDF do cabeçalho
     *                                                                                                 (ID da mídia) e o payload de cada botão de resposta
     * @return list<array<string, mixed>>
     */
    public static function components(WhatsappTemplate $t, array $mapping, array $values, array $extras = []): array
    {
        $named = strtoupper((string) $t->parameter_format) === 'NAMED';
        $groups = ['header' => [], 'body' => []];
        $buttons = [];
        foreach (self::parameters($t) as $p) {
            if (($p['kind'] ?? null) === 'document') {
                $doc = $extras['document'] ?? null;
                if ($doc) {
                    $groups['header'][] = ['type' => 'document', 'document' => ['id' => $doc['id'], 'filename' => mb_substr($doc['filename'], 0, 240)]];
                }

                continue;
            }
            if (($p['kind'] ?? null) === 'quick_reply') {
                $payload = $extras['replies'][$p['index']] ?? null;
                if ($payload !== null) {
                    $buttons[] = ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => (string) $p['index'], 'parameters' => [['type' => 'payload', 'payload' => $payload]]];
                }

                continue;
            }
            $variable = $mapping[$p['key']] ?? '';
            $value = self::clean($values[$variable] ?? null, $p['component'] === 'button' ? 2000 : 500);
            if ($p['component'] === 'button') {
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

    /** Texto de exemplo do modelo com as variáveis trocadas pelos exemplos (prévia nas telas). */
    public static function preview(WhatsappTemplate $t): array
    {
        $examples = collect(WhatsAppActions::VARIABLES)->map(fn ($v) => $v['example'])->all();
        $hint = self::hint($t) + self::guess($t);
        $fill = fn (?string $text, string $prefix) => preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function ($m) use ($examples, $hint, $prefix, $t) {
            $var = $hint["{$prefix}.{$m[1]}"] ?? $m[1];

            return $examples[$var] ?? ($t->category === 'AUTHENTICATION' ? $examples['codigo'] : '{{'.$m[1].'}}');
        }, (string) $text);
        $header = $t->component('HEADER');
        $buttons = collect($t->component('BUTTONS')['buttons'] ?? [])->map(fn ($b) => ['type' => strtoupper((string) ($b['type'] ?? '')), 'text' => (string) ($b['text'] ?? '')])->values()->all();

        return [
            'header' => $header && strtoupper((string) ($header['format'] ?? 'TEXT')) === 'TEXT' ? $fill($header['text'] ?? '', 'header') : null,
            'body' => $fill($t->component('BODY')['text'] ?? '', 'body'),
            'footer' => $t->component('FOOTER')['text'] ?? null,
            'buttons' => $buttons,
        ];
    }
}
