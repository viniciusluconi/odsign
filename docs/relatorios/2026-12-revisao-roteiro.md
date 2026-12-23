# Roteiro do servidor: revisão de 12/2026 (versão 1.6.0)

Para a sessão que tem acesso à produção. O repositório é privado desde 23/12/2026. Se um dia voltar a ser público, este arquivo sai dele antes: aqui há detalhes do servidor.

Cada passo diz o que fazer, o comando, como conferir e como voltar. Nenhum passo altera, refaz ou apaga documento já assinado.

- Todos os comandos rodam no servidor, como root, dentro de `/opt/odsign`.
- `/opt/odsign` é montado ao vivo: mudar um arquivo ali muda o app na hora. Por isso tudo é preparado antes em outra pasta.
- Escolha um horário calmo. A troca deixa o app em "atualização" por uns 3 a 5 minutos.

**Ordem:** 1 GitHub → 2 fotografia do antes → 3 publicação → 4 uma vez, depois de publicar → 5 perguntas que só a produção responde → 6 Libredesk → 7 site → 8 textos legais → 9 aparelhos de verdade → 10 apps → 11 primeira semana.

---

## 1. GitHub

### 1.1 Repositório privado e Actions desligado: já feitos pelo dono em 23/12/2026
- **Conferir:** `gh api repos/viniciusluconi/odsign --jq .visibility` responde `private`.
- **Custo:** em repositório privado, o GitHub Actions gasta minutos. Ele ficou desligado, e nada aqui depende dele: os testes rodaram fora do GitHub. Religue só para publicar os apps (passo 10) e desligue de novo.

### 1.2 Aceitar as mudanças
- **Fazer (caminho simples):** aceitar só o último PR, o **32**, com **Create a merge commit**. Ele contém todos os outros, com os conflitos já resolvidos, e os outros aparecem como aceitos sozinhos.
- **Nunca** use *Squash* nem *Rebase*: os outros PRs deixariam de ser reconhecidos.
- **Em três etapas, se preferir:** o 30 (correções), depois o 31 (falhas de segurança que ainda estão no ar) e depois o 32 (as decisões aprovadas). Não pare no 30: o 31 é o mais urgente dos três.
- Os PRs não mostram os testes em verde porque o Actions está desligado. O resultado local está escrito em cada um.
- **Voltar:** botão **Revert** no PR aceito. A volta no servidor é o passo 3.8.

### 1.3 Pacote de segurança
Agora é o **PR 31**. O arquivo `odsign-reservado.patch` é só uma cópia de reserva do mesmo conteúdo e não precisa ser aplicado.

### 1.4 Proteger a `main` e ligar os alertas
- **Fazer:** Settings › Branches › regra para `main`: exigir pull request. **Não exija testes** enquanto o Actions estiver desligado: nenhum PR poderia ser aceito. Em Settings › Code security: ligar **Dependabot alerts**, que não tem custo.
- **Plano do GitHub:** no gratuito, a proteção não vale em repositório privado. Ou assine o Pro, ou fique só com a regra combinada.
- **Atenção:** a troca de versão faz commit na `main` direto do servidor (`docs/superadmin.md`). Deixe essa conta como exceção ou passe a usar um PR.

### 1.5 Fechar o acesso ao servidor
O endereço do servidor, o usuário e o fato de ele aceitar senha estiveram públicos no repositório. Ele ficou privado depois, mas isso não apaga o que já foi lido. Faça no mesmo dia, avisando quem cuida do Orvya, que usa a mesma máquina.

1. **Cadastrar a chave** de cada pessoa que entra (no computador dela): `ssh-copy-id root@SERVIDOR`. **Conferir:** entrar por outra janela sem digitar senha. Não feche a sessão atual.
2. **Desligar a senha**, só depois de todas as chaves funcionarem:

```bash
printf 'PasswordAuthentication no\nPermitRootLogin prohibit-password\n' > /etc/ssh/sshd_config.d/00-somente-chave.conf && sshd -t && systemctl reload ssh
```

   **Conferir:** `ssh -o PubkeyAuthentication=no root@SERVIDOR` é recusado. **Voltar:** apagar o arquivo e recarregar, pela sessão aberta ou pelo console do provedor.
3. **Trocar a chave da conta de serviço do Firebase:** Google Cloud › IAM › Contas de serviço › `firebase-adminsdk` › Chaves › criar uma nova; colar em Superadmin › Integrações (push) ou trocar o arquivo indicado em `FCM_SERVICE_ACCOUNT_PATH`. **Conferir:** `docker compose exec app php artisan firebase:check`. Só então apagar a chave antiga.
4. **Segundo fator** nos painéis: AWS, GitHub, Hostinger, Meta, Asaas, Google Cloud, Apple e registro do domínio.

---

## 2. Fotografia do antes (só leitura)

Rode **antes** de publicar e guarde o resultado fora do servidor.

### 2.1 O estado de hoje

```bash
cd /opt/odsign && git status --short && git rev-parse --short HEAD && grep -E '^(APP_VERSION|DOCS_DOMAIN|DB_QUEUE_RETRY_AFTER|COMPOSE_)' .env && docker compose ps && ls bootstrap/cache
```

```bash
docker compose exec -T -u postgres postgres psql -d odsign -Atc 'select count(*) from envelopes where certificate_path is not null'
```

- **Conferir:** `git status` vazio e o commit `1829e2fc`. O segundo número diz quanto a migração `400001` vai demorar. Se houver arquivo mudado, pare e veja o que é antes de continuar. Se `bootstrap/cache` tiver `config.php` ou `routes-v7.php`, o servidor usa o cache de rotas: rode também `php artisan optimize` no fim do 3.3.
- **Se `DOCS_DOMAIN` não aparecer:** o padrão mudou de `ajuda.odsign.com.br` para vazio, e os links da central sumiriam já na publicação, antes da parte 6. O 3.1 grava a linha com o valor de hoje.

### 2.2 Documentos concluídos que podem ter perdido conteúdo (item 7.1)
- **O que é:** `docs/relatorios/2026-12-revisao-conferir-documentos.php`. Só lê. Olha os envelopes concluídos e em curso, os modelos e os rascunhos. Mostra o número do envelope, a data e o que achou (campo preenchido, anotação, camada escondida, assinatura digital anterior, arquivo cortado). Não mostra nome nem conteúdo. Copie o arquivo para `/root/`, e não para `/opt/odsign`: um arquivo solto ali impede a troca de versão pelo painel.

