# Instalação na VPS

Nesta VPS, configure `APP_URL=https://app.odsign.com.br` e `SHORT_DOMAIN=`. O Caddy serve o app diretamente nesse domínio.

## Requisitos
- Linux (Ubuntu 22.04/24.04 recomendado) com Docker + Docker Compose **ou** PHP 8.5 (extensões: pdo_pgsql/pdo_sqlite, gd, zip, intl, bcmath, exif, pcntl, mbstring, opcache, redis), Composer 2, Node 26 LTS.
- `qpdf` instalado (normaliza PDFs para aplicar assinaturas): `apt install qpdf`.
- Opcional: Gotenberg (conversão DOCX → PDF), Redis.

## Opção A — Docker (mais rápido para continuar o desenvolvimento)
```bash
unzip APP_COMPLETO_DOCUSIGN_REF.zip -d odsign && cd odsign
cp .env.example .env
# Defina DB_PASSWORD no .env. Guarde a senha administrativa fora do checkout.
install -d -m 700 /etc/odsign
(umask 077; set -C; openssl rand -hex 32 > /etc/odsign/postgres-admin)
# ajuste no .env: APP_URL=http://SEU_IP:8000, MAIL_HOST=mailpit, MAIL_PORT=1025, GOTENBERG_URL=http://gotenberg:3000
docker compose build app
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate --seed
npm ci && npm run build          # ou use o public/build já incluído no zip
docker compose -f docker-compose.yml -f docker-compose.override.yml -f docker-compose.dev.yml up -d
```
Enquanto o Docker Hub não publicar a tag `postgres:19.0`, a mesma imagem pode ser construída a partir da revisão do Docker Official Images utilizada nesta VPS. Execute antes de iniciar o Compose:

```bash
docker build -t postgres:19.0 'https://github.com/docker-library/postgres.git#8672300fdf4f4ce8a8eac7511031fd08b6d2c886:19/trixie'
```

Acesse `http://SEU_IP:8000/instalar` → crie empresa + Superadmin (uma única vez; depois a rota retorna 404).
Serviços: app :8000 · Gotenberg :3000 e, só no desenvolvimento (`docker-compose.dev.yml`), Mailpit (e-mails de teste)
:8025 e S3 de teste (s3mock) :9090. Sem porta:
`queue` (fila `default`: e-mails, envios, webhooks, provas), `queue-assistant` (fila `assistant`: respostas às
mensagens recebidas no WhatsApp, pela IA ou automáticas, sem esperar a fila `default`) e `scheduler` (agendador).

Os workers (`queue` e `queue-assistant`, os dois com `queue:work`) carregam o código, o `.env` e as integrações ao
iniciar. Depois de mudar o código que roda na fila (jobs, notificações, a IA) ou credenciais de integração, reinicie os
dois com `docker compose exec -T app php artisan queue:restart` (ou Superadmin › Painel › Sistema › Reiniciar workers):
cada um termina o job em andamento e o Docker o sobe de novo. Recriar ou reiniciar os containers (`docker compose up -d`,
`docker compose restart queue queue-assistant`) também espera o job em andamento: o `stop_grace_period` (190 s no
`queue`, 170 s no `queue-assistant`) fica acima do job mais longo de cada fila. Depois de mudar o `.env`, reinicie
também o agendador: `docker compose restart scheduler`.

### Ajuste de design ao vivo (HMR) só para o superadmin (28/11/2026)
Com a produção no ar, quem entra como superadmin vê o app e o Superadmin pelo Vite, com HMR; todos os outros seguem no
`public/build`. Liga e desliga sem tocar na produção:
```bash
docker compose --profile hmr up -d vite
docker compose --profile hmr stop vite
```
- O serviço `vite` (profile `hmr` do `docker-compose.override.yml`, Node 22) grava `storage/framework/vite.hot`, nunca
  `public/hot` (que mandaria todos para o dev server), e o apaga ao parar.
- O `SuperadminViteDevServer` (grupo web) usa esse arquivo só para o superadmin, também durante o "acessar como" que ele
  abriu, e só se o Vite responder em `HMR_SERVER` (padrão `vite:5173`): um `vite.hot` que sobrou de um Vite parado à
  força não quebra as telas. Para ele, põe o cookie `ods_hmr` (sem criptografia, só HTTPS, `HttpOnly`) com a `HMR_KEY`.
