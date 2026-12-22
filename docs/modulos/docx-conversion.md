# Conversão DOCX → PDF — `docx_conversion`

Funcionalidade da área app (clientes). Com ela, quem envia carrega documentos de texto (DOC, DOCX, ODT, RTF e TXT na
tela; DOC e DOCX na API e no app do iPhone) e o ODSign converte para PDF antes de guardar. O PDF convertido é o
documento do envelope: dele saem as páginas, os tamanhos de página e o SHA-256 do original. O arquivo enviado fica
guardado ao lado (`documents.original_path`); o download "Documento original" é o PDF convertido. Sem a funcionalidade, a conta aceita só PDF e imagens
(JPG, JPEG e PNG), que não dependem dela.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `Envelopes/Prepare.vue` (Preparar, envelopes e modelos) | `docxEnabled` (de `EnvelopeController::prepare`) monta o `accept` do seletor (`.doc,.docx,.odt,.rtf,.txt` só com a funcionalidade) e o texto da área de envio ("PDF, imagens, DOCX · até 25 MB"). Um arquivo por requisição; o erro do servidor vai num toast com o nome do arquivo. |
| `POST /envelopes/{envelope}/documentos` → `DocumentController::store` (`documents.store`) | Só o remetente ou um administrador. Validação em `App\Support\DocumentUploads::validate`: formatos `pdf` + `DocumentConverter::IMAGES` + (`feature('docx_conversion')` ? `DocumentConverter::OFFICE`), conferidos pela extensão do nome (`extensions`) **e** pelo conteúdo (`mimes`); até 10 arquivos de 25 MB. As regras e as mensagens de cada arquivo (`rules()`, `messages()`) são as mesmas na API v1 e nos apps, uma de cada vez: formato, vazio, tamanho e conteúdo (22/12/2026). Word fora do plano: a mensagem diz o plano mais barato que o tem (`PlanLocks::sentence`, "Arquivos do Word fazem parte do plano X. ... Por enquanto, envie o documento em PDF."). |
| `Home.vue` (arquivo solto ou escolhido no Início) → `POST /envelopes` → `EnvelopeController::store` | O seletor usa `envelopeFileAccept(has('docx_conversion'))` (`resources/js/lib/envelopeFiles.ts`, o mesmo de Preparar); acima de 10 arquivos ou de 25 MB por arquivo, o aviso vem antes de subir. Um arquivo por requisição (22/12/2026): o primeiro que serve cria o envelope (`envelopes.store` em JSON, que devolve o endereço de Preparar) e os demais vão por `documents.store`. O que não entra vira um toast com o nome do arquivo, e os outros seguem. A mesma `DocumentUploads::validate` roda antes de criar o rascunho (só arquivos recusados: nada é criado). Falha depois de criado (conversão, PDF que não se lê, armazenamento): a pessoa segue para Preparar do rascunho com o erro e os arquivos que entraram. |
| `POST /api/v1/envelopes` → `Api\EnvelopeApiController::store` | `EnvelopeApiController::FILE_TYPES` + `doc`/`docx` só com `feature('docx_conversion', dono do token)`, pelo conteúdo e pelo nome. Arquivo recusado (422) ou armazenamento fora do ar (503): o rascunho pela metade é apagado. Contrato em `OpenApiSpec` (`files[]`) e `docs/openapi.yaml`. |
| `POST /api/app/envelopes` → `Mobile\EnvelopeController::store`; `GET /api/app/me` → `Mobile\AccountController::payload` | Mesma regra (`AccountController::FILE_TYPES` + `doc`/`docx`); `capabilities.file_types` diz ao app o que oferecer (`ios/ODSign/Features/Prepare`). Nada fica salvo se algo falha. |
| `EnvelopeService::addDocument` | Converte (`DocumentConverter::toPdf`), lê as páginas (`PdfService::inspect`) e grava original e PDF. Falha de conversão ou PDF que não se lê viram erro de validação em `files` (nunca 500), nos três canais. |
| `App\Services\Pdf\DocumentConverter` | Reconhece o PDF e a foto pelo conteúdo e o texto pela extensão do nome: PDF → `PdfService::prepare` (qpdf, com os campos e as anotações já dentro da página, `provas-do-envelope.md`); imagem → `imageToPdf`; texto (`OFFICE`) → Gotenberg (`GOTENBERG_URL`, `POST /forms/libreoffice/convert`) ou, sem ele, o LibreOffice local (`soffice`), e depois `prepare` (o Word com campos de formulário vira PDF com campos). |
| Catálogo e site | `FeatureManager::CATALOG` (padrão ligado), em todos os planos desde 23/11/2026, `config/plans.php` ("Incluído em todos os planos" no site). |
| Superadmin › Painel | `SystemInfo` mostra se `GOTENBERG_URL` está configurada (`SystemPanel.vue`). |
| Central de ajuda | `envelopes/criar-envelope`, `solucao-de-problemas/problemas-com-arquivos`, `conta/funcionalidades-do-plano`, `integracoes/endpoints-da-api`. |

