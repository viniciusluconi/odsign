# ODSign

Assinatura eletrônica: envelopes com vários documentos e destinatários, assinatura por link com a forma de autenticação
de cada signatário (link, assinatura na tela, código por e-mail, SMS ou WhatsApp, documento pessoal ou selfie com documento),
trilha de assinaturas no PDF final, carimbo do tempo e selo eletrônico ICP-Brasil da operadora e verificação pública.
Contas com usuários, modelos, contatos, envio em massa e relatórios; API REST v1 com webhooks e aplicativos conectados
(OAuth 2.0); Superadmin multi-conta com planos, cobrança (Asaas) e WhatsApp e SMS da
plataforma; site, central de ajuda e app do iPhone. Laravel 13 + Inertia 3 + Vue 3 + TypeScript + Tailwind 4,
PHP 8.5 e PostgreSQL 19.

Funcionamento e fluxos especificados a partir de engenharia reversa observacional do DocuSign (conta própria) — **código 100% próprio**, sem marca, textos ou chamadas à API da referência.

- Regras para agentes e índice da documentação: [CLAUDE.md](CLAUDE.md)
- Instalação: [docs/instalacao.md](docs/instalacao.md) · Backup: [docs/backup.md](docs/backup.md)
- Estado da produção e pendências: [docs/pendencias.md](docs/pendencias.md)
- Superadmin: [docs/superadmin.md](docs/superadmin.md) · Integrações: [docs/integracoes.md](docs/integracoes.md) · API: [docs/openapi.yaml](docs/openapi.yaml)
- Design system: [docs/design-system.md](docs/design-system.md)

## Domínios

| Domínio | O que serve |
|---|---|
| `odsign.com.br` | site público e referência da API (`/ajuda/api`), hospedados separadamente |
| `ajuda.odsign.com.br` | central de ajuda (central "odsign" do Libredesk deste servidor, pelo nginx do host) |
| `app.odsign.com.br` | app, login, assinatura, verificação e API |

## Serviços (docker-compose.yml)

`app` (PHP 8.5 com qpdf, Ghostscript e Tesseract), `queue` (filas `default`, `slow` e `webhooks`: e-mails e envios, provas
e lotes, webhooks), `queue-fast` (só a `default`), `scheduler`, `postgres`, `gotenberg` (Word → PDF) e, na produção,
`caddy` (`docker-compose.override.yml`). `mailpit` e `s3` são de desenvolvimento. Os agentes do host (redeploy, host e
backup) ficam em `scripts/` e são instalados pelo systemd (`docs/instalacao.md`).

## Estrutura

```text
app/Services        EnvelopeService, SigningService, CompletionService, Pdf/, Proofs/, Billing/ (Asaas), Auth/, OAuth/,
                    WhatsApp/, Sms/, Mail/, Notifications/, Site/, Docs/
app/Http/Controllers  app, assinatura pública, Superadmin/, Api/ (v1), Mobile/ (app do iPhone), Site/, Docs/
resources/js        Pages/ (Inertia), Components/ui (design system), Layouts/, lib/, site/ (scripts do site)
resources/views     site/, docs/, mail/, pdf/ (Blade)
resources/docs      artigos da central de ajuda
ios/                app do iPhone (SwiftUI) e o núcleo ODSignCore
tests/Feature       fluxo completo, segurança/multi-tenant, Superadmin, cobrança, site e API
tests/Browser       fluxo de assinatura e leitor do documento num Chrome de verdade (npm run e2e)
```

## Portões

`php artisan test`, `vendor/bin/pint --test`, `npx vue-tsc --noEmit` e `npx eslint resources/js`, e os testes de navegador
(`npm run e2e`), também no CI (`.github/workflows/web.yml`). Catálogo de componentes em `/dev/ui` (somente ambiente local).
