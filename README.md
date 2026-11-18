# ODSign

Assinatura eletrônica: envelopes com vários documentos e destinatários, assinatura por link com a forma de autenticação
de cada signatário (link, manuscrita, código por e-mail, SMS ou WhatsApp, documento pessoal ou selfie com documento),
trilha de assinaturas no PDF final, carimbo do tempo e selo eletrônico ICP-Brasil da operadora e verificação pública.
Contas com usuários, modelos, contatos, envio em massa e relatórios; API REST v1 com webhooks e aplicativos conectados
(OAuth 2.0); Superadmin multi-conta com planos, cobrança (Asaas), WhatsApp e SMS da plataforma, atendimento com IA e
revisões de IA; site, central de ajuda e app do iPhone. Laravel 13 + Inertia 3 + Vue 3 + TypeScript + Tailwind 4,
PHP 8.3 e MySQL 8.4.

Funcionamento e fluxos especificados a partir de engenharia reversa observacional do DocuSign (conta própria) — **código 100% próprio**, sem marca, textos ou chamadas à API da referência.

- Regras para agentes e índice da documentação: [CLAUDE.md](CLAUDE.md)
- Instalação: [docs/instalacao.md](docs/instalacao.md) · Backup: [docs/backup.md](docs/backup.md)
- Estado da produção e pendências: [docs/pendencias.md](docs/pendencias.md)
- Superadmin: [docs/superadmin.md](docs/superadmin.md) · Integrações: [docs/integracoes.md](docs/integracoes.md) · API: [docs/openapi.yaml](docs/openapi.yaml)
- Design system: [docs/design-system.md](docs/design-system.md) · Engenharia reversa (Etapa 1): [docs/engenharia-reversa/](docs/engenharia-reversa/)

## Domínios

| Domínio | O que serve |
|---|---|
| `odsign.com.br` | site público (Blade, `routes/site.php`) |
| `docs.odsign.com.br` | central de ajuda e referência da API (`routes/docs.php`, artigos em `resources/docs`) |
| `app.odsign.com.br` | o app (Inertia, `routes/web.php`) e a API (`routes/api.php`) |
| `secure.odsign.com.br` | entrar, cadastro e senha (`routes/secure.php`) |
| `ods.li` | links curtos da assinatura e da verificação (`routes/short.php`) |

## Serviços (docker-compose.yml)

`app` (PHP 8.3 com qpdf, Ghostscript e Tesseract), `queue` (fila padrão: e-mails, envios, webhooks e provas),
`queue-assistant` (fila `assistant`, respostas da IA), `scheduler`, `mysql`, `gotenberg` (Word → PDF) e, na produção,
`caddy` (`docker-compose.override.yml`). `mailpit` e `s3` são de desenvolvimento. Os agentes do host (redeploy, host,
verificações e backup) ficam em `scripts/` e são instalados pelo systemd (`docs/instalacao.md`).

## Estrutura

```text
app/Services        EnvelopeService, SigningService, CompletionService, Pdf/, Proofs/, Billing/ (Asaas), Auth/, OAuth/,
                    WhatsApp/, Sms/, Support/ (atendimento), Journeys/, Notifications/, Review/ (revisões de IA), Site/, Docs/
app/Http/Controllers  app, assinatura pública, Superadmin/, Api/ (v1), Mobile/ (app do iPhone), Site/, Docs/
resources/js        Pages/ (Inertia), Components/ui (design system), Layouts/, lib/, site/ (scripts do site)
resources/views     site/, docs/, mail/, pdf/ (Blade)
resources/docs      artigos da central de ajuda
ios/                app do iPhone (SwiftUI) e o núcleo ODSignCore
tests/Feature       fluxo completo, segurança/multi-tenant, Superadmin, cobrança, site e API
```

## Portões

`php artisan test`, `vendor/bin/pint --test`, `npx vue-tsc --noEmit` e `npx eslint resources/js`, também no CI
(`.github/workflows/web.yml`). Catálogo de componentes em `/dev/ui` (somente ambiente local).
