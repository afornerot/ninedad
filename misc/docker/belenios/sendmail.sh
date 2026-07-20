#!/bin/sh
# Wrapper « sendmail » pour Belenios : relaie le mail (reçu sur stdin) vers un relais SMTP
# via msmtp. Belenios (ocamlnet Netsendmail) appelle ce binaire avec des options puis les
# adresses destinataires en arguments ; on ne garde que les tokens ressemblant à un email.
# Relais et expéditeur configurables par variables d'environnement.
recipients=""
for a in "$@"; do
    case "$a" in
        *@*) recipients="$recipients $a" ;;
    esac
done

exec msmtp \
    --host="${BELENIOS_SMTP_HOST:-mailpit}" \
    --port="${BELENIOS_SMTP_PORT:-1025}" \
    --auth=off --tls=off \
    --from="${BELENIOS_MAIL_FROM:-belenios@ninedad.local}" \
    $recipients
