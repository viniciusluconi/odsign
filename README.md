# ODSign

Assinatura eletrônica: envelopes com vários documentos e destinatários, assinatura por link com a forma de autenticação
de cada signatário (link, assinatura na tela, código por e-mail, SMS ou WhatsApp, documento pessoal ou selfie com documento),
trilha de assinaturas no PDF final, carimbo do tempo e selo eletrônico ICP-Brasil da operadora e verificação pública.
Contas com usuários, modelos, contatos, envio em massa e relatórios; API REST v1 com webhooks e aplicativos conectados
(OAuth 2.0); Superadmin multi-conta com planos, cobrança (Asaas) e WhatsApp e SMS da
plataforma; apps do iPhone e do Android. O site e a central de ajuda ficam fora deste repositório. Laravel 13 + Inertia 3 + Vue 3 + TypeScript + Tailwind 4,
PHP 8.5 e PostgreSQL 19.

Funcionamento e fluxos especificados a partir de engenharia reversa observacional do DocuSign (conta própria) — **código 100% próprio**, sem marca, textos ou chamadas à API da referência.

- Regras para agentes e índice da documentação: [CLAUDE.md](CLAUDE.md)
- Instalação: [docs/instalacao.md](docs/instalacao.md) · Backup: [docs/backup.md](docs/backup.md)
- Estado da produção e pendências: [docs/pendencias.md](docs/pendencias.md) · Decisões de produto: [docs/decisoes.md](docs/decisoes.md)
- Superadmin: [docs/superadmin.md](docs/superadmin.md) · Integrações: [docs/integracoes.md](docs/integracoes.md) · API: [docs/openapi.yaml](docs/openapi.yaml)
- Design system: [docs/design-system.md](docs/design-system.md)

## Domínios

| Domínio | O que serve |
|---|---|
| `odsign.com.br` | site público e referência da API (`/ajuda/api`), hospedados separadamente |
| `ajuda.odsign.com.br` | central de ajuda, desligada por decisão de 22/12/2026 (era a central "odsign" do Libredesk, pelo nginx do host; `docs/integracoes/atendimento.md`) |
| `app.odsign.com.br` | app, login, assinatura e API |
| `ods.li` | links curtos: os que o app manda e os que os clientes criam (`routes/short.php`; desligado até a configuração, `docs/modulos/links-curtos.md`) |
| `verificar.odsign.com.br` | verificação pública dos documentos (`routes/verify.php`) |

## Serviços (docker-compose.yml)

`app` (PHP 8.5 com qpdf, Ghostscript e Tesseract), `queue` (todas as filas: conclusão, e-mails, envios, webhooks e provas),
`queue-fast` (só a `codes` e a `default`, para códigos e convites não esperarem), `scheduler`, `postgres`, `gotenberg` (Word → PDF) e, com o
WhatsApp por QR Code, `waha` (profile `waha`). Na produção (`docker-compose.override.yml`), o nginx do servidor termina o TLS e
encaminha ao `waf`; `caddy` (profile `caddy`, para um servidor só do ODSign) e `vite` (profile `hmr`) ficam desligados.
`mailpit` e `s3` são de desenvolvimento (`docker-compose.dev.yml`). Os agentes do host (redeploy, host e backup) ficam em
`scripts/` e são instalados pelo systemd (`docs/instalacao.md`).

## Estrutura

```text
app/Services        EnvelopeService, SigningService, CompletionService, Pdf/, Proofs/, Billing/ (Asaas), Auth/, Push/,
                    OAuth/, WhatsApp/, Sms/, Mail/, Notifications/, Ai/, Docs/ (contrato da API)
app/Http/Controllers  app, assinatura pública, Superadmin/, Api/ (v1 e API pública do site), Mobile/ (apps do celular), OAuth/
resources/js        Pages/ (Inertia), Components/ui (design system), Layouts/, icons/, lib/
resources/views     mail/, pdf/ (Blade)
ios/                app do iPhone (SwiftUI) e o núcleo ODSignCore
android/            app do Android (Compose) e o núcleo espelho dele
tests/Feature       fluxo completo, segurança/multi-tenant, Superadmin, cobrança, apps e API
tests/Browser       fluxo de assinatura e leitor do documento num Chrome de verdade (npm run e2e)
```

## Portões

`php artisan test`, `vendor/bin/pint --test`, `npx vue-tsc --noEmit` e `npx eslint resources/js`, e os testes de navegador
(`npm run e2e`), também no CI (`.github/workflows/web.yml`). Catálogo de componentes em `/dev/ui` (somente ambiente local).
