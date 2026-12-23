<?php

namespace App\Services\Docs;

use App\Http\Controllers\Api\AccountApiController;
use App\Http\Controllers\Api\EnvelopeApiController;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Field;
use App\Models\Recipient;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Billing\AccountUsage;
use App\Services\Help\HelpCenter;
use App\Services\OAuth\OAuthServer;
use App\Services\SendingCapabilities;
use App\Services\SignerAttachments;
use App\Support\Brand;
use App\Support\ErrorPage;

/**
 * Contrato da API REST v1 (OpenAPI 3.1), montado a partir das constantes do código (estados, tipos, formas de
 * autenticação, eventos de webhook): a lista nunca fica diferente do que a API aceita. Fonte única de:
 * - /api/openapi.json e /api/openapi.yaml do app (Postman, Insomnia, geradores de SDK), lidos também pela referência
 *   interativa da central de ajuda, que fica no site (fora deste app), junto com /api/public/site (api);
 * - docs/openapi.yaml no repositório (php artisan api:spec; o teste confere se está em dia).
 *
 * Descrições em Markdown. Extensões próprias: x-odsign-sample (valores dos exemplos de código e do console),
 * x-odsign-effect (o que a chamada muda de verdade: o console pede confirmação) e x-odsign-binary (download).
 */
class OpenApiSpec
{
    public const VERSION = '1.0.0';

    /** Exemplo usado em todos os textos (UUID v7, como os do app). */
    public const SAMPLE_ID = '01a1cc92-f28f-73b8-8dcc-f15232d31a3f';

    public static function appUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public static function baseUrl(): string
    {
        return self::appUrl().'/api/v1';
    }

