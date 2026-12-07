# Performance de l'environnement de dev

- **Date** : 2026-12-07 22:17
- **Branche** : feature/16-performance

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | sonnet (Sonnet 5.5) | cadrage (carte blanche de l'utilisateur), vérification de la branche, fiche, mémoire |
| devops | sonnet (Sonnet 5.5) | mesures avant/après, volumes nommés `vendor`/`var`, OPcache, pool php-fpm, log du worker, `docs/devops/performance-dev.md` |
| verificateur | haiku (Haiku 5.5) | lints, schéma, suite complète : OK, 255 tests, 749 assertions en 4 min 23 s (contre ~26 min) |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `compose.yaml` — modifié (volumes nommés `vendor_data` et `var_data` sur `php` et `worker`)
- `docker/php/Dockerfile` — modifié (copie de `php-fpm-dev.conf`, propriétaire des volumes)
- `docker/php/php.ini` — modifié (OPcache et realpath cache)
- `docker/php/php-fpm-dev.conf` — créé (`pm.max_children = 20`)
- `config/packages/monolog.yaml` — modifié (canal `doctrine` exclu du log de dev)
- `docs/devops/performance-dev.md` — créé
- `documentation-dev/2026-12-07_22-17_Performance-environnement-dev.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Cause : le dépôt est sur `D:\` et monté en bind mount (9p) dans Docker ; des milliers de lectures de fichiers dans `vendor/` et le cache ralentissaient chaque requête (CPU quasi nul), et le pool php-fpm (5) était saturé.
- `vendor/` et `var/` vivent désormais dans des volumes Docker nommés ; le dépôt n'est pas déplacé.
- Mesures (`devops`, avant → après) : `/catalogue` 18,9 s → 1,8 s ; `/connexion` 15,7 s → 1,4 s ; `cache:clear` 189 s → 10,7 s ; tests du panier 168 s → 15 s. `verificateur` : suite complète 26 min → 4 min 23 s.
- Reste ~2 s par page en dev (mode debug, templates et sources lus via le bind mount) : acceptable ; déplacer le dépôt dans WSL serait la suite si besoin.

## Raison

Environnement de dev inutilisable (pages de 10 à 27 s, suite de tests de 26 min) avant d'aborder les étapes 12 et 13.

## Vérification

`verificateur` : OK (lint:container, lint:twig, lint:yaml, schema:validate, 255 tests en 4 min 23 s, worker sain, `docker compose config -q`).

## Mémoire

`.claude/MEMORY.md` mis à jour (décision et points ouverts).

## Message de commit proposé

```
perf: accélérer l'environnement de dev (volumes nommés vendor/var, OPcache, pool php-fpm, log du worker)
```
