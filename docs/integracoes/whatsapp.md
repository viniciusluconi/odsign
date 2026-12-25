# Integração WhatsApp (Cloud API da Meta e QR Code)

WhatsApp **da plataforma**, exclusivo do Superadmin, por um de dois métodos, um por vez: a Cloud API da Meta (uma única conta WhatsApp Business, por modelos aprovados) ou um número comum conectado pelo QR Code ao WAHA (seção "Método QR Code"; **em uso na produção em 22/12/2026**). Envia só o essencial para destinatários: códigos de verificação, convite com link pessoal, lembrete e documento concluído (para quem não tem e-mail). Contas e usuários **não** conectam o próprio WhatsApp; a quantidade de envios de cada conta segue o plano (`max_whatsapp_month`). Nada de mensagem promocional, e o que a pessoa responde não é lido nem guardado: do webhook, o app usa só a situação das mensagens enviadas e os eventos dos modelos, do número e da conta. Há duas exceções estreitas: na assinatura pelo WhatsApp (11/12/2026), o clique nos botões e a resposta do Flow das nossas mensagens (veja "Assinatura pelo WhatsApp"); e, com o texto comum com a conversa aberta (15/12/2026), o número em hash e a hora da última mensagem recebida, por 24 h, nunca o conteúdo. Nada do que chega ao número é repassado a outro sistema.

Documentação da Meta conferida em 10/11/2026 (árvore nova `developers.facebook.com/documentation/business-messaging/whatsapp/`): Graph API **v27.0** (04/11/2026) é a padrão; v21.0 é a mais antiga aceita (até 21/01/2027).

## Plano de implementação (como foi feito)

| Etapa | O que entrou |
|---|---|
| Conexão | Superadmin › WhatsApp › **Conexão** (`?tab=conexao`; até 17/11/2026 em Integrações › WhatsApp, cujo link antigo leva para cá): token permanente de usuário do sistema, ID da WABA, ID do número, ID e segredo do app, token de verificação do webhook (gerado), versão da Graph API, o teste e o webhook (URL, token de verificação e configuração automática). Salvar e testar usam as rotas de Integrações (`superadmin.integrations.update`/`test`, mesma validação). Teste lê conta, números, token (`debug_token`), inscrição do app e traz os modelos. Cifrado no banco, mascarado na tela, `.env` como alternativa (`WHATSAPP_*`). Desligar no painel pede confirmação com o que deixa de sair. A lista de Integrações só mostra a situação (teste, liga/desliga e revisão) e leva para cá. |
| Painel | Superadmin › WhatsApp (aberto por Integrações › WhatsApp › Configurar, módulo `superadmin.integrations`), com as mesmas abas do SMS: Visão geral (primeiros passos, números conectados com "Usar este", que pede confirmação com o que muda, e a conta), **Mensagens** (`?tab=actions`, antes "Ações": modelo de cada ação, parâmetros, ligar, teste, associação automática), Modelos (criar, ver, editar, duplicar, excluir, sincronizar, recomendados), **Envios com falha** (`?tab=falhas`) e Conexão. |
| Ações | Conta: confirmação do celular, recuperação de senha, verificação em duas etapas (11/12/2026), código para entrar (24/12/2026). Destinatários: código do signatário (o da assinatura e, em envelopes antigos, o de abrir), convite, lembrete, concluído. (Até 11/11/2026 havia também reenvio, expira em breve, cópia, recusado, anulado, expirado e 4 avisos ao remetente: veja "Mensagens enviadas".) |
| Cadastro | Celular (WhatsApp) nos formulários de usuário (obrigatório quando a confirmação é exigida); confirmação por código pelo convite do Início ou em Meu perfil e, só quando o Superadmin a exige, antes de liberar o app (middleware `phone.verified`). |
| Cota | `plans.max_whatsapp_month` (0 = não incluído, vazio = ilimitado) e limite personalizado por conta; consumo na Visão 360° da conta e na tela Preparar. |

## Mensagens enviadas (só o essencial, 11/11/2026)

Cada mensagem de utilidade é cobrada pela Meta e enche o celular da pessoa. Como nos serviços de assinatura do mercado (o celular entrega o convite, o lembrete e o código; o resto fica no e-mail), o app manda pelo WhatsApp só o que a pessoa precisa para assinar, e só para quem escolheu WhatsApp como forma de envio:

| Ação | Quando sai | Observação |
|---|---|---|
| Confirmação do celular, Recuperação de senha | a pedido do usuário | não contam na cota |
| Verificação em duas etapas (`two_factor_code`, 11/12/2026) | no login de quem escolheu o WhatsApp no lugar do app autenticador (e ao ativar, trocar a forma, desativar ou gerar códigos de recuperação) | modelo de autenticação (`odsign_codigo`); não conta na cota; só com a funcionalidade `two_factor.whatsapp` ligada (ligada na produção desde 12/12/2026); `docs/estrategia-login.md`, seção 11 |
| Código para entrar (`login_code`, 24/12/2026) | ao entrar com o celular confirmado | modelo de autenticação (`odsign_codigo`); não conta na cota; só com a funcionalidade `login.phone` ligada; `docs/modulos/login-telefone.md` |
| Código do signatário | ao clicar em **Assinar**, com a forma de autenticação "Código pelo WhatsApp" (em envelopes antigos com "Exigir código pelo WhatsApp", ao abrir o documento) | conta na cota, sai mesmo com ela esgotada, até 3 por pessoa no mês (`CODES_OVER_QUOTA`, 23/12/2026) |
| Convite com link pessoal | vez do destinatário, **reenvio** e **correção** | o reenvio usa o mesmo modelo (o link do convite anterior continua valendo) |
| Lembrete de assinatura | lembretes automáticos (até 3 por vez na ordem, `reminder_max`; recomeça na vez seguinte e nas correções enviadas, `docs/modulos/reminders.md`) e o aviso "expira em breve" | o aviso de expiração sai como lembrete para quem não tem e-mail; nenhum dos dois troca o link do convite (22/12/2026) |
| Documento concluído | conclusão, só para quem **não tem e-mail** (assinante ou apenas cópia) | com e-mail, o aviso por e-mail já leva o link |

Retirados (vão só por e-mail ou não existem mais): reenvio com modelo próprio, expira em breve com modelo próprio, cópia, recusado, anulado e expirado para destinatários; participante assinou, concluído, recusado e expirado para o remetente. A migração `retire_non_essential_mobile_actions` apaga a configuração deles (`whatsapp_actions`); o histórico antigo continua com o nome em `WhatsAppActions::RETIRED`. Quem escolheu e-mail como forma de envio e informou o celular só para o token não recebe convite nem lembrete pelo WhatsApp.

## Assinatura pelo WhatsApp (11/12/2026)

A pessoa assina sem sair do WhatsApp. Forma de autenticação **Assinatura pelo WhatsApp** (`whatsapp_sign`, sozinha ou com o Documento pessoal), escolhida pelo item **Aceite via WhatsApp** do menu lateral (12/12/2026, no lugar do cartão da janela do Enviar documento, que saiu): nesse envelope, é a única forma em Preparar, e no envio padrão dos botões Enviar documento ela não aparece (`docs/modulos/envelopes-send.md` › Envio padrão e Aceite via WhatsApp). Funcionalidade `whatsapp_signing` (Superadmin › Planos › Funcionalidades), ligada em 11/12/2026 com a Política 2.17; só aparece em Preparar com a ação **Assinatura pelo WhatsApp** pronta (modelo aprovado e o ID do Flow) e a Cloud API em uso: com o QR Code, o item Aceite via WhatsApp some do menu. Serviço: `App\Services\WhatsApp\WhatsAppSigning`; tabela `whatsapp_signings` (um registro por destinatário e por PDF enviado) e `whatsapp_messages.whatsapp_signing_id`.

