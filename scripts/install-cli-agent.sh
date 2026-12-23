#!/usr/bin/env bash
# Instala no servidor a CLI do Superadmin (docs/modulos/cli.md): o serviço que o nginx do host chama, sem privilégio nenhum, e a
# porta do su, que pede a senha do root. Rode como root, na pasta do ODSign, e de novo quando a página da CLI avisar que o
# servidor está em outra versão:
#   sudo bash scripts/install-cli-agent.sh                 instala ou atualiza (encerra os terminais abertos)
#   sudo bash scripts/install-cli-agent.sh --desinstalar   tira tudo do servidor
# Não mexe no nginx: no fim, mostra o trecho que ainda falta no arquivo do site.
# Variável: ODSIGN_APP_LOCAL, o endereço do app (o WAF) neste servidor; padrão http://127.0.0.1:8090.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC="$ROOT/scripts/cli"
LIB=/usr/local/lib/odsign-cli
UNITS=/etc/systemd/system
APP="${ODSIGN_APP_LOCAL:-http://127.0.0.1:8090}"
WHERE=/superadmin/cli/servidor

fail() { printf '%s\n' "$*" >&2; exit 1; }
note() { printf '\n%s\n' "$*"; }
[[ $EUID -eq 0 ]] || fail "Rode como root: sudo bash scripts/install-cli-agent.sh"
[[ -d /run/systemd/system ]] || fail "A CLI precisa de um servidor com systemd."

if [[ "${1:-}" == "--desinstalar" ]]; then
    # Num trabalho do próprio systemd: rodado de dentro da CLI, este terminal fecha antes do fim.
    systemd-run --quiet --collect --unit=odsign-cli-desinstalar /bin/sh -c "
        systemctl disable --now odsign-cli.socket odsign-cli-root.socket odsign-cli.service
        rm -f $UNITS/odsign-cli.socket $UNITS/odsign-cli.service $UNITS/odsign-cli-root.socket $UNITS/odsign-cli-root@.service /etc/odsign/cli.json '$ROOT/storage/app/cli/gateway.json'
        rm -rf $LIB /var/lib/odsign-cli /run/odsign-cli
        systemctl daemon-reload
        userdel odsign-cli"
    echo "CLI retirada do servidor. Tire também o trecho 'location = $WHERE' do arquivo do site no nginx."
    exit 0
