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

## Verificação
```bash
php artisan test        # 25 testes de feature (fluxo completo, segurança, superadmin, billing)
npx vue-tsc --noEmit    # typecheck
npx eslint resources/js # lint frontend
vendor/bin/pint --test  # lint PHP
```

## Política de senha
Mínimo de 6 caracteres, sem outras regras — decisão de produto (backend `Password::defaults()` + `resources/js/lib/validation.ts`).
