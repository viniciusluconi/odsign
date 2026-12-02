# Trilha de assinaturas, downloads e provas do envelope concluído

A trilha de assinaturas anexada ao PDF final, o comprovante, os downloads da conclusão, o carimbo do tempo (FreeTSA) e o
selo eletrônico ICP-Brasil da operadora. Integrações: [../integracoes/freetsa.md](../integracoes/freetsa.md) e
[../integracoes/selo-icp-brasil.md](../integracoes/selo-icp-brasil.md).

## Integridade

### Revisão de 22/11/2026 21:16 — ÍNTEGRO

- O reprocessamento podia reabrir uma prova já emitida quando a solicitação havia lido uma falha antes de a fila terminar. `ProofManager::retry` agora condiciona a atualização à conta e à situação atual no banco. O teste usa uma instância desatualizada e confere que o hash e o número de chamadas à TSA são preservados.
- O selo conferia o hash registrado na prova e no envelope. `SealService::sealEnvelope` agora também calcula o SHA-256 do PDF armazenado antes de selar o comprovante. O teste altera os bytes e confirma que a prova falha e o comprovante anterior continua disponível.
- A verificação pública incluía visualizadores na lista de assinaturas. `VerifyController` agora usa os tipos de signatário definidos em `Recipient`. Um teste cobre signatário, visualizador e destinatário de cópia.
- Mensagens de exceções inesperadas da fila podiam chegar ao histórico da prova e ao ZIP. Os jobs agora gravam uma mensagem genérica para essas exceções. O teste simula uma falha de armazenamento e verifica o texto persistido.
- O download `combined` só funcionava para o remetente. `ProofPackage::combined` agora atende também o link do signatário e a API v1, com ZIP quando há prova emitida e o PDF de `signed` nos demais casos. O contrato OpenAPI e os testes dos downloads acompanham a mudança.

- O `LEIA-ME.txt` inseria o nome do PDF entre aspas duplas nos comandos de verificação. Ao copiar um comando, o shell podia interpretar caracteres do nome fornecido pelo remetente. O pacote agora protege cada argumento com `escapeshellarg` e usa caminhos relativos iniciados por `./`. O teste de ponta a ponta passou com apóstrofo, espaço e cifrão no nome e conferiu os comandos e os bytes do PDF e do carimbo dentro do ZIP.

**Pontos de entrada.** `CompletionService` publica o contrato e registra as provas. `IssueTimestamp` e `SealCompletionCertificate` processam cada prova, e `proofs:sweep` recupera pendências. `Envelopes/Show.vue` permite baixar os arquivos e reprocessar pelo POST `/envelopes/{envelope}/provas/{kind}/reprocessar`, limitado a 20 solicitações por minuto e sujeito à permissão de gerenciamento. `Signing/Show.vue` usa `/assinar/{token}/baixar/{kind}`. A API exige o escopo `documents:read` em `/api/v1/envelopes/{envelope}/documents/{kind}`. `Verify.vue` consulta o hash por GET e recebe o PDF por POST em `verificar.odsign.com.br` (`routes/verify.php`; o `APP_URL/verificar` antigo redireciona para lá).

**Verificações.** A suíte PHP passou com 838 testes aprovados, 14.028 asserções e um teste ignorado. Os testes de provas usaram a PKI e a TSA de desenvolvimento com HTTP simulado. `ApiReferenceTest` conferiu a cópia do contrato OpenAPI. Pint, `vue-tsc --noEmit`, ESLint e build de produção passaram.

## Envelope concluído excluído (02/12/2026)

Qualquer envelope pode ser excluído, inclusive concluído (exclusão definitiva, `docs/modulos/envelopes-send.md`): sai
com o contrato final, a trilha, o comprovante, o carimbo do tempo, o selo e todos os arquivos do armazenamento; o ODSign
não guarda cópia. A confirmação avisa isso e sugere baixar o documento assinado e a trilha completa antes. Depois da
exclusão, a verificação pública (`VerifyController`, pelo código, pelo SHA-256 ou pelo arquivo) não encontra mais o
envelope; o PDF já baixado continua verificável fora do ODSign pelo carimbo do tempo e pelo selo que leva dentro.

