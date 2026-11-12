# Forma de autenticação e trilha de assinaturas — `auth_document`

Funcionalidade da área app (clientes), criada em 11/11/2026. Na tela Preparar, cada destinatário que assina
(`signer`, `in_person_signer`) tem uma **forma de autenticação**, junto da forma de envio, que define como ele confirma
a assinatura:

| Chave (`recipients.auth_method`) | Rótulo (`Recipient::AUTH_METHODS`) | Como o signatário confirma |
|---|---|---|
| `link` | Link pessoal | só o acesso pelo link pessoal (forma de envio) e o aceite do termo; confirma em "Confirmar e assinar" |
| `signature` (padrão) | Assinatura manuscrita | desenha a assinatura na tela (só desenho: sem estilo pronto nem imagem carregada) |
| `email` | Token por e-mail | código de 6 dígitos enviado ao e-mail na hora de assinar (`EmailCodes`, tabela `email_codes`); exige a forma de envio e-mail |
| `sms` | Token por SMS | código de 6 dígitos enviado ao celular na hora de assinar |
| `whatsapp` | Token pelo WhatsApp | o mesmo, pelo WhatsApp |
| `document` | Documento pessoal | fotografa frente e verso de um documento oficial com foto pela câmera do navegador |

Não há mais etapa de campos: a assinatura vai para a **trilha de assinaturas** (layout do log da Clicksign) anexada ao
fim do PDF final, antes do SHA-256, do carimbo FreeTSA e da verificação pública (que, portanto, a cobrem). Só `document` depende de chave de
funcionalidade (`auth_document`, "Autenticação por documento pessoal"); os tokens dependem do SMS/WhatsApp da plataforma
e da cota do plano; link pessoal, manuscrita e token por e-mail estão sempre disponíveis.

## Modelo de dados

| Onde | O quê |
|---|---|
| `recipients.auth_method` (`string(20)`, nulo) | Forma escolhida. **Nulo** = quem não assina (`cc`, `viewer`) ou destinatário anterior à opção / criado pela API sem `auth_method`, que assina pelos campos posicionados (fluxo antigo, `Iniciar`/`Próximo`). A migração não converte nada: rascunhos e modelos ganham a forma ao serem salvos em Preparar. |
| `identity_documents` | Uma foto **aceita** por lado (`unique(recipient_id, side)`): `side` (`front`/`back`), `document_type` escolhido (`rg`/`cnh`/`other`), `recognized_type` (o reconhecido), `path`, `sha256` do JPEG guardado, `width`/`height`/`bytes`, `analysis` (JSON: `quality`, `recognition` com os marcadores, `capture` com os dados do navegador; **nunca** o texto lido), `ip`, `user_agent`. FKs com `cascadeOnDelete` para o envelope e o destinatário. |
| `App\Models\IdentityDocument` | `SIDES`, `TYPES` (o que o signatário escolhe), `RECOGNIZED` (nome curto: RG/CIN, CNH, documento oficial), `sideLabel()`, `typeLabel()` (reconhecido > escolhido). |
| `features` | Chave `auth_document` inserida pela migração `2026_11_11_210000_add_auth_method_and_identity_documents` com `default_enabled = true`; liga/desliga por plano, conta ou usuário em Superadmin › Funcionalidades (`FeatureManager::CATALOG`; o `PlanCatalogSeeder` não a define). Comparativo do site: `config/site.php` (grupo "Segurança e validade"). |
| Auditoria (`AuditEvent::ACTION_LABELS`) | `signature_token_verified` (Token de assinatura confirmado), `identity_document_captured` (Documento pessoal fotografado, com o SHA-256 da foto em `document_sha256`), `identity_document_viewed` (Documento pessoal visualizado). O envio e as falhas do token reaproveitam `sms_code_sent`/`whatsapp_code_sent` e `sms_code_failed`/`whatsapp_code_failed`; o token por e-mail usa `email_code_sent`/`email_code_failed`. `signed` leva `auth_method` no `meta`; `completed` leva `trail: true` (o documento assinado já traz a trilha: `ProofPackage::hasTrail` e o "+ trilha de assinaturas" do comprovante usam a marca). |

## Pontos de entrada (backend)

