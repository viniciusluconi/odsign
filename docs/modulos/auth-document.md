# Forma de autenticação e trilha de assinaturas — `auth_document`

Funcionalidade da área app (clientes), criada em 11/11/2026. Na tela Preparar, cada destinatário que assina
(`signer`, `in_person_signer`) tem uma **forma de autenticação**, junto da forma de envio, que define como ele confirma
a assinatura:

> **Links públicos de teste (22/12/2026).** `php artisan signing:test-links <e-mail do remetente>` cria (ou mostra de novo)
> dois links, um do documento pessoal e um da selfie com documento, para testar ao vivo. São envelopes de verdade, com a
> mesma página, o CPF, a mesma conferência das fotos e o documento assinado no fim; a única diferença na tela é o ícone
> **Começar de novo** (no cabeçalho e ao lado do Fechar nas telas da câmera), que apaga a rodada (fotos, CPF, aceite,
> documento assinado, provas e trilha) e volta ao início no mesmo link. Não saem e-mail, sino nem webhook desses envelopes
> (`envelopes.test_link`, `App\Services\SigningTestLinks`). O link vale 1 ano, renovado a cada recomeço; o remetente o
> desliga anulando ou excluindo o envelope. As fotos da última rodada ficam guardadas até o próximo Começar de novo, e
> quem tem o link vê o documento assinado com elas.

> **Decisão de 02/12/2026 (conferência mínima da foto).** O servidor volta a recusar a foto que não serve, sem ler
> nada do documento: **escura** (lente tapada, quarto apagado), **sem a forma de um documento** na moldura (parede,
> teto, rosto, dedo na lente) e **borrada** (tremida ou fora de foco). Os limites são tolerantes de propósito: outro
> objeto retangular com conteúdo também passa, e os da forma (desde 23/12/2026) e do desfoque afrouxam depois de 2 recusas
> pelo mesmo motivo no mesmo lado, para o documento gasto na mesa clara e a câmera que não foca de perto não travarem a
> assinatura. Continua sem OCR, sem conferir o lado, o tipo ou a foto repetida e sem ler nome ou foto. A tela segue a de
> 16/11/2026, com três mudanças: a moldura só fica verde com o quadro nítido pela mesma medida do servidor, o toque em
> **Tirar a foto** envia o quadro mais nítido de uma rajada curta e, no computador, a foto recusada oferece também
> **Continuar no celular**. Pesquisa e calibração em "Conferência mínima da foto", abaixo.

> **Decisão de 16/11/2026 (documento pessoal aceita qualquer foto; a conferência mínima voltou em 02/12/2026).** O reconhecimento pelo texto impresso (OCR)
> recusava documentos reais, como o verso da CNH (no log de produção, o verso lido com pontuação 0 e 3). Desde então o
> servidor aceita **qualquer foto** da frente e do verso tirada pela câmera da página, sem conferir luz, foco,
> enquadramento, tamanho, o documento, o lado ou a foto repetida; só o arquivo que não abre como imagem volta. A tela
> de assinatura ficou **idêntica de propósito** (a câmera, a moldura, as orientações ao vivo e as mensagens, como
> "Verificando o documento…", "Frente reconhecida" e "Documento reconhecido"): não "corrija" a tela nem volte o
> reconhecimento sem nova decisão de produto. A trilha e o histórico deixaram de dizer "reconhecido como documento de
> identificação". A selfie com documento continua com as próprias conferências (`docs/modulos/auth-selfie.md`).

| Chave (`recipients.auth_method`) | Rótulo (`Recipient::AUTH_METHODS`) | Como o signatário confirma |
|---|---|---|
| `link` (padrão desde 08/12/2026) | Link pessoal | só o acesso pelo link pessoal (forma de envio) e o aceite do termo; confirma em "Confirmar e assinar" |
| `signature` | Assinatura na tela (Assinatura manuscrita até 08/12/2026) | desenha a assinatura na tela (só desenho: sem estilo pronto nem imagem carregada); o quadro acompanha a janela, e girar o aparelho não perde o desenho (22/12/2026) |
| `email` | Código por e-mail | código de 6 dígitos enviado ao e-mail na hora de assinar (`EmailCodes`, tabela `email_codes`); exige a forma de envio e-mail |
| `sms` | Código por SMS | código de 6 dígitos enviado ao celular na hora de assinar |
| `whatsapp` | Código pelo WhatsApp | o mesmo, pelo WhatsApp |
| `document` | Documento pessoal | fotografa frente e verso de um documento oficial com foto pela câmera do navegador |
| `selfie` | Selfie com documento | tira uma selfie segurando um documento oficial com foto ao lado do rosto, pela câmera frontal (módulo próprio: `docs/modulos/auth-selfie.md`, chave `auth_selfie`) |
| `whatsapp_sign` (11/12/2026) | Assinatura pelo WhatsApp | recebe o PDF na conversa, toca em Assinar e confirma com o CPF (obrigatório) e o aceite num Flow do próprio WhatsApp; vale sozinha ou com o Documento pessoal (12/12/2026: aí o Flow pede também **uma** foto pela câmera do WhatsApp, do lado do documento que tem a foto, com a mesma conferência mínima do servidor e a trilha "fotografada pela câmera do WhatsApp"), só com a forma de envio WhatsApp, um documento e nada a preencher; funcionalidade `whatsapp_signing`, ligada em 11/12/2026, e só com a Cloud API em uso (`docs/integracoes/whatsapp.md` › Assinatura pelo WhatsApp). Pela página (link pessoal de reserva), vale como o link pessoal |

Não há mais etapa de campos: a assinatura vai para a **trilha de assinaturas** (modelo da identidade visual v2) anexada ao
fim do PDF final, antes do SHA-256, do carimbo FreeTSA e da verificação pública (que, portanto, a cobrem). Só `document` depende de chave de
funcionalidade (`auth_document`, "Autenticação por documento pessoal"); os códigos por SMS e pelo WhatsApp dependem do canal da
plataforma e da cota do plano; link pessoal, assinatura na tela e código por e-mail estão sempre disponíveis.

Antes da forma de autenticação, o remetente pode exigir o **CPF ou CNPJ** do signatário (opção marcada por padrão em
Preparar; seção "CPF ou CNPJ antes de assinar", abaixo).

## Modelo de dados

| Onde | O quê |
|---|---|
| `recipients.auth_method` (`string(20)`, nulo) | Forma escolhida. **Nulo** = quem não assina (`cc`, `viewer`) ou destinatário anterior à opção / criado pela API sem `auth_method`, que assina pelos campos posicionados (fluxo antigo, `Iniciar`/`Próximo`). A migração não converte nada: rascunhos e modelos ganham a forma ao serem salvos em Preparar. |
| `identity_documents` | Uma foto **aceita** por lado (`unique(recipient_id, side)`): `side` (`front`/`back`), `document_type` escolhido (`rg`/`cnh`/`other`), `recognized_type` (o reconhecido; na frente e no verso, nulo desde 16/11/2026), `path`, `sha256` do JPEG guardado, `width`/`height`/`bytes`, `analysis` (JSON: `quality`, `recognition` com os marcadores, `capture` com os dados do navegador; na frente e no verso, `quality` com as medidas da conferência mínima desde 02/12/2026 (`brightness`, `sides`, `coverage`, `density`, `blur`, `blur_max` e as demais do `ImageAnalyzer`; vazio de 16/11 a 02/12/2026) e `recognition` sem marcadores; **nunca** o texto lido), `ip`, `user_agent`. FKs com `cascadeOnDelete` para o envelope e o destinatário. |
| `App\Models\IdentityDocument` | `SIDES`, `TYPES` (o que o signatário escolhe), `RECOGNIZED` (nome curto: RG/CIN, CNH, documento oficial), `sideLabel()`, `typeLabel()` (reconhecido > escolhido), `declaredLabel()` (o que a trilha escreve: "tipo informado: CNH" ou, na selfie com o texto lido, "CNH reconhecido pelo texto impresso") e `cameraLabel()` (de onde veio a foto: câmera do navegador, câmera frontal só quando o navegador diz que é ela, ou câmera do WhatsApp). |
| `features` | Chave `auth_document` inserida pela migração `2026_11_11_210000_add_auth_method_and_identity_documents` com `default_enabled = true`; segue o plano desde 30/11/2026 (foi de base, `FeatureManager::BASE`, de 14 a 30/11/2026): desligada no Starter das instalações novas (`PlanCatalogSeeder::OFF`, migration `2026_11_30_120000_free_plan_one_year`) e ligada em todos os planos na produção (22/12/2026); fora do plano, cadeado em Preparar com o plano mais barato que tem (`PlanLocks`) e o motivo "faz parte do plano …"; ajuste da conta ou do usuário segue com "não está liberada para a sua conta.". Comparativo do site: `config/plans.php` (grupo "Segurança e validade"). |
| Auditoria (`AuditEvent::ACTION_LABELS`) | `signature_token_verified` (Código de assinatura confirmado), `identity_document_captured` (Documento pessoal fotografado, com o SHA-256 da foto em `document_sha256`), `identity_document_viewed` (Documento pessoal visualizado). O envio e as falhas do código reaproveitam `sms_code_sent`/`whatsapp_code_sent` e `sms_code_failed`/`whatsapp_code_failed`; o código por e-mail usa `email_code_sent`/`email_code_failed`. `signed` leva `auth_method` no `meta`; `completed` leva `trail: true` (o documento assinado já traz a trilha: `ProofPackage::hasTrail` e o "+ trilha de assinaturas" do comprovante usam a marca). |

