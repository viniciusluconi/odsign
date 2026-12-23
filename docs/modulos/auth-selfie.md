# Selfie com documento — `auth_selfie`

Para testar ao vivo, há um link público de teste com o ícone Começar de novo: `docs/modulos/auth-document.md` › Links
públicos de teste.

Funcionalidade da área app (clientes), criada em 12/11/2026. Forma de autenticação **Selfie com documento**
(`recipients.auth_method = selfie`): na hora de assinar, o signatário tira uma selfie segurando um documento oficial
com foto ao lado do rosto, pela câmera frontal do navegador (getUserMedia, sem galeria nem aplicativo de câmera), com
uma moldura oval para o rosto, um retângulo para o documento e orientação ao vivo (aproxime, afaste, centralize, luz,
documento). A foto aceita fica cifrada, entra nos **Anexos** da trilha de assinaturas e o remetente a vê nos detalhes do
envelope, como as fotos do documento pessoal (`docs/modulos/auth-document.md`), cujo fluxo esta forma reaproveita.

Pesquisa de mercado (12/11/2026): Clicksign ("Selfie com documento oficial"), ZapSign (`require_selfie_photo`, sem
validação automática no modo básico), D4Sign (`docauthandselfie`) e Autentique ("Documento, selfie e prova de vida")
oferecem a foto do rosto com o documento; a orientação de captura segue o padrão dos guias públicos (documento
"próximo ao rosto", inteiro e legível, fora do plástico, foto não espelhada, conferir antes de enviar).

## Modelo de dados

