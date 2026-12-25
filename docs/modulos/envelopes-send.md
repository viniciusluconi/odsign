# Envelopes: Preparar, envio, assinatura e correção (`envelopes.send`)

O fluxo de envio e de assinatura: a tela Preparar (documentos, destinatários, forma de envio e de autenticação), o envio,
a página de assinatura, a correção com assinaturas, os modelos, o envio em massa e os links curtos. A trilha de
assinaturas, os downloads e as provas ficam em [provas-do-envelope.md](provas-do-envelope.md); o documento pessoal e a
selfie, em [auth-document.md](auth-document.md) e [auth-selfie.md](auth-selfie.md).

## Pontos de entrada

- **Funcionalidade** `envelopes.send` (de base, `FeatureManager::BASE`): o portão `send` (`AppServiceProvider`) exige o
  perfil que envia (`User::canSend`: administrador, remetente ou Superadmin) e a funcionalidade. As telas escondem o
  envio do Visualizador e de quem está sem a funcionalidade (`has('envelopes.send')` no Início, Envelopes, Modelos e Contatos).
- **Rotas web** (`routes/web.php`): `envelopes.store` (rascunho, com arquivos soltos no Início ou com um contato),
  `envelopes.prepare` (tela Preparar), `envelopes.update` (salvar; `send` salva e envia; `close` guarda ou descarta o
  rascunho vazio), `envelopes.send`, `envelopes.resend`, `envelopes.void`, `envelopes.correct`,
  `envelopes.correct.cancel`, `envelopes.recipients.remind`, `envelopes.recipients.link`, `envelopes.sign-now`,
  `envelopes.duplicate`, `documents.store|reorder|destroy`.
- **API v1** `POST /api/v1/envelopes` (com `send`) e `POST /api/v1/envelopes/{id}/send` (`EnvelopeApiController`);
  **app do iPhone** `POST /api/app/envelopes/{id}/send` (`Mobile\EnvelopeController`).
- **Telas**: `Pages/Envelopes/Prepare.vue`, `Show.vue` e `Index.vue`; o "Assinar" também no `Home.vue`.
- **Serviços**: `EnvelopeService` (rascunho, documentos, destinatários, `sendErrors`, `send`, `activateRoutingOrder`,
  reenvio, lembrete, correção, anulação, cópia), `BulkSend` e o job `SendEnvelopeBatch` (envio em massa),
  `ContactBook::remember` (agenda depois do envio; no envio em massa, a opção **Adicionar as pessoas aos contatos** do
  lote vale para cada destinatário e a ligação copiada do modelo só fica se ainda é a pessoa, `docs/modulos/contacts.md`),
  `Notifier::invitation` (convites).

## Regras importantes

- Só o remetente e os administradores da conta alteram, enviam, corrigem ou anulam (`authorizeManage`); ver, copiar e
  baixar seguem a visibilidade da lista (`Envelope::visibleTo`). O isolamento entre contas vem do tenant
  (`BelongsToAccount`), e os contatos e destinatários informados são sempre conferidos na conta ou no envelope.
- O envio confere tudo antes (`sendErrors`) e conta no limite do mês (a correção não conta de novo). A troca para
  "enviado" é atômica e fica na mesma transação da gravação: o mesmo envelope sai uma vez só, sem trilha nem webhook
  `envelope.sent` em dobro (23/11/2026). O limite do mês é conferido de novo dentro dela, com a conta travada: dois envios
  ao mesmo tempo com um só no saldo não passam os dois. O mês é o civil de Brasília (`Dates::monthStart`, 22/12/2026).
- **Situações finais** (22/12/2026): concluído, recusado, anulado e expirado não mudam mais. Assinar, recusar, anular,
  corrigir, expirar e concluir travam a linha do envelope e releem a situação antes de gravar (`Envelope::lockStatus`): vale
  quem chegou primeiro, e o outro recebe a mensagem certa. A assinatura e o registro dela na trilha entram na mesma
  transação, e o segundo toque em Assinar não assina de novo. A mesma trava protege destinatários e documentos: o pedido de
  envio que chega duas vezes não troca quem já foi convidado.
- **Recusar é só de quem assina** (23/12/2026), aprova ou testemunha (`Recipient::signs`): a recusa encerra o envelope de
  todos. Quem só visualiza ou recebe uma cópia não vê o Recusar em Outras ações, e o servidor não aceita
  (`SigningService::decline`).
- **O prazo vale o dia inteiro** (22/12/2026): as mensagens dizem só a data, e o envelope aceita assinatura até o fim desse
  dia em Brasília (`Envelope::deadline`), também nos enviados antes.
- **O link diz o que houve** (22/12/2026): em curso, ele vale enquanto der para assinar, sem validade própria; prazo
  prorrogado na correção vale para o link que a pessoa já tem. Anulado ou expirado, ele abre a página com a situação e sem
  acesso ao documento (`SigningService::showsDocument`): quem recebe pelo celular não tem outro aviso. Concluído, vale 30
  dias (`CompletionService::LINK_DAYS`; o e-mail diz até quando) e depois diz a quem pedir a cópia.
- **Correção esquecida** (23/12/2026): enquanto as correções não são enviadas, ninguém assina e o envelope não expira nem lembra
  ninguém. Depois de 2 dias, quem enviou recebe um aviso no sino, uma vez por correção (`envelope.correction_waiting`).
