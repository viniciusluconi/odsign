# Trilha de assinaturas, downloads e provas do envelope concluído

A trilha de assinaturas anexada ao PDF final, o comprovante, os downloads da conclusão, o carimbo do tempo (FreeTSA, com a DigiCert de reserva) e o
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

## Conclusão pela fila (22/12/2026)

A última assinatura grava só ela mesma e responde. Montar o documento assinado, a trilha, o selo e o comprovante leva de segundos
a minutos (50 pessoas com fotos, 10 a 20 s de processador; 400 páginas digitalizadas, mais) e saiu dos processos do site:

- **`App\Jobs\CompleteEnvelope`** (fila `default`): pedido por `EnvelopeService::activateRoutingOrder` quando não falta mais
  ninguém e, para o que se perder, por `envelopes:process-schedules`, de hora em hora. Um por envelope (`ShouldBeUnique`), 4
  tentativas (30 s, 2 min e 10 min) e até 300 s cada. Quem assinou vê "Finalizando o documento…", que se atualiza sozinho. O
  envelope que não conclui, até por falta de memória, não segura os outros nem a rotina; esgotadas as tentativas, a equipe recebe
  o aviso de job com falha e a rotina pede de novo.
- **Nunca conclui duas vezes.** `CompletionService::claim` trava o envelope e só o primeiro grava o documento final, a trilha, o
  evento e as provas; o arquivo do outro é apagado.
- **`App\Jobs\AnnounceCompletion`**: os avisos (quem assinou, cópias, remetente, webhook e sino) entram na fila na mesma transação
  da conclusão, porque a fila é uma tabela do mesmo banco: ou os dois ficam gravados, ou nenhum. Repetido depois de uma falha,
  pula quem já tem `copy_sent` na trilha.
- **Memória.** O selo assina e confere o PDF sem copiá-lo inteiro várias vezes (`PadesSigner`, `PadesVerifier`): 142 MB de
  documentos usam 353 MB, dentro dos 512. Os documentos de um envelope somam até 100 MB (`EnvelopeService::MAX_TOTAL_MB`, nos três
  canais); acima disso, a mensagem pede para dividir em mais de um envelope.
- **Dois processos de fila** (`queue` e `queue-fast`, `docs/instalacao.md`): um deles nunca pega trabalho demorado.

Testes: `CompletionQueueTest`.

## Envelope concluído excluído (02/12/2026)

Qualquer envelope pode ser excluído, inclusive concluído (exclusão definitiva, `docs/modulos/envelopes-send.md`): sai
com o contrato final, a trilha, o comprovante, o carimbo do tempo, o selo e todos os arquivos do armazenamento; o ODSign
não guarda cópia. A confirmação avisa isso e sugere baixar o documento assinado e a trilha completa antes. O PDF já
baixado continua verificável fora do ODSign pelo carimbo do tempo e pelo selo que leva dentro.

Desde 23/12/2026, da exclusão (de um envelope ou da conta inteira) ficam **só o SHA-256 do documento assinado e a data da conclusão**
(`erased_documents`, `App\Models\ErasedDocument`), sem envelope, conta nem nome. Quem assinou e leva o PDF verdadeiro à verificação
pública, pelo arquivo, pelo hash ou pelo endereço do comprovante, lê "Documento concluído no ODSign", com a data e que quem enviou
excluiu o envelope, em vez de "não encontrado ou alterado". O comprovante de um envelope excluído não é reconhecido, e o que foi excluído
antes disso continua sem resposta. O registro fica por 10 anos da conclusão, como diz a Política de
privacidade, e não diz nada sobre ninguém (`model:prune`).

## O que a pessoa vê é o que fica no documento assinado (22/12/2026)

O documento final é montado importando o conteúdo de cada página (FPDI), e o que o leitor desenha por cima da página fica
de fora dele. Um valor de R$ 250.000,00 preenchido num campo de formulário aparecia na tela de assinatura e sumia do
documento assinado. Desde 22/12/2026, `PdfService::prepare` deixa cada PDF pronto já no envio, e a tela de assinatura mostra
o mesmo arquivo que vai para o documento final:

- **Campos preenchidos, textos, marcações, carimbos e desenhos** (anotações) entram na página pelo qpdf
  (`--flatten-annotations=screen`: só o que aparece na tela; as ocultas e as só de impressão ficam de fora).
