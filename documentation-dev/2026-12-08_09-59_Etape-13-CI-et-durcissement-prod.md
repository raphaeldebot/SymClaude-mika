# Étape 13 (partie 1) — CI GitHub Actions et durcissement de la configuration de production

- **Date** : 2026-12-08 09:59
- **Branche** : feature/18-ci

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | sonnet (Sonnet 5.5) | orchestration, fiche, `PLAN.md`, mémoire |
| devops | sonnet (Sonnet 5.5) | workflow `ci.yml`, doc `github-actions.md`, bloc `when@prod` (cookie `Secure`, hôtes et proxys de confiance) |
| auditeur-securite | opus (Opus 5.5) | audit de la CI et du durcissement : 0 critique, 1 haute, 2 moyennes, 6 basses |
| devops | sonnet (Sonnet 5.5) | correctifs de l'audit : proxys, actions épinglées par SHA, Dependabot, gabarit nginx prod, script de contrôle, audits en CI, test des proxys |
| verificateur | haiku (Haiku 5.5) | 1re passe OK (296 tests) puis passe finale OK : 299 tests, 874 assertions en 4 min 16 s, PHPStan sans erreur, pages en 200 |

**Échecs et reprises** : `composer validate --strict` échoue sans `name` ni `description` (projet applicatif) : `--no-check-publish` utilisé.

## Fichier(s) modifié(s)

- `.github/workflows/ci.yml` — créé
- `.github/dependabot.yml` — créé
- `docs/devops/github-actions.md` — créé
- `config/packages/framework.yaml` — modifié (`when@prod`)
- `.env` — modifié (`TRUSTED_HOSTS`, commentaires proxys)
- `docker/nginx/prod.conf` — créé (gabarit, non branché sur un compose)
- `bin/verifier-prod.sh` — créé
- `tests/Security/ProxysDeConfianceTest.php` — créé
- `PLAN.md`, `.claude/MEMORY.md` — modifiés

## Résumé des changements

- CI sur push et pull request : installation, cache:warm dev, PHPStan, lints (dont conteneur en prod), `composer validate/audit`, `importmap:audit`, migrations et schéma sur base de test, PHPUnit. Permissions `contents: read`, actions épinglées par SHA, `persist-credentials: false`.
- Prod : `session.cookie_secure`, `trusted_hosts` ancré (variable `TRUSTED_HOSTS`), `trusted_proxies` via `SYMFONY_TRUSTED_PROXIES` (aucun proxy cru par défaut), `x-forwarded-host/port` non acceptés.
- Audit : la doc conseillait `REMOTE_ADDR` / CIDR large (usurpation de `X-Forwarded-For`, contournement du limiteur de connexion) : remplacé par l'IP exacte du proxy et la consigne d'écrasement des en-têtes.
- `prod.conf` (HSTS, 3 Mo) et `bin/verifier-prod.sh` (secret, https, debug) préparent le déploiement.

## Raison

Étape 13 de `PLAN.md` : CI et points bloquants de préproduction réglables sans serveur. Le déploiement VPS reste à faire (accès inconnus).

## Vérification

`verificateur` : OK (lints dev et prod, schéma, PHPStan, `composer audit`, 299 tests, 874 assertions). Non vérifié : le workflow n'a pas encore tourné sur GitHub (setup-php 8.5, `importmap:install` réseau, durée).

## Mémoire

`.claude/MEMORY.md` mis à jour (point de reprise, points ouverts).

## Message de commit proposé

```
ci: workflow GitHub Actions (lints, PHPStan, migrations, tests) et durcissement de la configuration de production
```