## CPF ou CNPJ antes de assinar (12/11/2026)

Pesquisa de mercado: Clicksign (`has_documentation`, padrão `true`: CPF e data de nascimento na assinatura), D4Sign
(`foreign`: quem tem CPF o informa), Autentique ("Definir CPF do signatário", dispensado fora do Brasil) pedem o CPF por
padrão; a ZapSign deixa opcional na API (`require_cpf`, padrão `false`). Aqui: opção por signatário, **marcada** em
Preparar e opcional na API (padrão desligado, para não mudar integrações existentes).

| Onde | O quê |
|---|---|
| `recipients.require_tax_id` (`boolean`, nulo) e `recipients.tax_id` (`string(20)`, nulo) | Migração `2026_11_12_160000_add_tax_id_and_selfie_auth`. Nulo = sem decisão (destinatário anterior à opção ou criado pela API sem ela): não é perguntado; Preparar o mostra marcado. `tax_id` guarda só números e letras maiúsculas (sem pontuação) e fica em `$hidden` no modelo. |
| `App\Support\TaxId` | `normalize`, `kind` (`cpf`: 11 números; `cnpj`: 12 caracteres alfanuméricos + 2 dígitos), `valid` (dígitos verificadores; CNPJ alfanumérico da IN RFB 2.229/2024, emitido desde julho de 2026, com o código ASCII − 48, que vale também para o só numérico), `format` (`123.456.789-09`, `12.ABC.345/01DE-35`), `mask` (`•••.456.789-••`, `12.345.•••/••••-95`) e `label`. O mesmo critério em `resources/js/lib/taxId.ts`. |
| `Recipient` | `requiresTaxId()` (assina e `require_tax_id === true`; testemunha, sempre), `acceptsTaxId()` (dígitos certos e, para a testemunha, só o CPF: a trilha identifica a pessoa; 22/12/2026); a trilha mostra "CPF: 123.456.789-09" por `App\Support\TaxId`; `methodLabel()` acrescenta "CPF informado antes de assinar" (comprovante e verificação pública, sem o número). |
| `EnvelopeService::syncRecipients` | Grava a opção só para `SIGNER_TYPES` (demais: nulo); ausente mantém a atual e, em quem entra agora, fica nula. Limpa `tax_id` quando a pessoa é reiniciada (contato, canal, papel ou ordem mudaram) ou a opção é desmarcada. `duplicateInTransaction` copia a opção e nunca o número. |
| `SigningService::saveTaxId` / `SigningController::taxId` | `POST /assinar/{token}/cpf` (`signing.tax-id`, JSON, `throttle:signing-proof`): 404 sem a opção; `assertCanAct`; termo aceito antes (422 em `consent`); dígitos conferidos (422 em `tax_id`: "CPF inválido. Confira os números e digite de novo.", "O CPF tem 11 números…", "O CNPJ tem 14 caracteres…"); grava sem pontuação e registra `tax_id_informed` ("Fulano informou o CPF •••.456.789-•• para assinar", com o IP na trilha) só quando o número muda. Resposta: `taxIdState` (`value` parcialmente oculto, como no histórico da trilha, porque o link pode ser aberto por mais de uma pessoa, e `kind`; 22/12/2026). |
| `SigningService::finish` | Com a opção e sem número válido: erro em `tax_id` ("Informe seu CPF ou CNPJ para assinar."; para a testemunha, "Informe seu CPF para assinar.") antes da forma de autenticação (vale também para quem assina pelos campos). |
| `SigningController::show` | Prop `taxId` (`value`, `kind`) só com `state = sign`, documento liberado e a opção. |
| Trilha e telas | `certificate.blade.php`: linha "CPF: …" (ou "CNPJ: …") sob o contato em **Assinaturas**; o Log mostra o evento mascarado. `Presenter::recipient`: `require_tax_id` e `tax_id` formatado (tela do envelope, API, webhooks); `Envelopes/Show.vue` mostra "CPF 123.456.789-09" ou "Vai informar o CPF ou CNPJ antes de assinar". A verificação pública (`VerifyController`) nunca mostra o número. |
| `Pages/Envelopes/Prepare.vue` | Por signatário, abaixo da forma de autenticação: **Pedir CPF ou CNPJ antes de assinar** (`UiCheckbox`, marcado por padrão e nos rascunhos/modelos sem a opção gravada), com a explicação. |
| `Components/Signing/TaxIdDialog.vue` + `Pages/Signing/Show.vue` | Ao clicar em **Assinar**, antes da forma de autenticação: janela **Digite seu CPF** com um campo grande (`inputmode="numeric"`, `enterkeyhint="done"`, texto 24 px centralizado), pontuação automática (CPF até 11 números; CNPJ a partir do 12º), "Faltam N números", "CPF inválido. Confira os números." e "CPF conferido" com o sinal verde; **O CNPJ tem letras? Usar o teclado com letras** troca para o teclado com letras (`autocapitalize="characters"`), e colar o número funciona com letras, com a pontuação ou com o nome na frente ("CNPJ 12.ABC.345/01DE-35", 22/12/2026). Para a testemunha, a janela só fala do CPF. Ao confirmar, segue sozinho para a forma de autenticação; o termo e a barra **Pronto para assinar?** avisam ("Antes, você vai digitar o seu CPF."), e a barra mostra o número parcialmente oculto, com o rótulo dele (CPF ou CNPJ) e **Alterar**, que abre a janela vazia. Erro `tax_id` na conclusão reabre a janela. |

## Pontos de entrada (backend)

