# Notes d'architecture : Catalogue

Chargé par Claude Code quand il travaille dans ce dossier. Règles générales : `CLAUDE.md` à la racine du dépôt.

## Modules Catalogue et Devis (lot 1d) : points d'architecture à connaître

Guide utilisateur : `tms/docs/crm.md` (§ 4 catalogue, § 5 devis) ; réglages : `tms/docs/admin.md` (§ 3 sociétés, § 14 devis).

- **Catalogue** (`tms/app/Modules/Catalogue/`, tables `trainings`, `training_funding_modes`, permissions `catalogue.view` / `catalogue.manage`) : module à part. Le Crm n'en utilise que `Trainings` (service public : `find`, `options`, `search`, import), `TrainingData` (tarifs en centimes entiers) et `TrainingUsage`, et ne nomme jamais ses tables (`ModuleBoundariesArchTest`, motif `CATALOGUE_TABLES` : pas de clé `'trainings'` nue dans le Crm, d'où `training_lines`, `options.training`, `training_titles`). Catalogue ne dépend pas du Crm (exports partagés dans `Core\Exports`).
- **TrainingUsage** : registre de garde-fous de suppression. Tout module qui référence une formation s'y déclare (`TrainingUsage::register('nom', fn ($id) => bool)`, comme `opportunities` et `quotes` dans `CrmServiceProvider`) ; la suppression d'une formation et l'annulation d'un import le consultent.
- **Devis** (`tms/app/Modules/Crm/Quotes/`) : `QuoteTotals` calcule tout en centimes entiers avec `brick/math` (jamais de float ; TVA par taux sur la somme des lignes, arrondi demi supérieur) ; `QuoteWriter` crée et modifie un brouillon dans une transaction ; `QuoteNumbering::next()` exige une transaction et incrémente `quote_sequences` clé (`tenant_id`, `prefix`, année de Paris) ; `quote_prefix` unique par organisme. Un devis non brouillon ne se modifie plus (409).
- **Transitions** : `QuoteTransitions` (verrou `lockForUpdate` sur chaque transition) : envoi = `QuoteFreezer::freeze` (destinataire figé, PDF archivé, régime de TVA figé) puis `SendQuote` (`TenantAwareJob`, `afterCommit`, `TenantMailer`, `email_status`) ; l'opportunité avance vers l'étape `meta.quote_stage` (`OpportunityStage::quoteStage()` / `advanceTo()`, jamais un code d'étape en dur) ; « Gagné » reprend le montant du devis accepté lu côté serveur (`quote_id` sur l'endpoint d'étape). Expiration : `tms:crm:expire-quotes` (0 h 05 Paris, `ForEachTenant`).
- **PDF** : `Core\Documents\PdfRenderer` (Gotenberg, `config/documents.php`, `GOTENBERG_URL`) est le seul moteur ; `QuotePdf` + `resources/views/documents/quote*.blade.php` (CSP sans ressource externe, logo en data URI, `{{ }}` seulement). Un devis envoyé sert toujours son archive (`TenantStorage` zone `quotes`) ; sans archive : 410, jamais de nouveau rendu. Échec Gotenberg = `PdfRenderingFailed` (503, message français).
- **Données personnelles** : `recipient_snapshot`, `notes`, `refusal_reason` dans `$auditPersonal` ; `email_*` hors audit ; échecs SMTP sans texte du serveur (`QuoteMailFailed`) ; `QuoteAnonymisation` (appelé par l'Anonymiser) efface aussi les PDF archivés.
- **Taux de réussite** : `QuoteSuccessRate` passe par `QuoteListQuery` (même source que la liste et l'export : filtres et périmètre).

## Plaquettes (0.5.2) : points d'architecture à connaître

Guide : `tms/docs/crm.md` (§ 4 et § 5) ; tables : `tms/docs/data-dictionary.md`.

- **Bibliothèque** (`Catalogue/Brochures/`, `Catalogue\Brochures` service public) : plaquettes + versions PDF immuables (une version envoyée ne s'efface jamais) ; les autres modules les lisent par ce service (`forTrainings`, `versions`, `offered`, `sent`, `options`), jamais par les tables. `Brochures::registerSentCheck()` : le Crm déclare « version envoyée » (`quote_brochures`, `brochure_sending_versions`) pour que le téléchargement d'une version envoyée d'une plaquette à la corbeille reste possible (sinon 404).
- **Devis** : `quote_brochures` garde les versions jointes à l'e-mail ; relance et « Renvoyer » rejoignent les mêmes versions. **Envoi depuis une fiche** (`Crm/Brochures/`) : `brochure_sendings` + `brochure_sending_versions`, `SendBrochure` (`TenantAwareJob`), modèle d'e-mail `brochure`, historique par `BrochureSendingsProvider`, effacé par l'anonymisation.
- `BrochureAttachments` : limite commune de 20 Mo par e-mail et lecture des fichiers ; les deux e-mails partent en texte simple (vue `mail/plain-text`).

## Renseignements Région (2026-12-14)

- `trainings.asks_region_data` (« Demander les renseignements Région à l'info collective ») et registre `RegionDataTrainings::register(nom, fn (): list<string>|RegionDataTrainings::ALL)` (dans le conteneur) ; `Trainings::asksRegionData(ids)` = case cochée ou formation déclarée. Marches y déclare les formations de ses lots Région en cours ; Catalogue n'importe jamais Marches.
