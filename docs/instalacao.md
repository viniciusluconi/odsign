# Instalação na VPS

Na produção, `APP_URL=https://app.odsign.com.br`: o nginx do host termina o TLS e encaminha ao WAF ("Servidor da produção",
abaixo). Numa VPS só do ODSign, quem faz isso é o Caddy (profile `caddy`).

## Requisitos
- Linux (Ubuntu 22.04/24.04 recomendado) com Docker + Docker Compose **ou** PHP 8.5 (extensões: pdo_pgsql/pdo_sqlite, gd, zip, intl, bcmath, exif, pcntl, mbstring, opcache, redis), Composer 2, Node 26 LTS.
- `qpdf` instalado (normaliza PDFs para aplicar assinaturas): `apt install qpdf`.
- Opcional: Gotenberg (conversão DOCX → PDF), Redis.

## Opção A — Docker (mais rápido para continuar o desenvolvimento)
```bash
git clone <endereço deste repositório> odsign && cd odsign
# Só os arquivos de desenvolvimento: o docker-compose.override.yml é o da produção (WAF, backup do banco) e não sobe aqui.
export COMPOSE_FILE=docker-compose.yml:docker-compose.dev.yml
cp .env.example .env
# Defina DB_PASSWORD no .env. Guarde a senha administrativa fora do checkout.
install -d -m 700 /etc/odsign
(umask 077; set -C; openssl rand -hex 32 > /etc/odsign/postgres-admin)
# ajuste no .env: APP_URL=http://SEU_IP:8000, MAIL_HOST=mailpit, MAIL_PORT=1025, GOTENBERG_URL=http://gotenberg:3000
docker compose build app
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate --seed
npm ci && npm run build
docker compose up -d
```
Enquanto o Docker Hub não publicar a tag `postgres:19.0`, a mesma imagem pode ser construída a partir da revisão do Docker Official Images utilizada nesta VPS. Execute antes de iniciar o Compose:

```bash
docker build -t postgres:19.0 'https://github.com/docker-library/postgres.git#8672300fdf4f4ce8a8eac7511031fd08b6d2c886:19/trixie'
```

Acesse `http://SEU_IP:8000/instalar` → crie empresa + Superadmin (uma única vez; depois a rota retorna 404).
Serviços: app :8000 e, só no desenvolvimento (`docker-compose.dev.yml`), Mailpit (e-mails de teste)
:8025 e S3 de teste (s3mock) :9090. Sem porta:
`queue` (filas `default`, `slow` e `webhooks`, nessa prioridade: conclusão, e-mails e envios; provas e lotes; webhooks),
`queue-fast` (só a `codes`, dos códigos por SMS, e a `default`, 22/12/2026), `scheduler` (agendador) e `gotenberg` (Word para PDF, numa rede só com o app, as filas e o agendador e sem saída para a internet,
22/12/2026; para falar com ele fora do Compose: `docker compose exec app curl http://gotenberg:3000/health`). Com os dois processos, a conclusão de um envelope grande ou
um selo não seguram códigos, convites e avisos; com os webhooks por último, na própria fila (23/12/2026), o sistema de um
cliente que não responde não segura as provas nem os lotes das outras contas (`docs/integracoes/webhooks.md`).

Os workers (`queue` e `queue-fast`, com `queue:work`) carregam o código, o `.env` e as integrações ao
iniciar. Depois de mudar o código que roda na fila (jobs, notificações) ou credenciais de integração, reinicie-os
com `docker compose exec -T app php artisan queue:restart` (ou Superadmin › Painel › Visão geral › Reiniciar workers):
eles terminam o job em andamento e o Docker os sobe de novo. Recriar ou reiniciar os containers (`docker compose up -d`,
`docker compose restart queue queue-fast`) também espera o job em andamento: o `stop_grace_period` (310 s) fica acima do job
mais longo (`CompleteEnvelope`, 300 s), e o `retry_after` de `config/queue.php` (330 s), também. Depois de mudar o `.env`, reinicie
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
- O nginx do host (ou o Caddy, numa VPS só do ODSign) só encaminha ao Vite (`/@vite`, `/@id`, `/@fs`, `/node_modules`,
  `/resources` e o WebSocket `/__vite_hmr`) os pedidos com esse cookie; os outros vão ao WAF como sempre (dão 404, como antes). Sem o Vite de pé, esses pedidos dão
  502 e nada mais muda.
