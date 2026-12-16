#!/bin/bash
# Debian MB8 hosts using Apache. Preserve existing PBX listeners and proxies.
set -euo pipefail
case "${1:-}" in
  dependencies)
    packages=(rsync python3-gtts sox libsox-fmt-mp3 espeak-ng)
    missing=()
    for p in "${packages[@]}"; do
      if ! dpkg-query -W -f='${Status}' "$p" 2>/dev/null | grep -qx 'install ok installed'; then
        missing+=("$p")
      fi
    done
    if (( ${#missing[@]} )); then
      apt-get update
      DEBIAN_FRONTEND=noninteractive apt-get install -y "${missing[@]}"
    fi
    /usr/bin/python3 -I -c 'import gtts'
    ;;
  configure)
    install -d -m 0700 -o asterisk -g asterisk /var/cache/mbilling-gtts
    echo 'd /var/cache/mbilling-gtts 0700 asterisk asterisk 1d' > /etc/tmpfiles.d/mbilling-gtts.conf
    cd /etc/asterisk
    if [[ ! -e mbilling-websocket-proxy ]]; then
      if grep -Eiq '^[[:space:]]*enabled[[:space:]]*=[[:space:]]*(yes|true|1)' http.conf ||
         grep -Eiq '^[[:space:]]*protocol[[:space:]]*=[[:space:]]*wss?' pjsip.conf; then
        echo 'Existing WebSocket or HTTP listener preserved. Verify your Webphone proxy and TLS settings.'
      else
        a2enmod proxy proxy_http proxy_wstunnel ssl
        cat > /etc/apache2/conf-available/mbilling-webphone.conf <<'APACHE'
<LocationMatch "^/mbilling/ws$">
    Require ssl
</LocationMatch>
ProxyPassMatch "^/mbilling/ws$" "ws://127.0.0.1:8088/ws"
APACHE
        a2enconf mbilling-webphone
        apache2ctl configtest
        # Keep the existing general section and remove inactive sample defaults.
        grep -Eiq '^\[general\]' http.conf || printf '\n[general]\n' >> http.conf
        sed -i -E '/^[[:space:]]*(enabled|bindaddr|bindport)[[:space:]]*=/Id' http.conf
        cat > mbilling-http.conf <<'HTTP'
[general](+)
enabled=yes
bindaddr=127.0.0.1
bindport=8088
HTTP
        cat > mbilling-ws.conf <<'WS'
[transport-mbilling-ws]
type=transport
protocol=ws
bind=127.0.0.1
WS
        for pair in 'http.conf mbilling-http.conf' 'pjsip.conf mbilling-ws.conf'; do
          read -r config extra <<< "$pair"
          grep -Fxq "#include $extra" "$config" || printf '\n#include %s\n' "$extra" >> "$config"
        done
        systemctl reload apache2
        touch mbilling-websocket-proxy
        echo 'Webphone needs trusted HTTPS on Apache. Restart Asterisk during a maintenance window to activate the new transport.'
      fi
    fi
    ;;
  *) exit 2 ;;
esac
