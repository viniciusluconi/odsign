# ODSign na Hostinger (hospedagem compartilhada)

O mesmo app da VPS, com todos os módulos, numa hospedagem compartilhada da Hostinger (plano Business/Unlimited: PHP
8.3, MySQL, SSH, cron e SSL), sem Docker e sem root. Liga com `HOSTING=shared` no `.env` (`config/hosting.php`,
`App\Support\Hosting`); sem ela, tudo segue como na VPS (`docs/instalacao.md`). Nenhuma instância foi instalada até 22/12/2026: o código e os scripts estão prontos e testados, e a
primeira ficaria em `odsign.io` (a conta, o servidor e o acesso ficam no hPanel).

## O que muda em relação à VPS

| Peça | VPS (docker compose) | Hostinger (`HOSTING=shared`) |
|---|---|---|
| Servidor web e HTTPS | nginx do host e WAF (`docker/nginx/odsign-app.conf`), ou o Caddy numa VPS só do ODSign | LiteSpeed com o `public/.htaccess` (HSTS, arquivos ocultos bloqueados, cache longo de CSS/JS) e o SSL do hPanel |
| PHP | `php -S` no container `app` | PHP 8.3 do painel; linha de comando em `HOSTING_PHP_BIN` (ex.: `/opt/alt/php83/usr/bin/php`), usado pelo app para chamar o artisan |
| Filas `codes`, `default`, `slow` e `webhooks` (`App\Support\Queues`) | container `queue` (`codes,default,slow,webhooks`, nessa prioridade, `queue:work` permanente) | o agendador roda `queue:work --max-time=55` a cada minuto: dois workers da `codes` (códigos por SMS) e da `default` (e-mails, WhatsApp, SMS, push) e um da `slow` (selo, carimbo, lotes) e, com ela vazia, da `webhooks`, cada um sem sobrepor a execução anterior (`withoutOverlapping`). Entre um ciclo e outro, o job espera poucos segundos |
| Agendador | container `scheduler` (`schedule:work`) | cron do hPanel a cada minuto: `php artisan schedule:run` |
| Banco | PostgreSQL 19 no container | MySQL da Hostinger (`localhost`, nome e usuário com o prefixo da conta) |
| Troca de versão (Superadmin › Painel › Versões) | `scripts/deploy-agent.sh` (root, systemd, recria os containers) | `scripts/hostinger/agent.sh`, pelo agendador: `composer install`, build do frontend (com o Node configurado), migrações, `optimize` e `queue:restart`, no mesmo protocolo de pedidos e status; volta a versão em falha |
| Nome do host e DNS (Configurações › Detalhes da VPS) | `scripts/host-agent.sh` (root) | da Hostinger: a tela fica só para leitura e os pedidos são recusados |
| Backup do banco | `scripts/backup-db.sh` pelo timer da VPS (destino em `docs/backup.md`) | `scripts/hostinger/backup-db.sh`, pelo agendador às 06:00 UTC: dump conferido e cópia do `.env` em `~/odsign-backups` (14 dias), levados também pelos backups da própria Hostinger |
| qpdf | pacote do sistema | binário oficial em `~/.local/opt/qpdf` (`QPDF_BINARY`). Com o qpdf 7 do EL8, PDF com campos ou anotações é recusado no envio, com o que fazer (`docs/modulos/provas-do-envelope.md`) |
| Ghostscript (espaço em branco para as rubricas) | pacote do sistema | opcional (`GHOSTSCRIPT_BINARY`): sem ele, as rubricas saem na margem direita sem conferir o conteúdo |
| DOCX, ODT, RTF e TXT → PDF | Gotenberg (container) | LibreOffice na pasta do usuário (`LIBREOFFICE_BINARY`, com `--libreoffice`) ou um Gotenberg externo (`GOTENBERG_URL`) |
| OCR do documento pessoal | Tesseract (pacote) | opcional (`TESSERACT_BINARY`): sem ele, a selfie com documento segue igual (o OCR só registra o tipo do documento quando lê) |
| Domínios (`app.` e `verificar.`) | nginx do host, com os dois nomes | um site ou subdomínio no hPanel por domínio, com o `public_html` apontando para a mesma pasta `public` (ver abaixo) |