| Onde | O quê |
|---|---|
| `email_codes` / `App\Models\EmailCode` | Token por e-mail: mesmas colunas de `sms_codes`, com `email` no lugar de `phone` (migração `2026_11_11_230000_create_email_codes_table`). `App\Services\Verification\EmailCodes` (finalidade `signing`, HMAC com prefixo `email|`) entrega por `Notifier::signingCode` (layout único, ícone `codigo`, código em destaque), **na hora** (`Mail::send`, não a fila): falha = `RuntimeException` "Não foi possível enviar o código por e-mail agora..." e o código não fica valendo. |
| `App\Models\Recipient` | `AUTH_METHODS`, `TOKEN_METHODS`, `SIGNER_TYPES`, `authMethod()` (só para quem assina e com valor válido; senão `null`), `signs()`, `usesToken()` (e-mail, SMS ou WhatsApp), `usesMobileToken()` (exige celular), `tokenDestination()`/`tokenDestinationMasked()` (e-mail ou celular; `maskEmail` = "ma***@dominio"), `authLabel()`, `authEvidence()` (texto da trilha e do comprovante: "Token de 6 dígitos enviado por SMS para +55 11 •••••-1234 e confirmado na assinatura"; no documento, o tipo reconhecido e "frente e verso fotografados pela câmera do navegador e reconhecidos como documento de identificação", sem dados das fotos), `methodLabel()` (acrescenta a forma ao "Método" do comprovante), `identityDocuments()`. |
| `App\Services\EnvelopeService` | `syncRecipients`: grava `auth_method` só para `SIGNER_TYPES` (valor inválido vira `signature`; ausente mantém); apaga as fotos (`IdDocumentService::forget`) quando o destinatário é reiniciado (contato, canal, papel ou ordem mudaram) ou a forma deixa de ser `document`. `authOptions($account)`: disponibilidade e motivo de cada forma (tokens: cota do plano 0 = "não incluído", ação `signing_code` não pronta = "não ativado na plataforma", cota restante 0 = "limite mensal atingido"; documento: `feature('auth_document')` e `IdDocumentService::available()`). `sendErrors`: signatário sem forma e sem campo `signature` → "Escolha a forma de autenticação de …"; token pelo celular sem celular → "Informe o celular de … para o token de assinatura."; token por e-mail sem a forma de envio e-mail → "O token por e-mail de … exige o e-mail como forma de envio."; forma indisponível → "… está indisponível: {motivo} Escolha outra forma de autenticação.". `duplicateInTransaction` copia `auth_method` (cópia, salvar como modelo, usar modelo); as fotos nunca são copiadas. |
| `App\Http\Controllers\EnvelopeController` | `prepare` passa `authMethods` (rótulo + `authOptions`). `update` com `send=true` salva e envia na mesma ação ("Enviar para assinatura"/"Enviar correções"; `ValidationException` do envio volta em `errors.envelope`, exibido no alerta "Não foi possível enviar"); no modelo, `send=true` só salva ("Salvar modelo"). `editor` (`envelopes.editor`, links antigos da etapa de campos) redireciona para Preparar ou para os detalhes; `saveFields` (`PUT /envelopes/{id}/campos`, JSON) continua para envelopes antigos/integrações. `show` acrescenta `identity_documents` (lado, tipo, SHA-256, data e URL) só para quem gerencia (remetente ou administrador). `identityDocument` (`GET /envelopes/{envelope}/documentos-pessoais/{identityDocument}`, `envelopes.identity`, `throttle:60,1`): `authorizeManage`, documento do mesmo envelope, `identity_document_viewed` na trilha a cada leitura, JPEG com `Cache-Control: private, no-store` e `nosniff`. |
| `App\Services\SigningService` | `finish($r, $code)`: campos obrigatórios (envelopes antigos), `authenticate()` e gera `signature_hash` (ID da assinatura na trilha) para quem assina sem desenho. `authenticate()`: `signature` exige `signature_path` com `signature_type = draw`; `link` não pede nada além do acesso; `email`/`sms`/`whatsapp` conferem o código em `tokenCodes($r)->verify('signing', …)` (falha → `*_code_failed` + erro em `code`; acerto → `signature_token_verified`); `document` exige frente e verso aceitos. `adopt()` recusa estilo/imagem quando a forma é `signature`. `sendToken()` (`assertCanAct`, só com token e destino) usa `EmailCodes`/`SmsCodes`/`WhatsAppCodes` com a finalidade `signing` (a mesma do código antigo para abrir). `authState($r, $token)`: o que a tela recebe (método, rótulo; token: canal, celular mascarado, `sent`, `resend_in`, `ttl`; documento: `available`, `types`, lados já aceitos e `handoff_url` = `ShortLink::signing($token)`). |
| `App\Http\Controllers\SigningController` | `show` manda `auth` só com `state = sign` e documento liberado (código de acesso/código antigo pelo celular). `finish` valida `code` (`nullable|string|max:12`). `tokenSend` (`POST /assinar/{token}/token/enviar`, `signing.token.send`): 404 sem token/celular, `RuntimeException` → 422 com a mensagem. `identityCapture` (`POST /assinar/{token}/documento-pessoal`, `signing.identity.store`, `throttle:20,1` além do `throttle:signing`): 404 se a forma não é `document`; valida `side`, `document_type`, `image` (`image/jpeg|png`, até 8 MB) e `meta` (JSON até 6000); `assertCanAct`. `qrCode` (`GET /assinar/{token}/qrcode`, `signing.qrcode`): SVG do link curto pessoal (`TCPDF2DBarcode`, `QRCODE,M`), só com a forma `document`, `state = sign` e documento liberado. |
| `App\Services\Identity\IdDocumentService` | `available()` (= Tesseract com português), `capture()` (abaixo), `read()` (decifra), `forget()` (apaga registros e arquivos). Constantes: `MAX_ATTEMPTS` = 30 tentativas por signatário e hora (`RateLimiter` `identity-capture:{id}`, aceitas ou recusadas), `MAX_WIDTH` = 1600, `OCR_WIDTH` = 1800, `SHARPNESS_MIN` = 60. |
| `App\Services\Identity\ImageAnalyzer` | GD puro, sobre a imagem reduzida a 360 px: luminosidade, contraste, nitidez (variância do laplaciano), reflexo (fração ≥ 250), densidade de bordas, lados retos do cartão nas faixas das margens (`cardSides`), `dhash()` (64 bits) e `distance()` (Hamming). Mesmo critério de borda do navegador (`edge`). |
| `App\Services\Identity\TesseractOcr` | `available()`: `tesseract --list-langs` com `por` (cache `identity.tesseract.available`, 10 min). `read()`: `-l por --oem 1 --psm 11` (texto esparso), `OMP_THREAD_LIMIT=1`, timeout 40 s; falha = texto vazio. Binário em `config('services.tesseract.binary')` (padrão `tesseract`; sem entrada em `config/services.php`). |
| `App\Services\Identity\IdDocumentClassifier` | `classify($text)`: marcadores oficiais normalizados (`MARKERS`: texto, peso, lado, tipo; ex.: "REPUBLICA FEDERATIVA DO BRASIL", "CARTEIRA NACIONAL DE HABILITACAO", "REGISTRO GERAL", "CARTEIRA DE IDENTIDADE", "DETRAN", "ORDEM DOS ADVOGADOS DO BRASIL"), com tolerância a erro de leitura nos longos (Levenshtein ≤ 1/7), MRZ (`td1` "IBRA" = verso da CIN, `td3` passaporte, genérica), datas e CPF. Documento = MRZ ou marcadores fortes suficientes (`strong ≥ 3` e `score ≥ 5`, ou `strong ≥ 2` e `score ≥ 6`); lado quando um supera o outro por 2; tipo pela soma dos pesos. Não guarda nem devolve o texto, só os marcadores. |
| `App\Services\Pdf\PdfService` | `renderFinal($envelope, $completedAt, $icp)`: os documentos (com o carimbo do envelope numa caixa no canto inferior esquerdo de cada página, `stamp()`, quando `envelope_id_stamping`, e os campos de envelopes antigos) e, no fim, as páginas da trilha (`trail()`, DomPDF importado página a página pelo FPDI). `certificate()`: o comprovante de conclusão (mesmo template, modo `certificate`). `layout()`: DomPDF A4 com a fonte da trilha em subconjunto (`resources/fonts`, cache em `storage/fonts`) e "Página X de Y da trilha" / "do comprovante" no rodapé. `CompletionService` usa o mesmo `$completedAt` no último item do log e em `envelopes.completed_at` e, com o selo ICP-Brasil ativo, assina o documento com o certificado da operadora antes do SHA-256 (`SealService::sealDocument`; ver `docs/integracoes/selo-icp-brasil.md`). |
| `App\Support\Trail` | Dados da trilha: datas "19 out 2026, 16:03:07" e "19 out 2026 às 16:11:35" no fuso do remetente, `zone()` ("GMT -03:00 Brasília"), `version()` (arquivo `VERSION`), `participants()` (`signer`, `in_person_signer`, `viewer` com `signed`/`completed`, por ordem e data), `contact()` (e-mail ou celular mascarado), `describe()` (linha do **Log**: criação e conclusão com o número do envelope, convite com a forma de envio e de autenticação, IP nas ações do participante pelo link, nome amigável dos downloads, celulares sempre mascarados) e `photo()` (foto do documento decifrada e reduzida a 900 px, JPEG 82, para os anexos). |
| `resources/views/pdf/certificate.blade.php` | Um template, dois modos. `trail` (fim do documento assinado): cabeçalho com logo, fuso e "Trilha gerada em … Versão …"; nome do documento, "Envelope número #ID", páginas + trilha, remetente e conta, "Hash do documento original (SHA256)"; **Assinaturas** (check verde, nome, contato, "Autenticação: …", `authEvidence()`, "Assinou em … · IP …" e, à direita, "Assinado por:" com o desenho — manuscrita ou adotada nos campos — ou o selo "ASSINADO ELETRONICAMENTE"/"VISUALIZAÇÃO REGISTRADA", e o ID = `signature_hash`); **Log** (toda a trilha de auditoria até a conclusão, por `Trail::describe`); bloco de validade ("Documento assinado eletronicamente com validade jurídica." ou, quando o documento foi assinado com o certificado ICP-Brasil da operadora, "Documento assinado digitalmente com certificado ICP-Brasil." com a razão social, o CNPJ e a AC; a marca ICP-Brasil só com a opção ligada no Superadmin; verificação pública, Lei 14.063/2020, MP 2.200-2/2001) e o parágrafo de que a trilha é parte do envelope; página **Anexos** com as fotos do documento pessoal (frente e verso, prefixo do SHA-256, data). `certificate` (comprovante, no ZIP): o mesmo, mais o estado, o SHA-256 do documento assinado e o link curto de verificação, o "Método" de cada participante e as **Provas de integridade** (contrato final, FreeTSA, selo ICP-Brasil); o selo é aplicado depois por `SealService`. |
| `App\Services\Proofs\ProofPackage` | Downloads: `signed()` (com `hasTrail()`, o próprio contrato final; nos envelopes anteriores sem prova emitida, contrato final + comprovante num PDF), `original()` (os PDFs enviados, juntos), `zip()` (documento assinado, original, comprovante — selado quando emitido —, `.tsr` com os certificados públicos da FreeTSA e `LEIA-ME.txt`), `file()` (`final`, `certificate`, `timestamp`). Tela e signatário oferecem só **Documento assinado**, **Documento original** e **Trilha completa (.zip)**; a API aceita também `final`, `certificate` e `timestamp`. |

