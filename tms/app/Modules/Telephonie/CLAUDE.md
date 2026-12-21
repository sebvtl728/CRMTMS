# Notes d'architecture : Telephonie

Chargé par Claude Code quand il travaille dans ce dossier. Règles générales : `CLAUDE.md` à la racine du dépôt. Spec : `docs/superpowers/specs/2026-12-20-telephonie-wazo-design.md` ; plan de l'étape 1 : `docs/superpowers/plans/2026-12-20-telephonie-wazo-etape1.md`.

- **Rôle** : relier les comptes aux utilisateurs du standard (étape 1) ; journal des appels, appels manqués et clic pour appeler viendront ensuite.
- **Frontières** (`ModuleBoundariesArchTest`) : `Core`, `Crm\Public`, `Connectors\Core\ConnectorConfig|ConnectorRun`, `Connectors\Wazo`. Aucun module n'importe Telephonie. Seul `Connectors\Wazo` parle HTTP et connaît les champs de Wazo ; il rend des objets neutres (`PhoneUser`).
- **Table** `phone_extensions` : un poste par compte, un compte par poste. La liste du standard n'est jamais gardée, elle est lue à l'affichage et à l'enregistrement (10 s au plus par appel).
- **Enregistrement** : la page n'envoie que les lignes changées, avec la valeur qu'elle affichait (`previous_id`) ; une liaison modifiée entre-temps est refusée, jamais écrasée.
- **Un poste disparu du standard** garde sa liaison (`missing`) : rien ne s'efface sans un geste. Celui d'un compte désactivé peut être repris.
- **Wazo répond 401** pour un jeton périmé comme pour un droit manquant : `WazoClient` renouvelle une fois, puis nomme le droit.