## Regras importantes

- **Formatos**: `DocumentConverter::OFFICE` = `doc, docx, odt, rtf, txt`, os mesmos do seletor de Preparar e da central
  de ajuda. Planilhas e apresentações (xls, xlsx, ppt, pptx) não são aceitas. A API e o app aceitam só `doc` e `docx`
  (contrato publicado e seletor do iPhone).
- **A funcionalidade vale em todos os canais**: tela, API v1 e app do iPhone conferem `docx_conversion` do usuário
  (usuário > conta > plano > global). Até 15/11/2026, a API aceitava DOC e DOCX sem conferir.
- **Conteúdo e nome**: a validação confere os dois, e o conversor abre o arquivo pelo que ele é (22/12/2026): um PDF chamado
  `contrato.jpg` ou `contrato.docx` segue como PDF, e uma foto chamada `foto.pdf`, como foto. Só os formatos de texto vão
  pela extensão, e nenhum nome leva um arquivo ao conversor com a funcionalidade desligada.
- **Fotos e imagens** (`PdfService::imageToPdf`, 22/12/2026): numa folha A4, de pé como o celular mostra (orientação EXIF, por
  um giro no PDF). O JPEG e o PNG comum entram como vieram, sem abrir os pontos: a memória não cresce com a foto. Do JPEG saem
  só o lugar, o aparelho e os comentários que a câmera grava nele (`ImageMetadata`): o documento vai para todos os participantes. O PNG com
  transparência ou entrelaçado é redesenhado sobre o branco, com 300 pontos por polegada. Limites: 20.000 pontos de lado e, no
  PNG, 50 milhões de pontos, o que quem assina consegue abrir no celular. Imagem que não abre é recusada, nunca vira página em
  branco.
- **PDF protegido** (`PdfService::protection`, 22/12/2026): o que pede senha para abrir é recusado com o que fazer
  (`DocumentConverter::PROTECTED`). O que só não deixa editar, copiar ou imprimir entra, e Preparar avisa, embaixo do nome,
  que a restrição não vai para o documento assinado (`documents.restricted`, também no documento da API v1). O app não
  mostra o aviso: ele envia os arquivos junto com o envelope.
- **Arquivo incompleto** (`PdfService::isComplete`, 23/12/2026): o PDF ou a foto cortados no caminho (um download interrompido)
  são recusados (`PdfService::INCOMPLETE`). Eles ainda abrem, e o qpdf 12 remonta o PDF só com as páginas que chegaram, sem
  aviso; o qpdf 11 recusa. Por isso a conferência é pelo próprio arquivo, e não pela versão do qpdf.
- **O nome digitado não sai do servidor nem vai ao disco**: o conversor recebe `documento.<ext>`; o nome do documento
  no envelope é o do arquivo com `.pdf`.