| Etapa | O que acontece |
|---|---|
| Envio | Na vez da pessoa (e no lembrete e no reenvio), o job `SendWhatsAppSigningDocument` grava o SHA-256 do PDF exato, sobe o arquivo à Meta (`MetaClient::uploadMedia`, a mídia vale 30 dias e é reaproveitada até 25) e manda o modelo da ação `signing_whatsapp` com o PDF no cabeçalho e os botões de resposta rápida Assinar e Recusar (payloads `odsign_assinar` e `odsign_recusar`). Trilha: `whatsapp_signing_sent`, com o SHA-256. |
| Leitura | A situação "lida" da mensagem com o PDF entra na trilha uma vez (`whatsapp_signing_read`), sem valer para assinar. |
| Assinar | O clique chega no webhook (`messages`, `type: button`) e só segue se o `context.id` for de uma mensagem nossa de assinatura; nunca pelo número (com o nome de usuário do WhatsApp a Meta pode mandar só o identificador por empresa). O job `HandleWhatsAppSigningReply` grava o toque (hora, número ou identificador, nome do perfil; `whatsapp_signing_clicked`) e responde, dentro da janela de 24 h, com o Flow de confirmação (`resources/whatsapp/flows/odsign_confirmar.json`): CPF (obrigatório neste modo) e "Li o documento e concordo em assiná-lo", com um token do pedido (a pessoa e o PDF), derivado da `APP_KEY` e guardado só como hash. Tocar de novo em Assinar manda outra confirmação igual, e qualquer uma delas vale (22/12/2026). Sem o Flow (falha da Meta), a resposta leva um link pessoal novo. |
| Confirmação | A resposta do Flow (`interactive.nfm_reply`) precisa do token do pedido, do aceite e de um CPF válido; com contato ligado que tem o CPF informado por alguém da conta, o mesmo CPF (o que o contato guardou de uma assinatura anterior não conta, `contacts.tax_id_from_signature`, 22/12/2026). Token que não é deste pedido: a pessoa é avisada para tocar em Assinar de novo. Conclui por `SigningService::finish` (com a origem WhatsApp: sem IP, o "navegador" é o ID da mensagem), com o aceite e o CPF na trilha. |
| Recusar | O clique oferece três motivos em botões (Dados errados, Não reconheço, Outro motivo); o motivo tocado recusa por `SigningService::decline`. Nenhum texto da pessoa é lido. |
| Correção (22/12/2026) | Só vale a resposta à mensagem enviada ao celular que o destinatário tem agora; o número antigo recebe "Este pedido de assinatura não vale mais" e nada dele (toque, leitura, recusa) entra na trilha. Trocar a pessoa, o celular, o papel ou o documento encerra a confirmação aberta (`withdraw`), e quem responde a uma antiga é avisado para tocar em Assinar de novo. A confirmação diz o papel ("Para assinar *Contrato* como testemunha"), como na página. |
| Conclusão | Quem assinou pelo WhatsApp recebe o PDF assinado na conversa. Desde 12/12/2026, com a conversa aberta (até 23 h depois da última mensagem da pessoa, o toque ou a resposta do Flow; `WhatsAppSigning::windowOpenUntil`), como mensagem comum com o PDF e a legenda (`signing_whatsapp_document`, de sessão: a Meta não cobra e não conta na cota); fechada, ou se a Meta recusar a mensagem comum, pelo modelo `signing_whatsapp_signed`; sem ele, o aviso de documento concluído com o link. |
| Documento pessoal (12/12/2026) | Com as formas Assinatura pelo WhatsApp **e** Documento pessoal (o único par aceito, `Recipient::normalizeAuth`), Assinar abre o outro Flow, `odsign_confirmar_documento_foto` (opção `flow_document_id` da ação): tela DADOS (CPF e o tipo: RG ou CIN, CNH ou outro documento com foto) e tela FOTOS (**1 foto** só pela câmera, do lado com a foto, `PhotoPicker` com `photo-source: camera`, até 10 MB, e o aceite; desde 12/12/2026, no lugar da frente e do verso do `odsign_confirmar_documento`, que segue publicado na Meta sem uso, porque um Flow publicado não muda). Da resposta, só o tipo e o ID da foto na Meta (`WhatsAppSigning::photoIds`: a lista com `id`, como na documentação da Meta, ou `media_id`, um objeto solto ou a lista em texto JSON; a primeira tentativa real, em 12/12/2026, foi recusada só com a lista de `id`. Sem a foto ou o tipo, o log guarda a forma da resposta, sem os valores); o app a baixa (`MetaClient::downloadMedia`) e passa pela mesma conferência mínima da página (`IdDocumentService::captureBytes`: luz, a forma de um documento e a nitidez), guardada cifrada como a frente (pelo WhatsApp a frente basta, `SigningService`; pela página continuam a frente e o verso; a resposta do Flow antigo, com as duas fotos, ainda é aceita), com a origem WhatsApp (sem IP; trilha "fotografada pela câmera do WhatsApp"). Foto recusada: resposta com o motivo e "Toque em Assinar de novo". Sem o Flow publicado, o envio com o par é barrado (`WhatsAppSigning::errors`). Pela página de reserva, a etapa do documento segue a de sempre. |
| Validade do clique | Só com o envelope em curso, a pessoa na vez e o mesmo PDF (correção gera novo envio); clique repetido ou antigo recebe uma resposta curta. A Meta reenvia webhooks: cada mensagem é tratada uma vez, e só fica como tratada no fim: se algo falhar no meio, a nova tentativa da fila conclui (4 tentativas, 10 s, 1 e 5 min; se nenhuma conseguir, a pessoa recebe um aviso para tocar de novo; 22/12/2026). |
| Reserva | Ação não pronta, funcionalidade desligada, erro da Meta no envio ou PDF que não pôde ser lido em nenhuma tentativa: sai o convite de sempre, com o link pessoal; pela página, a forma vale como o link pessoal (com o CPF). O documento assinado que não sobe ou é recusado vira o aviso de documento concluído com o link, para quem não tem e-mail (22/12/2026). Pedido aceito e depois não entregue avisa o remetente no sino, como o convite. |

Regras do envio (`WhatsAppSigning::errors`, em `EnvelopeService::sendErrors`): WhatsApp como forma de envio, um documento só (até 16 MB), quem assina a distância, sem código de acesso nem códigos pelo celular, sem rubrica nem documentos pedidos e sem campos para preencher. Cota: contam o pedido com o PDF e o documento assinado quando vai pelo modelo; o Flow, as respostas curtas e o documento assinado na conversa aberta são mensagens de sessão, ficam no histórico sem o texto e não contam (`WhatsAppActions::SESSION`). Custo real conferido em 12/12/2026 (webhook `pricing`): o modelo de utilidade é cobrado mesmo dentro da janela de 24 h; as mensagens de sessão saem como `free_customer_service`. Por pessoa, no caso comum, 1 modelo pago (o pedido) e, a cada lembrete, mais um.

Do que chega, só ficam o ID e a hora do clique e da resposta do Flow, o número (ou o identificador da Meta), o nome do perfil, o botão e o CPF com o aceite (o CPF vai para o destinatário, como na página) e, no Flow com o documento, o tipo e a foto (cifrada, como as da página). Texto livre, mídia, reações e cliques em mensagens que não são de assinatura são descartados no webhook, antes da fila.

A câmera do WhatsApp não tem a moldura da página: a foto vem inteira, e vale também o documento no meio dela, com ao menos 3 lados à vista e algo escrito dentro (`IdDocumentService::hasCard`, 23/12/2026; mesa, parede ou mão sozinhas voltam). A foto que o celular grava deitada é posta em pé antes de guardar, para sair certa na trilha.

**Na Meta, tudo pela integração do Superadmin (quando o dono decidir ligar):** Modelos › **Criar recomendados** envia à análise os modelos `odsign_assinar_v3` e `odsign_assinado` (o PDF de exemplo da aprovação sobe pela Resumable Upload API, com o ID do app) e cria e publica na hora os Flows `odsign_confirmar` e `odsign_confirmar_documento_foto` com os JSON de `resources/whatsapp/flows/` (`MetaClient::createFlow`; com um Flow de mesmo nome na conta, reaproveita, publicando o rascunho), gravando o ID nas opções da ação (`WhatsAppService::ensureSigningFlow`; o ID também pode ser colado à mão em Mensagens › Assinatura pelo WhatsApp). Publicado, o Flow não muda: uma versão nova do JSON pede um Flow novo. Depois que a Meta aprovar os modelos, é só ligar a funcionalidade `whatsapp_signing`. A verificação da empresa e o nome do número aprovado vêm antes: um pedido de assinatura vindo de número estrangeiro e sem nome parece golpe.

### Modelo de cada ação (revisão de 11/12/2026)

| Ação | Modelo | Parâmetros |
|---|---|---|
| Confirmação do celular, Código do signatário | `odsign_auth` (Autenticação) | código no corpo e no botão Copiar código |
| Recuperação de senha | `odsign_recuperacao` (Autenticação) | código no corpo e no botão |
| Convite com link pessoal | `odsign_convite` | nome, documento, empresa (associada à mão em 14/11/2026 no lugar de quem enviou), link |
| Lembrete de assinatura | `odsign_lembrete` | nome, documento, quem enviou, link |
| Documento concluído | `odsign_concluido` (o novo é o `odsign_concluido_v2`, abaixo) | nome, documento, link |
| Assinatura pelo WhatsApp | `odsign_assinar` (o novo é o `odsign_assinar_v3`, abaixo; PDF no cabeçalho, Assinar e Recusar) | nome, quem enviou, documento, código de verificação do documento, prazo; Flow `odsign_confirmar` publicado |
| Documento assinado pelo WhatsApp | `odsign_assinado` (PDF no cabeçalho) | nome, documento, quem enviou (sem "código" no texto: a Meta recusou como Utilidade, `INCORRECT_CATEGORY`) |