| Onde | O quê |
|---|---|
| `Recipient::AUTH_METHODS['selfie']` | "Selfie com documento"; `Recipient::PHOTO_METHODS` = `document` e `selfie` (formas que guardam fotos). |
| `identity_documents` com `side = selfie` | A mesma tabela, cifra, regras e rotas das fotos do documento pessoal (`IdentityDocument::SIDES['selfie']`, `DOCUMENT_SIDES` = frente e verso). Uma selfie aceita por signatário (`unique(recipient_id, side)`); a nova substitui a anterior. `document_type` = o escolhido; `recognized_type` só quando o OCR leu o texto oficial no documento da selfie. `analysis`: `quality`, `face` (centro, tamanho e luz do rosto em frações da foto, pontuação do detector), `card` (zona, pontuação do retângulo, lados, inclinação, foto do titular achada, origem `guide`/`left`/`right`), `recognition` (marcadores, nunca o texto lido) e `capture` (dados do navegador, inclusive `guides`, `mirrored` e `layout`). |
| `features` | Chave `auth_selfie` ("Autenticação por selfie com documento", `default_enabled = true`), inserida pela migração `2026_11_12_160000_add_tax_id_and_selfie_auth` e listada em `FeatureManager::CATALOG`. |
| `resources/identity/facenet.bin` e `card-model.json` | Pesos do detector de rosto YuNet (MIT) e do localizador de cartão, usados pela página e pelo servidor (origem, SHA-256 e licença em `resources/identity/README.md`). |

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\Identity\FaceDetector` | Rede YuNet em PHP puro (22/12/2026, no lugar da cascata pico): `detect($img)` devolve os rostos (centro, lado, pontuação de 0 a 1), do maior para o menor, numa versão de 128 px da imagem (ou na largura pedida, e com a luz multiplicada por `gain`); `available()` = pesos legíveis e GD. ~0,15 s por busca sem JIT. Não reconhece nem compara pessoas. |
| `App\Services\Identity\CardFinder` | Acha perto da moldura o retângulo inteiro de um cartão, deitado ou em pé e inclinado até 24°: `find($img, $frame)` devolve a pontuação (positiva: parece um documento), a inclinação e os lados, ou null. ~0,5 s sem JIT. Não lê nem identifica o documento. |
| `IdDocumentService::captureSelfie()` | Limite de 30 tentativas/hora (o mesmo do documento); GD lê a foto (menor lado ≥ `SELFIE_MIN_SIDE` = 360 px, proporção 0,45–2,4) e reduz a 1600 px; recusa escura (`dark`, ponto claro da foto < 48, como no documento pessoal); acha o rosto (`FaceDetector`; sem ele, procura de novo na foto espelhada e menor, como a página a vê, e, com pouca luz, clareada: `faceSearches`), ignorando os que ficam dentro da moldura do documento (a foto do titular impressa), fora os de ao menos 25% da largura (`SELFIE_FACE_IN_CARD`: rosto e documento em lados trocados; `person`); recusa sem rosto (`no_face`; sem o documento também, `no_face_no_document`), rosto pequeno (`face_small`, < `SELFIE_FACE_MIN` = 18% da largura), rosto no escuro de verdade (`face_dark`, luz < `SELFIE_FACE_LIGHT_MIN` = 12) e tremida (`blur`, nitidez < `SELFIE_SHARPNESS_MIN` = 12 **e** desfoque > `SELFIE_BLUR_MAX` = 0,75, até 2 recusas por isso na mesma hora: depois bastam o rosto e o documento identificados); procura o documento (`findCard`) na moldura informada pela página (`meta.guides.card`, frações da foto, só diz onde procurar) ou, sem ela, dos dois lados do rosto; documento = um retângulo com ao menos `CARD_MIN_SCORE` (0; −1,5 depois de `STRIKES` = 2 recusas por falta do documento na mesma hora, `CARD_MIN_SCORE_RELAXED`) ou um rosto pequeno dentro da zona (a foto do titular). Com o Tesseract instalado, lê a zona do documento (uma leitura): marcadores oficiais registram o tipo e contam como documento; sem leitura, nada é recusado por isso. Recusa sem documento (`no_document`). Aceita: `store()` (JPEG 90 sem EXIF, SHA-256, `Crypt`, substituição numa transação com o envelope travado, só se ainda for a vez da pessoa (`SigningService::whileSigning`, 23/12/2026): duas fotos ao mesmo tempo, do computador e do celular, ficam com a última, sem erro no `unique(recipient_id, side)`, e nenhuma muda depois de assinar) e `identity_document_captured` ("Selfie de … com o documento pessoal tirada pela câmera frontal do navegador, com o rosto detectado e o documento ao lado (tipo informado: CNH)"; sem a certeza de que é a frontal, "pela câmera do navegador"). Recusada: nada guardado, trilha intacta, `Log::warning` só com as medidas (inclusive `face` e `card`). |
| `IdDocumentService::selfieAvailable()` | Só o detector (o OCR é extra). |
| `SigningController::identityCapture` | Mesma rota (`signing.identity.store`): para `selfie`, `side` precisa ser `selfie`; para `document`, frente ou verso. Termo aceito antes (mensagem própria da selfie); mesma validação do arquivo. `qrCode` vale para as duas formas (continuar no celular). |
| `SigningService` | `authenticate()`: `selfie` exige a selfie aceita (erro em `selfie`). `authState()`: `selfie` com `available`, `types`, `photo` (tipo, rótulo e data) e `handoff_url`. |
| `EnvelopeService` | `authOptions()`: `selfie` indisponível sem `feature('auth_selfie')` (segue o plano desde 30/11/2026, fora do Starter: "faz parte do plano Team." com o cadeado de `PlanLocks`; ajuste da conta ou do usuário: "não está liberada para a sua conta.") ou sem o detector ("a detecção de rosto não está instalada no servidor."); `sendErrors` barra o envio ("A autenticação por selfie com documento está indisponível: …"). `syncRecipients`: as fotos valem para a pessoa e a forma em que foram tiradas (trocar documento por selfie, ou o contrário, também apaga). |
| `Recipient` | `authEvidence()` (`selfieEvidence`: tipo reconhecido "… reconhecido pelo texto impresso" ou "tipo informado: …", "rosto e documento fotografados juntos pela câmera frontal do navegador, com o rosto detectado na moldura e o documento ao lado") e `methodLabel()` ("selfie com o documento pessoal fotografada pela câmera frontal"). A palavra **frontal** só entra quando o navegador informou que era ela (`IdentityDocument::cameraLabel`, 23/12/2026): a pessoa pode trocar de câmera, e a webcam não diz. |
| `resources/views/pdf/certificate.blade.php` | Selo com o método "Selfie com documento pessoal"; em **Anexos de autenticação**, "Selfie com documento · Nome" e "Tirada pela câmera frontal do navegador em …" (ou "pela câmera do navegador"), com a foto num quadro alto, "Selfie · TIPO", "Rosto detectado na moldura e documento ao lado" e o SHA-256 abreviado. |
| `EnvelopeController::show`/`identityDocument` | A selfie aparece em `identity_documents` (lado "Selfie com documento"); a visualização registra "… visualizou a selfie com o documento pessoal de …" e o arquivo sai como `selfie-com-documento.jpg`. Mesmas regras: só remetente ou administrador, nunca no "acessar como". |
| API (`/api/v1`) | `auth_method = selfie` (contrato em `OpenApiSpec`, `docs/openapi.yaml`). Fotos nunca saem pela API nem pelos webhooks. |

## Captura na página (`resources/js/lib/selfieCapture.ts`, `faceDetect.ts`, `Components/Signing/SelfieCapture.vue`)

- **Câmera frontal**: `openCamera(deviceId, 'user')` (`idCapture.ts`) pede **4:3** (1920 × 1440 ideal, `aspectRatio`
  4/3, `resizeMode: none`): é o sensor inteiro, com o campo de visão mais largo que o 16:9 (que corta as laterais com o
  celular em pé); sem formato 4:3 de boa resolução, fica o 16:9 Full HD (o mais próximo do pedido), nunca uma resolução
  baixa. O quadro aparece **inteiro** (`object-fit: contain`, `displayRect`), logo abaixo da barra do título
  (`VIDEO_POS_Y` = 0,28: a sobra vai para baixo, onde ficam a mensagem e os botões). **Trocar de câmera** quando há mais
  de uma. A imagem aparece **espelhada** (como num espelho, a mão esquerda à esquerda) e a foto enviada **não é
  espelhada** (texto do documento legível).
- **Molduras** (`selfieGuides`, dentro do quadro): oval do rosto (altura 1,27 × largura; no celular, 48% da largura e
  até 60% da altura) e, ao lado, o cartão ID-1 deitado (40%), na altura da bochecha (centro 12% da oval abaixo do centro
  dela), com os rótulos "Seu rosto" e "Documento"; fora delas, escurecido (máscara SVG). Da largura que sobra, 70% fica
  do lado de fora da oval: um rosto até 25% maior que ela continua inteiro no quadro (o detector só acha o rosto
  inteiro). O cartão começa à **esquerda** da tela (quem segura o celular com a direita segura o documento com a
  esquerda); troca de lado sozinho quando o rosto fica ~1 s do outro lado do quadro e pelo botão **Trocar o lado do
  documento** (setas, à esquerda do disparador).
- **Análise ao vivo** (`SelfieAnalyzer`), com uma pausa de 150 ms entre as análises: o rosto pela mesma rede do servidor
  (`faceDetect.ts`, 204 KB, carregada do build com hash enquanto a pessoa lê a introdução) no quadro todo reduzido a 128
  px no lado maior; o rosto da pessoa é o mais perto da oval, com pelo menos 30% dela e fora da moldura do documento (lá,
  só um rosto grande demais para ser a foto do titular). Medidas contra a oval (`SELFIE_LIVE`: rosto entre 50% e 125% da
  oval, centro a até 30%/28%, luz do rosto ≥ 15). O
  documento conta (`cardOk`) sem reflexo e com o retângulo de um cartão (`cardFinder.ts`, a mesma conta do servidor, com
  corte de 0,3, um pouco mais exigente; vale o melhor dos dois últimos quadros) **ou a foto do titular** impressa nele.
  Mensagens na ordem do que mais atrapalha (`selfieGuidance`), cada moldura verde quando está boa, "Tudo certo: toque em
  Tirar a foto" com as duas. Sem o detector (os pesos não carregaram), só o cartão é orientado.
- **Sem captura automática**: a foto só sai pelo botão **Tirar a foto**, liberado com as duas molduras boas ou depois de
  3 s (o servidor decide). O vídeo pausa em "Verificando a selfie…"; recusa = o que não foi identificado, só a moldura do que faltou em vermelho e **Tentar de novo**; aceita =
  **Selfie aceita** com a miniatura, **Tirar de novo** e **Concluir assinatura**.
- **Assinar com a selfie já aceita** (noutra visita, no celular ou com a janela fechada antes de concluir): abre a janela em
  **Selfie aceita**, com a rubrica junto quando pedida, e é ali que a pessoa conclui (22/12/2026).
- **Recorte** (`captureSelfie`): as duas molduras com 10%/12% de folga, do quadro sem espelhar, JPEG 0,92 de até 1600 px
  no lado maior, com `guides` (rosto e cartão em frações da foto, já no sentido da foto) e as medidas em `meta`.
- Reaproveitado do documento pessoal: `CameraErrorPanel.vue` (erros da câmera e como permitir), `CaptureHandoff.vue`
  (QR Code e link pessoal, atualização a cada 4 s), o fechamento por Esc, a câmera parada com a aba escondida e a
  reabertura pelo **Tentar de novo**. A selfie que chega pela atualização (tirada no celular) com outra data substitui
  a mostrada em **Selfie aceita**, inclusive a miniatura de uma tirada antes no computador.

## Regras importantes

- **Não é verificação de identidade nem prova de vida**: o servidor confirma que há um rosto de frente e um documento ao
  lado; não compara o rosto com a foto do documento, não detecta foto de foto nem valida dados. A selfie fica para
  conferência humana (Anexos da trilha e **Ver selfie**).
- Privacidade igual à das fotos do documento pessoal: cifrada, nos Anexos (as partes que recebem o documento assinado a
  veem; o termo e a introdução avisam), cada visualização na trilha, nunca no "acessar como", fora da API e dos webhooks,
  apagada quando a pessoa é reiniciada, troca de forma ou sai do envelope.
- Recusas não entram na trilha (só no log do app, com as medidas).

## Ajuste com o primeiro teste real (12/11/2026)

No iPhone, o "Afaste um pouco o celular" aparecia com o rosto já encaixado e era preciso esticar o braço: a oval tinha
46% da largura, o limite era 1,08 vez a oval e o vídeo 16:9 cortado para a tela estreitava o campo de visão. A selfie
aceita no servidor (rosto com pontuação 155 no detector, 47% da foto; nenhuma recusa no log) mostrou que o aperto era só
da tela. Mudou: câmera em 4:3 com o quadro inteiro, oval de 48% com folga do lado de fora, rosto aceito até 1,25 vez a
oval, escolha do rosto pela proximidade da oval, documento também pela foto do titular e por bordas um pouco para
dentro da moldura, e **Abrir a câmera** logo abaixo da escolha do documento (as dicas vêm depois, também no documento
pessoal). Conferido na demonstração isolada com câmera falsa em 4:3, 16:9 e no computador, inclusive com o rosto a 1,18
vez a oval (antes, cortado pela borda do quadro, o rosto não era achado).

## Rosto e documento de verdade (22/12/2026)

Pedido do dono: garantir que há mesmo um rosto e um documento na foto (sem dizer qual documento é), sem dificultar a
captura, e que a recusa diga o que não foi identificado e peça para tentar de novo, no lugar de um erro qualquer. Em 20 e
21/12/2026, 17 selfies reais tinham voltado por `no_face` (uma pessoa, 9 vezes).

O que estava errado:

- **Documento perdido**: o critério pedia letras de alto contraste, e o RG verde e a CNH mais antiga, vistos de longe, não têm.
- **Documento inventado**: bastavam duas bordas retas com algum conteúdo, que janela, muro, estante, árvore e tecido têm.
- **Rosto perdido**: a cascata pico falhava com luz de lado, contra a luz, no escuro e com a cabeça inclinada.
- **Erro sem sentido**: com o limite de pedidos, a sessão vencida, o servidor ou a internet fora, a tela mostrava o texto
  cru em inglês ("Too Many Attempts.", "Server Error", "Failed to fetch").

O que mudou:

- **Rosto**: rede YuNet no lugar da pico, na página e no servidor. Substitui também a busca com a foto girada, do mesmo dia.
- **Documento**: `CardFinder` procura o retângulo inteiro. Os lados precisam existir e acabar nos cantos (a linha de um
  muro continua), com detalhes dentro. Depois de 2 recusas por falta do documento, o corte afrouxa, para um documento
  gasto, plastificado ou da cor da parede não travar a assinatura.
- **Mensagens**: "Não identificamos seu rosto: a foto não ficou boa. …tente de novo.", o mesmo para o documento e para os
  dois juntos. A falha de envio ganhou texto próprio (`captureFailure` em `idCapture.ts`, também no documento pessoal).
- As molduras, os passos e o botão são os mesmos, e a dica ao vivo do documento virou uma só.

Medido com conjuntos públicos, sem abrir fotos de clientes: selfies da AxonData (CC BY 4.0) recortadas como a página
recorta, com documentos fictícios do BID (CNH e RG) e do MIDV-500 postos na moldura por computador, com giro, reflexo,
dedos e desfoque; LFW (rostos) e COCO (imagens sem pessoa). O modelo do cartão foi ajustado em metade das pessoas e dos
documentos e medido na outra metade, nos dois sentidos.

| Selfie pelo fluxo inteiro | Antes | Depois |
|---|---|---|
| Com rosto e documento: aceita | 89% (173 de 194) | 100% (194 de 194) |
| O mesmo, com documento muito inclinado, perto ou longe: aceita | 82% (80 de 97) | 97% (94 de 97) |
| Com rosto e sem documento: aceita por engano | 19% (18 de 97) | 11% (11 de 97) |
| Com rosto e a mão vazia: aceita por engano | não medido | 4% (4 de 97) |

| Rosto achado (48 fotos por linha) | Antes | Depois |
|---|---|---|
| Luz normal | 96% | 100% |
| Luz de lado | 65% | 100% |
| Contra a luz | 96% | 100% |
| Escuro | 90% | 100% |
| Óculos escuros (desenhados) | 92% | 100% |
| Imagem sem rosto (falso positivo) | 0,5% (1 de 200) | 0,2% (1 de 529) |

Os que ainda passam sem documento têm no fundo um retângulo de verdade do tamanho de um cartão (quadro, tijolo, grade).

## Ninguém preso na câmera (23/12/2026)

- **Botões da recusa**: **Tentar de novo** fica por cima dos controles da câmera e inteiro também com o celular deitado. No
  computador, a recusa oferece ainda **Continuar no celular**, como no documento pessoal.
- **Três recusas seguidas** (`CaptureStuck.vue`, também no documento pessoal, por lado): embaixo do Tentar de novo, "Não está
  conseguindo?", com o fundo escuro como sugestão e o nome e o e-mail de quem enviou. A foto que não chegou ao servidor não
  conta, e a conta zera com a foto aceita. Captura, molduras e passos não mudam.
- **Dicas antes da câmera**: "Limpe a lente da câmera" abre a dica da luz, nas duas câmeras.
- **Webcam simples numa janela grande**: a folga do recorte cresce até o menor lado ter 380 px do vídeo (`MIN_SIDE` em
  `selfieCrop`; o servidor pede 360), sem mudar nada na tela.
- **Documento na outra mão**: um rosto de ao menos 25% da foto dentro da moldura do documento é o da pessoa
  (`FACE_IN_CARD`, a regra do servidor), e as molduras trocam de lado sozinhas.
- **Internet lenta**: a câmera abre sem esperar os pesos do detector, e a orientação do rosto entra quando eles chegam. Sem
  eles, a moldura do rosto não fica verde, e o botão libera em 3 s.
- **Moldura verde é foto aceita**: as duas só ficam verdes com o recorte que seria enviado nítido (`sharp`, as contas do
  servidor com um pouco mais de exigência); sem isso, "Segure firme…".

## A mesma luz para todos (23/12/2026)

A mesma luz mede menos num rosto de pele escura do que num de pele clara, então a claridade do rosto não serve de limite:
achado o rosto, a foto segue. Só volta a que está mesmo no escuro, pelo ponto claro da foto inteira (`LIGHT_MIN`) e por um
mínimo bem baixo no rosto (`SELFIE_FACE_LIGHT_MIN`). "Luz forte atrás de você" ficou só como dica ao vivo, com o rosto no
escuro. A nitidez é conferida junto com o desfoque, porque um rosto diante da parede lisa tem pouco detalhe mesmo em foco.

Conferido com 674 selfies desenhadas, com documento fictício (os 10 tons da escala Monk em 5 fundos e 3 luzes, acessórios,
distância, contraluz, foco e documento inclinado ou tapado), e 16 sem o rosto ou sem o documento:

| Selfie | Aceita |
|---|---|
| Cada um dos 10 tons | 15 de 15, na 1ª foto |
| Contra a luz | 9 de 9, na 1ª foto |
| Todas as cenas | 606 de 674 na 1ª foto e 652 até a 3ª |
| Com as duas molduras verdes | todas |
| Sem rosto, até a 3ª foto | nenhuma de 8 |

Ao mudar um limite da selfie, confira de novo com todos os tons: `tests/Feature/CameraCaptureTest.php` tem três deles, em luz
normal, meia luz e quarto escuro.

## Limitações conhecidas

- Limites calibrados com rostos sintéticos (testes) e uma foto real de referência; calibre com fotos reais pelas linhas
  "Documento pessoal recusado na assinatura." do log do app (`reason` `dark`, `no_face`, `face_small`, `face_dark`, `blur`,
  `no_document`, `no_face_no_document`, com `light`, `face` e `card`).
- Outro objeto retangular do tamanho de um cartão passa (cartão de banco, caderneta), como no documento pessoal: a
  conferência é só da forma. A selfie continua para a conferência humana.
- Os documentos da calibração foram postos nas fotos por computador. O corte (`CARD_MIN_SCORE`) deve ser revisto com as
  recusas reais do log (`card.score`).
- A leitura do texto do documento numa selfie raramente funciona (letras pequenas): o tipo costuma ficar o escolhido
  pela pessoa.

## Testes

`tests/Feature/TaxIdAndSelfieTest.php`: detector (rosto reto e inclinado em selfie desenhada com GD; nada sem rosto),
cartão inteiro, claro e inclinado contra tijolos, batente e folhagem, mensagens do que não foi identificado, selfie aceita, cifrada, nos Anexos, vista pelo remetente com registro (com OCR simulado lendo a CNH), recusas
(sem rosto, rosto pequeno, sem documento, escura) sem guardar nem registrar, aceita sem OCR e sem a moldura informada,
só o signatário da selfie envia a selfie (documento pessoal: 422 em `side`; link pessoal: 404), moldura e `meta`
malformados ignorados, nada muda depois de assinar (422 `envelope`), limite de 30 tentativas por hora (`rate_limit`, nada
guardado nem registrado), troca selfie → documento na correção descarta a foto, funcionalidade desligada (padrão
global) e funcionalidade do plano (desde 30/11/2026: fora do plano, cadeado com o plano mais barato; ajuste da conta desliga em Preparar, no envio e no
`GET /api/v1/account`, com o motivo "não está liberada para a sua conta."). A mesma luz para cada tom de pele, o foco suave,
a busca do rosto sem avisos do PHP e a página (webcam simples, documento na outra mão, detector que demora a baixar) ficam em
`tests/Feature/CameraCaptureTest.php` e `tests/Browser/camera.spec.ts` (`docs/modulos/auth-document.md` › Testes).

## Integridade

### Revisão do módulo (28/11/2026 01:46)

Revisados: `FeatureManager` (`BASE`, `enabled`, `enabledForAccount`, `forPlan`), `EnvelopeService` (`authOptions`,
`sendErrors`, `syncRecipients`, `duplicate`), `SendingCapabilities` (app do iPhone e `GET /api/v1/account`),
`SigningController::identityCapture`/`qrCode` e as rotas (`throttle`), `IdDocumentService` (`captureSelfie`,
`findCard`, `hintRect`, `store`, `forget`, `reject`), `FaceDetector`, `SigningService` (`finish`, `authenticate`,
`authState`, `assertCanAct`), `EnvelopeController` (`show`/`identityDocument`), `IdentityDocument`, `Recipient`
(`selfieEvidence`), `Trail` (`sealMethod`, `photo`), `pdf/certificate.blade.php` e, no frontend, `SelfieCapture.vue`,
`selfieCapture.ts`, `faceDetect.ts`, `Signing/Show.vue` (`finish`, `submitFinish`), `Envelopes/Show.vue` e
`Envelopes/Prepare.vue`.

Achados e correções:

1. **Miniatura antiga em "Selfie aceita"** (baixa, corrigido): depois de uma selfie aceita no computador, **Tirar de
   novo** com a câmera falhando levava a **Continuar no celular**. Quando a selfie nova chegava do celular, a janela
   voltava para **Selfie aceita** com a miniatura e o tipo da foto anterior, que o servidor já tinha substituído. O
   watcher de `photo` em `SelfieCapture.vue` só copiava a foto do servidor quando não havia nenhuma. Agora uma selfie
   com outra data substitui a mostrada e libera a miniatura antiga.
2. **Regra de funcionalidade de base sem teste** (baixa, corrigido): nenhum teste conferia que o ajuste de plano não
   desliga a selfie e que o ajuste da conta desliga em Preparar, no envio e no `GET /api/v1/account`, com o motivo que
   não fala em plano. Novo teste `test_selfie_is_a_base_feature_the_plan_never_switches_off_but_the_account_can`.

Observações sem correção (sem falha ativa):

- `EnvelopeService::authOptions()` confere `auth_selfie` pelo usuário logado (`feature()`), e não pelo usuário passado a
  `SendingCapabilities::forUser()`. Hoje todos os chamadores (página, API v1, app do iPhone, envio em massa) deixam
  esse usuário logado antes, então o resultado é o mesmo. Um chamador novo sem usuário logado veria só o padrão
  global.
- Com uma webcam de 640 × 480 numa tela grande, a moldura do rosto limitada a 500 px na tela pode gerar um recorte
  menor que os 360 px que o servidor exige (`small`). A câmera é pedida em 1920 × 1440, e o log de produção não foi
  consultado nesta revisão. Fica para conferir pelas recusas `small` do log antes de mudar a captura.

Sem problema encontrado: autorização e isolamento (link pessoal com `assertCanAct`, termo antes de guardar, fotos só
para o remetente ou um administrador, a foto presa ao próprio envelope, nunca no "acessar como", fora da API e dos
webhooks), modelos e duplicação sem copiar as fotos, validação do arquivo e da moldura enviada pelo navegador,
recusas fora da trilha, log só com medidas e a substituição sob trava.

Verificações executadas: `php artisan test` (848 passando, 1 ignorado; `TaxIdAndSelfieTest` com 14 testes),
`vue-tsc --noEmit`, `eslint resources/js`, `vendor/bin/pint --test` e `vite build`, todas passando.

Status: **íntegro**.

### Revisão do módulo (15/11/2026 14:24)

Revisados: rotas `signing.identity.store` e `signing.qrcode`, `SigningController::identityCapture`, `IdDocumentService`
(`captureSelfie`, `findCard`, `hintRect`, `store`, `reject`), `FaceDetector`, `SigningService` (`authenticate`,
`authState`), `EnvelopeService` (`authOptions`, `sendErrors`, `syncRecipients`), `EnvelopeController`
(`show`/`identityDocument`: só remetente ou administrador, nunca no "acessar como", documento preso ao envelope),
`Recipient`/`IdentityDocument`, a trilha (`pdf/certificate.blade.php`), `FeatureManager` (base em todos os planos) e, no
frontend, `SelfieCapture.vue`, `selfieCapture.ts`, `faceDetect.ts`, `idCapture.ts`, `Signing/Show.vue`,
`Envelopes/Show.vue` e `Envelopes/Prepare.vue`.

Achados e correções:

1. **Rubrica confirmada sem aparecer** (média, corrigido): com a selfie já aceita e a rubrica pendente, **Assinar**
   concluía direto e mandava `initials`, sem a janela com as iniciais. Agora abre `SelfieCapture` em **Selfie aceita**,
   com as iniciais e o botão final. O mesmo caso existe no documento pessoal, fora deste módulo: anotado em
   `docs/pendencias.md` para a revisão do `auth_document`.
2. **Duas fotos ao mesmo tempo davam erro 500** (baixa, corrigido): a selfie anterior era lida fora da transação; duas
   gravações simultâneas do mesmo signatário (computador e celular do "Continuar no celular") esbarravam no
   `unique(recipient_id, side)`. `store()` trava a linha do signatário e procura a anterior dentro da transação (vale
   também para a frente e o verso do documento pessoal, que usam o mesmo `store()`).
3. **Testes ausentes** (baixa, corrigido): sem cobertura para a selfie enviada por quem não usa a selfie, para moldura e
   `meta` malformados, para a captura depois de assinar e para o limite de tentativas. Dois testes novos em
   `TaxIdAndSelfieTest`.

Sem problema encontrado: autorização e isolamento (link pessoal com `assertCanAct`, termo antes de guardar, fotos só para
quem gerencia o envelope, fora da API, dos webhooks e do "acessar como"), validação do arquivo (tipo, 8 MB, até 4000 px
lidos do cabeçalho), moldura do navegador só como pista (`hintRect` recusa valores fora do quadro), recusas fora da trilha e
o log só com medidas.

Verificações executadas: `php artisan test` (661 passando, 1 ignorado; `TaxIdAndSelfieTest` com 13 testes), `vue-tsc
--noEmit`, `eslint resources/js`, `vendor/bin/pint --test`, `vite build` e `sanitize-evidence --check`, todas passando.

Status: **íntegro**.

### Implantação (12/11/2026)

Nenhuma revisão de módulo pela IA registrada ainda (documento criado na implantação). Verificado na implantação:
testes automatizados (`TaxIdAndSelfieTest`, 11 testes, e a suíte completa), vue-tsc, eslint, pint e a conferência na
demonstração isolada com câmera falsa (Chromium, 390 × 844 e 1440 × 900): orientação "Aproxime o celular do rosto" com
o rosto longe, "Segure o documento na moldura ao lado do rosto" sem documento e a recusa do servidor, "Tudo certo" com
os dois enquadrados, selfie aceita, assinatura concluída e a página Anexos da trilha.