```bash
docker compose exec -T app php < /root/conferir-documentos.php > /root/documentos-antes.txt; tail -12 /root/documentos-antes.txt
```

- **Conferir:** a última parte traz o total por tipo.
- **Voltar:** nada a desfazer. Depois de usar, apague o arquivo de `/root/`.
- **Depois:** leve a lista ao dono. Decisão 6, já aprovada: nenhum documento concluído é refeito, e quem foi afetado recebe a oferta de um novo envio.
- **Rascunho com achado:** depois da publicação, peça a quem criou para excluir o arquivo e enviá-lo de novo no rascunho. **Modelo** não precisa: o envelope feito dele já nasce certo.

### 2.3 Rubricas de muita gente, antes de 22/12/2026
Abra o banco só para leitura:

```bash
docker compose exec -u postgres -e PGOPTIONS='-c default_transaction_read_only=on' postgres psql -d odsign
```

```sql
select e.id, e.completed_at, count(*) filter (where r.initials) as rubricam
from envelopes e join recipients r on r.envelope_id = e.id
where e.status = 'completed' and e.completed_at < '2026-12-22 15:00'
group by 1, 2 having count(*) filter (where r.initials) >= 3 order by 2;
```

- **Depois:** abra cada um e veja se a rubrica caiu sobre o texto. Também vai na lista.

### 2.4 Cobrança: o que pode estar errado hoje
Rode as consultas do anexo A, de 1 a 9, e guarde. Elas acham quem pagou e não recebeu o plano, quem cancelou e ainda é cobrado e cobranças sem assinatura.

- **Guarde a 9 com cuidado:** depois de publicar, a falha com mais de 30 dias some sozinha em até uma hora, e com ela o número da assinatura que ainda cobra no Asaas.

### 2.5 Segurança: sinais de uso das falhas
Rode as consultas do anexo B. O esperado é nenhuma linha.

### 2.6 Quem vai receber convite na primeira hora
Rode a consulta 5 do anexo C. São envelopes em curso parados: a pessoa da vez nunca recebeu o convite. A versão nova chama essas pessoas sozinha na primeira hora cheia.

- **Conferir:** se algum já não interessa, anule na tela antes de publicar. O esperado é nenhuma linha, ou muito poucas.

### 2.7 Integrações que mandam campos que a API passa a recusar
Rode a consulta 6 do anexo C. A API nova responde `422`, com o motivo, a três coisas que a antiga aceitava calada: campo numa página que o documento não tem, campo com o canto fora da folha e campo de um tipo que nunca esteve no contrato. Os dois primeiros nem apareciam para quem assinava.

- **Conferir:** o esperado é nenhuma linha. Se aparecer uma conta com data recente, avise o responsável pela integração antes de publicar.

### 2.8 Recusas de documento pessoal, antes da troca
Rode o comando do 5.3 agora e guarde. É com esse número que a primeira semana vai ser comparada.

---

## 3. Publicação

### 3.1 Preparar numa pasta à parte (não muda nada no ar)
Se o 2.1 não mostrou a linha `DOCS_DOMAIN`, grave o valor que já vale hoje (se ela existir, o comando não faz nada):

```bash
cd /opt/odsign && { grep -q '^DOCS_DOMAIN=' .env || printf '\nDOCS_DOMAIN=ajuda.odsign.com.br\n' >> .env; } && grep '^DOCS_DOMAIN=' .env
```

```bash
cd /opt/odsign && git fetch origin && git worktree add /opt/odsign-novo origin/main && cp -p .env /opt/odsign-novo/.env && sed -i 's/^APP_VERSION=.*/APP_VERSION=1.6.0/' /opt/odsign-novo/.env
```

```bash
cd /opt/odsign-novo && docker compose build --pull app
```

```bash
docker run --rm -v /opt/odsign-novo:/var/www/html -w /var/www/html odsign-php:1.6.0 composer install --no-interaction --prefer-dist --optimize-autoloader
```

```bash
cd /opt/odsign-novo && npm ci && npm run build
```

- **Conferir:** a imagem `odsign-php:1.6.0` existe, e o PHP dela está sem o JIT e com os limites novos:

```bash
docker run --rm odsign-php:1.6.0 php -r 'foreach (["opcache.jit", "upload_max_filesize", "post_max_size", "max_input_vars", "memory_limit"] as $k) echo $k, " = ", ini_get($k), PHP_EOL;'
```

  Esperado: `disable`, `30M`, `30M`, `10000`, `512M`. **Nunca ligue o JIT**: com ele, o PHP 8.5 erra o QR Code e nenhum envelope conclui.
- **Voltar:** `git worktree remove --force /opt/odsign-novo`.

### 3.2 Backup

```bash
systemctl start odsign-backup-db.service && cat /opt/odsign/storage/app/backup/last-success
```

```bash
mkdir -p /opt/odsign-volta && cp -a /opt/odsign/vendor /opt/odsign-volta/vendor && cp -a /opt/odsign/public/build /opt/odsign-volta/build && cp -p /opt/odsign/.env /opt/odsign-volta/.env
```

- **Conferir:** `last-success` com a hora de agora. Sem isso, não siga: uma das migrações (`900010`) apaga segredos do registro de atividades e não tem volta.

### 3.3 Trocar (app em atualização, 3 a 5 minutos)
Cada linha é um passo.

- **Se uma falhar antes de o `git merge` terminar:** o código ainda é o antigo. Basta religar tudo:

```bash
cd /opt/odsign && docker compose up -d && docker compose exec -T app php artisan up
```

- **Se falhar depois do `git merge`:** pare e vá ao 3.8.

Antes de começar, veja se há um envio em massa andando:

```bash
cd /opt/odsign && docker compose exec -T -u postgres postgres psql -d odsign -c "select id, total, sent, created_at from envelope_batches where status in ('pending','processing') order by created_at"
```

Se houver um de hoje com o número `sent` subindo, espere ele acabar. Os parados há mais de um dia não atrapalham (parte 5).

```bash
cd /opt/odsign && docker compose exec -T app php artisan down --retry=60 && docker compose stop queue scheduler && docker compose exec -T app php artisan queue:work --queue=default,slow --tries=3 --stop-when-empty --max-time=60 --force
```

O último comando manda o que estava na fila ainda com o código antigo, por cerca de 1 minuto (ele termina o trabalho que já começou). O que sobrar sai com a versão nova, sem perder nem repetir (testado com um envio em massa pela metade).

