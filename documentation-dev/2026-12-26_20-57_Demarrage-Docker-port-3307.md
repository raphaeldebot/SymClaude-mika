# Démarrage de la stack Docker sur le port 3307

- **Date** : 2026-12-26 20:57
- **Branche** : topreproduct

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Diagnostic, démarrage de la stack, surcharge locale, rédaction de la fiche |

**Échecs et reprises** : un second `docker compose up` lancé sans `DB_PORT=3307` a reproduit l'erreur, d'où la surcharge locale.

## Fichier(s) modifié(s)

- `compose.override.yaml` — créé (local, ignoré par git)

## Résumé des changements

- Base MariaDB exposée sur `127.0.0.1:3307` sur ce poste, sans variable `DB_PORT` à préciser.
- Volume `vendor/` vide : `composer install` exécuté dans le conteneur `php`.
- Base `app` sans aucune table : 3 migrations appliquées, données de démo chargées (18 produits, 2 catégories, 6 commandes).

## Raison

Le port 3306 de l'hôte est déjà occupé : la base ne démarrait pas et bloquait les autres conteneurs.

## Vérification

Sans objet pour `verificateur` (aucun code modifié). `docker compose up -d` sans `DB_PORT` : base sur 3307, six conteneurs démarrés, page d'accueil affichée.

## Mémoire

Inchangé.

## Message de commit proposé

```
docs: fiche de démarrage de la stack Docker sur le port 3307
```
