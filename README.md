# OdSign

Assinatura eletrônica (envelopes, editor de campos, assinatura por link seguro, PDF final com certificado e trilha de auditoria SHA-256) com painel Superadmin multi-conta. Laravel 13 + Inertia 2 + Vue 3 + TypeScript + Tailwind 4.

Funcionamento e fluxos especificados a partir de engenharia reversa observacional do DocuSign (conta própria) — **código 100% próprio**, sem marca, textos ou chamadas à API da referência.

- Instalação: [docs/instalacao.md](docs/instalacao.md)
- Estado atual e pendências: [docs/pendencias.md](docs/pendencias.md)
- Engenharia reversa (Etapa 1): [docs/engenharia-reversa/](docs/engenharia-reversa/)
- Superadmin: [docs/superadmin.md](docs/superadmin.md) · Integrações: [docs/integracoes.md](docs/integracoes.md) · API: [docs/openapi.yaml](docs/openapi.yaml)

## Estrutura
```text
app/Services        EnvelopeService, SigningService, CompletionService, Pdf/, Billing/ (Asaas), FeatureManager, Notifier, WebhookDispatcher
app/Http/Controllers  app, assinatura pública, Superadmin/, Api/
resources/js        Pages/ (Inertia), Components/ui (design system), Layouts/, lib/
resources/css       tokens.css (+ resources/js/tokens.json)
docker/             imagem PHP 8.3 (qpdf, opcache) · docker-compose.yml (app, fila, agendador, Mailpit, Gotenberg, S3 de teste)
tests/Feature       fluxo completo, segurança/multi-tenant, Superadmin, cobrança
```

Catálogo de componentes em `/dev/ui` (somente ambiente local).