fi
[[ $# -eq 0 ]] || fail "Opção desconhecida: $1"

/usr/bin/python3 -I -c 'import sys; sys.exit(sys.version_info < (3, 10))' 2>/dev/null || fail "A CLI precisa do Python 3.10 ou mais novo, em /usr/bin/python3."
for file in agent.py gateway.py login.sh shell.bash; do
    [[ -f "$SRC/$file" && ! -L "$SRC/$file" ]] || fail "Falta o arquivo scripts/cli/$file."
done
# O nginx fala com o serviço por um socket que só o grupo dele abre.
WEB="$(awk '$1 == "user" { sub(/;.*/, "", $2); print $2; exit }' /etc/nginx/nginx.conf 2>/dev/null || true)"
WEB_GROUP="$(id -gn "${WEB:-www-data}" 2>/dev/null)" || fail "Usuário do nginx não encontrado (${WEB:-www-data})."

id odsign-cli >/dev/null 2>&1 || useradd --system --user-group --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin odsign-cli

# O systemd roda uma cópia do root, fora do checkout (que os contêineres montam com escrita): mudar os arquivos do repositório não
# muda o que roda no servidor até instalar de novo.
install -d -o root -g root -m 0755 "$LIB"
install -o root -g root -m 0644 "$SRC/agent.py" "$SRC/gateway.py" "$SRC/shell.bash" "$LIB/"
install -o root -g root -m 0755 "$SRC/login.sh" "$LIB/login.sh"

# A chave com que o app e o serviço assinam o que dizem um ao outro: criada aqui, mantida ao instalar de novo e nunca mostrada.
ORIGIN="$(/usr/bin/python3 -I - "$ROOT" "$APP" "$LIB/gateway.py" <<'PY'
import json, os, re, secrets, sys, urllib.parse

root, app, gateway = sys.argv[1:]
with open(os.path.join(root, '.env'), encoding='utf-8', errors='replace') as file:
    found = re.findall(r'^[ \t]*APP_URL[ \t]*=[ \t]*(?:"([^"\n]*)"|\'([^\'\n]*)\'|([^\s#]*))', file.read(), re.M)
url = urllib.parse.urlsplit(''.join(found[-1]) if found else '')
if not url.netloc or url.scheme not in ('http', 'https'):
    sys.exit('Falta o endereço do app (APP_URL) no .env.')
if url.scheme != 'https' and url.hostname not in ('localhost', '127.0.0.1'):
    sys.exit('O APP_URL do .env precisa começar com https: a senha do root passa por ele.')
origin = f'{url.scheme}://{url.netloc.lower()}'
with open(gateway, encoding='utf-8') as file:
    version = int(re.search(r'^VERSION = (\d+)', file.read(), re.M).group(1))


def put(folder, name, data, owner):
    """Um arquivo novo no lugar do antigo, só do dono dele, sem seguir nenhum link simbólico."""
    temporary = f'.{name}.{secrets.token_hex(8)}'
    with os.fdopen(os.open(temporary, os.O_CREAT | os.O_EXCL | os.O_WRONLY | os.O_NOFOLLOW, 0o600, dir_fd=folder), 'w', encoding='utf-8') as file:
        os.fchown(file.fileno(), owner.st_uid, owner.st_gid)
        json.dump(data, file)
    os.rename(temporary, name, src_dir_fd=folder, dst_dir_fd=folder)


# storage/ é gravável pelos contêineres: cada pasta do caminho é aberta a partir da anterior, e um link no lugar dela é recusado.
folder = os.open(root, os.O_RDONLY | os.O_DIRECTORY)
for name in ('storage', 'app'):
    folder = os.open(name, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=folder)
owner = os.fstat(folder)
try:
    os.mkdir('cli', 0o700, dir_fd=folder)
    os.chown('cli', owner.st_uid, owner.st_gid, dir_fd=folder, follow_symlinks=False)
except FileExistsError:
    pass
shared = os.open('cli', os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=folder)

os.makedirs('/etc/odsign', mode=0o700, exist_ok=True)
try:
    with open('/etc/odsign/cli.json', encoding='utf-8') as file:
        key = json.load(file)['key']
except (OSError, ValueError, KeyError, TypeError):
    key = ''
if not isinstance(key, str) or len(key) < 32:
    key = secrets.token_urlsafe(48)
private = os.open('/etc/odsign', os.O_RDONLY | os.O_DIRECTORY)
put(private, 'cli.json', {'key': key, 'origin': origin, 'app': app}, os.fstat(private))
put(shared, 'gateway.json', {'key': key, 'version': version}, owner)
print(origin)
PY
)"
HOST="${ORIGIN#*://}"
NAME="${HOST%%:*}"
case "$HOST" in *:*) PORT="${HOST##*:}" ;; *) PORT=443; [[ "$ORIGIN" == https:* ]] || PORT=80 ;; esac

cat > "$UNITS/odsign-cli.socket" <<UNIT
[Unit]
Description=ODSign - CLI do Superadmin: por onde o nginx entrega as conexões

[Socket]
ListenStream=/run/odsign-cli/gateway.sock
SocketUser=odsign-cli
SocketGroup=$WEB_GROUP
SocketMode=0660

[Install]
WantedBy=sockets.target
UNIT

# O serviço que fala com a internet: sem privilégio, sem ver os arquivos das pessoas nem sair deste servidor.
cat > "$UNITS/odsign-cli.service" <<UNIT
[Unit]
Description=ODSign - CLI do Superadmin: o serviço entre o navegador e o terminal do root
Requires=odsign-cli.socket
After=network.target

