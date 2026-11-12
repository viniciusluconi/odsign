# Instalação na VPS

## Requisitos
- Linux (Ubuntu 22.04/24.04 recomendado) com Docker + Docker Compose **ou** PHP 8.3 (extensões: pdo_mysql/pdo_sqlite, gd, zip, intl, bcmath, exif, pcntl, mbstring, opcache, redis), Composer 2, Node 20+.
- `qpdf` instalado (normaliza PDFs para aplicar assinaturas): `apt install qpdf`.
- Opcional: Gotenberg (conversão DOCX → PDF), Redis.

## Opção A — Docker (mais rápido para continuar o desenvolvimento)
```bash
unzip APP_COMPLETO_DOCUSIGN_REF.zip -d odsign && cd odsign
cp .env.example .env
# ajuste no .env: APP_URL=http://SEU_IP:8000, MAIL_HOST=mailpit, GOTENBERG_URL=http://gotenberg:3000
docker build -t odsign-php:dev docker/php
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
touch database/database.sqlite
docker compose run --rm app php artisan migrate --seed
npm ci && npm run build          # ou use o public/build já incluído no zip
docker compose up -d
```
Acesse `http://SEU_IP:8000/instalar` → crie empresa + Superadmin (uma única vez; depois a rota retorna 404).
Serviços: app :8000 · Mailpit (e-mails de teste) :8025 · Gotenberg :3000 · S3 de teste (s3mock) :9090.

### Modo desenvolvimento com HMR e dados de teste (app.odsign.com.br)
O `docker-compose.override.yml` sobe o serviço `vite` (Node 22, `npm run dev`) e o Caddy encaminha `/@vite`, `/resources`,
`/node_modules` e o WebSocket `/__vite_hmr` para ele. Assim o HMR funciona pelo próprio domínio HTTPS (`VITE_PUBLIC_ORIGIN`).
Enquanto o Vite roda, `public/hot` existe e o Laravel usa o dev server no lugar de `public/build`. Mailpit fica em `/mailpit/`.
`.env`: `APP_ENV=local`, `APP_DEBUG=true`. A fila usa `queue:listen`, que recarrega o código a cada job.
```bash
docker compose up -d
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan db:seed --class=DemoSeeder   # contas, usuários, envelopes em todos os status, modelos
```
Logins do DemoSeeder (senha `password`): `superadmin@odsign.test`, `admin@demo.test` (admin), `remetente@demo.test` (remetente),
`leitor@demo.test` (visualizador), `admin@acme.test`. Envelope "Procuração para representação" usa código de acesso `1234`.
Troca de versão pelo painel (Superadmin > Painel > Sistema): instale o agente de redeploy uma vez, como root, com `scripts/install-deploy-agent.sh` (detalhes em `docs/superadmin.md`).
Nome do host e DNS pelo painel (Superadmin > Configurações > Detalhes da VPS): instale o agente de host uma vez, como root, com `scripts/install-host-agent.sh`.
Revisão de módulo pela IA (Superadmin > Funcionalidades > Revisar módulo): instale o agente de verificações uma vez, como root, com `scripts/install-check-agent.sh`.
Para voltar a produção: remova o serviço `vite`, apague `public/hot`, rode `npm run build` e use `APP_ENV=production`, `APP_DEBUG=false`.

## Opção B — Produção (Nginx + PHP-FPM + MySQL)
1. `composer install --no-dev -o` · `npm ci && npm run build`
2. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://seu-dominio`, `DB_CONNECTION=mysql` (+ credenciais), `QUEUE_CONNECTION=database` (ou redis), `DOCUMENTS_DISK=s3` (+ `AWS_*`), SMTP real.
3. `php artisan key:generate && php artisan migrate --force --seed && php artisan optimize`
4. Nginx apontando para `public/`; HTTPS (certbot).
5. Worker de fila (systemd/supervisor): `php artisan queue:work --tries=3`
6. Cron: `* * * * * cd /caminho && php artisan schedule:run >> /dev/null 2>&1` (lembretes/expiração de hora em hora; suspensão por inadimplência diária).
7. Abra `/instalar`.

Credenciais de S3, e-mail e Asaas podem ser cadastradas pelo Superadmin › Integrações (ficam cifradas no banco e têm prioridade sobre o `.env`). Webhook do Asaas: `https://seu-dominio/webhooks/asaas` com o token definido na integração.