**Só se você já voltou atrás uma vez (3.8):** o servidor ficou fora da `main`. Volte a ela agora, com o app parado, e siga. O primeiro comando não pode mostrar nada; se mostrar um commit, pare e envie-o ao GitHub antes.

```bash
git log --oneline origin/main..main
```

```bash
git switch -C main 1829e2fc && git branch --set-upstream-to=origin/main main
```

```bash
git merge --ff-only origin/main && rsync -a --delete /opt/odsign-novo/vendor/ vendor/
```

```bash
rsync -a --exclude manifest.json /opt/odsign-novo/public/build/ public/build/ && cp /opt/odsign-novo/public/build/manifest.json public/build/manifest.json
```

```bash
sed -i -e 's/^APP_VERSION=.*/APP_VERSION=1.6.0/' -e '/^DB_QUEUE_RETRY_AFTER=/d' -e '/^LOG_STACK=/d' -e '/^LOG_DAILY_DAYS=/d' .env && printf '\nLOG_STACK=daily\nLOG_DAILY_DAYS=14\n' >> .env && { [ ! -f storage/logs/laravel.log ] || mv storage/logs/laravel.log storage/logs/antes-da-1.6.0.log; }
```

O log passa a ser um arquivo por dia, apagado depois de 14. O antigo fica com o nome `antes-da-1.6.0.log`: guarde pela primeira semana (o 5.3 compara com ele) e depois apague à mão.

```bash
docker compose run --rm -T --no-deps app php artisan optimize:clear && docker compose run --rm -T --no-deps app php artisan migrate --force
```

```bash
docker compose up -d --remove-orphans && docker compose up -d --force-recreate waf gotenberg && docker compose exec -T app php artisan queue:restart && docker compose exec -T app php artisan up
```

- **O que muda nos contêineres:** o app usa um roteador que não escreve mais o endereço dos links no log; a `odsign-prod-queue` passa a atender também a fila `webhooks` (sem recriá-la, nenhum webhook sai); aparece a `odsign-prod-queue-fast`, uma segunda fila só para convites e códigos; o Gotenberg ganha as fontes parecidas com as do Word; o WAF para de barrar o uso normal e passa a segurar o download lento no lugar do PHP; o app, as filas e o agendador passam a dividir a pasta de temporários (volume `temporarios`), para a limpeza alcançar todos. O Gotenberg passa a uma rede própria.
- **Migrações:** vinte e uma (as que começam com `2026_12_23` e `2026_12_24`), todas compatíveis com o código anterior. A `400001` lê um ou dois arquivos de cada envelope concluído. Conte antes quantos são (2.1): com o S3, calcule uns 200 por minuto (estimativa).
- **Conferir:**

```bash
docker compose ps && docker compose exec -T app php artisan migrate:status | tail -21 && docker compose exec -T app php artisan system:check && docker compose exec -T app php artisan queue:failed | tail -5 && curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8000/up
```

### 3.4 nginx do host
O arquivo do nginx não muda sozinho. Compare e copie só o que falta:

```bash
cp -p /etc/nginx/sites-available/10-odsign-app /root/10-odsign-app.antes && diff /etc/nginx/sites-available/10-odsign-app /opt/odsign/docker/nginx/odsign-app.conf
```

- **Copiar do modelo:** os dois `map $uri $odsign_413_*`, a linha `error_page 413` com o bloco `@odsign_413` e as linhas de cabeçalho `X-Forwarded-*`.
- **Manter:** a `HMR_KEY` que já está no arquivo do servidor. Anote as outras diferenças: o modelo do repositório e o servidor não eram iguais.

```bash
nginx -t && systemctl reload nginx
```

- **Voltar:** `cp -p /root/10-odsign-app.antes /etc/nginx/sites-available/10-odsign-app && nginx -t && systemctl reload nginx`

### 3.5 Agentes que rodam como root
O systemd usa uma cópia dos scripts. Depois de mudar, reinstale:

```bash
cd /opt/odsign && scripts/install-deploy-agent.sh
```

O monitor, que passa a avisar quando a fila ou o agendador para:

```bash
systemctl cat odsign-security-monitor.service | grep ExecStart && install -o root -g root -m 0700 scripts/security-monitor.sh /usr/local/lib/odsign/security-monitor.sh
```

- **Atenção:** o caminho que aparece em `ExecStart` precisa ser `/usr/local/lib/odsign/security-monitor.sh`. Se for outro, copie para ele.
- **Conferir:** `systemctl status odsign-deploy.path odsign-security-monitor.timer` e, para o monitor, `systemctl start odsign-security-monitor.service && systemctl status odsign-security-monitor.service --no-pager` (sem erro).
- **Voltar:** no 3.8, os dois voltam junto com o código.

### 3.6 Conferir no ar

| O que | Como | Esperado |
|---|---|---|
| Página de entrada | abrir `https://app.odsign.com.br/login` | abre, sem erro no console |
| Leitor de PDF | `curl -sI https://app.odsign.com.br/build/pdfjs-6.5.438/wasm/jbig2.wasm` | `200` e `application/wasm` |
| Envio grande | enviar mais de 30 MB para `https://app.odsign.com.br/api/v1/envelopes` | `413` em JSON, em português |
| WAF sem barrar gente | o comando abaixo da tabela | nenhuma linha de uso normal |
| Link fora do log | abrir um link de assinatura e rodar `docker logs --since 5m odsign-prod-app` | o endereço não aparece |
| Filas | `docker compose ps --no-trunc queue queue-fast` e `docker compose exec -T app php artisan system:check` | os dois de pé; a `queue` com `--queue=default,slow,webhooks`; "Fila e agendador em dia" |
| Troca de senha com o Firebase de verdade | entrar com um usuário de teste em dois navegadores e trocar a senha em um, em Configurações › Segurança | o que trocou continua dentro; o outro pede para entrar de novo |
| Comprovantes registrados | `select count(*) from envelope_certificates;` | pelo menos um por envelope concluído com comprovante |

```bash
docker logs --since 1h odsign-prod-waf 2>&1 | grep -E 'method=(POST|PUT|PATCH|DELETE) status=403'
```

**Teste completo, com dados de vocês:** enviar um PDF e um DOCX a duas pessoas da equipe, assinar pelo celular, baixar o documento, o comprovante e o pacote de provas e conferir em `verificar.odsign.com.br`. O documento concluído chega em segundos: a conclusão agora roda na fila.

**E o isolamento do Gotenberg:**

