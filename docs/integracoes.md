# Integrações

Configuradas em Superadmin › Integrações (tabela `integrations`, coluna `credentials` com cast `encrypted:array`). Quando ativas, `App\Services\IntegrationConfigurator` sobrescreve a configuração do `.env` a cada requisição.

| Integração | Campos | Teste de conexão |
|---|---|---|
| Asaas | API key, ambiente (sandbox/produção), token do webhook, dias para suspensão | `GET /myAccount` |
| S3 / compatível | key, secret, região, bucket, endpoint opcional (MinIO, R2, Wasabi) | grava, lê e apaga um arquivo |
| E-mail | SMTP (host, porta, usuário, senha, segurança) ou SES (key, secret, região); remetente | envia e-mail de teste |
| Webhooks de saída | tempo limite global; webhooks por conta em Configurações › Webhooks | POST de teste na URL |

## Asaas
- Cliente criado sob demanda (`asaas_customer_id`), assinatura (`/subscriptions`), cobrança avulsa (`/payments`), cancelar, `receiveInCash` para "marcar como paga".
- Webhook: `POST /webhooks/asaas`, cabeçalho `asaas-access-token` igual ao token configurado. Eventos `PAYMENT_RECEIVED/CONFIRMED/OVERDUE/DELETED/REFUNDED` atualizam a cobrança; vencida → assinatura inadimplente; paga → reativa conta suspensa.
- Comando `billing:suspend-overdue` (diário) suspende contas com cobrança vencida há mais de N dias.

## Webhooks de saída
Eventos `envelope.sent|delivered|completed|declined|voided`, `recipient.sent|delivered|signed|declined`. Corpo JSON assinado com HMAC-SHA256 (`X-Signature`), 3 tentativas com backoff, histórico de entregas por webhook.
