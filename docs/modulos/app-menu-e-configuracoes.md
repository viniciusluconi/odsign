# Apps do celular — menu do site e Configurações (16/12/2026)

Decisão do dono em 16/12/2026, na mesma revisão do layout dos apps (`docs/design-system.md` › Apps do celular): a gaveta
dos apps leva **os mesmos itens do menu lateral do site**, com telas nativas e a API do app (`/api/app/*`, token do
aparelho), e as Configurações permitem editar o perfil, trocar a senha e mexer na verificação em duas etapas. Plano e
cobrança entra só no app do Android, abrindo a página do site no navegador do app para o administrador; no iPhone, nada de
plano, preço ou compra (decisão do dono de 23/12/2026, pela regra 3.1.3 da App Store; de 16/12/2026 até ali, valia nos dois).

## Gaveta

De cima para baixo, como `AppLayout.vue`: logotipo; **Enviar documento**; **Início**; **Envelopes** (abre na própria
lista: Todos, Rascunhos com o número, Em curso, Concluídos e as pastas da pessoa, `GET /folders`); **Aceite via WhatsApp**
(quando `features.whatsapp_signing.available`; some com o código `off` ou `not_ready`; com outro código, a página diz o
`reason`); **Plano e cobrança** (só no Android, com `links.plan`, o administrador; abre a página no navegador do app); **Modelos**,
**Contatos** e **Relatórios** (com `available`; com `locked`, o item fica com o cadeado, e o toque explica: no Android com o
nome do plano, como no site; no iPhone, só que não está disponível para esta conta); no pé, **Configurações** e a conta. Sem os Recentes nem os **Links curtos**, que por enquanto são só do site
(25/12/2026, [`links-curtos.md`](links-curtos.md)); os links que os apps copiam e abrem vêm prontos do servidor, já no `ods.li` quando ele está ligado. A página abre depois que a gaveta fecha (sem trocar o
conteúdo no meio da animação), a página acompanha a gaveta no arrasto e o fundo escurece junto.

Início: sem os **Últimos envelopes**; o **Acesso rápido** tem **Todos os envelopes**, Notificações e Verificar autenticidade.

## Contrato da API (novo)

Todas com o token do aparelho (`auth.token:device`); erros em português no `message` e no `errors` (422).

| Rota | Corpo | Resposta (`data`) |
|---|---|---|
| `POST /ai-readings` (multipart, `files[]`) · `GET` e `DELETE /ai-readings/{id}` | os documentos do envelope em montagem, só para a IA ler | a leitura: `id`, `status` (`reading`, `done`, `failed`), `document_type`, `recipients`, `omitted`, `mentioned`, `error` (24/12/2026, `docs/integracoes/anthropic.md`); `DELETE`, 204 |
| `GET /me` | | `sign_roles` (`[{key, label}]`, os papéis de quem assina), `features.ai_recipients` (`{available, reason}`), `features` (`templates`, `contacts`, `reports`, `folders`: `{available, locked}`; `whatsapp_signing`: `{available, locked, code, reason}`) e `links.plan` (só o administrador) |
| `GET /profile` · `PUT /profile` | `{name}` | perfil: `name`, `email`, `phone`, `phone_verified`, `email_change` (o e-mail pendente ou null), `two_factor {enabled, method, phone, whatsapp_available, required, codes_left}` |
| `POST /profile/email` | `{email, current_password}` | perfil (o código vai ao e-mail novo) |
| `POST /profile/email/confirm` · `DELETE /profile/email` | `{code}` | perfil |
| `PUT /profile/password` | `{current_password, password, password_confirmation}` | `message` (os outros aparelhos e navegadores saem, `docs/modulos/app-login.md`) |
| `POST /profile/password/link` | | `message` (o link para criar uma senha sem a atual) |
| `POST /two-factor/totp` · `POST /two-factor/whatsapp` | `{code}` só para quem já usa | perfil + `setup` (`{method: totp, secret, uri}` ou `{method: whatsapp, phone, resend_in}`) |
| `POST /two-factor/code` | | `message` (código pelo WhatsApp de quem usa o WhatsApp) |
| `POST /two-factor/confirm` | `{code}` | perfil + `recovery_codes` (vazio na troca de forma) |
| `DELETE /two-factor/setup` | | perfil |
| `POST /two-factor/recovery-codes` · `DELETE /two-factor` | `{code}` | perfil (+ `recovery_codes`) |
| `GET /folders` | | `[{id, key: "f{id}", name, count}]`; a lista abre com `GET /envelopes?filter=f{id}` |
| `GET /templates?q=&page=` | | `[{id, name, description, owner, roles[], documents, uses, updated_at}]` + `meta` |
| `GET /templates/{id}` | | o modelo + `subject`, `message`, `signing_order`, `documents_list`, `recipients [{id, role, type, name, email, phone, channel, auth_method, routing_order}]` |
| `POST /templates/{id}/use` | `{recipients: [{id?, name, email, phone, channel}], subject?, message?}`; `id` é o do papel em `GET /templates/{id}` (desde 22/12/2026; sem ele, vale a ordem dos papéis). Modelo sem papéis, só com o documento: de 1 a 50 pessoas, que assinam. Sem assunto no modelo nem no pedido, vale o nome do modelo ou o do documento | o envelope enviado (201), como `POST /envelopes`; 422 quando os papéis do modelo mudaram depois de abertos |
| `GET /contacts?q=&page=` (com `suggest=1`, as sugestões do nome em Preparar: antes, os que começam com o texto) · `POST /contacts` · `PUT /contacts/{id}` · `DELETE /contacts/{id}` | `{name, email, phone, tax_id, company}` | `[{id, name, email, phone, tax_id, company}]` + `meta` / o contato |
| `GET /reports?days=7\|30\|90\|365` | | `{days, totals {sent, completed, in_progress, declined, voided, expired, drafts, completion_rate, avg_hours}, series [{date, sent, completed}]}` |
| `POST /envelopes` | `mode=whatsapp` e `recipients[i][auth_methods][]` | Aceite via WhatsApp: um documento só, cada pessoa pelo WhatsApp com `whatsapp_sign` (e `document`, quando pede a foto do documento pessoal) |