```bash
docker compose exec app curl -s http://gotenberg:3000/health
```

```bash
docker exec odsign-prod-gotenberg curl -s -m 4 http://waf:8080/ || echo "isolado, como deve ser"
```

### 3.7 Limpar

```bash
git -C /opt/odsign worktree remove --force /opt/odsign-novo
```

Guarde `/opt/odsign-volta` por uma semana.

### 3.8 Voltar atrás
- **Quando:** se algo do 3.6 falhar e não tiver correção rápida.
- **Primeiro, esvazie a fila com a versão nova ainda no lugar.** O código antigo não abre os trabalhos dela: um convite ou uma conclusão que ficasse na fila não sairia.

```bash
cd /opt/odsign && docker compose exec -T app php artisan down --retry=60 && docker compose stop queue queue-fast scheduler && docker compose exec -T app php artisan queue:work --queue=default,slow,webhooks --tries=3 --stop-when-empty --max-time=300 --force
```

```bash
docker compose exec -T -u postgres postgres psql -d odsign -c "select queue, payload::json->>'displayName' as trabalho, count(*) as total, count(*) filter (where available_at <= extract(epoch from now())) as prontos from jobs group by 1, 2;"
```

  A coluna `prontos` precisa dar 0. Se não der (um envio em massa grande passa dos 5 minutos do comando), rode de novo só o `queue:work`. Só pode sobrar o que está marcado para mais tarde, como um carimbo do tempo ou o webhook de um cliente fora do ar. O que for só da versão nova vai para a lista de falhas do código antigo: não apague, e repita com `queue:retry` quando ela voltar.

```bash
git switch --detach 1829e2fc && rsync -a --delete /opt/odsign-volta/vendor/ vendor/ && rsync -a --delete /opt/odsign-volta/build/ public/build/ && cp -p /opt/odsign-volta/.env .env
```

```bash
docker compose up -d --remove-orphans && docker compose up -d --force-recreate waf gotenberg && docker compose exec -T app php artisan optimize:clear && docker compose exec -T app php artisan up
```

Os agentes também voltam. Sem isto, o monitor novo pergunta ao código antigo o que ele não sabe responder:

```bash
scripts/install-deploy-agent.sh && install -o root -g root -m 0700 scripts/security-monitor.sh /usr/local/lib/odsign/security-monitor.sh && systemctl start odsign-security-monitor.service
```

E a pasta de temporários da versão nova é apagada: o código antigo não a usa nem a limpa, e nela pode ter ficado cópia de documento.

```bash
docker volume rm "$(docker volume ls -q -f label=com.docker.compose.volume=temporarios | grep odsign)"
```

- **Conferir:** `curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8000/up` responde `200`, e `git status` diz `HEAD detached at 1829e2fc`.
- **Enquanto estiver assim,** o painel não deixa trocar de versão, e está certo. **Não rode `git switch main` solto:** ele põe o código novo no ar na hora. A volta à `main` é um passo do 3.3.
- **As migrações ficam:** o código anterior funciona com elas. Não rode `migrate:rollback`.
- **Ensaiado aqui**, com dados fictícios num PostgreSQL 19: a troca e a volta, com convites, webhooks, lote e remoção no Asaas parados na fila, sessão aberta e correção pela metade. Nada se perdeu, e o documento concluído antes não mudou um byte. Também simulamos 40 dias de uso e os três dias depois da troca: as rotinas mandaram os mesmos avisos, às mesmas pessoas, nos dois códigos.
- **O banco não volta:** só restaure o backup se houver dado errado, e primeiro num banco à parte.

---

## 4. Uma vez, depois de publicar

| Passo | Comando | Conferir |
|---|---|---|
| 4.1 Mensagens antigas de WhatsApp na lista de falhas guardam link sem cifra | `docker compose exec -T app php artisan queue:failed`; apagar só as de `SendWhatsApp*` com `queue:forget <id>` | a lista fica sem elas |
| 4.2 Remoções no Asaas que falharam (anexo A, consulta 9). **Faça logo depois do 3.3, antes do próximo minuto 20 da hora:** é quando a falha com mais de 30 dias é apagada sozinha | `docker compose exec -T app php artisan queue:retry <uuid>` (o `uuid`, e não o `id`). Se já sumiu: a lista guardada no 2.4 tem o número `sub_...`; use o comando "Parar no Asaas" do anexo A | somem da lista e não voltam a falhar |
| 4.3 Assinaturas sem o número do Asaas (consulta 1) | anexo A, "Ligar ao Asaas" | `true`, ou combinar com o cliente |
| 4.4 Pago com o pedido em aberto (consulta 3) | anexo A, "Terminar a ativação" | o plano aparece ativo |
| 4.5 Levar ao Asaas os dados atuais dos clientes. **Grava no Asaas** | anexo A, "Dados dos clientes" | nenhum erro em `failed_jobs` |
| 4.6 Sobras de exclusões antigas (só mostra) | `docker compose exec -T app php artisan erasure:leftovers -v` | levar ao dono antes de apagar |
| 4.7 WhatsApp por QR Code guardando mensagens | `docker compose exec -T app php artisan whatsapp:qr-check` | se avisar: Superadmin › WhatsApp › Conexão › Desconectar, ler o QR Code e Usar o QR Code, com o celular do número na mão |
| 4.8 Textos editados | Superadmin › WhatsApp › Mensagens e SMS › Mensagens | trocar "certificado" por "comprovante"; convite e lembrete sem `{{acao}}` valem só para quem assina |
| 4.9 Equipe | Superadmin › Configurações › Equipe | quem usa **Acessar como** precisa do módulo Contas ou Usuários |
| 4.10 Planos | Superadmin › Planos | o plano das novas contas. Nos benefícios, tirar "Suporte com Agente IA" (Team) e "Volume sob medida acima de 1.000 envelopes" (Enterprise), que não existem. Ligar Ações em lote no Team (decisão 29). No Starter, pôr 30 mensagens de WhatsApp e 30 SMS por mês (decisão 5): a tela mostra quantas contas muda, e quem já tem o plano só passa ao limite menor na renovação |
| 4.11 Modo manutenção | ligar e desligar num horário calmo | o painel continua abrindo. Passando de 5 minutos, o sino avisa que a fila ou o agendador parou: é esperado, porque os dois não trabalham em manutenção |
| 4.12 Avisos do Asaas | Superadmin › Integrações › Asaas e o painel do Asaas: o token do webhook é o mesmo nos dois, e a fila de webhooks de lá não está parada | nenhum aviso "O Asaas não consegue avisar os pagamentos" no sino. **Se a fila de lá estiver parada:** antes de reativá-la, rode `docker compose exec -T app php artisan billing:pending-orders`. Sem isso, os avisos antigos chegam na ordem em que aconteceram, e quem já pagou pode ficar com mensalidades velhas em aberto e ser suspenso na primeira noite |
| 4.13 Avisos novos do Asaas | No webhook, no painel do Asaas, marcar também `PAYMENT_CHARGEBACK_REQUESTED`, `PAYMENT_CHARGEBACK_DISPUTE` e `PAYMENT_PARTIALLY_REFUNDED` | os três marcados. Sem isso, a equipe não fica sabendo da contestação do cartão nem do estorno de uma parte |
| 4.14 Trocar o cartão e o plano menor | No **sandbox** do Asaas, antes de divulgar: pagar uma fatura com outro cartão e ver se a mensalidade seguinte sai nele; marcar um plano menor e ver se o valor da cobrança já gerada muda | as duas coisas confirmadas. Aqui o Asaas foi só simulado |
| 4.15 Inadimplência | Superadmin › Cobranças › Inadimplência | 15 dias |
| 4.16 Orvya | Ver se ele usa os códigos de recusa `plano` ou `awaiting_plan`: eles deixaram de existir, porque a conta sem plano agora entra | nada depende deles |
| 4.17 Modelos da Meta, só se a Cloud API voltar a ser usada | Criar `odsign_concluido_v2` e `odsign_assinar_v2`, esperar a aprovação, escolher em Mensagens, testar e só então excluir os antigos | os novos em uso |
| 4.18 Credencial sem uso | apagar a linha `codex_personal_10`: `delete from integrations where type = 'codex_personal_10';` e revogar a chave no provedor | a linha some |

