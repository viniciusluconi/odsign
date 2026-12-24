<?php

namespace App\Services\WhatsApp;

use App\Services\CompletionService;
use App\Services\Sms\SmsService;
use App\Services\Sms\SmsText;
use App\Services\Verification\VerificationCodes;

/**
 * Textos das mensagens comuns do WhatsApp (fora de modelo): os mesmos avisos dos modelos recomendados da Cloud API
 * (WhatsAppActions::recommended), com o link por extenso no lugar do botão. Saem em dois casos, com o mesmo texto:
 * pelo número conectado por QR Code (WAHA, 15/12/2026) e, na Cloud API da Meta, com a conversa aberta, quando a pessoa
 * escreveu ao número nas últimas 24 h (ConversationWindows, 15/12/2026). Curtos, secos e com o nome do ODSign e de quem
 * enviou logo no começo, para quem recebe reconhecer a mensagem (denúncia de spam é o que mais derruba um número).
 * Nada de texto promocional (regra de Canais, 07/12/2026).
 *
 * O Superadmin edita o texto de cada ação num lugar só (Superadmin › WhatsApp › Mensagens, guardado em
 * WhatsappAction::options['text']), com as variáveis {{nome}} do SMS; vazio, vale o texto padrão daqui. A linha em
 * que todas as variáveis ficaram vazias sai inteira (ex.: "Prazo: {{prazo}}." do envelope sem prazo), e o código e o
 * link são obrigatórios nas ações que os têm.
 */
final class PlainTexts
{
    /** Ações com texto comum. A assinatura pelo WhatsApp (botões e o Flow do CPF) só existe como modelo da Cloud API. */
    public const SUPPORTED = ['phone_verification', 'password_reset', 'two_factor_code', 'login_code', 'signing_code', 'signing_invite', 'signing_reminder', 'envelope_completed'];

    public const MAX_LENGTH = 1024;

    /** @var array<string, array{label: string}> */
    public const VARIABLES = [
        'app' => ['label' => 'Nome do sistema'],
        'codigo' => ['label' => 'Código de verificação'],
        'minutos' => ['label' => 'Validade do código (minutos)'],
        'nome' => ['label' => 'Primeiro nome da pessoa'],
        'remetente' => ['label' => 'Quem enviou'],
        'empresa' => ['label' => 'Empresa (conta), quando diferente de quem enviou'],
        'documento' => ['label' => 'Assunto do documento'],
        'acao' => ['label' => 'O que a pessoa faz (assinar, visualizar, aprovar...)'],
        'prazo' => ['label' => 'Data de expiração (vazia sem prazo)'],
        'link' => ['label' => 'Link pessoal do documento'],
    ];

    protected const CODE = '*{{codigo}}* é o seu código de verificação do *{{app}}*. Vale por {{minutos}} minutos. Não compartilhe este código com ninguém.';

    protected const PERSONAL = '_Link pessoal: não encaminhe esta mensagem._';

    /** @var array<string, array{variables: list<string>, required: list<string>, default: string}> */
    protected const ACTIONS = [
        'phone_verification' => ['variables' => ['app', 'codigo', 'minutos', 'nome'], 'required' => ['codigo'], 'default' => self::CODE],
        'password_reset' => ['variables' => ['app', 'codigo', 'minutos', 'nome'], 'required' => ['codigo'], 'default' => self::CODE],
        'two_factor_code' => ['variables' => ['app', 'codigo', 'minutos', 'nome'], 'required' => ['codigo'], 'default' => self::CODE],
        'login_code' => ['variables' => ['app', 'codigo', 'minutos', 'nome'], 'required' => ['codigo'], 'default' => self::CODE],
        'signing_code' => [
            'variables' => ['app', 'codigo', 'minutos', 'nome', 'remetente', 'empresa', 'documento'],
            'required' => ['codigo'],
            'default' => '*{{codigo}}* é o seu código para assinar o documento *{{documento}}*, enviado por {{remetente}} ({{empresa}}), no *{{app}}*. Vale por {{minutos}} minutos. Não compartilhe este código com ninguém.',
        ],
        'signing_invite' => [
            'variables' => ['app', 'nome', 'remetente', 'empresa', 'documento', 'acao', 'prazo', 'link'],
            'required' => ['link'],
            'default' => "Olá, {{nome}}. Você recebeu o documento *{{documento}}*, enviado por {{remetente}} ({{empresa}}), para {{acao}} no *{{app}}*.\n\nPara abrir o documento, acesse: {{link}}\n\nPrazo: {{prazo}}.\n\n".self::PERSONAL,
        ],
        'signing_reminder' => [
            'variables' => ['app', 'nome', 'remetente', 'empresa', 'documento', 'acao', 'prazo', 'link'],
            'required' => ['link'],
            'default' => "Olá, {{nome}}. Lembrete: o documento *{{documento}}*, enviado por {{remetente}} ({{empresa}}), ainda aguarda você {{acao}} no *{{app}}*.\n\nPara abrir o documento, acesse: {{link}}\n\nPrazo: {{prazo}}.\n\n".self::PERSONAL,
        ],
        'envelope_completed' => [
            'variables' => ['app', 'nome', 'remetente', 'empresa', 'documento', 'link'],
            'required' => ['link'],
            'default' => "Olá, {{nome}}. O documento *{{documento}}*, enviado por {{remetente}} ({{empresa}}), foi concluído no *{{app}}*.\n\nPara baixar o documento, com a trilha de assinaturas, acesse em até ".CompletionService::LINK_DAYS." dias: {{link}}\n\n".self::PERSONAL,
        ],
    ];

