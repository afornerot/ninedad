# NineDad

Outil d'aide à la décision collaboratif pour les audits RSE (Responsabilité Sociale des Entreprises). NineDad facilite la proposition, la discussion, le vote et la documentation des initiatives de Numérique Responsable (NR) au sein des organisations.

## Fonctionnalités

- **Projets collaboratifs** : Création et gestion de projets NR avec participants, échéances et descriptions markdown
- **Système de vote** : Workflow de vote structuré (Brouillon → À voter → Voté → Archivé) avec options de vote et arguments pour/contre
- **Gestion par groupes** : Organisation thématique avec pads collaboratifs (Etherpad)
- **Suivi chronologique** : Historique complet de toutes les modifications apportées aux projets
- **Génération de rapports** : Rapports markdown automatiques uploadés vers Nextcloud
- **Partage sécurisé** : Liens à token pour accès lecture seule

## Prérequis

- Docker et Docker Compose

## Installation avec Docker

```bash
# Cloner le projet
git clone https://github.com/afornerot/ninedad.git
cd ninedad

# Créer le fichier .env.local (voir section Configuration)
cp .env .env.local

# Démarrer les containers (l'entrypoint initialise automatiquement la BDD)
docker-compose up -d
```

### Permissions sur les répertoires d'upload

Les répertoires `uploads/` et `public/uploads/` doivent être accessibles en écriture par le serveur web :

```bash
# Depuis l'hôte (selon votre configuration de volumes)
chown -R 82:82 public/uploads uploads
```

## Configuration

Éditer le fichier `.env.local` avant de démarrer les containers :

```env
DATABASE_URL="mysql://user:pass@db:3306/ninedad"
MODE_AUTH=SQL|CAS|OIDC
```

### Authentification CAS/OIDC

```env
CAS_HOST=cas.example.com
CAS_PORT=443
CAS_PATH=/cas
OIDC_ISSUER=https://...
OIDC_CLIENTID=...
OIDC_CLIENTSECRET=...
```

## Utilisation

### Démarrage

```bash
docker-compose up -d
```

### Arrêt

```bash
docker-compose down
```

### Accès

- Application : [http://localhost:8000](http://localhost:8000)
- Adminer (base de données) : [http://localhost:8080](http://localhost:8080)

## Commandes utiles

```bash
# Clear cache
docker exec ninedad bin/console cache:clear

# Mise à jour schéma BDD (si besoin)
docker exec ninedad bin/console d:s:u --force

# Logs
docker logs -f ninedad
```

## License

Voir fichier [LICENSE](./LICENSE).