**Apagar as sobras (4.6), só com o sim do dono e com backup:**

```bash
docker compose exec -T app php artisan erasure:leftovers --apagar
```

```bash
docker compose exec -T app php artisan erasure:leftovers --apagar --arquivos
```

**O que muda sozinho por causa das decisões aprovadas, e quando:**

| Quando | O que acontece |
|---|---|
| Na troca | A inadimplência passa de 7 para 15 dias (só se estava abaixo disso). Quem estava suspenso por atraso ou sem plano volta a entrar, e só o envio fica parado |
| Na troca | **Acessar como** vira só consulta. A equipe não assina, não anula e não exclui mais pelo cliente |
| Na primeira meia-noite | Cobrança já vencida recebe primeiro o aviso, às 9h, e só depois de 3 dias o envio para |
| Às 03:00 UTC (meia-noite de Brasília) | `billing:plan-changes` começa o plano menor que a própria conta marcou |
| Às 04:20 UTC, todo dia | `identity:prune` apaga as fotos de documento e selfie de quem não assinou, 30 dias depois do fim do envelope: até 500 por noite. **Não tem volta.** As de quem assinou nunca saem |
| Todo dia, na limpeza | Somem as entregas de webhook com mais de 90 dias e o histórico de mensagens e de atividades com mais de 1 ano. **Não tem volta** |
| Das 20h às 8h | Lembrete automático e aviso de prazo esperam a manhã |

**Antes de publicar**, se alguém precisar de um registro antigo desses, copie do backup do passo 3.2: ele guarda tudo como estava.

---

## 5. O que só a produção responde

| Pergunta | Como |
|---|---|
| Quantos concluídos tinham campo ou anotação | passo 2.2 |
| A FreeTSA voltou? | Superadmin › Integrações › FreeTSA › Testar. Repetir com a DigiCert |
| Erros do log | comando 5.2 |
| Recusas de documento pessoal, por motivo | comando 5.3, antes da troca (2.8) e uma semana depois |
| Envelopes da API com campo na pessoa errada | consulta 1 do anexo C |
| Envios em massa parados | consulta 2 do anexo C. Não pôr de volta na fila: cancelar na tela e enviar só o que faltou |
| Contas "excluídas" que continuam no banco e perderam arquivos | consulta 3 do anexo C |
| Usuários sem conta ou com celular confirmado e vazio | consulta 4 do anexo C |
| Envelopes em curso em que alguém da vez nunca foi chamado | consulta 5 do anexo C (rode antes de publicar, passo 2.6) |
| O e-mail tem um segundo caminho? | Superadmin › Integrações › E-mail: os campos do SMTP preenchidos. Sem eles, quando a API da Hostinger recusa ou cai, o e-mail só espera a próxima tentativa, e a resposta de quem assina vai para a caixa que envia, e não para quem enviou o documento |

### 5.1 O backup restaura?
Num banco descartável, sem tocar na produção:

```bash
mkdir -p /root/teste-backup && tar -xzf "$(ls -t /var/backups/odsign/odsign-*.tar.gz | head -1)" -C /root/teste-backup --wildcards 'odsign-*.sql.gz'
```

```bash
docker run -d --name odsign-teste-backup --network none -e POSTGRES_HOST_AUTH_METHOD=trust postgres:19.0 && sleep 8 && docker exec odsign-teste-backup createdb -U postgres odsign && zcat /root/teste-backup/odsign-*.sql.gz | docker exec -i odsign-teste-backup psql -q -v ON_ERROR_STOP=1 -U postgres -d odsign
```

```bash
docker exec odsign-teste-backup psql -U postgres -d odsign -c "select (select count(*) from envelopes) as envelopes, (select count(*) from users) as usuarios, (select count(*) from accounts) as contas"
```

- **Conferir:** os mesmos números da produção na hora do backup.
- **Limpar, sempre, mesmo que o teste falhe:** o `v` de `-fv` apaga também o volume. Sem ele, uma cópia inteira do banco (nomes, e-mails, CPFs) fica no disco.

```bash
docker rm -fv odsign-teste-backup; rm -rf /root/teste-backup
```

- **Se alguém já fez este teste com `docker rm -f`:** `docker volume ls -f dangling=true` mostra os volumes que sobraram. O Orvya usa a mesma máquina: **não rode `docker volume prune`**. Veja a data e o tamanho de cada um com `docker volume inspect NOME` e `du -sh /var/lib/docker/volumes/NOME` e apague só o do teste, com `docker volume rm NOME`.

### 5.2 Erros do log

```bash
docker compose exec -T app sh -c "grep -h 'production.ERROR' storage/logs/*.log" | cut -c1-200 | tail -40
```