## Pontos de entrada (frontend)

| Onde | O quê |
|---|---|
| `resources/js/Pages/Envelopes/Prepare.vue` | Por destinatário que assina: **Forma de autenticação** (mesmo formato da forma de envio: select com ícones + campo), opções indisponíveis com "(indisponível)" e desativadas (a já escolhida continua na lista), motivo na dica do ícone de informação (`authTooltip`), resumo abaixo (`AUTH_HELP`). Token com forma de envio e-mail mostra o celular ao lado ("Celular que recebe o token…"); com WhatsApp/SMS usa o mesmo número. Sem forma gravada (rascunho/modelo antigo) sugere o token equivalente a `whatsapp_auth`/`sms_auth`, senão `signature`; o salvamento sempre manda `whatsapp_auth`/`sms_auth` = `false`. Botão do topo: "Enviar para assinatura" / "Enviar correções" / "Salvar modelo" (abaixo de 640 px, "Enviar"/"Salvar"). |
| `resources/js/Pages/Signing/Show.vue` | Termo com o parágrafo da forma; botão **Assinar** no topo e na barra "Pronto para assinar?" (dica por forma); `viewer` e envelopes antigos seguem com **Concluir** e, havendo campos, `Iniciar`/`Próximo`. Manuscrita: `SignatureAdopt` com `modes=['draw']` ("Assinatura manuscrita") e conclui em seguida. Token: janela "Assinar com token por SMS/pelo WhatsApp", envio automático ao abrir, "Reenviar código" após o `resend_in`, **Confirmar e assinar**. Documento: `IdDocumentCapture`. |
| `resources/js/Components/Signing/IdDocumentCapture.vue` | Etapas `intro` (tipo do documento, dicas, **Abrir a câmera**, **Continuar no celular** fora do celular), `camera`, `checking`, `turn` ("Frente reconhecida"), `done` (miniaturas, **Fotografar de novo**, **Concluir assinatura**), `error` (textos de ajuda por erro da câmera) e `handoff` (QR Code + link; `router.reload({ only: ['auth', 'state'] })` a cada 4 s). Câmera parada ao esconder a aba; Esc fecha. |
| `resources/js/lib/idCapture.ts` | Câmera, análise ao vivo e recorte (abaixo). |
| `resources/js/Pages/Envelopes/Show.vue` | Forma de autenticação de cada destinatário e **Ver documento pessoal** (janela com frente e verso, tipo, data e SHA-256; imagens pela rota `envelopes.identity`). |
| `resources/js/Components/SignatureAdopt.vue` | Prop `modes` (só `draw` esconde iniciais e abas). |

