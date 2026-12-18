# Point global Octopus-ERP — 8 décembre 2026 (v0.15.59)

Inventaire du périmètre prévu (Cartographie, conception du 11/11, specs) comparé au livré (CHANGELOG, modules, connecteurs). Lecture du code et des documents, pas de test manuel.

## 1. L'export Formevol reçu

Deux fichiers dans Téléchargements, même format :

| Fichier | Contenu |
|---|---|
| `import_01022022_102025.csv` (UTF-8) | en-tête seul + une ligne vide |
| `import_24102025_100255.csv` (Latin-1) | en-tête + **un seul stagiaire** (42 champs remplis sur 58, dont le NIR) |

Ce n'est **pas un export de la base Formevol** (entreprises, sessions, dossiers, factures). C'est la **fiche stagiaire au format d'import** de la plateforme régionale / FSE : n° de convention, n° d'action, NIR, identité, adresse découpée (n° de voie, type, INSEE), prescripteur, situation professionnelle, France Travail, ARE / RSA / AAH / obligation d'emploi, niveau scolaire et dernière classe, certification la plus élevée, dernier emploi et CSP, données FSE (parent né à l'étranger / « Migrant », sans domicile), catégorie de public, rémunération.

Deux usages possibles, à trancher :

- **A. Produire ce fichier depuis Octopus** (export des stagiaires d'une action financée Région / FSE) : remplace la double saisie dans Formevol. Il faut alors recueillir dans la candidature les champs qui manquent (NIR, minima sociaux, niveau scolaire, CSP, rémunération, adresse découpée, code INSEE). Une partie peut passer par les champs personnalisés déjà livrés.
- **B. Reprendre l'historique Formevol** : il faut un vrai export (stagiaires, entreprises, sessions, dossiers, factures). Ce fichier n'en est pas un. L'import actuel ne vise que 5 cibles (entreprises, personnes, interlocuteurs, notes, catalogue) : sessions, dossiers et factures demanderaient de nouvelles cibles.

Attention RGPD : le second fichier contient un NIR réel ; le garder hors du dépôt et le supprimer après usage.

## 2. État par domaine

| Domaine | État | Reste principal |
|---|---|---|
| CRM commercial | Livré | campagnes e-mail par segment, prévisions |
| Catalogue | Livré | diffusion publique (site, CPF, Form'Annonce) |
| Devis | Livré | — |
| Sessions / planning | Livré | glisser-déposer, modification de séance par le formateur, ordres de mission |
| Admissions / livrets | Livré | NPEC / API OPCO ; 2 restes du rapport livrets (bouton tuteur, envoi bloqué après erreur) |
| Documents / signature | Partiel | avenant, tripartite, relevé de compétences, modèles .docx de l'organisme, SMS |
| Émargement | Livré (natif) | connecteur SoWeSign (exigé par la Région ?) |
| Qualiopi / questionnaires | Partiel | registres veille (23-25), handicap (26), risques ; accès auditeur ; questionnaires formateur / financeur |
| Finance | Partiel | **export comptable Sage / FEC**, remises en banque, rapprochement, Chorus Pro, Factur-X |
| BPF | Début | génération du Cerfa 10443 ; 2 questions sans réponse (apprentis, correction manuelle) |
| Tableaux de bord | Partiel | production (marge, remplissage, charge formateurs), CA contractualisé / facturé / encaissé |
| Portails / SSO | À faire | comptes apprenant / client / formateur (aujourd'hui liens à jeton) |
| RGPD / exploitation | Livré | registre des traitements formel à vérifier ; restauration depuis l'application |

Connecteurs réels : Sirene, SMTP, Microsoft 365 (courrier, agenda), iCal, IA, RNCP. Absents : Formevol, Sage, SoWeSign, Chorus Pro, EDOF, SMS, paiement en ligne, API / webhooks.

## 3. Dette technique ouverte (revue du 25/11)

- Tests Playwright absents de la CI.
- `SESSION_LIFETIME` encore à 480 min.
- CI d'environ 40 min.
- Tests à dates fixes de décembre 2026 qui vont casser au fil du mois.
- Anciennes tables de livrets à supprimer.

## 4. Ordre proposé

1. **Avant le test réel de décembre** : mise à jour du serveur (0.15.59), essai de reconstruction de sauvegarde, restes du rapport livrets, tests à dates fixes.
2. **Formevol** : choisir A ou B (§1). Si A : champs FSE dans la candidature + export au format exact.
3. **BPF** : répondre aux 2 questions ouvertes, puis génération (échéance réelle au printemps).
4. **Qualiopi** : registres manquants et accès auditeur.
5. **Finance** : remises en banque et rapprochement, Chorus Pro, puis **export Sage en dernier** (décision du 25/11).
6. Ensuite : SoWeSign si la Région l'impose, tableaux de bord production, portails.