Funções que dependem de `proc_open`/`exec` (qpdf, openssl das provas, filas, build) precisam delas ligadas no PHP
do painel; o `install.sh` avisa se faltar alguma.

## Estrutura no servidor

```text
~/odsign/                       o app (repositório git, como na VPS), com .env (0600) e storage/
~/domains/odsign.io/public_html → ~/odsign/public (link; com --docroot copy, um index.php que carrega o app)
~/.local/bin/composer.phar      composer (HOSTING_COMPOSER_BIN)
~/.local/opt/qpdf, node, libreoffice   binários (QPDF_BINARY, HOSTING_NODE_BIN, LIBREOFFICE_BINARY)
~/odsign-backups/               dumps do banco, cópias do .env, o public_html anterior e a pasta anterior do app
```

## Instalação

1. **Banco**: hPanel › Bancos de dados › Gerenciamento (ou a API, `POST /api/hosting/v1/accounts/{usuário}/databases`):
   banco e usuário (a Hostinger põe o usuário da conta como prefixo), senha forte só com letras e números. O app conecta em
   `localhost`.
2. **PHP**: hPanel › Avançado › Configuração do PHP › versão 8.3. As extensões que o `install.sh` confere (pdo_mysql,
   gd, intl, zip, bcmath, mbstring, fileinfo, dom, xml, curl, openssl) vêm ligadas por padrão. Em Opções do PHP, ponha
   `max_input_vars` em 10000: no padrão (1.000), um envio de 50 pessoas com campos pela API volta com 422 (`CompleteForm`).
   Deixe o JIT do OPcache desligado (o padrão): com ele, o QR Code do comprovante falha e nenhum envelope conclui.
3. **Pacote**: `bash scripts/hostinger/build-release.sh` (aqui ou no GitHub Actions) gera
   `dist/odsign-hostinger.tar.gz` com o código, o `.git`, o `vendor` e o `public/build`.
4. **`.env` inicial**: copie `scripts/hostinger/env.example`, preencha `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   e o `APP_URL` (a `APP_KEY` é gerada na instalação). Guarde fora do servidor uma cópia da `APP_KEY` depois de gerada.
5. **No servidor**, pelo SSH (usuário, endereço e porta em hPanel › Avançado › Acesso SSH):

   ```bash
   bash install.sh --package odsign-hostinger.tar.gz --env env-inicial --domain odsign.io --node
   ```

   `--node` instala o Node.js 22 (build na troca de versão) e
   `--libreoffice` o LibreOffice (cerca de 600 MB; sem ele, use `GOTENBERG_URL` ou envie PDF). O script mostra no fim a
   linha do cron.
6. **Cron** (hPanel › Avançado › Cron Jobs, a cada minuto, ou a API `POST .../cron-jobs`):

   ```text
   /opt/alt/php83/usr/bin/php /home/<usuário>/odsign/artisan schedule:run >> /dev/null 2>&1
   ```

7. Abra `https://odsign.io/instalar`, crie a empresa e o Superadmin e configure as integrações (e-mail pelo SMTP da
   Hostinger, S3 ou documentos no próprio servidor com `DOCUMENTS_DISK=local`, Asaas, WhatsApp, SMS, Google e
   GitHub). Webhooks dos provedores apontam para o novo endereço (ex.: `https://odsign.io/webhooks/asaas`).

## Atualização

- **Pelo painel**, como na VPS: Superadmin › Painel › Versões › **Alterar versão**; o agente da hospedagem faz o
  resto no minuto seguinte. **Verificar GitHub** busca o remoto e mostra se o servidor está atrás, à frente ou em dia;
  com `RELEASE_REQUIRE_GIT=true`, a troca só é aceita com a árvore limpa e em dia com o `origin`. O commit, o push e o
  pull são feitos no servidor, pelo SSH. Depois de um pull, use Alterar versão para o composer, o build e as migrações.
