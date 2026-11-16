# Conversão DOCX → PDF — `docx_conversion`

Funcionalidade da área app (clientes). Com ela, quem envia carrega documentos de texto (DOC, DOCX, ODT, RTF e TXT na
tela; DOC e DOCX na API e no app do iPhone) e o ODSign converte para PDF antes de guardar. O PDF convertido é o
documento do envelope: dele saem as páginas, os tamanhos de página e o SHA-256 do original. O arquivo enviado fica
guardado ao lado (`documents.original_path`, download `original`). Sem a funcionalidade, a conta aceita só PDF e imagens
(JPG, JPEG e PNG), que não dependem dela.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `Envelopes/Prepare.vue` (Preparar, envelopes e modelos) | `docxEnabled` (de `EnvelopeController::prepare`) monta o `accept` do seletor (`.doc,.docx,.odt,.rtf,.txt` só com a funcionalidade) e o texto da área de envio ("PDF, imagens, DOCX · até 25 MB"). Um arquivo por requisição; o erro do servidor vai num toast com o nome do arquivo. |
| `POST /envelopes/{envelope}/documentos` → `DocumentController::store` (`documents.store`) | Só o remetente ou um administrador. Formatos `pdf` + `DocumentConverter::IMAGES` + (`feature('docx_conversion')` ? `DocumentConverter::OFFICE`), conferidos pelo conteúdo (`mimes`) **e** pela extensão do nome (`extensions`); até 10 arquivos de 25 MB. |
| `POST /api/v1/envelopes` → `Api\EnvelopeApiController::store` | `EnvelopeApiController::FILE_TYPES` + `doc`/`docx` só com `feature('docx_conversion', dono do token)`, pelo conteúdo e pelo nome. Arquivo recusado (422) ou armazenamento fora do ar (503): o rascunho pela metade é apagado. Contrato em `OpenApiSpec` (`files[]`) e `docs/openapi.yaml`. |
| `POST /api/app/envelopes` → `Mobile\EnvelopeController::store`; `GET /api/app/me` → `Mobile\AccountController::payload` | Mesma regra (`AccountController::FILE_TYPES` + `doc`/`docx`); `capabilities.file_types` diz ao app o que oferecer (`NewEnvelopeView.swift`). Nada fica salvo se algo falha. |
| `EnvelopeService::addDocument` | Converte (`DocumentConverter::toPdf`), lê as páginas (`PdfService::inspect`) e grava original e PDF. Falha de conversão ou PDF que não se lê viram erro de validação em `files` (nunca 500), nos três canais. |
| `App\Services\Pdf\DocumentConverter` | Escolhe o caminho pela extensão do nome: PDF → `PdfService::normalize` (qpdf); imagem → `imageToPdf`; texto (`OFFICE`) → Gotenberg (`GOTENBERG_URL`, `POST /forms/libreoffice/convert`) ou, sem ele, o LibreOffice local (`soffice`), e depois `normalize`. |
| Catálogo e site | `FeatureManager::CATALOG` (padrão ligado), `PlanCatalogSeeder` (desligada no Rubrica), `config/site.php` (comparativo e destaques do site). |
| Superadmin › Sistema | `SystemInfo` mostra se `GOTENBERG_URL` está configurada (`SystemPanel.vue`). |
| Central de ajuda | `envelopes/criar-envelope`, `solucao-de-problemas/problemas-com-arquivos`, `conta/funcionalidades-do-plano`, `integracoes/endpoints-da-api`. |

## Regras importantes

- **Formatos**: `DocumentConverter::OFFICE` = `doc, docx, odt, rtf, txt`, os mesmos do seletor de Preparar e da central
  de ajuda. Planilhas e apresentações (xls, xlsx, ppt, pptx) não são aceitas. A API e o app aceitam só `doc` e `docx`
  (contrato publicado e seletor do iPhone).
- **A funcionalidade vale em todos os canais**: tela, API v1 e app do iPhone conferem `docx_conversion` do usuário
  (usuário > conta > plano > global). Até 15/11/2026, a API aceitava DOC e DOCX sem conferir.
- **Conteúdo e nome**: o conversor escolhe o caminho pela extensão do nome, então a validação confere as duas coisas.
  Um PDF chamado `.docx` não chega ao conversor com a funcionalidade desligada, e um arquivo com conteúdo de outro
  formato não passa por PDF.
- **O nome digitado não sai do servidor nem vai ao disco**: o conversor recebe `documento.<ext>`; o nome do documento
  no envelope é o do arquivo com `.pdf`.
- **Falhas**: o conversor recusou ou devolveu algo que não é PDF → `DocumentConverter::FAILED` ("Falha ao converter o
  documento para PDF..."). Gotenberg fora do ar, ou nenhum conversor no servidor → `DocumentConverter::UNAVAILABLE` ("A
  conversão de DOCX para PDF está indisponível no momento..."). PDF que não se lê → "Não foi possível ler o arquivo
  ...". As mensagens não citam nomes internos (Gotenberg, variáveis do `.env`); o detalhe vai para o log (`Log::warning`).
- **Tempo limite**: 120 s por conversão (`DocumentConverter::TIMEOUT`), no Gotenberg e no LibreOffice local.
- **LibreOffice local** (só sem `GOTENBERG_URL`): roda sem shell (`Process` com a lista de argumentos), numa pasta
  temporária própria com o perfil dentro (`-env:UserInstallation`: duas conversões simultâneas com o perfil padrão
  falham) e `HOME` nela. A pasta, com a cópia do documento do cliente, é apagada no fim, com sucesso ou falha.
- Temporários: o PDF convertido e o normalizado são apagados por `addDocument` depois de lidos; só o original e o PDF
  final ficam no armazenamento de documentos (`DocumentStorage`).
- Documentos só mudam no rascunho, no modelo e na correção sem assinaturas (`assertDocumentsEditable`), antes de
  qualquer conversão.

## Testes

- `tests/Feature/DocxConversionTest.php`: conversão pelo Gotenberg (nome `documento.docx`, original guardado, SHA-256 do
  PDF), funcionalidade desligada (DOCX e PDF chamado `.docx` recusados, sem chamada ao conversor), só os formatos
  documentados, falhas sem nomes internos (erro HTTP, resposta que não é PDF, conexão recusada), PDF ilegível como 422,
  sem nenhum conversor, LibreOffice local (tempo limite, perfil próprio, pasta apagada no sucesso e na falha), API (a
  funcionalidade conferida, sem rascunho pela metade) e app do iPhone (`file_types`, a funcionalidade pelo conteúdo e
  pelo nome).
- Upload de PDF nos fluxos gerais: `EnvelopeFlowTest`, `S3StorageTest::test_upload_failure_shows_clear_error_and_creates_no_document`.

## Integridade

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

**Fora do código (para a equipe)**: a referência do produto do assistente (`resources/assistant/referencia`) é gerada do
código; rodar `php artisan assistant:reference` para ela pegar as mensagens novas. Falta o teste com um .docx real
contra o Gotenberg do Docker (`docs/pendencias.md`).

**Verificações executadas**: `php artisan test` (672 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Status**: íntegro.