- O Caddy só encaminha ao Vite (`/@vite`, `/@id`, `/@fs`, `/node_modules`, `/resources` e o WebSocket `/__vite_hmr`) os
  pedidos com esse cookie; os outros vão ao WAF como sempre (dão 404, como antes). Sem o Vite de pé, esses pedidos dão
  502 e nada mais muda.
- `HMR_KEY` no `.env`, com 32 caracteres ou mais (`openssl rand -hex 32`); sem ela, o `vite` não sobe e ninguém usa o dev
  server. Nunca com o prefixo `VITE_`: o Vite leva essas variáveis para o navegador. Depois de trocar a chave, recrie o
  Caddy (`docker compose up -d --no-deps caddy`).
- Para os clientes, as mudanças só valem depois do `npm run build`.

### Modo desenvolvimento e dados de teste
Para uma instalação de desenvolvimento, com o HMR para todos e o Mailpit (`docker-compose.dev.yml`), use
`APP_ENV=local`, `APP_DEBUG=true`. Os workers seguem os do `docker-compose.yml` (`queue:work`; o override não os muda)
e não recarregam o código sozinhos: depois de mudar o código que roda na fila,
`docker compose exec -T app php artisan queue:restart`, como acima.
```bash
docker compose up -d
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan db:seed --class=DemoSeeder   # contas, usuários, envelopes em todos os status, modelos
```
Logins do DemoSeeder (senha `password`): `superadmin@odsign.test`, `admin@demo.test` (admin), `remetente@demo.test` (remetente),
`leitor@demo.test` (visualizador), `admin@acme.test`. Envelope "Procuração para representação" usa código de acesso `1234`.
Troca de versão pelo painel (Superadmin > Painel > Sistema): instale o agente de redeploy uma vez, como root, com `scripts/install-deploy-agent.sh` (detalhes em `docs/superadmin.md`).
Nome do host e DNS pelo painel (Superadmin > Configurações > Detalhes da VPS): instale o agente de host uma vez, como root, com `scripts/install-host-agent.sh`.
Revisões de IA (Superadmin > Revisões de IA): instale o agente de verificações uma vez, como root, com `scripts/install-check-agent.sh`.

### Agentes do host e o que os containers podem alterar

Os quatro agentes (redeploy, host, verificações e backup) rodam como root. O código do projeto é montado com escrita
nos containers do PHP (a revisão pela IA edita a árvore viva), então:

- os instaladores copiam o script para `/usr/local/lib/odsign/` (dono root, 0700) e a unidade do systemd roda essa
  cópia, com `ODSIGN_ROOT` apontando para o projeto. **Depois de mudar um script de `scripts/`, rode o instalador de
  novo**: até lá, o root segue executando a cópia anterior;
- nos containers, `scripts/`, `docker/` e os dois arquivos do compose são montados só para leitura (o app não consegue
  trocar o que o root executa nem o compose que o agente de redeploy sobe), e o agente sempre passa `-f` com os arquivos
  do projeto (um `COMPOSE_FILE` no `.env` não vale);
- `storage/` é compartilhado: os agentes recusam caminhos que sejam links simbólicos, só leem pedidos que sejam arquivos
  comuns, criam as respostas como arquivos novos (`mktemp` + `mv`) e guardam as travas em `/run/lock/odsign` e as cópias
  de `/etc` do agente de host em `/var/lib/odsign/host-backup`, fora do alcance do app.

Ainda fica gravável o resto do código (a revisão pela IA e o assistente de commits dependem disso). Montar o projeto
inteiro só para leitura, com `storage/` e `bootstrap/cache/` graváveis, fecha o resto, mas exige levar a revisão pela IA
para fora do container do app: é decisão pendente (`docs/relatorios/2026-11-alinhamento.md`).
Para voltar a produção: pare o `vite` (`docker compose --profile hmr stop vite`), rode `npm run build` e use `APP_ENV=production`, `APP_DEBUG=false`.

## Produção atual (app.odsign.com.br, 18/11/2026)

A produção roda a Opção A, com o `docker-compose.override.yml` da produção: Caddy (80/443, HTTPS automático) na frente
do serviço `app`, que é o **servidor embutido do PHP** (`php -S` com 4 workers, `PHP_CLI_SERVER_WORKERS`, o mesmo do
`artisan serve`, que lê o `.env` a cada requisição), mais PostgreSQL 19, Gotenberg, as duas filas e o agendador. E-mail e
documentos saem pelas integrações do Superadmin (e-mail pela Hostinger e S3 na AWS); o Mailpit e o S3 de teste não
sobem mais na produção (na próxima troca de versão, o `up -d --remove-orphans` do agente os remove). Assets de
`public/build`; o Vite só para o superadmin, pelo profile `hmr` (acima).