- `HMR_KEY` no `.env`, com 32 caracteres ou mais (`openssl rand -hex 32`); sem ela, o `vite` não sobe e ninguém usa o dev
  server. Nunca com o prefixo `VITE_`: o Vite leva essas variáveis para o navegador. Depois de trocar a chave, ponha
  a nova no lugar de `__HMR_KEY__` no nginx do host e rode `nginx -t` e `systemctl reload nginx` (com o Caddy, recrie-o:
  `docker compose --profile caddy up -d --no-deps caddy`).
- Para os clientes, as mudanças só valem depois do `npm run build`.

### Modo desenvolvimento e dados de teste
Para uma instalação de desenvolvimento, com o HMR para todos e o Mailpit (`docker-compose.dev.yml`), use
`APP_ENV=local`, `APP_DEBUG=true` e o mesmo `COMPOSE_FILE` da Opção A. Os workers seguem os do `docker-compose.yml` (`queue:work`)
e não recarregam o código sozinhos: depois de mudar o código que roda na fila,
`docker compose exec -T app php artisan queue:restart`, como acima.
```bash
docker compose up -d
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan db:seed --class=DemoSeeder   # contas, usuários, envelopes em todos os status, modelos
```
Logins do DemoSeeder (senha `password`): `superadmin@odsign.test`, `admin@demo.test` (admin), `remetente@demo.test` (remetente),
`leitor@demo.test` (visualizador), `admin@acme.test`. Envelope "Procuração para representação" usa código de acesso `1234`.
O superadmin entra com a senha, mas a área dele só abre depois de ativar a verificação em duas etapas em Configurações ›
Segurança; só no desenvolvimento, `SUPERADMIN_TWO_FACTOR=false` no `.env` dispensa.
Troca de versão pelo painel (Superadmin › Painel › Versões): instale o agente de redeploy uma vez, como root, com `scripts/install-deploy-agent.sh` (detalhes em `docs/superadmin.md`).
A pasta do projeto é montada ao vivo: o código novo atende desde o `git pull`, antes da migração. Com migração nova, a ordem é
`php artisan down --retry=60`, `git pull`, `composer install`, o build e `migrate --force`, e só então a troca pelo painel e o
`php artisan up`. Sem isso, quem usa a parte nova recebe erro por alguns minutos (11/12/2026).
Nome do host e DNS pelo painel (Superadmin › Configurações › Detalhes da VPS): instale o agente de host uma vez, como root, com `scripts/install-host-agent.sh`.

### Agentes do host e o que os containers podem alterar

Os três agentes (redeploy, host e backup) rodam como root. A CLI do Superadmin é à parte: um serviço sem privilégio, com cópia e
instalador próprios (`scripts/install-cli-agent.sh`, [`modulos/cli.md`](modulos/cli.md)). O código do projeto é montado com escrita
nos containers do PHP, então:

- os instaladores copiam o script para `/usr/local/lib/odsign/` (dono root, 0700) e a unidade do systemd roda essa
  cópia, com `ODSIGN_ROOT` apontando para o projeto. **Depois de mudar um script de `scripts/`, rode o instalador de
  novo**: até lá, o root segue executando a cópia anterior;
- nos containers, `scripts/`, `docker/` e os dois arquivos do compose são montados só para leitura (o app não consegue
  trocar o que o root executa nem o compose que o agente de redeploy sobe), e o agente sempre passa `-f` com os arquivos
  do projeto (um `COMPOSE_FILE` no `.env` não vale);
- `storage/` é compartilhado: os agentes recusam caminhos que sejam links simbólicos, só leem pedidos que sejam arquivos
  comuns, criam as respostas como arquivos novos (`mktemp` + `mv`) e guardam as travas em `/run/lock/odsign` e as cópias
  de `/etc` do agente de host em `/var/lib/odsign/host-backup`, fora do alcance do app.

Ainda fica gravável o resto do código. Montar o projeto inteiro só para leitura, com `storage/` e `bootstrap/cache/` graváveis, fecha o resto e
segue como decisão pendente (`docs/relatorios/2026-11-alinhamento.md`).
Para voltar a produção: pare o `vite` (`docker compose --profile hmr stop vite`), rode `npm run build` e use `APP_ENV=production`, `APP_DEBUG=false`.

## Servidor da produção (01/12/2026)

