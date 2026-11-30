# Amélioration de CLAUDE.md (/init)

- **Date** : 2026-11-30 14:50
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Analyse du dépôt (/init en mode plan), modifications de `CLAUDE.md`, rédaction de la fiche |

**Échecs et reprises** : `git` lancé depuis Windows refusé (*dubious ownership*), puis chemin réécrit par Git Bash ; résolu en passant par `wsl -e git ...` depuis PowerShell.

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `documentation-dev/2026-11-30_14-50_Amelioration-CLAUDE-md.md` — créé

## Résumé des changements

- §1 : renvoi au cahier des charges et à `PLAN.md`.
- Nouveau §2.3 « Poste de travail (Windows 11 + WSL) » : exécuter git, docker compose et date via WSL ; piège du chemin réécrit par Git Bash ; `&&` invalide en PowerShell 5.1.
- §3 : titre précisant que les commandes ne valent qu'une fois la stack créée.

## Raison

Le `CLAUDE.md` existant était complet ; `/init` n'a révélé que des pièges d'environnement (git inutilisable depuis Windows, alors que le §7 exige `git branch --show-current`) et une source d'exigences non référencée.

## Vérification

Sans objet (documentation uniquement). Commande WSL de lecture de la branche testée : renvoie `main`.

## Mémoire

Inchangé. À noter : le « Point de reprise » de `.claude/MEMORY.md` cite la branche `feature/04-update-doc` et des fiches du 2026-11-30 absentes de `documentation-dev/` (branche courante : `main`).

## Message de commit proposé

```
docs: compléter CLAUDE.md (cahier des charges, pièges Windows/WSL)
```