- **Correção** (22/12/2026): trocar, incluir, retirar ou reordenar documento fica na trilha e impede desistir da correção.
  Outra pessoa no mesmo cartão (nome, e-mail, celular, forma de envio, tipo ou ordem diferentes) começa do zero: aceite do
  termo, desenho, rubrica, o que digitou nos campos, CPF, fotos e anexos são de quem estava antes. O valor, a data e a cidade
  que vieram nas variáveis da API são do contrato e continuam (23/12/2026). Acerto de acento ou maiúscula no nome não apaga
  nada, e só o nome trocado mantém o link. A correção que o servidor recusa ao enviar não grava nada.
  Cada correção enviada avisa de novo quem está na vez, então são até 5 por hora em cada envelope
  (`EnvelopeService::CORRECTIONS_PER_HOUR`, 23/12/2026); depois disso, o envio é recusado sem gravar nada e a tela, que continua
  com o que a pessoa mudou, diz a partir de que hora enviar.
- **Acentos** (22/12/2026): nome de arquivo do Mac e texto colado dele podem trazer o acento separado da letra. Todo texto que chega
  (tela, API, apps, planilha do envio em massa e nome de arquivo) é gravado com os dois juntos (`ComposeAccents`, `Text::nfc`),
  menos a senha: separado, ele vira um quadradinho na trilha, e a busca não acha o nome.
- **A pessoa só assina o que leu** (22/12/2026): a página manda em cada ação a versão que está mostrando
  (`SigningService::version`, no cabeçalho `X-Signing-Version`: os documentos na ordem, o papel, a rubrica e os pedidos a
  ela). Se o remetente corrigiu depois, o servidor recusa (`assertShown`) e a página abre de novo na versão atual, com o
  aviso (`useSigningVersion`). O aceite do termo, o desenho e a rubrica dados antes saem quando o documento, o papel ou a
  rubrica muda; o CPF, as fotos e os arquivos enviados continuam. Mudança só de prazo ou mensagem não interrompe ninguém.
  Os apps assinam por esta mesma página. Rota nova de ação na página: resolver o link por `SigningController::acting`.
  Celular ou e-mail corrigido: o código que saiu para o contato antigo deixa de valer, e o documento aberto com o código do
  número antigo pede o do novo.
- **Assinar** (página do envelope, lista, Início e iPhone) só com o envelope em curso (`sent`/`delivered`) e na vez da
  pessoa: anulado, expirado, recusado ou em correção, o destinatário continua "Enviado", mas o botão não aparece e o
  `envelopes.sign-now` volta com o aviso (23/11/2026). O
  Início confere a vez na própria consulta, como a pasta "Aguardando você" e o contador do menu (28/11/2026).
- **Corrigir** (`envelopes.correct`) pede o portão `send`, como enviar as correções: quem gerencia mas não envia (o
  remetente que virou Visualizador) não abre a correção, que pausaria as assinaturas sem poder ser enviada, e o menu ⋮
  esconde a ação (`EnvelopeActions.ts`) (28/11/2026).
- Na correção, quem já assinou fica como está também na conferência de Preparar (`validate()` pula os cartões
  travados), como no servidor (`sendErrors` só confere a autenticação dos pendentes) (28/11/2026).
- Arquivos: até 10 por envelope, 25 MB cada e 30 MB no mesmo pedido (22/12/2026). As telas enviam um arquivo por pedido; a
  API e os apps, todos juntos, e recebem os três limites em `capabilities` (`max_files`, `max_file_mb`, `max_total_mb`) e o
  413 com o motivo (`docs/instalacao.md` › Limites do envio).
- **Imagens enviadas** (22/12/2026): quem abre imagem no servidor usa `App\Support\Raster`, que confere as medidas no
  cabeçalho antes (até 50 megapixels, o que cabe na memória de um processo): assinatura, rubrica, foto do documento pelo
  WhatsApp, foto do perfil e PNG enviado como documento. A foto JPEG entra no PDF sem ser aberta, com qualquer resolução de
  câmera; o PNG com transparência sai sobre o branco e a no máximo 300 dpi. A assinatura e a rubrica são guardadas em até
  800 × 400 pixels, com a transparência (nos PDFs elas saem em no máximo 317 × 70).
- Limites dos destinatários iguais nos três canais (tela, API v1 e iPhone): até 50 por envelope, `routing_order` de 1 a
  50 e e-mail de até 190 caracteres (28/11/2026).
- **Pesquisa e listas** (22/12/2026): `Envelope::matching` é a pesquisa da lista, do cabeçalho, dos apps e do atendimento: o
  assunto e o nome de quem está no envelope como em Contatos (`NameSearch`: todas as palavras, em qualquer ordem, sem
  diferença de acentos), o e-mail e o ID. Toda lista paginada termina a ordem pelo `id`: sem o desempate, o PostgreSQL
  repete e pula registros entre as páginas quando vários têm a mesma data. O filtro de categorias e o nome do envio em massa
  mostram só o que a pessoa pode abrir. Testes em `tests/Feature/ListsAndSearchTest.php`.
- **Planilhas CSV** (22/12/2026): a lista de envelopes e os Relatórios exportam todos os envelopes do filtro, na ordem da
  tela e lidos de 500 em 500 (`EnvelopeCsv`), com o e-mail ou o celular de cada pessoa. Toda planilha do app sai por
  `App\Support\Csv`: ponto e vírgula, UTF-8 com BOM e um apóstrofo antes do texto que o Excel leria como fórmula (número
  continua número). Os Relatórios contam os dias no horário de Brasília. Testes em `SpreadsheetExportTest`.
- **Celular de outro país** (22/12/2026): o que a pessoa digita passa uma vez só por `Phone::normalize`, que precisa do "+".
  O número já guardado (dígitos com o DDI) vai por `Phone::stored` na cópia e nos envios: lido de novo, viraria brasileiro.
  O celular de quem usa a conta segue a mesma regra: o formulário lê, o modelo guarda com `Phone::stored`, e o campo já
  preenchido mostra o de outro país com o "+" (`phoneFieldValue`, `resources/js/lib/phone.ts`).

