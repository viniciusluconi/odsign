# Integração E-mail (Mail API da Hostinger, SMTP ou SES)

Envia todos os e-mails do sistema: convites de assinatura, lembretes, aviso de expiração, avisos ao remetente (visualização, recusa), avisos de recusa e anulação aos destinatários, aviso de conclusão com link do documento assinado, cópias (CC) e e-mails de conta (redefinição de senha). O transporte é a Mail API da Hostinger (com o SMTP de reserva), SMTP ou Amazon SES, configurado em Superadmin › Integrações › E-mail; sem a integração ativa vale o `.env` (`MAIL_*`). O e-mail é só de saída e só para o funcionamento do aplicativo: nada é lido da caixa e nenhuma mensagem promocional é enviada.

Os ícones do cabeçalho são PNGs 2× gerados do Bootstrap Icons por `node scripts/icons/mail.mjs`. Quando o mesmo modelo atende a ações diferentes, `illustration` seleciona o desenho específico, como visualizar um documento ou receber uma cobrança. A campanha do link continua associada ao modelo.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\Notifier` | único caminho dos avisos: `invitation` (convite, lembrete, corrigido), `completed`, `carbonCopy`, `declined`, `voided`, `viewedBySender`, `expiring`, `plain` (e-mails de conta e cobrança), `connectionTest` (teste do painel, na hora). `send()` põe o e-mail na fila e, se falhar, registra `Falha ao enviar e-mail` no log com a mensagem mascarada (`safeError`). `url()` monta links absolutos a partir do `APP_URL`; `sameEmail()` compara endereços sem diferenciar maiúsculas |
| `App\Mail\EnvelopeNotification` | e-mail transacional único (assunto, título, linhas, botão, nota, reply-to). Views `resources/views/mail/envelope.blade.php` (Markdown do Laravel) e `mail/envelope-text.blade.php` (texto puro). Locale `pt_BR` fixo no e-mail; `lang/pt_BR.json` traduz o rodapé do layout ("Todos os direitos reservados."). Implementa `ShouldBeEncrypted`: o job da fila (`jobs`/`failed_jobs`) guarda o e-mail cifrado com a `APP_KEY`, sem link pessoal nem token de senha legíveis |
| `App\Services\IntegrationConfigurator` | `mailConfig()` monta a configuração a partir das credenciais (smtp padrão; porta vazia → 587; SSL → `smtps`; TLS → STARTTLS obrigatório (`require_tls`); Nenhuma → sem STARTTLS (`auto_tls` desligado); vazio → STARTTLS quando o servidor oferece; SES com região vazia → `us-east-1`); `apply()` aplica a integração ativa e, por cima, o remetente de Configurações gerais |
| `App\Services\Mail\HostingerTransport` e `HostingerMailClient` | envio pela Mail API da Hostinger com o token da caixa (hPanel › E-mails › Agentic mail › API). Ao salvar um token novo, `GET /me` confere o acesso e diz qual caixa envia (`mailbox_id` e `address` nas credenciais; o remetente é sempre ela). O SMTP de reserva é escolhido mensagem a mensagem (22/12/2026, no lugar do `failover` do Laravel, em que a falha de um caminho fechava o outro por 60 s para os e-mails seguintes): o que tem Reply-To de outro domínio, que a API não aceita, vai pelo SMTP e, com ele fora do ar, pela API sem o Reply-To; o resto vai pela API e, se ela não aceitar, pelo SMTP. O que pode ter saído não vai pelo outro caminho (`MailFailure`) |
| Superadmin › Integrações › E-mail (`Superadmin\IntegrationController::update`/`test`, `Pages/Superadmin/Integrations.vue`) | valida envio por (`hostinger`/`smtp`/`ses`), porta (1–65535), segurança (`tls`/`ssl`/`none`), remetente (e-mail válido) e nome (até 100). O teste envia com as **credenciais salvas** (mesmo desligada), descarta o mailer já resolvido (`Mail::purge`), exige servidor SMTP e valida o destinatário; sai na hora pelo `Notifier::connectionTest`, no mesmo layout dos avisos (logotipo, remetente); erros saem sem usuário/senha/key/secret |
| Superadmin › Configurações › Configurações gerais › E-mails (`Superadmin\SettingsController::general` exibe, `Superadmin\SystemController::settings` salva; `Pages/Superadmin/Settings/General.vue`) | `mail.from_address` e `mail.from_name` (têm prioridade sobre o remetente da integração). O nome é só o nome: o formulário recusa `<`, `>`, `"` e `@`, e `IntegrationConfigurator::senderName` tira o endereço de um nome já gravado (o From `"ODSign <noreply@…>" <noreply@…>` mandava os e-mails para o lixo eletrônico; 02/12/2026) |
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
  - Correção: destinatário já convidado cujo e-mail, tipo ou ordem mudou volta a "Aguardando" e perde o link antigo (o endereço anterior não assina mais); recebe um novo convite na vez dele, no endereço corrigido. `Corrigido: …` só vai a quem já tinha recebido o convite; destinatário novo ou com o e-mail trocado recebe o convite normal (nunca viu a versão anterior).
  - Lembrete (`Lembrete: …`) e aviso de expiração (`Expira em breve: …`): só quem ainda precisa agir na ordem atual. O lembrete conta a partir do **último convite da ordem atual** (`recipients.sent_at`: envio, vez na ordem, correção ou reenvio): convite mais novo que o último lembrete espera `reminder_delay_days`; senão vale `reminder_frequency_days` desde o último lembrete. No máximo `reminder_max` (3) lembretes por vez na ordem: a contagem (`reminders_sent`) recomeça quando chega a vez da próxima ordem e quando as correções são enviadas (desde 28/11/2026, `docs/modulos/reminders.md`). Assim nenhum lembrete sai logo depois de um convite trocando o link que acabou de chegar. O aviso de expiração sai uma vez por prazo (`expire_warned`, zerado a cada envio/reenvio corrigido), não vai a quem foi convidado já dentro do período do aviso (o convite trouxe "Disponível até") e vale como lembrete daquele ciclo (não sai lembrete na mesma execução).
  - Visualização: ao remetente, só na primeira abertura (a troca para "Visualizado" é atômica: duas aberturas simultâneas, como duas abas ou o antivírus do e-mail conferindo o link, geram um aviso só); não avisa o remetente sobre ele mesmo.
  - Recusa: remetente (com nome, e-mail de quem recusou, motivo e link do envelope) e destinatários já notificados (só nome e motivo, sem link); o remetente que também é destinatário recebe um só.
  - Anulação: destinatários já notificados (sem o remetente); o link deixa de funcionar.
  - Conclusão: remetente (link do envelope, exige login) e cada destinatário/CC com novo link de 30 dias; remetente que também assinou recebe um só. `CompletionService::complete` é idempotente: com o envelope já concluído (outra assinatura ou o comando de hora em hora chegou antes) não regrava o PDF final nem repete os avisos; a marcação de concluído é feita sob bloqueio da linha.