## Captura do documento (navegador)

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
  da CNH/CIN sobre mesa clara quase não mostra borda), documento longe (bordas bem para dentro), luz, reflexo, foco e
  movimento (grade 32×20). Limites tolerantes de propósito (`LIVE`), para quem tem pouca prática com a câmera: o
  servidor é quem decide. Mensagens na ordem do que mais atrapalha (`guidance`). A moldura fica verde com o quadro bom
  ("Documento detectado: toque em Tirar a foto"), mas **não há captura automática**: a foto só sai quando a pessoa toca
  em **Tirar a foto** (`meta.auto` sempre `false`). O botão fica liberado com o quadro bom ou depois de 3 s.
- **Recorte**: a moldura + 5% de folga, em JPEG (qualidade 0,92) de até 1600 px de largura, enviado com `meta`
  (câmera, `facing`, resolução, medidas, tentativa, celular/computador) só para registro: o servidor refaz tudo.

## Verificação no servidor (`IdDocumentService::capture`)

1. Limite de 30 tentativas por signatário e hora (recusa sem log); Tesseract indisponível → "A verificação de
   documentos está indisponível no momento.".
2. Lê a imagem com GD (ilegível, menor que 300 px ou fora da proporção de cartão deitado → recusa) e reduz a 1600 px.
3. Qualidade (`ImageAnalyzer`): escura, reflexo/luz demais, sem documento (contraste/densidade), tremida
   (`SHARPNESS_MIN`, 40). Os limites ficam no `match` de `capture()`.