**Textos do QR Code nos recomendados (24/12/2026, pedido do dono)**: `odsign_convite_v2`, `odsign_lembrete_v2` e
`odsign_concluido_v3` usam o texto das mensagens do QR Code, com o botão ("Revisar e assinar" ou "Baixar documento")
no lugar do link por extenso. O `odsign_concluido_v3` substitui o `odsign_concluido_v2`, abaixo, na lista de recomendados.

**Troca de conta da Meta**: os Flows são da conta WhatsApp Business. Ao sincronizar (e em "Testar conexão"), o ID de Flow
que não está na conta sai da ação Assinatura pelo WhatsApp, que fica Pendente até **Modelos › Criar recomendados**.

**Textos novos de 23/12/2026** (decisão do dono): o aviso de documento concluído fala em **comprovante**, e não em certificado, e diz
que o link vale 30 dias; o pedido de assinatura perde o "Código de verificação" de 12 letras, que a Meta lia como código de acesso
e que não se confere em lugar nenhum (também sai da mensagem que abre a confirmação). Cada texto é um modelo novo, `odsign_concluido_v2`
e `odsign_assinar_v3`, porque um modelo aprovado que é editado volta para a análise e para de sair. O de antes segue enviando, com
o código do documento no parâmetro dele, até a troca. Passo a passo, com a Cloud API configurada:

1. Superadmin › WhatsApp › **Modelos › Criar recomendados**: os dois vão à análise da Meta. Nada muda no envio.
2. Quando a situação deles for **Aprovado** (a tela atualiza sozinha), em **Mensagens**, abra **Documento concluído**, escolha o modelo
   `odsign_concluido_v2`, confira nome, documento e link e salve; em **Assinatura pelo WhatsApp**, o `odsign_assinar_v3`, com nome, quem
   enviou, documento e prazo.
3. Mande um teste para o próprio celular na janela de cada uma e, dias depois, exclua os antigos em Modelos (o nome excluído fica bloqueado por 30 dias).
4. Em Modelos, confira se algum outro texto aprovado ainda diz "certificado": os criados fora do app não estão no código.

O primeiro texto novo do pedido de assinatura, `odsign_assinar_v2`, foi recusado em 23/12/2026 (`INCORRECT_CATEGORY`): "confirmar com o
seu CPF" e a citação da MP pareciam verificação de identidade. O `odsign_assinar_v3` usa as palavras do convite aprovado, sem CPF,
confirmação, código nem lei; o CPF, o aceite e a MP seguem na janela que o botão Assinar abre.

Se a Meta recusar um deles, o motivo aparece no sino, e o de antes continua valendo. A janela de confirmação (o Flow) ainda mostra o
código de 12 letras: um Flow publicado não muda, e tirar o código pede um Flow novo.

Achados e correções da revisão:

1. **O PDF nunca chegava à Meta (alta, corrigido).** `MetaClient::uploadMedia` mandava o multipart com o `Content-Type: application/json` do cliente padrão, e a Meta respondia "The parameter messaging_product is required": todo pedido de assinatura pelo WhatsApp caía para o convite com link. O envio de arquivo agora usa o cliente sem JSON (`http(json: false)`), conferido com um PDF real na conta.
2. **Parâmetros trocados na assinatura pelo WhatsApp (alta, corrigido).** O `odsign_assinar` veio da sincronização sem a correspondência gravada pelo app e o palpite deixava em branco "{{2}} enviou" e "Código de verificação: {{4}}"; a associação feita à mão pôs o nome e o assunto no lugar. O `odsign_assinado`, refeito depois da recusa, seguiu com o `{{3}}` do texto antigo (o código no lugar de quem enviou). Agora: a correspondência dos recomendados é recuperada pelo texto (`TemplateSchema::hint`, só com o texto idêntico ao recomendado); o palpite reconhece o remetente pelo verbo depois do parâmetro ("{{2}} enviou"); "código de verificação" numa ação sem código de acesso vira o código do documento (`verificacao`); e mudou o texto ou os botões de um modelo (edição no app ou no WhatsApp Manager, nunca o link do PDF de exemplo), as ações que o usam são associadas de novo (`WhatsAppService::remapActions`), e o que não der fica como pendência em vez de sair no lugar errado. A migração `remap_whatsapp_signing_actions` corrigiu a produção.

## Método QR Code (WAHA, 15/12/2026)

Segundo método de conexão, **um por vez** com a Cloud API: um número comum do WhatsApp (de preferência o WhatsApp
Business, num chip só para isso), conectado pelo QR Code ao **WAHA** com o motor **GOWS** (whatsmeow, sem navegador),
num contêiner da mesma VPS. Envia as **mesmas ações** como mensagens comuns; não há chat nem leitura do que chega.

- **Por que o WAHA (pesquisa de 15/12/2026):** Apache-2.0 e gratuito (o antigo Plus entrou na imagem livre em
  06/2026), sem servidor de licença, sem Chromium, QR e código de pareamento pela API, webhook `session.status` com
  HMAC e o único que expõe o bloqueio temporário (`/timelock`, erro 463) e a cota do número (`/capping`, erro 475). A
  Evolution API ficou de fora: a 2.4 exige ativar cada instância num servidor de licenças e a 2.3.8 fixa um Baileys
  com falha de segurança crítica. Versão fixa no `docker-compose.yml` (`WAHA_VERSION`, hoje `gows-2026.11.1`): trocar
  só lendo as notas da versão.
- **Risco que fica:** os Termos do WhatsApp proíbem o uso automatizado de um número comum; o número pode ser banido a
  qualquer momento. O maior gatilho é código para quem nunca falou com o número (signatário novo). Por isso a reserva
  dos códigos abaixo. A Cloud API continua configurada para voltar.
- **Onde:** Superadmin › WhatsApp › Conexão › Método de conexão (cartões Cloud API e QR Code; trocar o método em uso pede
  confirmação; o QR Code só liga com o número conectado). Integração `whatsapp_qr` (endereço, chave, sessão, webhook e
  limites; credenciais lidas na hora por `App\Services\WhatsApp\Qr\QrConnection`, nunca no boot). Rotas em
  `WhatsAppQrController` (salvar, conectar, situação, código de pareamento, retomar, desconectar).
- **Textos:** `PlainTexts` (convite, lembrete e concluído com o link curto por extenso, `ods.li/s/{token}` ou `APP_URL/s/{token}`; códigos com
  o número no começo). Ações que **não** saem pelo QR Code: `signing_whatsapp` e `signing_whatsapp_signed` (botões e
  Flow só existem na Cloud API): a assinatura pelo WhatsApp some de Preparar, os envelopes já enviados com ela recebem
  o convite com link (`WhatsAppSigning::fallback`) e o concluído vai com o link. As jornadas ligadas são as mesmas
  (chave `active` de cada ação); no QR Code a ação liga sem modelo.
- **Textos editáveis (15/12/2026):** em Mensagens, a janela de cada ação mostra o texto comum com as variáveis do
  SMS (`{{app}}`, `{{codigo}}`, `{{minutos}}`, `{{nome}}` = primeiro nome, `{{remetente}}`, `{{empresa}}` só quando
  diferente de quem enviou, `{{documento}}`, `{{acao}}` = o que a pessoa faz: assinar, visualizar, aprovar, homologar ou confirmar o
  recebimento (22/12/2026, no convite e no lembrete), `{{prazo}}`, `{{link}}` por extenso), em chips para inserir, a prévia ao vivo
  e o Restaurar do texto padrão; até 1.024 caracteres, com `{{codigo}}` obrigatório nos códigos e `{{link}}` nos
  avisos. Guardado em `whatsapp_actions.options.text` (era `qr_text` até a migração `whatsapp_conversation_windows`);
  igual ao padrão, guarda vazio (acompanha as melhorias do padrão). A linha em que todas as variáveis ficam vazias sai
  inteira (o prazo de um envelope sem prazo), `()` vazio some e "Olá, ." vira "Olá." (`PlainTexts::fill`, e
  `plainText.ts` na prévia). Texto editado sem `{{acao}}` vale só para quem assina; os outros recebem o padrão, com o
  verbo deles. O primeiro nome leva o tratamento ("Dr. João", `SmsService::firstName`). Os modelos da Meta seguem com
  "assinar" até a próxima revisão deles. O teste usa o texto salvo. O mesmo texto vale na Cloud API com a conversa aberta (abaixo):
  um editor só (`WaTextEditor.vue`), nos dois métodos.