### Anthropic pela assinatura Claude (opcional)
A integração Anthropic aceita a API key e/ou a assinatura Claude (Pro/Max) do operador, com um seletor de qual conexão usar. A assinatura roda pelo **Claude Code CLI** no servidor: a imagem Docker (`docker/php/Dockerfile`) já o instala; fora do Docker, instale com `curl -fsSL https://claude.ai/install.sh | bash` e deixe o `claude` no PATH do usuário do PHP (ou informe o caminho em `CLAUDE_CODE_BIN`).
1. Em qualquer máquina com o Claude Code, rode `claude setup-token`: o navegador abre o login da conta Claude e o terminal mostra um token (válido por 1 ano).
2. Cole o token em Superadmin › Integrações › Anthropic, escolha **Assinatura Claude** e clique em Testar conexão. Pelo `.env`: `ANTHROPIC_MODE=subscription` e `CLAUDE_CODE_OAUTH_TOKEN=...`.

É para uso próprio do operador (funções do Superadmin): a política da Anthropic não permite rotear pedidos de outros usuários pela assinatura. A assinatura serve para tudo, inclusive a revisão de módulos: o Claude Code roda só com as ferramentas do servidor MCP do próprio OdSign (`php artisan odsign:review-mcp`), iniciado por ele mesmo.

## Site público e central de ajuda (odsign.com.br e docs.odsign.com.br)

O site e a central de ajuda são o mesmo app Laravel, com rotas por domínio (`routes/site.php` e `routes/docs.php`,
registradas antes das do app em `bootstrap/app.php`). Detalhes em `docs/site-e-ajuda.md`.

1. DNS: `odsign.com.br`, `www.odsign.com.br` e `docs.odsign.com.br` apontando (registro A) para a VPS, como o `app`.
2. `.env`: `SITE_DOMAIN`, `DOCS_DOMAIN` (padrões acima) e `SITE_ENABLED=true`.
3. Caddy (`docker/caddy/Caddyfile`): blocos dos três domínios; o Caddy emite e renova os certificados sozinho.
   Depois de editar: `docker compose exec caddy caddy reload --config /etc/caddy/Caddyfile`.
4. `docker compose exec -T app php artisan optimize` e confira que as rotas do site entraram no cache:
   `docker compose exec -T app php artisan route:list | grep -c odsign.com.br` (deve ser maior que zero; se der 0,
   rode o `optimize` de novo).
5. `npm run build` (gera `site.css`/`site.ts` junto com o app).
6. Documentos legais (`/termos-de-uso`, `/privacidade`, `/tratamento-de-dados`) e rodapé: `LEGAL_COMPANY`, `LEGAL_CNPJ`,
   `LEGAL_ADDRESS`, `LEGAL_DPO_NAME` e `LEGAL_DPO_EMAIL` (`config/site.php`, `App\Support\LegalInfo`). Sem razão social
   e CNPJ, valem os do certificado do selo ICP-Brasil ativo. Preencha o encarregado (DPO): a LGPD exige nome e contato
   públicos.

Em desenvolvimento local, use domínios como `site.localhost`/`ajuda.localhost` em `SITE_DOMAIN`/`DOCS_DOMAIN`.

### Domínio curto dos links (ods.li)

Os links de assinatura no SMS (`ods.li/{token}`) e o endereço de verificação do certificado (`ods.li/v/{código}`) usam
o domínio curto (`routes/short.php`, só redirecionamentos para o app; formatos em `App\Support\ShortLink`).

1. DNS: `ods.li` e `www.ods.li` apontando (registro A) para a VPS.
2. `.env`: `SHORT_DOMAIN=ods.li` (vazio: os links voltam para `APP_URL/s/{token}` e `APP_URL/verificar/{sha256}`).
   Só preencha depois que o certificado do Caddy for emitido, para nenhum SMS sair com um link que ainda não abre.
3. Caddy: blocos `ods.li` e `www.ods.li` (já no `Caddyfile`), `caddy reload`.
4. `php artisan optimize` e confira: `php artisan route:list | grep -c ods.li` (maior que zero).

## Verificação
```bash
php artisan test        # testes de feature, sempre no SQLite em memória (o phpunit.xml ignora o cache do `php artisan optimize` e as variáveis do container; o TestCase recusa outro banco)
npx vue-tsc --noEmit    # typecheck
npx eslint resources/js # lint frontend
vendor/bin/pint --test  # lint PHP
```

## Política de senha
Mínimo de 6 caracteres, sem outras regras — decisão de produto (backend `Password::defaults()` + `resources/js/lib/validation.ts`).