    /** @return array<string, mixed> */
    public static function document(): array
    {
        $name = Brand::name();
        $site = 'https://'.config('site.domain');
        $guides = HelpCenter::collection('integracoes') ?? HelpCenter::apiReference();

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => "{$name} API",
                'version' => self::VERSION,
                'summary' => 'Envie documentos para assinatura eletrônica, acompanhe e baixe o documento assinado a partir dos seus sistemas.',
                'description' => self::md(<<<MD
                    API REST do {$name}: crie envelopes com documentos e destinatários, escolha como cada pessoa confirma a
                    assinatura, envie, acompanhe, anule e baixe o documento assinado, a trilha de assinaturas e as provas
                    de integridade. Os eventos chegam ao seu sistema pelos webhooks de saída (seção `webhooks`).

                    - **Autenticação:** token pessoal no cabeçalho `Authorization: Bearer ods_...`, criado por um
                      administrador em Configurações › API e automações, aba Tokens, ou o access token de um aplicativo
                      conectado pelo OAuth 2.0 (`Bearer odat_...`, só com os escopos autorizados; veja o guia de
                      aplicativos conectados).
                    - **Formato:** JSON em UTF-8 (envie `Accept: application/json`); a criação de envelope é
                      `multipart/form-data` (arquivos); downloads devolvem o próprio arquivo.
                    - **Limite de uso:** 120 requisições por minuto para cada usuário, somados os tokens dele (cabeçalhos
                      `X-RateLimit-*`); cada aplicativo conectado tem o próprio limite.
                    - **Não há ambiente de testes separado:** as chamadas agem na conta real. Para testar sem enviar
                      nada, crie rascunhos (`send` ausente ou `0`): eles não saem para ninguém e não contam no limite
                      mensal de envelopes.

                    Guias, exemplos completos e boas práticas: {$guides}.
                    MD),
                'termsOfService' => $site.'/termos-de-uso',
                'contact' => ['name' => "Suporte {$name}", 'url' => $site.'/contato'],
            ],
            'servers' => [['url' => self::baseUrl(), 'description' => 'Produção']],
            'security' => [['token' => []]],
            'tags' => [
                ['name' => 'Conta', 'description' => 'A conta e o usuário do token, o plano, os limites e o uso do mês e as formas disponíveis no envio.'],
                ['name' => 'Envelopes', 'description' => 'Criar, listar e detalhar envelopes (documentos + destinatários).'],
                ['name' => 'Modelos', 'description' => 'Listar e detalhar modelos de envelope e criar um envelope a partir de um modelo.'],
                ['name' => 'Envio', 'description' => 'Enviar um rascunho, reenviar o convite e anular um envelope em curso.'],
                ['name' => 'Auditoria', 'description' => 'Trilha de auditoria: cada ação registrada no envelope, com data, IP e origem.'],
                ['name' => 'Documentos', 'description' => 'Downloads do envelope concluído: documento assinado, original, trilha completa e provas.'],
            ],
            'paths' => self::paths(),
            'webhooks' => self::webhooks(),
            'components' => [
                'securitySchemes' => [
                    'token' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'ods_ + 48 caracteres',
                        'description' => self::md(<<<'MD'
                            Token pessoal criado por um administrador em **Configurações › API e automações**, aba **Tokens**
                            (exibido uma única vez). Age em nome do usuário que o criou e com o perfil dele: administrador
                            alcança todos os envelopes da conta; os demais perfis, só os que enviaram. Token revogado, usuário
                            bloqueado ou excluído e conta suspensa pela equipe do ODSign invalidam o token na hora (`401`).
                            MD),
                    ],
                    'oauth' => [
                        'type' => 'oauth2',
                        'description' => self::md(<<<'MD'
                            Access token de um aplicativo conectado (Authorization Code com PKCE S256, só para aplicativos
                            cadastrados pela equipe). Vale 1 hora, age em nome do administrador que autorizou e só com os
                            escopos autorizados (`403` com `code: insufficient_scope` fora deles). Renove com o refresh
                            token, que é rotativo. Token vencido, revogado ou de aplicativo desconectado: `401` com
                            `WWW-Authenticate: Bearer error="invalid_token"`. Conta suspensa pela equipe do ODSign ou
                            usuário bloqueado: `403` com `code: inactive`, sem desconectar.
                            MD),
                        'flows' => ['authorizationCode' => [
                            'authorizationUrl' => self::appUrl().'/oauth/authorize',
                            'tokenUrl' => self::appUrl().'/oauth/token',
                            'refreshUrl' => self::appUrl().'/oauth/token',
                            'scopes' => array_map(fn (array $s) => $s['label'], OAuthServer::SCOPES),
                        ]],
                    ],
                ],
                'headers' => [
                    'X-RateLimit-Limit' => ['description' => 'Requisições permitidas por minuto para este usuário (120).', 'schema' => ['type' => 'integer', 'example' => 120]],
                    'X-RateLimit-Remaining' => ['description' => 'Requisições que ainda cabem na janela atual de 1 minuto.', 'schema' => ['type' => 'integer', 'example' => 118]],
                    'Retry-After' => ['description' => 'Segundos até a janela liberar (só no 429).', 'schema' => ['type' => 'integer', 'example' => 42]],
                    'X-RateLimit-Reset' => ['description' => 'Momento (Unix, em segundos) em que a janela libera (só no 429).', 'schema' => ['type' => 'integer', 'example' => 1794432000]],
                ],
                'responses' => self::responses(),
                'schemas' => self::schemas(),
            ],
        ];
    }

    // ---------------------------------------------------------------- caminhos

    protected static function paths(): array
    {
        $id = ['name' => 'id', 'in' => 'path', 'required' => true, 'description' => 'Identificador do envelope (UUID), o `id` devolvido na criação.', 'schema' => ['type' => 'string', 'format' => 'uuid'], 'example' => self::SAMPLE_ID];
        $templateId = ['name' => 'template', 'in' => 'path', 'required' => true, 'description' => 'Identificador do modelo (UUID), o `id` devolvido na listagem.', 'schema' => ['type' => 'string', 'format' => 'uuid'], 'example' => self::SAMPLE_ID];
        $ok = fn (string $description, array $schema, array $example) => ['200' => [
            'description' => $description,
            'headers' => self::rateHeaders(),
            'content' => ['application/json' => ['schema' => $schema, 'example' => $example]],
        ]];
        $errors = fn (string ...$codes) => collect($codes)->mapWithKeys(fn ($c) => [$c => ['$ref' => '#/components/responses/'.self::RESPONSE_REFS[$c]]])->all();
        $envelopeData = ['type' => 'object', 'required' => ['data'], 'properties' => ['data' => ['$ref' => '#/components/schemas/Envelope']]];
        $templateData = ['type' => 'object', 'required' => ['data'], 'properties' => ['data' => ['$ref' => '#/components/schemas/Template']]];
        // Token pessoal (todos os escopos) ou o access token de um aplicativo conectado com o escopo da operação.
        $security = fn (string $scope) => [['token' => []], ['oauth' => [$scope]]];

        return [
            '/account' => [
                'get' => [
                    'operationId' => 'getAccount',
                    'tags' => ['Conta'],
                    'security' => $security('account:read'),
                    'summary' => 'Conta, plano e uso',
                    'description' => self::md(<<<'MD'
                        A conta e o usuário do token, o plano com a situação (ativo, em teste, gratuito até, cancelado
                        com acesso até, aguardando plano), os limites e o uso do mês de envelopes, WhatsApp, SMS e
                        usuários, as formas de envio e de autenticação disponíveis agora (`available` e o motivo em
                        `reason`) e as funcionalidades do plano que mudam o envio. Nos limites, `null` é ilimitado e `0`
                        é não incluído no plano.

                        Serve para mostrar e orientar no seu sistema: o envio confere tudo de novo, porque o plano pode
                        mudar entre a leitura e o envio.
                        MD),
                    'responses' => $ok('Conta, plano e uso do mês.', ['type' => 'object', 'required' => ['data'], 'properties' => ['data' => ['$ref' => '#/components/schemas/AccountInfo']]], ['data' => self::exampleAccount()]) + $errors('401', '403', '429'),
                ],
            ],
            '/envelopes' => [
                'get' => [
                    'operationId' => 'listEnvelopes',
                    'security' => $security('envelopes:read'),
                    'tags' => ['Envelopes'],
                    'summary' => 'Listar envelopes',
                    'description' => self::md(<<<'MD'
                        Lista os envelopes do mais recentemente alterado para o mais antigo. Com token de administrador,
                        traz os envelopes da conta toda; com os demais perfis, só os que o usuário enviou. Modelos não
                        aparecem, e um envelope excluído deixa de existir. Use `meta.last_page` para percorrer as páginas.

                        Para sincronizar o seu sistema, combine `from_date` com os webhooks: o webhook avisa na hora e a
                        listagem confere de tempos em tempos o que possa ter se perdido.
                        MD),
                    'parameters' => [
                        ['name' => 'status', 'in' => 'query', 'description' => 'Uma ou mais situações separadas por vírgula (`'.implode('`, `', array_keys(Envelope::STATUS_LABELS)).'`). Situação desconhecida não dá erro: só não traz nada.', 'schema' => ['type' => 'string'], 'example' => 'sent,delivered'],
                        ['name' => 'from_date', 'in' => 'query', 'description' => 'Só envelopes alterados a partir desta data (`AAAA-MM-DD`) ou data e hora (ISO 8601, com o fuso). Sem o fuso, vale o UTC.', 'schema' => ['type' => 'string', 'format' => 'date'], 'example' => '2026-11-01'],
                        ['name' => 'per_page', 'in' => 'query', 'description' => 'Itens por página, de 1 a 100 (valores fora da faixa são ajustados).', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25], 'example' => 25],
                        ['name' => 'page', 'in' => 'query', 'description' => 'Número da página, a partir de 1.', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1], 'example' => 1],
                    ],
                    'responses' => $ok('Página de envelopes.', ['$ref' => '#/components/schemas/EnvelopeList'], self::exampleList()) + $errors('401', '422', '429'),
                ],
                'post' => [
                    'operationId' => 'createEnvelope',
                    'security' => $security('envelopes:write'),
                    'tags' => ['Envelopes'],
                    'summary' => 'Criar envelope (e enviar)',
                    'description' => self::md(<<<'MD'
                        Cria o envelope com os documentos e os destinatários. Com `send=1`, envia em seguida: cada
                        destinatário da vez recebe o convite pela forma de envio (`channel`) e confirma a assinatura pela
                        forma de autenticação (`auth_method`). Sem `send`, o envelope fica como **rascunho**: não sai
                        para ninguém, não conta no limite mensal e pode ser enviado depois com `POST /envelopes/{id}/send`
                        (ou completado no app, em Envelopes › Rascunhos).

                        **Forma de autenticação.** Com `auth_method`, a assinatura vai para a trilha de assinaturas
                        anexada ao fim do PDF assinado e não é preciso posicionar campos. Sem `auth_method`, cada
                        signatário (`signer` ou `in_person_signer`) precisa de pelo menos um campo `signature` em
                        `fields` (fluxo por campos). Para combinar formas, use `auth_methods[]` no lugar de
                        `auth_method` (ex.: `recipients[0][auth_methods][]=signature` e
                        `recipients[0][auth_methods][]=selfie`): quem assina passa por todas, na ordem desenho, documento,
                        selfie e código. O link pessoal vale só sozinho e há um código por pessoa (e-mail, SMS ou WhatsApp).

                        **CPF ou CNPJ.** Com `require_tax_id=1`, o signatário digita o CPF (ou o CNPJ, se assina por
                        uma empresa) antes de assinar; os dígitos verificadores são conferidos e o número sai em
                        `tax_id` e na trilha de assinaturas.

                        **Pendências no envio.** Se `send=1` e algo impedir o envio (signatário sem forma de
                        autenticação nem campo, código pelo celular sem `phone`, forma indisponível no plano, limite
                        mensal atingido), a resposta é `422` com as pendências em `errors.envelope` **e nada fica
                        salvo**: corrija o pedido e crie de novo. Para guardar o rascunho mesmo com pendências, crie sem
                        `send` e envie depois.

                        Envie booleanos como `1` ou `0` (multipart). O usuário do token precisa poder enviar
                        envelopes (perfil Administrador ou Remetente, com o envio liberado no plano).
                        MD),
                    'requestBody' => [
                        'required' => true,
                        'content' => ['multipart/form-data' => [
                            'schema' => ['$ref' => '#/components/schemas/CreateEnvelopeRequest'],
                            'encoding' => ['files[]' => ['contentType' => 'application/pdf, image/jpeg, image/png, application/msword, application/vnd.openxmlformats-officedocument.wordprocessingml.document']],
                        ]],
                    ],
                    'responses' => [
                        '201' => ['description' => 'Envelope criado (e enviado, com `send=1`).', 'headers' => self::rateHeaders(), 'content' => ['application/json' => ['schema' => $envelopeData, 'example' => ['data' => self::exampleEnvelope()]]]],
                    ] + $errors('401', '403', '413', '422', '429'),
                    'x-odsign-effect' => 'Com send=1, envia convites reais (e-mail, WhatsApp ou SMS) e conta no limite mensal de envelopes do plano.',
                    'x-odsign-sample' => [
                        'multipart' => [
                            ['subject', 'Contrato de prestação de serviços'],
                            ['message', 'Olá! Segue o contrato para assinatura.'],
                            ['recipients[0][name]', 'Maria Souza'],
                            ['recipients[0][email]', 'maria@exemplo.com.br'],
                            ['recipients[0][auth_method]', 'email'],
                            ['recipients[0][require_tax_id]', '1'],
                            ['send', '1'],
                        ],
                        'files' => ['contrato.pdf'],
                    ],
                ],
            ],
            '/envelopes/{id}' => [
                'get' => [
                    'operationId' => 'getEnvelope',
                    'security' => $security('envelopes:read'),
                    'tags' => ['Envelopes'],
                    'summary' => 'Detalhar envelope',
                    'description' => self::md(<<<'MD'
                        Devolve o envelope com documentos, destinatários (situação, forma de envio e de autenticação,
                        datas de envio, visualização e assinatura), campos, hashes e provas de integridade. As fotos de
                        documento pessoal nunca saem pela API. O `url` de cada documento é o do app (exige login): para
                        baixar pela API, use `GET /envelopes/{id}/documents/{kind}`.
                        MD),
                    'parameters' => [$id],
                    'responses' => $ok('Envelope.', $envelopeData, ['data' => self::exampleEnvelope('delivered')]) + $errors('401', '403', '404', '429'),
                ],
            ],
            '/envelopes/{id}/send' => [
                'post' => [
                    'operationId' => 'sendEnvelope',
                    'security' => $security('envelopes:write'),
                    'tags' => ['Envio'],
                    'summary' => 'Enviar rascunho',
                    'description' => self::md(<<<'MD'
                        Envia um envelope em rascunho (`created`). Devolve o envelope atualizado. Se houver pendências,
                        responde `422` com a lista em `errors.envelope` (por exemplo, "Este envelope já foi enviado." ou
                        o aviso de limite mensal de envelopes do plano atingido).
                        MD),
                    'parameters' => [$id],
                    'responses' => $ok('Envelope enviado.', $envelopeData, ['data' => self::exampleEnvelope()]) + $errors('401', '403', '404', '422', '429'),
                    'x-odsign-effect' => 'Envia convites reais e conta no limite mensal de envelopes do plano.',
                ],
            ],
            '/envelopes/{id}/resend' => [
                'post' => [
                    'operationId' => 'resendEnvelope',
                    'security' => $security('envelopes:write'),
                    'tags' => ['Envio'],
                    'summary' => 'Reenviar o convite',
                    'description' => self::md(<<<'MD'
                        Reenvia o convite aos destinatários da vez que ainda não concluíram, pela mesma forma de envio.
                        O link do convite anterior continua funcionando. Quem recebeu um convite ou lembrete há menos de 5
                        minutos não recebe outro. Com o envio por WhatsApp ou SMS fora do ar, `message` diz quem não recebeu
                        agora e se o convite sai sozinho quando ele voltar. Se ninguém puder receber, a resposta é `422`, com
                        o motivo em `errors.envelope` (no intervalo de 5 minutos, o horário a partir do qual dá para
                        reenviar). Só vale para envelopes em curso (`sent` ou `delivered`); em correção, envie as correções
                        pelo app.
                        MD),
                    'parameters' => [$id],
                    'responses' => $ok('Convite reenviado.', ['$ref' => '#/components/schemas/Message'], ['message' => 'Reenviado.']) + $errors('401', '403', '404', '422', '429'),
                    'x-odsign-effect' => 'Reenvia convites reais a quem está na vez.',
                ],
            ],
            '/envelopes/{id}/void' => [
                'post' => [
                    'operationId' => 'voidEnvelope',
                    'security' => $security('envelopes:write'),
                    'tags' => ['Envio'],
                    'summary' => 'Anular envelope',
                    'description' => self::md(<<<'MD'
                        Anula um envelope em curso. Os destinatários já avisados recebem a notificação da anulação, com
                        o motivo, e os links pessoais deixam de abrir o documento (dizem que ele foi anulado). Não dá para
                        desfazer: para corrigir algo, anule e crie outro envelope.
                        MD),
                    'parameters' => [$id],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => [
                        'schema' => ['type' => 'object', 'required' => ['reason'], 'properties' => ['reason' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Motivo, mostrado aos destinatários e na trilha de auditoria.']]],
                        'example' => ['reason' => 'Valores revisados; um novo contrato será enviado.'],
                    ]]],
                    'responses' => $ok('Envelope anulado.', $envelopeData, ['data' => self::exampleEnvelope('voided')]) + $errors('401', '403', '404', '422', '429'),
                    'x-odsign-effect' => 'Anula o envelope de verdade e avisa os destinatários (não dá para desfazer).',
                ],
            ],
            '/envelopes/{id}/audit-events' => [
                'get' => [
                    'operationId' => 'listAuditEvents',
                    'security' => $security('envelopes:read'),
                    'tags' => ['Auditoria'],
                    'summary' => 'Trilha de auditoria',
                    'description' => self::md(<<<'MD'
                        Lista os eventos do envelope em ordem cronológica, os mesmos do histórico do app e do log da
                        trilha de assinaturas: criação, envio, convites, aberturas, aceite do termo, códigos, assinaturas,
                        recusa, anulação, conclusão, downloads e provas. `source` indica a origem (`web` = app ou link
                        de assinatura, `api` = esta API, `sistema` = tarefas automáticas, como lembretes e expiração).
                        MD),
                    'parameters' => [$id],
                    'responses' => $ok('Eventos da trilha.', ['type' => 'object', 'required' => ['data'], 'properties' => ['data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/AuditEvent']]]], ['data' => self::exampleAudit()]) + $errors('401', '403', '404', '429'),
                ],
            ],
            '/envelopes/{id}/documents/{kind}' => [
                'get' => [
                    'operationId' => 'downloadDocument',
                    'security' => $security('documents:read'),
                    'tags' => ['Documentos'],
                    'summary' => 'Baixar documento',
                    'description' => self::md(<<<'MD'
                        Baixa um arquivo do envelope **concluído**. A resposta é o próprio arquivo, com o nome em
                        `Content-Disposition`. Antes da conclusão, todos os tipos respondem `404` ("Documento ainda não
                        concluído."); o carimbo do tempo responde `404` enquanto não for emitido.

                        O documento assinado é montado alguns segundos depois da última assinatura: espere o evento
                        `envelope.completed` do webhook, ou a situação `completed` na consulta. O envelope só com cópias, sem
                        ninguém para assinar, também conclui assim, logo depois do envio.

                        | `kind` | Arquivo |
                        |---|---|
                        | `signed` | **Documento assinado** (PDF): os documentos com a trilha de assinaturas no fim. É o arquivo do `final_sha256` |
                        | `original` | **Documento original** (PDF): os documentos antes das assinaturas, num arquivo só. É o arquivo do `original_sha256` |
                        | `package` | **Trilha completa** (ZIP): documento assinado, original, comprovante de conclusão, carimbo do tempo `.tsr` (quando emitido) e `LEIA-ME.txt` |
                        | `combined` | Trilha completa em ZIP quando há carimbo ou selo emitido. Nos demais casos, o mesmo PDF de `signed` |
                        | `final` | o contrato final exatamente como gravado na conclusão (bytes do `final_sha256`) |
                        | `certificate` | comprovante de conclusão (PDF), selado com o selo eletrônico ICP-Brasil da plataforma quando `proofs.seal.issued` |
                        | `timestamp` | carimbo do tempo RFC 3161 (FreeTSA ou DigiCert) sobre o contrato final (`.tsr`) |

                        Confira a integridade calculando o SHA-256 do arquivo `signed` (ou `final`) e comparando com
                        `final_sha256`; o do arquivo `original`, com `original_sha256`.
                        MD),
                    'parameters' => [$id, ['name' => 'kind', 'in' => 'path', 'required' => true, 'description' => 'Tipo do arquivo.', 'schema' => ['type' => 'string', 'enum' => EnvelopeApiController::DOCUMENT_KINDS], 'example' => 'signed']],
                    'responses' => [
                        '200' => ['description' => 'O arquivo.', 'headers' => self::rateHeaders() + ['Content-Disposition' => ['description' => 'attachment; filename="..." com o nome e a extensão certos (no `signed`, o nome do primeiro documento com "-ODSign.pdf" no fim). Nomes com acentos vêm também em `filename*` (UTF-8, RFC 6266); o `filename` leva a versão sem acentos.', 'schema' => ['type' => 'string']]], 'content' => [
                            'application/pdf' => ['schema' => ['type' => 'string', 'format' => 'binary']],
                            'application/zip' => ['schema' => ['type' => 'string', 'format' => 'binary']],
                            'application/timestamp-reply' => ['schema' => ['type' => 'string', 'format' => 'binary']],
                        ]],
                    ] + $errors('401', '403', '404', '429'),
                    'x-odsign-binary' => true,
                ],
            ],
            // Modelos (roadmap v3, P0.1): listar e detalhar modelos da conta e criar um envelope a partir de um modelo.
            // Escopos: os mesmos dos envelopes (`envelopes:read` para leitura, `envelopes:write` para criar).
            '/templates' => [
                'get' => [
                    'operationId' => 'listTemplates',
                    'security' => $security('envelopes:read'),
                    'tags' => ['Modelos'],
                    'summary' => 'Listar modelos',
                    'description' => 'Lista os modelos da conta, do mais recentemente alterado para o mais antigo. Modelos são envelopes com `is_template` e papéis (`role_name`) em vez de destinatários preenchidos; envelopes comuns não aparecem aqui. Exige a funcionalidade `templates` na conta (sem ela, `403`).',
                    'parameters' => [
                        ['name' => 'q', 'in' => 'query', 'description' => 'Busca no nome e na descrição do modelo: todas as palavras, em qualquer ordem, sem diferença de acentos nem de maiúsculas.', 'schema' => ['type' => 'string'], 'example' => 'procuração'],
                        ['name' => 'per_page', 'in' => 'query', 'description' => 'Itens por página, de 1 a 100 (valores fora da faixa são ajustados).', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25], 'example' => 25],
                        ['name' => 'page', 'in' => 'query', 'description' => 'Número da página, a partir de 1.', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1], 'example' => 1],
                    ],
                    'responses' => $ok('Página de modelos.', ['$ref' => '#/components/schemas/TemplateList'], self::exampleTemplateList()) + $errors('401', '403', '429'),
                ],
            ],
            '/templates/{template}' => [
                'get' => [
                    'operationId' => 'getTemplate',
                    'security' => $security('envelopes:read'),
                    'tags' => ['Modelos'],
                    'summary' => 'Detalhar modelo',
                    'description' => 'Detalha um modelo: documentos, papéis com os campos posicionados e quantas vezes já foi usado. Modelo inexistente ou de outra conta responde `404`.',
                    'parameters' => [$templateId],
                    'responses' => $ok('Modelo.', $templateData, ['data' => self::exampleTemplate()]) + $errors('401', '403', '404', '429'),
                ],
            ],
            '/templates/{template}/envelopes' => [
                'post' => [
                    'operationId' => 'createEnvelopeFromTemplate',
                    'security' => $security('envelopes:write'),
                    'tags' => ['Modelos'],
                    'summary' => 'Criar envelope a partir de um modelo',
                    'description' => self::md(<<<'MD'
                        Cria um envelope como cópia do modelo (documentos, papéis e campos posicionados) e preenche os papéis
                        enviados por `role_name`. Papel não enviado continua como está no modelo, com a pessoa que já estiver
                        nele. Com papéis de mesmo nome (duas testemunhas), repita o `role_name`: eles são preenchidos na ordem
                        do modelo.

                        O e-mail e o celular são sempre os do pedido: o contato de quem estava no modelo não passa para a pessoa
                        nova.

                        As variáveis em `variables` preenchem os campos em branco do modelo pelo rótulo ou pelo tipo (`nome`,
                        `cpf`, `cnpj`, `valor`, `data`, `cidade`): o valor aparece preenchido para quem assina, que pode
                        corrigi-lo, e sai no documento assinado. Não há substituição de texto dentro do PDF.

                        Com `send=true`, envia em seguida. As pendências de envio respondem `422` e nada fica salvo: corrija o
                        pedido e crie de novo.
                        MD),
                    'parameters' => [$templateId],
                    'requestBody' => [
                        'required' => true,
                        'content' => ['application/json' => [
                            'schema' => ['$ref' => '#/components/schemas/CreateEnvelopeFromTemplateRequest'],
                            'example' => [
                                'subject' => 'Contrato — Maria e João',
                                'recipients' => [['role_name' => 'Contratante', 'name' => 'Maria Souza', 'email' => 'maria@exemplo.com.br', 'auth_method' => 'link']],
                                'variables' => ['cidade' => 'São Paulo'],
                            ],
                        ]],
                    ],
                    'responses' => [
                        '201' => ['description' => 'Envelope criado (e enviado, com `send=true`).', 'headers' => self::rateHeaders(), 'content' => ['application/json' => ['schema' => $envelopeData, 'example' => ['data' => self::exampleEnvelope()]]]],
                    ] + $errors('401', '403', '404', '422', '429'),
                ],
            ],
        ];
    }

    /** Código de resposta => componente reutilizável. */
    public const RESPONSE_REFS = ['401' => 'Unauthorized', '403' => 'Forbidden', '404' => 'NotFound', '413' => 'PayloadTooLarge', '422' => 'ValidationError', '429' => 'TooManyRequests'];

    protected static function responses(): array
    {
        $error = fn (string $description, array $example, array $headers = []) => [
            'description' => $description,
            'headers' => $headers ?: self::rateHeaders(),
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error'], 'example' => $example]],
        ];

        return [
            'Unauthorized' => $error('Token ausente, inválido, de usuário bloqueado ou excluído, ou de conta suspensa pela equipe do ODSign.', ['message' => 'Não autenticado.']),
            'Forbidden' => $error('O token é válido, mas o usuário não pode fazer esta operação (envelope de outro remetente sem ser administrador, ou perfil sem envio). Com o token de um aplicativo conectado, também a falta do escopo (`code: insufficient_scope`) e a conta suspensa pela equipe do ODSign ou o usuário bloqueado (`code: inactive`).', ['message' => 'Este token não tem acesso a este envelope: só o remetente e os administradores da conta o gerenciam.']),
            'NotFound' => $error('Envelope inexistente ou de outra conta, endpoint errado, tipo de documento inválido ou documento ainda não concluído.', ['message' => 'Envelope não encontrado.']),
            'PayloadTooLarge' => $error('O pedido inteiro, com os arquivos, passa de 30 MB. Nada foi criado.', ['message' => ErrorPage::TOO_LARGE]),
            'ValidationError' => $error('Dados inválidos (`errors` traz a lista por campo) ou pendências que impedem a operação (`errors.envelope`).', ['message' => 'Escolha a forma de autenticação de Maria Souza.', 'errors' => ['envelope' => ['Escolha a forma de autenticação de Maria Souza.']]]),
            'TooManyRequests' => $error('Limite de 120 requisições por minuto atingido. Espere `Retry-After` segundos.', ['message' => 'Limite de requisições atingido. Tente de novo em 42 s.'], self::rateHeaders() + [
                'Retry-After' => ['$ref' => '#/components/headers/Retry-After'],
                'X-RateLimit-Reset' => ['$ref' => '#/components/headers/X-RateLimit-Reset'],
            ]),
        ];
    }

    protected static function rateHeaders(): array
    {
        return [
            'X-RateLimit-Limit' => ['$ref' => '#/components/headers/X-RateLimit-Limit'],
            'X-RateLimit-Remaining' => ['$ref' => '#/components/headers/X-RateLimit-Remaining'],
        ];
    }

    // ---------------------------------------------------------------- objetos

    protected static function schemas(): array
    {
        $date = fn (string $description) => ['type' => ['string', 'null'], 'format' => 'date-time', 'description' => $description];
        $enumDoc = fn (array $labels) => implode('; ', array_map(fn ($k, $v) => "`{$k}` = {$v}", array_keys($labels), $labels));

        return [
            'Error' => [
                'type' => 'object',
                'required' => ['message'],
                'properties' => [
                    'message' => ['type' => 'string', 'description' => 'Resumo do problema, para exibir ou registrar.'],
                    'code' => ['type' => 'string', 'enum' => ['insufficient_scope', 'inactive'], 'description' => 'Só no 403 de um aplicativo conectado: escopo que falta, ou conta suspensa ou usuário bloqueado.'],
                    'errors' => ['type' => 'object', 'description' => 'Só no 422: lista de mensagens por campo. A chave é o caminho do campo (`subject`, `files.0`, `recipients.1.email`) ou `envelope` (pendências do envio). As mensagens vêm em português.', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                ],
            ],
            'Message' => ['type' => 'object', 'required' => ['message'], 'properties' => ['message' => ['type' => 'string']]],
            'Usage' => [
                'type' => 'object',
                'required' => ['used', 'limit', 'remaining'],
                'properties' => [
                    'used' => ['type' => 'integer', 'description' => 'Usado no mês (envelopes enviados, mensagens) ou usuários da conta.'],
                    'limit' => ['type' => ['integer', 'null'], 'description' => '`null` = ilimitado; `0` = não incluído no plano (ou pausado até contratar).'],
                    'remaining' => ['type' => ['integer', 'null'], 'description' => 'O que ainda cabe; `null` = ilimitado.'],
                ],
            ],
            'Availability' => [
                'type' => 'object',
                'required' => ['key', 'label', 'available', 'reason'],
                'properties' => [
                    'key' => ['type' => 'string'],
                    'label' => ['type' => 'string'],
                    'available' => ['type' => 'boolean'],
                    'reason' => ['type' => ['string', 'null'], 'description' => 'Por que não está disponível (plano, limite do mês ou plataforma).'],
                ],
            ],
            'AccountInfo' => [
                'type' => 'object',
                'required' => ['account', 'user', 'plan', 'usage', 'capabilities', 'features', 'links'],
                'properties' => [
                    'account' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']]],
                    'user' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'email' => ['type' => 'string'], 'role' => ['type' => 'string', 'enum' => array_keys(User::ROLES)], 'role_label' => ['type' => 'string']]],
                    'plan' => ['type' => 'object', 'properties' => [
                        'id' => ['type' => ['integer', 'null']],
                        'name' => ['type' => ['string', 'null']],
                        'cycle' => ['type' => ['string', 'null'], 'enum' => ['monthly', 'yearly', null]],
                        'free' => ['type' => 'boolean'],
                        'status' => ['type' => 'string', 'enum' => array_keys(AccountUsage::STATUS_LABELS), 'description' => 'Em `awaiting_plan` (sem plano pago) e `suspended` (cobrança vencida), só o envio de envelopes para, com `422` e o motivo; consultar e baixar seguem.'],
                        'status_label' => ['type' => 'string'],
                        'until' => ['type' => ['string', 'null'], 'format' => 'date', 'description' => 'Último dia do teste grátis, dos dias grátis ou do acesso do plano cancelado.'],
                    ]],
                    'usage' => ['type' => 'object', 'properties' => collect(['envelopes', 'whatsapp', 'sms', 'users'])->mapWithKeys(fn ($k) => [$k => ['$ref' => '#/components/schemas/Usage']])->all()],
                    'capabilities' => ['type' => 'object', 'properties' => [
                        'channels' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Availability']],
                        'auth_methods' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Availability']],
                        'file_types' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'max_files' => ['type' => 'integer', 'description' => 'Arquivos por envelope.'],
                        'max_file_mb' => ['type' => 'integer', 'description' => 'Tamanho máximo de cada arquivo, em MB.'],
                        'max_total_mb' => ['type' => 'integer', 'description' => 'Tamanho máximo do pedido de criação inteiro, com todos os arquivos, em MB.'],
                    ]],
                    'features' => ['type' => 'object', 'description' => 'Funcionalidades do plano que mudam o envio.', 'properties' => collect(AccountApiController::FEATURES)->mapWithKeys(fn ($k) => [$k => ['type' => 'boolean']])->all()],
                    'links' => ['type' => 'object', 'properties' => ['plan' => ['type' => 'string', 'format' => 'uri', 'description' => 'Plano e cobrança no app.'], 'connected_apps' => ['type' => 'string', 'format' => 'uri', 'description' => 'Aplicativos conectados, em Configurações › API e automações.']]],
                ],
            ],
            'EnvelopeStatus' => ['type' => 'string', 'enum' => array_keys(Envelope::STATUS_LABELS), 'description' => 'Situação do envelope: '.$enumDoc(['created' => 'rascunho', 'sent' => 'em curso, ninguém abriu ainda', 'delivered' => 'em curso, alguém já abriu', 'correct' => 'em correção pelo remetente', 'completed' => 'concluído', 'declined' => 'recusado', 'voided' => 'anulado', 'expired' => 'expirado']).'.'],
            'RecipientStatus' => ['type' => 'string', 'enum' => array_keys(Recipient::STATUS_LABELS), 'description' => 'Situação do destinatário: '.$enumDoc(['created' => 'aguardando a vez', 'sent' => 'convite enviado', 'delivered' => 'abriu o documento', 'signed' => 'assinou (ou visualizou, se viewer)', 'completed' => 'cópia entregue na conclusão (cc)', 'declined' => 'recusou']).'.'],
            'RecipientType' => ['type' => 'string', 'enum' => array_keys(Recipient::TYPES), 'description' => 'Papel: '.$enumDoc(['signer' => 'assinatura obrigatória', 'in_person_signer' => 'assinatura presencial', 'cc' => 'apenas cópia (recebe o documento na conclusão)', 'viewer' => 'apenas visualização (precisa abrir, não assina)']).'.'],
            'SignAs' => ['type' => 'string', 'enum' => array_keys(Recipient::SIGN_AS), 'description' => 'Papel na assinatura ("assinar como", os códigos da Clicksign): '.$enumDoc(collect(Recipient::SIGN_AS)->map(fn ($o) => $o['label'].($o['kind'] === 'sign' ? '' : ' (ação: troca o botão de assinar e o verbo da trilha)'))->all()).'.'],
            'AttachmentRequest' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Identificador do pedido.'],
                    'name' => ['type' => 'string'],
                    'help' => ['type' => ['string', 'null'], 'description' => 'Instrução para quem assina.'],
                    'required' => ['type' => 'boolean', 'description' => 'Sem ele, não dá para assinar.'],
                ],
            ],
            'AttachmentRequestInput' => [
                'type' => 'object',
                'required' => ['name'],
                'properties' => [
                    'name' => ['type' => 'string', 'maxLength' => 80, 'description' => 'Nome do documento (ex.: `RG ou CNH (frente e verso)`).'],
                    'help' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Instrução opcional.'],
                    'required' => ['type' => 'integer', 'enum' => [0, 1], 'default' => 1],
                ],
            ],
            'AuthMethod' => ['type' => 'string', 'enum' => array_keys(Recipient::AUTH_METHODS), 'description' => 'Forma de autenticação de quem assina: '.$enumDoc(['link' => 'só o acesso pelo link pessoal e a confirmação na tela', 'signature' => 'assinatura desenhada na tela', 'email' => 'código de 6 dígitos enviado ao e-mail na hora de assinar (exige `channel=email`)', 'sms' => 'código de 6 dígitos por SMS (exige `phone`)', 'whatsapp' => 'código de 6 dígitos pelo WhatsApp (exige `phone`)', 'document' => 'fotos da frente e do verso de um documento oficial com foto, pela câmera do navegador (se a conta tiver o recurso)', 'selfie' => 'selfie com um documento oficial com foto ao lado do rosto, pela câmera da frente do navegador (se a conta tiver o recurso)', 'whatsapp_sign' => 'o PDF vai na conversa do WhatsApp com os botões Assinar e Recusar, e a pessoa confirma com o CPF no próprio WhatsApp (exige `channel=whatsapp`, um documento só e nada a preencher; vale sozinha ou com `document`, quando liberada para a conta)']).'.'],
            'Channel' => ['type' => 'string', 'enum' => array_keys(Recipient::CHANNELS), 'description' => 'Forma de envio do convite e dos lembretes. Com `whatsapp` ou `sms` (exige `phone` e dispensa o `email`), a mensagem sai pelo número da plataforma e conta na cota do plano.'],
            'EnvelopeSummary' => [
                'type' => 'object',
                'description' => 'Item da listagem (resumo).',
                'properties' => [
                    'id' => ['type' => 'string', 'format' => 'uuid'],
                    'subject' => ['type' => 'string'],
                    'status' => ['$ref' => '#/components/schemas/EnvelopeStatus'],
                    'status_label' => ['type' => 'string', 'description' => 'Nome da situação no app (Rascunho, Em curso, Concluído...).'],
                    'recipients' => ['type' => 'string', 'description' => 'Nomes dos destinatários, separados por vírgula.'],
                    'progress' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100, 'description' => 'Porcentagem de quem precisa agir e já concluiu.'],
                    'waiting_for' => ['type' => ['string', 'null'], 'description' => 'Nome de quem está na vez (ou `me`, quando é o próprio dono do token); `null` fora de curso.'],
                    'sender' => ['type' => ['string', 'null'], 'description' => 'Nome do remetente.'],
                    'sender_id' => ['type' => ['integer', 'null']],
                    'sender_avatar_url' => ['type' => ['string', 'null']],
                    'folder_id' => ['type' => ['integer', 'null'], 'description' => 'Pasta do app (organização interna).'],
                    'updated_at' => ['type' => 'string', 'format' => 'date-time'],
                    'expires_at' => $date('Quando expira, se a validade estiver ligada.'),
                    'deleted' => ['type' => 'boolean', 'description' => 'Sempre `false`: a exclusão é definitiva e o envelope excluído deixa de existir.'],
                ],
            ],
            'EnvelopeList' => [
                'type' => 'object',
                'required' => ['data', 'meta'],
                'properties' => [
                    'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/EnvelopeSummary']],
                    'meta' => ['$ref' => '#/components/schemas/PageMeta'],
                ],
            ],
            'PageMeta' => [
                'type' => 'object',
                'properties' => [
                    'page' => ['type' => 'integer', 'description' => 'Página atual.'],
                    'per_page' => ['type' => 'integer'],
                    'total' => ['type' => 'integer', 'description' => 'Total de envelopes no filtro.'],
                    'last_page' => ['type' => 'integer', 'description' => 'Última página (1 quando não há resultados).'],
                ],
            ],
            'Envelope' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'format' => 'uuid', 'description' => 'Identificador do envelope.'],
                    'is_template' => ['type' => 'boolean', 'description' => '`true` só em `/templates`; nos demais endpoints da API v1, sempre `false`.'],
                    'sign_mode' => ['type' => ['string', 'null'], 'enum' => ['whatsapp', null], 'description' => '`whatsapp` no envelope do Aceite via WhatsApp (criado no app); `null` nos demais.'],
                    'template_name' => ['type' => ['string', 'null']],
                    'template_description' => ['type' => ['string', 'null']],
                    'subject' => ['type' => ['string', 'null'], 'description' => 'Assunto (vai no convite). `null` só no rascunho e no modelo ainda sem assunto.'],
                    'message' => ['type' => ['string', 'null'], 'description' => 'Mensagem para todos os destinatários.'],
                    'status' => ['$ref' => '#/components/schemas/EnvelopeStatus'],
                    'status_label' => ['type' => 'string'],
                    'editable' => ['type' => 'boolean', 'description' => 'Dá para alterar no app: no rascunho, na correção e no modelo.'],
                    'signing_order_enabled' => ['type' => 'boolean', 'description' => 'Segue a ordem de assinatura (`routing_order`).'],
                    'current_routing_order' => ['type' => 'integer', 'description' => 'Ordem que está na vez.'],
                    'reminder_enabled' => ['type' => 'boolean', 'description' => 'Lembretes automáticos (padrão da conta em Configurações › Dados da empresa).'],
                    'reminder_delay_days' => ['type' => 'integer'],
                    'reminder_frequency_days' => ['type' => 'integer'],
                    'expire_enabled' => ['type' => 'boolean', 'description' => 'Validade (padrão da conta).'],
                    'expire_after_days' => ['type' => 'integer'],
                    'expire_warn_days' => ['type' => 'integer'],
                    'allow_reassign' => ['type' => 'boolean'],
                    'category' => ['type' => ['string', 'null']],
                    'sender' => ['type' => 'object', 'properties' => ['name' => ['type' => ['string', 'null']], 'email' => ['type' => ['string', 'null']]]],
                    'folder' => ['type' => ['string', 'null'], 'description' => 'Nome da pasta no app.'],
                    'void_reason' => ['type' => ['string', 'null']],
                    'original_sha256' => ['type' => ['string', 'null'], 'description' => 'SHA-256 do arquivo `original` (os documentos antes das assinaturas), definido no envio. Nos envelopes concluídos até dezembro de 2026, o número pode não corresponder ao arquivo.'],
                    'final_sha256' => ['type' => ['string', 'null'], 'description' => 'SHA-256 do documento assinado (definido na conclusão).'],
                    'has_final' => ['type' => 'boolean', 'description' => 'O documento assinado está pronto para baixar.'],
                    'has_certificate' => ['type' => 'boolean'],
                    'proofs' => ['$ref' => '#/components/schemas/Proofs'],
                    'created_at' => ['type' => 'string', 'format' => 'date-time'],
                    'sent_at' => $date('Primeiro envio.'),
                    'completed_at' => $date('Conclusão.'),
                    'voided_at' => $date('Anulação.'),
                    'declined_at' => $date('Recusa.'),
                    'expires_at' => $date('Expiração prevista: o fim do último dia do prazo, no horário de Brasília.'),
                    'updated_at' => ['type' => 'string', 'format' => 'date-time'],
                    'deleted_at' => $date('Sempre `null`: a exclusão é definitiva.'),
                    'documents' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Document']],
                    'recipients' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Recipient']],
                    'fields' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Field'], 'description' => 'Campos posicionados (vazio quando todos assinam pela forma de autenticação).'],
                ],
            ],
            'Template' => [
                'allOf' => [
                    ['$ref' => '#/components/schemas/Envelope'],
                    ['type' => 'object', 'description' => 'O mesmo formato de `Envelope`, com os papéis do modelo e o uso dele.', 'properties' => [
                        'roles' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Papéis do modelo (`role_name` dos destinatários; sem ele, o nome da pessoa), na ordem de assinatura.'],
                        'uses' => ['type' => 'integer', 'description' => 'Quantas vezes o modelo já foi usado.'],
                        'last_used_at' => $date('Último uso do modelo.'),
                    ]],
                ],
            ],
            'TemplateSummary' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'format' => 'uuid', 'description' => 'Identificador do modelo.'],
                    'name' => ['type' => 'string', 'description' => 'Nome do modelo (`template_name`).'],
                    'description' => ['type' => ['string', 'null'], 'description' => 'Descrição do modelo (`template_description`).'],
                    'roles' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Papéis do modelo (`role_name`; sem ele, o nome da pessoa), na ordem de assinatura.'],
                    'documents' => ['type' => 'integer', 'description' => 'Quantidade de documentos do modelo.'],
                    'uses' => ['type' => 'integer', 'description' => 'Quantas vezes o modelo já foi usado.'],
                    'sender' => ['type' => ['string', 'null'], 'description' => 'Quem criou o modelo.'],
                    'sender_id' => ['type' => 'integer'],
                    'created_at' => ['type' => 'string', 'format' => 'date-time'],
                    'updated_at' => ['type' => 'string', 'format' => 'date-time'],
                ],
            ],
            'TemplateList' => [
                'type' => 'object',
                'required' => ['data', 'meta'],
                'properties' => [
                    'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/TemplateSummary']],
                    'meta' => ['$ref' => '#/components/schemas/PageMeta'],
                ],
            ],
            'TemplateRecipientInput' => [
                'type' => 'object',
                'required' => ['role_name'],
                'properties' => [
                    'role_name' => ['type' => 'string', 'description' => 'Papel do modelo, igual a um dos `roles` dele (ex.: `Contratante`). Repita o nome para preencher papéis iguais, na ordem do modelo.'],
                    'name' => ['type' => 'string', 'maxLength' => 150],
                    'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 190, 'description' => 'Obrigatório para quem recebe por e-mail (`channel=email`, o padrão). Quem recebe pelo WhatsApp ou SMS (`channel=whatsapp` ou `sms`) dispensa o e-mail.'],
                    'type' => ['$ref' => '#/components/schemas/RecipientType'],
                    'routing_order' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Ordem de assinatura (padrão: a do modelo). Vale com a ordem de assinatura ligada.'],
                    'phone' => ['type' => 'string', 'maxLength' => 30, 'description' => 'Celular com DDD (`11987654321`); fora do Brasil, `+` e o código do país. Obrigatório com `channel=whatsapp` ou `sms`.'],
                    'channel' => ['allOf' => [['$ref' => '#/components/schemas/Channel']], 'description' => 'Forma de envio do convite e dos lembretes. Sem ela, vale a do modelo quando o pedido traz o `phone`; sem o `phone`, é o e-mail, a não ser que o `email` seja o da pessoa do modelo: aí valem o celular e a forma de envio dela.'],
                    'auth_method' => ['$ref' => '#/components/schemas/AuthMethod'],
                    'auth_methods' => ['type' => 'array', 'maxItems' => count(Recipient::AUTH_METHODS), 'items' => ['$ref' => '#/components/schemas/AuthMethod'], 'description' => 'Várias formas de autenticação, no lugar de `auth_method`. O link pessoal vale só sozinho e há um código por pessoa.'],
                    'require_tax_id' => ['type' => 'boolean', 'default' => false, 'description' => '`true`: o signatário digita o CPF ou o CNPJ (com conferência dos dígitos) antes de assinar, e o número vai para a trilha de assinaturas.'],
                    'sign_as' => ['type' => 'array', 'maxItems' => Recipient::MAX_SIGN_AS, 'items' => ['$ref' => '#/components/schemas/SignAs'], 'description' => 'Papéis na assinatura (ex.: `party` e `surety`, parte e fiador). Até '.Recipient::MAX_SIGN_AS.' qualificações, ou uma ação sozinha (`approve`, `ratify`, `receipt`). `witness` sempre pede o CPF.'],
                    'sign_as_label' => ['type' => 'string', 'maxLength' => 60, 'description' => 'Texto do papel `other` (ex.: `Síndico`).'],
                    'initials' => ['type' => 'boolean', 'default' => false, 'description' => '`true`: rubrica todas as páginas antes de assinar.'],
                    'attachment_requests' => ['type' => 'array', 'maxItems' => SignerAttachments::MAX_REQUESTS, 'items' => ['$ref' => '#/components/schemas/AttachmentRequestInput'], 'description' => 'Documentos pedidos a quem assina (se a conta tiver o recurso).'],
                    'whatsapp_auth' => ['type' => 'boolean', 'description' => 'Opção antiga: código pelo WhatsApp para abrir (precisa de `phone`).'],
                    'sms_auth' => ['type' => 'boolean', 'description' => 'Opção antiga: código por SMS para abrir (precisa de `phone`).'],
                    'variables' => ['type' => 'object', 'description' => 'Variáveis só para este papel (valem mais que as gerais de `variables`).', 'additionalProperties' => ['type' => 'string']],
                ],
            ],
            'CreateEnvelopeFromTemplateRequest' => [
                'type' => 'object',
                'properties' => [
                    'subject' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Assunto do envelope (vai no convite). Sem ele, o assunto do modelo.'],
                    'message' => ['type' => 'string', 'maxLength' => 10000, 'description' => 'Mensagem para todos os destinatários.'],
                    'send' => ['type' => 'boolean', 'default' => false, 'description' => '`true` envia em seguida; sem ele, o envelope fica como rascunho.'],
                    'recipients' => ['type' => 'array', 'maxItems' => 50, 'items' => ['$ref' => '#/components/schemas/TemplateRecipientInput'], 'description' => 'Destinatários por papel. Papel do modelo não enviado continua como está no modelo.'],
                    'variables' => ['type' => 'object', 'description' => 'Variáveis do modelo, pelo rótulo ou pelo tipo do campo: `nome`, `cpf`, `cnpj`, `valor`, `data` e `cidade`. Aparecem preenchidas para quem assina e saem no documento; não substituem texto dentro do PDF.', 'additionalProperties' => ['type' => 'string']],
                ],
            ],
            'Document' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string', 'description' => 'Nome do arquivo enviado.'],
                    'order' => ['type' => 'integer', 'description' => 'Posição no envelope, a partir de 1.'],
                    'pages' => ['type' => 'integer'],
                    'page_sizes' => ['type' => 'array', 'description' => 'Tamanho de cada página em pontos PDF (A4 = 595 × 842).', 'items' => ['type' => 'object', 'properties' => ['w' => ['type' => 'number'], 'h' => ['type' => 'number']]]],
                    'size' => ['type' => 'integer', 'description' => 'Tamanho do PDF em bytes.'],
                    'restricted' => ['type' => 'boolean', 'description' => 'O PDF enviado abria sem senha, mas não deixava editar, copiar ou imprimir. A restrição não passa para o documento assinado. O PDF que pede senha para abrir é recusado (`422`).'],
                    'digitally_signed' => ['type' => 'boolean', 'description' => 'O PDF enviado já tinha assinatura digital. Ela deixa de valer no documento assinado; o arquivo enviado fica guardado como veio, para quem enviou baixar na página do envelope.'],
                    'url' => ['type' => 'string', 'description' => 'Endereço no app (exige login). Para baixar pela API, use os downloads.'],
                ],
            ],
            'Recipient' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer', 'description' => 'Identificador do destinatário (o mesmo dos webhooks).'],
                    'type' => ['$ref' => '#/components/schemas/RecipientType'],
                    'type_label' => ['type' => 'string'],
                    'role_name' => ['type' => ['string', 'null'], 'description' => 'Papel no modelo, no próprio modelo e nos envelopes criados dele.'],
                    'name' => ['type' => ['string', 'null'], 'description' => '`null` só no rascunho e no modelo, enquanto a pessoa não é informada.'],
                    'email' => ['type' => ['string', 'null'], 'format' => 'email'],
                    'routing_order' => ['type' => 'integer', 'description' => 'Ordem de assinatura (vale com `signing_order_enabled`).'],
                    'status' => ['$ref' => '#/components/schemas/RecipientStatus'],
                    'status_label' => ['type' => 'string'],
                    'has_access_code' => ['type' => 'boolean', 'description' => 'Exige código de acesso combinado (definido no app).'],
                    'phone' => ['type' => ['string', 'null'], 'description' => 'Celular só com dígitos e o código do país (5511987654321).'],
                    'channel' => ['$ref' => '#/components/schemas/Channel'],
                    'whatsapp_auth' => ['type' => 'boolean', 'description' => 'Código pelo WhatsApp para **abrir** o documento (opção antiga; prefira `auth_method`).'],
                    'sms_auth' => ['type' => 'boolean', 'description' => 'Código por SMS para **abrir** o documento (opção antiga; prefira `auth_method`).'],
                    'auth_method' => ['oneOf' => [['$ref' => '#/components/schemas/AuthMethod'], ['type' => 'null']], 'description' => 'A primeira forma de autenticação (a primeira etapa). `null` para quem não assina (cc, viewer) e para quem assina pelos campos.'],
                    'auth_methods' => ['type' => ['array', 'null'], 'items' => ['$ref' => '#/components/schemas/AuthMethod'], 'description' => 'Todas as formas de autenticação, na ordem das etapas (desenho, documento, selfie, código). `null` para quem não assina e para quem assina pelos campos.'],
                    'auth_label' => ['type' => ['string', 'null'], 'description' => 'Nome da forma de autenticação ('.implode(', ', Recipient::AUTH_METHODS).').'],
                    'require_tax_id' => ['type' => ['boolean', 'null'], 'description' => 'Pede o CPF ou o CNPJ antes de assinar. `null` para quem não assina e para quem foi criado sem a opção (não é perguntado).'],
                    'tax_id' => ['type' => ['string', 'null'], 'description' => 'CPF ou CNPJ informado pelo signatário, com a pontuação (`123.456.789-09`, `12.345.678/0001-95` ou o CNPJ alfanumérico `12.ABC.345/01DE-35`).'],
                    'sign_as' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/SignAs'], 'description' => 'Papéis na assinatura ("assinar como"). Vazio = assina sem papel.'],
                    'sign_as_label' => ['type' => ['string', 'null'], 'description' => 'Texto do papel `other`.'],
                    'sign_as_text' => ['type' => ['string', 'null'], 'description' => 'Os papéis como aparecem na trilha (`Parte e fiador`, `Testemunha`, `Aprovar`).'],
                    'initials' => ['type' => 'boolean', 'description' => 'Rubrica todas as páginas (um clique antes de assinar; o primeiro nome sai na margem lateral de cada página do documento assinado).'],
                    'initialed_at' => $date('Quando rubricou as páginas.'),
                    'attachment_requests' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/AttachmentRequest'], 'description' => 'Documentos pedidos a quem assina, enviados antes de assinar. Os arquivos ficam no app, com quem gerencia o envelope; a trilha lista o nome e o SHA-256 de cada um.'],
                    'color_index' => ['type' => ['integer', 'null'], 'description' => 'Cor do destinatário no app.'],
                    'sent_at' => $date('Convite enviado.'),
                    'delivered_at' => $date('Primeira abertura.'),
                    'signed_at' => $date('Assinatura (ou visualização registrada).'),
                    'declined_at' => $date('Recusa.'),
                    'decline_reason' => ['type' => ['string', 'null']],
                ],
            ],
            'Field' => [
                'type' => 'object',
                'description' => 'Campo posicionado no documento. Coordenadas em pontos PDF (72 por polegada), origem no canto **superior** esquerdo da página.',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'document_id' => ['type' => 'integer'],
                    'recipient_id' => ['type' => 'integer'],
                    'type' => ['type' => 'string', 'enum' => array_keys(Field::TYPES)],
                    'page' => ['type' => 'integer'],
                    'x' => ['type' => 'number'],
                    'y' => ['type' => 'number'],
                    'width' => ['type' => 'number'],
                    'height' => ['type' => 'number'],
                    'required' => ['type' => 'boolean'],
                    'read_only' => ['type' => 'boolean'],
                    'label' => ['type' => ['string', 'null']],
                    'tooltip' => ['type' => ['string', 'null']],
                    'default_value' => ['type' => ['string', 'null']],
                    'options' => ['type' => ['array', 'null'], 'items' => ['type' => 'string']],
                    'validation' => ['type' => ['string', 'null']],
                    'max_length' => ['type' => ['integer', 'null']],
                    'font' => ['type' => ['string', 'null']],
                    'font_size' => ['type' => ['integer', 'null']],
                    'font_color' => ['type' => ['string', 'null']],
                ],
            ],
            'Proofs' => [
                'type' => 'object',
                'description' => 'Provas de integridade do envelope concluído. `timestamp` e `seal` são `null` quando a integração não estava ativa na conclusão.',
                'properties' => [
                    'timestamp' => ['oneOf' => [['$ref' => '#/components/schemas/Proof'], ['type' => 'null']], 'description' => 'Carimbo do tempo RFC 3161 (FreeTSA ou DigiCert, em `provider`) sobre o documento assinado.'],
                    'seal' => ['oneOf' => [['$ref' => '#/components/schemas/Proof'], ['type' => 'null']], 'description' => 'Selo eletrônico ICP-Brasil da plataforma sobre o comprovante de conclusão.'],
                    'package' => ['type' => 'boolean', 'description' => 'Há prova emitida (a trilha completa em ZIP inclui as provas).'],
                ],
            ],
            'Proof' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['pending', 'issued', 'failed'], 'description' => '`pending` = na fila (novas tentativas automáticas); `issued` = emitida; `failed` = não emitida.'],
                    'issued' => ['type' => 'boolean', 'description' => 'Emitida e verificada.'],
                    'issued_at' => $date('Hora da emissão (genTime do carimbo ou hora do selo).'),
                    'verified_at' => $date('Hora da verificação.'),
                    'attempts' => ['type' => 'integer'],
                    'last_attempt_at' => $date('Última tentativa.'),
                    'next_attempt_at' => $date('Próxima tentativa (pendente).'),
                    'last_error' => ['type' => ['string', 'null']],
                    'sha256' => ['type' => ['string', 'null'], 'description' => 'SHA-256 do `.tsr` ou do comprovante selado.'],
                    'serial' => ['type' => ['string', 'null']],
                    'policy' => ['type' => ['string', 'null']],
                    'authority' => ['type' => ['string', 'null'], 'description' => 'Quem emitiu (TSA ou titular do certificado do selo).'],
                    'provider' => ['type' => ['string', 'null'], 'enum' => ['FreeTSA', 'DigiCert', null], 'description' => 'Autoridade do carimbo emitido (`null` no selo e enquanto não há carimbo).'],
                    'cnpj' => ['type' => ['string', 'null'], 'description' => 'CNPJ do titular do selo.'],
                    'issuer_name' => ['type' => ['string', 'null'], 'description' => 'Autoridade certificadora do selo.'],
                    'development' => ['type' => 'boolean', 'description' => '`true` só fora de produção (credencial de desenvolvimento).'],
                ],
            ],
            'AuditEvent' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'action' => ['type' => 'string', 'enum' => array_keys(AuditEvent::ACTION_LABELS), 'description' => 'Ação registrada (veja `action_label`).'],
                    'action_label' => ['type' => 'string'],
                    'description' => ['type' => 'string', 'description' => 'Frase completa, como aparece no histórico.'],
                    'actor_name' => ['type' => 'string', 'description' => 'Quem fez (usuário, destinatário ou "Sistema").'],
                    'actor_email' => ['type' => ['string', 'null']],
                    'source' => ['type' => 'string', 'enum' => ['web', 'api', 'sistema']],
                    'ip' => ['type' => ['string', 'null']],
                    'envelope_status' => ['$ref' => '#/components/schemas/EnvelopeStatus'],
                    'document_sha256' => ['type' => ['string', 'null'], 'description' => 'Hash relacionado ao evento (envio, conclusão, foto do documento pessoal).'],
                    'created_at' => ['type' => 'string', 'format' => 'date-time'],
                ],
            ],
            'CreateEnvelopeRequest' => [
                'type' => 'object',
                'required' => ['files[]', 'recipients'],
                'properties' => [
                    'subject' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Assunto do envelope (vai no convite). Sem ele, o nome do primeiro documento, sem a extensão (como na tela Preparar).'],
                    'message' => ['type' => 'string', 'maxLength' => 10000, 'description' => 'Mensagem para todos os destinatários.'],
                    'signing_order' => ['type' => 'integer', 'enum' => [0, 1], 'default' => 0, 'description' => '`1` segue a ordem de `routing_order` (um de cada vez); `0` envia a todos ao mesmo tempo.'],
                    'files[]' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 10, 'items' => ['type' => 'string', 'format' => 'binary'], 'description' => 'De 1 a 10 arquivos PDF, JPG, PNG, DOC ou DOCX, até 25 MB cada e **30 MB no pedido inteiro** (acima disso, `413`). Imagens viram páginas em PDF; DOC e DOCX são convertidos para PDF só quando a conversão está incluída no plano da conta (sem ela, 422).'],
                    'recipients' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 50, 'items' => ['$ref' => '#/components/schemas/RecipientInput'], 'description' => 'De 1 a 50 destinatários, como `recipients[0][name]`, `recipients[0][email]`...'],
                    'fields' => ['type' => 'array', 'maxItems' => EnvelopeApiController::MAX_FIELDS, 'items' => ['$ref' => '#/components/schemas/FieldInput'], 'description' => 'Campos posicionados (opcional com `auth_method`), como `fields[0][type]`... Campo que ninguém conseguiria preencher (página que o documento não tem, fora da folha) é recusado com `422`.'],
                    'send' => ['type' => 'integer', 'enum' => [0, 1], 'default' => 0, 'description' => '`1` envia logo depois de criar; `0` deixa como rascunho.'],
                ],
            ],
            'RecipientInput' => [
                'type' => 'object',
                'required' => ['name'],
                'properties' => [
                    'name' => ['type' => 'string', 'maxLength' => 150],
                    'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 190, 'description' => 'Obrigatório para quem recebe por e-mail (`channel=email`, o padrão). Quem recebe pelo WhatsApp ou SMS (`channel=whatsapp` ou `sms`) dispensa o e-mail.'],
                    'type' => ['$ref' => '#/components/schemas/RecipientType'],
                    'routing_order' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Ordem de assinatura (padrão: a posição na lista). Vale com `signing_order=1`.'],
                    'phone' => ['type' => 'string', 'maxLength' => 30, 'description' => 'Celular com DDD (`11987654321`); fora do Brasil, `+` e o código do país. Obrigatório com `channel=whatsapp` ou `sms`.'],
                    'channel' => ['$ref' => '#/components/schemas/Channel'],
                    'auth_method' => ['$ref' => '#/components/schemas/AuthMethod'],
                    'auth_methods' => ['type' => 'array', 'maxItems' => count(Recipient::AUTH_METHODS), 'items' => ['$ref' => '#/components/schemas/AuthMethod'], 'description' => 'Várias formas de autenticação, no lugar de `auth_method` (ex.: `recipients[0][auth_methods][]=signature`). O link pessoal vale só sozinho e há um código por pessoa.'],
                    'require_tax_id' => ['type' => 'integer', 'enum' => [0, 1], 'default' => 0, 'description' => '`1`: o signatário digita o CPF ou o CNPJ (com conferência dos dígitos) antes de assinar, e o número vai para a trilha de assinaturas. Na tela Preparar do app a opção vem marcada.'],
                    'sign_as' => ['type' => 'array', 'maxItems' => Recipient::MAX_SIGN_AS, 'items' => ['$ref' => '#/components/schemas/SignAs'], 'description' => 'Papéis na assinatura, como `recipients[0][sign_as][]=party` e `recipients[0][sign_as][]=surety` (parte e fiador). Até '.Recipient::MAX_SIGN_AS.' qualificações, ou uma ação sozinha (`approve`, `ratify`, `receipt`). `witness` sempre pede o CPF.'],
                    'sign_as_label' => ['type' => 'string', 'maxLength' => 60, 'description' => 'Texto do papel `other` (ex.: `Síndico`).'],
                    'initials' => ['type' => 'integer', 'enum' => [0, 1], 'default' => 0, 'description' => '`1`: rubrica todas as páginas antes de assinar.'],
                    'attachment_requests' => ['type' => 'array', 'maxItems' => SignerAttachments::MAX_REQUESTS, 'items' => ['$ref' => '#/components/schemas/AttachmentRequestInput'], 'description' => 'Documentos pedidos a quem assina, como `recipients[0][attachment_requests][0][name]=Comprovante de residência` (se a conta tiver o recurso).'],
                    'whatsapp_auth' => ['type' => 'integer', 'enum' => [0, 1], 'description' => 'Opção antiga: código pelo WhatsApp para abrir (precisa de `phone`).'],
                    'sms_auth' => ['type' => 'integer', 'enum' => [0, 1], 'description' => 'Opção antiga: código por SMS para abrir (precisa de `phone`).'],
                ],
            ],
            'FieldInput' => [
                'type' => 'object',
                'required' => ['recipient_index', 'type', 'page', 'x', 'y'],
                'properties' => [
                    'recipient_index' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Posição do destinatário na lista `recipients` do pedido, a partir de 0 (a posição na lista, e não o `routing_order`).'],
                    'document_index' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Posição do arquivo em `files[]`, a partir de 0.'],
                    'type' => ['type' => 'string', 'enum' => EnvelopeApiController::FIELD_TYPES, 'description' => 'Tipo do campo. Tamanhos padrão (pontos): '.implode(', ', array_map(fn ($t) => "`{$t}` ".Field::TYPES[$t]['w'].'×'.Field::TYPES[$t]['h'], EnvelopeApiController::FIELD_TYPES)).'.'],
                    'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Página do documento, a partir de 1. Precisa existir nele.'],
                    'x' => ['type' => 'number', 'minimum' => 0, 'description' => 'Distância da borda esquerda da página, em pontos. Menor que a largura da página.'],
                    'y' => ['type' => 'number', 'minimum' => 0, 'description' => 'Distância da borda **superior** da página, em pontos. Menor que a altura da página.'],
                    'width' => ['type' => 'number', 'minimum' => 8, 'maximum' => 14400],
                    'height' => ['type' => 'number', 'minimum' => 8, 'maximum' => 14400],
                    'required' => ['type' => 'integer', 'enum' => [0, 1], 'default' => 1],
                ],
            ],
            'WebhookEvent' => [
                'type' => 'object',
                'required' => ['event', 'sent_at', 'envelope', 'recipient'],
                'description' => 'Corpo de cada entrega de webhook (POST, JSON). Assinado em `X-Signature` = HMAC-SHA256 do corpo bruto com o segredo `whsec_...`, em hexadecimal minúsculo.',
                'properties' => [
                    'event' => ['type' => 'string', 'enum' => Webhook::EVENTS],
                    'sent_at' => ['type' => 'string', 'format' => 'date-time', 'description' => 'Quando o evento foi gerado.'],
                    'envelope' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'string', 'format' => 'uuid'],
                            'subject' => ['type' => 'string'],
                            'status' => ['$ref' => '#/components/schemas/EnvelopeStatus'],
                            'sent_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                            'completed_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                            'final_sha256' => ['type' => ['string', 'null']],
                        ],
                    ],
                    'recipient' => [
                        'type' => ['object', 'null'],
                        'description' => '`null` nos eventos `envelope.*`.',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'email' => ['type' => ['string', 'null']],
                            'status' => ['$ref' => '#/components/schemas/RecipientStatus'],
                            'routing_order' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
            'WebhookPing' => [
                'type' => 'object',
                'description' => 'Corpo do botão Testar (Configurações › API e automações, aba Webhooks), assinado da mesma forma.',
                'properties' => ['event' => ['type' => 'string', 'const' => 'test.ping'], 'sent_at' => ['type' => 'string', 'format' => 'date-time']],
            ],
        ];
    }

    // ---------------------------------------------------------------- webhooks

    /** Quando cada evento acontece (a referência e o guia de webhooks usam o mesmo texto). */
    public const EVENT_DESCRIPTIONS = [
        'envelope.sent' => 'O envelope foi enviado (também quando as correções são enviadas).',
        'envelope.delivered' => 'O primeiro destinatário abriu o envelope.',
        'envelope.completed' => 'Todos concluíram: o documento assinado (com a trilha de assinaturas) está pronto para baixar.',
        'envelope.declined' => 'Um destinatário recusou e o envelope foi encerrado.',
        'envelope.voided' => 'O remetente anulou o envelope.',
        'recipient.sent' => 'O convite saiu para um destinatário (com ordem de assinatura, quando chega a vez dele).',
        'recipient.delivered' => 'Um destinatário abriu o documento pela primeira vez.',
        'recipient.signed' => 'Um destinatário concluiu a parte dele (assinou ou, se viewer, visualizou).',
        'recipient.declined' => 'Um destinatário recusou a assinatura.',
    ];

    protected static function webhooks(): array
    {
        $out = [];
        foreach (Webhook::EVENTS as $event) {
            $out[$event] = ['post' => [
                'operationId' => 'webhook_'.str_replace('.', '_', $event),
                'summary' => $event,
                'description' => self::EVENT_DESCRIPTIONS[$event] ?? $event,
                'parameters' => [
                    ['name' => 'X-Event', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'const' => $event]],
                    ['name' => 'X-Delivery', 'in' => 'header', 'required' => true, 'description' => 'Identificador da entrega, o mesmo em todas as tentativas dela: guarde os já processados para não tratar o mesmo evento duas vezes.', 'schema' => ['type' => 'string', 'example' => '48213']],
                    ['name' => 'X-Signature', 'in' => 'header', 'required' => true, 'description' => 'HMAC-SHA256 do corpo bruto com o segredo do webhook, em hexadecimal minúsculo (64 caracteres).', 'schema' => ['type' => 'string', 'pattern' => '^[0-9a-f]{64}$']],
                ],
                'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/WebhookEvent'], 'example' => self::exampleWebhook($event)]]],
                'responses' => [
                    '2XX' => ['description' => 'Recebido. Responda em poucos segundos; qualquer outro código, redirecionamento ou falta de resposta gera nova tentativa, por 6 horas e com intervalos crescentes (10 s, 1 min, 5 min, 15 min, 30 min, 1 h e 2 h). Sem resposta, os eventos seguintes para o mesmo endereço esperam o seu servidor voltar, também por até 6 horas. O evento que não chega nesse prazo não é mais enviado, e os administradores da conta são avisados no aplicativo.'],
                ],
            ]];
        }

        return $out;
    }

    // ---------------------------------------------------------------- exemplos

    public static function exampleWebhook(string $event): array
    {
        $recipientEvent = str_starts_with($event, 'recipient.');
        $status = match ($event) {
            'envelope.completed' => 'completed',
            'envelope.declined', 'recipient.declined' => 'declined',
            'envelope.voided' => 'voided',
            'envelope.sent', 'recipient.sent' => 'sent',
            default => 'delivered',
        };
        $completed = $event === 'envelope.completed';

        return [
            'event' => $event,
            'sent_at' => '2026-11-11T13:42:11+00:00',
            'envelope' => [
                'id' => self::SAMPLE_ID,
                'subject' => 'Contrato de prestação de serviços',
                'status' => $status,
                'sent_at' => '2026-11-11T13:05:12+00:00',
                'completed_at' => $completed ? '2026-11-11T13:42:11+00:00' : null,
                'final_sha256' => $completed ? 'b7d4c0e1a9f35a2c8e6d1f0b3a7c9e2d4f6a8b0c1d3e5f7a9b2c4d6e8f0a1b3c' : null,
            ],
            'recipient' => $recipientEvent ? [
                'id' => 2051,
                'name' => 'Maria Souza',
                'email' => 'maria@exemplo.com.br',
                'status' => match ($event) {
                    'recipient.sent' => 'sent',
                    'recipient.delivered' => 'delivered',
                    'recipient.signed' => 'signed',
                    default => 'declined',
                },
                'routing_order' => 1,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function exampleAccount(): array
    {
        $usage = fn (int $used, ?int $limit) => ['used' => $used, 'limit' => $limit, 'remaining' => $limit === null ? null : max(0, $limit - $used)];

        return [
            'account' => ['id' => 42, 'name' => 'Silva & Souza Advogados'],
            'user' => ['id' => 7, 'name' => 'Ana Souza', 'email' => 'ana@silvaesouza.com.br', 'role' => 'admin', 'role_label' => 'Administrador'],
            'plan' => ['id' => 2, 'name' => 'Business', 'cycle' => 'monthly', 'free' => false, 'status' => 'active', 'status_label' => 'Ativo', 'until' => null],
            'usage' => ['envelopes' => $usage(37, 140), 'users' => $usage(4, null), 'whatsapp' => $usage(12, null), 'sms' => $usage(0, 0)],
            'capabilities' => [
                'channels' => [
                    ['key' => 'email', 'label' => 'E-mail', 'available' => true, 'reason' => null],
                    ['key' => 'whatsapp', 'label' => 'WhatsApp', 'available' => true, 'reason' => null],
                    ['key' => 'sms', 'label' => 'SMS', 'available' => false, 'reason' => 'O envio por SMS não está incluído no plano.'],
                ],
                'auth_methods' => [
                    ['key' => 'link', 'label' => Recipient::AUTH_METHODS['link'] ?? 'link', 'available' => true, 'reason' => null],
                    ['key' => 'sms', 'label' => Recipient::AUTH_METHODS['sms'] ?? 'sms', 'available' => false, 'reason' => 'O envio de códigos por SMS não está incluído no seu plano.'],
                ],
                'file_types' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'],
                'max_files' => SendingCapabilities::MAX_FILES,
                'max_file_mb' => SendingCapabilities::MAX_FILE_MB,
                'max_total_mb' => SendingCapabilities::MAX_TOTAL_MB,
            ],
            'features' => ['signer_attachments' => true, 'docx_conversion' => true, 'reminders' => false, 'templates' => true, 'access_code' => false],
            'links' => ['plan' => self::appUrl().'/configuracoes/plano', 'connected_apps' => self::appUrl().'/configuracoes/api?tab=aplicativos'],
        ];
    }

    public static function exampleEnvelope(string $status = 'sent'): array
    {
        $delivered = in_array($status, ['delivered', 'voided'], true);

        return [
            'id' => self::SAMPLE_ID,
            'is_template' => false,
            'sign_mode' => null,
            'template_name' => null,
            'template_description' => null,
            'subject' => 'Contrato de prestação de serviços',
            'message' => 'Olá! Segue o contrato para assinatura.',
            'status' => $status,
            'status_label' => Envelope::STATUS_LABELS[$status],
            'editable' => false,
            'signing_order_enabled' => false,
            'current_routing_order' => 1,
            'reminder_enabled' => true,
            'reminder_delay_days' => 1,
            'reminder_frequency_days' => 2,
            'expire_enabled' => true,
            'expire_after_days' => 120,
            'expire_warn_days' => 3,
            'allow_reassign' => false,
            'category' => null,
            'sender' => ['name' => 'Ana Prado', 'email' => 'ana@suaempresa.com.br'],
            'folder' => null,
            'void_reason' => $status === 'voided' ? 'Valores revisados; um novo contrato será enviado.' : null,
            'original_sha256' => '6298f5337e18894ea1b110664fce01b34bc90a3760673afa99d288f1e6859b3e',
            'final_sha256' => null,
            'has_final' => false,
            'has_certificate' => false,
            'proofs' => ['timestamp' => null, 'seal' => null, 'package' => false],
            'created_at' => '2026-11-11T13:05:10+00:00',
            'sent_at' => '2026-11-11T13:05:12+00:00',
            'completed_at' => null,
            'voided_at' => $status === 'voided' ? '2026-11-11T15:20:03+00:00' : null,
            'declined_at' => null,
            'expires_at' => '2027-03-12T02:59:59+00:00',
            'updated_at' => $status === 'voided' ? '2026-11-11T15:20:03+00:00' : '2026-11-11T13:40:02+00:00',
            'deleted_at' => null,
            'documents' => [[
                'id' => 812, 'name' => 'contrato.pdf', 'order' => 1, 'pages' => 3,
                'page_sizes' => [['w' => 595.28, 'h' => 841.89], ['w' => 595.28, 'h' => 841.89], ['w' => 595.28, 'h' => 841.89]],
                'size' => 184233,
                'restricted' => false,
                'digitally_signed' => false,
                'url' => self::appUrl().'/envelopes/'.self::SAMPLE_ID.'/documentos/812',
            ]],
            'recipients' => [[
                'id' => 2051, 'type' => 'signer', 'type_label' => Recipient::TYPES['signer'], 'role_name' => null,
                'name' => 'Maria Souza', 'email' => 'maria@exemplo.com.br', 'routing_order' => 1,
                'status' => $delivered ? 'delivered' : 'sent', 'status_label' => Recipient::STATUS_LABELS[$delivered ? 'delivered' : 'sent'],
                'has_access_code' => false, 'phone' => null, 'channel' => 'email', 'whatsapp_auth' => false, 'sms_auth' => false,
                'auth_method' => 'email', 'auth_methods' => ['email'], 'auth_label' => Recipient::AUTH_METHODS['email'], 'require_tax_id' => true, 'tax_id' => null, 'sign_as' => ['party'], 'sign_as_label' => null, 'sign_as_text' => 'Parte', 'initials' => false, 'initialed_at' => null, 'attachment_requests' => [], 'color_index' => 0,
                'sent_at' => '2026-11-11T13:05:12+00:00', 'delivered_at' => $delivered ? '2026-11-11T13:40:02+00:00' : null,
                'signed_at' => null, 'declined_at' => null, 'decline_reason' => null,
            ]],
            'fields' => [],
        ];
    }

    public static function exampleTemplate(): array
    {
        $template = self::exampleEnvelope('created');
        $template['is_template'] = true;
        $template['template_name'] = 'Contrato de honorários';
        $template['template_description'] = 'Modelo de lançamento: contrato de honorários advocatícios.';
        $template['subject'] = 'Contrato de honorários';
        $template['editable'] = true;
        $template['sent_at'] = null;
        $template['expires_at'] = null;
        $template['recipients'] = [
            [
                'id' => 2051, 'type' => 'signer', 'type_label' => Recipient::TYPES['signer'], 'role_name' => 'Contratante',
                'name' => null, 'email' => null, 'routing_order' => 1,
                'status' => 'created', 'status_label' => Recipient::STATUS_LABELS['created'],
                'has_access_code' => false, 'phone' => null, 'channel' => 'email', 'whatsapp_auth' => false, 'sms_auth' => false,
                'auth_method' => 'link', 'auth_methods' => ['link'], 'auth_label' => Recipient::AUTH_METHODS['link'], 'require_tax_id' => false, 'tax_id' => null, 'sign_as' => ['party'], 'sign_as_label' => null, 'sign_as_text' => 'Parte', 'initials' => false, 'initialed_at' => null, 'attachment_requests' => [], 'color_index' => 0,
                'sent_at' => null, 'delivered_at' => null, 'signed_at' => null, 'declined_at' => null, 'decline_reason' => null,
            ],
            [
                'id' => 2052, 'type' => 'signer', 'type_label' => Recipient::TYPES['signer'], 'role_name' => 'Contratada',
                'name' => null, 'email' => null, 'routing_order' => 2,
                'status' => 'created', 'status_label' => Recipient::STATUS_LABELS['created'],
                'has_access_code' => false, 'phone' => null, 'channel' => 'email', 'whatsapp_auth' => false, 'sms_auth' => false,
                'auth_method' => 'link', 'auth_methods' => ['link'], 'auth_label' => Recipient::AUTH_METHODS['link'], 'require_tax_id' => false, 'tax_id' => null, 'sign_as' => ['party'], 'sign_as_label' => null, 'sign_as_text' => 'Parte', 'initials' => false, 'initialed_at' => null, 'attachment_requests' => [], 'color_index' => 1,
                'sent_at' => null, 'delivered_at' => null, 'signed_at' => null, 'declined_at' => null, 'decline_reason' => null,
            ],
        ];
        $template['roles'] = ['Contratante', 'Contratada'];
        $template['uses'] = 3;
        $template['last_used_at'] = '2026-11-20T10:15:00+00:00';

        return $template;
    }

    protected static function exampleTemplateList(): array
    {
        return [
            'data' => [[
                'id' => self::SAMPLE_ID,
                'name' => 'Contrato de honorários',
                'description' => 'Modelo de lançamento: contrato de honorários advocatícios.',
                'roles' => ['Contratante', 'Contratada'],
                'documents' => 1,
                'uses' => 3,
                'sender' => 'Ana Prado',
                'sender_id' => 14,
                'created_at' => '2026-11-11T13:05:10+00:00',
                'updated_at' => '2026-11-20T10:15:00+00:00',
            ]],
            'meta' => ['page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1],
        ];
    }

    protected static function exampleList(): array
    {
        return [
            'data' => [[
                'id' => self::SAMPLE_ID,
                'subject' => 'Contrato de prestação de serviços',
                'status' => 'delivered',
                'status_label' => Envelope::STATUS_LABELS['delivered'],
                'recipients' => 'Maria Souza, João Lima',
                'progress' => 0,
                'waiting_for' => 'Maria Souza',
                'sender' => 'Ana Prado',
                'sender_id' => 14,
                'sender_avatar_url' => null,
                'folder_id' => null,
                'updated_at' => '2026-11-11T13:40:02+00:00',
                'expires_at' => '2027-03-12T02:59:59+00:00',
                'deleted' => false,
            ]],
            'meta' => ['page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1],
        ];
    }

    protected static function exampleAudit(): array
    {
        $row = fn (int $id, string $action, string $description, string $actor, ?string $email, string $source, ?string $ip, string $status, string $at, ?string $sha = null) => [
            'id' => $id, 'action' => $action, 'action_label' => AuditEvent::ACTION_LABELS[$action], 'description' => $description,
            'actor_name' => $actor, 'actor_email' => $email, 'source' => $source, 'ip' => $ip, 'envelope_status' => $status,
            'document_sha256' => $sha, 'created_at' => $at,
        ];

        return [
            $row(40201, 'created', 'O envelope foi criado por Ana Prado', 'Ana Prado', 'ana@suaempresa.com.br', 'api', '200.150.10.20', 'created', '2026-11-11T13:05:10+00:00'),
            $row(40202, 'sent', 'O envelope foi enviado', 'Ana Prado', 'ana@suaempresa.com.br', 'api', '200.150.10.20', 'sent', '2026-11-11T13:05:12+00:00', '6298f5337e18894ea1b110664fce01b34bc90a3760673afa99d288f1e6859b3e'),
            $row(40203, 'sent', 'Convite enviado a Maria Souza [maria@exemplo.com.br]', 'Ana Prado', 'ana@suaempresa.com.br', 'api', '200.150.10.20', 'sent', '2026-11-11T13:05:12+00:00'),
            $row(40207, 'opened', 'Maria Souza abriu o envelope', 'Maria Souza', 'maria@exemplo.com.br', 'web', '177.32.4.18', 'delivered', '2026-11-11T13:40:02+00:00'),
        ];
    }

    // ---------------------------------------------------------------- saída

    public static function json(): string
    {
        return json_encode(self::document(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    }

    /** YAML 1.2 em bloco (strings entre aspas duplas com os escapes do JSON, que o YAML aceita). */
    public static function yaml(): string
    {
        return "# Gerado por php artisan api:spec a partir de App\\Services\\Docs\\OpenApiSpec. Não edite à mão.\n".self::yamlNode(self::document(), 0)."\n";
    }

    /** Endereços e marca do produto oficial: docs/openapi.yaml do repositório não depende do ambiente que o gerou. */
    public const CANONICAL = ['app.name' => 'ODSign', 'app.url' => 'https://app.odsign.com.br', 'site.domain' => 'odsign.com.br', 'site.docs_domain' => ''];

    /** Conteúdo de docs/openapi.yaml (php artisan api:spec grava; o teste confere se está em dia). */
    public static function repositoryYaml(): string
    {
        $saved = collect(self::CANONICAL)->map(fn ($v, $key) => config($key))->all();
        config(self::CANONICAL);
        try {
            return self::yaml();
        } finally {
            config($saved);
        }
    }

    protected static function yamlNode(mixed $value, int $indent): string
    {
        $pad = str_repeat('  ', $indent);
        if (is_array($value) && $value !== []) {
            $lines = [];
            if (array_is_list($value)) {
                foreach ($value as $item) {
                    $lines[] = match (true) {
                        is_array($item) && $item !== [] => $pad.'- '.ltrim(self::yamlNode($item, $indent + 1)),
                        self::isBlock($item) => $pad."- |-\n".self::yamlBlock($item, $indent + 1),
                        default => $pad.'- '.self::yamlScalar($item),
                    };
                }
            } else {
                foreach ($value as $key => $item) {
                    $k = self::yamlKey((string) $key);
                    $lines[] = match (true) {
                        is_array($item) && $item !== [] => $pad.$k.":\n".self::yamlNode($item, $indent + 1),
                        self::isBlock($item) => $pad.$k.": |-\n".self::yamlBlock($item, $indent + 1),
                        default => $pad.$k.': '.self::yamlScalar($item),
                    };
                }
            }

            return implode("\n", $lines);
        }

        return $pad.self::yamlScalar($value);
    }

    /** Texto de várias linhas que cabe num bloco literal (|-): sem tabulação, CR, espaço inicial nem quebra final. */
    protected static function isBlock(mixed $value): bool
    {
        return is_string($value) && str_contains($value, "\n") && ! preg_match('/[\r\t\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)
            && ! str_starts_with($value, ' ') && ! str_ends_with($value, "\n") && ! preg_match('/ $/m', $value);
    }

    protected static function yamlBlock(string $value, int $indent): string
    {
        $pad = str_repeat('  ', $indent);

        return implode("\n", array_map(fn ($line) => $line === '' ? '' : $pad.$line, explode("\n", $value)));
    }

    protected static function yamlKey(string $key): string
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_.\-]*$/', $key) && ! in_array(strtolower($key), ['y', 'n', 'yes', 'no', 'on', 'off', 'true', 'false', 'null'], true)
            ? $key
            : json_encode($key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected static function yamlScalar(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) => json_encode($value),
            $value === [] => '[]',
            default => json_encode((string) $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }

    /** Descrição em Markdown (o heredoc já tira a indentação do código). */
    protected static function md(string $text): string
    {
        return trim($text);
    }
}