Desde 01/12/2026 a produção roda no servidor da Orvya Digital (Ubuntu 24.04; o endereço fica fora daqui, porque o repositório é público), ao lado do Orvya, na
pasta `/opt/odsign` (até 01/12/2026, `/root/odsign-hostinger`; o `.env` fixa `COMPOSE_PROJECT_NAME=odsign-hostinger`
para manter o volume do banco; os contêineres têm nome fixo, `odsign-prod-<serviço>`, desde 22/12/2026, e as units `odsign-*` do systemd usam `ODSIGN_ROOT=/opt/odsign`); a VPS antiga (Kinghost) ficou parada em manutenção como reserva.
O que muda em relação ao resto deste documento:

- **TLS pelo nginx do host**, que já atende o Orvya nas portas 80 e 443: o site `/etc/nginx/sites-available/10-odsign-app`
  (modelo em `docker/nginx/odsign-app.conf`, com a `HMR_KEY` do `.env` no lugar de `__HMR_KEY__`) responde só por
  `app.odsign.com.br` e `verificar.odsign.com.br` (a verificação pública, desde 02/12/2026), redireciona o HTTP com 308, põe o HSTS e o limite de 30 MB e encaminha ao WAF em `127.0.0.1:8090`
  com o IP de quem acessa em `X-ODSign-Client` e a porta de origem em `X-ODSign-Client-Port` (desde 03/12/2026, para os
  registros de acesso; o WAF repassa as duas), como o Caddy fazia. O HMR do superadmin vai ao Vite em `127.0.0.1:5173`
  pelo mesmo cookie `ods_hmr`. Mudou o arquivo: `nginx -t` e `systemctl reload nginx`.
- **CLI do Superadmin** (23/12/2026): o mesmo arquivo do nginx leva `/superadmin/cli/servidor`, e só esse endereço, ao serviço do
  terminal, fora do WAF ([`modulos/cli.md`](modulos/cli.md)).
- **Limites do envio** (22/12/2026): 25 MB por arquivo (o app confere e diz) e 30 MB no pedido inteiro, iguais no nginx do
  host, no WAF (`client_max_body_size`, `MODSEC_REQ_BODY_LIMIT`), no PHP (`docker/php/php.ini`) e no que a API informa
  (`SendingCapabilities`). Acima disso, o nginx responde 413 com o motivo: JSON em `/api/`, uma página em português nas
  telas (`@odsign_413`, também no WAF). Um pedido leva até 10.000 valores (`max_input_vars` e `MODSEC_ARGUMENTS_LIMIT`).
  O `UploadLimitsTest` confere que todos concordam. O nginx do host não muda sozinho no deploy: copie para o arquivo dele os
  dois `map $uri $odsign_413_*` e o bloco `error_page 413` do modelo, rode `nginx -t` e `systemctl reload nginx`.
- **Download lento** (23/12/2026): o WAF guarda a resposta (`proxy_buffering on`) e entrega no ritmo de quem baixa. O processo do
  PHP fica livre: sem isso, cinco pessoas baixando um documento grande numa internet lenta paravam o site.
- **Log da aplicação:** um arquivo por dia em `storage/logs`, apagado depois de 14 (`LOG_STACK=daily` e `LOG_DAILY_DAYS` no
  `.env`, 23/12/2026); as falhas podem trazer dados de pessoas. O Painel do Superadmin lê os mais novos.
- **Certificado pelo certbot** (`--cert-name odsign-app`, webroot `/var/www/html`, com os dois nomes:
  `certbot certonly --webroot -w /var/www/html --cert-name odsign-app -d app.odsign.com.br -d verificar.odsign.com.br`),
  renovado pelo `certbot.timer` do host, com o gancho que recarrega o nginx.
- **Caddy desligado** pelo `profiles: [caddy]` no `docker-compose.override.yml`; o WAF e o Vite publicam só em
  `127.0.0.1`. O `Caddyfile` fica para uma VPS só do ODSign.
- **Firewall:** o `ufw` do servidor e a unidade `odsign-docker-firewall` não são usados (as regras valeriam também para
  os containers do Orvya); nenhum serviço do ODSign publica porta fora de `127.0.0.1`. O timer `odsign-security-monitor`
  roda com `ODSIGN_HOST_FIREWALL=none` (drop-in `firewall.conf` da `odsign-security@monitor`, 01/12/2026): no lugar do
  `ufw`, confere que nenhuma porta de container do ODSign está publicada fora de `127.0.0.1`, além do ClamAV, do WAF, do
  backup e do WAL. A `odsign-verify-reboot`, que confere o `ufw`, segue desligada até ser adaptada.