4. OCR (`TesseractOcr`, `tesseract-ocr-por`) na foto em cinza com contraste reforçado a 1800 px; sem documento
   reconhecido, tenta de novo girada 180° e fica com a melhor leitura.
5. Decisão (`IdDocumentClassifier`): não é documento; enquadramento ruim (menos de 2 bordas e pontuação baixa); lado
   trocado (só com diferença ≥ 3 entre os marcadores de frente e de verso, mensagens "Esta foto parece ser a frente…" /
   "… o verso…"); igual à foto do outro lado (dHash a ≤ 6 bits).
6. Aceita: reencoda em JPEG 90 no servidor (**sem EXIF**/localização), calcula o SHA-256, grava cifrado com
   `Crypt::encryptString` (`APP_KEY`) em `envelopes/{conta}/{envelope}/identity/{destinatário}-{lado}-{aleatório}.jpg.enc`,
   substitui a foto anterior do mesmo lado numa transação (apaga o arquivo antigo depois) e registra
   `identity_document_captured` com o SHA-256.
7. Recusada: nada é guardado e a **trilha do envelope não muda** (tentativas não são prova). O log do app registra (nível `warning`, para aparecer com o `LOG_LEVEL` de produção)
   "Documento pessoal recusado na assinatura." só com as medidas (`recipient`, `side`, `reason`, luminosidade,
   contraste, nitidez, reflexo, densidade, lados e o resumo do OCR: pontuação, lado, tipo, MRZ), sem imagem nem texto
   lido.

## Infraestrutura

- `docker/php/Dockerfile` instala `tesseract-ocr` e `tesseract-ocr-por` (OCR local: as fotos não saem do servidor).
  Depois de mudar a imagem, refaça o build e reinicie app e fila. Sem os pacotes (ou sem o idioma `por`),
  `available()` é `false`: "Documento pessoal" aparece "(indisponível)" em Preparar com o motivo "o reconhecimento de
  documentos não está instalado no servidor", `sendErrors` barra o envio e a captura responde indisponível. O resultado
  da checagem fica 10 min em cache (`identity.tesseract.available`).