- **Falhas**: o conversor recusou ou devolveu algo que não é PDF → `DocumentConverter::FAILED` ("Falha ao converter o
  documento para PDF..."). Gotenberg fora do ar, ou nenhum conversor no servidor → `DocumentConverter::UNAVAILABLE` ("A
  conversão de DOCX para PDF está indisponível no momento..."). PDF que não se lê → "Não foi possível ler o arquivo
  ...". As mensagens não citam nomes internos (Gotenberg, variáveis do `.env`); o detalhe vai para o log (`Log::warning`).
- **O que foi preenchido no Word fica no texto** (22/12/2026): o PDF sai sem campos de formulário (`exportFormFields=false` no
  Gotenberg, `ExportFormFields` no LibreOffice local). Com eles, o valor de um controle de conteúdo aparecia numa caixa por
  cima do texto vizinho.
- **Comentários do documento não chegam a quem assina** (22/12/2026): vêm na conversão como anotações do PDF, que a tela não
  mostra, e `PdfService::prepare` as tira (também dos PDFs enviados, com os anexos e as anotações ocultas). O arquivo enviado
  fica guardado como veio (`original_path`), e nenhum download o entrega.
- **Fontes** (22/12/2026): `docker/gotenberg/fontes.conf`, montado no contêiner, diz qual fonte da imagem usar no lugar das do
  Word que ela não tem (Aptos e Calibri Light → Carlito, Segoe UI e Tahoma → Noto Sans, Verdana → DejaVu Sans…). Sem ele, o
  LibreOffice troca todas por uma com serifa. Mudou o arquivo: `docker compose up -d --force-recreate gotenberg`.
- **Tempo limite**: 120 s por conversão (`DocumentConverter::TIMEOUT`), no Gotenberg e no LibreOffice local.
- **LibreOffice local** (só sem `GOTENBERG_URL`): roda sem shell (`Process` com a lista de argumentos), numa pasta
  temporária própria com o perfil dentro (`-env:UserInstallation`: duas conversões simultâneas com o perfil padrão
  falham) e `HOME` nela. A pasta, com a cópia do documento do cliente, é apagada no fim, com sucesso ou falha.
- **O conversor não busca nada fora do arquivo** (22/12/2026): imagem ou estilo que o documento só cita por endereço (comum
  em contratos gerados por outros sistemas, com um pedaço em HTML dentro) não entra no PDF, e a pessoa vê isso em Preparar; a
  imagem que está dentro do arquivo entra como sempre. No Docker, o `gotenberg` tem as opções `LIBREOFFICE_DENY_*` e fica na
  rede `conversao`, sem saída e sem porta publicada, só com o `app`, a `queue` e o `scheduler` (serviço novo que converta
  documento precisa entrar nela); no LibreOffice local, o processo roda com o proxy numa porta fechada.
- Temporários: o PDF convertido e o normalizado são apagados por `addDocument` depois de lidos; só o original e o PDF
  final ficam no armazenamento de documentos (`DocumentStorage`).
- Documentos só mudam no rascunho, no modelo e na correção sem assinaturas (`assertDocumentsEditable`), antes de
  qualquer conversão.

## Testes

- `tests/Feature/DocxConversionTest.php`: conversão pelo Gotenberg (nome `documento.docx`, original guardado, SHA-256 do
  PDF), funcionalidade desligada (DOCX e PDF chamado `.docx` recusados, sem chamada ao conversor), Word fora do plano
  (frase com o plano, em Preparar e no Início, sem criar nada, PDF segue aceito), arquivo do Word solto no Início
  (convertido; falha leva a Preparar com o erro), só os formatos documentados, falhas sem nomes internos (erro HTTP,
  resposta que não é PDF, conexão recusada), PDF ilegível como 422, sem nenhum conversor, LibreOffice local (tempo
  limite, perfil próprio, pasta apagada no sucesso e na falha, nova tentativa única no código 81), API (a funcionalidade
  conferida, sem rascunho pela metade) e app do iPhone (`file_types`, a funcionalidade pelo conteúdo e pelo nome).
- `tests/Feature/UploadedFilesTest.php`: o conteúdo acima do nome, a foto de pé nas oito orientações, imagem grande,
  transparente ou com defeito, o arquivo incompleto e o PDF com senha ou só com restrição.
- `tests/Feature/WordConversionTest.php`: um `.docx` de verdade pelo conversor de verdade (controle de conteúdo, comentário e
  fontes). Roda no CI (job "Documento do Word pelo conversor"); aqui, com o contêiner no ar e
  `GOTENBERG_TEST_URL=http://127.0.0.1:3000`. Nos outros lugares, é ignorado.
- Arquivo solto no Início com PDF: `EnvelopeUxTest::test_dropping_a_file_on_home_starts_the_envelope_and_a_blank_draft_is_discarded`.
- Upload de PDF nos fluxos gerais: `EnvelopeFlowTest`, `S3StorageTest::test_upload_failure_shows_clear_error_and_creates_no_document`.

## Integridade

### Revisão de 28/11/2026 02:23 — status: íntegro

**Escopo**: `DocumentConverter`, `DocumentUploads`, `EnvelopeService::addDocument`, `DocumentController::store`,
`EnvelopeController::store` (arquivo solto no Início) e `prepare`, `Api\EnvelopeApiController::store`,
`Mobile\EnvelopeController::store`, `SendingCapabilities`, `PlanLocks`, `FeatureManager`, `Prepare.vue`, `Home.vue`,
`envelopeFiles.ts` e os testes. Isolamento: o caminho no armazenamento usa a conta do envelope, e `documents.store`
confere o remetente ou o administrador (o envelope de outra conta não resolve: `TenantIsolationTest`).

**Achados**

1. (média) Arquivo do Word solto no Início (`EnvelopeController::store`) com a conversão que falha (ou PDF que não se
   lê): `addDocument` lança `ValidationException`, que não é `RuntimeException`, então o `catch` não a pegava. A pessoa
   voltava ao Início com o erro e o rascunho já criado (com os arquivos anteriores) ficava escondido nos Rascunhos.
2. (baixa) O Início não conferia os 25 MB por arquivo antes de subir (Preparar confere): acima do limite do corpo, o
   proxy responde 413 e o aviso seria uma página de erro, não a mensagem do arquivo.
3. (baixa) O seletor de arquivo do Início não era limpo depois do envio: escolher o mesmo arquivo de novo, depois de um
   erro, não disparava nada.
4. (baixa) Sem teste: a frase do Word fora do plano ("Arquivos do Word fazem parte do plano X..."), o arquivo do Word no
   Início e a nova tentativa do LibreOffice local no código 81 (perfil recém-criado). A documentação não citava o Início
   nem `DocumentUploads`.

**Correções**

- `EnvelopeController::store`: `ValidationException` de `addDocument` leva a Preparar do rascunho com o erro (flash
  `error`, o mesmo caminho que já valia para o armazenamento fora do ar), com os arquivos que entraram.
- `Home.vue`: aviso de "arquivo acima de 25 MB" antes de subir e o seletor limpo no fim de cada envio.
- Testes novos em `DocxConversionTest`: `test_word_dropped_on_home_is_converted_and_a_failure_opens_the_draft_with_the_error`,
  `test_word_outside_the_plan_says_which_plan_has_it_and_is_not_converted` (com `TestPlans`) e
  `test_local_libreoffice_runs_again_once_when_it_only_created_the_profile` (12 testes no arquivo).
- Esta página: pontos de entrada com o Início e `DocumentUploads`, e a lista de testes.

**Fora do código (para a equipe)**: segue pendente o teste com um .docx real contra o Gotenberg do Docker
(`docs/pendencias.md`).

**Verificações executadas**: `php artisan test` (856 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`.

**Status**: íntegro.

### Revisão de 15/11/2026 14:49 — status: íntegro

**Achados**

1. (alta) A API v1 (`POST /api/v1/envelopes`) aceitava DOC e DOCX sem conferir a funcionalidade `docx_conversion`:
   conta sem a conversão no plano convertia pela API.
2. (alta) A validação conferia só o conteúdo (`mimes`), mas o conversor escolhe o caminho pela extensão do nome: um PDF
   chamado `.docx` ia ao Gotenberg mesmo sem a funcionalidade (tela, API e app).
3. (média) Falhas viravam erro 500: Gotenberg fora do ar (`ConnectionException` não é `RuntimeException`), PDF ilegível
   (exceção do FPDI no `inspect`) e, na API e no app, qualquer falha de conversão. Na API, o rascunho pela metade ficava
   nos Rascunhos.
4. (média) LibreOffice local sem tempo limite (`shell_exec`), com o perfil padrão (conversões simultâneas falham) e
   deixando em /tmp a pasta com a cópia do documento do cliente.
5. (média) O servidor aceitava xls, xlsx, ppt e pptx, que a tela, o app e a central de ajuda não oferecem nem
   documentam (pendência registrada em `docs/pendencias.md`).
6. (baixa) Mensagens com nomes internos na tela ("Gotenberg 500", "configure GOTENBERG_URL"); resposta "ok" do
   conversor que não era PDF só falhava depois, como erro genérico.
7. (baixa) API e app com as mensagens padrão do framework (em inglês) para formato e tamanho; o nome digitado pelo
   cliente ia ao conversor e ao disco temporário.

**Correções**

- `DocumentConverter`: `OFFICE` com os formatos documentados; Gotenberg com a conexão tratada, a resposta conferida
  (`%PDF`) e o arquivo como `documento.<ext>`; LibreOffice local por `Process` (sem shell), com 120 s, perfil e `HOME`
  na pasta própria, que é apagada no fim; mensagens `FAILED`/`UNAVAILABLE` sem nomes internos, detalhe no log.
- `EnvelopeService::addDocument`: falha de conversão e PDF ilegível viram erro de validação em `files`.
- `DocumentController::store`, `Api\EnvelopeApiController::store` e `Mobile\EnvelopeController::store`: `mimes` +
  `extensions` e mensagens em português; a API passou a conferir `docx_conversion` (`EnvelopeApiController::FILE_TYPES`)
  e apaga o rascunho também quando a falha é de validação.
- Contrato da API (`OpenApiSpec`, `docs/openapi.yaml`) e a central de ajuda (`endpoints-da-api`,
  `problemas-com-arquivos`, `funcionalidades-do-plano`); `docs/pendencias.md`; comentário no `accept` de `Prepare.vue`.
- Testes novos: `tests/Feature/DocxConversionTest.php` (9 testes).

**Fora do código (para a equipe)**: falta o teste com um .docx real
contra o Gotenberg do Docker (`docs/pendencias.md`).

**Verificações executadas**: `php artisan test` (672 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Status**: íntegro.