- **Freio (`Qr\QrSender`):** com a sessão fora (`WORKING` é a única que envia), o 463 ou o 475, nada sai; no 463/475 a
  pausa vai até o fim informado pelo WAHA (ou 6 h) e o Superadmin recebe o aviso `platform.whatsapp_qr`. **Retomar agora**
  (Conexão) acaba com a pausa e acorda os avisos que esperavam o fim dela (`QrConnection::resume`). **Nunca**
  reinicia nem pareia de novo sozinho. Limites por hora e por dia (padrão 60 e 400), em que a mensagem "Sem confirmação"
  também conta, porque pode ter saído (23/12/2026), e, entre avisos, um intervalo
  sorteado entre `min_interval` e o dobro (padrão 20 a 40 s; `nextSlot`, reservado com trava), conferido de novo na hora
  de sair (`claimTurn`, 22/12/2026): no fim de um bloqueio, na volta da sessão ou depois de a fila parar, os avisos que
  venceram juntos saem um por vez, na ordem; "digitando" de 1 a 2,5 s
  antes de cada aviso, nunca nos códigos. O número de destino passa por `check-exists` (acerta o 9º dígito; guardado 30
  dias).
- **Envio em massa (23/12/2026):** o número é um só para todas as contas, então os avisos de um lote (`whatsapp_messages.bulk`:
  os convites que ele manda e, depois, os lembretes automáticos e os avisos de prazo dos envelopes dele) têm a fila deles, a
  `slow`, com horário e vez próprios. Usam no máximo **metade** do limite por hora e do limite por dia (com o padrão, 30 e 200) e
  só saem sem outro aviso na fila (`QrSender::bulkWait`): convite avulso, código e lembrete das outras contas saem como se o
  lote não existisse. O que passa do limite do dia sai no seguinte, das 8h às 20h de Brasília, e cada um espera até 14 dias
  (`SendWhatsAppQrMessage::BULK_WAIT_HOURS`), também com o número fora do ar. O convite da vez seguinte, a correção e os botões
  Reenviar e Lembrar são de um envelope só e vão na fila comum. Os lembretes contam de quando o convite saiu, e não de quando o
  lote foi criado.
- **Reserva dos códigos:** o código que não sai pelo número (sessão fora, freio, limite ou erro) vai pela Cloud API, se
  a ação estiver pronta lá; sem ela, ou se a Meta também recusar (token vencido, pagamento, limite; 22/12/2026),
  `QrUnavailable`, e `WhatsAppCodes` manda **o mesmo código** por SMS (`SmsService::sendNow`) nas finalidades com SMS
  (celular, senha, signatário e entrar). O registro guarda por onde o código saiu (`whatsapp_codes.via`, `sentVia`), e a tela, a
  trilha (`sms_code_sent`, `signature_token_verified`), o comprovante e a verificação dizem esse canal
  (`recipients.code_via`, 22/12/2026). Na recuperação de senha e ao entrar com o celular, a tela cita as duas possibilidades para qualquer pedido: o
  canal de verdade diria se a conta existe. Na verificação em duas etapas, sem SMS,
  a pessoa tenta de novo ou usa um código de recuperação. Os avisos não têm reserva: esperam na fila
  (`SendWhatsAppQrMessage`, até 24 h), também com o número desconectado (22/12/2026), e depois ficam em Envios com falha. Se o
  número só volta depois dessas 24 h (bloqueio ou cota com data), a mensagem falha na hora e quem enviou é avisado, em vez de ler que
  ela sai sozinha.
  Na hora de sair, só vai o que ainda vale (`QueuedNotices`, `docs/integracoes/mail.md`); com o envelope em correção, o
  convite que não saiu espera por ela.
- **Webhook:** `POST /webhooks/whatsapp-qr`, HMAC SHA-512 do corpo (`X-Webhook-Hmac`) com o segredo da integração. O WAHA
  só assina `session.status` e `message.ack` (entregue e lida); o evento `message` (o que chega ao número) nem é
  pedido e, se viesse, seria ignorado. `whatsapp:qr-check` (a cada 5 min) relê a sessão, o bloqueio e a cota, só
  leitura.
- **O que chega não fica no WAHA** (22/12/2026): a sessão é criada e atualizada com o armazenamento do motor GOWS desligado
  (mensagens, conversas, contatos e o resto de `config.gows.storage`, `WahaClient::STORAGE_OFF`; no WAHA, desligar todas as
  opções vale desde a versão 2026.8.1). Nem o envio nem a situação das mensagens dependem dele. A sessão que já existia antes
  de uma mudança dessas é refeita em Conexão, uma vez e fora de um bloqueio (463): Desconectar, que apaga os dados dela no
  WAHA, Conectar pelo QR Code e Usar o QR Code. Para conferir, `php artisan whatsapp:qr-check` avisa quando a sessão em uso
  guarda mensagens; ou mande uma ao número e veja que `GET /api/{sessão}/chats` do WAHA não a traz.
- **Registro:** `whatsapp_messages.provider` (`cloud` ou `qr`), sem o texto, como antes; a cota do plano conta igual. Na
  fila, os jobs do WhatsApp vão cifrados, como os de SMS e os e-mails (`ShouldBeEncrypted`, 22/12/2026).
- **Instalar:** no `.env` do host, `WAHA_API_KEY=sha512:<hash da chave>`; `docker compose --profile waha up -d waha`; em
  Conexão › QR Code, o endereço `http://waha:3000`, a chave em claro e Salvar; Conectar pelo QR Code com o celular do
  número; Usar o QR Code. Na hospedagem compartilhada não há contêiner: só com um WAHA externo (endereço na integração).
- **Cuidados (na tela):** número dedicado, antigo, com chip e perfil preenchido; abrir o WhatsApp no celular ao menos a
  cada 14 dias; não desconectar e conectar à toa, nunca durante o 463; limites baixos nas primeiras semanas.

## Texto comum com a conversa aberta (Cloud API, 15/12/2026)

- **O quê:** na Cloud API, quem escreveu ao número da plataforma nas últimas 24 h (a janela de atendimento da Meta)
  recebe o texto comum da ação (`PlainTexts`, o mesmo do QR Code, editado num lugar só) no lugar do modelo, como
  mensagem de texto (`type: text`, sem prévia do link). A Meta não cobra a mensagem comum na janela, e o texto é o que o
  Superadmin escreveu. Vale para as ações com texto (`PlainTexts::SUPPORTED`: códigos, convite, lembrete e concluído);
  a assinatura pelo WhatsApp (PDF, botões e Flow) segue só pelo modelo, com a regra própria do documento assinado.
- **Onde:** Superadmin › WhatsApp › Mensagens, interruptor **Texto comum com a conversa aberta** (só com a Cloud API em
  uso; `PUT superadmin/whatsapp/texto-comum`, setting `whatsapp.session_text`), ligado na produção em 22/12/2026. Na janela de
  cada ação, abaixo do modelo, o editor do texto (o mesmo do QR Code) e a prévia; na lista, "Conversa aberta: texto
  padrão/editado" embaixo do modelo.
- **Envio (`WhatsAppService::sessionText` e `deliver`):** com a opção ligada e a conversa aberta com o celular, o
  registro é criado como sempre (com o modelo, para a reserva) e vai o texto; aceito, o histórico fica sem o modelo
  (`template_name` vazio). A Meta recusou (131047, a conversa fechou antes do previsto, ou outro erro), vai o modelo no
  mesmo registro; erro transitório na fila tenta de novo, e a última tentativa já vai pelo modelo. A ação continua
  precisando do modelo aprovado: ele é a reserva. A cota do plano conta igual, saia o texto ou o modelo (decisão do
  dono, 15/12/2026). O teste do Superadmin usa o texto quando a conversa com o celular do teste está aberta e avisa.
- **Conversa aberta (`ConversationWindows`, tabela `whatsapp_windows`):** do campo `messages` do webhook da Meta, só o
  número de quem mandou e a hora da mensagem; o número fica num HMAC com a `APP_KEY` (no formato do WhatsApp, o celular
  brasileiro sem o 9, que casa o `wa_id` da Meta com o número com o 9 do app), nunca em claro, e o conteúdo segue
  descartado sem leitura. 23 h de validade (1 h de margem); mensagem reentregue com mais de 23 h não reabre; o
  `model:prune` de hora em hora apaga o que passou de 24 h. Desligada, nada é guardado, e desligar apaga tudo. No modo
  QR Code, nada é registrado.
- **Pendente:** a Política de privacidade ainda não cita o registro do número (em hash) e da hora da última mensagem
  recebida, por 24 h; foi ligado antes da revisão (`docs/pendencias.md`).

## Conectar pela tela da Meta (24/12/2026)