- Token: depende da ação **Código do signatário** (`signing_code`) pronta em Superadmin › SMS / WhatsApp (ver
  `docs/integracoes/sms.md` e `docs/integracoes/whatsapp.md`) e da cota `max_sms_month`/`max_whatsapp_month`; depois do
  envio, o código sai com `force` mesmo sem cota.

## Regras importantes

- **Privacidade das fotos** (desde 11/11/2026, como na referência da Clicksign): as fotos aceitas vão na página
  **Anexos** da trilha, portanto no documento assinado (e no comprovante, no ZIP e nos downloads `signed`/`final`/
  `package` da API): **todas as partes que recebem o documento assinado as veem**. O termo da tela de assinatura e a
  introdução da câmera avisam isso ("As fotos ficam guardadas com segurança e são anexadas à trilha de assinaturas do
  documento assinado, que as partes recebem."). Os arquivos continuam cifrados no armazenamento; as imagens originais só
  saem pela rota `envelopes.identity` (remetente ou administrador da conta, que veem `identity_documents`), e **cada
  leitura** vira `identity_document_viewed` no histórico. Webhooks não levam fotos. O signatário vê as miniaturas da
  própria sessão (URLs locais do navegador).
- **Não é verificação de identidade**: o sistema confirma que a imagem mostra um documento de identificação, do lado
  pedido, pelo texto oficial impresso; não compara rosto, não valida dados nem confirma que quem assinou é o titular.
- Fotos valem só para a pessoa e a forma em que foram tiradas: correção que reinicia o destinatário ou troca a forma
  apaga as fotos (`forget`).
- Manuscrita é só desenho (`adopt` recusa `style`/`upload`), também no backend; a conclusão exige `signature_type =
  draw`.
- Token: finalidade `signing` de `VerificationCodes` (HMAC, 10 min, 5 tentativas, reenvio a cada 60 s, 5 por hora);
  envio automático ao abrir a janela; o token não fecha o documento nem os downloads (diferente do código antigo para
  abrir, que continua valendo para `whatsapp_auth`/`sms_auth` de envelopes antigos e da API).
- Envelopes com campos (antigos ou criados pela API sem `auth_method`) continuam com os campos aplicados nas páginas e,
  concluídos a partir de agora, também recebem a trilha de assinaturas (com a imagem adotada nos campos). Os concluídos
  antes da trilha têm só as assinaturas nos campos; o download **Documento assinado** deles junta o contrato final e o
  comprovante (ou entrega só o contrato final quando há carimbo ou selo emitidos).
- API (`/api/v1`): `recipients[i][auth_method]` (`link|signature|email|sms|whatsapp|document`) dispensa campos; sem ela, cada
  signatário precisa de um campo `signature` (contrato em `docs/openapi.yaml`). A resposta traz `auth_method` e
  `auth_label`.

## Limitações conhecidas

- Sem comparação facial nem validação dos dados do documento (decisão de produto).
- O OCR depende da qualidade da foto (luz, foco, reflexo, plástico): documentos reais podem ser recusados, e uma
  imagem impressa ou montada com o texto oficial pode passar (a checagem é do texto, não da autenticidade do documento).
- Limites de qualidade e de reconhecimento calibrados com imagens sintéticas (`tests/Feature/AuthMethodTest.php`).
  Calibre com fotos reais pelas linhas "Documento pessoal recusado na assinatura." do log do app, que trazem só as
  medidas (as fotos recusadas não são guardadas).

## Testes

- `tests/Feature/AuthMethodTest.php`: envio direto pela tela Preparar sem campos (forma só para quem assina), tela de
  campos antiga e botão do modelo, erros de envio (token sem celular, formas indisponíveis), API com e sem
  `auth_method`, manuscrita só desenho e trilha anexada ao documento (todos os participantes, várias páginas), token por
  SMS e por e-mail na assinatura (e-mail exige a forma de envio e-mail), link pessoal, documento pessoal (frente e verso reconhecidos e cifrados; recusas de não documento, lado trocado e
  duplicada; fotos descartadas ao trocar a forma na correção), downloads (documento assinado, original e trilha completa;
  envelopes anteriores à trilha), classificador e analisador de imagem. OCR (`Process::fake`) e SMS simulados.

## Integridade

Nenhuma revisão de módulo pela IA registrada ainda (documento criado na implantação, 11/11/2026).