Os serviços PHP (`app`, filas e agendador) sobem com `init: true` (28/11/2026): o `php -S` e o `schedule:work` como
PID 1 não recolhem processos órfãos (a manutenção destacada do git, por exemplo), e os zumbis esgotavam o limite de
processos do container (o Claude Code caía com signal 6 ao fazer commit pelo painel). O `GitRepository` também roda o
git com `maintenance.autoDetach=false`. Para conferir: `docker exec odsign-hostinger-app-1 cat /sys/fs/cgroup/pids.current`
(dezenas, não milhares).

O `php -S` não é recomendado para produção (um processo por worker, sem limite de memória por requisição, sem
reciclagem de processos nem fila de conexões). **Plano para PHP-FPM** (a fazer, numa janela de manutenção):

1. Imagem com `php:8.3-fpm` (as mesmas extensões, o Tesseract e o Claude Code do `docker/php/Dockerfile`), com
   OPcache ligado e `pm = dynamic` (comece com `pm.max_children = 12`, `pm.max_requests = 500`).
2. Serviço `app` com `php-fpm` (porta 9000 só na rede interna) e o Caddy com `root * /var/www/html/public`,
   `php_fastcgi app:9000` e `file_server` (o Caddy precisa montar `public/` só para leitura).
3. Com o OPcache, o código novo só vale depois de reiniciar o FPM (`docker compose restart app`, no agente de troca de
   versão); o `.env` segue como hoje (com o `php artisan optimize`, só depois de um novo `optimize`).
4. Teste de carga e das chamadas do app a ele mesmo (teste de webhooks, que travava com um worker só) antes de trocar.
5. Desfazer: voltar o `command` do `app` para o `php -S` e o Caddy para `reverse_proxy app:8000`.

## Opção B — Produção (Nginx + PHP-FPM + PostgreSQL)
1. `composer install --no-dev -o` · `npm ci && npm run build`
2. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://seu-dominio`, `DB_CONNECTION=pgsql` (+ credenciais), `QUEUE_CONNECTION=database` (ou redis), `DOCUMENTS_DISK=s3` (+ `AWS_*`), SMTP real.
3. `php artisan key:generate && php artisan migrate --force --seed && php artisan optimize`
4. Nginx apontando para `public/`; HTTPS (certbot).
5. Dois workers de fila (systemd/supervisor): `php artisan queue:work --tries=3` (fila `default`) e
   `php artisan queue:work --queue=assistant --tries=2 --timeout=160 --sleep=1` (respostas às mensagens recebidas no
   WhatsApp, pela IA ou automáticas; sem ele, nenhuma é respondida). No supervisor, `stopwaitsecs` acima do job mais
   longo (180 s).
   Depois de atualizar o código: `php artisan queue:restart`.
6. Cron: `* * * * * cd /caminho && php artisan schedule:run >> /dev/null 2>&1` (lembretes/expiração de hora em hora; suspensão por inadimplência diária).
7. Abra `/instalar`.

Credenciais de S3, e-mail e Asaas podem ser cadastradas pelo Superadmin › Integrações (ficam cifradas no banco e têm prioridade sobre o `.env`). Webhook do Asaas: `https://seu-dominio/webhooks/asaas` com o token definido na integração.

### Anthropic pela assinatura Claude (opcional)
A integração Anthropic aceita a API key e/ou a assinatura Claude (Pro/Max) do operador, com um seletor de qual conexão usar. A assinatura roda pelo **Claude Code CLI** no servidor: a imagem Docker (`docker/php/Dockerfile`) já o instala; fora do Docker, instale com `curl -fsSL https://claude.ai/install.sh | bash` e deixe o `claude` no PATH do usuário do PHP (ou informe o caminho em `CLAUDE_CODE_BIN`).
1. Em qualquer máquina com o Claude Code, rode `claude setup-token`: o navegador abre o login da conta Claude e o terminal mostra um token (válido por 1 ano).
2. Cole o token em Superadmin › Integrações › Anthropic, escolha **Assinatura Claude** e clique em Testar conexão. Pelo `.env`: `ANTHROPIC_MODE=subscription` e `CLAUDE_CODE_OAUTH_TOKEN=...`.

