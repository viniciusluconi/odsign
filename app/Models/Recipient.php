<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Services\Notifier;
use App\Services\Pdf\PdfFont;
use App\Services\SigningService;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\ShortLink;
use App\Support\TaxId;
use App\Support\Text;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Recipient extends Model
{
    use HasFactory, HasNumericKey;

    /** Como a pessoa participa (Preparar mostra no campo Papel; "presencial" só chega pela API e assina como os outros). */
    public const TYPES = [
        'signer' => 'Assina',
        'in_person_signer' => 'Assina presencialmente',
        'cc' => 'Recebe uma cópia',
        'viewer' => 'Só visualiza',
    ];

    public const STATUS_LABELS = [
        'created' => 'Aguardando',
        'sent' => 'Enviado',
        'delivered' => 'Visualizado',
        'signed' => 'Assinado',
        'completed' => 'Concluído',
        'declined' => 'Recusou',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'previous_token_hash', 'share_token_hash', 'access_code', 'tax_id'];

    /**
     * Papéis de quem assina ("assinar como", Preparar e API `sign_as`), com os códigos da Clicksign (quem migra leva os
     * mesmos). Vazio = "Assinar", sem papel. Qualificações (`kind` sign) só entram no texto ("assinou como parte e
     * fiador") e se somam, até MAX_SIGN_AS; as ações (approve, ratify, receipt) ficam sozinhas e trocam o verbo do botão
     * e da trilha, com a mesma autenticação. "Outro" usa o texto livre de sign_as_label. Testemunha exige o CPF.
     */
    public const SIGN_AS = [
        'party' => ['label' => 'Parte', 'kind' => 'sign'],
        'contractor' => ['label' => 'Contratante', 'kind' => 'sign'],
        'contractee' => ['label' => 'Contratada', 'kind' => 'sign'],
        'witness' => ['label' => 'Testemunha', 'kind' => 'sign'],
        'surety' => ['label' => 'Fiador', 'kind' => 'sign'],
        'guarantor' => ['label' => 'Avalista', 'kind' => 'sign'],
        'joint_debtor' => ['label' => 'Devedor solidário', 'kind' => 'sign'],
        'co_responsible' => ['label' => 'Responsável solidário', 'kind' => 'sign'],
        'lessor' => ['label' => 'Locador', 'kind' => 'sign'],
        'lessee' => ['label' => 'Locatário', 'kind' => 'sign'],
        'seller' => ['label' => 'Vendedor', 'kind' => 'sign'],
        'buyer' => ['label' => 'Comprador', 'kind' => 'sign'],
        'transferor' => ['label' => 'Cedente', 'kind' => 'sign'],
        'transferee' => ['label' => 'Cessionário', 'kind' => 'sign'],
        'service_provider' => ['label' => 'Prestador(a) de serviços', 'kind' => 'sign'],
        'employer' => ['label' => 'Empregador(a)', 'kind' => 'sign'],
        'employee' => ['label' => 'Empregado(a)', 'kind' => 'sign'],
        'legal_representative' => ['label' => 'Representante legal', 'kind' => 'sign'],
        'attorney' => ['label' => 'Procurador', 'kind' => 'sign'],
        'intervening' => ['label' => 'Interveniente', 'kind' => 'sign'],
        'consenting_intervenor' => ['label' => 'Interveniente anuente', 'kind' => 'sign'],
        'consenting' => ['label' => 'Anuente', 'kind' => 'sign'],
        'issuer' => ['label' => 'Emitente', 'kind' => 'sign'],
        'endorser' => ['label' => 'Endossante', 'kind' => 'sign'],
        'other' => ['label' => 'Outro', 'kind' => 'sign'],
        'approve' => ['label' => 'Aprovar', 'kind' => 'approve'],
        'ratify' => ['label' => 'Homologar', 'kind' => 'ratify'],
        'receipt' => ['label' => 'Acusar recebimento', 'kind' => 'receipt'],
    ];

    /** Qualificações por pessoa (ex.: parte e fiador, como a Clicksign permite). */
    public const MAX_SIGN_AS = 3;

    /**
     * Papéis válidos, na ordem escolhida: só códigos conhecidos, sem repetir, uma ação sozinha ou até MAX_SIGN_AS
     * qualificações; "Outro" só com o texto ($label).
     *
     * @return list<string>
     */
    public static function cleanSignAs(mixed $keys, ?string $label = null): array
    {
        $keys = collect(is_array($keys) ? $keys : (is_string($keys) && $keys !== '' ? explode(',', $keys) : []))
            ->map(fn ($k) => is_string($k) ? trim($k) : null)
            ->filter(fn ($k) => $k && isset(self::SIGN_AS[$k]) && ($k !== 'other' || filled($label)))
            ->unique()->values();
        $action = $keys->first(fn ($k) => self::SIGN_AS[$k]['kind'] !== 'sign');

        return $action ? [$action] : $keys->take(self::MAX_SIGN_AS)->all();
    }

    protected $casts = [
        'whatsapp_auth' => 'boolean',
        'sms_auth' => 'boolean',
        'require_tax_id' => 'boolean',
        'sign_as' => 'array',
        'auth_methods' => 'array',
        'code_via' => 'array',
        'initials' => 'boolean',
        'initialed_at' => 'datetime',
        'attachment_requests' => 'array',
        'save_contact' => 'boolean',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'consent_at' => 'datetime',
        'signed_at' => 'datetime',
        'declined_at' => 'datetime',
        'token_expires_at' => 'datetime',
        'previous_token_expires_at' => 'datetime',
        'share_token_expires_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Link revogado (a pessoa trocada na correção): o anterior guardado na conclusão e o link para compartilhar
        // também deixam de valer, e o próximo link para compartilhar sai diferente (share_nonce).
        static::saving(function (Recipient $r) {
            if ($r->isDirty('token_hash') && $r->token_hash === null) {
                $r->previous_token_hash = null;
                $r->previous_token_expires_at = null;
                if ($r->share_token_hash !== null) {
                    $r->share_token_hash = null;
                    $r->share_token_expires_at = null;
                    $r->share_nonce = (int) $r->share_nonce + 1;
                }
            }
        });
    }

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class);
    }

    /** Contato da agenda da conta ligado ao destinatário em Preparar (App\Services\ContactBook). */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** Celular (WhatsApp) sempre gravado só com dígitos e o código do país; inválido vira vazio. */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn ($value) => Phone::stored(is_string($value) ? $value : null));
    }

    public const CHANNELS = ['email' => 'E-mail', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS'];

    /**
     * Forma de autenticação do signatário, escolhida em Preparar ao lado da forma de envio. A assinatura vai para a
     * trilha de assinaturas anexada ao documento final (não há campos a posicionar).
     */
    public const AUTH_METHODS = [
        'link' => 'Link pessoal',
        'signature' => 'Assinatura na tela',
        'email' => 'Código por e-mail',
        'sms' => 'Código por SMS',
        'whatsapp' => 'Código pelo WhatsApp',
        'document' => 'Documento pessoal',
        'selfie' => 'Selfie com documento',
        'whatsapp_sign' => 'Assinatura pelo WhatsApp',
    ];

    /**
     * Ordem das etapas na assinatura quando há várias formas (28/11/2026): desenhar, fotografar o documento, a selfie e,
     * por último, o código (que conclui). O link pessoal vale sozinho.
     */
    public const AUTH_ORDER = ['signature', 'document', 'selfie', 'email', 'sms', 'whatsapp', 'link', 'whatsapp_sign'];

    /**
     * Formas que valem sozinhas: o link pessoal e a assinatura pelo WhatsApp (11/12/2026: o PDF na conversa, o toque em
     * Assinar e a confirmação com o CPF no próprio WhatsApp; sem o celular, o link pessoal de reserva).
     */
    public const SOLO_AUTH = ['whatsapp_sign', 'link'];

    /** Formas que guardam fotos (identity_documents): frente e verso do documento, ou a selfie com o documento. */
    public const PHOTO_METHODS = ['document', 'selfie'];

    /** Formas com token de 6 dígitos pedido na hora de assinar => canal do código. */
    public const TOKEN_METHODS = ['email' => 'e-mail', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

    /** Tipos que assinam (e por isso têm forma de autenticação). */
    public const SIGNER_TYPES = ['signer', 'in_person_signer'];

    /**
     * Tamanho do token do link pessoal: 11 caracteres base62 = 65,5 bits de entropia, o menor tamanho acima do mínimo
     * de 64 bits da OWASP para identificadores secretos (o link vale como credencial; ainda há validade e limite de
     * tentativas por IP).
     */
    public const TOKEN_LENGTH = 11;

    /**
     * Forma de envio: a escolhida na tela Preparar (e-mail, WhatsApp ou SMS). Registros antigos, sem a escolha
     * gravada: WhatsApp quando só há celular; e-mail nos demais casos.
     */
    public function channel(): string
    {
        // Lido direto dos atributos: o método channel() tem o mesmo nome da coluna (o Eloquent o trataria como relação).
        $chosen = $this->attributes['channel'] ?? null;
        if (is_string($chosen) && isset(self::CHANNELS[$chosen])) {
            return $chosen === 'email' || $this->phone ? $chosen : 'email';
        }

        return ! $this->email && $this->phone ? 'whatsapp' : 'email';
    }

    /** Nome da forma de envio para a trilha de auditoria ("por e-mail", "por WhatsApp", "por SMS"). */
    public function channelLabel(): string
    {
        return $this->channel() === 'email' ? 'e-mail' : self::CHANNELS[$this->channel()];
    }

    /**
     * Método de identificação usado pelo participante (comprovante e verificação), ex.: "Link pessoal enviado por
     * WhatsApp com confirmação por código no WhatsApp". Ninguém assina aqui com o próprio certificado ICP-Brasil,
     * então nunca é "assinatura qualificada".
     */
    public function methodLabel(): string
    {
        $byWhatsApp = $this->hasAuth('whatsapp_sign') && $this->signedByWhatsApp();
        $via = match (true) {
            $byWhatsApp => 'Documento enviado pelo WhatsApp',
            $this->channel() === 'whatsapp' => 'Link pessoal enviado por WhatsApp',
            $this->channel() === 'sms' => 'Link pessoal enviado por SMS',
            default => 'Link pessoal enviado por e-mail',
        };
        $confirm = array_filter([
            $this->whatsapp_auth ? 'confirmação por código '.(($this->code_via['open'] ?? null) === 'sms' ? 'por SMS' : 'no WhatsApp') : null,
            $this->sms_auth ? 'confirmação por código por SMS' : null,
            $this->access_code ? 'código de acesso' : null,
        ]);
        $auth = implode('; ', array_map(fn ($m) => match ($m) {
            'link' => 'assinatura confirmada pelo link pessoal',
            'signature' => 'assinatura desenhada na tela',
            'email' => 'assinatura confirmada por código enviado por e-mail',
            'sms' => 'assinatura confirmada por código enviado por SMS',
            'whatsapp' => 'assinatura confirmada por código enviado '.SigningService::tokenVia($this->tokenVia()),
            'document' => $this->documentSides(),
            'selfie' => 'selfie com o documento pessoal fotografada pela '.str_replace(' do navegador', '', $this->selfie()?->cameraLabel() ?? 'câmera'),
            'whatsapp_sign' => $byWhatsApp ? 'assinatura pelo botão Assinar no WhatsApp, confirmada com o CPF e o aceite no próprio WhatsApp' : 'assinatura confirmada pelo link pessoal',
        }, $this->authMethods())) ?: null;
        if ($this->requiresTaxId() && $this->tax_id) {
            $auth = ($auth ? $auth.'; ' : '').TaxId::label($this->tax_id).' informado antes de assinar';
        }

        return $via.($confirm ? ' com '.implode(' e ', $confirm) : '').($auth ? '; '.$auth : '');
    }

    /**
     * Forma de autenticação na assinatura. Null: quem não assina (cópia, visualização) ou destinatário anterior a esta
     * opção, que assina pelos campos posicionados no documento (fluxo antigo).
     */
    public function authMethod(): ?string
    {
        return $this->authMethods()[0] ?? null;
    }

    /**
     * Formas de autenticação do signatário, na ordem das etapas (AUTH_ORDER). Destinatário anterior à lista: só a
     * principal (auth_method). Vazio: quem não assina ou quem assina pelos campos posicionados (fluxo antigo).
     *
     * @return list<string>
     */
    public function authMethods(): array
    {
        if (! $this->signs()) {
            return [];
        }
        $list = $this->auth_methods;
        if (! is_array($list) || ! $list) {
            $list = [$this->attributes['auth_method'] ?? null];
        }

        return self::normalizeAuth($list);
    }

    public function hasAuth(string $method): bool
    {
        return in_array($method, $this->authMethods(), true);
    }

    /**
     * Combinação válida, na ordem das etapas: só formas conhecidas, sem repetir; o link pessoal só vale sozinho (com outra
     * forma, sai); um código por pessoa (o primeiro da ordem: e-mail, SMS, WhatsApp).
     *
     * @param  array<int, mixed>  $methods
     * @return list<string>
     */
    public static function normalizeAuth(array $methods): array
    {
        $picked = array_values(array_filter(self::AUTH_ORDER, fn ($m) => in_array($m, $methods, true)));
        // Assinatura pelo WhatsApp vale sozinha ou com o documento pessoal (12/12/2026: a foto da frente e do verso no Flow).
        if (in_array('whatsapp_sign', $picked, true)) {
            return in_array('document', $picked, true) ? ['document', 'whatsapp_sign'] : ['whatsapp_sign'];
        }
        if (count($picked) > 1) {
            $picked = array_values(array_diff($picked, ['link']));
        }
        $token = null;

        return array_values(array_filter($picked, function ($m) use (&$token) {
            if (! isset(self::TOKEN_METHODS[$m])) {
                return true;
            }
            if ($token) {
                return false;
            }
            $token = $m;

            return true;
        }));
    }

    /**
     * A coluna auth_methods já existe (migração de 28/11/2026). Até a migração rodar, gravar só a forma principal: o
     * código novo não pode quebrar o salvar enquanto o banco não tem a coluna.
     */
    public static function storesAuthList(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('recipients', 'auth_methods');
    }

    /** O código de 6 dígitos da assinatura (e-mail, SMS ou WhatsApp), quando uma das formas pede. */
    public function tokenMethod(): ?string
    {
        foreach ($this->authMethods() as $m) {
            if (isset(self::TOKEN_METHODS[$m])) {
                return $m;
            }
        }

        return null;
    }

    /** Por onde saiu o código que a pessoa confirmou ao assinar: a forma escolhida ou a reserva que entrou no lugar dela. */
    public function tokenVia(): ?string
    {
        return $this->code_via['token'] ?? $this->tokenMethod();
    }

    /** Guarda o canal de um código confirmado (open: para abrir; token: na assinatura) quando não foi o pedido ($via nulo: foi). */
    public function rememberCodeVia(string $step, ?string $via): void
    {
        $codes = array_filter([$step => $via] + ($this->code_via ?? []));
        if ($codes !== ($this->code_via ?? [])) {
            $this->forceFill(['code_via' => $codes ?: null])->save();
        }
    }

    public function signs(): bool
    {
        return in_array($this->type, self::SIGNER_TYPES, true);
    }

    /**
     * O remetente pediu o CPF ou o CNPJ antes da assinatura (opção marcada por padrão em Preparar). Destinatário
     * anterior à opção (nulo) não é perguntado.
     */
    public function requiresTaxId(): bool
    {
        // Testemunha sempre informa o CPF (a trilha identifica quem testemunhou); na assinatura pelo WhatsApp, o CPF é a
        // confirmação (obrigatório, 11/12/2026).
        return $this->signs() && ($this->require_tax_id === true || $this->isWitness() || $this->hasAuth('whatsapp_sign'));
    }

    /** O número serve para assinar: dígitos certos e, para a testemunha, um CPF (quem testemunha é a pessoa). */
    public function acceptsTaxId(?string $value): bool
    {
        return TaxId::valid($value) && (! $this->isWitness() || TaxId::kind($value) === 'cpf');
    }

    /**
     * Papéis escolhidos (códigos de SIGN_AS) de quem assina; vazio = "Assinar", sem papel.
     *
     * @return list<string>
     */
    public function signAs(): array
    {
        return $this->signs() ? self::cleanSignAs($this->sign_as, $this->attributes['sign_as_label'] ?? null) : [];
    }

    /** @return list<string> nomes dos papéis ("Parte", "Fiador", o texto livre de "Outro") */
    public function signAsLabels(): array
    {
        return array_map(fn ($k) => $k === 'other' ? (string) $this->attributes['sign_as_label'] : self::SIGN_AS[$k]['label'], $this->signAs());
    }

    /** "Parte e fiador", "Testemunha", "Aprovar"; null sem papel. */
    public function signAsLabel(): ?string
    {
        $labels = $this->signAsLabels();
        if (! $labels) {
            return null;
        }
        $rest = array_map(fn ($l) => mb_strtolower($l), array_slice($labels, 1));

        return $labels[0].($rest ? (count($rest) > 1 ? ', '.implode(', ', array_slice($rest, 0, -1)).' e '.end($rest) : ' e '.$rest[0]) : '');
    }

    /** sign (assinatura), approve (aprovação), ratify (homologação) ou receipt (confirmação de recebimento). */
    public function signKind(): string
    {
        $first = $this->signAs()[0] ?? null;

        return $first ? self::SIGN_AS[$first]['kind'] : 'sign';
    }

    /** O que se pede à pessoa ("para você ..."): assinar, visualizar, aprovar, homologar ou confirmar o recebimento. */
    public function askedTo(): string
    {
        return $this->type === 'viewer' ? 'visualizar' : (['approve' => 'aprovar', 'ratify' => 'homologar', 'receipt' => 'confirmar o recebimento'][$this->signKind()] ?? 'assinar');
    }

    public function isWitness(): bool
    {
        return in_array('witness', $this->signAs(), true);
    }

    /**
     * Frase da trilha para a parte concluída: "assinou como parte e fiador o envelope", "aprovou o envelope",
     * "homologou o envelope", "acusou o recebimento do envelope", "visualizou e concluiu o envelope".
     */
    public function signedSentence(): string
    {
        if ($this->type === 'viewer') {
            return 'visualizou e concluiu o envelope';
        }

        return match ($this->signKind()) {
            'approve' => 'aprovou o envelope',
            'ratify' => 'homologou o envelope',
            'receipt' => 'acusou o recebimento do envelope',
            default => 'assinou'.$this->signAsPhrase().' o envelope',
        };
    }

    /** Verbo do botão e da página de assinatura: "Assinar", "Aprovar", "Homologar", "Acusar recebimento". */
    public function actionLabel(): string
    {
        return match ($this->signKind()) {
            'approve' => 'Aprovar',
            'ratify' => 'Homologar',
            'receipt' => 'Acusar recebimento',
            default => 'Assinar',
        };
    }

    /** " como parte e fiador" (minúsculas), para juntar às frases da trilha; vazio sem papel e nas ações. */
    public function signAsPhrase(): string
    {
        $label = $this->signAsLabel();

        return $label && $this->signKind() === 'sign' ? ' como '.mb_strtolower($label) : '';
    }

    /** Rubricar todas as páginas dos documentos (só quem assina; a rubrica sai na margem de cada página na conclusão). */
    public function initialsAllPages(): bool
    {
        return $this->signs() && $this->initials === true;
    }

    /** Partículas que não contam como sobrenome, tratamentos que não são o nome e o que só acompanha o sobrenome (Castro Filho). */
    protected const NAME_PARTICLES = ['da', 'das', 'de', 'do', 'dos', 'e'];

    protected const NAME_TITLES = ['dr', 'dra', 'sr', 'sra'];

    protected const NAME_SUFFIXES = ['filho', 'filha', 'neto', 'neta', 'junior', 'jr', 'sobrinho', 'sobrinha'];

    /**
     * O nome que sai na rubrica (23/12/2026; antes, as iniciais): o primeiro nome ("Fabio"). Quando outra pessoa que rubrica o
     * envelope tem o mesmo primeiro nome, a primeira letra dele e o último sobrenome ("F Moura"). Quem já rubricou continua com o
     * que confirmou: pessoa posta depois, numa correção, não muda a rubrica dela. Sem nenhuma letra que o PDF desenhe, "—".
     */
    public function initialsText(): string
    {
        $words = $this->nameWords();
        if (! $words) {
            return '—';
        }
        $key = fn (string $w) => Str::lower(Str::ascii($w));
        $same = count($words) > 1 && $this->envelope?->recipients->contains(fn (self $r) => $r->getKey() !== $this->getKey() && $r->initialsAllPages()
            && ! ($this->initialed_at && $r->created_at?->gt($this->initialed_at)) && $key($r->nameWords()[0] ?? '') === $key($words[0]));
        if (! $same) {
            return mb_substr($words[0], 0, 24);
        }
        $last = array_pop($words);
        if (count($words) > 1 && in_array(rtrim($key($last), '.'), self::NAME_SUFFIXES, true)) {
            $last = array_pop($words).' '.$last;
        }

        return mb_substr($words[0], 0, 1).' '.mb_substr($last, 0, 24);
    }

    /**
     * Palavras do nome para a rubrica, sem partículas nem tratamento: "SERGIO DE NUNES" → Sergio, Nunes. Nome que é um e-mail vale até o @.
     *
     * @return list<string>
     */
    protected function nameWords(): array
    {
        $name = trim(PdfFont::drawable((string) Text::nfc($this->name)));
        if (preg_match('/^([^\s@]+)@\S+$/u', $name, $m)) {
            $name = (string) preg_replace('/[._+\-\d]+/u', ' ', $m[1]);
        }
        $words = array_values(array_filter(preg_split('/\s+/u', $name) ?: [], fn ($w) => preg_match('/\p{L}/u', $w) && ! in_array(mb_strtolower($w), self::NAME_PARTICLES, true)));
        if (count($words) > 1 && in_array(rtrim(mb_strtolower($words[0]), '.'), self::NAME_TITLES, true)) {
            array_shift($words);
        }

        // Tudo em maiúsculas ou em minúsculas: só a primeira letra maiúscula, para a letra cursiva; "McArthur" fica como está.
        return array_map(fn ($w) => in_array($w, [mb_strtoupper($w), mb_strtolower($w)], true) ? mb_convert_case($w, MB_CASE_TITLE) : $w, $words);
    }

    /** Documentos enviados por quem assina (pedidos em Preparar). */
    public function attachments(): HasMany
    {
        return $this->hasMany(RecipientAttachment::class)->orderBy('id');
    }

    /** Token de 6 dígitos pedido na hora de assinar: por e-mail ou pelo celular (SMS ou WhatsApp). */
    public function usesToken(): bool
    {
        return $this->tokenMethod() !== null;
    }

    /** Token pelo celular (SMS ou WhatsApp): exige o celular do destinatário. */
    /** Códigos que esta pessoa vai receber pelo canal: o de assinar e o de abrir o documento. */
    public function codesBy(string $channel): int
    {
        return (int) $this->hasAuth($channel) + (int) (bool) ($channel === 'sms' ? $this->sms_auth : $this->whatsapp_auth);
    }

    public function usesMobileToken(): bool
    {
        return in_array($this->tokenMethod(), ['sms', 'whatsapp'], true);
    }

    /** Para onde vai o token de assinatura: o e-mail (token por e-mail) ou o celular (SMS e WhatsApp). */
    public function tokenDestination(): ?string
    {
        if (! $this->usesToken()) {
            return null;
        }

        return $this->tokenMethod() === 'email' ? ($this->email ?: null) : ($this->phone ?: null);
    }

    /** Destino do token parcialmente oculto, para a tela de assinatura e a trilha. */
    public function tokenDestinationMasked(): string
    {
        return $this->tokenMethod() === 'email' ? self::maskEmail($this->email) : Phone::mask($this->phone);
    }

    /** "ma***@empresa.com.br": as duas primeiras letras do usuário e o domínio. */
    public static function maskEmail(?string $email): string
    {
        if (! $email || ! str_contains($email, '@')) {
            return '';
        }
        [$user, $domain] = explode('@', $email, 2);

        return mb_substr($user, 0, min(2, max(1, mb_strlen($user) - 1))).'***@'.$domain;
    }

    /** "Assinatura na tela", ou as formas juntas: "Assinatura na tela + Selfie com documento + Código por SMS". */
    public function authLabel(): ?string
    {
        return implode(' + ', array_map(fn ($m) => self::AUTH_METHODS[$m], $this->authMethods())) ?: null;
    }

    /** As mesmas formas como foram usadas: o código pelo WhatsApp que saiu por SMS aparece como Código por SMS. */
    public function usedAuthLabel(): ?string
    {
        return implode(' + ', array_map(fn ($m) => self::AUTH_METHODS[isset(self::TOKEN_METHODS[$m]) ? $this->tokenVia() : $m], $this->authMethods())) ?: null;
    }

    /**
     * O que vale no convite de agora, guardado no registro dele na trilha: uma correção pode trocar depois a participação, a
     * forma de envio e a de autenticação.
     *
     * @return array{type: string, channel: string, auth: list<string>}
     */
    public function invitationTerms(): array
    {
        // Quem tem e-mail recebe por ele; o envio pelo celular, junto, tem linha própria na trilha (QueuedNotices).
        return ['type' => (string) $this->type, 'channel' => $this->email ? 'email' : $this->channel(), 'auth' => $this->authMethods()];
    }

    /** Como a assinatura foi autenticada, para a trilha de assinaturas e o comprovante (as formas, separadas por ";"). */
    public function authEvidence(): ?string
    {
        return implode('; ', array_filter(array_map(fn ($m) => $this->authEvidenceFor($m), $this->authMethods()))) ?: null;
    }

    protected function authEvidenceFor(string $method): ?string
    {
        return match ($method) {
            'link' => 'Acesso pelo link pessoal enviado por '.$this->channelLabel().' e assinatura confirmada na tela',
            'signature' => 'Assinatura desenhada na tela',
            'email' => 'Código de 6 dígitos enviado por e-mail para '.self::maskEmail($this->email).' e confirmado na assinatura',
            'sms' => 'Código de 6 dígitos enviado por SMS para '.Phone::mask($this->phone).' e confirmado na assinatura',
            'whatsapp' => 'Código de 6 dígitos enviado '.SigningService::tokenVia($this->tokenVia()).' para '.Phone::mask($this->phone).' e confirmado na assinatura',
            'document' => $this->documentEvidence(),
            'selfie' => $this->selfieEvidence(),
            'whatsapp_sign' => $this->whatsappSignEvidence(),
            default => null,
        };
    }

    /** Confirmou a assinatura pelo WhatsApp (toque em Assinar e o Flow com o CPF), e não pelo link pessoal de reserva. */
    public function signedByWhatsApp(): bool
    {
        return $this->whatsappSignings()->whereNotNull('confirmed_at')->exists();
    }

    public function whatsappSignings(): HasMany
    {
        return $this->hasMany(WhatsappSigning::class);
    }

    protected function whatsappSignEvidence(): string
    {
        $s = $this->whatsappSignings()->whereNotNull('confirmed_at')->latest('confirmed_at')->first();
        if (! $s) {
            return 'Acesso pelo link pessoal enviado por WhatsApp e assinatura confirmada na tela';
        }
        $tz = $this->envelope?->sender?->timezone ?: Dates::tz();
        $at = fn ($t) => $t?->copy()->timezone($tz)->format('d/m/Y H:i:s');

        return 'Documento (SHA-256 '.$s->pdf_sha256.') enviado pelo WhatsApp para '.Phone::mask($this->phone)
            .($s->clicked_at ? '; toque em Assinar em '.$at($s->clicked_at) : '')
            .'; CPF e aceite do termo confirmados no WhatsApp em '.$at($s->confirmed_at);
    }

    protected function documentEvidence(): string
    {
        $docs = $this->relationLoaded('identityDocuments') ? $this->identityDocuments : $this->identityDocuments()->get();
        $front = $docs->firstWhere('side', 'front');
        $type = $front?->declaredLabel();

        $camera = ($front?->analysis['capture']['source'] ?? null) === 'whatsapp' ? 'pela câmera do celular, no WhatsApp' : 'pela câmera do navegador';

        $what = $docs->firstWhere('side', 'back') || ! $front ? 'frente e verso fotografados' : 'lado com a foto fotografado';

        return 'Documento pessoal'.($type ? " ({$type})" : '').': '.$what.' '.$camera;
    }

    /** Documento pessoal no resumo das formas: frente e verso (a página) ou uma foto só (o Flow do WhatsApp, 12/12/2026). */
    protected function documentSides(): string
    {
        $docs = $this->relationLoaded('identityDocuments') ? $this->identityDocuments : $this->identityDocuments()->get();
        $single = $docs->firstWhere('side', 'front') && ! $docs->firstWhere('side', 'back');

        return $single ? 'documento pessoal (o lado com a foto) fotografado pela câmera' : 'documento pessoal (frente e verso) fotografado pela câmera';
    }

    protected function selfieEvidence(): string
    {
        $selfie = $this->selfie();

        return 'Selfie com o documento pessoal'.($selfie ? " ({$selfie->declaredLabel()})" : '').': rosto e documento fotografados juntos pela '.($selfie?->cameraLabel() ?? 'câmera do navegador').', com o rosto detectado na moldura e o documento ao lado';
    }

    protected function selfie(): ?IdentityDocument
    {
        return ($this->relationLoaded('identityDocuments') ? $this->identityDocuments : $this->identityDocuments()->get())->firstWhere('side', 'selfie');
    }

    public function identityDocuments(): HasMany
    {
        return $this->hasMany(IdentityDocument::class)->orderByRaw("CASE side WHEN 'front' THEN 0 WHEN 'back' THEN 1 ELSE 2 END");
    }

    /** Papel no modelo (Cliente, Testemunha); sem ele, o nome da pessoa que já está no modelo. */
    public function roleLabel(): ?string
    {
        return $this->role_name ?: $this->name;
    }

    /** E-mail ou celular (forma de envio) para trilha de auditoria e certificado. */
    public function contactLabel(): string
    {
        return $this->email ?: Phone::format($this->phone);
    }

    /** Na ordem em que foram postos (a do botão Próximo na assinatura), como Envelope::fields. */
    public function fields(): HasMany
    {
        return $this->hasMany(Field::class)->orderBy('id');
    }

    public function needsAction(): bool
    {
        return in_array($this->type, ['signer', 'in_person_signer', 'viewer'], true);
    }

    public function isDone(): bool
    {
        return in_array($this->status, ['signed', 'completed', 'declined'], true);
    }

    /**
     * Gera um novo link seguro: token aleatório (CSPRNG) de TOKEN_LENGTH caracteres, guardado só como hash. Também é o
     * código do link curto (APP_URL/s/{token}); os tokens antigos, de 40 caracteres, valem até expirar.
     *
     * Vale até o prazo do envelope (sem prazo, enquanto ele estiver em curso) ou, depois de concluído, até $until. O novo
     * link substitui o anterior; reenvio, lembrete e correção usam repeatToken(), que não troca o do convite. $keepCurrent
     * (na conclusão do envelope): o link atual continua valendo até a própria validade, para quem acabou de assinar seguir
     * na mesma página até ver o documento concluído, enquanto o novo vai no e-mail com a via assinada.
     */
    public function issueToken(?CarbonInterface $until = null, bool $keepCurrent = false): string
    {
        do {
            $token = Str::random(self::TOKEN_LENGTH);
            $hash = hash('sha256', $token);
        } while (static::withoutGlobalScopes()->where(fn ($q) => $q->where('token_hash', $hash)->orWhere('previous_token_hash', $hash)->orWhere('share_token_hash', $hash))->exists());
        $keep = $keepCurrent && $this->token_hash;
        $this->forceFill([
            'previous_token_hash' => $keep ? $this->token_hash : null,
            'previous_token_expires_at' => $keep ? ($this->token_expires_at?->isFuture() ? $this->token_expires_at : $until) : null,
            'token_hash' => $hash,
            'token_expires_at' => $until ?? $this->envelope?->deadline(),
        ])->save();

        return $token;
    }

    /**
     * Link para compartilhar ("Copiar link" na página do envelope) e o do "Assinar" do app e do iPhone: o mesmo endereço
     * enquanto valer, ao lado do link do convite, que continua valendo (antes, o "Assinar" do app trocava o link e o do
     * e-mail parava de abrir). O token é derivado da chave do app (HMAC do destinatário e de share_nonce), então não
     * precisa ficar guardado: no banco fica só o hash, como os outros. Vale até o prazo do envelope (sem prazo, enquanto ele
     * estiver em curso) e é revogado quando a pessoa é trocada na correção, saindo diferente depois.
     */
    public function shareToken(): string
    {
        $token = $this->deriveShareToken();
        $this->forceFill([
            'share_token_hash' => hash('sha256', $token),
            'share_token_expires_at' => $this->envelope?->deadline(),
        ])->save();

        return $token;
    }

    /** HMAC-SHA256 do destinatário com a chave do app, em TOKEN_LENGTH caracteres alfanuméricos (o alfabeto do Str::random). */
    protected function deriveShareToken(): string
    {
        $raw = hash_hmac('sha256', "recipient-share:{$this->id}:".(int) $this->share_nonce, (string) config('app.key'), true);
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $token = '';
        for ($i = 0; strlen($token) < self::TOKEN_LENGTH; $i++) {
            $token .= $alphabet[ord($raw[$i]) % 62];
        }

        return $token;
    }

    /**
     * Link de um novo aviso para quem já tem convite valendo (reenvio, lembrete, aviso de expiração e correção que não
     * trocou o contato, o tipo nem a ordem): o mesmo link para compartilhar, sem trocar o do convite. Assim, qualquer
     * mensagem que a pessoa abrir funciona (antes, o reenvio invalidava o link anterior e a mensagem antiga dava 404).
     * Sem convite valendo (nunca enviado ou revogado), um link novo. Com o prazo mudado na correção, o link do convite acompanha.
     */
    public function repeatToken(): string
    {
        if (! $this->token_hash) {
            return $this->issueToken();
        }
        $this->forceFill(['token_expires_at' => $this->envelope?->deadline()]);

        return $this->shareToken();
    }

    public static function findByToken(string $token): ?self
    {
        $hash = hash('sha256', $token);

        return static::where('token_hash', $hash)->first()
            ?? static::where('previous_token_hash', $hash)->first()
            ?? static::where('share_token_hash', $hash)->first();
    }

    /** Validade do link informado (o atual, o anterior guardado na conclusão ou o link para compartilhar). */
    public function tokenExpiresAt(string $token): ?Carbon
    {
        $hash = hash('sha256', $token);
        if (hash_equals((string) $this->token_hash, $hash)) {
            return $this->token_expires_at;
        }
        if (hash_equals((string) $this->share_token_hash, $hash)) {
            return $this->share_token_expires_at;
        }

        return hash_equals((string) $this->previous_token_hash, $hash) ? $this->previous_token_expires_at : $this->token_expires_at;
    }

    /** Link de assinatura para e-mails: pelo domínio curto ou, sem ele, sempre a partir do APP_URL (nunca do Host da requisição). */
    public function signingUrl(string $token): string
    {
        return ShortLink::on() ? ShortLink::signing($token) : Notifier::url('signing.show', $token);
    }
}
