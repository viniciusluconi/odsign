# Integração E-mail (SMTP ou SES)

Envia todos os e-mails do sistema: convites de assinatura, lembretes, aviso de expiração, avisos ao remetente (visualização, recusa), avisos de recusa e anulação aos destinatários, aviso de conclusão com link do documento assinado, cópias (CC) e e-mails de conta (redefinição de senha). O transporte é SMTP ou Amazon SES, configurado em Superadmin › Integrações › E-mail; sem a integração ativa vale o `.env` (`MAIL_*`).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\Notifier` | único caminho dos avisos: `invitation` (convite, lembrete, corrigido), `completed`, `carbonCopy`, `declined`, `voided`, `viewedBySender`, `expiring`, `plain` (e-mails de conta e cobrança). `send()` põe o e-mail na fila e, se falhar, registra `Falha ao enviar e-mail` no log com a mensagem mascarada (`safeError`). `url()` monta links absolutos a partir do `APP_URL`; `sameEmail()` compara endereços sem diferenciar maiúsculas |
| `App\Mail\EnvelopeNotification` | e-mail transacional único (assunto, título, linhas, botão, nota, reply-to). Views `resources/views/mail/envelope.blade.php` (Markdown do Laravel) e `mail/envelope-text.blade.php` (texto puro). Locale `pt_BR` fixo no e-mail; `lang/pt_BR.json` traduz o rodapé do layout ("Todos os direitos reservados.") |
| `App\Services\IntegrationConfigurator` | `mailConfig()` monta a configuração a partir das credenciais (smtp padrão; porta vazia → 587; SSL → `smtps`; TLS → STARTTLS obrigatório (`require_tls`); Nenhuma → sem STARTTLS (`auto_tls` desligado); vazio → STARTTLS quando o servidor oferece; SES com região vazia → `us-east-1`); `apply()` aplica a integração ativa e, por cima, o remetente de Configurações gerais |
| Superadmin › Integrações › E-mail (`Superadmin\IntegrationController::update`/`test`, `Pages/Superadmin/Integrations.vue`) | valida envio por (`smtp`/`ses`), porta (1–65535), segurança (`tls`/`ssl`/`none`), remetente (e-mail válido) e nome (até 100). O teste envia com as **credenciais salvas** (mesmo desligada), descarta o mailer já resolvido (`Mail::purge`), exige servidor SMTP e valida o destinatário; erros saem sem usuário/senha/key/secret |
| Superadmin › Configurações › Configurações gerais › E-mails (`Superadmin\SettingsController::general` exibe, `Superadmin\SystemController::settings` salva; `Pages/Superadmin/Settings/General.vue`) | `mail.from_address` e `mail.from_name` (têm prioridade sobre o remetente da integração) |
| Superadmin › Configurações › Configurações gerais › E-mails (mesmo formulário) | `mail.contact_url`, `mail.support_url`, `mail.report_url`: links Fale conosco, Suporte e Denunciar e-mail no rodapé do layout (`EnvelopeNotification::FOOTER_LINKS`; página http(s) ou e-mail → `mailto:`; vazio não aparece). Termos de uso e Privacidade vêm de `signup.terms_url`/`signup.privacy_url` |
| `App\Support\Branding::emailLogoUrl()` | logotipo do e-mail (só PNG), URL a partir do `APP_URL` |
| `EnvelopeService` | envio/ativação da ordem (`activateRoutingOrder`: convite ou "Corrigido:"), reenvio (`resend`, bloqueado durante a correção), anulação (`void`), destinatários na correção (`syncRecipients`) |
| `SigningService` | primeira abertura (`open` → `viewedBySender`), recusa (`decline`), assinatura (`finish` → próxima ordem ou conclusão) |
| `CompletionService::complete` | aviso de conclusão ao remetente e a cada destinatário, cópia aos CC |
| `envelopes:process-schedules` (de hora em hora) | lembretes e aviso "expira em breve" |
| `User::sendPasswordResetNotification` | redefinição de senha (Esqueci a senha e Superadmin › Usuários › enviar link) pelo `Notifier::plain` |
| `Superadmin\BillingController::resendLink` | reenvio do link de pagamento (`Notifier::plain`) |

## Regras importantes

- **Quem recebe cada aviso** (sempre uma vez por endereço, sem diferenciar maiúsculas):
  - Convite: só os destinatários da ordem atual (`current_routing_order`); cada um com o **próprio** token. CC não recebe convite, só a cópia na conclusão. A passagem "Aguardando" → "Enviado" é atômica: duas assinaturas simultâneas da ordem anterior geram um convite só.
  - Reenvio: só com o envelope enviado/visualizado; em correção é recusado ("Envie as correções para reenviar o envelope."), pois o convite "Corrigido:" sai ao enviar as correções.
  - Correção: destinatário já convidado cujo e-mail, tipo ou ordem mudou volta a "Aguardando" e perde o link antigo (o endereço anterior não assina mais); recebe um novo convite na vez dele, no endereço corrigido.
  - Lembrete (`Lembrete: …`) e aviso de expiração (`Expira em breve: …`): só quem ainda precisa agir na ordem atual. O aviso de expiração sai uma vez por prazo (`expire_warned`, zerado a cada envio/reenvio corrigido) e vale como lembrete daquele ciclo (não sai lembrete na mesma execução).
  - Visualização: ao remetente, só na primeira abertura; não avisa o remetente sobre ele mesmo.
  - Recusa: remetente (com nome, e-mail de quem recusou, motivo e link do envelope) e destinatários já notificados (só nome e motivo, sem link); o remetente que também é destinatário recebe um só.
  - Anulação: destinatários já notificados (sem o remetente); o link deixa de funcionar.
  - Conclusão: remetente (link do envelope, exige login) e cada destinatário/CC com novo link de 30 dias; remetente que também assinou recebe um só. `CompletionService::complete` é idempotente: com o envelope já concluído (outra assinatura ou o comando de hora em hora chegou antes) não regrava o PDF final nem repete os avisos; a marcação de concluído é feita sob bloqueio da linha.
- **Links e tokens**: todo link de e-mail usa `APP_URL` (`Notifier::url`, `Recipient::signingUrl`), nunca o Host/X-Forwarded-Host da requisição (os proxies são confiáveis com `*`; um cabeçalho forjado não desvia tokens). Cada e-mail com link de assinatura emite um novo token e **o anterior deixa de valer** (só o hash do último é guardado): reenvio, lembrete, aviso de expiração e conclusão substituem o link anterior. Validade: convite/lembrete = `expire_after_days` (ou 30), expiração = `expire_warn_days + 1`, conclusão = 30 dias.
- **Conteúdo**: assunto e textos em pt-BR. Textos de usuários (mensagem, mensagem privada, motivo, nomes) entram como HTML escapado num bloco que o Markdown não interpreta (sem links/formatação injetados). Mensagem privada vai só ao destinatário dela. Links pessoais trazem "Não encaminhe este e-mail". Convites têm reply-to do remetente.
- **Remetente**: Configurações gerais › E-mail > integração E-mail (ativa) > `.env`. Nome padrão = nome do sistema do painel. Logotipo do painel (PNG) no topo.
- **Falhas**: o envio é enfileirado; erro ao enfileirar (ou no envio com fila `sync`) fica no log com a mensagem mascarada e o fluxo segue. Erro no worker vai para `failed_jobs` com as tentativas da fila. Esqueci a senha não dá mais erro 500 se o SMTP falhar.
- **Workers**: a configuração é aplicada no boot; workers de fila de longa duração precisam ser reiniciados (Superadmin › Sistema) para pegar novas credenciais/remetente.

## Testes

- `tests/Feature/MailNotificationTest.php` (todos com `Mail::fake` ou mock do facade, nunca um servidor real):
  - convite só para a ordem atual, uma vez, com o próprio token, link do `APP_URL` mesmo com X-Forwarded-Host forjado, reply-to; próximo da ordem recebe o seu sem a mensagem privada do anterior;
  - reenvio (novo link substitui o anterior) e correção (`Corrigido:`, `expire_warned` zerado); reenvio bloqueado durante a correção; correção que muda e-mail/ordem invalida o link antigo e convida na vez certa; ativação concorrente da ordem não duplica o convite;
  - conclusão repetida (serviço/comando) não reenvia avisos nem regrava o PDF final;
  - lembrete e expiração pelo comando: uma vez, respeitando a ordem, link válido;
  - visualização (uma vez; sem auto-aviso), recusa (sem duplicar para o remetente-signatário, sem expor e-mail), anulação (só notificados), conclusão (remetente/signatário/CC uma vez cada, links próprios, auditoria);
  - falha no envio não derruba o envio do envelope e o log não traz usuário/senha;
  - render: rodapé em português, texto do usuário escapado (sem link Markdown), quebra de linha, logotipo do `APP_URL`, versão texto;
  - redefinição de senha em pt-BR com link do `APP_URL` e token válido; e-mail inexistente não envia; limite de reenvio no Superadmin;
  - prioridade do remetente, porta/região padrão, segurança (TLS/SSL/Nenhuma/vazio), validação das credenciais; teste do painel com credenciais salvas (desligada), destinatário inválido, sem servidor, erro mascarado.
- `tests/Feature/EnvelopeFlowTest.php` (fluxo completo, ordem, cópia, lembretes), `tests/Feature/SuperadminTest.php` (logotipo no e-mail, remetente em Configurações gerais).

## Integridade

### Revisão de 10/11/2026 13:12 — status: ÍNTEGRO

Conferidos: `Notifier` (todos os avisos), `EnvelopeNotification` e views HTML/texto, `IntegrationConfigurator` (SMTP/SES, remetente), teste do painel, e os pontos que enviam (`EnvelopeService`, `SigningService`, `CompletionService`, `envelopes:process-schedules`, redefinição de senha, link de cobrança). Destinatários de cada evento, ordem de assinatura, tokens próprios a partir do `APP_URL`, textos pt-BR, escape de texto de usuário, remetente/logotipo da configuração e falha de envio no log mascarado continuam corretos.

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | Na correção, destinatário já convidado que mudava de ordem (ou de e-mail e de ordem) mantinha o link antigo válido e, como já não estava "Aguardando", **nunca recebia o convite** quando chegava a vez dele; com e-mail trocado, o endereço antigo (pessoa errada) continuava com o link para assinar por ele | `syncRecipients`: destinatário já convidado com e-mail, tipo ou ordem alterados volta a "Aguardando" e tem o token apagado; recebe novo convite na vez dele, no endereço corrigido |
| 2 | média | Conclusão podia rodar duas vezes (assinatura simultânea ou o comando de hora em hora encontrando o envelope enquanto outra requisição concluía): avisos "Concluído"/"Cópia" duplicados, links novos invalidando os já enviados e PDF final regravado com hash diferente do registrado | `CompletionService::complete` sai cedo se o envelope já está concluído e marca a conclusão sob `lockForUpdate` (a segunda execução desiste) |
| 3 | média | Duas assinaturas simultâneas da mesma ordem ativavam a próxima ordem duas vezes: convite duplicado e o segundo token invalidava o link do primeiro e-mail | `activateRoutingOrder` faz a troca "created" → "sent" de forma atômica (update condicional); só quem ganhou envia o convite |
| 4 | média | `Segurança` do SMTP: "TLS" e "Nenhuma" geravam a mesma configuração; com "TLS" escolhido, um servidor (ou intermediário) sem STARTTLS fazia usuário e senha seguirem sem criptografia | `mailConfig`: TLS → `require_tls` (falha em vez de enviar sem criptografia); Nenhuma → `auto_tls` desligado; vazio mantém o STARTTLS oportunista |
| 5 | baixa | Reenvio aceito no backend (tela e API) com o envelope em correção, embora a interface esconda o botão: mandava um convite para um link que só mostra "em correção" e outro e-mail ("Corrigido:") logo depois | `resend` recusa em correção com "Envie as correções para reenviar o envelope." |
| 6 | baixa | Documentação apontava `SystemPanel.vue` como tela do remetente geral | corrigido para Configurações gerais (`Settings/General.vue`) |

**Verificações executadas**: `php artisan test` (143 testes; 4 novos em `MailNotificationTest` e asserção nova de segurança SMTP), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Observações**
- As opções `require_tls`/`auto_tls` são repassadas pelo Laravel ao transporte SMTP do Symfony Mailer; o teste automatizado confere a configuração gerada (sem servidor real). Confirmar com um SMTP real/Mailpit continua em `docs/pendencias.md`.
- Com duas conclusões realmente simultâneas, ambas ainda renderizam o PDF antes do bloqueio; só a primeira grava o estado e envia avisos. O arquivo `final.pdf` ainda pode ser regravado pela segunda (os mesmos campos, mas o hash pode diferir do registrado) — janela de milissegundos; tratar com nome de arquivo único por conclusão é mudança do módulo de armazenamento/conclusão, fora desta integração.
- O comando de hora em hora usa os envelopes carregados no início do lote; um envelope anulado durante a execução ainda pode receber um lembrete naquele ciclo (janela de segundos; o link mostra "anulado").
- Destinatário trocado na correção perde o status "Visualizado" (volta a "Aguardando"): o próximo acesso gera novo aviso de visualização ao remetente.

### Revisão de 10/11/2026 12:11 — status: ÍNTEGRO

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | Links dos e-mails (assinatura, conclusão, envelope, redefinição de senha, logotipo) gerados com `route()`, que usa o Host/X-Forwarded-Host da requisição; com `trustProxies('*')`, um cabeçalho forjado fazia o e-mail levar o token (inclusive o de redefinição de senha) para outro domínio | `Notifier::url()` monta a partir do `APP_URL`; usado em `Recipient::signingUrl`, `CompletionService`, `Notifier`, `Branding::emailLogoUrl` e na redefinição de senha |
| 2 | alta | Redefinição de senha usava a notificação padrão do Laravel: assunto e textos em inglês, link do Host da requisição e envio síncrono (SMTP fora do ar = erro 500 no Esqueci a senha) | `User::sendPasswordResetNotification` em pt-BR pelo `Notifier::plain` (mesmo layout, fila, falha no log) |
| 3 | média | Texto de usuários (motivo da recusa enviado pelo signatário, mensagens, nomes) era interpretado como Markdown no e-mail: `[texto](https://…)` virava link clicável num e-mail da plataforma (phishing); quebras de linha se perdiam | linhas como HTML escapado em bloco não interpretado (`EnvelopeNotification::htmlLine`), com `<br>`; versão texto própria (antes saía com `<img>` e tags) |
| 4 | média | Avisos duplicados para o mesmo endereço: remetente que também assina recebia dois "Concluído" e dois "recusou"; destinatários repetidos recebiam cópias; remetente recebia "visualizou" sobre si mesmo | deduplicação por e-mail (sem diferenciar maiúsculas) na conclusão, recusa e anulação; sem auto-aviso de visualização |
| 5 | média | No mesmo ciclo do comando, o aviso "expira em breve" e um lembrete saíam juntos e o lembrete reemitia o token, invalidando na hora o link do aviso | o aviso vale como lembrete do ciclo (`last_reminder_at`), sem segundo e-mail |
| 6 | média | Teste do painel ignorava as credenciais salvas quando a integração estava desligada (usava o `.env`) e marcava "OK"; destinatário não validado; erro do SMTP/SES ia cru para o toast/`last_error` | teste com `IntegrationConfigurator::mailConfig()` das credenciais salvas + `Mail::purge`; exige servidor SMTP; valida o destinatário; erro mascarado |
| 7 | média | Credenciais de e-mail sem validação: remetente inválido ou porta vazia (virava 0) derrubavam todos os envios | validação de envio por, porta, segurança, remetente e nome; porta vazia → 587; erros mostrados nos campos |
| 8 | média | Nome do remetente de Configurações gerais era salvo e nunca aplicado; nome da integração ignorado sem e-mail; nome padrão vinha do `.env` em vez do nome do sistema do painel | `apply()` aplica o nome do sistema antes e `mail.from_name` por último (Configurações gerais > integração > `.env`) |
| 9 | média | Recusa enviava o e-mail de quem recusou a todos os demais destinatários | e-mail de quem recusou só no aviso ao remetente |
| 10 | baixa | Rodapé do layout em inglês ("All rights reserved.") | locale `pt_BR` no e-mail + `lang/pt_BR.json` |
| 11 | baixa | Correção/reenvio com novo prazo não reabria o aviso de expiração (`expire_warned` ficava marcado) | `send()` zera `expire_warned` junto com o novo `expires_at` |
| 12 | baixa | Link do lembrete valia 1 dia quando `expire_after_days` estava vazio (convite usa 30) | mesma regra do convite |
| 13 | baixa | Superadmin › Usuários › enviar link de senha dizia "enviado" mesmo quando o limite de 1 minuto bloqueava | mensagem de erro com o motivo |
| 14 | baixa | Mensagem de erro do envio no log podia trazer usuário/credenciais do SMTP/SES | `Notifier::safeError` (mascaramento do `StorageError::sanitize` com usuário, senha, key e secret) |

**Verificações executadas**: `php artisan test` (139 testes, 14 novos em `MailNotificationTest`), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Observações**
- Cada e-mail com link emite um token novo e invalida o anterior (decisão existente, um só hash por destinatário): quem abrir um convite antigo depois de um lembrete vê "link inválido" e deve usar o e-mail mais recente.
- O e-mail fica na fila com o link (token) no payload do job até ser enviado, como já acontecia com os convites.
- Mensagens de validação seguem o padrão atual do sistema (sem tradução de `validation.*`).
- Falta o teste pelo painel com um SMTP real/Mailpit e com SES (ver `docs/pendencias.md`).