- **Campo ou marcação sem desenho** (programa que preenche o formulário e deixa o desenho para o leitor):
  `App\Services\Pdf\PageAnnotations` escreve a aparência antes, com a Arial do ODSign, numa atualização incremental do
  arquivo. A que o próprio qpdf gera corta o texto de várias linhas e perde o alinhamento.
- **Camada desligada** no arquivo (rascunho, versão anterior) fica de fora, como na tela: o arquivo é regravado sem ela pelo
  Ghostscript. O carimbo ou o campo ligado a uma camada desligada também, e o que a regra de um grupo de camadas esconde mesmo com
  elas ligadas.
- **Caixa de seleção e botão de opção:** vale o desenho que o arquivo escolhe (`/AS`), como em todos os leitores, mesmo que o valor
  do campo diga outra coisa; sem a escolha, ou quando ela não é o nome de nenhum desenho (o LibreOffice grava assim a opção com
  acento), o do valor. A caixa que vem sem desenho fica com o contorno dela, também vazia; o botão de opção, quando o arquivo diz
  como ele é (`/MK`). No envelope que estava em curso, vale sempre o que a tela mostrou.
- **Retângulo e círculo com cor, sem a espessura escrita**, têm contorno de 1 ponto, como em quase todos os leitores. No envelope
  que estava em curso, só quando a tela o mostrou.
- **Bit "invisível"** (`/F 1`): só esconde um tipo de anotação que o leitor não conhece. O campo e o carimbo com ele ficam.
- **Comentários, anexos, anotações e campos ocultos**, que a tela não mostra, saem do arquivo no envio. Também os arquivos embutidos
  no próprio PDF, mesmo os citados só numa página, num campo ou na estrutura. Não é uma limpeza completa: propriedades do arquivo e
  dados de formulário que não têm lugar na página podem continuar nele.
- **Links para fora** continuam funcionando, em todas as páginas (também nas giradas e recortadas): os de site, e-mail e telefone
  (`OdsFpdi::links`), com o contorno que tinham; o escrito sem o http (`www.`) ganha o `http://`. O que não é endereço (uma variável do modelo que ficou sem trocar) fica só com o texto. Links internos
  (sumário), marcadores e anexos do PDF não vão para o documento final.
- **Conteúdo em trechos**: o qpdf junta o conteúdo de cada página num trecho só. O FPDI ignora em silêncio o trecho que não
  consegue abrir ou que passa de 32 MB, e a página sairia incompleta.
- **Montagem no envio** (23/12/2026, `PdfService::inspect`): o arquivo é montado como no documento assinado, até o último byte. O que
  não dá para montar é recusado ali, e não depois de todos assinarem.
- O que não pode ser levado inteiro (formulário dinâmico do Adobe, valor com ideograma ou emoji sem desenho, servidor sem o
  qpdf) é recusado no envio, com o que fazer: imprimir em PDF e enviar o arquivo novo.

Envelopes enviados antes disso e ainda abertos guardam o arquivo como veio: `renderFinal` o prepara na conclusão, só com o que a
tela mostrou (`asShown`). **Documento já concluído não muda.**

`tests/Feature/DocumentInvariantTest.php` é a invariante do documento: desenha cada página do arquivo enviado, da tela e do
documento final com o Ghostscript e compara ponto a ponto. Tudo o que aparecia continua aparecendo, e tudo o que o ODSign
acrescenta cai em espaço em branco. `INVARIANT_OUT=<pasta>` grava os PDFs para conferir com os olhos. Um tipo novo de página
ou de anotação entra em `difficultPages()`.

## Carimbo e rubrica nunca por cima do conteúdo (23/12/2026)

O carimbo do envelope e as rubricas só são desenhados em espaço em branco. Onde não há, a página fica como veio, e a trilha diz:
"Sem espaço em branco nas páginas 2 e 5, o número do envelope fica só na trilha de assinaturas" e, em cada pessoa, "…a rubrica fica só
na trilha de assinaturas". Os números são os das páginas do documento assinado (com vários documentos, a contagem segue).

