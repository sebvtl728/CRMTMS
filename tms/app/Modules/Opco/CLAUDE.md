# Notes d'architecture : Opco

Chargé par Claude Code quand il travaille dans ce dossier. Règles générales : `CLAUDE.md` à la racine du dépôt. Spec : `docs/superpowers/specs/2026-12-18-connecteur-opco-design.md` ; plan : `docs/superpowers/plans/2026-12-18-connecteur-opco-lot1.md`.

- **Rôle** : suivre les contrats d'apprentissage financés par un OPCO par l'API Convergence (lot 1 : liaison des dossiers, synchronisation, facturation des échéances, transmission, règlements). L'adaptateur HTTP est `Connectors\Opco` (un connecteur par OPCO, `OpcoConnector::ALL`) ; ce module ne parle jamais HTTP lui-même.
- **Tables** : `opco_connections`, `opco_dossiers`, `opco_instalments`, `opco_invoice_transmissions` (RLS, aucune clé étrangère vers un autre module). Aucune donnée personnelle stockée : l'identité de l'apprenti lue à l'API ne sert qu'en mémoire (liaison, aperçu).
- **Frontières** (`ModuleBoundariesArchTest`) : services publics seulement (`Sessions\Public`, `Finance\Public`, `Crm\Public`), `Connectors\Core\ConnectorConfig|ConnectorRun|ConnectorRegistry`, `Connectors\Opco\*`. Aucun module n'importe Opco ; Opco se déclare dans les registres des autres modules dans `boot()`.
- **Configurations** : `OpcoConfigs` (`for` = la société puis l'organisme, `funderOf` = réglage, sinon la fiche du nom officiel par `Crm\Public\Funders::existing`).
- **Droits** : aucun droit propre ; `OpcoRights` reprend ceux des dossiers et des factures (avec leur périmètre).
- **Montants** en centimes entiers ; conversion des décimaux de l'API seulement par `Connectors\Opco\OpcoAmount`.
- **Appels synchrones** : seuls le test de connexion et l'aperçu de la liaison manuelle (10 s au plus) appellent l'API pendant une requête ; tout le reste passe par des tâches de fond (`TenantAwareJob`, `ForEachTenant`).