## Trilha de assinaturas e downloads da conclusão

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

A assinatura vai para a trilha de assinaturas no modelo A4 da identidade visual v2 (`docs/identidade-visual/11-assinatura-e-evidencias/modelo-pdf`; DomPDF em `resources/views/pdf/certificate.blade.php` com `mode` `trail`, selo em `pdf/partials/selo.blade.php`, dados em `App\Support\Trail`; SVG só por `Trail::svg`, que troca os arcos por curvas de Bézier (`App\Support\SvgPath`: a php-svg-lib descarta o arco com dx = −dy e o símbolo saía cortado); página 1 documento e assinaturas, depois histórico e certificação, anexos em página nova; "Página X de Y" e "Y desta trilha" desenhados pelo `PdfService` sobre marcadores `data-numero`; medidas em px do modelo, valendo exatas com `fontHeightRatio` 1/1,21 (Inter, de `resources/fonts`, desde 27/11/2026); `TrailSampleTest` com `TRAIL_SAMPLE_OUT=<pasta>` grava um exemplo para comparar), anexada ao fim do PDF final antes do SHA-256; o mesmo layout com as provas de integridade é o comprovante (só no ZIP). Nas páginas do documento a TCPDF desenha o carimbo do envelope como "selo em linha" e o selo nos campos de assinatura, com a Inter convertida para a TCPDF (`resources/fonts/tcpdf`, registrada por `App\Services\Pdf\PdfFont`); as fontes do arquivo enviado não mudam. Downloads da conclusão: `signed` (documento + trilha, os bytes do SHA-256), `original` e `package` (trilha completa .zip), em `ProofPackage`; o `signed` se chama `<nome do documento original sem a extensão>-ODSign.pdf` (com vários, o primeiro; `ProofPackage::signedName`, o .tsr com o mesmo nome; decisão de 17/11/2026, quando também saiu o "Assine:" do nome sugerido do envelope, que agora é só o nome do primeiro documento sem a extensão) e os downloads da conclusão levam o `Content-Disposition` de `App\Support\Downloads::disposition` (nome em UTF-8 no `filename*`, reserva sem acentos no `filename`, que o app do iPhone só usa sem o outro).

## Provas do envelope concluído

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Provas do envelope concluído: carimbo FreeTSA (RFC 3161, `App\Services\Proofs\TimestampService`/`Timestamp\FreeTsa`, só o SHA-256 binário sai, 1 requisição/s por IP via `EgressThrottle`, inclusive o teste) sobre o contrato final e selo eletrônico ICP-Brasil da operadora (certificado SE-S ou e-CNPJ A1, chave em software; `SealService`, PAdES com PA_PAdES_AD_RB v1.3) sobre o documento assinado (na conclusão, `SealService::sealDocument` como última operação antes do SHA-256; se falhar, conclui sem e a trilha diz só "eletronicamente") e sobre o comprovante; a marca ICP-Brasil (`resources/brand/icp-brasil`) só aparece com a opção `icp_brand` do Selo (desligada por padrão: o uso exige autorização expressa do ITI, Res. CG ICP-Brasil 82/2010, art. 4º, § 2º) e nunca com credencial de desenvolvimento; participantes nunca assinam com ICP-Brasil; tabela `envelope_proofs` (uma de cada por envelope, `subject_sha256` = `final_sha256`), filas `IssueTimestamp`/`SealCompletionCertificate`, `proofs:sweep`. PFX e senha só pelo `SealVault` (nunca em tela, log, auditoria ou fila). Contrato final em caminho endereçado pelo conteúdo (`final-{sha16}.pdf`). Com prova emitida o download `combined` é ZIP. Na página do envelope, a situação do carimbo e do selo fica só na aba Detalhes (`ProofStatus`, com Reprocessar); o cartão Provas da lateral saiu em 02/12/2026, e o cartão Documentos mostra cada arquivo com o nome (ou a dica) e o ícone de baixar à direita. Testes com a PKI fictícia `DevPki` (raiz de desenvolvimento só fora de produção). Detalhes: `docs/integracoes/freetsa.md`, `docs/integracoes/selo-icp-brasil.md`.