### 5.3 Recusas de documento pessoal

```bash
docker compose exec -T app sh -c "grep -h 'Documento pessoal recusado' storage/logs/*.log" | sed -nE 's/^\[([0-9-]+).*"reason":"([a-z_]+)".*/\1 \2/p' | sort | uniq -c
```

- **Como ler:** quantas recusas, o dia e o motivo. O comando lê também o log de antes da troca (`antes-da-1.6.0.log`): não o apague antes da comparação da primeira semana.
- **Conferir:** compare a soma de 7 dias de cada motivo com a dos 7 dias antes da troca. Nenhuma linha quer dizer nenhuma recusa.

---

## 6. Libredesk (chat, assistente e central)

A ordem importa: primeiro a cópia, depois o destino dos endereços, só então desligar.

1. **Copiar os artigos**, enquanto a central está no ar. `central-export.json`, entregue ao dono no chat, tem os 93 artigos e as 11 coleções lidos em 22/12/2026. Faça também a cópia do banco do Libredesk, que é a versão completa. **Conferir:** 93 artigos e 11 coleções no arquivo.
2. **Criar as páginas no site** (decisão 1, já aprovada): uma por artigo, e a lista de endereço antigo → novo.
3. **Trocar os 51 endereços da central no site** e tirar o chat (passo 7).
4. **Desligar no app:**

```bash
docker compose exec -T app php artisan support:atende --off && sed -i 's/^DOCS_DOMAIN=.*/DOCS_DOMAIN=/' /opt/odsign/.env && docker compose exec -T app php artisan optimize:clear && docker compose restart queue queue-fast scheduler
```

   **Conferir:** no menu do perfil, some "Falar com o atendimento" e aparece "Fale conosco"; `curl -s -o /dev/null -w '%{http_code}\n' https://app.odsign.com.br/api/atende/ferramentas` responde `404`.
   **Voltar:** `support:atende --on` e `DOCS_DOMAIN=ajuda.odsign.com.br`.
5. **O endereço `ajuda.odsign.com.br` continua respondendo:** redirecionar cada artigo para a página nova e o resto para `https://odsign.com.br/contato`. Os apps instalados e os buscadores ainda o usam. Enquanto não houver páginas, use 302; depois, 301.
6. **Só então** desligar a caixa e o assistente no Libredesk. Não apague: o Orvya usa o mesmo servidor.

---

## 7. Site na Hostinger

- **Antes:** backup dos arquivos e do banco no hPanel › Backups, e baixar uma cópia. O site não tem histórico no Git: crie antes o repositório privado dele (decisão 11, já aprovada).
- **Aplicar:** `docs/relatorios/2026-12-revisao-site.md`: 129 trocas de texto, com página, trecho atual, trecho novo e motivo.
- **Tirar o chat:** `components/site/atendimento.blade.php` nas 60 páginas e a sobra do Chatwoot (`chat.blade.php`).
- **Trocar:** os 51 endereços da central, muitos no formato antigo `/hc/odsign/...`.
- **Conferir:** `grep -rn "ajuda.odsign.com.br\|/hc/odsign\|atende.orvya\|chatwoot" resources/` sem resultado; abrir Início, Planos, WhatsApp e SMS e Contato em 390 px.
- **Voltar:** restaurar os arquivos do backup.

---

## 8. Textos legais

- O dono já aprovou os textos (decisão 9). **Falta a leitura do advogado** nos pontos marcados e o nome do encarregado de dados.
- Publicar no site os três textos 2.19 (`docs/legal/textos-2.19.md`; a tabela do começo diz qual redação vale em cada ponto).
- No código do app: trocar `LegalInfo::VERSION` para `2.19` e `LegalInfo::EFFECTIVE` para a data (em `app/Support/LegalInfo.php`), num PR pequeno, publicado no mesmo dia dos textos. É essa versão que o cadastro guarda.
- **Aviso aos administradores:** trocar antes o texto em `app/Console/Commands/LegalNotify.php` (`SUMMARY` e `LINES`), que ainda é o da 2.18. Suboperador novo pede 30 dias antes de valer.
- **Orvya:** passar a mostrar os Termos do ODSign no cadastro e mandar `terms_version` em `POST /oauth/provision`.
- **Conferir:** criar uma conta de teste e ver a versão gravada: `select settings::jsonb #>> '{signup,terms}' as termos, created_at from accounts order by id desc limit 1;`

---

## 9. Aparelhos de verdade

Nada disto foi testado aqui: só o Chrome, com câmera simulada.

| Aparelho | O que conferir |
|---|---|
| iPhone e Android, Safari e Chrome | abrir um envelope com 50 páginas digitalizadas, rolar até o fim, girar o aparelho e assinar |
| iPhone Pro (13 ou mais novo) | `docker compose exec app php artisan signing:test-links E-MAIL-DE-UM-USUARIO-ATIVO` e fotografar o documento de perto. Se ficar em "Imagem desfocada", a causa é a lente: avisar |
| Câmera | com óculos, boné, pouca luz e o documento numa mesa clara |
| WhatsApp e SMS | convite, lembrete, código e documento concluído; o número deve ser o mesmo da tela |
| E-mail | convite no Gmail, no Outlook e no iPhone |
| Leitor de tela | abrir um link de assinatura com o VoiceOver e com o TalkBack |

---

## 10. Apps nas lojas

1. **Primeiro o servidor**, depois os apps.
2. O app do iPhone só compila no macOS: rodar o fluxo `ios.yml` com o modo de teste e abrir as telas de Preparar, bloqueio com Face ID, listas e Relatórios.
3. Publicar o **Android 1.4.1 (versão 7)** e o iPhone 1.5.0 (já sem o link de Plano e cobrança). **Não use `promover` antes de enviar a versão 7 com `interno`:** ele levaria à Produção a versão 6, de 17/12, sem nenhuma destas correções.
4. URL de suporte na App Store: `https://odsign.com.br/contato`. Nas duas lojas, declarar também o CPF ou CNPJ dos contatos (`ios/metadata/privacidade.md` e `android/metadata`).
5. **Versão mínima** em Superadmin › Configurações › Apps do celular: só depois de as duas lojas estarem com a versão nova.

---

## 11. Primeira semana