É para uso próprio do operador (funções do Superadmin): a política da Anthropic não permite rotear pedidos de outros usuários pela assinatura. A assinatura serve para tudo, inclusive a revisão de módulos: o Claude Code roda só com as ferramentas do servidor MCP do próprio ODSign (`php artisan odsign:review-mcp`), iniciado por ele mesmo.

## Opção C — Hostinger (hospedagem compartilhada)
Sem Docker nem root: `HOSTING=shared` no `.env`, o cron do hPanel chamando o agendador a cada minuto (que roda as filas,
o agente de troca de versão e o backup do banco) e os binários na pasta do usuário. Passo a passo, scripts
(`scripts/hostinger/`) e o que muda em cada módulo: `docs/hostinger.md`.

## Site público e central de ajuda (fora deste app)

O site e a central de ajuda ficam fora deste repositório e desta VPS (na Hostinger) e consomem a API pública do app
(`docs/site-e-ajuda.md`). Aqui só é preciso:

1. `.env`: `SITE_DOMAIN` e `DOCS_DOMAIN` (os domínios do site e da central) e `SITE_API_KEY` (`openssl rand -hex 32`; a
   mesma chave vai na configuração do site). Depois, `php artisan config:clear` e `optimize`, e reinicie `queue`,
   `queue-assistant` e `scheduler`.
2. Prestador nos documentos legais do site e no rodapé dos e-mails: `LEGAL_COMPANY`, `LEGAL_CNPJ`, `LEGAL_ADDRESS`,
   `LEGAL_DPO_NAME` e `LEGAL_DPO_EMAIL` (`config/legal.php`, `App\Support\LegalInfo`). Sem razão social e CNPJ, valem os
   do certificado do selo ICP-Brasil ativo. Preencha o encarregado (DPO): a LGPD exige nome e contato públicos.

### Domínio curto dos links (ods.li)

Os links de assinatura no SMS (`ods.li/{token}`) e o endereço de verificação do certificado (`ods.li/v/{código}`) usam
o domínio curto (`routes/short.php`, só redirecionamentos para o app; formatos em `App\Support\ShortLink`).

1. DNS: `ods.li` e `www.ods.li` apontando (registro A) para a VPS.
2. `.env`: `SHORT_DOMAIN=ods.li` (vazio: os links voltam para `APP_URL/s/{token}` e `APP_URL/verificar/{sha256}`).
   Só preencha depois que o certificado do Caddy for emitido, para nenhum SMS sair com um link que ainda não abre.
3. Caddy: blocos `ods.li` e `www.ods.li` (já no `Caddyfile`), `caddy reload`.
4. `php artisan optimize` e confira: `php artisan route:list | grep -c ods.li` (maior que zero).

### Login

Entrar, cadastro e recuperação de senha ficam no próprio app (`routes/auth.php`). O endereço próprio do login
(`secure.odsign.com.br`, `AUTH_DOMAIN`) foi removido em 26/11/2026; o `/entrar` antigo leva ao `/login`. Decisões e
regras em `docs/estrategia-login.md`.

- Continuar com o Google: cliente OAuth em Superadmin › Integrações › Google (`docs/integracoes/google.md`), com o
  retorno em `https://app.odsign.com.br/google/retorno`. Código por SMS para entrar: ligue a ação **Código para
  entrar** em Superadmin › SMS.

## Firewall e fail2ban (produção)

Desde 17/11/2026 a VPS tem o firewall do host (ufw), só com 22, 80 e 443 (TCP e UDP, para o HTTP/3), e o fail2ban no
SSH. O SSH segue aceitando senha e o root, por decisão; desligar fica para depois (`docs/iso-27001.md`, item 1).

```bash
ufw default deny incoming && ufw default allow outgoing
ufw allow 22/tcp comment 'SSH' && ufw allow 80/tcp comment 'HTTP'
ufw allow 443/tcp comment 'HTTPS' && ufw allow 443/udp comment 'HTTPS (HTTP/3)'
ufw --force enable                            # mantém as sessões SSH abertas; desfazer: ufw disable
apt-get install -y fail2ban python3-systemd   # depois de criar o /etc/fail2ban/jail.d/odsign.local abaixo
```

`/etc/fail2ban/jail.d/odsign.local`: 5 erros em 10 minutos bloqueiam o IP na porta 22 por 1 hora, e quem volta a errar
fica mais tempo, até 1 dia.

```ini
[DEFAULT]
bantime = 1h
findtime = 10m
maxretry = 5
bantime.increment = true
bantime.maxtime = 1d
ignoreip = 127.0.0.1/8 ::1

[sshd]
enabled = true
backend = systemd
```

