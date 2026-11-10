# Integração WhatsApp (Cloud API da Meta)

WhatsApp **da plataforma**, exclusivo do Superadmin: uma única conta WhatsApp Business (WABA) da Meta envia, por modelos aprovados, os códigos de verificação, convites com link pessoal, lembretes e avisos de envelope. Contas e usuários **não** conectam o próprio WhatsApp; a quantidade de envios de cada conta segue o plano (`max_whatsapp_month`).

Documentação da Meta conferida em 10/11/2026 (árvore nova `developers.facebook.com/documentation/business-messaging/whatsapp/`): Graph API **v27.0** (04/11/2026) é a padrão; v21.0 é a mais antiga aceita (até 21/01/2027).

## Plano de implementação (como foi feito)

| Etapa | O que entrou |
|---|---|
| Conexão | Superadmin › Integrações › WhatsApp: token permanente de usuário do sistema, ID da WABA, ID do número, ID e segredo do app, token de verificação do webhook (gerado), versão da Graph API. Teste lê conta, números, token (`debug_token`), inscrição do app e traz os modelos. Cifrado no banco, mascarado na tela, `.env` como alternativa (`WHATSAPP_*`). |
| Painel | Superadmin › WhatsApp (menu próprio, módulo `superadmin.integrations`): Visão geral (primeiros passos, números, conta, webhook), Modelos (criar, ver, editar, duplicar, excluir, sincronizar, recomendados), Ações (modelo de cada ação, parâmetros, ligar, teste, associação automática) e Mensagens (histórico com situação de entrega). |
| Ações | Conta: confirmação do celular, recuperação de senha. Destinatários: código para abrir, convite, reenvio, lembrete, expira em breve, concluído, cópia, recusado, anulado, expirado. Remetente: participante assinou, concluído, recusado, expirado. |
| Cadastro | Celular (WhatsApp) nos formulários de usuário (obrigatório quando a confirmação é exigida); confirmação por código no primeiro acesso, antes de liberar o app (middleware `phone.verified`). |
| Cota | `plans.max_whatsapp_month` (0 = não incluído, vazio = ilimitado) e limite personalizado por conta; consumo na Visão 360° da conta e na tela Preparar. |

## Configuração na Meta (passo a passo)