## Excluir (exclusão definitiva, 02/12/2026)

- Acabaram a Lixeira, o **Restaurar** e o **Desfazer**: **Excluir** (um por vez, `envelopes.destroy`, ou em lote,
  `docs/modulos/bulk-actions.md`) apaga de vez, com confirmação antes dizendo que não dá para desfazer. Serviço central:
  `App\Services\Erasure::envelope` (por `EnvelopeService::destroy`).
- Qualquer envelope pode ser excluído, inclusive concluído: sai com documentos, destinatários, campos, trilha, provas
  (carimbo do tempo e selo) e todos os arquivos do armazenamento; o ODSign não guarda cópia. A confirmação avisa isso e
  sugere baixar antes. Em curso (`sent`, `delivered`, `correct`) continua exigindo anular antes.
- Limite do mês: excluir um envelope enviado **não** devolve o envio ao saldo. Fica só a conta e a data do envio em
  `deleted_envelope_sends` (`App\Models\DeletedEnvelopeSend`), somada por `App\Support\EnvelopeQuota` (Preparar, envio,
  uso do plano e avisos de 80% e 100%) e limpa pelo `model:prune` quando o mês já não conta.
- Saem junto (22/12/2026, `App\Services\PersonalTraces`): o celular e os textos das mensagens de WhatsApp e SMS, os códigos
  pedidos pelos destinatários, os avisos do sino, as entregas de webhook e as pessoas da linha do envio em massa, que passa a
  dizer **Envelope excluído**. No log de atividades ficam só quem excluiu, o começo do código do envelope e quando. O convite
  que ainda esperava na fila do WhatsApp ou do SMS não sai mais.
- API v1: o envelope excluído deixa de existir (404); `deleted` (sempre `false`) e `deleted_at` (sempre `null`) seguem
  só pela compatibilidade. O que o sistema do cliente já recebeu pelo webhook não muda; aqui, a entrega que ainda estava
  saindo (a da anulação, por exemplo) espera uma hora antes de ser apagada.
- Usuário excluído: os envelopes, modelos e pastas dele passam para quem excluiu ou, no Superadmin, para o
  administrador ativo da conta (`Erasure::user`).
- O que é excluído só volta pelo backup do banco e do armazenamento (`docs/backup.md`).

## Preencher com IA (11/12/2026)

Por escolha de quem envia, a IA da Anthropic lê o documento e preenche só quem assina (nome, e-mail, celular e papel,
com o CPF lido no cartão), com os campos dela destacados para conferir antes de enviar. Desde 24/12/2026, a cada documento
adicionado Preparar pergunta numa janela se a IA preenche (**Preencher com IA** ou **Preencher manualmente**), e o botão da
página saiu. Só no
rascunho (nem no modelo nem na correção); nunca apaga nem troca quem já está na lista; a forma de envio sai das regras
do preenchimento manual. Falhou, a tela segue como sempre. Grátis em todos os planos, com até 1,5 vez o limite de
envelopes em leituras por mês; o administrador desliga para a conta em Configurações › Dados da empresa. Ligado em
11/12/2026 com a Política 2.17; aparece com a chave da Anthropic na integração. Detalhes: [`docs/integracoes/anthropic.md`](../integracoes/anthropic.md).

## Envio padrão e Aceite via WhatsApp (12/12/2026)

Sem janela de escolha (a "Como a pessoa vai assinar?", com um cartão por canal e o interruptor Preencher com IA, saiu no
mesmo dia, por decisão do dono). Cada modo tem a sua entrada:

| Entrada | Como |
|---|---|
| **Enviar documento** (menu lateral, Início, Envelopes, primeiros passos) e os arquivos arrastados ou escolhidos no Início | Envio padrão, pelo link pessoal: cria o envelope (com os arquivos, quando há) e abre Preparar, sem a Assinatura pelo WhatsApp. |
| Item **Aceite via WhatsApp** do menu lateral, logo abaixo de Envelopes, com o ícone oficial do WhatsApp do tamanho e na cor dos outros itens (`.ods-nav-mark`) | Desde 12/12/2026 abre a página **Aceite via WhatsApp** (`/aceite-via-whatsapp`, `WhatsAppAcceptController`, `Pages/Envelopes/WhatsApp.vue`, `can:send`): a apresentação num cartão (texto e vantagens à esquerda, a área de envio do app à direita) e o **Como funciona** em três passos; o documento solto ou escolhido nela (um só, até 16 MB, `WhatsAppSigning::MAX_BYTES`) cria o envelope com `mode=whatsapp` e abre Preparar já nele, só com o aceite pelo WhatsApp e o documento pessoal (tudo no chat, pelo Flow; CPF obrigatório). O item fica marcado na página e enquanto Preparar estiver aberto num envelope desse modo. Pela disponibilidade (`WhatsAppSigning::availability`, `code` no prop `sendModes`): funcionalidade `whatsapp_signing` desligada ou ação não pronta, o item some; fora do plano, cadeado com o plano ("No plano X"); sem mensagens de WhatsApp no plano ou o mês esgotado, a página abre com a área de envio desativada e o aviso do motivo (Ver planos para o administrador). |
| **Preencher com IA** | A pergunta de Preparar ao adicionar um documento, nos dois modos (`docs/integracoes/anthropic.md`). |

`EnvelopeController::store` recebe `mode` (`link` ou `whatsapp`): barra o WhatsApp indisponível e mais de um arquivo
nele, e grava `envelopes.sign_mode = whatsapp`. `App\Services\SendModes` só diz a disponibilidade de cada modo
(`users.send_choice`, a memória da janela, ficou sem uso). Cada modo mostra em Preparar só as formas dele (ajuste do
dono, 12/12/2026, para não confundir):