[Service]
User=odsign-cli
ExecStart=/usr/bin/python3 -I $LIB/gateway.py
SyslogIdentifier=odsign-cli
LoadCredential=cli.json:/etc/odsign/cli.json
StateDirectory=odsign-cli
StateDirectoryMode=0700
UMask=0077
Restart=on-failure
RestartSec=1
MemoryMax=512M
CapabilityBoundingSet=
NoNewPrivileges=yes
ProtectSystem=strict
ProtectHome=yes
PrivateTmp=yes
PrivateDevices=yes
ProtectProc=invisible
ProtectClock=yes
ProtectControlGroups=yes
ProtectHostname=yes
ProtectKernelLogs=yes
ProtectKernelModules=yes
ProtectKernelTunables=yes
LockPersonality=yes
MemoryDenyWriteExecute=yes
RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6
RestrictNamespaces=yes
RestrictRealtime=yes
RestrictSUIDSGID=yes
SystemCallArchitectures=native
SystemCallFilter=@system-service
SystemCallErrorNumber=EPERM
IPAddressDeny=any
IPAddressAllow=localhost
UNIT

cat > "$UNITS/odsign-cli-root.socket" <<UNIT
[Unit]
Description=ODSign - CLI do Superadmin: a porta que pede a senha do root

[Socket]
ListenStream=/run/odsign-cli/root.sock
SocketUser=root
SocketGroup=odsign-cli
SocketMode=0660
Accept=yes
MaxConnections=16

[Install]
WantedBy=sockets.target
UNIT

# Uma por tentativa de entrar. Começa sem privilégio e só vira root pelo su, com a senha: por isso, sem as travas do serviço de cima.
cat > "$UNITS/odsign-cli-root@.service" <<UNIT
[Unit]
Description=ODSign - CLI do Superadmin: uma sessão do root
CollectMode=inactive-or-failed

[Service]
User=odsign-cli
ExecStart=$LIB/login.sh
StandardInput=socket
StandardOutput=socket
StandardError=journal
SyslogIdentifier=odsign-cli
# O que foi deixado rodando de propósito (nohup, tmux) continua, e a falta de memória de um programa não derruba os terminais.
KillMode=process
OOMPolicy=continue
TasksMax=infinity
UNIT
systemctl daemon-reload
systemctl enable --quiet odsign-cli.socket odsign-cli-root.socket

[[ "$(passwd -S root 2>/dev/null | awk '{ print $2 }')" == "P" ]] || note "ATENÇÃO: o root deste servidor não tem senha, e é ela que a CLI pede. Crie uma longa, com o comando passwd."
[[ "$(curl -s -o /dev/null -m 10 -w '%{http_code}' -H "Host: $HOST" "$APP/up" || true)" == "200" ]] || note "ATENÇÃO: o app não respondeu em $APP, e é nele que o serviço confere quem pode ficar na CLI. Se o endereço é outro, rode de novo com ODSIGN_APP_LOCAL=http://…"

routed() { grep -qi '^x-odsign-cli:' < <(curl -sk -o /dev/null -D - -m 10 --resolve "$NAME:$PORT:127.0.0.1" "$ORIGIN$WHERE"); }
systemctl start odsign-cli.socket odsign-cli-root.socket || true
if routed; then
    note "O nginx já encaminha a CLI."
else
    SITE="$(grep -lsE "server_name[^;]*[[:space:]]${NAME//./\\.}[[:space:];]" /etc/nginx/sites-enabled/* /etc/nginx/conf.d/* | head -1 | xargs -r readlink -f || true)"
    note "FALTA O NGINX. No arquivo do site (${SITE:-o que tem o server_name $NAME}), dentro do server da porta $PORT e antes de 'location / {', cole:"
    sed -n '/# CLI do Superadmin/,/^  }/p' "$ROOT/docker/nginx/odsign-app.conf"
    echo "Depois: nginx -t && systemctl reload nginx"
fi
note "Quem usa a CLI precisa do módulo CLI ligado em Superadmin › Configurações › Equipe › Permissões."
[[ "${TERM_PROGRAM:-}" != "ODSign-CLI" ]] || note "Os terminais da CLI vão fechar agora, com este: entre de novo pela página."

# Por último: rodado de dentro da CLI, este reinício fecha o próprio terminal em que o instalador está.
systemctl restart odsign-cli.socket odsign-cli-root.socket odsign-cli.service
sleep 1
systemctl is-active --quiet odsign-cli.service || fail "O serviço não ficou no ar: veja journalctl -u odsign-cli."
note "CLI instalada, na versão $(sed -n 's/^VERSION = \([0-9]*\).*/\1/p' "$LIB/gateway.py"). Situação: systemctl status odsign-cli | Registros: journalctl -u 'odsign-cli*'"