- **Node do host:** o 26 LTS em `/usr/local/lib/nodejs/node26` (tarball oficial conferido pelo SHA-256), com `node`,
  `npm`, `npx` e `corepack` em `/usr/local/bin` apontando para ele (01/12/2026; antes eram links quebrados para
  `/opt/orvya-node22` e valia o Node 18 do apt, que não roda o `npm run build`). O pacote `nodejs` do apt continua
  instalado, sem uso; nenhum serviço do host nem do Orvya depende do Node do host. Para atualizar, extraia a versão
  nova ao lado e troque o link `node26`.
- ClamAV, o backup do banco (`odsign-backup-db.timer`), a varredura e a auditoria de segurança e os agentes de deploy e do
  host seguem como no resto deste documento.

### Registros de acesso (Marco Civil, 03/12/2026)

O app grava cada acesso (data e hora com fuso, IP, porta de origem, método, host, nome da rota, resposta, usuário, conta e
quem fazia o "acessar como") em `storage/logs/access/access-AAAA-MM-DD.log`, um JSON por linha, pelo middleware global
`App\Http\Middleware\RecordAccess` e o canal `access` de `config/logging.php`. Guarda `LOG_ACCESS_DAYS` dias (200,
acima dos 6 meses do art. 15 da Lei 12.965/2014) e apaga os mais antigos sozinho. Nunca grava o endereço (os links
pessoais da assinatura levam token), a consulta, o corpo, os cabeçalhos nem o navegador. Só no link curto criado no site, sem
conta, vai também o IP de quem está nele (`visitor`), porque o pedido chega pelo servidor do site. O nginx do host segue com
`access_log off` (os tokens ficariam no log dele), e o servidor embutido do contêiner `app` roda o nosso roteador
(`docker/php/server.php`, 22/12/2026): o do Laravel, sem escrever o endereço de cada pedido na saída. O log do contêiner
`app` fica em até 3 arquivos de 10 MB (`logging` no `docker-compose.yml`). O roteador vem do volume `docker/`, sem
reconstruir a imagem; o comando novo vale ao recriar o contêiner (`docker compose up -d app`), que também descarta o log
do anterior.

- **Porta de origem** (Decreto 8.771/2016, alterado pelo Decreto 12.975/2026): vem do cabeçalho `X-ODSign-Client-Port`
  posto pela borda (`$remote_port` no nginx do host, `{remote_port}` no Caddy) e repassado pelo WAF
  (`docker/waf/site.conf.template`). Na hospedagem compartilhada, sem proxy nosso, vale a porta da conexão.
- **Aplicar no servidor** (o ODSign não mexe sozinho no nginx do host): copie a linha
  `proxy_set_header X-ODSign-Client-Port $remote_port;` de `docker/nginx/odsign-app.conf` para
  `/etc/nginx/sites-available/10-odsign-app`, rode `nginx -t` e `systemctl reload nginx`, e recrie o WAF
  (`docker compose up -d --force-recreate waf`). Sem a linha no nginx, o campo `port` sai vazio, e um cliente poderia
  mandar o cabeçalho por conta própria.
- **Cabeçalhos do proxy** (22/12/2026): o app usa só o IP, o host, a porta e o protocolo (`trustProxies` em
  `bootstrap/app.php`), que o WAF preenche. O nginx do host e o WAF tiram esses e os demais `X-Forwarded-*` do que o visitante
  manda. No nginx do host, copie as linhas `proxy_set_header X-Forwarded-*` e `Forwarded` do mesmo arquivo.
- **Pedido judicial:** os registros só saem por ordem judicial (art. 15, § 3º e art. 22). Para achar os acessos de
  alguém: `grep '"user":ID' storage/logs/access/access-*.log` ou pelo IP.
- **Cópia fora do servidor:** os arquivos ficam só no disco da VPS; o backup do banco não os leva.

## Produção atual (app.odsign.com.br, 22/12/2026)

A produção roda a Opção A, com o `docker-compose.override.yml` da produção: o nginx do host na frente do WAF, e ele na
frente do serviço `app`, que é o **servidor embutido do PHP** (`php -S` com 4 workers, `PHP_CLI_SERVER_WORKERS`, o mesmo do
`artisan serve`, que lê o `.env` a cada requisição, com o roteador `docker/php/server.php`), mais PostgreSQL 19, Gotenberg, o WAHA, o agendador e a
fila, com **um** processo em 22/12/2026 e dois a partir da versão 1.6.0 (`queue` e `queue-fast`). E-mail e documentos saem pelas integrações do Superadmin (e-mail
pela Hostinger e S3 na AWS). Assets de `public/build`; o Vite só para o superadmin, pelo profile `hmr` (acima).