- **Onde cabe:** `PdfService::room`. O carimbo tenta o canto esquerdo do pé da página, um pouco abaixo e acima, e o canto direito; na folha
  estreita (cupom), a linha encolhe até 60%. Sem espaço em branco (rodapé com imagem ou faixa de cor), ele vai por cima, sobre fundo
  branco, no lugar que cobre menos desenho (`PageInk::cover`), e nunca sobre texto, linha ou campo do documento. As rubricas tentam a margem direita, a esquerda e, juntas, as duas; se só parte cabe, saem
  as das primeiras pessoas, e as outras ficam na trilha. Nunca encolhem.
- **O que é espaço em branco:** `PageInk`, com a página desenhada pelo Ghostscript. Um tom só, claro, sem nada em cima: um fio ou um texto
  cinza-claro já conta como conteúdo, e o papel escuro de uma digitalização também. O que não deu para ler (servidor sem o
  Ghostscript, página que passou do tempo) nunca conta como em branco.
- **Antes do envio:** Preparar mostra, na linha do documento, as páginas sem espaço e o que fica só na trilha, já com o número de
  pessoas que rubricam (`documents.room`, guardado em cache por documento). Nos apps e na API não há aviso: vale a trilha.
- **Comprovante:** repete a trilha, pelo que a conclusão guardou no evento "completed" (`no_room`). Envelope já concluído não muda.

`DocumentInvariantTest` confere A6, folha cheia, digitalizada clara e escura, cupom de 80 mm e paisagem, com 1, 10 e 50 pessoas.

## Documento original e SHA-256 original (22/12/2026)

O **SHA-256 original** impresso na trilha e mostrado na tela, na API (`original_sha256`) e nos apps é o do arquivo baixado em
**Documento original**, por qualquer caminho (tela, link de quem assina, API, app e pacote): `sha256sum` do arquivo dá o mesmo
número. Quem fixa o arquivo é o envio (`ProofPackage::keepOriginal`):

- **Um documento:** o PDF guardado (`documents.sha256`), o mesmo que a página de assinatura mostra e que vai na conversa da
  assinatura pelo WhatsApp.
- **Vários:** os PDFs juntados na ordem do envelope pelo qpdf, sem refazer as páginas (`PdfService::merge`), e guardados em
  `original-{documentos}-{sha16}.pdf`. Todo download sai com esses bytes. Sem o qpdf, as páginas são importadas uma a uma, e o
  arquivo guardado continua sendo o mesmo.
- **Correção:** com os mesmos documentos, o número não muda; com documento trocado, o original passa a ser o conjunto novo. O arquivo
  juntado de antes sai assim que um documento é retirado, mesmo que a correção não seja enviada.

Por que não o arquivo do computador de quem enviou: ele pode ser um Word ou uma foto, ou trazer comentários, camadas desligadas e
propriedades que quem assina não viu. O original que vale como prova é o PDF mostrado a quem assinou; o arquivo como veio fica
guardado (`documents.original_path`), sem download, e o `LEIA-ME.txt` do pacote diz que ele tem outro SHA-256.

**PDF que já tem assinatura digital (23/12/2026).** Montar o documento assinado muda o arquivo, e a assinatura digital que veio nele deixa
de valer. O envio reconhece esses PDFs (`PdfService::isDigitallySigned`, `documents.digitally_signed`), Preparar avisa na linha do
documento, e a página do envelope oferece **Arquivo com a assinatura digital**: os bytes enviados, só para quem gerencia o envelope
(`documents.uploaded`), com o download no histórico. O Documento original continua sendo o PDF que quem assina viu. Os documentos
enviados antes disso não têm a marca.
Os documentos guardados antes de 22/12/2026 ainda têm essas partes no arquivo: elas saem na hora de entregar, na página de quem
assina e no envelope novo feito de um modelo assim (`PdfService::delivered`, 23/12/2026).

Antes, o número era o de uma junção feita na hora do envio e jogada fora, que não correspondia a arquivo nenhum. O envelope que
estava em curso recebe o número certo na conclusão. **O já concluído fica como está**: o número impresso nele não muda, e o
`LEIA-ME.txt` explica a diferença. Teste: `OriginalDocumentTest`.

## O histórico conta o que aconteceu (22/12/2026)

Vale para a trilha em PDF, a tela, a API e os apps. Quem grava é o `AuditLogger`; quem escreve a linha é `Trail::describe`.