| Onde | O quê |
|---|---|
| `email_codes` / `App\Models\EmailCode` | Código por e-mail: mesmas colunas de `sms_codes`, com `email` no lugar de `phone` (migração `2026_11_11_230000_create_email_codes_table`). `App\Services\Verification\EmailCodes` (finalidade `signing`, HMAC com prefixo `email|`) entrega por `Notifier::signingCode` (layout único, ícone `codigo`, código em destaque), **na hora** (`Mail::send`, não a fila): falha = `RuntimeException` "Não foi possível enviar o código por e-mail agora..." e o código não fica valendo. |
| `App\Models\Recipient` | `AUTH_METHODS`, `TOKEN_METHODS`, `SIGNER_TYPES`, `authMethod()` (só para quem assina e com valor válido; senão `null`), `signs()`, `usesToken()` (e-mail, SMS ou WhatsApp), `usesMobileToken()` (exige celular), `tokenDestination()`/`tokenDestinationMasked()` (e-mail ou celular; `maskEmail` = "ma***@dominio"), `authLabel()`, `authEvidence()` (texto da trilha e do comprovante: "Código de 6 dígitos enviado por SMS para +55 11 •••••-1234 e confirmado na assinatura"; no documento, o tipo informado por quem assina e "frente e verso fotografados pela câmera do navegador", sem dados das fotos), `methodLabel()` (acrescenta a forma ao "Método" do comprovante), `identityDocuments()`. |
| `App\Services\EnvelopeService` | `syncRecipients`: grava `auth_method` só para `SIGNER_TYPES` (valor inválido vira `link`; ausente mantém); apaga as fotos (`IdDocumentService::forget`) quando o destinatário é reiniciado (contato, canal, papel ou ordem mudaram), quando a forma deixa de ser `document` e quando ele sai do envelope (antes da exclusão em massa dos destinatários retirados, que pela chave estrangeira apagaria só os registros e deixaria os arquivos). `authOptions($account)`: disponibilidade e motivo de cada forma (códigos por SMS e pelo WhatsApp: cota do plano 0 = "não incluído", ação `signing_code` não pronta = "não ativado na plataforma", cota restante 0 = "limite mensal atingido"; documento: só `feature('auth_document')`, sem depender do Tesseract, com o motivo "não está liberada para a sua conta." desde 28/11/2026, porque o plano não a desliga). `sendErrors`: signatário sem forma e sem campo `signature` → "Escolha a forma de autenticação de …"; código pelo celular sem celular → "Informe o celular de … para o código de assinatura."; código por e-mail sem a forma de envio e-mail → "O código por e-mail de … exige o e-mail como forma de envio."; forma indisponível → "… está indisponível: {motivo} Escolha outra forma de autenticação.". `duplicateInTransaction` copia `auth_method` (cópia, salvar como modelo, usar modelo); as fotos nunca são copiadas. |
| `App\Http\Controllers\EnvelopeController` | `prepare` passa `authMethods` (rótulo + `authOptions`). `update` com `send=true` salva e envia na mesma ação ("Enviar para assinatura"/"Enviar correções"; `ValidationException` do envio volta em `errors.envelope`, exibido no alerta "Não foi possível enviar"); no modelo, `send=true` só salva ("Salvar modelo"). `editor` (`envelopes.editor`, links antigos da etapa de campos) redireciona para Preparar ou para os detalhes; Os campos de envelopes antigos e da API ficam no `EnvelopeService::syncFields` (a rota web `PUT /envelopes/{id}/campos`, `envelopes.fields`, saiu em 18/11/2026: só os testes a usavam). `show` acrescenta `identity_documents` (lado, tipo, SHA-256, data e URL) só para quem gerencia (remetente ou administrador) e fora do "acessar como" (`impersonating()`, sessão com `impersonator_id`: lista vazia). `identityDocument` (`GET /envelopes/{envelope}/documentos-pessoais/{identityDocument}`, `envelopes.identity`, `throttle:60,1`): `authorizeManage`, 403 no "acessar como" (a visualização entraria na trilha em nome da pessoa acessada), documento do mesmo envelope, `identity_document_viewed` na trilha a cada leitura (só depois de ler o arquivo), JPEG com `Cache-Control: private, no-store` e `nosniff`. |
| `App\Services\SigningService` | `finish($r, $code)`: campos obrigatórios (envelopes antigos), `authenticate()` e gera `signature_hash` (ID da assinatura na trilha) para quem assina sem desenho. `authenticate()`: `signature` exige `signature_path` com `signature_type = draw`; `link` não pede nada além do acesso; `email`/`sms`/`whatsapp` conferem o código em `tokenCodes($r)->verify('signing', …)` (falha → `*_code_failed` + erro em `code`; acerto → `signature_token_verified`); `document` exige frente e verso aceitos. `adopt()` recusa estilo/imagem quando a forma é `signature`. `sendToken()` (`assertCanAct`, só quando uma das formas pede o código) usa `EmailCodes`/`SmsCodes`/`WhatsAppCodes` com a finalidade `signing` (a mesma do código antigo para abrir). `authState($r, $token)`: o que a tela recebe (método, rótulo; em `token`, o código: canal, `via` (por onde o código saiu de verdade: `sms` quando a reserva do WhatsApp por QR Code entra no lugar, 22/12/2026), celular mascarado, `sent`, `resend_in`, `ttl`; documento: `available` (sempre verdadeiro; a tela ainda confere o campo), `types`, lados já aceitos e `handoff_url` = `ShortLink::signing($token)`). |
| `App\Http\Controllers\SigningController` | `show` manda `auth` só com `state = sign` e documento liberado (código de acesso/código antigo pelo celular). `finish` valida `code` (`nullable|string|max:12`). `tokenSend` (`POST /assinar/{token}/token/enviar`, `signing.token.send`): 404 quando nenhuma forma pede o código, `RuntimeException` → 422 com a mensagem. `identityCapture` (`POST /assinar/{token}/documento-pessoal`, `signing.identity.store`, `throttle:signing-proof` além do `throttle:signing`): 404 se a forma não é `document`; valida `side`, `document_type`, `image` (`image/jpeg|png`, até 8 MB e até `IDENTITY_MAX_SIDE` = 4000 px por lado, medidas lidas do cabeçalho pela regra `dimensions` antes de o GD abrir a imagem) e `meta` (JSON até 6000); `assertCanAct`; sem o aceite do termo (`consent_at`), 422 em `consent` ("Aceite o termo de uso de assinatura eletrônica antes de fotografar o documento."). `qrCode` (`GET /assinar/{token}/qrcode`, `signing.qrcode`): SVG do link curto pessoal (`TCPDF2DBarcode`, `QRCODE,M`), só com a forma `document`, `state = sign` e documento liberado. |
| `App\Services\Identity\IdDocumentService` | `capture()` (abaixo), `looksLikeDocument()`, `read()` (decifra), `forget()` (apaga os registros na hora e os arquivos só depois do commit de quem chamou, por `DB::afterCommit`: numa correção desfeita, o registro volta com a foto). Constantes: `MAX_ATTEMPTS` = 30 tentativas por signatário e hora (`RateLimiter` `identity-capture:{id}`, aceitas ou recusadas), `MAX_WIDTH` = 1600, `OCR_WIDTH` = 1800 (este, só na selfie); da conferência mínima, `LIGHT_MIN` = 48, `BLUR_MAX` = 0,48, `BLUR_MAX_RELAXED` = 0,56 e a forma tolerante (`hasDocument`) depois de `STRIKES` = 2 recusas pelo mesmo motivo do lado (contagens `identity-blur:{id}:{lado}` e `identity-shape:{id}:{lado}` no cache, 1 hora, zeradas quando a foto do lado é aceita), `FILL_COVERAGE` = 8 e `FILL_DENSITY` = 0,04. |
| `App\Services\Identity\ImageAnalyzer` | Na selfie e, desde 02/12/2026, na conferência mínima do documento. GD puro, sobre a imagem reduzida a 360 px: luminosidade, `light` (o ponto claro da foto, percentil 97), contraste, nitidez (variância do laplaciano), reflexo (fração ≥ 250), densidade de bordas, lados retos do cartão junto às margens (`sides`; com `$tolerant`, o critério do navegador, usado no documento, em duas faixas: 24% da foto e, para o texto de dentro não esconder a borda, 15,5%), `faintSides()` (as bordas fracas do documento gasto ou da cor da mesa) e `coverage` (partes de 12, numa grade 4 × 3, com bordas fortes em ao menos 1% dos pixels). `blur()`: desfoque de 0 a 1 pela métrica de Crété-Roffet et al. (2007), a mesma do `skimage.measure.blur_effect`, na área interna do recorte reduzido a 480 px (`BLUR_WIDTH`, sem ampliar), com a média de 11 px (`BLUR_FILTER`). Mesmo critério do navegador (`edge`, `blurEffect`). |
| `App\Services\Identity\TesseractOcr` | Só na selfie, como extra, desde 16/11/2026. `available()`: `tesseract --list-langs` com `por` (cache `identity.tesseract.available`, 10 min). `read()`: `-l por --oem 1 --psm 11` (texto esparso), `OMP_THREAD_LIMIT=1`, timeout 40 s; falha = texto vazio. Binário em `config('services.tesseract.binary')` (padrão `tesseract`; sem entrada em `config/services.php`). |
| `App\Services\Identity\IdDocumentClassifier` | Só na selfie desde 16/11/2026 (o lado calculado não é mais usado). `classify($text)`: marcadores oficiais normalizados (`MARKERS`: texto, peso, lado, tipo; ex.: "REPUBLICA FEDERATIVA DO BRASIL", "CARTEIRA NACIONAL DE HABILITACAO", "REGISTRO GERAL", "CARTEIRA DE IDENTIDADE", "DETRAN", "ORDEM DOS ADVOGADOS DO BRASIL"), com tolerância a erro de leitura nos longos (Levenshtein ≤ 1/7), MRZ (`td1` "IBRA" = verso da CIN, `td3` passaporte, genérica), datas e CPF. Documento = MRZ ou marcadores fortes suficientes (`strong ≥ 3` e `score ≥ 5`, ou `strong ≥ 2` e `score ≥ 6`); lado quando um supera o outro por 2; tipo pela soma dos pesos. Não guarda nem devolve o texto, só os marcadores. |
| `App\Services\Pdf\PdfService` | `renderFinal($envelope, $completedAt, $icp)`: os documentos (com o carimbo do envelope no pé de cada página, uma linha só com o link da verificação, `stamp()`, quando `envelope_id_stamping`, e os campos de envelopes antigos) e, no fim, as páginas da trilha (`trail()`, DomPDF importado página a página pelo FPDI). `certificate()`: o comprovante de conclusão (mesmo template, modo `certificate`). `layout()`: DomPDF A4 com a fonte da trilha em subconjunto (`resources/fonts`, cache em `storage/fonts`) e "Página X de Y da trilha" / "do comprovante" no rodapé. `CompletionService` usa o mesmo `$completedAt` no último item do log e em `envelopes.completed_at` e, com o selo ICP-Brasil ativo, assina o documento com o certificado da operadora antes do SHA-256 (`SealService::sealDocument`; ver `docs/integracoes/selo-icp-brasil.md`). |
| `App\Support\Trail` | Dados da trilha: datas "19 out 2026, 16:03:07" e "19 out 2026 às 16:11:35" no fuso do remetente, `zone()` ("GMT -03:00 Brasília"), `version()` (arquivo `VERSION`), `participants()` (`signer`, `in_person_signer`, `viewer` com `signed`/`completed`, por ordem e data), `contact()` (e-mail ou celular mascarado), `describe()` (linha do **Log**: criação e conclusão com o número do envelope, convite com a forma de envio e de autenticação, IP nas ações do participante pelo link, nome amigável dos downloads, celulares sempre mascarados) e `photo()` (foto do documento decifrada e reduzida a 900 px, JPEG 82, para os anexos). |
| `resources/views/pdf/certificate.blade.php` | Um template, dois modos, minimalista em Arial desde 02/12/2026, tudo em sequência sem quebra de página forçada e com todo endereço como link. `trail` (fim do documento assinado): cabeçalho com o logo e "Trilha de assinaturas · data · GMT −03:00 (Brasília)", rodapé com o envelope, o link da verificação e "Página X de Y da trilha"; o documento, "Concluído em … · N de N assinaturas", Envelope/Remetente/Criado em/Páginas ("N do documento + Y desta trilha")/SHA-256 original com QR Code para a verificação; **Assinaturas** (nome · papel do modelo · contato, Assinou como **Papel** em · IP · navegador, ou só Assinou em quando não há papel (23/12/2026), Autenticação = `authEvidence()`, CPF/CNPJ, rubrica, documentos e, à direita, a assinatura desenhada quando houver, "Assinado eletronicamente"/"Visualização registrada" e o ID = `signature_hash`); **Histórico** (`Trail::describe` sem o IP, nomes em negrito, IP em coluna própria pela mesma regra); **Validade jurídica** ("Documento assinado eletronicamente com validade jurídica." ou, com o certificado ICP-Brasil da operadora, titular, AC e como verificar; a marca ICP-Brasil só com a opção ligada no Superadmin; textos jurídicos com links para as leis); **Anexos de autenticação** (fotos do documento, selfie e assinatura desenhada, com o SHA-256 abreviado). `certificate` (comprovante, no ZIP): o mesmo, mais o estado, o SHA-256 do documento assinado com QR para o link curto, o "Método" de cada participante e as **Provas de integridade** (contrato final, FreeTSA, selo ICP-Brasil); o selo é aplicado depois por `SealService`. |
| `App\Services\Proofs\ProofPackage` | Downloads: `signed()` (com `hasTrail()`, o próprio contrato final; nos envelopes anteriores sem prova emitida, contrato final + comprovante num PDF), `original()` (os PDFs enviados, juntos), `zip()` (documento assinado, original, comprovante — selado quando emitido —, `.tsr` com os certificados públicos da autoridade do carimbo e `LEIA-ME.txt`), `file()` (`final`, `certificate`, `timestamp`). Tela e signatário oferecem só **Documento assinado**, **Documento original** e **Trilha completa (.zip)**; a API aceita também `final`, `certificate` e `timestamp`. |