| Modo | Em Preparar |
|---|---|
| Aceite via WhatsApp (`sign_mode = whatsapp`) | Aviso "Aceite via WhatsApp" em destaque no topo (`UiAlert prominent`, acima dos documentos) e um documento só. Quem assina recebe só pelo WhatsApp e tem só a **Assinatura pelo WhatsApp** (sempre marcada) e o **Documento pessoal** (opcional: uma foto do documento no Flow, `docs/integracoes/whatsapp.md`); também nas sugestões da IA e nos rascunhos salvos antes (`fitWaMode`). Sem "Sou o único signatário" nem "Incluir-me" (você assina pelo WhatsApp como os demais). Quem só recebe cópia ou visualiza segue com as formas de envio de sempre. No servidor, `EnvelopeService::sendErrors` barra quem assina sem a Assinatura pelo WhatsApp, e as regras dela continuam as de `WhatsAppSigning::errors`. |
| Envio padrão | As formas de sempre, sem a Assinatura pelo WhatsApp (só aparece já marcada, num rascunho antigo, para dar para desmarcar). A API continua aceitando `whatsapp_sign`. |

O Início, Envelopes e Contatos seguem com os botões de sempre.

## O que a pessoa digita em Preparar (23/12/2026)

- **Salvar ou enviar que não deu certo**: sem internet, com o servidor fora ou com a sessão vencida, Preparar continua na tela
  com tudo o que foi digitado. Com a sessão vencida, o servidor responde só o aviso (`ErrorPage::keepsScreen`), que abre o
  login em outra aba; as outras ações seguem levando ao login.
- **O rascunho se guarda sozinho** (23/12/2026, `useDraftSave`, `PUT /envelopes/{id}/rascunho`): pouco depois de cada mudança e
  ao voltar, recarregar ou fechar a aba, com o que estiver pela metade, sem erro na tela e sem registro na trilha. O cabeçalho
  diz só **Salvo** ou **Não salvo** (sem internet, com o servidor fora ou a sessão vencida; tenta de novo sozinho). Vale só
  para o rascunho: na correção de um envelope enviado e no modelo, nada é gravado sem a pessoa mandar.
  - Duas abas: cada uma manda a versão do rascunho que tem (`DraftVersion`), e a que ficou para trás não grava, avisa e oferece
    **Recarregar**. A mesma aba continua mesmo que a resposta anterior não tenha chegado.
    `prepare` calcula a versão **antes** de ler os dados: a tela montada no meio de outro salvamento é recusada ao gravar, em vez
    de apagar o que a outra guardou.
  - O pedido de quem fecha a aba (`keepalive`) sempre chega no navegador da pessoa. Num teste do Playwright com `route`, ele
    se perde com a aba: `unrouteAll` antes de fechar (`tests/Browser/rascunho.spec.ts`).
  - O que faltava guardar ao sair fica na própria aba (`sessionStorage`), até o servidor confirmar; quem volta pelo histórico do
    navegador recebe a tela de novo do servidor, e não a de antes.
  - Enviar, Guardar e fechar e Descartar esperam o pedido a caminho. Com o nome sendo digitado, espera a pessoa sair do campo.
    Com **Sou o único signatário** recém-marcado, a lista de antes continua guardada até a pessoa sair da tela.
- **Guardar e fechar** aceita o contato pela metade: o rascunho e o modelo ficam como a pessoa os deixou, e a conferência é do
  envio. `Recipient::phone` só guarda o número inteiro; o pela metade fica em `phone_draft`, que só Preparar lê. Na correção,
  cada mudança entra na trilha de um envelope já enviado: o contato pela metade volta.
- **Excluir um documento** pede confirmação, com o nome do arquivo (23/12/2026): sai na hora e não volta.
- **Definir a ordem de assinatura** numera a lista como ela está, depois de quem já assinou. Os números já postos ficam, também
  ao desmarcar e marcar de novo; o mesmo número é assinar junto.
- **Sou o único signatário**: desmarcar devolve a lista como estava.
- **Erros**: cada um fica com a pessoa dele ao remover ou reordenar. Com 50 pessoas, Adicionar destinatário fica indisponível e
  diz o limite.

## Modelos

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Modelos são `envelopes` com `is_template = true` (reusa a tela Preparar). Destinatário de modelo usa `role_name`.

Modelos em detalhe (pontos de entrada, quem cria, usa, edita e exclui, usos e a integridade):
`docs/modulos/templates.md`. Criar, duplicar, usar e "Salvar como modelo" pedem o portão `send` (28/11/2026).

