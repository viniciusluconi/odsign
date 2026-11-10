# Integrações

Configuradas em Superadmin › Integrações (tabela `integrations`, coluna `credentials` com cast `encrypted:array`). Quando ativas, `App\Services\IntegrationConfigurator` sobrescreve a configuração do `.env` a cada requisição.

| Integração | Campos | Teste de conexão |
|---|---|---|
| Asaas | API key, ambiente (sandbox/produção), token do webhook, dias para suspensão | `GET /myAccount` |
| S3 / compatível | key, secret, região, bucket, endpoint opcional (MinIO, R2, Wasabi) | grava, lê e apaga um arquivo |
| E-mail | SMTP (host, porta, usuário, senha, segurança) ou SES (key, secret, região); remetente | envia e-mail de teste com as credenciais salvas (mesmo com a integração desligada) |
| Webhooks de saída | tempo limite global de 1 a 60 s (`services.webhooks.timeout`, fallback `WEBHOOK_TIMEOUT`); webhooks por conta em Configurações › Webhooks | POST `test.ping` na URL; pré-preenchida com o receptor interno `POST /webhooks/teste` (confere `X-Signature` com segredo derivado da APP_KEY e responde `{ok: true}`); teste aprovado ativa a integração |
| WhatsApp (Cloud API da Meta) | token permanente de usuário do sistema, ID da conta WhatsApp Business, ID do número, ID e segredo do app, token de verificação do webhook (gerado), versão da Graph API (v27.0) | lê conta, números, token (`debug_token`) e inscrição do app; traz os modelos na primeira vez |
| GitHub (código-fonte) | token fine-grained (Contents: Read and write), fallback `GITHUB_TOKEN` | `git ls-remote --heads origin` com o token salvo (mesmo com a integração desligada) |

## Asaas
- Cliente criado sob demanda (`asaas_customer_id`), assinatura (`/subscriptions`), cobrança avulsa (`/payments`), cancelar, `receiveInCash` para "marcar como paga".
- Webhook: `POST /webhooks/asaas`, cabeçalho `asaas-access-token` igual ao token configurado (sem token configurado, tudo é recusado). Eventos `PAYMENT_*` atualizam a cobrança (pelo evento ou por `payment.status`), de forma idempotente (paga não volta a vencida; estornada é final); vencida → assinatura inadimplente; quitada → assinatura ativa e conta reativada se a suspensão foi a automática.
- Comando `billing:suspend-overdue` (diário, 03:00) suspende contas com cobrança vencida há mais de N dias, exceto a conta da equipe do Superadmin. Os dias valem também com o Asaas desligado.
- Detalhes, regras e registro de integridade: [integracoes/asaas.md](integracoes/asaas.md).

## S3 / compatível
- Disco de documentos (`config('filesystems.documents')`): `local` por padrão; `s3` com a integração ativa **e com bucket** ou com `DOCUMENTS_DISK=s3`. Todo acesso passa por `App\Services\Storage\DocumentStorage`; falha do S3 vira erro claro (503 / toast) e nunca deixa registro apontando para arquivo não gravado. A conclusão que falhar por armazenamento é refeita por `envelopes:process-schedules`.
- Downloads e visualização de documentos seguem a visibilidade da listagem (`Envelope::visibleTo`); o download do signatário exige o código de acesso, quando houver.
- Detalhes, regras e registro de integridade: [integracoes/s3.md](integracoes/s3.md).

## E-mail (SMTP ou SES)
- Todos os e-mails (convites, lembretes, avisos de visualização/recusa/anulação/expiração/conclusão, cópias, redefinição de senha) passam pelo `App\Services\Notifier` → `App\Mail\EnvelopeNotification` na fila; falha no envio fica no log (sem credenciais) e não interrompe o fluxo.
- Links sempre a partir do `APP_URL` (nunca do Host da requisição). Remetente: Configurações gerais › E-mail > integração E-mail > `.env`.
- Segurança do SMTP: TLS = STARTTLS obrigatório (sem ele o envio falha); SSL = conexão `smtps`; Nenhuma = sem STARTTLS; vazio = STARTTLS quando o servidor oferece.
- Detalhes, regras e registro de integridade: [integracoes/mail.md](integracoes/mail.md).

## Webhooks de saída
Eventos `envelope.sent|delivered|completed|declined|voided`, `recipient.sent|delivered|signed|declined`. Corpo JSON assinado com HMAC-SHA256 (`X-Signature`) e evento em `X-Event`, 3 tentativas com backoff, histórico de entregas por webhook.
- Cada webhook só recebe eventos da própria conta e só os marcados; segredo exibido uma vez ao criar (cifrado, nunca listado).
- URLs só `http/https` públicas (sem localhost, IPs privados, metadados de nuvem), conferidas no cadastro e em cada entrega; redirecionamentos não são seguidos.
- Excluir tem Desfazer; o botão Testar envia um `test.ping` assinado (até 10 por minuto).
- Detalhes, regras e registro de integridade: [integracoes/webhooks.md](integracoes/webhooks.md).

## GitHub (código-fonte)
Commit (mensagens pela IA) e push pelo painel no modal "Alterar versão"; com `RELEASE_REQUIRE_GIT=true` (padrão) a troca de versão exige o código igual ao `origin`. O token vai só no ambiente da chamada autenticada (nunca na linha de comando, no `.git/config` ou em mensagens).
- Detalhes, regras e registro de integridade: [integracoes/github.md](integracoes/github.md).

## WhatsApp (Cloud API da Meta)
- **Exclusivo do Superadmin**: um único WhatsApp da plataforma para todas as contas (ninguém conecta o próprio). Credenciais em Integrações › WhatsApp; operação em **Superadmin › WhatsApp** (números, modelos, modelo de cada ação, histórico de mensagens).
- Ações: confirmação do celular (obrigatória antes de liberar o app, quando ligada), recuperação de senha por código, código para o signatário abrir o documento, convite com link pessoal, reenvio, lembrete, expira em breve, concluído, cópia, recusado, anulado, expirado e avisos ao remetente (participante assinou, concluído, recusado, expirado).
- Webhook `GET/POST /webhooks/whatsapp` (verificação `hub.challenge` e assinatura `X-Hub-Signature-256` com o segredo do app); `whatsapp:sync` de hora em hora.
- Cota mensal por plano (`max_whatsapp_month`: 0 = não incluído, vazio = ilimitado) e limite personalizado por conta.
- Detalhes, plano, passo a passo na Meta, regras e diagnóstico da conexão real: [integracoes/whatsapp.md](integracoes/whatsapp.md).