Na aba Conexão, a Cloud API se conecta de duas formas, que gravam as mesmas credenciais: **Manual** (colar o token e os IDs,
como sempre) e **Pela tela da Meta**. Na segunda, a pessoa clica em **Continuar na Meta**, entra com o Facebook de quem
administra o portfólio, volta, escolhe o número e clica em **Conectar este número**. O token permanente é gerado no servidor.

- **O aplicativo:** o **ODSign**, do portfólio **Orvya Digital**, o mesmo das credenciais. É o Login do Facebook para Empresas,
  por redirecionamento, sem o SDK da Meta na página.
- **Por que não o Cadastro incorporado (Embedded Signup):** ele conecta contas de clientes, e a Meta recusa a conta que está no
  portfólio dono do aplicativo (erro 3441128). A conta WhatsApp Business do ODSign está nesse portfólio.
- **O que acontece no servidor** (`MetaLogin`, `MetaLoginClient`, `WhatsAppMetaController`): confere o `state` da sessão (15 min,
  uma vez); troca o código pelo token da pessoa; confere no `debug_token` o aplicativo, o tipo e as permissões; lê portfólios,
  contas, números e usuários do sistema. Ao concluir, usa o usuário do sistema escolhido (ou o **ODSign**, criado como
  funcionário se não existir), dá a ele o controle da conta (`assigned_users`, `MANAGE`), gera o token sem validade
  (`access_tokens`), confere que ele lê o número, salva, liga a integração, configura o webhook e testa.
- **O que está em uso só muda no fim:** recusa da Meta em qualquer passo anterior deixa as credenciais como estavam. Falha só no
  webhook ou no teste não desfaz a conexão: a tela diz o que faltou, e os botões da aba repetem.
- **O token da pessoa** fica cifrado no cache por até 15 min, nunca vai à tela, ao log nem às credenciais, e sai ao concluir ou
  cancelar. O token anterior do ODSign continua valendo na Meta até ser revogado lá.

**Preparar o aplicativo, uma vez só**, em developers.facebook.com › Meus aplicativos › ODSign:

1. Adicione o produto **Login do Facebook para Empresas**.
2. Em **Configurações** do login, ligue o login do OAuth do cliente e da Web e cole em **URIs de redirecionamento do OAuth
   válidos** o endereço que a aba Conexão mostra (`APP_URL/superadmin/whatsapp/meta/retorno`).
3. Em **Configurações** (Configurations), crie uma do tipo **geral**, com o **Token de acesso do usuário** e as permissões
   `business_management`, `whatsapp_business_management` e `whatsapp_business_messaging`. O token de usuário do sistema não serve
   aqui: a Meta só o entrega a portfólios de clientes.
4. Copie o **ID da configuração** para a aba Conexão › Pela tela da Meta e salve.
5. Em **Análise do app › Permissões e recursos**, peça o **acesso avançado** a `public_profile`: a Meta o exige para usar este login
   (o requisito é a verificação da empresa). As outras permissões ficam no acesso padrão, que vale para quem tem função no app.

Os cinco passos foram feitos em 24/12/2026 (configuração **WhatsApp do ODSign**). Falta a primeira conexão de verdade.

Quem entra precisa ter função no aplicativo e controle total do portfólio. **Ainda não conferido com a Meta de verdade** (os
testes usam respostas simuladas): o limite de usuários do sistema do portfólio e a atribuição da conta a eles. Se a Meta recusar
criar o ODSign, escolha um usuário do sistema que já existe.

## Configuração na Meta (passo a passo)

Para o método Manual. Pela tela da Meta, os passos 2 a 5 são feitos pelo ODSign (seção acima).