Os serviços PHP (`app`, filas e agendador) sobem com `init: true` (28/11/2026): o `php -S` e o `schedule:work` como
PID 1 não recolhem processos órfãos (a manutenção destacada do git, por exemplo), e os zumbis esgotavam o limite de
processos do container. O `GitRepository` também roda o
git com `maintenance.autoDetach=false`. Para conferir: `docker exec odsign-prod-app cat /sys/fs/cgroup/pids.current`
(dezenas, não milhares).

O `php -S` não é recomendado para produção (um processo por worker, sem limite de memória por requisição, sem
reciclagem de processos nem fila de conexões). **Plano para PHP-FPM** (a fazer, numa janela de manutenção):

1. Imagem com `php:8.5-fpm` (as mesmas extensões e o Tesseract do `docker/php/Dockerfile`), com
   OPcache ligado, sem o JIT (`opcache.jit=disable`, como em `docker/php/php.ini`: com ele, o PHP 8.5 erra a conta do QR Code
   do comprovante e nenhum envelope conclui), e `pm = dynamic` (comece com `pm.max_children = 12`, `pm.max_requests = 500`).
2. Serviço `app` com `php-fpm` (porta 9000 só na rede interna) e, entre ele e o WAF, um nginx interno com a raiz em
   `/var/www/html/public`, `fastcgi_pass app:9000` e os arquivos estáticos (montando `public/` só para leitura).
3. Com o OPcache, o código novo só vale depois de reiniciar o FPM (`docker compose restart app`, no agente de troca de
   versão); o `.env` segue como hoje (com o `php artisan optimize`, só depois de um novo `optimize`).
4. Teste de carga e das chamadas do app a ele mesmo (teste de webhooks, que travava com um worker só) antes de trocar.
5. Desfazer: voltar o `command` do `app` para o `php -S` e o WAF para o `app:8000`.

## Opção B — Produção (Nginx + PHP-FPM + PostgreSQL)
1. `composer install --no-dev -o` · `npm ci && npm run build`
2. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://seu-dominio`, `DB_CONNECTION=pgsql` (+ credenciais), `QUEUE_CONNECTION=database` (ou redis), `DOCUMENTS_DISK=s3` (+ `AWS_*`), SMTP real.
3. `php artisan key:generate && php artisan migrate --force --seed && php artisan optimize`
4. Nginx apontando para `public/`; HTTPS (certbot).
5. Workers de fila (systemd/supervisor), dois processos: `php artisan queue:work --queue=codes,default,slow,webhooks --tries=3` e
   `php artisan queue:work --queue=codes,default --tries=3`. Sem eles, nenhum envelope conclui, nenhum aviso sai e nenhum webhook é
   entregue. No supervisor, `stopwaitsecs` acima do job mais longo (300 s).
   Depois de atualizar o código: `php artisan queue:restart`.
6. Cron: `* * * * * cd /caminho && php artisan schedule:run >> /dev/null 2>&1` (lembretes/expiração de hora em hora; suspensão por inadimplência diária).
7. Abra `/instalar`.

Credenciais de S3, e-mail e Asaas podem ser cadastradas pelo Superadmin › Integrações (ficam cifradas no banco e têm prioridade sobre o `.env`). Webhook do Asaas: `https://seu-dominio/webhooks/asaas` com o token definido na integração.

## Opção C — Hostinger (hospedagem compartilhada)
Sem Docker nem root: `HOSTING=shared` no `.env`, o cron do hPanel chamando o agendador a cada minuto (que roda as filas,
o agente de troca de versão e o backup do banco) e os binários na pasta do usuário. Passo a passo, scripts
(`scripts/hostinger/`) e o que muda em cada módulo: `docs/hostinger.md`.

## Site público e central de ajuda (fora deste app)

O site e a central de ajuda (os dois na Hostinger) ficam fora deste repositório, e o site consome a API pública do app
(`docs/site-e-ajuda.md`). Aqui só é preciso:

1. `.env`: `SITE_DOMAIN` e `DOCS_DOMAIN` (os domínios do site e da central; para o app não apontar para a central, `DOCS_DOMAIN=` vazio ou sem a
   linha, que é o padrão de `config/site.php`) e `SITE_API_KEY` (`openssl rand -hex 32`; a
   mesma chave vai na configuração do site). Depois, `php artisan config:clear` e `optimize`, e reinicie `queue`,
   `queue-fast` e `scheduler`.