## Pontos de entrada (frontend)

| Onde | O quê |
|---|---|
| `resources/js/Pages/Envelopes/Prepare.vue` | Por destinatário que assina: **Forma de autenticação** em lista com ícones, à direita do cartão (`Components/AuthMethodList.vue`, 28/11/2026): **Autenticação padrão** (link, assinatura, códigos por e-mail, SMS e WhatsApp) e **Autenticação avançada** (documento pessoal e selfie), em caixas de seleção: várias formas por pessoa (28/11/2026), com o link pessoal só sozinho e um código por pessoa (`toggleAuth`, as mesmas regras de `Recipient::normalizeAuth`); quem entra agora começa com o **Link pessoal**; a forma indisponível não aparece (08/12/2026, `authVisible`: desligada na plataforma ou na conta, sem cota, ou o código por e-mail com o envio pelo celular), e ficam só a que falta no plano (desativada, "(no plano Team)") e a já escolhida ("(indisponível)", para dar para desmarcar), com o motivo na dica do ícone de informação (`authTooltip`), sem texto de resumo embaixo. Código pelo celular com forma de envio e-mail mostra o celular ao lado ("Celular que recebe o código por SMS" ou "pelo WhatsApp"); com WhatsApp/SMS usa o mesmo número. Sem forma gravada (rascunho/modelo antigo) sugere o código equivalente a `whatsapp_auth`/`sms_auth`, senão `signature`; o salvamento sempre manda `whatsapp_auth`/`sms_auth` = `false`. Botão do topo: "Enviar para assinatura" / "Enviar correções" / "Salvar modelo" (abaixo de 640 px, "Enviar"/"Salvar"). |
| `resources/js/Pages/Signing/Show.vue` | Termo com o parágrafo da forma; botão **Assinar** no topo e na barra "Pronto para assinar?" (dica por forma); `viewer` e envelopes antigos seguem com **Concluir** e, havendo campos, `Iniciar`/`Próximo`. Na tela: `SignatureAdopt` com `modes=['draw']` e conclui em seguida. Código: janela com o código por e-mail, SMS ou WhatsApp, envio automático ao abrir, "Reenviar código" após o `resend_in`, **Confirmar e assinar**. Documento: `IdDocumentCapture`; com a frente e o verso já aceitos (noutra visita, no celular ou com a janela fechada antes de concluir), **Assinar** abre a janela em "Documento reconhecido", com a rubrica junto quando pedida, e é ali que a pessoa conclui (22/12/2026). O desenho de outra visita segue a mesma regra: aparece no quadro, para usar ou **Desenhar de novo**. |
| `resources/js/Components/Signing/IdDocumentCapture.vue` | Etapas `intro` (tipo do documento, dicas, **Abrir a câmera**, **Continuar no celular** fora do celular), `camera`, `checking`, `turn` ("Frente reconhecida"), `done` (miniaturas, **Fotografar de novo**, **Concluir assinatura**), `error` (textos de ajuda por erro da câmera), a foto recusada pelo servidor (mensagem em vermelho, **Tentar de novo** e, no computador, **Continuar no celular**, desde 02/12/2026) e `handoff` (QR Code + link; `router.reload({ only: ['auth', 'state', 'envelope'] })` a cada 4 s: com a assinatura concluída no celular, o computador já mostra os downloads e o documento; com só a frente tirada no celular, a câmera do computador continua pelo verso). Câmera parada ao esconder a aba e reaberta pelo **Tentar de novo** e pelo verso (`retry()`), inclusive quando a aba ficou escondida durante "Verificando o documento…"; uma abertura de câmera por vez (`start()`); Esc fecha. Ao fechar, `Signing/Show.vue` recarrega `auth`, `state` e `envelope`. |
| `resources/js/lib/idCapture.ts` | Câmera, análise ao vivo (do recorte que seria enviado, com as contas do servidor: `measureShot` e `blurEffect`), rajada e recorte (abaixo). |
| `resources/js/Pages/Envelopes/Show.vue` | Forma de autenticação de cada destinatário e **Ver documento pessoal** (janela com frente e verso, tipo, data e SHA-256; imagens pela rota `envelopes.identity`). O botão só aparece quando o servidor manda `identity_documents`: remetente ou administrador, fora do "acessar como". |
| `resources/js/Components/SignatureAdopt.vue` | Prop `modes`: só `draw` (assinatura na tela) esconde iniciais e abas e mostra o nome do destinatário só como texto, porque é ele que sai no documento (23/12/2026). |