- O build roda com poucas threads (`RAYON_NUM_THREADS`, `TOKIO_WORKER_THREADS`, `UV_THREADPOOL_SIZE` em
  `scripts/hostinger/lib.sh` e `Hosting::nodeEnv`): o rolldown do Vite abre uma thread por CPU do servidor, e as
  threads contam no limite de processos da conta (120). Sem isso, o build aborta com "The global thread pool has not
  been initialized" e a troca de versão volta para a anterior.
- O token de Integrações › GitHub precisa incluir o repositório do servidor com
  Contents de leitura (o painel só faz o fetch); sem ele, o GitHub responde 403 até no fetch.
- **Pelo GitHub Actions** (`.github/workflows/hostinger.yml`): monta o pacote e roda o `install.sh` pelo SSH, mantendo
  `.env`, `storage/` e `node_modules` (a pasta anterior fica em `~/odsign-backups/app-<data>`). Precisa dos secrets
  `HOSTINGER_SSH_HOST`, `HOSTINGER_SSH_PORT`, `HOSTINGER_SSH_USER`, `HOSTINGER_HOST_KEY` (a impressão digital ED25519 do
  servidor, conferida antes de conectar) e `HOSTINGER_SSH_PASSWORD` (ou `HOSTINGER_SSH_KEY`), todos do hPanel › Avançado ›
  Acesso SSH. Nenhum fica no arquivo, porque o repositório é público: sem eles, o fluxo para no início e diz o que falta.
  Dispara à mão ou por uma tag `hostinger-*`. Como troca o código pelo do commit, não use com alterações locais pendentes
  (commits sem push).

## Domínios da verificação e dos links curtos

Cada domínio a mais é um site (ou subdomínio) do hPanel com o `public_html` apontando para a mesma `~/odsign/public`
(`ln -sfn ~/odsign/public ~/domains/<domínio>/public_html`) e SSL ligado. Depois, preencha no `.env` e rode
`php artisan config:clear && php artisan optimize`:

- `SHORT_DOMAIN` (ex.: `ods.li`): o domínio curto dos links (`routes/short.php`, [`modulos/links-curtos.md`](modulos/links-curtos.md)). O
  `public/.htaccess` leva o `www.ods.li` ao `ods.li` e deixa todo endereço dele chegar ao app;
- `VERIFY_DOMAIN` (ex.: `verificar.odsign.com.br`): verificação pública no subdomínio próprio (`routes/verify.php`); o
  `APP_URL/verificar` antigo redireciona para lá. Vazio (o padrão do `scripts/hostinger/env.example`), a verificação
  fica em `APP_URL/verificar`.

Criar um subdomínio no hPanel cria o registro DNS dele na zona da Hostinger: não crie `app.` de um domínio
que aponta para a VPS sem antes migrar os dados.

## Limites conhecidos

- Os workers vivem até ~1 minuto: um job criado logo depois do fim de um ciclo espera o início do próximo (poucos
  segundos). Jobs longos (selo do comprovante, até 180 s) ficam na fila `slow` e não seguram os avisos da `default`.
- O que a pessoa espera na tela não passa pela fila: códigos por e-mail, WhatsApp e SMS e os links de senha, convite e
  troca de e-mail (`Notifier::plainNow`). A conclusão do envelope (PDF final, selo e comprovante, ~4 s aqui) é o job
  `CompleteEnvelope`, na `default`, que tem dois workers: a página mostra "Finalizando o documento…" até ficar pronto, e
  um envelope demorado ocupa um deles só (`docs/modulos/provas-do-envelope.md` › Conclusão pela fila).
- O LibreOffice guarda o perfil em `storage/app/libreoffice/perfil` depois da primeira conversão e o copia nas
  seguintes (cerca de 3 s por DOCX).
- Sem `pcntl` no PHP de linha de comando, o tempo limite por job não é forçado pelo worker (o `max_execution_time` da
  hospedagem não vale no terminal); os jobs têm tempos limite próprios nas chamadas externas.
- A CDN da Hostinger fica na frente do domínio quando ligada no hPanel: o app já confia nos cabeçalhos de proxy
  (`trustProxies`), e as respostas do app saem com `Cache-Control: private`.
- O backup externo (S3 só de escrita) da VPS não tem par aqui: os dumps ficam na conta e nos backups da Hostinger.