1. **Meta for Developers**: crie um app do tipo Empresa e adicione o produto WhatsApp. Anote o **ID do app** e o **segredo do app** (Configurações › Básico).
2. **Gerenciador de Negócios › Usuários do sistema**: crie um usuário (Admin), atribua o app e a conta WhatsApp Business (acesso total) e gere um token **sem expiração** com `business_management`, `whatsapp_business_management` e `whatsapp_business_messaging`.
3. **WhatsApp Manager**: anote o **ID da conta WhatsApp Business** e o **ID do número** (não é o telefone). O número precisa estar "Conectado" na Cloud API; se não estiver, registre em Superadmin › WhatsApp › Visão geral › Registrar (PIN de 6 dígitos).
4. **Superadmin › WhatsApp › Conexão**: cole os dados, salve (o token de verificação é gerado), ligue e **Testar conexão**.
5. **Webhook**: em Superadmin › WhatsApp › Visão geral › Webhook, **Configurar automaticamente** (com ID e segredo do app: `POST /{app-id}/subscriptions` com a URL `APP_URL/webhooks/whatsapp`, o token de verificação e os campos `messages, message_template_status_update, message_template_quality_update, template_category_update, phone_number_quality_update, phone_number_name_update, account_update, account_review_update, business_capability_update, user_preferences`; e `POST /{waba-id}/subscribed_apps`). `user_preferences` foi inscrito em produção em 11/11/2026. Sem o ID/segredo, configure a mesma URL e token no App Dashboard › WhatsApp › Configuração. O app da Meta precisa estar em modo **Live** para receber webhooks.
6. **Modelos**: "Criar modelos recomendados" (código de autenticação, convite, lembrete e conclusão) ou use os já aprovados na conta e clique em **Associar automaticamente** (Mensagens).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\WhatsApp\MetaClient` | Graph API: `account`, `phoneNumbers` (com `whatsapp_business_manager_messaging_limit`, que substitui `messaging_limit_tier`), `subscribedApps`, `subscribeApp`, `subscribeAppWebhook`, `debugToken`, `registerNumber`, `templates` (paginado), `template`, `createTemplate`, `editTemplate`, `deleteTemplate` (`name` + `hsm_id` na query), `sendTemplate` (número **sempre com "+"**: sem ele a Meta completa com o DDI do número da plataforma; `biz_opaque_callback_data` = `odsign:{id}`), `validSignature`. `appsecret_proof` em todas as chamadas quando há segredo do app. Campo inexistente na versão (erro 100) repete só com os essenciais. |
| `App\Services\WhatsApp\MetaApiException` | erros da Meta traduzidos (190, 200, 131026, 131047, 131056, 132000/132001/132012/132018, 133010, 135000, 368…), sem o token; `publicMessage()` para usuários/signatários; `transient()` decide retentativa da fila. `unconfirmed` (22/12/2026, também na `WahaException`): a Meta ou o WAHA recebeu o pedido e não respondeu, ou respondeu sem o ID da mensagem (200 vazio ou a página de um intermediário, 23/12/2026); a mensagem fica "Sem confirmação", conta na cota e não é repetida, e o remetente é avisado (na Cloud API, a situação do webhook a encontra por `odsign:{id}`). |
| `App\Services\WhatsApp\WhatsAppService` | `status/ready/resolve` (ação pronta ou a reserva), `phoneVerificationRequired`, `quota/hasQuota/senderOptions`, `sendNow` (códigos, síncrono), `queue` (avisos, job `SendWhatsAppMessage` com 3 tentativas; ação que deixou de estar pronta fica registrada como "Falhou"), `notifyRecipient` (só forma de envio WhatsApp; a trilha registra o envio no aceite, `QueuedNotices`), `deliver`, `suggest/autoLink` (associação automática), `refreshSnapshot`, `syncTemplates`, `create/edit/deleteTemplate`, `handleWebhook` (situação das enviadas e eventos de modelos, número e conta), `webhookSecrets`. |
| `TemplateBuilder` / `TemplateSchema` / `WhatsAppActions` | formulário → corpo da Meta (variáveis nomeadas no editor viram `{{1}}…`, com a correspondência guardada em `whatsapp_templates.variables`); parâmetros, palpite pelo texto, associação, avisos e `components` do envio; catálogo de ações e modelos recomendados. |
| `WhatsAppCodes` | códigos de 6 dígitos (finalidades `phone`, `password`, `signing`, `two_factor` e `login`; `sendFirst` envia sem o intervalo de reenvio quando não há código valendo, só no passo do login das duas etapas): HMAC (nunca em texto), 10 min, 5 tentativas, reenvio a cada 60 s, até 5 por hora por pessoa e finalidade. Um novo código só invalida os anteriores depois que a Meta aceita o envio (falha no reenvio mantém o código já recebido). Cada tentativa é reservada no banco antes da conferência (`attempts < 5`, atômico) e o código é consumido uma vez só, mesmo com pedidos simultâneos. |
| Controllers | `Superadmin\WhatsAppController`, `WhatsAppWebhookController` (`GET/POST /webhooks/whatsapp`), `Auth\PhoneVerificationController` (`/confirmar-celular`), `Auth\PasswordController` (`/esqueci-senha/whatsapp`, `/esqueci-senha/codigo`), `SigningController` (`/assinar/{token}/token/enviar` do código da assinatura e `/assinar/{token}/whatsapp[/enviar]` do código para abrir dos envelopes antigos), rota curta `/s/{token}` → `/assinar/{token}`. |
| Agendador | `whatsapp:sync` de hora em hora (modelos, números e situação da conta, também sem webhook). |
| Tabelas | `whatsapp_templates`, `whatsapp_actions`, `whatsapp_messages` (histórico e cota, sem o texto da mensagem; `wa_id` com o que a Meta devolve no envio), `whatsapp_codes`; `users.phone/phone_verified_at`, `recipients.phone/auth_method/whatsapp_auth`, `plans.max_whatsapp_month`. |

## Regras importantes

- **O que sai e quando** (22/12/2026): os códigos (`whatsapp_codes`) saem todo dia com mais de 30 dias (`PrunesCodes`, no `model:prune` das 04:10 UTC). Excluir o envelope, o usuário ou a conta tira do histórico o celular e o ID da mensagem (o `wamid` da Meta leva o celular dentro) e, do QR Code, a conversa guardada no cache; a linha fica, porque conta na cota do plano e nos limites do número (`PersonalTraces`).
- **Códigos**: pedir um novo código só invalida o anterior quando a Meta aceita o envio; se o reenvio falhar, o código já recebido continua valendo até expirar. No máximo 5 conferências por código, também com pedidos em paralelo (a tentativa é reservada antes de conferir); depois disso nem o código certo vale. Um código certo só é aceito uma vez.
- **Celular**: guardado só com dígitos e DDI (`App\Support\Phone`); sem "+" o número é brasileiro (DDD + 8 ou 9 dígitos). Trocar o número de um usuário (admin ou Superadmin) zera a confirmação. O que a Meta devolve no envio (`contacts[].wa_id`) fica em `whatsapp_messages.wa_id`; status são casados pelo `wamid`, nunca pelo telefone (a Meta pode tirar o 9º dígito de números brasileiros antigos). Na chamada à Cloud API (`MetaClient::sendTemplate`) o celular brasileiro vai **sem o 9 inicial** (`Phone::whatsapp`: 55 11 99234-5678 → +55 11 9234-5678); o número gravado, exibido e mascarado continua com o 9.
- **Forma de envio do destinatário** (tela Preparar): E-mail ou WhatsApp, um por destinatário. O WhatsApp é o padrão de quem entra agora (08/12/2026, `defaultChannel` em `Prepare.vue`; nos apps, `Capabilities.defaultChannel`) quando o convite está pronto, incluído no plano e com cota no mês; senão, e-mail. Seguem no e-mail "Sou o único signatário", Incluir-me, o contato sem celular, quem usa o código por e-mail e os modelos (ao usar o modelo, quem ainda não tem contato começa no WhatsApp). WhatsApp grava só o celular (e-mail vazio) e só aparece quando o convite pelo WhatsApp está pronto e incluído no plano; `EnvelopeService::sendErrors` barra o envio se deixar de estar ou se a cota restante não comportar os convites (08/12/2026, como no SMS). Convite, lembretes e o documento concluído vão pelo WhatsApp (veja "Mensagens enviadas"); auditoria e certificado mostram o celular (`Recipient::contactLabel()`).
- **Confirmação do celular**: opcional desde 25/12/2026, com o convite no Início (`docs/modulos/cadastro-publico.md`). Só trava o acesso quando a ação "Confirmação do celular" está pronta e com **Confirmação obrigatória para usar o app** ligada (nasce desligada); sem WhatsApp configurado ninguém fica preso. Superadmins e o "acessar como" não são bloqueados. O número só é gravado depois do código certo.
- **Recuperação de senha**: código no celular **confirmado** da conta; a resposta é sempre a mesma (não revela e-mails nem celulares); o código certo gera o mesmo token de redefinição do link por e-mail.
- **Código do signatário** (`signing_code`, antes "Código para abrir o documento"): leva o código da assinatura da forma de autenticação "Código pelo WhatsApp" (`SigningService::sendToken` quando o signatário clica em **Assinar**; o código é conferido em `SigningService::authenticate` antes de concluir e `signature_token_verified` vai para a trilha). O código só aparece disponível em Preparar com a ação pronta (`ready('signing_code')`), incluída no plano e com cota no mês (`EnvelopeService::authOptions`). Em envelopes antigos com `whatsapp_auth` (a tela Preparar não grava mais; a API ainda aceita), continua o código para abrir: documento, campos e downloads fechados até o código (depois do código de acesso, se houver os dois). Envio, falha e confirmação vão para a trilha de auditoria e o certificado. Detalhes em `docs/modulos/auth-document.md`.
- **Cota**: contam convite, lembrete, documento concluído e o código do signatário; não contam confirmação do celular e recuperação de senha; falhas e não enviadas não contam (`WhatsappMessage::countingQuota`). Cota esgotada: avisos ficam "Não enviada" (o e-mail segue), o "Código pelo WhatsApp" fica indisponível em Preparar e o envio de envelope com token (ou com o código antigo) pelo WhatsApp é barrado; o código de um envelope já enviado sai mesmo assim (a assinatura não trava). Plano com 0 esconde a opção na tela Preparar.
- **Modelos**: só aprovados são enviados. Códigos funcionam com modelos de **Autenticação** (botão "Copiar código"; texto padrão da Meta em pt_BR: "Seu código de verificação é *{{1}}*. Para sua segurança, não o compartilhe." / "Expira em 10 minutos.") e, a pedido, também com modelos de **Utilidade** que tenham o código num parâmetro (ou botão "copiar código"); a tela avisa que a Meta exige Autenticação para códigos e pode recusar/reclassificar o modelo ou restringir os modelos de utilidade da conta. Num modelo de Utilidade sem esse código, a palavra "código" no texto, no cabeçalho, no rodapé ou no botão é apontada no campo (`TemplateBuilder::problems`, 23/12/2026, também enquanto se digita): a Meta a lê como código de acesso, e foi por ela que recusou um modelo em 11/12/2026. O `odsign_assinar` recomendado ainda a tem ("Código de verificação" do documento); trocar o texto pede nova aprovação da Meta.
- **Links nos botões**: link pessoal = `APP_URL/assinar/{{1}}`, `APP_URL/s/{{1}}` ou, com o domínio curto no ar, `ods.li/s/{{1}}` (token do destinatário, 11 caracteres; os antigos, de 40, valem até expirar). O endereço do botão é parte do que a Meta aprova. **Botão no ods.li** (25/12/2026, [`../modulos/links-curtos.md`](../modulos/links-curtos.md)): com o interruptor **Links do app pelo ods.li** ligado, **Criar recomendados** cria `odsign_convite_v3`, `odsign_lembrete_v3` e `odsign_concluido_v4`, com o texto dos anteriores e o botão novo (`WhatsAppActions::SHORT_NAMES`); aprovados, troque em Mensagens. Até lá, e se a Meta recusar o domínio curto, os de hoje seguem enviando com o endereço do app. Botões em `APP_URL/envelopes/{{1}}` (dos antigos avisos ao remetente) não servem mais para nenhuma ação.
- **Remetente**: não recebe avisos pelo WhatsApp (tem e-mail); o celular dele serve só para a confirmação e a recuperação de senha.
- **Webhook**: assinatura `X-Hub-Signature-256` conferida no corpo bruto com o segredo do app (sem segredo, tudo é recusado); status só avançam (lida não volta a entregue; "lida" preenche "entregue"); `pricing.type` = `regular` marca cobrança (`billable` está obsoleto); idioma do webhook com hífen (`pt-BR`) casa com `pt_BR` (pelo nome e idioma quando o ID do modelo não é conhecido); um status com campos em formato inesperado (erro, preço) é gravado só com o que é texto e não impede os demais status do mesmo lote; reclassificação de categoria com aviso prévio (24 h) vira observação no modelo e aviso no sino de quem tem Integrações (`platform.whatsapp_template`, 23/12/2026: um por modelo, categoria e data), enquanto ainda dá para mudar o texto; o de Autenticação pode ser recusado, em vez de só trocar de categoria, e o aviso diz isso; a mudança feita, pelo webhook ou na leitura de hora em hora, e a recusa também avisam; mudanças em números/conta ficam no retrato ("há mudanças na Meta") até a próxima leitura.
- **Número que envia** (Visão geral › "Usar este", com a confirmação do que muda: códigos, convites, lembretes e avisos de todas as contas passam a sair do número escolhido): grava o ID do número nas credenciais (aba Conexão). Com a integração desligada no painel o envio segue pelo `.env` (`WHATSAPP_PHONE_NUMBER_ID`) e a tela avisa isso em vez de confirmar a troca.
- **Envios com falha** (`?tab=falhas`, `WhatsAppController::failures`): as mensagens que a Meta recusou ou não confirmou (`failed` e `uncertain`, com o código e o texto do erro) ou que nem saíram (`skipped`, pela cota, e `canceled`, que perderam o sentido na fila), com a data, a ação e o modelo, o destino mascarado (`Phone::mask`) e a conta; filtros `failure` (failed | skipped) e `period` (today, 7d, 30d padrão, month, all). O cartão "Mensagens no mês" leva às falhas do mês. Mesmo componente do SMS (`ChannelFailures`).
- **Qualidade do número**: a cada leitura dos números (Sincronizar, Testar conexão e `whatsapp:sync`, de hora em hora) a classificação da Meta é comparada com a última conhecida (`WhatsAppService::watchQuality`, Setting `whatsapp.number_quality`); se cair (alta → média ou baixa, média → baixa), aviso `platform.whatsapp_quality` no sino de quem tem Integrações, um por número, classificação e dia. O webhook `phone_number_quality_update` não traz a classificação (só a mudança de capacidade de envio): continua só marcando o retrato como desatualizado.
- **Exclusão de modelo**: é na Meta e não tem Desfazer (como toda exclusão do ODSign desde 02/12/2026): confirmação antes; modelo aprovado excluído bloqueia o nome por 30 dias; desativado não pode ser excluído.

## Conexão real (10/11/2026, histórico)

Analisada pelo app em 10/11/2026 17:24–17:35 (somente leitura na Meta):

- Conta do WhatsApp Business da operação (`1686120166419590`; o nome exibido ainda é o da empresa e deve passar a ser o do ODSign, `docs/relatorios/2026-11-alinhamento.md`, BRL, fuso 25 = São Paulo), revisão **aprovada**, app inscrito, webhook recebendo eventos, token permanente de usuário do sistema com as permissões certas, Graph API v23.0 (configurada no painel; ainda aceita até 08/10/2027).
- **Verificação da empresa pendente** (erro 141010): limite do portfólio em **250 pessoas/dia** e saúde "Limitada". Número **+1 711-814-9363** conectado à Cloud API, nome de exibição ainda não aprovado (o limite sobe depois da aprovação).
- **17 modelos**: 13 aprovados já existentes (`odsign_envelope_*`, `odsign_recipient_signed`, botões em `/s/{{1}}` e `/envelopes/{{1}}`) e 4 recomendados em análise (`odsign_convite`, `odsign_lembrete`, `odsign_expiracao`, `odsign_concluido`). O recomendado de código (`odsign_codigo`, Autenticação) é recusado na criação com o erro `code 10 / error_subcode 2388185` — "Esta conta do WhatsApp Business não tem permissão para criar um modelo de mensagem" (nova tentativa em 10/11/2026 às 17:40). Modelos de utilidade são criados normalmente e a prévia de autenticação em pt_BR responde, então o bloqueio é da categoria Autenticação: fornecedores da Cloud API documentam esse erro para contas ainda não elegíveis a modelos de Autenticação (verificação da empresa concluída e, em alguns casos, volume mínimo de conversas). A página de autenticação da Meta não lista esses critérios; o app mostra essa explicação no erro e um aviso na Visão geral enquanto a verificação está pendente.
- **Associação automática** (só aprovados): convite → `odsign_envelope_invite`, reenvio → `odsign_envelope_resend`, lembrete → `odsign_envelope_reminder`, concluído → `odsign_envelope_completed`, cópia → `odsign_envelope_copy`, recusado → `odsign_envelope_declined`, anulado → `odsign_envelope_voided`, expirado → `odsign_envelope_expired`, remetente: participante assinou → `odsign_recipient_signed`, concluído → `odsign_envelope_completed_sender`, recusado → `odsign_envelope_declined_sender`, expirado → `odsign_envelope_expired_sender`. `odsign_envelope_delegated` fica sem ação (o app não tem delegação). Desde 11/11/2026 só convite, lembrete e concluído continuam associados; os demais modelos ficam sem ação e podem ser excluídos na Meta.
- **Sem modelo**: confirmação do celular, recuperação de senha e código para abrir o documento (nenhum modelo da conta tem parâmetro de código) e "expira em breve" (o `odsign_expiracao` ainda está em análise; "Associar automaticamente" liga quando aprovar).

## Desvio do webhook no número

Outro sistema ligado ao mesmo número pode pôr o endereço dele no número (`webhook_configuration.override_callback_uri`), e a situação dos envios deixa de chegar ao ODSign. A aba Conexão avisa, na leitura seguinte dos números (de hora em hora), e WhatsApp › Conexão › **Configurar automaticamente** tira o desvio (`MetaClient::clearNumberOverride`).

## Testes

`tests/Feature/WhatsAppIntegrationTest.php` (todos com `Http::fake` e `Http::preventStrayRequests()`): celular (normalização, máscara), cliente (número com "+", `appsecret_proof`, token fora das mensagens, exclusão com query), montagem dos modelos e regras da Meta, recomendados e associação, ação sem parâmetros associados, teste pelo Superadmin e permissões, webhook (verificação, assinatura, status em ordem, preço, modelo recusado com idioma `pt-BR`, reclassificação), confirmação obrigatória do celular (intervalo, tentativas, troca pelo admin), pré-cadastro com celular, recuperação de senha pelo WhatsApp, convite e cota do plano (esgotada = "Não enviada"), plano sem WhatsApp, código do signatário (documento fechado, auditoria), limites de plano/conta, teste de conexão e retrato, link curto `/s/`, associação automática com modelos iguais aos da conta real, código em modelo de utilidade (com botão copiar código), só o essencial pelo WhatsApp (e-mail como forma de envio não recebe convite; reenvio com o modelo do convite; expiração como lembrete; concluído só sem e-mail; nada na anulação, na recusa e para o remetente), reenvio de código com falha (o anterior continua valendo) e com sucesso (o anterior deixa de valer), teste do Superadmin sem erro de teste antigo e webhook sem segredo (tudo recusado) com reentrega idempotente e corpo adulterado recusado; no máximo 5 tentativas por código e uso único; evento de modelo com `pt-BR` casado pelo nome e idioma (sem o ID); status em formato inesperado sem perder o resto do lote; selo de cota só nas mensagens que contam; escolha do número com a integração desligada. Em `tests/Feature/WhatsAppSigningTest.php`, também o PDF em multipart (sem o JSON), o modelo de assinatura sincronizado sem a correspondência e a nova associação quando o texto do modelo muda. Os testes rodam sempre no SQLite em memória (`phpunit.xml` ignora o cache de produção; `tests/TestCase.php` recusa outro banco).

## Integridade

### Revisão de 10/11/2026 18:30 — status: ÍNTEGRO

Escopo: `MetaClient` (todas as chamadas, `appsecret_proof`, v27.0, "+" no número, `validSignature`), `MetaApiException`, `WhatsAppService` (status/ready, `phoneVerificationRequired`, cota, `sendNow`, `queue`/`notifyRecipient`/`notifySender`, `deliver`, retrato, modelos, `handleWebhook`), `TemplateBuilder`, `TemplateSchema`, `WhatsAppActions`, `WhatsAppCodes`, `Superadmin\WhatsAppController`, `WhatsAppWebhookController`, `Auth\PhoneVerificationController`, `Auth\PasswordController`, `SigningController`/`SigningService`, `EnsurePhoneVerified`, job `SendWhatsAppMessage`, `IntegrationController`/`IntegrationConfigurator`, `EnvelopeService::sendErrors`, `Notifier`, rotas e telas (VerifyPhone, PasswordCode, ForgotPassword, Signing/Show, Prepare e Superadmin › WhatsApp).

Conferido sem achados: rotas do Superadmin todas sob `superadmin:integrations` e nenhuma rota de conta/usuário para conectar WhatsApp; webhook com HMAC do corpo bruto (sem segredo, 401; sem token de verificação, 403), status que só avançam e reentrega idempotente; códigos só como HMAC (com a `APP_KEY`), 10 min, reenvio a cada 60 s e 5 por hora; recuperação de senha com a mesma resposta e o mesmo redirecionamento para qualquer e-mail; cota só nas ações de envelope, código do signatário com `force`, plano com 0 escondendo a opção e barrando o envio; token e segredo fora das mensagens (`hide()`), dos logs, do log de atividades (`credentials` excluído) e das telas (mascarados); celular sempre por `Phone` (mutators de `User`/`Recipient`).

Achados e correções:

1. **Testes rodando no banco MySQL de produção (alta, corrigido).** O `php artisan test` da revisão usava a configuração em cache do `php artisan optimize` (`bootstrap/cache/config.php`, `APP_ENV=production`, MySQL `odsign`): o Laravel ignora o `phpunit.xml` quando a configuração está em cache. Os testes rodavam dentro de transações sobre os dados reais (135 de 209 falhavam com "Duplicate entry 'whatsapp'/'asaas'" por causa das integrações reais). O `migrate:fresh` do `RefreshDatabase` só não apagou o banco porque, em "production", ele pede confirmação. Correção: `phpunit.xml` aponta `APP_CONFIG_CACHE`/`APP_ROUTES_CACHE`/`APP_EVENTS_CACHE` para arquivos inexistentes e força (`force="true"`) `APP_ENV=testing`, SQLite em memória, e-mail `array` e fila `sync`. O `tests/TestCase.php` passou a recusar a execução (antes de qualquer migração) com configuração em cache, fora do ambiente `testing` ou com banco diferente de SQLite.
2. **Limite de 5 tentativas burlável com pedidos simultâneos (média, corrigido).** `WhatsAppCodes::verify()` lia `attempts`, conferia e só depois incrementava: pedidos em paralelo (recuperação de senha sem login, com limite por IP) liam o mesmo contador e passavam de 5 palpites. O mesmo código certo também podia ser consumido duas vezes. Agora a tentativa é reservada com um `UPDATE … WHERE attempts < 5` atômico antes da conferência, e o consumo é condicional (`consumed_at IS NULL`).
3. **Um status malformado no webhook descartava o lote inteiro (baixa, corrigido).** `error_data.details`, `title` ou `pricing.category` em formato que não fosse texto lançavam erro no meio de `handleWebhook`, e os demais status do mesmo POST se perdiam: a Meta recebia 200 e não reenviava. Agora só textos são usados e entradas inválidas são ignoradas.
4. **Histórico marcava "conta na cota" em mensagens com falha (baixa, corrigido).** Em Superadmin › WhatsApp › Mensagens o selo usava só `counts_quota`. Agora segue a regra de `countingQuota`: falhas e não enviadas não contam.
5. **"Usar este" número com a integração desligada confirmava uma troca sem efeito (baixa, corrigido).** No modo `.env`, o ID gravado no painel não muda o número que envia. A tela agora avisa isso em vez de mostrar sucesso.

Testes adicionados ou fortalecidos em `tests/Feature/WhatsAppIntegrationTest.php` (todos com `Http::fake` e `Http::preventStrayRequests()`; nenhuma chamada à Graph API real): `test_code_allows_at_most_five_attempts_and_is_single_use`, `test_webhook_template_event_matches_pt_br_by_name_and_language_without_the_meta_id` (o teste anterior de `pt-BR` casava pelo ID, não pelo idioma), `test_webhook_status_with_unexpected_error_format_does_not_drop_the_rest_of_the_batch`, `test_message_history_only_marks_quota_for_messages_that_count`, `test_choosing_a_number_with_the_integration_off_warns_that_the_env_still_sends`.

Pendência registrada em `docs/pendencias.md` (decisão de produto, sem mudança de código): se a ação "Código para abrir o documento" deixar de estar pronta depois do envio, o signatário com código obrigatório fica sem acesso até o Superadmin corrigir (a segurança prevalece sobre dispensar o código sozinho).

Fora do alcance desta revisão (infraestrutura, somente leitura): o `CheckRunner` limpa o ambiente, mas não o cache de configuração. Com o `phpunit.xml` e a trava do `TestCase` o risco está coberto pelo próprio projeto.

Verificações executadas: `php artisan test` (214 testes, 34 em `WhatsAppIntegrationTest`, todos no SQLite em memória), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build` e `node scripts/sanitize-evidence.mjs --check`: todos passaram.