## Captura do documento (navegador)

**Dicas e recusa** (23/12/2026): as dicas pedem a lente limpa e o documento sobre uma superfície escura e, com **Outro documento
oficial com foto** escolhido, dizem o que é a frente e o verso de um passaporte (a página com a foto; a capa ou outra página),
o que a tela repete ao pedir o verso. Na terceira recusa seguida do mesmo lado, a tela sugere o fundo escuro e mostra com quem
falar (`CaptureStuck.vue`, `auth-selfie.md` › Ninguém preso na câmera).

Padrão do DocuSign ID Verification, em `resources/js/lib/idCapture.ts`:

- **Só câmera ao vivo**: `getUserMedia` (vídeo 2560×1440 ideal, 30 fps); não há `<input type="file">`, então não há
  galeria nem aplicativo de câmera. Exige contexto seguro (https); erros viram `CameraError` (`insecure`,
  `unsupported`, `denied`, `notfound`, `busy`, `failed`) com texto de ajuda na tela.
- **Lente principal traseira**: primeiro `facingMode: { ideal: 'environment' }`; como o `facingMode` não escolhe entre
  as lentes traseiras (o navegador pode abrir a ultra-angular ou a tele), com a permissão dada os rótulos são lidos e a
  principal é escolhida pelo nome (traseira, sem lente secundária, no Android a de menor índice "camera2 0"). Foco
  contínuo (`focusMode: continuous`) quando a câmera permite; lanterna (`torch`) e **Trocar de câmera** quando há.
- **Moldura ID-1** (85,60 × 53,98 mm), até 90% da largura (máx. 640 px) e 42% da altura; fora dela, escurecido.
- **Análise ao vivo** a cada ~120 ms numa versão de 320 px da moldura com 15% de folga: densidade de bordas (há
  documento?), lados retos junto às linhas (≥ 2 de 4, ou o documento preenchendo a moldura com conteúdo: o verso claro
  da CNH/CIN sobre mesa clara quase não mostra borda), conteúdo espalhado (`coverage`, partes de 12), documento longe
  (bordas bem para dentro), reflexo e movimento (grade 32×20); e o próprio recorte que seria enviado, com as contas do
  servidor (`FrameAnalyzer.shot`: luz, forma e desfoque; cerca de 5 ms a mais por quadro). **Verde na página é aceito no
  servidor** (23/12/2026): o que se vê em volta da moldura não vai na foto, então a forma precisa aparecer também no
  recorte. Limites tolerantes de propósito (`LIVE`), para quem tem pouca prática com a câmera, e um pouco mais exigentes
  que os do servidor (desfoque até 0,45 contra 0,48; luz a partir de 52 contra 48; conteúdo em 9 partes contra 8; bordas
  um pouco mais fortes, `SHOT_PEAK`). Mensagens na ordem do que mais atrapalha (`guidance`). A moldura fica verde com o
  quadro bom ("Documento detectado: toque em Tirar a foto"), mas **não há captura automática**: a foto só sai quando a
  pessoa toca em **Tirar a foto** (`meta.auto` sempre `false`). O botão fica liberado com o quadro bom ou depois de 3 s.
- **Rajada** (02/12/2026, como a captura de vários quadros dos fornecedores de verificação de identidade): ao toque,
  `captureSharpest` recorta 4 quadros, um a cada 90 ms, e envia o menos borrado pela mesma medida do servidor (o toque
  costuma tremer o celular justo no primeiro quadro). O desfoque do quadro enviado vai em `meta.metrics.shot_blur`.
- **Recorte**: a moldura + 5% de folga (`cropFor`), em JPEG (qualidade 0,92) de até 1600 px de largura, enviado com
  `meta` (câmera, `facing`, resolução, medidas, tentativa, celular/computador) só para registro: o servidor refaz tudo.
- **Sempre há um próximo passo** (23/12/2026). Na foto recusada, os botões ficam por cima dos controles da câmera e
  inteiros também com o celular deitado. Com a câmera negada ou sem suporte no celular (o navegador de dentro de outro
  aplicativo), `CameraErrorPanel.vue` mostra o link com **Copiar link** para abrir no Safari ou no Chrome e, com a permissão
  negada, **Recarregar a página**, que faz o navegador perguntar de novo. No Continuar no celular (`CaptureHandoff.vue`), a
  consulta que falha por limite de pedidos, servidor ou internet não tira o QR Code da tela: a próxima tenta de novo.

## Verificação no servidor (`IdDocumentService::capture`)

0. Antes do serviço (`SigningController::identityCapture`): forma `document`, arquivo JPEG/PNG de até 8 MB e até
   4000 px por lado (pelo cabeçalho, sem decodificar), destinatário na vez de assinar e termo aceito. Pelo WhatsApp, a foto
   passa pelo limite geral do `App\Support\Raster` (50 megapixels).
1. Limite de 30 tentativas por signatário e hora (recusa sem log, contra abuso). Antes dele, o da rota
   (`throttle:signing-proof`, 23/12/2026, também do CPF e dos documentos pedidos): 30 por minuto por link, para quem assina
   ao lado pela mesma internet não contar, e 300 por minuto para a rede toda.
2. Lê a imagem com GD (só o arquivo que não abre como imagem volta, com "Não conseguimos ler a foto. Tente de novo.")
   e reduz a 1600 px de largura.
3. **Conferência mínima** (02/12/2026), nesta ordem, com a mensagem e o motivo (`reason`) da recusa:
   - **escura**: o ponto claro da área interna (percentil 97 da luz) abaixo de 48 (`dark`): "A foto ficou escura. Procure
     um lugar mais iluminado e tente de novo.". Não é a média da foto: a capa do passaporte e a carteira preta são escuras
     com qualquer luz (23/12/2026);
   - **sem a forma de um documento** (`hasDocument`): nem 2 bordas retas do cartão junto às margens do recorte (critério
     tolerante do navegador), nem conteúdo forte em 8 das 12 partes da moldura com 4% de bordas fortes (documento maior
     que a moldura) (`no_document`): "Não encontramos um documento na foto. Encaixe o documento inteiro na moldura e tente
     de novo.". Depois de 2 recusas por isso do mesmo lado na mesma hora, valem também o cartão no meio da moldura, com ao
     menos 3 lados e algo escrito dentro (`hasCard`: o documento longe), duas bordas fracas (`faintSides`: o gasto ou da
     cor da mesa) e, num recorte em pé, os dois lados compridos (`standing`: o RG ou o passaporte aberto na mesa clara). Parede, mesa lisa, tecido liso, mancha de luz e foto preta continuam voltando;
   - **borrada**: desfoque acima de 0,48, ou de 0,56 depois de 2 recusas por desfoque do mesmo lado na mesma hora
     (`blur`): "A foto ficou tremida ou fora de foco. Segure firme, espere a imagem ficar nítida e tente de novo.".

   Nada de OCR, lado, tipo, tamanho, proporção, reflexo ou foto igual à do outro lado. As medidas da foto aceita ficam
   em `analysis.quality`; o limite de desfoque usado, em `quality.blur_max`. ~250 ms por foto no servidor de produção.

   A foto da câmera do **WhatsApp** (assinatura pelo WhatsApp) vem inteira, sem a moldura da página: vale também o cartão
   no meio dela desde a primeira (`hasCard`), e o giro gravado nos metadados é aplicado antes de guardar (`upright`), para
   a foto não sair deitada na trilha.
