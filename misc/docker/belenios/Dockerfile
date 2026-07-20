# Image Belenios de PRODUCTION pour ninedad.
# Contexte de build = le clone des sources Belenios (misc/belenios, tag 3.3.0).
# Build en mode RELEASE (optimisé, sans asserts de debug) via `make build-release-server`.
# Ajoute msmtp (envoi de mail vers un relais SMTP : mailpit en test, relais réel en prod).
# La config, le wrapper sendmail, le vardir persistant et l'auth sont fournis au runtime
# via compose (environment + volumes), pas ici.
FROM glondu/beleniosbase:20260425-1

USER root
RUN apt-get update \
    && apt-get install -y --no-install-recommends msmtp ca-certificates \
    && rm -rf /var/lib/apt/lists/*
USER belenios

# Répertoire de données persistant, créé propriété de l'utilisateur belenios pour qu'un
# volume docker nommé monté ici hérite du bon propriétaire (évite les EACCES).
RUN mkdir -p /home/belenios/data

ADD --chown=belenios . /home/belenios/belenios
WORKDIR /home/belenios/belenios
RUN . /home/belenios/.belenios/env.sh && make build-release-server

# Lanceur du serveur installé (_run/usr/...) ; respecte BELENIOS_CONFIG/VARDIR/SENDMAIL fournis
# par compose. (Le script vit sous demo/ mais reste un simple lanceur, valable en release.)
CMD ["./demo/run-server.sh"]