## Envio sem campos, formas de autenticação e CPF

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Envio sem campos: Preparar tem "Forma de envio" (WhatsApp por padrão quando disponível, senão e-mail, 08/12/2026) e "Forma de autenticação" (Link pessoal por padrão; a indisponível não aparece, 08/12/2026) lado a lado e o botão do topo "Enviar para assinatura" salva e envia (`update` com `send`; quem envia e tem a primeira vez de assinar, por "Sou o único signatário" ou **Incluir-me**, segue direto para a página de assinatura pelo link para compartilhar; fechar um rascunho em que nada foi feito apaga-o, sem "Rascunho salvo"; soltar o arquivo no Início cria o envelope já com ele, `envelopes.store` com `files`, mesma regra de `App\Support\DocumentUploads`); a tela de campos saiu do fluxo (`envelopes.editor` só redireciona; os campos de envelopes antigos e da API ficam no `EnvelopeService::syncFields`, e a rota web `envelopes.fields` saiu em 18/11/2026). Várias formas de autenticação por destinatário desde 28/11/2026: a lista em `recipients.auth_methods` (JSON, nulo com uma só) e a principal, a primeira etapa, em `recipients.auth_method`; `Recipient::normalizeAuth` põe na ordem das etapas (`AUTH_ORDER`: desenho, documento, selfie, código), tira o link quando há outra forma e deixa um código por pessoa; a assinatura (`SigningService::authenticate`) confere todas, e a página de assinatura as pede em sequência, com o código por último (as câmeras antes do fim dizem "Continuar"); a API v1 aceita `auth_methods[]` e devolve `auth_methods`. Cada forma em `recipients.auth_method` (`link` link pessoal, só o acesso pelo link + "Confirmar e assinar" | `signature` assinatura na tela, só desenhada | `email` código de 6 dígitos por e-mail na hora de assinar, `EmailCodes`/`email_codes`, enviado na hora por `Notifier::signingCode`, só com forma de envio e-mail | `sms`/`whatsapp` código de 6 dígitos na hora de assinar, ação `signing_code` | `document` frente e verso pela câmera | `selfie` selfie com documento pela câmera frontal: oval do rosto e retângulo do documento ao lado, orientação ao vivo pelo detector de rosto YuNet e pelo localizador de cartão (`resources/js/lib/faceDetect.ts`, `cardFinder.ts` e `selfieCapture.ts` e, no servidor, `App\Services\Identity\FaceDetector` e `CardFinder`, com os mesmos pesos em `resources/identity`, 22/12/2026), foto em `identity_documents` com `side = selfie`, chave `auth_selfie`, detalhes em `docs/modulos/auth-selfie.md` | `whatsapp_sign` assinatura feita toda pelo WhatsApp, 11/12/2026: vale sozinha, o convite vira o modelo com o PDF e os botões Assinar e Recusar e a confirmação é o Flow com o CPF, obrigatório; só com forma de envio WhatsApp, um documento e nada a preencher, `WhatsAppSigning::errors`; detalhes em `docs/integracoes/whatsapp.md` › Assinatura pelo WhatsApp); null = destinatário antigo/API sem `auth_method`, que exige campo de assinatura. CPF ou CNPJ antes de assinar: `recipients.require_tax_id` (por signatário, marcado em Preparar; na API padrão desligado; nulo = não pergunta) e `tax_id` (sem pontuação; `App\Support\TaxId` e `resources/js/lib/taxId.ts`, com o CNPJ alfanumérico), janela `TaxIdDialog` antes da forma de autenticação, número completo na trilha e mascarado no log.

## Documento pessoal (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Documento pessoal: câmera só pela página (`resources/js/lib/idCapture.ts`, getUserMedia, nunca `<input type="file">`); desde 16/11/2026 o servidor não lê o documento (sem OCR, lado nem foto repetida: o reconhecimento recusava o verso da CNH) e, desde 02/12/2026, confere só o mínimo (volta a foto escura, sem a forma de um documento ou borrada, com limites tolerantes; a foto sai do quadro mais nítido de uma rajada), com a tela, a moldura e as mensagens ("Frente reconhecida", "Documento reconhecido") iguais de propósito (decisão de produto: não volte o reconhecimento nem mude a tela sem nova decisão), e o OCR local Tesseract da imagem Docker (`App\Services\Identity`) fica só como extra na selfie; fotos cifradas em `identity_documents`, vistas pelo remetente/admin (cada visualização na trilha) e anexadas à página Anexos da trilha, como na Clicksign. Detalhes: `docs/modulos/auth-document.md`.

## Papel, testemunha, rubrica, documentos pedidos, correção e envio em massa

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Papel, testemunha, rubrica, documentos pedidos, correção em andamento e envio em massa (15/11/2026, itens 1.1–1.4 e 1.6 de `docs/estrategia-concorrencia.md`): **papel** em `recipients.sign_as` (até 3 códigos de `Recipient::SIGN_AS`, os mesmos da Clicksign; "Outro" com `sign_as_label`; aprovar, homologar e acusar recebimento vão sozinhos e trocam o verbo da página, do convite e da trilha por `signKind`/`signedSentence`), e testemunha sempre informa o CPF (`requiresTaxId`). **Rubrica** em `recipients.initials`: confirmada na mesma janela da assinatura ("Rubricar e assinar", `SigningService::finish` com `initials`, `initialed_at`; nunca um passo à parte nem sozinha), e o `PdfService::initials` desenha o primeiro nome (na Ms Madi; repetido, "F Moura") e a data (fuso de quem enviou) na margem lateral de cada página, como na prévia da janela (`InitialsNote.vue`), uma por linha numa coluna só, sem fundo e só no espaço em branco (22/12/2026: margem direita; sem espaço nela, a esquerda; o `PageInk` acha o branco com o Ghostscript). **Documentos pedidos** em `recipients.attachment_requests` (até 10, ids estáveis por `SignerAttachments::normalize`; funcionalidade `signer_attachments`): PDF, JPG ou PNG de até 10 MB, 5 por pedido, fotos sem EXIF (`ImageMetadata::strip`), cifrados em `recipient_attachments`; os obrigatórios antes de assinar, numa janela que abre ao assinar (`SignerRequests`) e segue para a assinatura; só o remetente e os administradores abrem, nunca no "acessar como", cada abertura no histórico; a trilha lista nome e SHA-256 em "Documentos enviados pelos participantes". **Correção com assinaturas**: quem já assinou fica como está (o servidor ignora, Preparar trava), os documentos não mudam (`assertDocumentsEditable`), ninguém pendente fica antes da ordem de quem assinou, cada mudança vai ao histórico (`correction_started`, `recipient_corrected`, `recipient_added`, `recipient_removed`, `envelope_corrected`), **Corrigir** pede confirmação e **Desistir da correção** volta o envelope a ficar em curso enquanto nada foi mudado (`EnvelopeService::canCancelCorrection`, `correction_canceled`) e reenviar as correções não conta de novo no limite do mês. **Envio em massa** (`bulk_send`, que depende de `templates` por `FeatureManager::REQUIRES`; menu Modelos › Envios em massa): planilha CSV de exemplo com as colunas das funções do modelo, lida por `BulkSend` (Excel em português: ponto e vírgula e Windows-1252; até 500 linhas e 2 MB; conferência linha a linha sem enviar, guardada 30 min), lote em `envelope_batches`/`envelope_batch_rows`, um envelope por linha pela fila (`SendEnvelopeBatch`, blocos de 15 sob trava; `envelopes.batch_id` e o filtro `?lote=`), limite do plano conferido antes e durante, aviso `envelope.batch_done`, cancelar e anular os em curso (`VoidEnvelopeBatch`, blocos de 100).