- **Quem agiu.** Pela página de assinatura (`signing.*`), é sempre o destinatário, com o nome, o e-mail e o IP dele. A sessão do
  ODSign aberta no mesmo navegador não conta: pode ser de outra pessoa, até de outra conta. Nos registros de antes que levaram a
  sessão, a tela e a API mostram o destinatário (`Presenter::audit`), e a trilha imprime o IP. Na assinatura pelo WhatsApp não há IP:
  quem chama o webhook é o servidor da Meta.
- **O que valia na hora.** O registro do convite guarda a participação, a forma de envio e a de autenticação
  (`Recipient::invitationTerms`), e o do envio, o prazo. Uma correção muda o envelope, não o que já aconteceu; o prazo novo aparece
  na linha "corrigido e reenviado", e o convite de quem saiu continua lá. Registro antigo, sem esses dados, só é completado se a
  pessoa não foi corrigida depois.
- **Celular** sempre parcialmente oculto na trilha, também o de antes da correção e o de quem saiu.
- **Downloads** entram no histórico por qualquer caminho: tela, link, API e app (`source` diz qual). Exibir na página não conta.
- **Nome da ação** em `AuditEvent::ACTION_LABELS`, de onde também sai a lista do contrato da API: ação nova sem nome reprova
  `TrailHistoryTest`.

## Comprovante: sempre reconhecido e com a situação de verdade (22/12/2026)

- **Verificação pública.** O SHA-256 de cada comprovante entregue fica em `envelope_certificates` (`CompletionCertificate::remember`,
  no download e no pacote), e a verificação o reconhece pelo arquivo ou pelo hash, com o selo ou sem ele (`result.sealed`). A
  migração registrou os dos envelopes já concluídos, só lendo os arquivos. Com o envelope excluído, o registro sai junto.
- **Carimbo e selo.** O comprovante sai na conclusão, com as provas ainda na fila. Quando elas são emitidas ou falham de vez e não há
  selo a caminho, ele é gerado de novo (`CompletionCertificate::refresh`, chamado no fim de cada prova), cada versão no próprio
  arquivo (`comprovante-{sha16}.pdf`). O selado já sai com a situação do carimbo e nunca é regravado, nem o dos envelopes
  concluídos antes (`certificate.pdf`).
- **Documento original.** A verificação também reconhece o "SHA-256 original", o único hash que a trilha imprime (23/12/2026), dos
  envelopes concluídos, pelo arquivo ou pelo hash (`match` `original`, com `valid` falso). Quem cola o número da trilha lê "Documento
  concluído no ODSign", com o envelope, a data e a quantidade de assinaturas, para comparar com a trilha. Quem envia o arquivo
  original lê que ele está sem as assinaturas. Assunto e nomes não aparecem: quem tem o original não tem, por isso, o assinado. Com
  o mesmo arquivo em mais de um envelope (envio em massa, modelo), não aparece nenhum deles. A trilha diz, embaixo do número, que ele
  é do documento antes das assinaturas. Com o envelope excluído, o original deixa de ser reconhecido.
- **Documento assinado** é sempre o contrato final como foi gravado, que é o que se verifica. Nos envelopes concluídos até
  12/11/2026, a trilha não está dentro dele: vem no comprovante, na Trilha completa.
- **Nome do arquivo:** `<envelope>-comprovante.pdf` ou `<envelope>-comprovante-selado.pdf`, igual no download e no pacote.
- **PDF acima de 25 MB** (`VerifyController::uploadLimit`, o limite de verdade do servidor): a página calcula o SHA-256 no navegador e
  confere só por ele, sem enviar o arquivo; o carimbo e o selo aparecem como foram registrados. O pacote em `.zip` volta com a
  explicação de que os PDFs estão dentro dele.
- **Horas** no fuso da trilha (o de quem enviou), com ele escrito ao lado da data de conclusão.

Testes: `Proofs/CompletionCertificateTest` e `VerifyPageTest`.

## Trilha com muita gente e textos compridos (22/12/2026)

- **Todos aparecem, com o nome inteiro**, e nada sai da folha: palavra comprida quebra (`overflow-wrap: anywhere` nas células de
  texto), e o IPv6, o QR Code e a assinatura ficam no lugar.
- **Título.** O nome do documento, ou os nomes quando cabem em duas linhas. Com vários documentos de nome comprido
  (`Trail::LONG_LIST`), o título é o assunto, a lista numerada vem embaixo em 9 px, e o histórico diz "[10 documentos]".