2. Prestador nos documentos legais do site e no rodapé dos e-mails: `LEGAL_COMPANY`, `LEGAL_CNPJ`, `LEGAL_ADDRESS`,
   `LEGAL_DPO_NAME` e `LEGAL_DPO_EMAIL` (`config/legal.php`, `App\Support\LegalInfo`). Sem razão social e CNPJ, valem os
   do certificado do selo ICP-Brasil ativo. Preencha o encarregado (DPO): a LGPD exige nome e contato públicos.

### Domínio curto (ods.li, 25/12/2026)

Os links que o app manda e os da página Links curtos ([`modulos/links-curtos.md`](modulos/links-curtos.md)) respondem em `ods.li`, no mesmo
app, pelo mesmo WAF. Sem o `SHORT_DOMAIN`, nada disto existe e os links saem em `APP_URL/s/{token}`, que vale para sempre. A verificação do
documento continua em `verificar.odsign.com.br/{sha256}`.

O bloco do nginx fica num arquivo só dele (`docker/nginx/odsign-curto.conf`), com certificado próprio: assim, um problema do domínio curto nunca
impede o nginx de abrir o app nem trava a renovação do certificado dele. Na ordem:

1. **DNS:** `ods.li` (registro A) apontando para a VPS e `www.ods.li` como CNAME dele. Sem AAAA, como o `app.`. O domínio não manda
   e-mail: TXT `v=spf1 -all` na raiz e `v=DMARC1; p=reject` em `_dmarc`.
2. **Só o HTTP**, para o certbot conferir o domínio:

   ```bash
   cd /opt/odsign && sed '/^# HTTPS/,$d' docker/nginx/odsign-curto.conf > /etc/nginx/sites-available/11-odsign-curto && ln -sfn ../sites-available/11-odsign-curto /etc/nginx/sites-enabled/11-odsign-curto && nginx -t && systemctl reload nginx
   ```

3. **Certificado**, renovado pelo mesmo `certbot.timer`:

   ```bash
   certbot certonly --webroot -w /var/www/html --cert-name ods-li -d ods.li -d www.ods.li
   ```

4. **O arquivo inteiro:**

   ```bash
   cd /opt/odsign && cp docker/nginx/odsign-curto.conf /etc/nginx/sites-available/11-odsign-curto && nginx -t && systemctl reload nginx
   ```

5. **`.env`:** `SHORT_DOMAIN=ods.li`; depois, `php artisan optimize` no contêiner `app` e reinicie `queue`, `queue-fast` e `scheduler`, que
   montam os links dos avisos.
6. **WAF e monitor:** recrie o WAF (`docker compose up -d --force-recreate waf`), que ganhou a exceção do endereço encurtado, e copie de novo o
   `security-monitor.sh` (comando em Segurança do servidor, abaixo): com o `SHORT_DOMAIN`, ele confere o domínio a cada 5 minutos
   e avisa a equipe quando ele para (`short_domain`).

Se o `nginx -t` falhar em 2 ou 4, o nginx segue com a configuração anterior: apague o link
(`rm /etc/nginx/sites-enabled/11-odsign-curto`) antes de qualquer outro `reload`. Para conferir: `https://ods.li/` leva ao site,
`https://ods.li/robots.txt` responde 200 e `https://ods.li/nao-existe` mostra a página Link não encontrado (404). Os links do app só passam a
sair pelo domínio com o interruptor de Superadmin › Configurações gerais.

### Verificação pública (verificar.odsign.com.br, 02/12/2026)

A página de verificação (hash, código curto ou envio do PDF) responde no subdomínio próprio (`routes/verify.php`, rotas
`verify.show` e `verify.check`): é o endereço do QR e do texto da trilha e do comprovante, do rodapé da assinatura, do
pacote de provas e dos links do app; o site, os termos e a privacidade leem o mesmo endereço em `links.verify_url` da
API pública. Os endereços antigos (`APP_URL/verificar` e `APP_URL/verificar/{hash}`, impressos nos PDFs já emitidos)
redirecionam com 301 para o subdomínio, com o mesmo hash ou código. No subdomínio, qualquer outro caminho vai ao mesmo
caminho no `APP_URL` (nenhuma tela do app abre ali) e o `robots.txt` libera a página; o resultado de cada hash segue
com `noindex`.