- **Links e tokens**: todo link de e-mail usa `APP_URL` (`Notifier::url`, `Recipient::signingUrl`), nunca o Host/X-Forwarded-Host da requisição (os proxies são confiáveis com `*`; um cabeçalho forjado não desvia tokens). O convite emite um token novo; **reenvio, lembrete, aviso de expiração e a correção que não mudou a pessoa não invalidam o link do convite** (22/12/2026, `Recipient::repeatToken`): levam o link para compartilhar, sempre o mesmo, ao lado do convite (antes, a mensagem antiga dava "Link inválido"). Troca de e-mail, celular, forma de envio, tipo ou ordem revoga os dois. Anulado ou expirado, o link abre só a situação, sem o documento (22/12/2026). No banco, só os hashes. Validade: em curso, a do envelope, até o fim do dia do prazo (sem prazo, enquanto estiver em curso); concluído, 30 dias, com a data no e-mail. Duas pessoas com o mesmo e-mail: o convite diz **Para** quem é cada link.
- **Conteúdo**: assunto e textos em pt-BR. Textos de usuários (mensagem, motivo, nomes) entram como HTML escapado num bloco que o Markdown não interpreta (sem links/formatação injetados). Links pessoais trazem "Não encaminhe este e-mail". Convites têm reply-to do remetente.
- **Remetente**: Configurações gerais › E-mail > integração E-mail (ativa) > `.env`. Nome padrão = nome do sistema do painel. Logotipo do painel (PNG) no topo.
- **Falhas**: o envio é enfileirado (cifrado); erro ao enfileirar (ou no envio com fila `sync`) fica no log com a mensagem mascarada e o fluxo segue. No worker, a queda passageira do provedor só atrasa o e-mail (22/12/2026): seis tentativas, 1, 5 e 15 minutos, 1 e 3 horas depois (`EnvelopeNotification::backoff`, vale no lugar do `--tries` do worker), sempre o mesmo e-mail com o mesmo link. Endereço recusado e envio sem confirmação (o provedor recebeu e não respondeu) terminam na primeira (`App\Services\Mail\MailFailure`): repetir dá a mesma recusa ou um e-mail em dobro. O que esgota as tentativas vai para `failed_jobs`. Link ou código que a pessoa espera na tela sai na hora (`Notifier::plainNow`: esqueci a senha, criar senha, convite de usuário, novo e-mail); se o provedor não aceitar, vai pela fila, e o que vence nesse meio-tempo não sai (`validUntil`, 22/12/2026).
- **Workers**: a configuração é aplicada no boot; workers de fila de longa duração precisam ser reiniciados (Superadmin › Sistema) para pegar novas credenciais/remetente.

