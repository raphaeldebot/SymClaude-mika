# Premier déploiement en préproduction et import du catalogue

- **Date** : 2026-12-27 10:56
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Accompagnement du déploiement (exécuté par l'utilisateur), diagnostic, rédaction de la fiche |

**Échecs et reprises** :
- Premier déploiement interrompu : port 8025 du serveur déjà utilisé. Solution conseillée : `MAILPIT_PORT=8026` dans l'onglet Environment ; le déploiement suivant a réussi.
- Import du catalogue : fichiers absents du serveur, car `scp` avait été lancé depuis le serveur. Il se lance depuis le poste de développement.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-27_10-56_Premier-deploiement-preproduction.md` — créé

## Résumé des changements

- Pile déployée sur Dokploy par l'utilisateur.
- Catalogue de démonstration importé : 18 produits (nombre confirmé par l'utilisateur).
- Aucun code modifié.

## Raison

Mettre la boutique en préproduction (étape 13, partie 2 de `PLAN.md`).

## Vérification

Sans objet (aucun code modifié). La liste de contrôle du § 18 de `docs/devops/vps-preprod.md` reste à dérouler.

## Mémoire

`.claude/MEMORY.md` mis à jour (point de reprise ajouté en fin de fichier).

## Message de commit proposé

```
docs: consigner le premier déploiement en préproduction
```
