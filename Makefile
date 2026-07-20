# Makefile — build/push de l'image Belenios figée.
#
# L'image Belenios est construite depuis les sources amont (misc/belenios) puis poussée sur un
# registry, pour éviter de la recompiler à chaque fois. En usage courant :
#   docker compose pull belenios   # récupère l'image (pas besoin des sources)
#   docker compose up -d
# Pour (re)construire/mettre à jour l'image (mainteneur) :
#   make belenios-update

# Variables surchargeables : `make belenios-update BELENIOS_TAG=3.4.0`
BELENIOS_TAG        ?= 3.3.0
BELENIOS_REGISTRY   ?= reg.cadoles.com/cadoles
BELENIOS_IMAGE      ?= $(BELENIOS_REGISTRY)/ninedad-belenios:$(BELENIOS_TAG)
BELENIOS_REPO       ?= https://github.com/glondu/belenios.git
BELENIOS_SRC        ?= misc/belenios
BELENIOS_DOCKERFILE ?= misc/docker/belenios/Dockerfile

.PHONY: belenios-clone belenios-build belenios-push belenios-update belenios-pull help

help:
	@echo "Cibles Belenios :"
	@echo "  belenios-update  clone/checkout les sources au tag, build ET push l'image"
	@echo "  belenios-build   clone/checkout + build local (tag $(BELENIOS_IMAGE))"
	@echo "  belenios-push    push l'image sur le registry"
	@echo "  belenios-pull    docker compose pull belenios (récupère l'image, sans sources)"
	@echo "Variables : BELENIOS_TAG, BELENIOS_REGISTRY, BELENIOS_IMAGE"

# Récupère les sources Belenios et se place sur le tag voulu (idempotent).
belenios-clone:
	@if [ ! -d "$(BELENIOS_SRC)/.git" ]; then \
		echo ">> clone $(BELENIOS_REPO) -> $(BELENIOS_SRC)"; \
		git clone "$(BELENIOS_REPO)" "$(BELENIOS_SRC)"; \
	fi
	@echo ">> checkout tag $(BELENIOS_TAG)"
	@cd "$(BELENIOS_SRC)" && git fetch --tags --quiet && git checkout --quiet "$(BELENIOS_TAG)"

# Construit l'image depuis les sources (contexte = sources, Dockerfile hors contexte).
belenios-build: belenios-clone
	@echo ">> build $(BELENIOS_IMAGE)"
	docker build -f "$(BELENIOS_DOCKERFILE)" -t "$(BELENIOS_IMAGE)" "$(BELENIOS_SRC)"

belenios-push:
	@echo ">> push $(BELENIOS_IMAGE)"
	docker push "$(BELENIOS_IMAGE)"

# Met à jour l'image figée : sources -> build -> push.
belenios-update: belenios-build belenios-push
	@echo ">> image $(BELENIOS_IMAGE) construite et poussée."

belenios-pull:
	docker compose pull belenios