    public static function supports(string $action): bool
    {
        return in_array($action, self::SUPPORTED, true);
    }

    /** Texto padrão da ação, com as variáveis (o que o editor mostra e o "Restaurar" devolve). */
    public static function default(string $action): ?string
    {
        return self::ACTIONS[$action]['default'] ?? null;
    }

    /** @return list<string> */
    public static function variables(string $action): array
    {
        return self::ACTIONS[$action]['variables'] ?? [];
    }

    /** @return list<string> */
    public static function required(string $action): array
    {
        return self::ACTIONS[$action]['required'] ?? [];
    }

    /** O que há de errado no texto editado de uma ação (null: pode salvar). */
    public static function problem(string $action, string $text): ?string
    {
        $used = SmsText::variables($text);
        if ($unknown = array_diff($used, self::variables($action))) {
            return 'Variável que esta ação não oferece: {{'.implode('}}, {{', $unknown).'}}.';
        }
        if ($missing = array_diff(self::required($action), $used)) {
            return 'O texto precisa ter {{'.implode('}}, {{', $missing).'}}.';
        }

        return null;
    }

    /**
     * @param  array<string, string|null>  $values  variáveis da ação (WhatsAppActions::VARIABLES; o link é o token)
     * @param  string|null  $custom  texto editado no Superadmin (null ou vazio: o padrão)
     */
    public static function render(string $action, array $values, ?string $custom = null): string
    {
        $template = trim((string) $custom) !== '' && ! self::asksToSign((string) $custom, self::variables($action), $values) ? (string) $custom : self::default($action);
        if ($template === null || ! self::supports($action)) {
            throw new \InvalidArgumentException('Ação sem texto comum no WhatsApp.');
        }

        return self::fill($template, self::values($values));
    }

    /**
     * O texto editado de um pedido, sem {{acao}}, pede para assinar, e esta pessoa só visualiza, aprova, homologa ou confirma o
     * recebimento: vale o texto padrão. Também no SMS.
     *
     * @param  list<string>  $offered  variáveis que a ação oferece
     * @param  array<string, string|null>  $values
     */
    public static function asksToSign(string $custom, array $offered, array $values): bool
    {
        return in_array('acao', $offered, true) && ! in_array($values['acao'] ?? 'assinar', ['', 'assinar'], true) && ! in_array('acao', SmsText::variables($custom), true);
    }

    /** Texto com os valores de exemplo (prévia da aba Mensagens). */
    public static function preview(string $action, ?string $custom = null): ?string
    {
        if (! self::supports($action)) {
            return null;
        }

        return self::render($action, self::examples(), $custom);
    }

    /** Valores de exemplo, como chegam do envio (o link é o token). @return array<string, string> */
    public static function examples(): array
    {
        return collect(WhatsAppActions::VARIABLES)->map(fn ($v) => $v['example'])->all() + ['acao' => 'assinar'];
    }

    /**
     * Valores prontos para o texto: primeiro nome, link por extenso, prazo vazio sem data e a empresa só quando
     * diferente de quem enviou e do próprio sistema.
     *
     * @param  array<string, string|null>  $values
     * @return array<string, string>
     */
    public static function values(array $values): array
    {
        $app = (string) config('app.name');
        $v = fn (string $k, string $default = '') => trim((string) ($values[$k] ?? '')) ?: $default;
        $from = $v('remetente', $app);
        $company = $v('empresa');

        return [
            'app' => $app,
            'codigo' => $v('codigo'),
            'minutos' => (string) VerificationCodes::TTL_MINUTES,
            'nome' => SmsService::firstName($v('nome')),
            'remetente' => $from,
            'empresa' => $company !== $from && $company !== $app ? $company : '',
            'documento' => $v('documento', 'Documento'),
            'acao' => $v('acao', 'assinar'),
            'prazo' => $v('prazo') === 'sem prazo definido' ? '' : $v('prazo'),
            'link' => $v('link') ? self::link($v('link')) : '',
        ];
    }

    /**
     * Troca as variáveis linha a linha: a linha com variáveis que ficaram todas vazias sai, "()" vazio some e
     * "Olá, ." vira "Olá.". As mesmas regras da prévia no navegador (Superadmin/WhatsApp/plainText.ts).
     *
     * @param  array<string, string>  $values
     */
    public static function fill(string $template, array $values): string
    {
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $template) ?: [] as $line) {
            $vars = SmsText::variables($line);
            if ($vars && collect($vars)->every(fn ($k) => ($values[$k] ?? '') === '')) {
                continue;
            }
            $line = (string) preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/i', fn ($m) => (string) ($values[strtolower($m[1])] ?? ''), $line);
            $line = (string) preg_replace('/\s*\(\s*\)/u', '', $line);
            $line = (string) preg_replace('/,\s*([.!?])/u', '$1', $line);
            $lines[] = rtrim((string) preg_replace('/[ \t]{2,}/', ' ', $line));
        }

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /** Link curto do convite (o /s/ redireciona para /assinar/). */
    public static function link(string $token): string
    {
        return rtrim((string) config('app.url'), '/').'/s/'.$token;
    }
}