Envio em massa em detalhe (pontos de entrada, regras da conferência, da confirmação e da fila, e a integridade):
`docs/modulos/bulk-send.md`.

## Leitor do documento

`Components/PdfDocument.vue`, na página de assinatura e no documento concluído, com o pdf.js aberto só por
`resources/js/lib/pdf.ts`.

- **Digitalizações** (22/12/2026). O pdf.js busca pelo nome os decodificadores de fax G4, JBIG2 e JPEG 2000, os mapas de
  caracteres, as fontes padrão e os perfis de cor. O build publica tudo em `public/build/pdfjs-<versão>/`
  (`vite.config.ts`), da versão instalada. Sem essas pastas, a folha digitalizada sai em branco, e sem erro. Uma CSP no app
  precisa de `'wasm-unsafe-eval'` em `script-src` e de `worker-src 'self'`.
- **Só o que está perto da tela fica desenhado** (22/12/2026). As caixas das folhas têm o tamanho certo desde a abertura: a
  altura da página não muda ao rolar, e os campos posicionados não saem do lugar. A folha é desenhada a uma tela de
  distância e liberada depois de duas e meia. Com todas desenhadas, um contrato longo esgota a memória do celular.
- **Cada folha cabe na largura** (22/12/2026). A deitada, a A3 e as de tamanhos misturados encolhem até caber, com os campos
  na escala de cada uma. Girar o aparelho refaz os tamanhos e mantém o ponto da leitura; no zoom dos dedos, o que está à
  vista é desenhado de novo, nítido.
- **O leitor de tela lê o documento** (23/12/2026). Cada folha é uma imagem com o nome "Página 1 de 3", e o texto dela
  (`getTextContent`) fica logo depois, só para ele. A digitalização sem texto diz que é uma imagem.
- **O que não aparece não se assina** (22/12/2026). Assinar espera todos os documentos abrirem e o que está na tela terminar
  de aparecer. Quando o documento não abre, ou o pdf.js não consegue ler uma imagem da folha (ele só escreve isso no console;
  `lib/pdfWorker.ts` avisa a página), a folha diz o que houve e oferece **Tentar de novo**.

## A pessoa sempre sabe o que aconteceu

- **Sem conexão, limite de pedidos, servidor fora** (22/12/2026): todo aviso é em português e diz o que fazer. As chamadas da
  tela passam por `http()` (`httpProblem`), as visitas do Inertia pelo `app.ts`, e as frases do servidor saem do
  `App\Support\ErrorPage`. A ação recusada ou que falha (409, 413, 419, 422, 429, 500 ou 503) volta para a tela de onde saiu, com o aviso: a página de
  erro ficaria no endereço da ação, que não abre de novo.
- **Concluir ou recusar sem resposta** (22/12/2026): só o servidor sabe se valeu. A página pergunta a ele, de novo a cada
  poucos segundos enquanto não houver conexão, e mostra a situação nova ou pede para tentar outra vez. Repetir não assina
  duas vezes nem dá erro: quem já assinou vê que já assinou, mesmo que um aviso posterior à assinatura tenha falhado.
- **Página que ficou para trás** (22/12/2026): com a sessão vencida, ou o documento assinado em outra aba, recusado ou
  anulado, a chamada da assinatura (`signingHttp`) ou o PDF recusado (`refused` do leitor) atualiza a página, que fecha as
  janelas e pede o código de novo ou mostra a situação; baixar o documento assinado também volta para a página, que pede o
  código. O termo só é aceito, e só entra na trilha, enquanto o documento espera pela pessoa.
- **Ação do envelope recusada** (23/12/2026): enviar, reenviar, lembrar, anular, corrigir, desistir da correção e excluir não têm
  campo na tela. O motivo sai no aviso do canto (`EnvelopeController::act`), e a janela sem o que corrigir fecha.
- **Página que não abre** (23/12/2026): se o JavaScript não chega, o texto do próprio HTML (`app.blade.php`) aparece depois de 8 s
  de tela vazia, com **Recarregar**; sem JavaScript, na hora. Se falta só o arquivo da tela seguinte (a conexão caiu ou saiu
  versão nova), o `app.ts` pede a página inteira de novo.

## Coordenadas de campos

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Coordenadas de campos (envelopes antigos e API): pontos PDF, origem superior esquerda (mesma convenção do pdf.js escala 1).

