#!/usr/bin/env bash
# Executado por um timer do root. Os marcadores evitam repetir o aviso a cada verificação.
set -euo pipefail
umask 077
state=${ODSIGN_SECURITY_STATE:-/var/lib/odsign-security}
compose=(docker compose -f docker-compose.yml -f docker-compose.override.yml)
report() {
    local event=$1 stamp="$state/alert-$1" now
    now=$(date +%s)
    if [[ -f $stamp ]] && ((now - $(stat -c %Y "$stamp") < 86400)); then return; fi
    logger -p authpriv.warning -t odsign-security "ODSign: $event"
    # O app pode não aceitar o aviso (fora do ar, ou de uma versão que ainda não o conhece): fica no journal, a próxima vez tenta
    # de novo, e a conferência segue. Parar aqui (set -e) esconderia o que vem depois, como o backup que falhou.
    "${compose[@]}" exec -T app php artisan odsign:security-alert "$event" && touch "$stamp" || true
}
# Com ODSIGN_HOST_FIREWALL=none (servidor dividido com o Orvya, sem o ufw; docs/instalacao.md), a proteção conferida é
# nenhuma porta de container do ODSign publicada fora de 127.0.0.1.
firewall_ok() {
    if [[ ${ODSIGN_HOST_FIREWALL:-ufw} == ufw ]]; then
        ufw status | grep -qx 'Status: active'
        return
    fi
    local ids
    ids=$("${compose[@]}" ps -q) && [[ -n $ids ]] || return 1
    # shellcheck disable=SC2086
    ! docker inspect -f '{{range $p, $b := .NetworkSettings.Ports}}{{range $b}}{{.HostIp}}{{"\n"}}{{end}}{{end}}' $ids |
        grep -v '^$' | grep -qvx '127.0.0.1'
}
case "${1:-monitor}" in
    scan)
        result=0
        clamdscan --stream --infected --no-summary storage/app > "$state/local-scan.log" || result=$?
        case $result in
            0) rm -f "$state/alert-malware" ;;
            1) report malware; exit 1 ;;
            *) report protection; exit 2 ;;
        esac
        ;;
    audit)
        result=0
        "${compose[@]}" exec -T app composer --no-plugins --no-scripts audit --locked --format=json > "$state/composer-audit.json.tmp" || result=1
        mv "$state/composer-audit.json.tmp" "$state/composer-audit.json"
        npm audit --ignore-scripts --json > "$state/npm-audit.json.tmp" || result=1
        mv "$state/npm-audit.json.tmp" "$state/npm-audit.json"
        if ((result)); then report dependencies; exit 1; fi
        rm -f "$state/alert-dependencies"
        ;;
    monitor)
        failures=$(journalctl -q -u ssh.service --since '5 minutes ago' --no-pager -o cat | awk '/Failed (password|publickey|keyboard-interactive)/ {n++} END {print n+0}')
        if ((failures >= 5)); then report ssh; fi
        web=$(curl -sS -o /dev/null --max-time 8 -w '%{http_code}' -H 'X-ODSign-WAF-Check: verify-block' https://app.odsign.com.br/up || true)
        if ! systemctl is-active --quiet clamav-daemon || ! systemctl is-active --quiet clamav-freshclam ||
            ! firewall_ok || [[ $web != 403 ]] ||
            ! curl -fsS -o /dev/null --max-time 8 https://app.odsign.com.br/up; then
            report protection
        else
            rm -f "$state/alert-protection"
        fi
        # O domínio curto, quando há um (SHORT_DOMAIN no .env): parado, os convites e os links que já saíram por ele não abrem. O
        # robots.txt vem do próprio app: confere o DNS, o certificado, o nginx, o WAF e a rota.
        short=$(sed -n 's/^SHORT_DOMAIN=//p' .env 2> /dev/null | tail -n 1 | tr -d "\"' \r" || true)
        if [[ -n $short ]] && ! curl -fsS -o /dev/null --max-time 8 "https://$short/robots.txt"; then
            report short_domain
        else
            rm -f "$state/alert-short_domain"
        fi
        # A fila e o agendador do app: conferidos aqui porque um agendador parado não avisa que parou.
        if "${compose[@]}" exec -T app php artisan system:check > /dev/null; then rm -f "$state/alert-queue"; else report queue; fi
        if systemctl is-failed --quiet odsign-backup-db.service ||
            [[ -z $(find /var/backups/odsign -maxdepth 1 -type f -name .last-remote-success -mmin -1800 -print -quit) ]] ||
            [[ -z $(find /var/backups/odsign -maxdepth 1 -type f -name 'odsign-*.tar.gz' -mmin -1800 -print -quit) ]] ||
            [[ -z $(find /var/backups/odsign -maxdepth 1 -type f -name .last-wal-base-success -mmin -1800 -print -quit) ]] ||
            [[ $("${compose[@]}" exec -T -u postgres postgres psql -Atc \
                "select coalesce(last_failed_time > coalesce(last_archived_time, 'epoch'), false) from pg_stat_archiver" \
                2>/dev/null) != f ]]; then
            report backup
        else
            rm -f "$state/alert-backup"
        fi
        ;;
    *) exit 2 ;;
esac
