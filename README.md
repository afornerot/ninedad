# Ninedad

Application Symfony d'aide à la **décision collégiale** avec **vote électronique anonyme et
vérifiable**, en déléguant l'urne à [Belenios](https://www.belenios.org/) (chiffrement ElGamal,
tally homomorphe, trustees threshold).

Ninedad orchestre le workflow (propositions, statuts, électorats, trustees) ; Belenios est le
moteur cryptographique de l'urne ; un fournisseur d'identité OIDC assure le SSO commun.

---

## Stack

- **PHP 8.2 / Symfony 7.2**, Doctrine ORM, MariaDB
- **Belenios 3.3.0** (build release depuis les sources, mode threshold)
- **IdP OIDC de test** ([scottbass3/oidc-test-idp](https://github.com/scottbass3/oidc-test-idp))
- **Mailpit** (relais SMTP + UI de consultation des mails)
- Le tout orchestré par **Docker Compose**

## Services & ports

| Service | Rôle | URL |
|---|---|---|
| `ninedad` | l'application | http://localhost:8015 |
| `belenios` | urne de vote | http://localhost:8001 |
| `idp` | fournisseur OIDC (SSO) | http://172.28.0.1:9000 (admin: `/admin`) |
| `mailpit` | mails (credentials, liens trustees) | http://localhost:8026 |
| `mariadb` | base de données | (interne) |
| `adminer` | admin BDD | http://localhost:6015 |
| `etherpad` | pads collaboratifs | http://localhost:9015 |

> L'issuer OIDC est l'IP de **passerelle du réseau docker** (`172.28.0.1`, subnet fixe dans
> `compose.yaml`) : joignable à l'identique par le navigateur et les conteneurs, **indépendant
> du réseau/DHCP**.

---

## Démarrage

### 1. Lancer la stack

```bash
docker compose up -d
```

Récupère l'image Belenios depuis le registry et crée conteneurs/volumes. (Si l'image n'existe
pas encore sur le registry, la construire d'abord : `make belenios-build`, cf. section
« Image Belenios ».)

### 2. Corriger les permissions des volumes, puis redémarrer

Les dossiers bind sont créés en **root** par docker au 1er `up` → certains conteneurs échouent
tant qu'on ne les rend pas inscriptibles par leur utilisateur :

```bash
sudo chown -R 5001:0  volume/etherpad
sudo chown -R 101:102 uploads public/uploads
docker compose restart etherpad ninedad
```

### 3. Initialiser l'application

```bash
docker compose exec ninedad php bin/console app:init      # crée le compte admin
```

Auth = **OIDC** : ouvrir http://localhost:8015 → redirection vers l'IdP → choisir un compte
(`admin`, `alice`, `bob` seedés). Le user est auto-provisionné dans ninedad.

### 4. Créer le compte de service Belenios (une fois, pour l'API)

```bash
./misc/docker/belenios/create-service-account.sh        # service / changeme
```

---

## Cycle de vie d'un vote

```
Brouillon ──(admin/participant, exige compte Belenios de l'auteur)──▶ Prêt
Prêt ──(recrutement trustees volontaires + validation admin + cérémonie DKG)──▶ Vote en cours
Vote en cours ──(clôture auto à Fin du vote, puis dépouillement quorum trustees)──▶ Voté
Voté ──(ReportCommand)──▶ Archivé
```

- **Brouillon** : édition. L'auteur doit renseigner son **id de compte Belenios** (profil, cf.
  `http://localhost:8001/admin#profile`) pour être propriétaire du vote.
- **Prêt** : l'élection Belenios est créée (électeurs = membres de l'électorat de la nature,
  credentials générés). Les électeurs se portent **trustees volontaires** ; un **admin valide**
  la liste (bouton « Valider la liste des trustees ») → chaque trustee reçoit par email son lien
  de **cérémonie de clé (DKG)**.
- **Vote en cours** : ouvert quand la cérémonie est finie. Les électeurs votent (SSO OIDC).
  Clôture automatique à *Début + Durée*.
- **Voté** : « Importer le résultat » calcule le tally, envoie aux trustees leurs liens de
  déchiffrement ; quand le quorum a déchiffré, le résultat est publié et importé.

### Modèle threshold (k parmi N)

- **N** = nombre de trustees (volontaires validés). **k** = quorum requis pour déchiffrer.
- `N − k` = nombre de pertes de clé tolérées. Contrainte : `1 ≤ k < N`.
- N (minimum) et k sont configurables **par électorat** (Admin → Électorats).
- Les liens trustees sont des **URL-capacité** (le token = l'authentifiant) : envoyés
  individuellement par email, jamais affichés.

---

## Administration (ROLE_ADMIN)

Menu latéral (icône engrenage) :

- **Utilisateurs** : comptes + rôles.
- **Projets** : les votes.
- **Électorats** : pour chaque nature (Collective / Stratégique / Tactique), les utilisateurs
  autorisés à voter + `N` (trustees min) + `k` (quorum). Un vote a pour électorat les membres
  de la catégorie de sa nature.

Commandes utiles :

```bash
docker compose exec ninedad php bin/console app:init          # comptes admin
docker compose exec ninedad php bin/console app:role          # attribuer un rôle
docker compose exec ninedad php bin/console app:import:daddy  # jeu de données démo
```

---

## Configuration (`.env` / `compose.yaml`)

| Variable | Rôle |
|---|---|
| `MODE_AUTH` | `OIDC` (SSO), `CAS` ou `SQL` |
| `OIDC_ISSUER` / `OIDC_CLIENTID` / `OIDC_CLIENTSECRET` / `OIDC_REDIRECTURI` | client OIDC ninedad |
| `BELENIOS_API_URL` | appels serveur → urne (`http://belenios:8001`) |
| `BELENIOS_PUBLIC_URL` | redirection navigateur → urne (`http://localhost:8001`) |
| `BELENIOS_AUTH_SERVICE` / `BELENIOS_API_USER` / `BELENIOS_API_PASSWORD` | compte de service API |
| `MAILER_DSN` | relais mail (`smtp://mailpit:1025`) |

Config Belenios : `misc/docker/belenios/` (Dockerfile, `ocsigenserver.conf.in`, sendmail).

---

## Dépannage

- **Belenios / login OIDC en timeout (`EHOSTUNREACH`/`ETIMEDOUT`)** : l'issuer OIDC est figé sur
  `172.28.0.1` (passerelle docker, subnet fixe). Si le problème persiste, c'est probablement que la passerelle docker est différente dans cet environnement. 
  Vérifier que le port 9000 de l'idp est bien publié et joignable :
  `curl http://172.28.0.1:9000/.well-known/openid-configuration`.
- **`Permission denied` (uploads / etherpad / belenios data)** : cf. étape 2 (chown des volumes).
- **Passage à Prêt : « Aucun électeur défini »** : configurer l'électorat de la nature du vote
  (Admin → Électorats).
- **Passage à Prêt : erreur compte Belenios** : renseigner son id de compte dans son profil.
- **`403` au passage à Prêt (login API)** : compte de service Belenios absent → rejouer
  `misc/docker/belenios/create-service-account.sh`.
- **Consulter les mails** (credentials votants, liens trustees) : http://localhost:8026
