# Deuxième passe /init : piège PowerShell et point de reprise

- **Date** : 2026-11-30 15:12
- **Branche** : feature/01-claude-first-tests

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Analyse du dépôt (/init), propositions validées par l'utilisateur, modifications de `CLAUDE.md` et `.claude/MEMORY.md`, rédaction de la fiche |

**Échecs et reprises** : une commande `wsl -e sh -c '...'` contenant `"$f"` a échoué depuis PowerShell 5.1 (`Syntax error: end of file unexpected`) ; lecture refaite via Git Bash sur le chemin UNC. Ce piège est désormais documenté.

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-11-30_15-12_Init-piege-PowerShell-et-point-de-reprise.md` — créé

## Résumé des changements

- `CLAUDE.md` §2.3 : ajout du piège des guillemets doubles retirés par PowerShell 5.1 dans `wsl -e sh -c '...'`, avec les alternatives (Read/Grep/Glob, Git Bash sur le chemin UNC).
- `.claude/MEMORY.md` : « Point de reprise » corrigé (branche réelle `feature/01-claude-first-tests` ; suppression de la mention erronée de fiches « testées deux fois »).

## Raison

`/init` a confirmé que `CLAUDE.md` était déjà complet ; seul un piège d'environnement, constaté pendant l'analyse, manquait. Le point de reprise citait une branche et des fiches inexistantes, ce qui aurait induit les sessions suivantes en erreur.

## Vérification

Sans objet (documentation uniquement).

## Mémoire

`.claude/MEMORY.md` mis à jour (section « Point de reprise »).

## Message de commit proposé

```
docs: documenter le piège des guillemets PowerShell/WSL et corriger le point de reprise
```