### Revisão de 10/11/2026 15:13 — status: ÍNTEGRO

Escopo: `MetaClient`, `MetaApiException`, `WhatsAppService`, `TemplateBuilder`, `TemplateSchema`, `WhatsAppActions`, `WhatsAppCodes`, `Superadmin\WhatsAppController`, `WhatsAppWebhookController`, `Auth\PhoneVerificationController`, `Auth\PasswordController`, `SigningController`/`SigningService` (código do signatário), middleware `EnsurePhoneVerified`, job `SendWhatsAppMessage`, `IntegrationController`/`IntegrationConfigurator`, `EnvelopeService::sendErrors`, `Notifier`, tela Preparar (opção do plano) e rotas.

Conferido sem achados: rotas do Superadmin sob `superadmin:integrations` (nenhuma conta conecta o próprio WhatsApp); webhook com HMAC do corpo bruto e o segredo do app (sem segredo, 401; sem token de verificação, 403); status só avançam e "lida" preenche "entregue"; idioma `pt-BR` casado com `pt_BR`; códigos só como HMAC, 10 min, 5 tentativas, 60 s; recuperação de senha com a mesma resposta para qualquer e-mail; cota só nas ações de envelope, sem contar falhas/não enviadas, código do signatário com `force` e plano com 0 escondendo a opção; token e segredo mascarados nas mensagens (`MetaApiException` via `hide()`), na tela de Integrações e nos logs; Graph API v27.0, `appsecret_proof` e número com "+".