A ativação da verificação em duas etapas guarda a chave numa sessão do aparelho (cache, 15 minutos,
`TwoFactorController::withSession`), como o site guarda na sessão do navegador; as regras são as do `TwoFactor`. Os
números de Relatórios saem de `App\Services\Reports\EnvelopeReport`, o mesmo do site: o período conta com hoje (em 7
dias, hoje e os 6 anteriores, no horário de Brasília), igual nos totais, no gráfico e no CSV (23/12/2026). Os contatos, de
`ContactController::fields`. Testes: `tests/Feature/MobileAppSettingsTest.php`; fixtures no `MobileAppFixturesTest`
(`profile`, `two-factor-setup`, `folders`, `templates`, `template`, `contacts`, `reports`).

## Telas (os dois apps)

- **Meu perfil**: o nome (Salvar), o e-mail com **Alterar e-mail** (o e-mail novo e a senha atual; depois o código de 6
  dígitos enviado a ele, com Cancelar a troca) e o celular só leitura (a confirmação do celular segue no site).
- **Segurança**: **Alterar senha** (a atual, a nova e a confirmação; **Não sabe a senha atual?** manda o link por
  e-mail), **Verificação em duas etapas** (desativada: Ativar pelo app autenticador, que mostra a chave para copiar e
  **Abrir no app autenticador** pelo endereço `otpauth`, e o primeiro código; ou pelo WhatsApp, com o código enviado ao
  celular confirmado; ativada: a forma em uso, quantos códigos de recuperação restam, **Trocar a forma**, **Gerar novos
  códigos** e **Desativar**, cada um pedindo o código atual (ou, em **Usar um código de recuperação**, um dos códigos
  de recuperação), com **Enviar código pelo WhatsApp** para quem usa o WhatsApp; os códigos de recuperação aparecem uma vez, com Copiar e Compartilhar) e o bloqueio pela biometria.
- **Modelos**: a lista com a busca; o modelo mostra os documentos e os papéis; **Usar modelo** pede, para cada papel, o
  nome, a forma de envio e o e-mail ou o celular, e envia. Criar e editar modelos ficam no site (precisam dos campos).
- **Contatos**: a lista com a busca, **Adicionar contato**, editar e **Excluir** (de vez, com a confirmação).
- **Relatórios**: as abas 7, 30, 90 e 365 dias, os números em cartões de destaque e o gráfico de enviados e concluídos.
- **Aceite via WhatsApp**: a apresentação, a área de envio (um documento) e **Como funciona**; o documento abre Preparar
  no modo WhatsApp, com cada pessoa pelo celular e a escolha entre **Só o CPF** e **CPF e foto do documento**.
- **Plano e cobrança** (só no Android): a página do site no navegador do app.
