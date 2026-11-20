# Backup e restauração (produção)

| O quê | Onde | Como | Retenção |
|---|---|---|---|
| Documentos, assinaturas, PDFs finais, logotipos (bucket `odsign-s3-storage`) | `odsign-s3-bkp` | Replicação nativa do S3 (regra `documentos-para-backup`, papel IAM `odsign-s3-replicacao`): cada gravação é copiada em segundos; exclusões viram marcador de exclusão no backup | Arquivos atuais: enquanto existirem na origem. Apagados ou substituídos: 90 dias (depois de 30 dias vão para Glacier Instant Retrieval) |
| Banco PostgreSQL (`odsign`) | `odsign-backup-db/postgresql/odsign-<data>.sql.gz` | `scripts/backup-db.sh` (pg_dump em transação única, conferido antes do envio), pelo timer diário `odsign-backup-db` às 06:00 UTC | 35 dias (ciclo de vida do bucket) |
| `.env` (contém o `APP_KEY`, que decifra as credenciais das integrações) | `odsign-backup-db/config/env-<data>` | junto com o dump do banco | 35 dias |

Todos em `sa-east-1`, com versionamento, sem acesso público e criptografados (SSE-S3). Documentos de produção não expiram sozinhos: quem define a guarda é o cliente (controlador, LGPD); a aplicação apaga. Um documento apagado some dos backups em até 90 dias — isso deve constar da política de privacidade e do DPA.

Na hospedagem compartilhada da Hostinger (`odsign.io`, `docs/hostinger.md`), o banco vai todo dia às 06:00 UTC para
`~/odsign-backups` (dump conferido e cópia do `.env`, 14 dias) pelo `scripts/hostinger/backup-db.sh`, chamado pelo
agendador; os backups da própria Hostinger (hPanel › Backups) levam essa pasta e os documentos guardados no servidor.

Na VPS de `app.odsign.com.br`, o timer usa `ODSIGN_BACKUP_LOCAL_DIR=/var/backups/odsign`. O arquivo diário reúne o dump PostgreSQL, o `.env` e `storage/app`, com acesso exclusivo do root e retenção de 14 dias. Os documentos armazenados no S3 continuam no bucket original.
Com `ODSIGN_VPS_S3_BACKUP=1`, o mesmo timer também envia o arquivo completo para
`s3://odsign-backup-db/postgresql/odsign-vps-<data>.tar.gz`, usando a credencial da integração de documentos,
criptografia SSE-S3 e conferência da conta proprietária. A cópia local é concluída antes da tentativa externa.
O usuário IAM precisa de `s3:PutObject` nesse prefixo. Uma recusa do S3 marca o serviço como falho e aciona o alerta do Superadmin. Depois de ajustar a permissão, `systemctl start odsign-backup-db.service` cria uma nova cópia e tenta o envio.
Em 19/11/2026, a AWS identificou a credencial em uso como `odsign-app` e recusou o envio a `odsign-backup-db` com `AccessDenied`. A replicação descrita acima corresponde à configuração documentada do S3. A credencial do aplicativo também não tem acesso a consultas de configuração da replicação.
O teste de recuperação de 19/11/2026 restaurou o PostgreSQL em um container isolado, conferiu o arquivo de configuração e extraiu os arquivos de `storage/app`. Os objetos do bucket de documentos têm replicação e permissões independentes deste arquivo da VPS.


## Credenciais
- App: usuário IAM `odsign-app`, só lê/grava/apaga em `odsign-s3-storage` (cadastrado em Superadmin › Integrações › S3).
- Backup do banco: usuário IAM `odsign-backup`, perfil `odsign-backup` no AWS CLI do root; **só grava** em `odsign-backup-db` (não lista, não lê, não apaga). Um invasor do servidor não consegue apagar os backups com essa chave.
- Restaurar exige uma credencial com leitura nos buckets de backup (a conta AWS de administração).

## Instalar o backup diário (uma vez, como root)
```bash
scripts/install-backup-agent.sh
```
Conferir: `systemctl list-timers odsign-backup-db.timer` · rodar agora: `systemctl start odsign-backup-db.service` · logs: `journalctl -u odsign-backup-db.service` · último sucesso/erro: `storage/app/backup/last-success` e `last-error`.

## Restaurar o banco
```bash
aws s3 ls s3://odsign-backup-db/postgresql/                       # escolha o arquivo
aws s3 cp s3://odsign-backup-db/postgresql/odsign-<data>.sql.gz /var/tmp/
docker compose exec -T app php artisan down
zcat /var/tmp/odsign-<data>.sql.gz | docker compose exec -T postgres sh -c 'exec psql -v ON_ERROR_STOP=1 -U "$ODSIGN_DB_USER" "$POSTGRES_DB"'
docker compose exec -T app php artisan up
docker compose restart queue queue-assistant scheduler
```
Restaure sempre em um banco vazio. Para conferir antes, restaure num banco temporário (`CREATE DATABASE odsign_restore_test`) e compare. Se o servidor foi perdido, restaure também o `.env` de `config/` (mesmo `APP_KEY`), senão as credenciais das integrações não decifram.

## Restaurar documentos
- **Um arquivo apagado ou sobrescrito há menos de 30 dias:** está nas versões do próprio `odsign-s3-storage` (`aws s3api list-object-versions --bucket odsign-s3-storage --prefix <caminho>`; copie a versão desejada por cima).
- **Até 90 dias ou se o bucket principal foi perdido:** use `odsign-s3-bkp` (mesmos caminhos). Arquivos atuais: `aws s3 sync s3://odsign-s3-bkp s3://odsign-s3-storage`. Versões apagadas: `list-object-versions` no `odsign-s3-bkp`.

## Teste feito em 10/11/2026
Dump enviado pelo script, conferido que o perfil `odsign-backup` não consegue ler, restaurado num banco temporário com as mesmas tabelas e contagens do banco de produção. Replicação: arquivo gravado pelo app apareceu no backup (`REPLICA`) e, ao ser apagado, virou marcador de exclusão no backup com a versão preservada.
