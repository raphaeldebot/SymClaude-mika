# Décisions : catégories du catalogue et attribution des commits

- **Date** : 2026-12-02 09:31
- **Branche** : feature/05-modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Confirmation des décisions auprès de l'utilisateur, mise à jour de `MEMORY.md`, rédaction de la fiche |
| dev-symfony | sonnet | Échanges directs avec l'utilisateur : pistes de sous-types (à titre indicatif), report du choix de l'ocarina et de la préférence d'attribution — sans modification de fichier |

**Échecs et reprises** : les décisions rapportées par `dev-symfony` ont été confirmées directement auprès de l'utilisateur par la session principale avant d'être consignées.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_09-31_Decisions-categories-et-attribution.md` — créé

## Résumé des changements

- Sous-types du catalogue : catégorie extensible gérée dans EasyAdmin (à modéliser par `architecte`) ; seul sous-type retenu pour l'instant : l'ocarina, ce qui élargit la famille au-delà des pipeaux au sens strict.
- Attribution : commits et PR au seul nom de l'utilisateur, sans mention de Claude.
- Nouveaux points ouverts : libellé de la famille (« pipeaux ») et catégories de démo pour les fixtures.
- Point de reprise : prochaine étape sur `feature/05-modele-donnees`.

## Raison

Débloquer l'étape 4 (modèle de données), qui dépendait du choix des sous-types, et fixer la règle d'attribution des commits.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (catégories, attribution), « Points ouverts ».

## Message de commit proposé

```
docs: étape 3 terminée, décisions sur les catégories et l'attribution
```