- **Papel** (locador, fiador, testemunha…) no bloco de cada assinatura, além da linha do histórico.
- **Título nunca sozinho no pé da página:** cada um vai num bloco `.keep` com o primeiro item dele. O DomPDF não segue
  `page-break-after` no título.
- **Acento separado da letra** (nome de arquivo do Mac, texto colado dele) vira uma letra só em todo texto que chega
  (`ComposeAccents`, `Text::nfc`) e de novo ao montar a trilha, para o que já estava gravado: a Arial não desenha o acento sozinho.

- **Emoji e letra que a Arial não tem** (23/12/2026, `PdfFont::drawable`): ficam de fora em toda a trilha, no comprovante, no nome da
  rubrica e no campo de nome, em vez de um quadradinho. O nome guardado e o das telas não mudam. Quando nada do nome sobra, a pessoa
  aparece pelo e-mail ou pelo celular. Preparar avisa embaixo do nome, pelo mesmo conjunto de letras (`PdfFont::pattern`).

- **Rubrica com o primeiro nome** (23/12/2026, no lugar das iniciais; `Recipient::initialsText`): "Fabio", na Ms Madi, no mesmo
  espaço de antes (27 × 22 pt; o nome encolhe até caber em 27 × 10). Outra pessoa que rubrica o envelope com o mesmo primeiro nome:
  a primeira letra e o último sobrenome, "F Moura" ("Í Castro Filho", com o Filho, Neto ou Júnior junto). Quem já rubricou continua
  com o que confirmou, mesmo que uma correção ponha outra pessoa com o nome dela. Embaixo do nome, "ID C1041B..." (os 6 primeiros
  caracteres do ID que a trilha mostra inteiro) e a data. Letra que a Ms Madi não tem: o nome sai na Arial.
- **Logotipo e fonte** (23/12/2026): logotipo do cabeçalho em cinza escuro (`odsign-horizontal-grafite.svg`), um pouco maior; no
  carimbo das páginas, a linha fica a 20 pt da borda de baixo (antes, 24). Tudo em `Arial, Helvetica, sans-serif`, menos o nome da rubrica.

- **Trilha enxuta** (23/12/2026): `Trail::history` junta, embaixo da linha da assinatura, as etapas de quem assinou (termo, CPF, fotos,
  código, rubrica), cada uma com o seu horário e, quando é outro, o seu IP; e, embaixo do convite, o envio pelo celular. Etapa refeita,
  código errado, correção e recusa ficam na própria linha, e o total de eventos conta todos. O **comprovante** traz um registro por
  linha. Frente, verso e selfie saem lado a lado com um título só; a rubrica só diz a data quando não foi junto com a assinatura; e a
  validade jurídica é um parágrafo.

`TrailLayoutTest` confere tudo isso letra a letra, pela posição no PDF, com 1, 10, 32 e 50 pessoas, 1.000 eventos com IPv6, dez
documentos e nomes de 1 a 200 letras; `TRAIL_LAYOUT_OUT=<pasta>` grava os PDFs para olhar.

## Trilha de assinaturas e downloads da conclusão

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