- Sino do Superadmin: "Pagamento para conferir" e falhas na fila, todo dia.
- Gente barrada pelo WAF no uso normal: o comando do passo 3.6.
- Superadmin › Contas › Inadimplentes e Atividades: a suspensão passa a perguntar ao Asaas antes. Na primeira noite, quem já tinha pago e estava suspenso volta ("Reativada automaticamente").
- Recusas de documento pessoal por motivo, comparadas com a semana anterior (5.3 e 2.8).
- Memória e disco: `docker stats --no-stream` e `df -h`.

---

## Anexo A. Cobrança

Só leitura (abra o banco como no 2.3).

```sql
-- 1) Em vigor sem o número do Asaas: pode estar cobrando sem que Cancelar funcione
select s.id, s.account_id, a.name, a.asaas_customer_id, s.status, s.value - coalesce(s.discount,0) as valor, s.billing_type, s.created_at
from subscriptions s join accounts a on a.id = s.account_id
where s.status in ('active','overdue') and s.asaas_subscription_id is null and not s.courtesy and s.value - coalesce(s.discount,0) > 0;

-- 2) Pedidos em aberto vencidos há mais de 7 dias: só anote, a rotina nova os resolve na primeira hora
select s.id, s.account_id, a.name, s.billing_type, s.asaas_subscription_id, s.next_due_date
from subscriptions s join accounts a on a.id = s.account_id
where s.status = 'pending' and coalesce(s.next_due_date, s.created_at::date) < current_date - 7;

-- 3) Pagou e não recebeu o plano
select y.id as cobranca, y.account_id, y.asaas_payment_id, y.paid_at, s.id as pedido
from payments y join subscriptions s on s.id = y.subscription_id where y.status = 'received' and s.status = 'pending';

-- 4) Cancelada aqui com cobrança em aberto: vencimento depois do cancelamento indica que ainda cobra
select s.id, s.account_id, a.name, s.asaas_subscription_id, count(*) as em_aberto, sum(y.value) as total, max(y.due_date) as ultimo_vencimento
from subscriptions s join accounts a on a.id = s.account_id join payments y on y.subscription_id = s.id
where s.status = 'canceled' and y.status in ('pending','overdue') and y.asaas_payment_id is not null and (y.description is null or y.description like 'Plano %')
group by s.id, s.account_id, a.name, s.asaas_subscription_id order by ultimo_vencimento desc;

-- 5) Cobranças do plano sem assinatura aqui: conferir a assinatura de cada uma no Asaas
select y.id, y.account_id, a.name, a.asaas_customer_id, y.asaas_payment_id, y.value, y.due_date, y.status, y.description
from payments y join accounts a on a.id = y.account_id
where y.subscription_id is null and y.asaas_payment_id is not null and y.description like 'Plano %' order by y.account_id, y.due_date;

-- 6) Pagamentos que não liberaram nada: devolver ou acertar
select created_at, account_id, description, changes from activity_log where action = 'checkout_paid_after_cancel' order by created_at desc;

-- 7) Mais de uma assinatura em vigor
select account_id, count(*) from subscriptions where status in ('active','overdue','courtesy','trial') group by account_id having count(*) > 1;

-- 8) Suspensas por atraso que podem não dever mais nada: só anote, a rotina da primeira noite as traz de volta
select a.id, a.name, a.suspended_at from accounts a
where a.status = 'suspended' and (a.settings::jsonb) ? 'billing_suspended_at'
  and not exists (select 1 from payments y left join subscriptions s on s.id = y.subscription_id
    where y.account_id = a.id and y.status = 'overdue' and (s.id is null or s.status <> 'canceled'));

-- 9) Remoções no Asaas que falharam, com o número da assinatura (sub_) ou da cobrança (pay_) de lá
select uuid, failed_at, substring(payload from '(?:sub_|pay_|sub:)[A-Za-z0-9]+') as no_asaas, left(exception, 160) from failed_jobs where payload like '%CancelAsaas%' order by failed_at desc;
```

**Ligar ao Asaas** (consulta 1; `true` = achou; troque o número):

```bash
docker compose exec -T app php artisan tinker --execute='var_dump(app(App\Services\Billing\BillingService::class)->linkRemote(App\Models\Subscription::find(123)));'
```

**Terminar a ativação** (consulta 3; o número é o do pedido):

```bash
docker compose exec -T app php artisan tinker --execute='app(App\Services\Billing\BillingService::class)->confirmPending(App\Models\Subscription::find(123));'
```

**Parar no Asaas uma assinatura cancelada aqui** (consulta 4, ou consulta 9 quando a falha já sumiu da lista):

```bash
docker compose exec -T app php artisan tinker --execute='App\Jobs\CancelAsaasSubscription::dispatch("sub_...");'
```

**Dados dos clientes** (grava no Asaas):

```bash
docker compose exec -T app php artisan tinker --execute='App\Models\Account::whereNotNull("asaas_customer_id")->pluck("id")->each(fn ($id) => App\Jobs\SyncAsaasCustomer::dispatch($id));'
```

---

## Anexo B. Sinais de uso das falhas do pacote reservado

Só leitura. O esperado é nenhuma linha.

```sql
-- Assinou depois de o arquivo ser trocado numa correção, com a página já aberta (casos a conferir, não é prova)
select r.envelope_id, r.id, r.delivered_at as abriu, max(d.created_at) as trocado, r.signed_at as assinou
from recipients r join documents d on d.envelope_id = r.envelope_id
where r.signed_at is not null and d.created_at > r.delivered_at and d.created_at < r.signed_at
  and exists (select 1 from audit_events a where a.envelope_id = r.envelope_id and a.action = 'corrected' and a.created_at < r.signed_at)
group by 1, 2, 3, 5 order by 5 desc;

-- Assinou pelo WhatsApp de um número diferente do que está no envelope
select s.id, r.envelope_id, r.id, r.signed_at from whatsapp_signings s join recipients r on r.id = s.recipient_id
where r.signed_at is not null and s.click_from is not null
  and right(regexp_replace(s.click_from, '\D', '', 'g'), 8) <> right(regexp_replace(coalesce(r.phone, ''), '\D', '', 'g'), 8);

-- Webhook ou aplicativo com o endereço terminado em ponto
select 'webhook' as onde, id::text from webhooks where url ~* '^https?://[^/?#:]*\.([:/?#]|$)'
union all select 'aplicativo', id::text from oauth_clients where events_url ~* '^https?://[^/?#:]*\.([:/?#]|$)';

-- Todos assinaram e o envelope não concluiu (os dois números devem dar 0)
select count(*) from envelopes e where e.status in ('sent','delivered')
  and not exists (select 1 from recipients r where r.envelope_id = e.id and r.type in ('signer','in_person_signer','viewer') and r.status not in ('signed','completed'))
  and exists (select 1 from recipients r where r.envelope_id = e.id and r.signed_at < now() - interval '1 hour');
select count(*) from envelopes where status in ('sent','delivered') and expires_at < now() - interval '2 hours';
```

