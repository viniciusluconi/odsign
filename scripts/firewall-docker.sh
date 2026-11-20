#!/usr/bin/env bash
# Filtra a porta original, antes da tradução que o Docker faz para a porta interna do container.
set -euo pipefail
iface=$(ip -4 -o route show default | awk 'NR==1 {print $5}')
[[ -n $iface ]]
for tool in iptables ip6tables; do
    "$tool" -w -S DOCKER-USER >/dev/null
    if ! "$tool" -w -S ODSIGN-PUBLISHED >/dev/null 2>&1; then "$tool" -w -N ODSIGN-PUBLISHED; fi
    "${tool}-restore" -w --noflush <<EOF
*filter
-F ODSIGN-PUBLISHED
-A ODSIGN-PUBLISHED -p tcp -m conntrack --ctorigdstport 80 -j RETURN
-A ODSIGN-PUBLISHED -p tcp -m conntrack --ctorigdstport 443 -j RETURN
-A ODSIGN-PUBLISHED -p udp -m conntrack --ctorigdstport 443 -j RETURN
-A ODSIGN-PUBLISHED -j DROP
COMMIT
EOF
    for bridge in docker0 br+; do
        rule=(-i "$iface" -o "$bridge" -m conntrack --ctstate NEW -j ODSIGN-PUBLISHED)
        "$tool" -w -C DOCKER-USER "${rule[@]}" 2>/dev/null || "$tool" -w -I DOCKER-USER "${rule[@]}"
    done
done