- O Docker publica as portas por fora do ufw (as regras dele vêm antes no `FORWARD`). Porta nova de container fica só
  em `127.0.0.1`, como o banco e o Gotenberg hoje, nunca em `0.0.0.0`: senão ela fica aberta para a
  internet mesmo com o firewall.
- O bloqueio vai para uma tabela própria do nftables (`inet f2b-table`, criada no primeiro bloqueio). Para ver e
  desbloquear: `fail2ban-client status sshd` e `fail2ban-client set sshd unbanip <IP>`. Se o próprio IP foi
  bloqueado, entre pelo console do provedor da VPS.
- Para conferir depois de mudar: `ufw status verbose`, as sessões SSH ainda abertas e o filtro contra o journal
  (`journalctl _COMM=sshd --since '24 hours ago' -o short > /tmp/sshd.log`, depois
  `fail2ban-regex /tmp/sshd.log /etc/fail2ban/filter.d/sshd.conf`).

## Verificação
```bash
php artisan test        # testes de feature, sempre no SQLite em memória (o phpunit.xml ignora o cache do `php artisan optimize` e as variáveis do container; o TestCase recusa outro banco)
npx vue-tsc --noEmit    # typecheck
npx eslint resources/js # lint frontend
vendor/bin/pint --test  # lint PHP
```

## Política de senha
Mínimo de 6 caracteres, sem outras regras — decisão de produto (backend `Password::defaults()` + `resources/js/lib/validation.ts`).

## Segurança da VPS de app.odsign.com.br

O UFW permite 22/TCP (SSH), 80/TCP (redirecionamento para HTTPS), 443/TCP e 443/UDP (HTTP/3). A unidade `odsign-docker-firewall.service` aplica essas restrições de publicação web aos containers na cadeia `DOCKER-USER`. O Caddy renova o certificado e encaminha as requisições HTTPS ao serviço interno `waf`, que usa ModSecurity e OWASP Core Rule Set. Só o proxy público define o endereço de cliente usado para limitar pedidos de login e recuperação de senha.

A imagem do WAF é fixada pelo digest em `docker-compose.override.yml`. Para validar uma atualização, teste o serviço interno, o acesso normal a `/login` e a resposta 403 de `GET /up` com o cabeçalho `X-ODSign-WAF-Check: verify-block`. O acesso normal a `/up` deve responder 200. Exclusões do CRS ficam em `docker/waf/odsign-exclusions-before.conf` (montado como plugin "-before" do CRS; aplicar com `docker compose up -d waf`); hoje Superadmin › Integrações (27/11/2026: os nomes `json.credentials.*` disparavam a 930120 e todo salvar dava 403, e os campos de segredo, senhas, chaves e tokens, não passam pelo CRS) e Superadmin › Sistema › Alterar versão e fazer redeploy e o gerar texto (30/11/2026, regra 11020: só os campos de prosa livre `notes` e `changes`, que citam arquivos, comandos e código, saem do CRS; a versão segue conferida). Depois de mudar o arquivo, `docker exec odsign-hostinger-waf-1 nginx -t` e `nginx -s reload` (o arquivo é montado direto: edite no lugar, sem trocar o arquivo). Para achar a regra de um 403 sem expor dados de produção, repita o pedido num container descartável da mesma imagem, que registra as regras no log. Aplique mudanças de configuração do Caddy com `caddy validate` e `caddy reload` no container.

O ClamAV atualiza as assinaturas via `clamav-freshclam`. O serviço web recebe o socket de `clamav-daemon` em `CLAMAV_SOCKET` na VPS. O middleware verifica uploads multipart e imagens de assinatura e rubrica recebidas em base64. Se detectar uma ameaça, recusa o envio com 422. Se o serviço de verificação falhar, responde 503. O timer `odsign-security-scan.timer` confere diariamente os arquivos em `storage/app`.

O Ubuntu instala correções de segurança pelo `unattended-upgrades`. O timer `odsign-security-audit.timer` executa as auditorias do Composer e do npm toda segunda-feira. As mudanças de dependências passam pelos testes antes da publicação.

Consulte o sino do Superadmin com acesso ao módulo Sistema para falhas repetidas de senha no aplicativo, novas permissões administrativas e alertas da VPS. A verificação da VPS roda a cada cinco minutos por `odsign-security-monitor.timer` e também grava alertas no journal com o identificador `odsign-security`. Os relatórios da auditoria e da varredura local ficam em `/var/lib/odsign-security`, acessível ao root.