Achados e correções:

1. **Reenvio de código com falha invalidava o código já recebido (média, corrigido).** `WhatsAppCodes::send()` marcava os códigos anteriores como usados antes de chamar a Meta; se o reenvio falhasse (limite por par, rede, número), o registro novo era apagado e a pessoa ficava sem nenhum código válido (signatário, confirmação do celular ou recuperação de senha travados até pedir outro, sujeito ao limite de 5 por hora). Agora os anteriores só deixam de valer depois do envio aceito.
2. **Teste de ação do Superadmin mostrava erro antigo (baixa, corrigido).** Em `Superadmin\WhatsAppController::testAction`, quando o envio era barrado antes de criar a mensagem (modelo não aprovado, ação incompleta), a tela exibia o erro da última mensagem de teste anterior daquela ação. Agora só considera mensagens criadas pelo próprio teste e, sem elas, mostra o motivo atual.

Testes adicionados em `tests/Feature/WhatsAppIntegrationTest.php`: `test_failed_resend_keeps_the_previous_code_valid`, `test_successful_resend_invalidates_the_previous_code`, `test_superadmin_test_shows_the_current_problem_not_an_old_error`, `test_webhook_refuses_everything_without_the_app_secret_and_reprocessing_is_idempotent` (todos com `Http::fake`; nenhuma chamada à Graph API real).

Verificações executadas: `php artisan test`, `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build` e `node scripts/sanitize-evidence.mjs --check`.

## Pendências

- Modelos recusados pela Meta (5 até 22/12/2026): rever em Superadmin › WhatsApp › Modelos e reenviar; apagar o `confirmacao_cadastro`, sem uso desde 07/12/2026.
- Na tela do código, dizer o canal de verdade quando ele saiu pela reserva (Cloud API ou SMS).
- Custos: a Meta cobra por mensagem entregue (Brasil ≈ US$ 0,0068 em utilidade e autenticação; desde 01/10/2026 utilidade dentro da janela de 24 h também é cobrada). O app ainda não mostra o custo estimado das mensagens da Meta (`pricing_analytics`).

## Regras do WhatsApp da plataforma (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

WhatsApp da plataforma (Cloud API da Meta ou QR Code, um por vez): exclusivo do Superadmin, um único número para todas as contas (ninguém conecta o próprio); ações em `App\Services\WhatsApp\WhatsAppActions`, envio por `WhatsAppService` (nunca chame a Graph API direto), celular sempre por `App\Support\Phone` (dígitos com DDI), cota por plano `max_whatsapp_month`. Pelo celular (WhatsApp e SMS) vai só o essencial e só para a forma de envio do destinatário: códigos, convite (também reenvio/correção), lembrete (também o aviso de expiração) e concluído para quem não tem e-mail; avisos ao remetente, recusa, anulação e expiração ficam no e-mail (`RETIRED` só nomeia o histórico). Não crie aviso novo pelo celular sem decisão de produto. Sem mensagem promocional; o que a pessoa responde não é lido nem guardado, fora o clique nos botões e a resposta do Flow da assinatura pelo WhatsApp (11/12/2026) e, com o Texto comum com a conversa aberta ligado, o número (em hash) e a hora da última mensagem recebida, por 24 h, nunca o conteúdo (15/12/2026). Com o método QR Code (15/12/2026), as mesmas ações saem como mensagens comuns pelo número do WAHA, um método por vez, e do WAHA só se lê a situação da sessão e das mensagens. Mudou o código da fila, `php artisan queue:restart`. Trocar as credenciais ou o número no painel reinicia a fila sozinho (10/12/2026); antes, o worker seguia com o ID antigo até reiniciar e a Meta respondia o erro 100 ("Object with ID … does not exist").