1. **Meta for Developers**: crie um app do tipo Empresa e adicione o produto WhatsApp. Anote o **ID do app** e o **segredo do app** (Configurações › Básico).
2. **Gerenciador de Negócios › Usuários do sistema**: crie um usuário (Admin), atribua o app e a conta WhatsApp Business (acesso total) e gere um token **sem expiração** com `business_management`, `whatsapp_business_management` e `whatsapp_business_messaging`.
3. **WhatsApp Manager**: anote o **ID da conta WhatsApp Business** e o **ID do número** (não é o telefone). O número precisa estar "Conectado" na Cloud API; se não estiver, registre em Superadmin › WhatsApp › Visão geral › Registrar (PIN de 6 dígitos).
4. **Superadmin › Integrações › WhatsApp**: cole os dados, salve (o token de verificação é gerado), ligue e **Testar conexão**.
5. **Webhook**: em Superadmin › WhatsApp › Visão geral › Webhook, **Configurar automaticamente** (com ID e segredo do app: `POST /{app-id}/subscriptions` com a URL `APP_URL/webhooks/whatsapp`, o token de verificação e os campos `messages, message_template_status_update, message_template_quality_update, template_category_update, phone_number_quality_update, phone_number_name_update, account_update, account_review_update, business_capability_update`; e `POST /{waba-id}/subscribed_apps`). Sem o ID/segredo, configure a mesma URL e token no App Dashboard › WhatsApp › Configuração. O app da Meta precisa estar em modo **Live** para receber webhooks.
6. **Modelos**: "Criar modelos recomendados" (código de autenticação, convite, lembrete, expiração e conclusão) ou use os já aprovados na conta e clique em **Associar automaticamente** (Ações).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\WhatsApp\MetaClient` | Graph API: `account`, `phoneNumbers` (com `whatsapp_business_manager_messaging_limit`, que substitui `messaging_limit_tier`), `subscribedApps`, `subscribeApp`, `subscribeAppWebhook`, `debugToken`, `registerNumber`, `templates` (paginado), `template`, `createTemplate`, `editTemplate`, `deleteTemplate` (`name` + `hsm_id` na query), `sendTemplate` (número **sempre com "+"**: sem ele a Meta completa com o DDI do número da plataforma; `biz_opaque_callback_data` = `odsign:{id}`), `validSignature`. `appsecret_proof` em todas as chamadas quando há segredo do app. Campo inexistente na versão (erro 100) repete só com os essenciais. |
| `App\Services\WhatsApp\MetaApiException` | erros da Meta traduzidos (190, 200, 131026, 131047, 131056, 132000/132001/132012/132018, 133010, 135000, 368…), sem o token; `publicMessage()` para usuários/signatários; `transient()` decide retentativa da fila. |
| `App\Services\WhatsApp\WhatsAppService` | `status/ready/resolve` (ação pronta ou a reserva), `phoneVerificationRequired`, `quota/hasQuota/senderOptions`, `sendNow` (códigos, síncrono), `queue` (avisos, job `SendWhatsAppMessage` com 3 tentativas), `notifyRecipient`, `notifySender`, `suggest/autoLink` (associação automática), `refreshSnapshot`, `syncTemplates`, `create/edit/deleteTemplate`, `handleWebhook`, `webhookSecrets`. |
| `TemplateBuilder` / `TemplateSchema` / `WhatsAppActions` | formulário → corpo da Meta (variáveis nomeadas no editor viram `{{1}}…`, com a correspondência guardada em `whatsapp_templates.variables`); parâmetros, palpite pelo texto, associação, avisos e `components` do envio; catálogo de ações e modelos recomendados. |
| `WhatsAppCodes` | códigos de 6 dígitos: HMAC (nunca em texto), 10 min, 5 tentativas, reenvio a cada 60 s, até 5 por hora por pessoa e finalidade. Um novo código só invalida os anteriores depois que a Meta aceita o envio (falha no reenvio mantém o código já recebido). |
| Controllers | `Superadmin\WhatsAppController`, `WhatsAppWebhookController` (`GET/POST /webhooks/whatsapp`), `Auth\PhoneVerificationController` (`/confirmar-celular`), `Auth\PasswordController` (`/esqueci-senha/whatsapp`, `/esqueci-senha/codigo`), `SigningController` (`/assinar/{token}/whatsapp[/enviar]`), rota curta `/s/{token}` → `/assinar/{token}`. |
| Agendador | `whatsapp:sync` de hora em hora (modelos, números e situação da conta, também sem webhook). |
| Tabelas | `whatsapp_templates`, `whatsapp_actions`, `whatsapp_messages` (histórico e cota), `whatsapp_codes`; `users.phone/phone_verified_at`, `recipients.phone/whatsapp_auth`, `plans.max_whatsapp_month`. |

## Regras importantes

- **Códigos**: pedir um novo código só invalida o anterior quando a Meta aceita o envio; se o reenvio falhar, o código já recebido continua valendo até expirar.
- **Celular**: guardado só com dígitos e DDI (`App\Support\Phone`); sem "+" o número é brasileiro (DDD + 8 ou 9 dígitos). Trocar o número de um usuário (admin ou Superadmin) zera a confirmação. O `wa_id` devolvido pela Meta (ou o BSUID de quem usa nome de usuário) fica em `whatsapp_messages.wa_id`; status são casados pelo `wamid`, nunca pelo telefone (a Meta pode tirar o 9º dígito de números brasileiros antigos). Na chamada à Cloud API (`MetaClient::sendTemplate`) o celular brasileiro vai **sem o 9 inicial** (`Phone::whatsapp`: 55 11 99234-5678 → +55 11 9234-5678); o número gravado, exibido e mascarado continua com o 9.
- **Forma de envio do destinatário** (tela Preparar): E-mail ou WhatsApp, um por destinatário. WhatsApp grava só o celular (e-mail vazio) e só aparece quando o convite pelo WhatsApp está pronto e incluído no plano; `EnvelopeService::sendErrors` barra o envio se deixar de estar. Convite, lembretes, cópia e avisos vão pelo WhatsApp; auditoria e certificado mostram o celular (`Recipient::contactLabel()`).
- **Confirmação do celular**: só exige quando a ação "Confirmação do celular" está pronta e marcada como obrigatória; sem WhatsApp configurado ninguém fica preso. Superadmins e o "acessar como" não são bloqueados. O número só é gravado depois do código certo.
- **Recuperação de senha**: código no celular **confirmado** da conta; a resposta é sempre a mesma (não revela e-mails nem celulares); o código certo gera o mesmo token de redefinição do link por e-mail.
- **Código do signatário**: com "Exigir código pelo WhatsApp", o documento, os campos e os downloads ficam fechados até o código (depois do código de acesso, se houver os dois); envio, falha e confirmação vão para a trilha de auditoria e o certificado.
- **Cota**: contam os avisos de envelope e o código do signatário; não contam confirmação do celular e recuperação de senha; falhas e não enviadas não contam. Cota esgotada: avisos ficam "Não enviada" (o e-mail segue) e o envio de envelope com código pelo WhatsApp é barrado; o código de um envelope já enviado sai mesmo assim (a assinatura não trava). Plano com 0 esconde a opção na tela Preparar.
- **Modelos**: só aprovados são enviados. Códigos funcionam com modelos de **Autenticação** (botão "Copiar código"; texto padrão da Meta em pt_BR: "Seu código de verificação é *{{1}}*. Para sua segurança, não o compartilhe." / "Expira em 10 minutos.") e, a pedido, também com modelos de **Utilidade** que tenham o código num parâmetro (ou botão "copiar código"); a tela avisa que a Meta exige Autenticação para códigos e pode recusar/reclassificar o modelo ou restringir os modelos de utilidade da conta.
- **Links nos botões**: link pessoal = `APP_URL/assinar/{{1}}` ou `APP_URL/s/{{1}}` (token do destinatário); envelope no painel = `APP_URL/envelopes/{{1}}` (ID do envelope, avisos ao remetente).
- **Avisos ao remetente**: só para o celular **confirmado** do remetente; não avisa o remetente sobre a própria assinatura.
- **Webhook**: assinatura `X-Hub-Signature-256` conferida no corpo bruto com o segredo do app (sem segredo, tudo é recusado); status só avançam (lida não volta a entregue; "lida" preenche "entregue"); `pricing.type` = `regular` marca cobrança (`billable` está obsoleto); idioma do webhook com hífen (`pt-BR`) casa com `pt_BR`; reclassificação de categoria com aviso prévio (24 h) vira observação no modelo; mudanças em números/conta ficam no retrato ("há mudanças na Meta") até a próxima leitura.
- **Exclusão de modelo**: é na Meta e não tem Desfazer (exceção à regra de soft delete): confirmação antes; modelo aprovado excluído bloqueia o nome por 30 dias; desativado não pode ser excluído.

## Conexão real (10/11/2026)

Analisada pelo app em 10/11/2026 17:24–17:35 (somente leitura na Meta):

- Conta **Orvya Digital** (`1686120166419590`, BRL, fuso 25 = São Paulo), revisão **aprovada**, app inscrito, webhook recebendo eventos, token permanente de usuário do sistema com as permissões certas, Graph API v23.0 (configurada no painel; ainda aceita até 08/10/2027).
- **Verificação da empresa pendente** (erro 141010): limite do portfólio em **250 pessoas/dia** e saúde "Limitada". Número **+1 711-814-9363** conectado à Cloud API, nome de exibição ainda não aprovado (o limite sobe depois da aprovação).
- **17 modelos**: 13 aprovados já existentes (`odsign_envelope_*`, `odsign_recipient_signed`, botões em `/s/{{1}}` e `/envelopes/{{1}}`) e 4 recomendados em análise (`odsign_convite`, `odsign_lembrete`, `odsign_expiracao`, `odsign_concluido`). O recomendado de código (`odsign_codigo`, Autenticação) é recusado na criação com o erro `code 10 / error_subcode 2388185` — "Esta conta do WhatsApp Business não tem permissão para criar um modelo de mensagem" (nova tentativa em 10/11/2026 às 17:40). Modelos de utilidade são criados normalmente e a prévia de autenticação em pt_BR responde, então o bloqueio é da categoria Autenticação: fornecedores da Cloud API documentam esse erro para contas ainda não elegíveis a modelos de Autenticação (verificação da empresa concluída e, em alguns casos, volume mínimo de conversas). A página de autenticação da Meta não lista esses critérios; o app mostra essa explicação no erro e um aviso na Visão geral enquanto a verificação está pendente.
- **Associação automática** (só aprovados): convite → `odsign_envelope_invite`, reenvio → `odsign_envelope_resend`, lembrete → `odsign_envelope_reminder`, concluído → `odsign_envelope_completed`, cópia → `odsign_envelope_copy`, recusado → `odsign_envelope_declined`, anulado → `odsign_envelope_voided`, expirado → `odsign_envelope_expired`, remetente: participante assinou → `odsign_recipient_signed`, concluído → `odsign_envelope_completed_sender`, recusado → `odsign_envelope_declined_sender`, expirado → `odsign_envelope_expired_sender`. `odsign_envelope_delegated` fica sem ação (o app não tem delegação).
- **Sem modelo**: confirmação do celular, recuperação de senha e código para abrir o documento (nenhum modelo da conta tem parâmetro de código) e "expira em breve" (o `odsign_expiracao` ainda está em análise; "Associar automaticamente" liga quando aprovar).

## Testes

`tests/Feature/WhatsAppIntegrationTest.php` (todos com `Http::fake` e `Http::preventStrayRequests()`): celular (normalização, máscara), cliente (número com "+", `appsecret_proof`, token fora das mensagens, exclusão com query), montagem dos modelos e regras da Meta, recomendados e associação, ação sem parâmetros associados, teste pelo Superadmin e permissões, webhook (verificação, assinatura, status em ordem, preço, modelo recusado com idioma `pt-BR`, reclassificação), confirmação obrigatória do celular (intervalo, tentativas, troca pelo admin), pré-cadastro com celular, recuperação de senha pelo WhatsApp, convite e cota do plano (esgotada = "Não enviada"), plano sem WhatsApp, código do signatário (documento fechado, auditoria), limites de plano/conta, teste de conexão e retrato, link curto `/s/`, associação automática com modelos iguais aos da conta real, código em modelo de utilidade (com botão copiar código), avisos ao remetente com reenvio pela ação reserva, reenvio de código com falha (o anterior continua valendo) e com sucesso (o anterior deixa de valer), teste do Superadmin sem erro de teste antigo e webhook sem segredo (tudo recusado) com reentrega idempotente e corpo adulterado recusado.

## Integridade

### Revisão de 10/11/2026 15:13 — status: ÍNTEGRO

Escopo: `MetaClient`, `MetaApiException`, `WhatsAppService`, `TemplateBuilder`, `TemplateSchema`, `WhatsAppActions`, `WhatsAppCodes`, `Superadmin\WhatsAppController`, `WhatsAppWebhookController`, `Auth\PhoneVerificationController`, `Auth\PasswordController`, `SigningController`/`SigningService` (código do signatário), middleware `EnsurePhoneVerified`, job `SendWhatsAppMessage`, `IntegrationController`/`IntegrationConfigurator`, `EnvelopeService::sendErrors`, `Notifier`, tela Preparar (opção do plano) e rotas.

Conferido sem achados: rotas do Superadmin sob `superadmin:integrations` (nenhuma conta conecta o próprio WhatsApp); webhook com HMAC do corpo bruto e o segredo do app (sem segredo, 401; sem token de verificação, 403); status só avançam e "lida" preenche "entregue"; idioma `pt-BR` casado com `pt_BR`; códigos só como HMAC, 10 min, 5 tentativas, 60 s; recuperação de senha com a mesma resposta para qualquer e-mail; cota só nas ações de envelope, sem contar falhas/não enviadas, código do signatário com `force` e plano com 0 escondendo a opção; token e segredo mascarados nas mensagens (`MetaApiException` via `hide()`), na tela de Integrações e nos logs; Graph API v27.0, `appsecret_proof` e número com "+".

Achados e correções:

1. **Reenvio de código com falha invalidava o código já recebido (média, corrigido).** `WhatsAppCodes::send()` marcava os códigos anteriores como usados antes de chamar a Meta; se o reenvio falhasse (limite por par, rede, número), o registro novo era apagado e a pessoa ficava sem nenhum código válido (signatário, confirmação do celular ou recuperação de senha travados até pedir outro, sujeito ao limite de 5 por hora). Agora os anteriores só deixam de valer depois do envio aceito.
2. **Teste de ação do Superadmin mostrava erro antigo (baixa, corrigido).** Em `Superadmin\WhatsAppController::testAction`, quando o envio era barrado antes de criar a mensagem (modelo não aprovado, ação incompleta), a tela exibia o erro da última mensagem de teste anterior daquela ação. Agora só considera mensagens criadas pelo próprio teste e, sem elas, mostra o motivo atual.

Testes adicionados em `tests/Feature/WhatsAppIntegrationTest.php`: `test_failed_resend_keeps_the_previous_code_valid`, `test_successful_resend_invalidates_the_previous_code`, `test_superadmin_test_shows_the_current_problem_not_an_old_error`, `test_webhook_refuses_everything_without_the_app_secret_and_reprocessing_is_idempotent` (todos com `Http::fake`; nenhuma chamada à Graph API real).

Verificações executadas: `php artisan test`, `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build` e `node scripts/sanitize-evidence.mjs --check`.

## Pendências

- Teste de ponta a ponta com a conta real: enviar um convite e um código de verdade e conferir a entrega no histórico (Superadmin › WhatsApp › Mensagens).
- Modelo para as ações de código: concluir a verificação da empresa na Meta (Gerenciador de Negócios › Central de segurança; também tira o limite de 250 pessoas por dia) e então criar `odsign_codigo` (Modelos › Criar recomendados) e clicar em Ações › Associar automaticamente. Até lá, a alternativa é um modelo de Utilidade com o código (aceito pelo app, com aviso da regra da Meta).
- Custos: a Meta cobra por mensagem entregue (Brasil ≈ US$ 0,0068 em utilidade e autenticação; desde 01/10/2026 utilidade dentro da janela de atendimento também é cobrada). O app ainda não mostra custo estimado (`pricing_analytics`).