## Testes

- `tests/Feature/MailDeliveryTest.php` (fila de verdade e a API da Hostinger simulada): queda curta e longa do provedor, recusa e envio sem confirmação tentados uma vez, SMTP fora sem segurar os outros e-mails e a escolha do caminho.
- `tests/Feature/MailNotificationTest.php` (todos com `Mail::fake` ou mock do facade, nunca um servidor real):
  - convite só para a ordem atual, uma vez, com o próprio token, link do `APP_URL` mesmo com X-Forwarded-Host forjado, reply-to; próximo da ordem recebe o seu;
  - reenvio (o link do convite continua valendo) e correção (`Corrigido:`, `expire_warned` zerado); reenvio bloqueado durante a correção; correção que muda e-mail/ordem invalida o link antigo e convida na vez certa; ativação concorrente da ordem não duplica o convite;
  - conclusão repetida (serviço/comando) não reenvia avisos nem regrava o PDF final;
  - lembrete e expiração pelo comando: uma vez, respeitando a ordem, link válido; lembrete espera o prazo inicial depois do convite da próxima ordem e do reenvio (o link do convite continua valendo); aviso de expiração não substitui convite enviado dentro do período do aviso;
  - fila: payload do job cifrado (link e destinatário não aparecem na tabela `jobs`);
  - visualização (uma vez; sem auto-aviso; abertura simultânea gera um aviso e um registro na trilha), recusa (sem duplicar para o remetente-signatário, sem expor e-mail), anulação (só notificados), conclusão (remetente/signatário/CC uma vez cada, links próprios, auditoria);
  - falha no envio não derruba o envio do envelope e o log não traz usuário/senha;
  - render: rodapé em português, texto do usuário escapado (sem link Markdown), quebra de linha, logotipo do `APP_URL`, versão texto;
  - redefinição de senha em pt-BR com link do `APP_URL` e token válido; e-mail inexistente não envia; limite de reenvio no Superadmin;
  - prioridade do remetente, porta/região padrão, segurança (TLS/SSL/Nenhuma/vazio), validação das credenciais; teste do painel com credenciais salvas (desligada), destinatário inválido, sem servidor, erro mascarado.
- `tests/Feature/EnvelopeFlowTest.php` (fluxo completo, ordem, cópia, lembretes), `tests/Feature/SuperadminTest.php` (logotipo no e-mail, remetente em Configurações gerais).

## Integridade

### Revisão de 12/11/2026 11:23 — status: ÍNTEGRO

Conferidos: `Notifier` (invitation, completed, carbonCopy, declined, voided, viewedBySender, expiring, plain, signingCode), `EnvelopeNotification` (envelope, content) e as views HTML/texto, `IntegrationConfigurator` (SMTP/SES, remetente e nome com Configurações gerais > integração > `.env`), teste do painel e os pontos que enviam (`EnvelopeService` envio/ativação da ordem/reenvio/correção/anulação, `SigningService` abertura/recusa/assinatura, `CompletionService`, `envelopes:process-schedules`, redefinição de senha, link de cobrança). Destinatários de cada evento, deduplicação por e-mail, tokens próprios a partir do `APP_URL`, escape do texto de usuários, textos pt-BR sem placeholders quebrados, logotipo do painel e falha de envio no log mascarado continuam corretos. Recipient com e-mail e forma de envio SMS/WhatsApp (só pela API) recebe o e-mail e o celular, como já documentado no contrato.

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | O e-mail ia para a fila em texto puro: o payload em `jobs` (e para sempre em `failed_jobs`, quando o SMTP falha) trazia o link pessoal de assinatura e o token de redefinição de senha, que no banco só existem como hash; quem lesse o banco (ou um backup) usava o link | `EnvelopeNotification` implementa `ShouldBeEncrypted` (mesma solução do `SendSmsMessage`); jobs antigos, sem cifra, continuam sendo processados |
| 2 | média | O lembrete contava a partir do envelope (`last_reminder_at` ou `sent_at`), não do convite de quem está na vez: na vez da próxima ordem, depois de uma correção ou de um reenvio, um lembrete podia sair minutos depois do convite, e o token novo invalidava o link que acabara de chegar (dois e-mails e "link inválido" no primeiro) | `envelopes:process-schedules` usa o último convite da ordem atual (`recipients.sent_at`): convite mais novo que o último lembrete espera `reminder_delay_days`; `resend` passa a gravar `sent_at` no destinatário |
| 3 | média | Com o prazo menor que o aviso (ex.: expira em 2 dias, avisar 3 dias antes; a validação permite), o "Expira em breve" saía na execução seguinte ao convite e trocava o link do convite | quem foi convidado já dentro do período do aviso não recebe o aviso (o convite traz "Disponível até"); o envelope fica marcado como avisado e o aviso só vale como lembrete se alguém o recebeu |
| 4 | baixa | Duas aberturas simultâneas do link (duas abas, ou o antivírus do e-mail conferindo o link) mandavam dois "visualizou" ao remetente e duplicavam o registro na trilha | `SigningService::open` troca para "Visualizado" com update condicional; só a requisição que ganhou avisa |
| 5 | baixa | Na correção, destinatário novo ou com o e-mail trocado recebia "Corrigido: … corrigiu um documento para você", sem nunca ter visto a versão anterior | `activateRoutingOrder` manda "Corrigido:" só a quem já tinha recebido o convite; os demais recebem o convite normal (o sino segue como antes) |
| 6 | baixa | O e-mail de teste do painel saía por `Mail::raw`, fora do layout único (sem logotipo nem rodapé), contra a regra "novos e-mails passam pelo Notifier" e sem testar o layout que os avisos usam | `Notifier::connectionTest` envia na hora o `EnvelopeNotification` no layout; erro mascarado como antes |
| 7 | baixa | Docblock de `Notifier::plain` estava sobre `supportCode` (dois docblocks seguidos) | movido para o método certo |
| 8 | baixa | `docs/pendencias.md` ainda listava como aberto o bug do link antigo após a conclusão (já resolvido com `issueToken(keepCurrent: true)` e coberto em `EnvelopeFlowTest`) | marcado como resolvido; artigos da ajuda `envelopes/mensagem-prazo-lembretes.md` (contagem a partir do último convite, regra do aviso de expiração) e `envelopes/reenviar-corrigir-anular.md` ("Corrigido:" só para quem já tinha recebido) atualizados |