A assinatura vai para a trilha de assinaturas em A4, minimalista desde 02/12/2026 (antes, o modelo da identidade visual v2 em `docs/identidade-visual/11-assinatura-e-evidencias/modelo-pdf`, que ficou como referência histórica; DomPDF em `resources/views/pdf/certificate.blade.php` com `mode` `trail`, dados em `App\Support\Trail`; SVG só por `Trail::svg`, que troca os arcos por curvas de Bézier (`App\Support\SvgPath`: a php-svg-lib descarta o arco com dx = −dy e o símbolo saía cortado); tudo em sequência, sem quebra de página forçada: documento, assinaturas, histórico, validade jurídica e anexos, só sem partir um item no meio (nos anexos, as fotos do documento pessoal em colunas de 317 px e até 150 px de altura; a foto única do Flow do WhatsApp um pouco maior, até 440 × 220 px, com "fotografado pela câmera do WhatsApp", 12/12/2026); sem caixas, fundos nem o selo com moldura, linhas finas só entre os itens; todo endereço é link (verificação, QR, validar.iti.gov.br, Termos de Uso, Lei 14.063/2020 e MP 2.200-2/2001 no Planalto, FreeTSA no comprovante), e o `PdfService` importa as anotações de URI das páginas da trilha para o documento assinado (`importPage(..., importExternalLinks: true)`; sem isso o FPDI copiava só o conteúdo e os links sumiam); "Página X de Y" e "Y desta trilha" desenhados pelo `PdfService` sobre marcadores `data-numero`; medidas em px, valendo exatas com `fontHeightRatio` 2048/2288 (Arial, de `resources/fonts`, desde 02/12/2026); `TrailSampleTest` com `TRAIL_SAMPLE_OUT=<pasta>` grava um exemplo para comparar, com campo de assinatura e rubricas, e confere os links no documento assinado), anexada ao fim do PDF final antes do SHA-256; o mesmo layout com as provas de integridade é o comprovante (só no ZIP). Nas páginas do documento a TCPDF desenha o carimbo do envelope numa linha só, sem moldura nem símbolo ("ODSign · Envelope … · Verifique em verificar.odsign.com.br", com o endereço como link), a assinatura nos campos com "Assinado eletronicamente · ID …" embaixo e as rubricas na margem lateral, uma por linha numa coluna estreita (27 pt, a 7 pt da borda), sem moldura nem fundo e só no espaço em branco da página (22/12/2026, `PdfService::initialsSlots` com o `PageInk`, que desenha as páginas em cinza com o Ghostscript: margem direita, depois a esquerda, depois as duas; sem lugar, a rubrica fica só na trilha, desde 23/12/2026; documentos já concluídos não mudam), com a Arial convertida para a TCPDF (`resources/fonts/tcpdf`, família `odsarial`, registrada por `App\Services\Pdf\PdfFont`); as fontes do arquivo enviado não mudam. Downloads da conclusão: `signed` (documento + trilha, os bytes do SHA-256), `original` e `package` (trilha completa .zip), em `ProofPackage`; o `signed` se chama `<nome do documento original sem a extensão>-ODSign.pdf` (com vários, o primeiro; `ProofPackage::signedName`, o .tsr com o mesmo nome; decisão de 17/11/2026, quando também saiu o "Assine:" do nome sugerido do envelope, que agora é só o nome do primeiro documento sem a extensão) e os downloads da conclusão levam o `Content-Disposition` de `App\Support\Downloads::disposition` (nome em UTF-8 no `filename*`, reserva sem acentos no `filename`, que o app do iPhone só usa sem o outro).

## Provas do envelope concluído

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Provas do envelope concluído: carimbo do tempo (RFC 3161, FreeTSA e, quando ela falha ou está desligada, DigiCert se ligada; `App\Services\Proofs\TimestampService`/`Timestamp\TimestampAuthority`, só o SHA-256 binário sai, 1 requisição/s por IP via `EgressThrottle`, inclusive o teste) sobre o contrato final e selo eletrônico ICP-Brasil da operadora (certificado SE-S ou e-CNPJ A1, chave em software; `SealService`, PAdES com PA_PAdES_AD_RB v1.3) sobre o documento assinado (na conclusão, `SealService::sealDocument` como última operação antes do SHA-256; se falhar, conclui sem e a trilha diz só "eletronicamente") e sobre o comprovante; a marca ICP-Brasil (`resources/brand/icp-brasil`) só aparece com a opção `icp_brand` do Selo (desligada por padrão: o uso exige autorização expressa do ITI, Res. CG ICP-Brasil 82/2010, art. 4º, § 2º) e nunca com credencial de desenvolvimento; participantes nunca assinam com ICP-Brasil; tabela `envelope_proofs` (uma de cada por envelope, `subject_sha256` = `final_sha256`), filas `IssueTimestamp`/`SealCompletionCertificate`, `proofs:sweep`. PFX e senha só pelo `SealVault` (nunca em tela, log, auditoria ou fila). Contrato final em caminho endereçado pelo conteúdo (`final-{sha16}.pdf`). Com prova emitida o download `combined` é ZIP. Na página do envelope, a situação do carimbo e do selo fica só na aba Detalhes (`ProofStatus`, com Reprocessar); o cartão Provas da lateral saiu em 02/12/2026, e o cartão Documentos mostra cada arquivo com o nome (ou a dica) e o ícone de baixar à direita. Testes com a PKI fictícia `DevPki` (raiz de desenvolvimento só fora de produção). Detalhes: `docs/integracoes/freetsa.md`, `docs/integracoes/selo-icp-brasil.md`.
