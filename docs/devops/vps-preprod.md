# Préproduction sur VPS Ubuntu avec Dokploy

Ce guide déploie la boutique comme service « Docker Compose » de Dokploy, derrière Traefik (TLS Let's Encrypt).

**Audit de sécurité** (`auditeur-securite`) passé le 2026-12-26 sur `deploy/preprod/`, `docker/prod/`, `docker/nginx/templates/` et ce guide ; ses corrections sont intégrées. Les limites acceptées sont au § 19. Refaire un audit après tout changement de ces fichiers.

La préproduction est **ouverte à tous** (pas d'authentification devant le site).

**Ce qui a été vérifié et ce qui ne l'a pas été.** La pile (build, démarrage à froid, migrations, parcours d'achat, volumes) a été testée sur un poste de développement (WSL), avec un réseau `dokploy-network` temporaire et une surcharge imitant celle de Dokploy. **Rien n'a été testé sur un vrai serveur** : installation de Dokploy, Traefik, certificat, DNS, pare-feu, sauvegardes, auto-déploiement et retour arrière sont décrits d'après le fonctionnement de Dokploy et sont à confirmer au premier déploiement (les libellés de l'interface peuvent différer selon la version).

## 1. Ce qui est déployé

| Service | Rôle | Exposition |
| --- | --- | --- |
| `web` | nginx, fichiers statiques et proxy FastCGI | Traefik seulement (port 80 interne) |
| `php` | php-fpm 8.5 | réseau interne, alias `sylphea-php` |
| `worker` | `messenger:consume async` (emails) | réseau interne |
| `migrate` | migrations Doctrine, une fois par déploiement ; `php` et `worker` attendent sa réussite | réseau interne |
| `database` | MariaDB 11.4 | réseau `donnees`, sans accès sortant |
| `mailer` | Mailpit, capture tous les emails | réseau `courrier` (avec `php` et `worker`), interface sur `127.0.0.1:8025` du serveur |

Volumes nommés (conservés entre les déploiements) : `database_data`, `uploads` (images produits), `media` (miniatures), `sessions`, `share` (`cache.app`, donc compteurs des limiteurs). Ils sont préfixés par le nom d'application Dokploy (`<appName>_uploads`…) : supprimer puis recréer le service crée des volumes neufs.

Fichiers : `deploy/preprod/compose.yaml`, `deploy/preprod/.env.example`, `docker/prod/`, `docker/nginx/templates/`, `.dockerignore`.

Le paiement est **simulé et activé** (`PAIEMENT_FACTICE_AUTORISE=true`, variable obligatoire) : aucun argent réel. Toute personne qui s'inscrit peut « payer » une commande, ce qui décrémente le stock. Mettre `false` pour une vraie production. Les plafonds qui limitent l'épuisement du stock sont au § 11.

## 2. Prérequis

- VPS Ubuntu 24.04 LTS, 4 Go de RAM conseillés, 30 Go de disque.
- Ports 80 et 443 libres. **Aucun autre port ouvert sur Internet** (hors SSH), y compris 3000.
- Un nom de domaine (ou sous-domaine) dont vous gérez le DNS.
- Un accès SSH avec un compte pouvant utiliser `sudo`.
- La limite de mémoire cumulée des conteneurs est d'environ 2,3 Go, hors Dokploy. La construction des images se fait sur le serveur : prévoir de la mémoire libre (un fichier d'échange de 2 Go est prudent).

## 3. Sécuriser le serveur (avant d'installer Dokploy)

### Pare-feu du fournisseur

À régler **en premier**, dans la console de l'hébergeur : tout refuser en entrée sauf **22/tcp, 80/tcp, 443/tcp** (et 443/udp si HTTP/3 est utilisé). Ni 3000, ni les ports de Docker Swarm (**2377/tcp, 7946/tcp et udp, 4789/udp**), que l'installation de Dokploy ouvre sur l'hôte.

**Docker contourne UFW pour les ports publiés** : UFW seul ne protège pas le port 3000.

### SSH

1. `sudo apt update && sudo apt upgrade`.
2. Copier sa clé (`ssh-copy-id utilisateur@serveur`) et vérifier la connexion dans un second terminal.
3. sshd retient la **première** valeur lue : créer `/etc/ssh/sshd_config.d/00-durcissement.conf` (lu avant les fichiers du fournisseur, comme `50-cloud-init.conf`) :

```
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin prohibit-password
```

4. **En gardant une session ouverte**, contrôler puis recharger :

```sh
sudo sshd -t
sudo sshd -T | grep -Ei 'passwordauthentication|kbdinteractive|permitrootlogin'
sudo systemctl reload ssh
```

Les trois valeurs affichées doivent être celles ci-dessus (`prohibit-password` peut s'afficher `without-password`). Ouvrir une nouvelle connexion avant de fermer la session.

5. Activer les mises à jour de sécurité automatiques (`unattended-upgrades`).

### Sans pare-feu fournisseur

Deux protections sont alors nécessaires (non testées sur un serveur) :

- **UFW** pour les services de l'hôte, dont les ports Swarm : `sudo ufw default deny incoming`, `sudo ufw allow 22,80,443/tcp`, `sudo ufw enable`.
- la chaîne **`DOCKER-USER`** pour les ports publiés par Docker (dont 3000). Ajouter à la fin de `/etc/ufw/after.rules`, en remplaçant `eth0` par l'interface publique (`ip route show default`), puis `sudo ufw reload` (redémarrer le serveur et revérifier) :

```
*filter
:DOCKER-USER - [0:0]
-A DOCKER-USER -i eth0 -m conntrack --ctstate ESTABLISHED,RELATED -j RETURN
-A DOCKER-USER -i eth0 -p tcp -m conntrack --ctorigdstport 80 --ctdir ORIGINAL -j RETURN
-A DOCKER-USER -i eth0 -p tcp -m conntrack --ctorigdstport 443 --ctdir ORIGINAL -j RETURN
-A DOCKER-USER -i eth0 -p udp -m conntrack --ctorigdstport 443 --ctdir ORIGINAL -j RETURN
-A DOCKER-USER -i eth0 -j DROP
COMMIT
```

Si le serveur a une IPv6 publique, faire l'équivalent dans `/etc/ufw/after6.rules`.

## 4. Installer Dokploy

Pare-feu en place, installer :

```sh
curl -sSL https://dokploy.com/install.sh | sudo sh
```

(Script distant exécuté en root : le télécharger et le relire avant si vous le souhaitez.)

**Ne jamais ouvrir 3000 au public.** Depuis votre poste :

```sh
ssh -L 3000:127.0.0.1:3000 utilisateur@serveur
```

1. Ouvrir `http://localhost:3000` et créer **immédiatement** le compte administrateur.
2. Activer la **double authentification** du compte.
3. Dans les réglages du serveur web de Dokploy, attribuer un domaine HTTPS au panneau (enregistrement DNS à créer, § 5) et **vérifier la connexion par ce domaine**.
4. Dépublier le port (commande de la documentation Dokploy) :

```sh
sudo docker service update --publish-rm "published=3000,target=3000,mode=host" dokploy
```

Une mise à jour ou une réinstallation de Dokploy peut le republier : le revérifier ensuite.

### Vérifier de l'extérieur

Depuis une autre machine :

```sh
nmap -Pn -p 22,80,443,2377,3000,7946,8025 IP_DU_SERVEUR
sudo nmap -Pn -sU -p 4789,7946 IP_DU_SERVEUR
```

Seuls 22, 80 et 443 doivent être `open`. En UDP, `open|filtered` ne prouve rien à lui seul : contrôler alors la règle de pare-feu.

## 5. DNS

Créer un enregistrement `A` du domaine de préproduction vers l'IP du serveur. **Pas d'enregistrement `AAAA` par défaut** : Docker peut relayer l'IPv6 en masquant l'adresse du client, et toutes les limites de débit deviendraient alors communes. N'en ajouter un que si les journaux de `web` montrent la vraie adresse IPv6 du client. Vérifier avec `dig +short preprod.example.org` avant de demander le certificat.

Si un CDN ou un second proxy est placé devant Traefik (Cloudflare…), l'IP cliente vue par l'application sera la sienne : configuration non traitée ici.

## 6. Créer le service

1. Créer un projet puis un service **Docker Compose** (type « Docker Compose », pas « Stack »).
2. Source : le dépôt Git, branche `main`, avec un accès **limité à ce seul dépôt, en lecture** (clé de déploiement, ou application GitHub installée sur ce dépôt uniquement).
3. **Compose Path** : `./deploy/preprod/compose.yaml`.
4. Onglet Environment : activer **« Create .env file »**.
5. Laisser l'**auto-déploiement désactivé** (§ 15).

À ne pas faire :

- **aucun « file mount »** Dokploy : il ajoute `--project-directory <racine du code>` et casse les chemins relatifs du compose ;
- ne pas déplacer le compose à la racine : le `.env` écrit par Dokploy écraserait celui de Symfony et les secrets seraient copiés dans l'image ;
- ne pas activer le déploiement isolé (« Isolated Deployment ») sans le tester : il modifie les réseaux.

## 7. Variables d'environnement

Sur le serveur, générer les valeurs :

```sh
openssl rand -hex 32   # APP_SECRET
openssl rand -hex 24   # DB_PASSWORD
openssl rand -hex 24   # DB_ROOT_PASSWORD (différent)
docker network inspect dokploy-network --format '{{(index .IPAM.Config 0).Subnet}}'   # PROXY_CIDR
```

Coller dans l'onglet Environment le contenu de `deploy/preprod/.env.example` rempli.

| Variable | Obligatoire | Rôle |
| --- | --- | --- |
| `DOMAINE` | oui | nom d'hôte seul ; `DEFAULT_URI` et `TRUSTED_HOSTS` en découlent |
| `APP_SECRET` | oui | 32 caractères minimum ; jamais celui de `.env.dev` |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | oui | hexadécimal (placés dans une URL) |
| `PROXY_CIDR` | oui | sous-réseau de Traefik ; sert à retrouver l'IP réelle |
| `PAIEMENT_FACTICE_AUTORISE` | oui | `true` en préproduction (décision du projet), `false` sinon |
| `HSTS_MAX_AGE` | non | défaut `86400` (un jour), sans `includeSubDomains` |
| `MAILPIT_PORT` | non | défaut `8025` |
| `MAILPIT_UI_AUTH` | non, recommandé | `utilisateur:motdepasse` de l'interface Mailpit (§ 13) |
| `MAILER_DSN` | non | défaut Mailpit. **Pas de SMTP réel tant que l'application ne vérifie pas les adresses email** : le site, ouvert à tous, servirait à envoyer des messages à des tiers |

Les mots de passe de la base ne sont appliqués qu'à la **création** du volume. Les changer ensuite dans Dokploy casse la connexion : il faut d'abord les changer dans MariaDB (`ALTER USER`).

## 8. Domaine

Onglet **Domains** : ajouter un domaine sur le service **`web`**, hôte = `DOMAINE`, chemin `/`, port **80**, HTTPS activé, certificat Let's Encrypt. Dokploy ajoute les labels Traefik et les réseaux `dokploy-network` et `default` à ce seul service ; Traefik termine le TLS et redirige HTTP vers HTTPS.

**Redéployer après tout ajout ou changement de domaine**, et garder `DOMAINE` identique.

## 9. Premier déploiement

Cliquer sur **Deploy** et suivre le journal (la première construction prend plusieurs minutes et a besoin d'un accès Internet : Composer et importmap).

Ordre attendu : `database` saine, `migrate` terminé avec le code 0, `php` sain, `web` sain. `worker` et `php` affichent « OK : environnement de production cohérent. » et un avertissement attendu sur la banque factice.

Sur le serveur, repérer les conteneurs :

```sh
APP=nom-d-application-dokploy
docker ps -a --filter label=com.docker.compose.project=$APP
PHP=$(docker ps -q --filter label=com.docker.compose.project=$APP --filter label=com.docker.compose.service=php)
DB=$(docker ps -q --filter label=com.docker.compose.project=$APP --filter label=com.docker.compose.service=database)
```

## 10. Premier administrateur

1. S'inscrire sur le site (`/inscription`) avec un mot de passe fort.
2. Promouvoir le compte :

```sh
docker exec -it $PHP php bin/console app:utilisateur:promouvoir-admin adresse@example.org
```

3. Se reconnecter, puis ouvrir `/admin`.

**Ne promouvoir que le compte dont VOTRE inscription a réussi.** Si le formulaire répond qu'un compte existe déjà avec cet email, quelqu'un d'autre l'a créé : ne pas le promouvoir.

**Ne jamais charger les fixtures** (comptes `admin` / `client` à mot de passe connu ; le paquet n'est d'ailleurs pas installé dans l'image).

## 11. Stock, plafonds et limites de débit

Le site est ouvert et le paiement simulé : n'importe qui peut faire baisser le stock.

**Réassort** : se connecter puis `/admin`, **Produits**, action **« Ajuster le stock »** sur le produit, saisir la quantité à ajouter (ou une valeur négative) et le motif. L'action est journalisée (canal `admin`, journaux de `php`). Contrôler régulièrement les ruptures sur le tableau de bord. Un remboursement ne remet pas le stock.

| Limite | Valeur | Portée |
| --- | --- | --- |
| Unités par commande | 20 | commande |
| Commandes | 10 par heure et 10 par jour | compte |
| Commandes | 100 par jour | IP |
| Inscriptions | 30 par heure | IP |
| Recherche (`?q=`) | 300 par minute | IP |
| Requêtes traitées par PHP (nginx) | 30 par seconde, rafale 300 | IP |

Les valeurs applicatives sont dans `config/packages/framework.yaml` et le code ; la limite nginx dans `docker/nginx/templates/default.conf.template`. La limite nginx est dimensionnée pour une classe (15 à 30 personnes) derrière une même IP : mesurée en local, 300 recherches à 5 par seconde et 750 pages à 15 par seconde en parallèle passent sans rejet, de même qu'une rafale de 300 requêtes. Une valeur de 10 par seconde avec rafale de 40 en rejetait environ la moitié. Les fichiers statiques ne sont pas limités.

## 12. Importer le catalogue de démonstration (facultatif)

À faire sur une base au catalogue **vide**, et de préférence avant de créer des produits. Seules les tables `category` et `product` sont exportées (aucun compte, aucune commande).

Les exports restent **hors du dépôt** (dossier personnel, droits restreints). Sur le poste de développement, à la racine du dépôt :

```sh
umask 077 && mkdir -p ~/exports-sylphea
docker compose exec -T database sh -c 'mariadb-dump -uapp -p"$MARIADB_PASSWORD" --no-create-info --complete-insert --hex-blob --skip-triggers --no-tablespaces app category product' > ~/exports-sylphea/catalogue.sql
tar -C public/uploads/products -czf ~/exports-sylphea/images-produits.tar.gz .
scp ~/exports-sylphea/catalogue.sql ~/exports-sylphea/images-produits.tar.gz utilisateur@serveur:
```

Sur le serveur (variables `PHP` et `DB` du § 9) :

```sh
docker exec -i $DB sh -c 'mariadb -uapp -p"$MARIADB_PASSWORD" app' < catalogue.sql
docker exec -i $PHP tar -xzf - -C /var/www/html/public/uploads/products < images-produits.tar.gz
rm catalogue.sql images-produits.tar.gz
```

Supprimer aussi `~/exports-sylphea` du poste.

L'extraction passe par le conteneur `php` pour que les fichiers appartiennent à l'utilisateur applicatif. Les miniatures sont générées à la première visite. Si `DB_USER` ou `DB_NAME` ont été changés en dev, adapter la première commande.

## 13. Consulter les emails (Mailpit)

Depuis votre poste :

```sh
ssh -L 18025:127.0.0.1:8025 utilisateur@serveur
```

puis ouvrir `http://localhost:18025` (18025 évite le Mailpit de développement). Ne jamais publier ce port autrement.

Les emails contiennent des données des utilisateurs. **Définir `MAILPIT_UI_AUTH`** : le réseau `courrier` empêche `web` et les autres projets de résoudre `mailer`, mais avec Docker 28 ou plus récent l'interface, parce que son port est publié, reste joignable par l'IP du conteneur depuis d'autres réseaux du serveur (constaté en local ; le SMTP, lui, ne l'est pas). Les messages sont perdus quand le conteneur est recréé.

## 14. Sauvegardes et tâches planifiées

- Destination S3 (réglages de Dokploy, « S3 Destinations ») : bucket **privé et chiffré**, clé d'accès **limitée à ce bucket**, **durée de rétention** définie (les sauvegardes contiennent des données personnelles).
- **Base** : onglet **Backups** du service, type MariaDB, service `database`, base `app` ; planification quotidienne. Le compte `root` n'est utilisable que dans le conteneur `database` ; si la sauvegarde Dokploy demande un utilisateur, essayer d'abord `app` (à vérifier).
- **Images** : onglet **Volume Backups**, volume `<appName>_uploads`. `media`, `sessions` et `share` se reconstruisent.
- Conserver `APP_SECRET` et les mots de passe dans un gestionnaire de mots de passe.
- **Tester une restauration** : une sauvegarde jamais restaurée n'est pas fiable.

Sauvegarde manuelle (fichier lisible par vous seul, hors de tout dépôt) :

```sh
umask 077
docker exec $DB sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction app' | gzip > ~/app-$(date +%F).sql.gz
```

**Tâche quotidienne** (tâches planifiées de Dokploy, « Schedules », sur le service `php`) : purge des entrées de cache expirées, dont les compteurs des limiteurs.

```sh
php bin/console cache:pool:prune
```

**Emails en échec** (file `failed`) : les consulter, puis purger.

```sh
docker exec $PHP php bin/console messenger:failed:show
docker exec $PHP php bin/console messenger:failed:remove --all --force
```

## 15. Déploiement et accès

**Pousser sur `main` équivaut à être root sur le VPS** : le compose et les Dockerfile du dépôt sont exécutés par Dokploy, qui pilote Docker. Donc :

- auto-déploiement **désactivé par défaut** ; déployer par le bouton Deploy après avoir relu ce qui part ;
- `main` protégée sur GitHub : pull request obligatoire et CI verte ;
- double authentification sur les comptes GitHub ayant accès en écriture et sur Dokploy ;
- accès de Dokploy limité à ce seul dépôt, en lecture.

Si l'auto-déploiement est tout de même activé, il n'attend pas la CI.

Un redéploiement recrée les conteneurs : brève interruption possible. Les sessions et les volumes sont conservés.

## 16. Retour arrière

1. Sauvegarder la base **avant** tout déploiement contenant une migration.
2. Annuler le commit fautif (`git revert` par pull request), puis redéployer.
3. Les migrations ne sont **pas** annulées automatiquement. Si la version annulée contenait une migration : soit restaurer la sauvegarde, soit exécuter **avant** le redéploiement, avec l'image encore en place, `docker exec -it $PHP php bin/console doctrine:migrations:migrate <version précédente>` (vérifier que le `down()` est correct et ne perd pas de données).

Ne jamais exécuter `docker compose down -v` ni supprimer les volumes : la base et les images seraient détruites.

## 17. Dépannage

| Symptôme | Piste |
| --- | --- |
| Déploiement : « … est obligatoire » | variable absente, ou « Create .env file » désactivé |
| `php` redémarre en boucle avec « ECHEC : … » | `DOMAINE` mal formé (`https://`, `/`, port) ou `APP_SECRET` trop court |
| `migrate` en échec, `php` et `web` non démarrés | `docker logs` du conteneur `migrate` ; mot de passe modifié après la création du volume |
| 404 « page not found » brut (Traefik) | domaine ajouté sans redéploiement, ou `web` non sain |
| 400 sur toutes les pages | l'hôte demandé diffère de `DOMAINE` |
| 502 | `php` arrêté ou en cours de démarrage |
| Limites de débit déclenchées pour tout le monde | `PROXY_CIDR` faux : les journaux de `web` montrent l'IP de Traefik au lieu de celle du client |
| Connexion qui échoue sans message | accès en HTTP (cookie `Secure`) |
| 429 servi par nginx | plus de 30 requêtes par seconde ou rafale de plus de 300 depuis une IP (§ 11) |
| Certificat absent | DNS pas encore propagé, port 80 fermé ; journaux de `dokploy-traefik` |
| Email absent de Mailpit | journaux de `worker` ; `docker exec $PHP php bin/console messenger:failed:show` |

Journaux : onglet Logs de Dokploy ou `docker logs` (rotation : 3 fichiers de 10 Mo par conteneur). Les dépréciations PHP y apparaissent au niveau `INFO` : ce n'est pas une erreur.

## 18. Liste de contrôle après déploiement

- [ ] `https://DOMAINE/`, `/catalogue`, `/connexion` répondent 200, styles et images visibles.
- [ ] `http://` redirige vers `https://`, certificat valide.
- [ ] `curl -sI https://DOMAINE/` montre `X-Robots-Tag: noindex, nofollow`, `Strict-Transport-Security` et les autres en-têtes.
- [ ] Le cookie `PHPSESSID` est `Secure` et `HttpOnly`.
- [ ] Les journaux de `web` montrent votre IP publique, pas une adresse `172.x`.
- [ ] Depuis l'extérieur, seuls 22, 80 et 443 répondent (contrôle TCP et UDP du § 4) ; 3000 n'est plus publié.
- [ ] Double authentification active (Dokploy, GitHub) ; auto-déploiement désactivé.
- [ ] **Parcours complet** : inscription, ajout au panier, commande, « Simuler Succès », commande au statut payé, stock décrémenté, email de confirmation visible dans Mailpit avec un lien `https://DOMAINE/...`.
- [ ] Administrateur promu ; création d'un produit avec image dans `/admin`.
- [ ] Après un redéploiement : compte, commandes et images toujours présents.
- [ ] Sauvegardes planifiées, restauration testée, tâche `cache:pool:prune` créée.

## 19. Limites acceptées

- Site ouvert à tous, sans authentification basique, avec paiement simulé : le stock peut être vidé dans la limite des plafonds, avec plusieurs comptes ou adresses.
- Pas de vérification d'email (aucun `MAILER_DSN` réel tant qu'elle n'existe pas).
- `dokploy-network` est partagé entre tous les projets du serveur : un conteneur d'un autre projet peut joindre `web:80` directement et falsifier `X-Forwarded-For` (contournement des limites de débit). N'héberger sur ce serveur que des projets de confiance.
- L'interface Mailpit est joignable par IP depuis les autres conteneurs du serveur : protégée seulement si `MAILPIT_UI_AUTH` est défini.
- `var/cache` reste inscriptible par l'application : VichUploader y écrit ses métadonnées au premier usage. Le code et `vendor/` sont en lecture seule.
- `web`, `database` et `mailer` gardent les capacités Linux par défaut ; aucune limite de CPU.
- CSP partielle (`script-src`, `style-src`, `form-action` absents), pas de Redis, le compte `app` de la base a tous les droits sur celle-ci.
- Images Docker épinglées par étiquette et non par empreinte, sans analyse de vulnérabilités (Dependabot propose les mises à jour des `Dockerfile` ; celles du compose sont manuelles).
