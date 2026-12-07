# Performance de l'environnement de dev (dépôt sur Windows)

Le dépôt est sur `D:\Symfony\...` et monté en bind mount (9p/drvfs) dans les conteneurs : chaque accès fichier est très lent. Corrections appliquées :

- `vendor/` et `var/` (cache, logs) dans des volumes nommés `vendor_data` et `var_data` (services `php` et `worker`). Les points de montage sont créés et possédés par `app` dans `docker/php/Dockerfile`.
- OPcache et cache des chemins réglés dans `docker/php/php.ini` (`revalidate_freq = 2`, `max_accelerated_files`, `realpath_cache_*`). Une modification de code est prise en compte en moins de 2 s.
- `pm.max_children = 20` dans `docker/php/php-fpm-dev.conf`.
- Journal de dev : canal `doctrine` exclu du handler `main` (`config/packages/monolog.yaml`), car le worker Messenger interrogeait la base chaque seconde.

## Conséquences

- `vendor/` n'existe plus côté Windows : l'IDE ne le voit plus (le dossier local est vide, ou ancien). Pour l'autocomplétion, copier à la demande : `docker compose cp php:/var/www/html/vendor ./vendor-ide` (dossier à ne pas committer) ou ouvrir le projet dans WSL.
- `var/` (logs, cache) est lisible par `docker compose exec php tail -f var/log/dev.log`.
- Installer une dépendance ou après un `git pull` : `docker compose exec php composer install`.

## Première mise en place / reconstruction

```
DB_PORT=3307 docker compose build php worker
DB_PORT=3307 docker compose up -d
docker compose exec php composer install
```

Réinitialiser le cache et vendor : `docker volume rm pipeaux_var_data pipeaux_vendor_data` (stack arrêtée), sans toucher à `database_data`.