**Verificações executadas**: `php artisan test` (411 testes: 410 passando e 1 ignorado; 4 novos em `MailNotificationTest` e 3 ajustados: correção sem "Corrigido:" para o endereço novo, teste do painel no layout e mock do erro), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`. Sem chamada a servidor real: `Mail::fake`, mock do facade e fila `database` no SQLite em memória.

**Observações**
- Jobs de e-mail já na fila no momento da atualização seguem sem cifra até serem processados; os que estão em `failed_jobs` de antes desta revisão continuam legíveis (apagar com `php artisan queue:flush` depois de conferir, ou reprocessar).
- O worker roda com `--tries=3` sem intervalo entre tentativas (`docker-compose.yml`, somente leitura nesta revisão): um SMTP que aceitou a mensagem e caiu antes de confirmar pode gerar o mesmo e-mail repetido (mesmo link). Avaliar `--backoff` no worker.
- Recusa simultânea (dois cliques ao mesmo tempo) ainda pode repetir os avisos de recusa; a troca atômica do envelope passaria por fora do log de atividades do `Envelope`, por isso ficou para a revisão do módulo de assinatura.
- O layout usa a Inter (`'Inter', Arial, Helvetica, sans-serif`, desde 27/11/2026) nos estilos inline, inclusive no código e no ID, com algarismos tabulares: os WOFF2 400, 500, 600 e 700 vêm do build do Vite (`@font-face` no `<head>`), e os clientes que não baixam fontes (Gmail, Outlook no Windows) mostram a Arial.
- Continuam valendo as observações das revisões anteriores (teste real com Mailpit/SES; lembrete de um envelope anulado durante a execução do comando).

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
| 13 | alta | Nome do remetente gravado como `ODSign <noreply@odsign.com.br>` (desde 10/11/2026): pelo SMTP o From saía com o endereço dentro do nome, sinal de spam, e os e-mails caíam no lixo eletrônico | `IntegrationConfigurator::senderName` (configuração, teste do painel e Mail API) e validação do campo em Configurações gerais |
| 13 | baixa | Superadmin › Usuários › enviar link de senha dizia "enviado" mesmo quando o limite de 1 minuto bloqueava | mensagem de erro com o motivo |
| 14 | baixa | Mensagem de erro do envio no log podia trazer usuário/credenciais do SMTP/SES | `Notifier::safeError` (mascaramento do `StorageError::sanitize` com usuário, senha, key e secret) |

**Verificações executadas**: `php artisan test` (139 testes, 14 novos em `MailNotificationTest`), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Observações**
- Cada e-mail com link emite um token novo e invalida o anterior (decisão existente, um só hash por destinatário): quem abrir um convite antigo depois de um lembrete vê "link inválido" e deve usar o e-mail mais recente.
- O e-mail fica na fila com o link (token) no payload do job até ser enviado, como já acontecia com os convites.
- Mensagens de validação seguem o padrão atual do sistema (sem tradução de `validation.*`).
- Falta o teste pelo painel com um SMTP real/Mailpit e com SES (ver `docs/pendencias.md`).