```bash
docker compose exec -T app sh -c "cat storage/logs/*.log | grep -c 'Allowed memory size'"
```

```bash
docker logs --since 72h odsign-prod-waf 2>&1 | grep -c 'limit=REJECTED'
```

---

## Anexo C. Outras consultas (só leitura)

```sql
-- 1) Envelopes com campos, ordem de assinatura e mais de uma pessoa criados pela API: conferir se cada campo é da pessoa certa
select e.id, e.created_at, e.status from envelopes e
where e.signing_order_enabled and exists (select 1 from fields f join documents d on d.id = f.document_id where d.envelope_id = e.id)
  and (select count(*) from recipients r where r.envelope_id = e.id) > 1
  and exists (select 1 from audit_events a where a.envelope_id = e.id and a.action = 'created' and a.source = 'api') order by 2;

-- 2) Envios em massa parados há mais de um dia
select id, account_id, name, status, total, sent, created_at from envelope_batches where status in ('pending','processing') and created_at < now() - interval '1 day';

-- 3) Contas com exclusão registrada que continuam no banco
select a.id, a.status, a.created_at from accounts a
where exists (select 1 from activity_log l where l.target_type = 'Account' and l.target_id = a.id::text and l.action = 'deleted');

-- 4) Usuários sem conta, e celular confirmado sem número
select 'sem conta' as caso, count(*) from users where account_id is null and not is_superadmin
union all select 'celular confirmado e vazio', count(*) from users where phone_verified_at is not null and coalesce(phone, '') = '';

-- 5) Envelopes em curso em que alguém da vez nunca foi chamado, ou em que a vez não passou para a próxima pessoa
select e.id, e.account_id, e.sent_at, e.expires_at, count(*) as faltam,
       count(*) filter (where r.routing_order = e.current_routing_order and r.status = 'created') as nunca_chamados
from envelopes e join recipients r on r.envelope_id = e.id
where e.status in ('sent','delivered') and not e.is_template and (e.expires_at is null or e.expires_at > now())
  and r.type in ('signer','in_person_signer','viewer') and r.status not in ('signed','completed','declined')
group by e.id, e.account_id, e.sent_at, e.expires_at
having count(*) filter (where r.routing_order = e.current_routing_order) = 0
    or count(*) filter (where r.routing_order = e.current_routing_order and r.status = 'created') > 0
order by e.sent_at;

-- 6) Envelopes da API com campo que a versão nova recusa com 422
select case when f.type in ('dropdown','radio','approve','decline','attachment') then 'tipo '||f.type
            when f.page > d.pages then 'página que o documento não tem'
            else 'canto fora da folha' end as motivo,
       e.account_id, count(distinct e.id) as envelopes, max(e.created_at) as ultimo
from fields f join envelopes e on e.id = f.envelope_id join documents d on d.id = f.document_id
where not e.is_template and e.template_id is null
  and exists (select 1 from audit_events a where a.envelope_id = e.id and a.action = 'created' and a.source = 'api')
  and (f.type in ('dropdown','radio','approve','decline','attachment') or f.page > d.pages
       or f.x >= (d.page_sizes::jsonb->(f.page-1)->>'w')::numeric or f.y >= (d.page_sizes::jsonb->(f.page-1)->>'h')::numeric)
group by 1, 2 order by 3 desc;
```

---

## Anexo D. Se a publicação for por partes

Cada PR contém os de que depende. **Sempre:** backup, `composer install`, `npm ci && npm run build`, `migrate --force`, `optimize:clear` e `queue:restart`. Além disso:

| PR | Assunto | Migração | O que mais precisa |
|---|---|---|---|
| 9 | Documento assinado inteiro e bibliotecas | não | nada |
| 10 | Situações do envelope e prazo | 000001 | nada |
| 11 | Firewall | não | construir a imagem do PHP; recriar `app`, `queue`, `scheduler` e `waf` |
| 12 | S3 lento, fila e agendador parados | 000010 | reinstalar o agente de publicação; copiar o `security-monitor.sh` |
| 13 | Word | não | recriar o `gotenberg` |
| 14 | Segurança do login | não | recriar o `app` (roteador novo) |
| 15 | Trilha e comprovante | 400001, 400002 | a 400001 pode levar minutos |
| 16 | Avisos | 300001, 300002 | apagar as mensagens antigas de `failed_jobs` (4.1) |
| 17 | API | 100001 | construir a imagem; recriar o `waf`; nginx do host (3.4) |
| 18 | Conclusão pela fila | não | subir o `queue-fast`; tirar `DB_QUEUE_RETRY_AFTER` do `.env` |
| 19 | Libredesk desligado | não | só depois do passo 6 |
| 20 | Cobrança | 200001 | anexo A, antes e depois |
| 21 | Exclusão completa | não | reconectar o WhatsApp uma vez (4.7) |
| 22 | Leitor e testes de navegador | não | construir a imagem; conferir o `jbig2.wasm` (3.6) |
| 23 | Câmera | não | nada |
| 24 | Superadmin | 900010 | backup obrigatório: a migração não tem volta |
| 25 | Apps do celular | não | nada no servidor; publicar nas lojas depois |
| 26 | Telas do dia a dia | não | nada |
| 27 | Plano, contatos, usuários e avisos | 900020 | nada |
| 28 | CI | não | nada |
| 29 | Conferência final | 900030 | recriar `app`, `queue`, `scheduler` e `waf` (`docker compose up -d`); `LOG_STACK` e `LOG_DAILY_DAYS` no `.env`; `npm run build`; copiar o `security-monitor.sh` (3.5); 4.12 |
| 30 | Documentos (contém todos) | não | `APP_VERSION=1.6.0` |
| 31 | Pacote de segurança (contém o 30) | não | recriar o `gotenberg` e o `waf`; nginx do host (3.4) |
| 32 | Decisões aprovadas (contém todos) | 200001, 200002, 300001, 400001 e 100001 a 100006, de `2026_12_24` | nenhum contêiner novo; ler antes a tabela do passo 4 |

**Voltar um PR sozinho:** reverta o merge dele no GitHub e publique de novo. As migrações ficam.