Campos pela API (`fields` em `POST /api/v1/envelopes`, 22/12/2026): `recipient_index` e `document_index` são posições nas
listas do pedido, com ou sem ordem de assinatura. O que ninguém conseguiria preencher é recusado com 422 antes de qualquer
convite: posição que não existe, página que o documento não tem, canto do campo fora da folha e tipo fora de
`EnvelopeApiController::FIELD_TYPES`. São até 500 campos por pedido.

Termo de quem assina (23/12/2026): diz que o e-mail **ou o celular** fica na trilha e no comprovante, e que os documentos pedidos são
abertos pelo remetente **e pelos administradores da conta dele**. O aceite registra a data na trilha (`consented`), sem o texto nem a
versão do termo: quem já aceitou não é perguntado de novo.

Baixar antes de assinar (23/12/2026): o menu **Outras ações** da página de assinatura tem **Baixar o documento**, o mesmo PDF do Documento
original, só na vez da pessoa e com o código de acesso já digitado (`signing.download`, `original`). Na espera da vez, na correção ou
com o envelope anulado, vencido ou recusado, não. O download fica no histórico.

Na página de assinatura (23/12/2026), cada campo vai ao servidor ao sair dele, um de cada vez. O que o servidor recusa, ou a
conexão perde, fica na tela como a pessoa digitou, marcado e pendente, também no campo opcional: **Assinar** manda de novo e leva
a ele. O campo de número aceita 1234,56, 1.234,56 e 1234.56, e o documento sai com o que foi digitado. O campo de texto não é
controlado pelo Vue (`defaultValue`): o leitor desenha folhas enquanto a pessoa digita, e `:value` apagaria o texto pela metade.

## Mensagem de quem enviou

No topo da página de assinatura, a mensagem que passa de 6 linhas aparece recolhida, com **Ver mensagem inteira**
(`SenderMessage.vue`, 23/12/2026): o documento fica perto, e o leitor de tela lê o texto todo.

## Links curtos da assinatura

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Links curtos da assinatura: montados só por `App\Support\ShortLink` (nunca encurtador de terceiros nem Sqids), em `ods.li/s/{token}` com o domínio curto no ar e o interruptor de Superadmin › Configurações gerais ligado (25/12/2026, [`links-curtos.md`](links-curtos.md)) ou, sem um dos dois, no próprio app (`APP_URL/s/{token}`, rota `signing.short`), que vale para sempre. Link pessoal = o próprio token aleatório de 11 caracteres (`Recipient::TOKEN_LENGTH`, 65 bits; guardado só como hash); o link para compartilhar (**Copiar link de assinatura** na página do envelope e o "Assinar" do app e do iPhone) é `Recipient::shareToken`: sempre o mesmo enquanto vale (HMAC da chave do app com `share_nonce`, só o hash em `share_token_hash`, até o prazo do envelope), ao lado do link do convite, que continua valendo, e revogado com ele (`token_hash` nulo), saindo diferente depois; cada cópia fica na trilha (`link_shared`); verificação = `verificar.odsign.com.br/{sha256}` (a tela também aceita o código de 11 caracteres de comprovantes antigos, os 60 bits iniciais do `final_sha256` em base62, resolvido em `VerifyController`). Pelo `ods.li`, saem todos: e-mail, SMS, WhatsApp, QR Code e Copiar link. Sem ele, SMS e QR usam o link curto do app e o e-mail, `APP_URL/assinar/`. Os modelos aprovados do WhatsApp seguem no endereço com que foram aprovados até a troca em Mensagens. Detalhes: `docs/instalacao.md`.

## Integridade

As revisões abaixo são anteriores à exclusão definitiva de 02/12/2026 (citam a restauração da época).

### Revisão de 28/11/2026 03:08 — íntegro

Revisados: rotas web, da API v1 e do app do iPhone ligadas ao envio (`routes/web.php`, `routes/api.php`); o
`EnvelopeController` inteiro (lista, criação com arquivos ou contato, Preparar, salvar e enviar, enviar, reenviar,
anular, corrigir, desistir da correção, lembrar, link para compartilhar, assinar agora, mover, cópia, modelo, exclusão,
restauração, ações em lote e downloads), `DocumentController`, `HomeController` (tarefas "Assinar"),
`Api\EnvelopeApiController`, `Mobile\EnvelopeController`, `EnvelopeService` (rascunho, documentos, destinatários,
`sendErrors`, `authOptions`, `send`, vez da ordem, reenvio, lembrete, correção e o registro dela, anulação, cópia,
limite do mês), `Recipient` (forma de envio, autenticação, links), `Envelope` (visibilidade, situações),
`Presenter` (linha e "quem falta"), `ProcessEnvelopeSchedules`, `DocumentUploads` e as telas `Prepare.vue`, `Show.vue`,
`Index.vue`, `Home.vue` e `EnvelopeActions.ts`. Autorização (remetente ou administrador; portão `send`), isolamento entre
contas (tenant no route model binding; contatos, destinatários e documentos sempre conferidos na conta e no envelope),
validação de entrada e dados sensíveis (códigos de acesso só como hash, celulares mascarados na trilha) estavam
corretos, com exceção dos achados abaixo.

Achados e correções:

1. **Correção travada quando a autenticação de quem já assinou ficou indisponível (média, corrigido).** O `validate()` de
   `Prepare.vue` conferia também os cartões travados de quem já assinou. Se a forma usada por essa pessoa ficou
   indisponível depois (a cota de SMS ou WhatsApp do mês acabou, a integração foi desligada), o erro caía num campo que
   o cartão travado não mostra. A tela só dizia "Revise os campos destacados." e as correções não saíam, embora o
   servidor ignore quem já assinou. Agora a conferência pula os cartões travados, como o servidor.