1. DNS: `verificar.odsign.com.br` (registro A) apontando para a VPS.
2. nginx do host com o nome no `server_name` (`docker/nginx/odsign-app.conf`) e o certificado com os dois nomes (acima).
3. `.env`: `VERIFY_DOMAIN=verificar.odsign.com.br` (o padrão de `config/site.php`; vazio, a verificação volta para
   `APP_URL/verificar`). Só preencha com o certificado emitido, para nenhum PDF sair com um endereço que ainda não abre.
4. `php artisan optimize` e `npm run build` (os links do app passam a apontar para o subdomínio).

### Login

Entrar, cadastro e recuperação de senha ficam no próprio app (`routes/auth.php`). O endereço próprio do login
(`secure.odsign.com.br`, `AUTH_DOMAIN`) foi removido em 26/11/2026; o `/entrar` antigo leva ao `/login`. Decisões e
regras em `docs/estrategia-login.md`.

- Continuar com o Google: cliente OAuth em Superadmin › Integrações › Google (`docs/integracoes/google.md`), com o
  retorno em `https://app.odsign.com.br/google/retorno`. Código por SMS para entrar: ligue a ação **Código para
  entrar** em Superadmin › SMS.

## Firewall e fail2ban (só numa VPS só do ODSign)

O servidor atual não usa estas regras ("Servidor da produção", acima). Na VPS antiga, desde 17/11/2026 havia o firewall do host (ufw), só com 22, 80 e 443 (TCP e UDP, para o HTTP/3), e o fail2ban no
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
npm run e2e             # testes de navegador (tests/Browser), num Chrome de verdade
```

Os testes de navegador sobem o app sozinhos: compilam o front, criam um SQLite e uma pasta de arquivos em
`tests/Browser/.app` (`app.php`, com uma conta e pessoas fictícias) e ligam o servidor do PHP como o da produção, em
`127.0.0.1:8190`. O banco, os arquivos, o e-mail e as filas são próprios (`env.mjs`, acima do `.env`), e o navegador não faz
nenhum pedido para fora (`support.ts` recusa e acusa); o teste também falha se a página deixar erro no console. No CI, rodam no
pull request e na `main` (`web.yml`). O navegador é o do Playwright (`npx playwright install chromium`), o da nuvem ou o de
`E2E_CHROME`; o PHP, o de `E2E_PHP` ou o 8.5 instalado (o SQLite com vários processos precisa do PHP 8.4 em diante). Sem
recompilar o front: `E2E_BUILD=0`, com o `public/build` já feito.
Um teste só: `npm run e2e -- leitor.spec.ts -g "fax"`.

## Política de senha
Mínimo de 6 caracteres, sem outras regras — decisão de produto (backend `Password::defaults()` + `resources/js/lib/validation.ts`).

## Segurança do servidor de app.odsign.com.br

O nginx do host termina o HTTPS e encaminha as requisições ao serviço interno `waf`, que usa ModSecurity e OWASP Core Rule Set; nenhum serviço do ODSign publica porta fora de `127.0.0.1`. Numa VPS só do ODSign, esse papel é do Caddy, com o UFW (80/TCP, 443/TCP, 443/UDP e o SSH) e a unidade `odsign-docker-firewall.service`, que aplica as restrições de publicação aos contêineres na cadeia `DOCKER-USER`. Só o proxy público define o endereço de cliente usado para limitar pedidos de login e recuperação de senha.

A imagem do WAF é fixada pelo digest em `docker-compose.override.yml`. Para validar uma atualização, teste o serviço interno, o acesso normal a `/login` e a resposta 403 de `GET /up` com o cabeçalho `X-ODSign-WAF-Check: verify-block`. O acesso normal a `/up` deve responder 200. Exclusões do CRS ficam em `docker/waf/odsign-exclusions-before.conf` (montado como plugin "-before" do CRS; aplicar com `docker compose up -d waf`); hoje Superadmin › Integrações (27/11/2026: os nomes `json.credentials.*` disparavam a 930120 e todo salvar dava 403, e os campos de segredo, senhas, chaves e tokens, não passam pelo CRS) e Superadmin › Painel › Versões › Alterar versão e fazer redeploy e o gerar texto (30/11/2026, regra 11020: só os campos de prosa livre `notes` e `changes`, que citam arquivos, comandos e código, saem do CRS; a versão segue conferida); e o arquivo de conversões do Google Ads (05/12/2026, regra 11030: o robô da importação programada faz GET em `/conversoes/{destino}.csv` com `Content-Type: text/csv`, que a 920420 recusava com 403; só essa regra, só GET e só esse caminho); e o que a pessoa digita ou envia (22/12/2026, regras 11040 a 11060): a assinatura, que chega como imagem em base64 e era sempre recusada; o texto livre (assunto, mensagem, motivo, campo preenchido, descrição) e a senha; o nome do arquivo com apóstrofo, ponto e vírgula ou igual; o nome solto de um comando em qualquer campo ("São Paulo/SP" no começo da linha, "DF Engenharia"); e os eventos dos provedores, que o app confere pela assinatura ou pela chave. O limite de valores por pedido (`MODSEC_ARGUMENTS_LIMIT`, 10.000, o mesmo `max_input_vars` do PHP) comporta um envelope com 50 pessoas; acima dele, o WAF responde 400, e o app, 422 (`CompleteForm`), porque o PHP cortaria o resto sem avisar.

`python3 docker/waf/teste.py` (no CI e em qualquer máquina com Docker) sobe a mesma imagem com as mesmas variáveis e regras na frente de um servidor de mentira e manda quase 2.000 pedidos fictícios das telas, dos aplicativos, da API e dos provedores: falha se algum for barrado, dizendo a regra, ou se um ataque de exemplo passar. Rode ao mudar as exclusões, ao atualizar a imagem do WAF e ao criar um campo de texto livre, senha, imagem ou arquivo (inclua o pedido novo nele). Depois de mudar o arquivo de exclusões ou as variáveis, recrie o contêiner (`docker compose up -d --force-recreate waf`): o Git troca o arquivo, e o contêiner continuaria lendo o antigo. Aplique mudanças de configuração do Caddy com `caddy validate` e `caddy reload` no container.

O ClamAV atualiza as assinaturas via `clamav-freshclam`. O serviço web recebe o socket de `clamav-daemon` em `CLAMAV_SOCKET` na VPS. O middleware verifica uploads multipart e imagens de assinatura e rubrica recebidas em base64. Se detectar uma ameaça, recusa o envio com 422. Se o serviço de verificação falhar, responde 503. O timer `odsign-security-scan.timer` confere diariamente os arquivos em `storage/app`.

O Ubuntu instala correções de segurança pelo `unattended-upgrades`. O timer `odsign-security-audit.timer` executa as auditorias do Composer e do npm toda segunda-feira. As mudanças de dependências passam pelos testes antes da publicação.

Consulte o sino do Superadmin com acesso ao módulo Sistema para falhas repetidas de senha no aplicativo, novas permissões administrativas e alertas da VPS. No Painel, **Filas** fica com falha quando um trabalho pronto espera há 10 minutos ou mais em qualquer uma delas (o texto diz qual), e **Agendador**, quando ele não roda há 5 (`SystemInfo`). O mesmo teste, `php artisan system:check`, roda fora do app, no timer abaixo, porque um agendador parado não avisa que parou. De hora em hora, `system:prune` apaga o cache vencido, as falhas da fila com mais de 30 dias, os links de senha vencidos e o que um processo interrompido deixou na pasta temporária há mais de 3 horas (cópias de documentos, as fotos que o DomPDF e o TCPDF abrem para montar os PDFs e os envios recebidos pela metade); os quatro serviços do PHP dividem o mesmo `/tmp` (volume `temporarios`), porque a limpeza roda no do agendador.

O S3 tem limite de espera (`IntegrationConfigurator::S3_HTTP`): 5 s para conectar e 10 s de transferência parada, com uma nova tentativa; depois, a tela diz que o armazenamento está fora do ar e o resto do site segue.

A verificação da VPS roda a cada cinco minutos por `odsign-security-monitor.timer` e também grava alertas no journal com o identificador `odsign-security`. O timer roda uma cópia do script: depois de mudar `scripts/security-monitor.sh`, ou de voltar a uma versão anterior, copie de novo (`install -o root -g root -m 0700 scripts/security-monitor.sh /usr/local/lib/odsign/security-monitor.sh`). O aviso que o app não aceita fica no journal e é repetido na vez seguinte, sem parar a conferência. Em manutenção, a fila e o agendador não trabalham: passados 5 minutos, o aviso de que eles pararam é esperado. Os relatórios da auditoria e da varredura local ficam em `/var/lib/odsign-security`, acessível ao root.
