#!/bin/sh
# Crée le compte de service password « local » utilisé par BeleniosClient pour l'API headless.
# À rejouer si le volume belenios-data est réinitialisé (le password_db.csv y est persistant).
# Les identifiants doivent correspondre à BELENIOS_API_USER / BELENIOS_API_PASSWORD (compose).
set -e
USER="${1:-service}"
PASS="${2:-changeme}"
EMAIL="${3:-service@ninedad.local}"
DB=/home/belenios/data/password_db.csv

docker exec ninedad-belenios sh -c '
  cd /home/belenios/belenios
  if grep -q "^'"$USER"'," '"$DB"' 2>/dev/null; then
    echo "compte '"$USER"' déjà présent"; exit 0
  fi
  entry=$(printf "%s" "'"$PASS"'" | ./_run/usr/bin/belenios-tool hash-password)
  echo "'"$USER"',$entry,'"$EMAIL"'" >> '"$DB"'
  echo "compte '"$USER"' créé"
'
docker compose restart belenios >/dev/null
echo "belenios redémarré (password_db rechargé)"