4. Guarda: reencoda em JPEG 90 no servidor (**sem EXIF**/localização), calcula o SHA-256, grava cifrado com
   `Crypt::encryptString` (`APP_KEY`) em `envelopes/{conta}/{envelope}/identity/{destinatário}-{lado}-{aleatório}.jpg.enc`,
   substitui a foto anterior do mesmo lado numa transação (apaga o arquivo antigo depois) e registra
   `identity_document_captured` ("Frente do documento pessoal de … fotografada pela câmera do navegador (tipo informado:
   CNH)") com o SHA-256. Tudo com o envelope travado e só se ainda for a vez da pessoa (`SigningService::whileSigning`,
   23/12/2026): conferir a foto leva alguns segundos e, nesse meio-tempo, ela pode ter assinado em outro aparelho, ou o
   remetente anulado ou corrigido. Aí a foto nova não entra (422 em `envelope`), e a que foi assinada fica como estava.
5. Foto recusada (que não abre ou que não passa na conferência): nada é guardado e a **trilha do envelope não muda**;
   o log do app registra (nível `warning`) "Documento pessoal recusado na assinatura." com `recipient`, `side`,
   `reason` e as medidas (`light`, `sides`, `coverage`, `density`, `blur`, `blur_max` e as demais), sem imagem:
   é por essas linhas que os limites se ajustam com fotos reais.

## Conferência mínima da foto (02/12/2026)

Pedido do dono: "não endurecer" com RG, CPF e CNH (sem ler nome nem foto), mas não aceitar qualquer imagem: nítida o
mínimo e com, ao menos, o formato de um documento, sem travar quem tenta fotografar o documento de verdade.

