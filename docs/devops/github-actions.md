# CI GitHub Actions

La CI (`.github/workflows/ci.yml`) joue le rôle d'environnement de préproduction automatisé : lint, analyse statique, migrations sur base éphémère et tests. Elle ne déploie rien (le déploiement sur le VPS relève de `vps-preprod.md`) et n'utilise aucun secret.

## Déclenchement et garde-fous

- Événements : `push` (toutes branches) et `pull_request`.
- `permissions: contents: read` : le jeton du workflow ne peut rien écrire.
- `concurrency` par branche ou PR ; `cancel-in-progress` seulement pour les `pull_request` (un push de branche n'interrompt jamais l'exécution précédente).
- `actions/checkout` avec `persist-credentials: false` : le jeton n'est pas laissé dans `.git/config`.
- Actions épinglées par SHA complet de commit, version en commentaire (SHA relevés par `git ls-remote` le 2026-12-08) : `actions/checkout` v4.4.0 (`11d5960a…`), `actions/cache` v4.3.0 (`0057852b…`), `shivammathur/setup-php` 2.40.0 (`eb7c497e…`, commit pointé par l'étiquette annotée). `.github/dependabot.yml` propose chaque semaine la mise à jour des actions et des dépendances Composer (PR à relire ; le SHA est mis à jour avec son commentaire).
- Délai maximal : 30 minutes (la suite de tests dure environ 4 à 5 minutes hors Docker 9p).

## Environnement du job

| Élément | Valeur |
| --- | --- |
| Runner | `ubuntu-latest` |
| PHP | 8.5, extensions `ctype, iconv, intl, mbstring, pdo_mysql, gd, zip` (celles du Dockerfile de dev), Composer 2, sans couverture |
| Base | service `mariadb:11.4`, mot de passe root éphémère, healthcheck `healthcheck.sh` |
| `APP_ENV` | `dev` pour le job (PHPStan lit le conteneur de dev) ; les commandes de base de test utilisent `--env=test`, PHPUnit force `test` |
| `DATABASE_URL` | `mysql://root:…@127.0.0.1:3306/app?serverVersion=11.4.0-MariaDB` ; en env `test` Doctrine ajoute `_test` : base `app_test` |
| `MAILER_DSN` | `null://null` (aucun SMTP) |
| `LOCK_DSN` | `flock` |
| Secrets | aucun : `APP_SECRET` vient de `.env.dev` / `.env.test` (valeurs de dev/test déjà versionnées, sans valeur en production) |

Le service MariaDB est joint par `127.0.0.1:3306` (port publié sur le runner). Aucun conteneur de la stack de dev n'est nécessaire.

## Étapes (dans l'ordre)

0. `composer validate --strict --no-check-publish` (projet applicatif, jamais publié sur Packagist : pas de `name`/`description` exigés ; avant l'installation).
1. `composer install` (cache des fichiers Composer clé sur `composer.lock`). Les `auto-scripts` exécutent `cache:clear`, `assets:install` et `importmap:install` (ce dernier télécharge les modules JS : accès réseau requis).
1b. `composer audit --locked` et `php bin/console importmap:audit` (avis de sécurité des dépendances PHP et JS ; la CI échoue si une faille connue est signalée).
2. Création de `public/uploads/products` (non versionné ; Liip y lit ses sources).
3. `php bin/console cache:warm --env=dev` : PHPStan lit `var/cache/dev/App_KernelDevDebugContainer.xml`.
4. `composer phpstan` (niveau 6 sur `src/`, sans baseline).
5. `lint:container`, puis `lint:container` en prod (`APP_ENV=prod APP_DEBUG=0 APP_SECRET=ci-test-secret TRUSTED_HOSTS='^localhost$'` : vérifie la compilation et la résolution des variables d'environnement de production), `lint:twig templates/`, `lint:yaml config/ .github/`.
6. `doctrine:database:create --env=test --if-not-exists` puis `doctrine:migrations:migrate --env=test -n` : les migrations sont jouées sur une base vide. Foundry (`reset.mode: auto`) refait ensuite cette opération avant les tests.
7. `doctrine:schema:validate --env=test` : le mapping et les migrations doivent être synchrones.
8. `php bin/phpunit` (échoue sur dépréciation, notice ou avertissement : `phpunit.dist.xml`).

## Job « Images et compose de préproduction »

Indépendant du précédent, sans publication ni secret (valeurs factices dans `env`) : `docker compose config` sur `deploy/preprod/compose.yaml`, construction des cibles `app` et `web`, `nginx -t` dans l'image `web`, puis `bin/console about` dans l'image `app` (exécute le point d'entrée et `bin/verifier-prod.sh`). Délai maximal : 20 minutes.

## Reproduire en local

Dans la stack de dev : `docker compose exec php composer phpstan`, les `lint:*`, `doctrine:schema:validate --env=test` et `php bin/phpunit` (voir `docker-setup.md`). L'écart avec la CI : la base de dev est `database`, celle de la CI est `127.0.0.1`.

## Limites et suites possibles

- La CI ne déploie rien : le déploiement relève de Dokploy (`vps-preprod.md`), qui n'attend pas la CI.
- Le dépôt n'a pas encore été poussé avec ce workflow : la première exécution réelle (PHP 8.5 sur `setup-php`, `importmap:install`) reste à constater sur GitHub.

## Durcissement de production (configuration, hors CI)

Dans `config/packages/framework.yaml` (`when@prod`) :

- `session.cookie_secure: true` (avec `httponly` et `samesite: lax`) ; le cookie remember-me est déjà `secure: true` en prod.
- `trusted_hosts: '%env(TRUSTED_HOSTS)%'` : UNE expression régulière, toujours ancrée (`^…$`), alternatives séparées par `|` (ex. `^preprod\.example\.org$`). Sans ancres, `example.org.evil.tld` serait accepté. Valeur par défaut dans `.env` : `^(localhost|127\.0\.0\.1)$` (à remplacer par le domaine réel). Un autre hôte reçoit une réponse 400.
- `trusted_proxies` : variable `SYMFONY_TRUSTED_PROXIES`, non définie par défaut (aucun proxy cru). Y mettre **l'IP exacte du proxy TLS** : une adresse d'un réseau Docker dédié à IPAM fixe (sous-réseau et IP du proxy déclarés dans le compose), ou `127.0.0.1` si le proxy tourne sur l'hôte. **Ne pas utiliser `REMOTE_ADDR`** (tout appelant devient « proxy ») **ni un CIDR large** comme `172.18.0.0/16` (n'importe quel conteneur du réseau pourrait alors usurper `X-Forwarded-For`).
- `trusted_headers: ['x-forwarded-for', 'x-forwarded-proto']`. `X-Forwarded-Host` et `-Port` sont volontairement retirés : le proxy transmet l'en-tête `Host` d'origine (`proxy_set_header Host $host;`), validé par `trusted_hosts`, ce qui supprime un vecteur de falsification de l'hôte et des URL générées.
- `DEFAULT_URI` doit être en `https://` en production (liens des emails et des commandes CLI).

Aucun de ces réglages ne s'applique en dev ni en test.

### Proxy TLS : règles à respecter

1. Le nginx de l'application ne doit **pas** être publié publiquement : lier son port à `127.0.0.1` seulement (ou à un réseau Docker interne). Seul le proxy TLS écoute sur Internet. Un client qui atteindrait directement l'application pourrait envoyer ses propres `X-Forwarded-*`.
2. Le proxy TLS doit **écraser** (et non compléter) les en-têtes :

```nginx
proxy_set_header Host $host;
proxy_set_header X-Forwarded-For $remote_addr;
proxy_set_header X-Forwarded-Proto $scheme;
proxy_set_header X-Forwarded-Host $host;
proxy_set_header X-Forwarded-Port $server_port;
```

   (`$remote_addr` et non `$proxy_add_x_forwarded_for`, qui ajouterait à la valeur envoyée par le client.) Les deux derniers en-têtes sont ignorés par l'application (voir ci-dessus) ; les poser reste inoffensif.
3. Test de non-régression : `tests/Security/ProxysDeConfianceTest.php` vérifie qu'un `X-Forwarded-For` venant d'une IP non listée est ignoré.

### Symptômes d'un proxy mal déclaré

- **Sans `SYMFONY_TRUSTED_PROXIES`** : Symfony voit l'IP du proxy pour tous les clients. Le `login_throttling` de la connexion (limite par IP) devient une limite globale : quelques échecs de connexion bloquent **tous** les utilisateurs, pas seulement l'inscription ; le limiteur d'inscription et de commande se comporte de même.
- **Sans proxy de confiance, avec `cookie_secure: true`** : Symfony croit être en HTTP, ne pose pas le cookie de session sécurisé ; la connexion échoue **sans message d'erreur** (retour sur le formulaire, ou déconnexion immédiate), et le CSRF sans état refuse les formulaires. Premier réflexe : vérifier `SYMFONY_TRUSTED_PROXIES`, `X-Forwarded-Proto` et `DEFAULT_URI`.
- **Proxy trop largement déclaré** (`REMOTE_ADDR`, CIDR large) : un tiers usurpe son IP et contourne les limiteurs.

### Gabarit nginx de production

`docker/nginx/templates/default.conf.template` (et `securite-entetes.inc.template`), intégré à l'image `web` : voir `vps-preprod.md`. La préproduction Dokploy diffère du proxy décrit ci-dessus : aucun proxy de confiance côté Symfony, `HTTPS on` fixé par nginx et IP réelle par `real_ip`.

### Contrôle avant `composer dump-env prod`

`bin/verifier-prod.sh` lit les variables d'environnement (à défaut `.env.local`) et échoue (code 1) si `APP_SECRET` fait moins de 32 caractères ou est celui de `.env.dev`, si `DEFAULT_URI` ne commence pas par `https://`, ou si `APP_DEBUG` n'est pas `0` ; il avertit si `PAIEMENT_FACTICE_AUTORISE=true`. Usage sur le serveur :

```sh
sh bin/verifier-prod.sh && composer dump-env prod
```

## Secrets de production (procédure, rien n'est créé ici)

`APP_SECRET` de `.env.dev` est dans l'historique git : ne jamais le réutiliser. Deux options :

- variable d'environnement du serveur (fichier lisible par root seulement, `EnvironmentFile` du service, ou `.env.local` hors git) :
  `APP_SECRET=$(openssl rand -hex 32)` ;
- coffre Symfony : `php bin/console secrets:set APP_SECRET --env=prod` (clés dans `config/secrets/prod/`, la clé privée `prod.decrypt.private.php` est ignorée par git et déployée à part ; seule la clé publique et les valeurs chiffrées sont versionnables), puis fournir `SYMFONY_DECRYPTION_SECRET` au serveur si la clé est transmise sous forme de variable.

À faire aussi côté serveur : `APP_ENV=prod`, `APP_DEBUG=0`, `composer install --no-dev --optimize-autoloader`, `composer dump-env prod`, `PAIEMENT_FACTICE_AUTORISE=false`, ne jamais charger les fixtures (comptes `admin` / `client`), partir de `php.ini-production`.