2. **"Corrigir" sem poder enviar as correções (baixa, corrigido).** O `envelopes.correct` só pedia `authorizeManage`.
   Um remetente que virou Visualizador ainda abria a correção, que pausa as assinaturas, mas recebia 403 ao enviar as
   correções. Com alguma mudança feita, não podia nem desistir, e o envelope ficava parado até um administrador agir.
   Agora a rota pede o portão `send` e o menu ⋮ esconde "Corrigir" de quem não envia.
3. **Erro 500 na API v1 com ordem ou e-mail fora dos limites (baixa, corrigido).** `POST /api/v1/envelopes` aceitava
   `recipients.*.routing_order` sem máximo e o e-mail sem tamanho máximo. Uma ordem acima do inteiro do PostgreSQL ou um
   e-mail maior que a coluna virava erro 500. Agora valem os limites da tela e do app (ordem até 50, e-mail até 190),
   com erro 422. O contrato (`OpenApiSpec`, `maximum`/`maxLength`) e o `docs/openapi.yaml` foram atualizados juntos.
4. **Tarefas "Assinar" do Início filtradas depois do limite (baixa, corrigido).** O `HomeController` pegava os 5
   envelopes mais recentes com a pessoa como destinatária "Enviado" e só depois conferia a vez dela. Um envelope em que
   ela não tinha a vez tomava um dos 5 lugares e depois saía da lista, que podia ficar menor ou vazia com assinaturas
   pendentes. É raro no fluxo atual, porque a correção volta a "Aguardando" quem muda de ordem, mas acontece com
   registros antigos ou de outra origem. Agora a vez é conferida na própria consulta (`whereColumn` com a `current_routing_order`), como na pasta
   "Aguardando você" e no contador do menu.

Testes: `tests/Feature/EnvelopeSendIntegrityTest.php` ganhou quatro casos: a assinatura pendente no Início atrás de
cinco envelopes mais novos, os limites da API v1 (422 sem rascunho pela metade, e o limite de 50 aceito), o envio da
correção com a autenticação de quem já assinou indisponível (quem assinou fica como estava) e o "Corrigir" recusado ao
Visualizador e aceito para o administrador.

Verificações executadas: `php artisan test` (suíte completa, 866 passando e 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js` e `vite build`, todas passando. `docs/openapi.yaml` foi atualizado à mão
com o mesmo conteúdo que `php artisan api:spec` gravaria (o `ApiReferenceTest` confere se está em dia).

Status: **íntegro**.

### Revisão de 23/11/2026 10:19 — íntegro

Revisados: rotas web, da API v1 e do app do iPhone ligadas ao envio; `EnvelopeController` (lista, criação, Preparar,
salvar e enviar, enviar, reenviar, anular, corrigir, desistir da correção, lembrar, link para compartilhar, assinar
agora, cópia, exclusão), `DocumentController`, `EnvelopeService` (rascunho, destinatários, conferência e envio, vez da
ordem, reenvio, correção, anulação, cópia, limite do mês), `Recipient`/`Envelope`, `BulkSend`/`SendEnvelopeBatch`,
`ProcessEnvelopeSchedules` e as telas `Prepare.vue`, `Show.vue` e `Index.vue`. Autorização (remetente ou administrador;
portão `send` com o perfil e a funcionalidade), isolamento entre contas (tenant no route model binding; contatos e
destinatários conferidos na conta e no envelope) e validação de entrada estavam corretos, com exceção dos achados abaixo.

Achados e correções:

1. **"Assinar" em envelope que não aceita mais assinatura (média, corrigido).** A anulação e a expiração revogam o link,
   mas o destinatário continua "Enviado". A página do envelope (`can.sign_now`) e o `envelopes.sign-now` olhavam só o
   destinatário: o botão aparecia em envelopes anulados, expirados, recusados e em correção. Na correção, o botão
   tomava o lugar de "Continuar correção" para quem envia e também assina. E o `sign-now` voltava a emitir o link para
   compartilhar já revogado. Agora as duas telas exigem o envelope em curso (`sent`/`delivered`), como o app do iPhone
   (`pendingFor`) e o Início. O `sign-now` volta com o aviso, sem link, e a lista não oferece "Assinar" em correção
   (`Index.vue`).
2. **Envio em dobro (média, corrigido).** Dois pedidos ao mesmo tempo (clique duplo, nova tentativa pela API) passavam
   pela conferência da situação e registravam o envio duas vezes na trilha, com dois webhooks `envelope.sent`. Agora
   a troca para "enviado" em `EnvelopeService::send` é atômica (`UPDATE … WHERE status = <anterior>`) e fica na mesma
   transação da gravação. O segundo pedido recebe "Este envelope já foi enviado.".
3. **Ordem dos documentos com id que não é número (baixa, corrigido).** `documents.reorder` aceitava qualquer valor em
   `ids`, e no PostgreSQL um texto comparado à chave inteira dava erro 500. Agora `ids.*` precisa ser inteiro (422).
   Em Preparar, se a nova ordem não for salva, a lista volta à ordem anterior e mostra o erro (antes, a tela mostrava
   uma ordem que não estava salva e a falha passava em silêncio).
4. **Código morto (baixa, corrigido).** A permissão de envio era conferida duas vezes em `EnvelopeController::update`.
   A segunda conferência saiu e o bloco de envio passou a usar a variável `$send`.

Testes: `tests/Feature/EnvelopeSendIntegrityTest.php` cobre o "Assinar" em correção, depois da anulação e depois da
expiração (sem botão e sem link emitido de novo), o envio único com um segundo pedido sobre o rascunho já lido e a
validação e a autorização da ordem dos documentos.

Verificações executadas: `php artisan test` (suíte completa), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`,
`npx eslint resources/js` e `vite build`, todas passando.

Status: **íntegro**.