**Pesquisa.** A variância do laplaciano (a medida de foco usada até 16/11/2026) depende do conteúdo: o verso claro da
CNH, nítido, tem bem menos detalhe que a frente, e o limite certo muda de documento para documento (a referência
clássica, PyImageSearch, recomenda calibrar por domínio). A métrica de Crété-Roffet et al. ("The blur effect:
perception and estimation with a new no-reference perceptual blur metric", SPIE 2007; `skimage.measure.blur_effect`)
compara a foto com uma cópia borrada de novo e, por ser uma razão, não depende de quanto texto há. Para a forma do
documento, a detecção livre do quadrilátero (Canny e contornos do OpenCV.js, jscanify, Dynamsoft) pesa megabytes no
navegador e falha no cartão claro sobre mesa clara; com a moldura guiando o enquadramento basta procurar as bordas
retas junto às linhas dela, como a análise ao vivo já fazia. Dos fornecedores de verificação de identidade (Onfido,
Microblink, Regula) veio a captura de vários quadros: escolher o mais nítido de uma rajada reduz as recusas por
desfoque sem afrouxar o limite. Nada disso é IA: só contas sobre os pixels, no navegador e no servidor.

**Calibração.** Com documentos fictícios brasileiros do conjunto público BID (Soares, Neves Junior e Bezerra, SIBGRAPI
2020: CNH e RG, frente e verso) montados como o recorte da câmera (fundos escuro, claro, madeira e azul, luz, ruído,
inclinação, longe e perto) e borrados de propósito: nítidos ficam entre 0,19 e 0,34; o texto ainda se lê até perto de
0,48 (σ ≈ 3,5 px num recorte de 1400 px); a partir de σ ≈ 5 px o texto pequeno some (0,45 a 0,63) e em σ ≈ 7 px nada se
lê (0,59 a 0,72). Casos difíceis aceitos: documento claro sobre papel claro, RG desbotado (quase sem bordas fortes),
sombra forte, pouca luz com ruído, inclinado 6°, ocupando 62% da moldura e maior que ela. Recusados: tela preta, quarto
escuro, parede lisa ou com batente, teto com lâmpada, dedo na lente, rosto, carpete e manchas. Aceitos de propósito
(objeto retangular, decisão do dono): cartão em branco, janela, teclado e piso.

**Conferência nas fotos reais** (02/12/2026, autorizada pelo dono, antes de publicar): a conferência nova rodou, só
leitura, sobre as 38 fotos de frente e verso aceitas desde 16/11/2026, decifradas só na memória do container do app e
sem gravar, exibir ou copiar nenhuma imagem (saíram só as medidas). As 34 de documento passam: desfoque de 0,16 a 0,41
(limite 0,48), 28 pelas bordas do cartão e 6, com o documento perto demais, pelo conteúdo espalhado (10 a 12 partes,
com 0,10 a 0,39 de bordas fortes). Uma delas ficou exatamente no mínimo de então (10 partes), que por isso baixou para
8 sem mudar nenhum veredito dos negativos sintéticos. As 4 que não eram documento voltam: 2 escuras (luminosidade 4 e
31, lente tapada) e 2 sem a forma de um documento (imagens lisas, sem nenhuma borda).

**Revisão dos limites** (23/12/2026), com 1.057 cenas desenhadas de documentos fictícios (RG, CNH e passaporte, fechados e
abertos, sobre 11 fundos, com luz, giro, distância, dedos e desfoque) e 315 fotos do que não é documento (parede, mesa,
tecido, granito, mão, rosto, foto preta):

| | Antes | Depois |
|---|---|---|
| Documento aceito na 1ª foto | 860 de 1.057 | 876 de 1.057 |
| Documento aceito até a 3ª foto | 881 de 1.057 | 962 de 1.057 |
| Moldura verde e foto recusada | 26 de 758 | 0 de 737 |
| Documento escuro com boa ou pouca luz (capa de passaporte, carteira preta) | 7 de 32 | 29 de 32 |
| Foto inteira da câmera do WhatsApp | 281 de 336 | 329 de 336 |
| O que não é documento e passa pelo conteúdo espalhado (limitação conhecida), na 1ª foto | 23 de 315 | os mesmos 23 |
| O mesmo, na 3ª foto | 28 de 315 | os mesmos 28 |

## Infraestrutura

- `docker/php/Dockerfile` instala `tesseract-ocr` e `tesseract-ocr-por` (OCR local: as fotos não saem do servidor),
  hoje usados só como extra na selfie com documento. O documento pessoal não depende deles desde 16/11/2026: sem os
  pacotes, ele continua disponível em Preparar e na assinatura.
- Código por SMS ou pelo WhatsApp: depende da ação **Código do signatário** (`signing_code`) pronta em Superadmin › SMS / WhatsApp (ver
  `docs/integracoes/sms.md` e `docs/integracoes/whatsapp.md`) e da cota `max_sms_month`/`max_whatsapp_month`; depois do
  envio, o código sai com `force` mesmo sem cota.

## Regras importantes

- **Privacidade das fotos** (desde 11/11/2026, como na referência da Clicksign): as fotos aceitas vão na página
  **Anexos de autenticação** da trilha, portanto no documento assinado (e no comprovante, no ZIP e nos downloads `signed`/`final`/
  `package` da API): **todas as partes que recebem o documento assinado as veem**. O termo da tela de assinatura e a
  introdução da câmera avisam isso ("As fotos ficam guardadas com segurança e são anexadas à trilha de assinaturas do
  documento assinado, que as partes recebem."). Os arquivos continuam cifrados no armazenamento; as imagens originais só
  saem pela rota `envelopes.identity` (remetente ou administrador da conta, que veem `identity_documents`), e **cada
  leitura** vira `identity_document_viewed` no histórico. Webhooks não levam fotos. O signatário vê as miniaturas da
  própria sessão (URLs locais do navegador).
- **Não é verificação de identidade nem do documento**: desde 02/12/2026 o servidor só confere o mínimo (luz, forma
  de documento e nitidez), sem ler o documento (desde 16/11/2026); não compara rosto, não lê nem valida dados e não
  confirma que quem assinou é o titular. Quem confere as fotos é o remetente, nos detalhes do envelope e nos Anexos da
  trilha.
- Fotos valem só para a pessoa e a forma em que foram tiradas: correção que reinicia o destinatário, troca a forma ou
  retira a pessoa do envelope apaga as fotos (`forget`; os arquivos saem depois do commit). As de **quem não assinou** saem 30 dias
  depois da recusa, da anulação ou do vencimento (`identity:prune`, 23/12/2026); as de quem assinou, nunca.
- As fotos só são aceitas depois do aceite do termo (que avisa que elas vão para a trilha) e nunca são vistas no
  "acessar como" do Superadmin: a rota responde 403 e a tela do envelope não as lista, porque cada visualização entra
  na trilha em nome de quem está logado.
- Assinatura na tela é só desenho (`adopt` recusa `style`/`upload`), também no backend; a conclusão exige `signature_type =
  draw`.
- Código da assinatura: finalidade `signing` de `VerificationCodes` (HMAC, 10 min, 5 tentativas, reenvio a cada 60 s, 5 por hora);
  envio automático ao abrir a janela; ele não fecha o documento nem os downloads (diferente do código antigo para
  abrir, que continua valendo para `whatsapp_auth`/`sms_auth` de envelopes antigos e da API).
- Envelopes com campos (antigos ou criados pela API sem `auth_method`) continuam com os campos aplicados nas páginas e,
  concluídos a partir de agora, também recebem a trilha de assinaturas (com a imagem adotada nos campos). Os concluídos
  antes da trilha têm só as assinaturas nos campos; o download **Documento assinado** deles junta o contrato final e o
  comprovante (ou entrega só o contrato final quando há carimbo ou selo emitidos).
- API (`/api/v1`): `recipients[i][auth_method]` (`link|signature|email|sms|whatsapp|document|selfie|whatsapp_sign`) dispensa campos; sem ela, cada
  signatário precisa de um campo `signature` (contrato em `docs/openapi.yaml`). A resposta traz `auth_method` e
  `auth_label`.

## Limitações conhecidas

- Sem comparação facial nem validação dos dados do documento (decisão de produto).
- Conferência mínima (decisão de 02/12/2026): outro objeto retangular com conteúdo (cartão, janela, teclado) passa, e
  o mesmo lado duas vezes ou o verso no lugar da frente também. O documento claro na mesa clara às vezes só entra na
  terceira tentativa. Um documento só com texto fino sobre fundo liso, muito borrado, pode passar: quando o texto some, a
  medida de desfoque lê o ruído da foto como detalhe (erra para o lado tolerante). A tela continua dizendo "Frente reconhecida" e
  "Documento reconhecido".
- Fotos aceitas de quem recusou e de envelopes anulados ou expirados continuam guardadas (o remetente e os
  administradores as veem). Apagá-las quando o processo termina sem assinatura é decisão de produto e jurídica
  (`docs/pendencias.md`).

## Testes

- `tests/Feature/TaxIdAndSelfieTest.php`: CPF e CNPJ (inclusive o alfanumérico), opção só para quem assina e copiada
  nos modelos sem o número, termo antes do número, erros de dígito e de tamanho, registro mascarado uma vez só, trilha
  com o número completo, verificação pública sem ele, opção desligada e destinatários antigos sem a pergunta, correção
  que reinicia a pessoa ou desmarca a opção, API (padrão desligado); e a selfie com documento
  (`docs/modulos/auth-selfie.md`).
- `tests/Feature/AuthMethodTest.php`: envio direto pela tela Preparar sem campos (forma só para quem assina), tela de
  campos antiga e botão do modelo, erros de envio (código sem celular, formas indisponíveis), API com e sem
  `auth_method`, assinatura na tela só desenho e trilha anexada ao documento (todos os participantes, várias páginas), código por
  SMS e por e-mail na assinatura (e-mail exige a forma de envio e-mail), link pessoal, documento pessoal (frente e verso aceitos sem OCR e cifrados; tela preta, parede lisa e documento
  borrado recusados sem guardar nada nem mudar a trilha, com o verso como frente e a mesma foto nos dois lados aceitos;
  limite de desfoque que afrouxa depois de 2 recusas do mesmo lado, com a conta de cada lado; documento maior que a
  moldura aceito pelo conteúdo espalhado e o mesmo conteúdo só no meio recusado; disponível sem o Tesseract; fotos descartadas ao trocar a forma na correção e, com os arquivos, ao retirar a pessoa do envelope;
  arquivos preservados quando a transação que as descartou é desfeita; aceite do termo exigido e imagem de resolução
  enorme recusada pelo cabeçalho; fotos fora do "acessar como"; funcionalidade desligada para a conta, com o motivo sem
  falar em plano e o envio barrado; captura e QR Code só para quem assina por documento e ainda não assinou; foto
  servida só pelo próprio envelope; limite de tentativas por signatário), downloads (documento assinado, original e trilha
  completa; envelopes anteriores à trilha), classificador e analisador de imagem (bordas, conteúdo e desfoque crescente
  com o borrado, sem depender da quantidade de detalhe). O documento fictício dos testes (`documentPhoto`) tem fundo de
  segurança, quadros, foto e texto fino; o borrado é feito na foto reduzida a 1/4 (no tamanho inteiro, o GD levaria
  segundos). OCR (`Process::fake`) e SMS simulados.
- `tests/Feature/CameraCaptureTest.php` (23/12/2026), com fotos desenhadas em `tests/Fixtures/camera`: o que a moldura verde
  aceita o servidor aceita, documento gasto depois de 2 recusas por lado, o que não é documento sempre recusado, documento
  escuro com boa luz, a mesma luz para todos os tons de pele, foto inteira do WhatsApp e em pé, prova que não muda depois de
  assinar, limites por link e o que a trilha diz da câmera e do tipo.
- `tests/Browser/camera.spec.ts` (23/12/2026), num Chrome com a câmera trocada por essas fotos: os botões da recusa em vários
  tamanhos de tela, moldura verde aceita, câmera bloqueada no celular e o Continuar no celular passando por uma falha.
- `tests/Feature/S3StorageTest.php`: foto da trilha com o armazenamento fora do ar ou com arquivo que não decifra e
  visualização registrada só depois da leitura.

## Integridade

### Revisão de 28/11/2026 01:32: íntegro

**Escopo.** O módulo inteiro, de novo: disponibilidade e conferência do envio (`EnvelopeService::authOptions`/
`sendErrors`, `FeatureManager`), correção e retirada (`syncRecipients`, `IdDocumentService::forget`), captura e QR Code
(`SigningController::identityCapture`/`qrCode`, rotas `signing.identity.store`/`signing.qrcode`,
`IdDocumentService::capture`/`store`), conclusão (`SigningService::authenticate`/`authState`), trilha e anexos
(`certificate.blade.php`, `Trail::photo`, `Recipient::authEvidence`), visualização pelo remetente
(`EnvelopeController::show`/`identityDocument`), telas (`Signing/Show.vue`, `IdDocumentCapture.vue`,
`CaptureHandoff.vue`, `Envelopes/Show.vue`, `Prepare.vue`) e `docs/pendencias.md`. Tela,
moldura e mensagens da câmera ficaram como estão (decisão de 16/11/2026).

**Achados e correções.**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | baixa | Com `auth_document` desligada, Preparar e a conferência do envio diziam "não está incluída no seu plano.". Só que ela é funcionalidade de base (`FeatureManager::BASE`): o plano nunca a desliga, só o Superadmin (padrão global, conta ou usuário). A mensagem levava o cliente a trocar de plano sem que isso resolvesse. O mesmo texto, na mesma função, valia para a selfie (`auth_selfie`, também de base). | Motivo "não está liberada para a sua conta." nas duas formas, como no "Entrar com o Google" (`GoogleLogin`). Também atualizei `docs/modulos/auth-selfie.md` e o teste da selfie. Teste novo: `test_document_is_unavailable_when_switched_off_for_the_account_without_blaming_the_plan`. |
| 2 | baixa | Documentação desatualizada: este arquivo dizia que a funcionalidade "liga/desliga por plano". `docs/pendencias.md` ainda listava como pendente a rubrica confirmada sem aparecer, que o `finish()` de `Signing/Show.vue` já resolve (abre `IdDocumentCapture` em "Documento reconhecido" quando `initialsPending`). E dizia que a captura do documento roda o OCR, que hoje só a selfie roda. | Textos corrigidos aqui e em `docs/pendencias.md`. O item da rubrica saiu da lista e o comportamento ficou descrito no frontend acima. |
| 3 | baixa | Pontos críticos sem teste: captura e QR Code depois da assinatura e para quem assina de outra forma, foto pedida pela URL de outro envelope do mesmo remetente e limite de tentativas do documento (só a selfie tinha esse teste). O código já estava correto. | Testes novos: `test_identity_capture_and_qr_code_only_while_the_document_signer_can_still_sign`, `test_identity_photo_is_served_only_through_its_own_envelope` e `test_document_attempts_are_limited_per_signer`. |

**Conferido sem problema.** Isolamento entre contas: o envelope é resolvido pelo tenant antes do binding, a foto precisa
ser do mesmo envelope e `TenantIsolationTest` cobre `envelopes.identity`. Autorização: só o remetente ou um administrador
vê as fotos, nunca no "acessar como", e a visualização só entra na trilha depois de ler o arquivo. A captura só vale
para a forma `document`, com o termo aceito e `assertCanAct`. O arquivo é validado pelo tipo, pelo tamanho e pelas
medidas do cabeçalho, reencodado sem EXIF, cifrado e substituído com trava, sem arquivo órfão. As fotos são descartadas
na correção e na retirada, depois do commit. Webhooks, a API e o app do iPhone não levam as fotos. A tela não muda
desde a decisão de 16/11/2026, inclusive no "Continuar no celular" e na câmera reaberta.

**Fica para decisão** (sem mudança, em `docs/pendencias.md`): retenção das fotos de quem recusou e de envelopes anulados
ou expirados; limpeza dos arquivos órfãos anteriores a 12/11/2026; nova captura `assinatura-documento-pessoal`.

**Verificações executadas.** `php artisan test` (848 testes: 847 passaram e 1 ignorado), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`,
`npx eslint resources/js` e o build de produção (`vite build`), pelo painel da revisão. `AuthMethodTest` tem 26 testes
(4 novos) e `TaxIdAndSelfieTest` tem 13: todos passaram.

**Status: íntegro.**

### Revisão de 12/11/2026 10:00: íntegro

**Escopo.** Autenticação por documento pessoal (`auth_document`) de ponta a ponta: disponibilidade e erros de envio em
Preparar (`EnvelopeService::authOptions`/`sendErrors`, `FeatureManager`), correção e cópia (`syncRecipients`,
`duplicateInTransaction`), captura na assinatura (`SigningController::identityCapture`/`qrCode`, `IdDocumentService`,
`ImageAnalyzer`, `TesseractOcr`, `IdDocumentClassifier`), conclusão (`SigningService::authenticate`/`authState`, trilha
com Anexos, `Trail::photo`, `Recipient::authEvidence`), visualização pelo remetente (`EnvelopeController::show`/
`identityDocument`), telas (`Signing/Show.vue`, `IdDocumentCapture.vue`, `idCapture.ts`, `Envelopes/Show.vue`,
`Prepare.vue`) e central de ajuda.

**Achados e correções.**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | média | Retirar um destinatário numa correção (exclusão em massa em `syncRecipients`) apagava só os registros das fotos, pela chave estrangeira: os arquivos cifrados do documento pessoal ficavam no armazenamento para sempre, sem dono e sem como apagar. | `syncRecipients` chama `IdDocumentService::forget` para quem sai, antes da exclusão. Teste `test_removing_the_recipient_in_a_correction_deletes_the_photo_files_too`. Arquivos que sobraram de antes: `docs/pendencias.md`. |
| 2 | média | `forget` apagava os arquivos dentro da transação da correção: se ela fosse desfeita, os registros voltavam apontando para arquivos apagados e a conclusão do envelope falharia sempre (`Trail::photo` repassa a falha de leitura). | Arquivo apagado só depois do commit (`DB::afterCommit`). Teste `test_photo_files_survive_when_the_transaction_that_discarded_them_is_rolled_back`; o teste da troca de forma confirma que o arquivo sai depois do commit. |
| 3 | média | No "acessar como", o Superadmin via as fotos e a trilha registrava "Fulano visualizou o documento pessoal…" em nome da pessoa acessada: evidência falsa sobre o acesso a dado pessoal. | `show` não lista as fotos e `identityDocument` responde 403 nesse modo. Teste `test_identity_photos_are_not_shown_in_the_superadmin_acessar_como`; regra em `docs/superadmin.md`. |
| 4 | baixa | A captura não limitava a resolução: um JPEG/PNG pequeno declarando dezenas de milhares de pixels esgotaria a memória ao ser aberto pelo GD (erro fatal, 500). | Regra `dimensions` (até 4000 px por lado, lida do cabeçalho), com mensagem em português. Teste `test_identity_capture_requires_the_term_and_refuses_oversized_images_before_decoding`. |
| 5 | baixa | Por requisição direta, a captura guardava fotos sem o aceite do termo, que é onde o signatário é avisado de que elas vão para a trilha. | 422 em `consent` sem `consent_at` (a tela já pede o termo antes de tudo). Mesmo teste do item 4. |
| 6 | baixa | Com a aba escondida durante "Verificando o documento…" ou "Frente reconhecida", a câmera desligava e não reabria: tela preta e **Tirar a foto** sem efeito até fechar a janela. Duas aberturas seguidas deixavam uma câmera ligada. | `retry()` reabre a câmera; `start()` faz uma abertura por vez. |
| 7 | baixa | "Continuar no celular": com a assinatura concluída no celular, o computador mostrava "Documento concluído" sem downloads nem documento (recarregava só `auth` e `state`); com só a frente tirada no celular, a câmera do computador pedia a frente de novo. | Recarga também de `envelope` (no QR Code e ao fechar a janela) e o lado passa para o verso. |
| 8 | baixa | Textos desatualizados: a dica da janela dizia "a foto sai sozinha" (não há captura automática), o cabeçalho de `idCapture.ts` também; o artigo da ajuda listava "Perfeito! Não mexa…" (que não existe mais) e omitia as mensagens atuais; o artigo da correção não citava a retirada da pessoa; esta documentação dava `SHARPNESS_MIN` = 60 (é 40). Ícone de fechar da janela com 20 px (botão de 40 px usa 24). | Textos e documentação corrigidos (`IdDocumentCapture.vue`, `idCapture.ts`, `assinar-com-documento-pessoal.md`, `reenviar-corrigir-anular.md`, este arquivo). |

**Conferido sem problema.** Isolamento entre contas (envelope resolvido pelo escopo do tenant antes do binding, foto só
do mesmo envelope, rotas públicas só pelo token, com o tenant limpo); autorização (fotos só para remetente e
administradores; visualizador e outros remetentes da conta recebem lista vazia ou 403); fotos reencodificadas no servidor (sem
EXIF), cifradas e substituídas sem deixar arquivos órfãos; recusas sem guardar imagem nem texto lido; limite de tentativas; funcionalidade e
Tesseract conferidos no envio; trilha e comprovante com os Anexos; API, webhooks e downloads sem as fotos originais.

**Fica para decisão** (em `docs/pendencias.md`): retenção das fotos de quem recusou e de envelopes anulados ou
expirados; limpeza dos arquivos órfãos anteriores a esta revisão; nova captura de tela `assinatura-documento-pessoal`.

**Verificações executadas.** `php artisan test` (401 testes: 400 passaram e 1 ignorado; `AuthMethodTest` com 21, 4
novos), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, build de produção (`vite build`) e
`node scripts/sanitize-evidence.mjs --check`: todas passaram.

**Status: íntegro.**

### Implantação (11/11/2026)

Nenhuma revisão de módulo pela IA registrada antes da de 12/11/2026 (documento criado na implantação).
