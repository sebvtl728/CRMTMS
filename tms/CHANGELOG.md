# Journal des modifications

Format inspiré de [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) ; versions selon
[SemVer](https://semver.org/lang/fr/).

## [Non publié]

## [0.16.19] - 2026-12-24

### Sécurité

- **Mot de passe oublié : tentatives limitées.** La demande de lien et le formulaire de réinitialisation acceptent 6 essais par minute et par adresse IP (en plus de l'attente de 60 s par e-mail).
- **Fichiers des organismes jamais servis par une URL signée.** La route `storage/{path}` de Laravel est désactivée : les fichiers ne sortent que par les pages qui vérifient les droits.
- **Dépendances.** Laravel 12.78 (avis GHSA-4829-mfp9-g3rr corrigé), paquets npm vulnérables mis à jour (axios, cross-spawn, brace-expansion, minimatch, semver, typescript-eslint) ; `laravel/tinker` et `laravel/sail`, inutilisés, retirés.

## [0.16.18] - 2026-12-24

### Ajouté

- **Partenaires : supprimer une formation utilisée.** Nouveau droit « Supprimer les formations partenaires » (Rôles et droits, administrateur seul par défaut, demande « Gérer les partenaires ») : la corbeille d'une formation utilisée ouvre une fenêtre qui propose de l'archiver ou de la supprimer avec ses mouvements, sur justification obligatoire. La justification est conservée avec la formation et la suppression est journalisée.

## [0.16.17] - 2026-12-23

### Ajouté

- **Sessions : export CSV de la liste.** Bouton « Exporter (.csv) » (droit « Exporter ») : les sessions filtrées de votre périmètre avec numéro, formation, intitulé, DAS, type, modalité, entreprise, dates, heures prévues, lieu, places, inscrits, responsable et état. L'export est journalisé.

## [0.16.16] - 2026-12-23

### Ajouté

- **CRM › Partenaires : sous-traitants et revendeurs.** Formations partenaires (prix par jour, stagiaire ou forfait, part du partenaire en montant ou en %), mouvements avec client, quantité et frais, marge prévue puis réelle (facture du sous-traitant, commission versée ou montant reçu du revendeur), taux de marque et taux de marge, filtres et export Excel. En revente, le revendeur ou l'organisme facture le client. Carte « CA partenaires » dans les tableaux de bord (vue Mois) et sur l'accueil, onglet « Partenaire » sur la fiche. Droits « Consulter les partenaires » et « Gérer les partenaires » ; type d'organisation « Revendeur » et liste « Unités de prix des partenaires ».

## [0.16.15] - 2026-12-22

### Ajouté

- **Ajouter un financement : bouton « Financeur public ».** À côté de « Entreprise » et « Personne », il affiche la liste des financeurs publics (fiches entreprises du type d'organisation « Financeur public »), triée par nom. Le choix ne change pas l'état du financement.

## [0.16.14] - 2026-12-22

### Ajouté

- **Stages en plus pour un stagiaire** (session, onglet Planning, fenêtre « Stage de … ») : **Ajouter une autre période de stage** donne à un seul stagiaire d'autres stages, chacun avec ses dates, son entreprise d'accueil et son tuteur. Le groupe n'est pas touché (séances gardées, devis inchangé) ; une alerte signale ses séances pendant le stage et **Dispenser** l'en retire. Chaque stage a sa page dans le livret de stage, son tuteur reçoit son lien, et la fin de la session recule s'il la dépasse.

## [0.16.13] - 2026-12-22

### Ajouté

- **Archive d'une session** (page de la session, onglet Synthèse), à partir du dernier jour : la liste des pièces à compléter, avec un lien vers chacune, puis **Préparer l'archive** réunit tout dans un seul fichier ZIP (un sommaire PDF et un dossier par type de pièce, avec les indicateurs Qualiopi concernés). L'archive se prépare même incomplète : le sommaire dit ce qui manque. Les justificatifs d'absence ne sont joints que sur demande ; le fichier est réservé à la personne qui l'a préparé et effacé au bout de 7 jours. Nouveau droit « Exporter l'archive d'une session » (administrateur, direction, Admin (bureau), assistant, responsable de DAS sur ses DAS).
- Réclamations : champ facultatif **Session concernée**, repris dans l'archive de la session.

## [0.16.12] - 2026-12-21

### Ajouté

- **Session : la date de fin est facultative.** Seul le début est obligatoire. Laissée vide, la fin est estimée d'après les heures (« fin estimée »), puis devient le jour de la dernière séance quand toutes les heures sont planifiées. Une fin saisie est gardée. Si le planning complet finit plus tôt, le récapitulatif propose **Aligner la fin**.

### Modifié

- **Planning : une séance, une génération ou un stage peut dépasser la fin de la session.** La fin recule alors toute seule, avec un message, au lieu d'un refus. L'assistant va jusqu'au bout des heures prévues. Un avertissement cite les devis, conventions, contrats et convocations déjà envoyés avec l'ancienne date. Un mois clôturé n'est jamais touché. Les sessions existantes gardent leur date de fin.

## [0.16.11] - 2026-12-21

### Ajouté

- **Devis : rattacher une session et joindre son planning.** Sur une ligne de formation, le champ **Session** propose les sessions à venir de la formation (une session intra n'apparaît que pour son entreprise). La session choisie donne ses dates à la ligne, et son **planning prévisionnel** (dates, horaires, modules, lieux, périodes en entreprise) est joint au PDF, après les programmes et avant les conditions générales. Il est figé à l'envoi. Il ne cite ni les formateurs ni les modules masqués. Une session sans planning n'ajoute rien, et un devis dont la session est annulée ne part pas. Le dossier créé depuis le devis propose cette session d'office.
- **Devis : adresse d'expédition.** Sur la fiche d'une société, partie Devis, **E-mail d'expédition des devis** fait partir les devis et leurs relances d'une autre boîte (par exemple commercial@…) que l'adresse du connecteur d'envoi. Les autres e-mails ne changent pas. La fenêtre d'envoi affiche l'expéditeur.

### Modifié

- **Devis remplacé** : un devis remplacé par une nouvelle version s'affiche « Remplacé » et non plus « Refusé », sur sa page, dans les listes, l'historique et les exports. Le filtre **Statut** propose **Remplacé** ; **Refusé** ne montre plus que les vrais refus. Les devis déjà remplacés sont concernés. Le taux de réussite ne change pas.

## [0.16.10] - 2026-12-21

### Modifié

- Facturation : quand le prix d'un dossier est entièrement réglé hors d'Octopus-ERP (CPF par exemple), le bloc Facturation et le brouillon vide disent **« Rien à facturer au contractant »**, avec le montant, au lieu de « Mois non clôturé ».

### Corrigé

- Facturation : le rythme, la base, l'échéancier, la société, le contractant et « Paie directement l'organisme » restaient bloqués **même après un avoir complet**. Ils se modifient à nouveau dès que toutes les factures du dossier sont annulées par des avoirs.

## [0.16.9] - 2026-12-21

### Ajouté

- Connecteur **Wazo (téléphonie)**, première étape : configuration et test de l'accès au standard, puis liaison de chaque compte à son utilisateur Wazo (Administration › Connecteurs). Le journal des appels et le clic pour appeler viendront ensuite.

### Modifié

- Devis : un **module masqué** sur le devis n'apparaît plus non plus dans le **programme joint**. Les devis déjà envoyés ne changent pas ; le programme de la fiche formation reste complet.

### Corrigé

- Corbeille : quand une entreprise et une personne rattachée ont été supprimées à des moments différents, leur rattachement revient avec la seconde fiche restaurée, quel que soit l'ordre. Un rattachement supprimé seul, avant les fiches, reste à la corbeille.

## [0.16.8] - 2026-12-21

### Ajouté

- **Annuler un devis** envoyé, relancé ou expiré, avec un **motif obligatoire** (liste paramétrable « Motifs d'annulation (devis) ») et un commentaire facultatif. Un devis annulé n'est ni accepté ni refusé : il sort du taux de réussite et des devis envoyés des tableaux de bord, mais reste dans la liste (filtre **Annulé**), l'export et l'historique. L'opportunité ne change pas d'étape.
- Un devis **refusé avant cette version** peut être **requalifié en annulé, une seule fois**, avec la même justification ; l'opération est inscrite au journal d'audit. Un devis refusé depuis reste refusé.
- Devis : les **bénéficiaires** (personnes formées) se choisissent dans le CRM et s'affichent sous l'objet, sur la page du devis, l'aperçu et le PDF. Un particulier est proposé d'office ; sans bénéficiaire, rien ne s'imprime.
- Devis : le code **RNCP** (ou RS) de la formation et l'intitulé de la certification s'affichent sous la ligne, sur la page du devis, l'aperçu et le PDF. Les devis déjà envoyés ne changent pas.
- Devis : chaque **module** d'une formation peut être affiché ou masqué (une case par module, **Tout afficher**, **Tout masquer**). Le prix et les heures ne changent pas ; une nouvelle version garde le choix.
- **Récapitulatif du planning d'une session** (onglet Planning, vues mois et semaine) : séances et heures de la période et de toute la session, dates planifiées à côté des dates de la session, et les points à vérifier (hors des dates, week-end, jour férié, fermeture, stage, chevauchement, journée de plus de 8 h, jour ou semaines sans séance, heures des modules). Un clic mène au jour concerné. Il signale sans rien bloquer.

## [0.16.7] - 2026-12-21

### Ajouté

- **Carte d'étudiant des métiers (PDF)** : dans la carte « Alternance » d'une candidature, la photo et la signature du titulaire, puis la carte recto verso au format carte bancaire (mentions de l'article D6222-44 du Code du travail). Le nom de la direction du centre se saisit dans Administration › Sociétés.
- **Formations d'un modèle de livret selon le DAS** : dans « À qui sert ce modèle », les formations sont rangées par DAS et la liste se limite aux DAS cochés. Une formation déjà cochée reste toujours visible.
- **Partenaires et parcours dans le livret centre** : le livret de formation continue peut imprimer, comme celui d'alternance, la présentation des partenaires (stagiaire, représentant légal, entreprise du dossier, centre) et le parcours de formation (sessions, dates, heures prévues, modules avec leur durée et les dispenses du planning individuel). Les deux parties s'ajoutent dans le modèle, à la place voulue.
- **Entreprise d'accueil créée sur place** : dans la fenêtre « Stage de … » (onglet Planning), « Créer l'entreprise » ajoute une fiche entreprise au CRM (nom, SIRET, ville, contact) sans quitter la session. Une entreprise ressemblante est proposée d'abord ; un SIRET déjà connu est refusé.
- **Cours pendant un stage** : la carte d'une période de stage indique les séances encore prévues sur ses dates et propose de les annuler en un clic (motif « Stage en entreprise »). Un stagiaire qui a ses propres dates de stage peut être dispensé des séances de ces dates, sans les annuler pour le groupe. Une séance déjà saisie ou d'un mois clôturé n'est jamais touchée. Le bloc des stages est désormais au-dessus des séances dans l'onglet Planning.
- **Modèles de livret pour tous les stagiaires** : un modèle se crée pour l'**alternance** (centre et entreprise) ou pour la **formation continue** (centre). Chaque type a ses parties, ses signataires, ses champs et son modèle par défaut. Copier un modèle vers l'autre type est possible : l'écran dit ce qui a été retiré.
- **À qui sert ce modèle** : il s'affecte à des formations, à des DAS ou aux deux. Le modèle de la formation passe avant celui de son DAS, puis vient le modèle par défaut. La fiche formation montre le modèle utilisé et pourquoi.
- **Ouverture signée hors alternance** : quand son modèle contient un engagement, un stagiaire signe l'ouverture de son livret, avec son représentant légal s'il est mineur. Lien et code par e-mail, sur place ou sur papier, visa du centre, PDF archivé et copie, comme pour les apprentis. Les textes parlent de « stagiaire ».
- **Onglet « Livret » de la formation** : une carte « Alternants » et une carte « Autres stagiaires » (interrupteur Oui/Non, même réglage que la case « Livret de suivi »). Chacune dit quel livret s'applique et pourquoi (choisi pour la formation, pour son DAS, ou par défaut), avec **Aperçu PDF**, **Changer** et **Personnaliser** (copie réservée à la formation).
- **Livrets des formations** (ancien menu « Modèles de livret ») : en plus des livrets, la liste **Par formation**, rangée par DAS (replié, un seul ouvert, recherche), avec le livret de chaque formation, la raison et le nombre de stagiaires suivis.
- **Liste Livrets** : filtres **DAS** et **Formation** ; filtrée sur une session ou une formation, elle liste aussi les stagiaires **sans livret** et pourquoi. Bouton **Livrets du groupe** sur la page de la session.
- **Ouverture du groupe** (Livrets, filtre par session) : l'état de chacun et ce qui manque, **Envoyer à tous**, **Faire signer à la suite** sur une tablette, **Viser les prêts**. Un échec n'arrête pas les autres, et le bilan dit qui et pourquoi.

### Modifié

- Le PDF du livret centre prend la couverture, les logos, l'équipe et les textes de son modèle. Avec le modèle par défaut non modifié, seule la couverture s'ajoute.
- « À traiter » : hors alternance, une ouverture n'est en retard que 30 jours après son premier envoi.

## [0.16.6] - 2026-12-20

### Ajouté

- **Modèles de livret d'apprentissage, un par formation** : nom, titre de couverture, logos, mot de la direction, équipe, et les parties du livret dans l'ordre voulu (textes avec champs remplis tout seuls, PDF à insérer, engagements à signer). Aperçu PDF, copie, archivage. Le modèle par défaut reprend les réglages actuels : les livrets en cours ne changent pas.
- **Grille de compétences collée depuis Word** (fiche formation) : les lignes « ACTIVITE TYPE 1 : … » et « COMPETENCE 1 : … » sont reconnues, et une vérification montre ce qui a été compris et les doublons avant d'enregistrer. Les modules peuvent être rangés par **famille** (liste paramétrable), reprise dans le livret.
- **Ouverture du livret signée en ligne** (livret d'un alternant, sous-onglet Ouverture) : liste des informations manquantes avec un lien pour les compléter, envoi groupé à l'apprenti, au représentant légal d'un mineur, au maître d'apprentissage et à l'entreprise. Chacun vérifie ses informations déjà remplies, signale une erreur, lit et approuve chaque document, puis signe une seule fois (code par e-mail et dessin). Signature sur place possible, « Signé sur papier » en secours. Le visa du centre vient en dernier : le PDF signé est archivé et chaque signataire en reçoit une copie.
- Contrat d'alternance : **Signataire pour l'entreprise** (dirigeant ou délégataire ; ce peut être le maître d'apprentissage, qui reçoit alors un seul lien).
- **Page d'une séance** (depuis « Mon planning », le planning ou la session) : les présences, puis le livret du groupe. Le travail réalisé et les compétences vues s'écrivent une seule fois pour tous ; chacun peut recevoir une observation et une cote (A, ECA, NA), par personne ou pour tout le groupe. L'enregistrement est automatique. Le planning signale les séances « Livret à compléter ».
- **Pages du centre remplies par les séances** : le livret, la page en ligne de l'apprenti et les PDF montrent chaque séance du mois (présence lue dans l'émargement, travail, observation). Ce que le stagiaire a signé ou ce que le formateur a visé ne change plus ensuite.
- **Viser le mois** d'une session (Livrets, filtre par session, ou Mon planning) : qui est prêt, qui doit signer, quelles séances restent à compléter et par quel formateur ; tous les livrets prêts se visent d'un coup. **Faire signer à la suite** passe la tablette d'un stagiaire au suivant, chacun ne voyant que son mois.
- Grille de compétences : le centre peut coter une compétence entière ; ses savoir-faire restent disponibles en dessous.
- Le livret d'un alternant s'ouvre dès son contrat, avant toute inscription à une session.
- « À traiter » : ouvertures de livret non terminées 30 jours après le début du contrat, erreurs signalées par un signataire. La liste Livrets a une colonne et un filtre **Ouverture**.

### Corrigé

- Les messages de confirmation du livret (lien envoyé, visite enregistrée…) et de la fiche Région s'affichent : ils étaient enregistrés mais jamais montrés.

## [0.16.5] - 2026-12-19

### Corrigé

- Sauvegardes : une deuxième sauvegarde le même jour (manuelle, avant mise à jour, avant import) n'efface plus la première, sur le serveur comme sur le NAS. Toutes les sauvegardes des 7 derniers jours sont gardées ; au-delà, la dernière de chaque jour sur 14 jours, puis 8 semaines et 12 mois.

### Documentation

- Procédure de réinstallation sur une machine neuve avec la dernière sauvegarde du NAS : `docs/procedure-reinstallation.md`.

## [0.16.4] - 2026-12-19

### Ajouté

- Barre latérale : compteur rouge sur « Reçues par l'API », le nombre d'éléments reçus encore à vérifier (dans vos DAS) ; il baisse dès qu'un élément est validé ou écarté.

## [0.16.3] - 2026-12-18

### Ajouté

- **Connecteur OPCO (API Convergence), lot 1** : un connecteur par OPCO dans Administration › Connecteurs (accès éditeur OAuth et clé CFA chiffrés, date de bascule, mode de règlement des virements, test de connexion). Synchronisation horaire : chaque contrat d'apprentissage est relié à son dossier chez l'OPCO, même déposé par l'employeur (automatiquement, sinon par **Relier** avec le numéro du dossier et le numéro DECA) ; état, prise en charge et échéancier de l'OPCO suivis dans le nouveau bloc **OPCO** du dossier. Chaque échéance ouverte donne un brouillon de facture du dossier ; une fois validée, la facture part à l'OPCO avec son PDF, et le virement de l'OPCO s'enregistre seul en règlement. Alertes dans le bloc et dans « À traiter » (groupe Apprentissage OPCO), liste **Dossiers OPCO à relier**.
- **Établissements d'une société** : Administration › Sociétés › fiche, un établissement par site avec son SIRET (Saint-Herblain, Mayenne…) ; la facture d'échéance OPCO porte celui de l'établissement indiqué par l'OPCO.

## [0.16.2] - 2026-12-18

### Ajouté

- API externe (Administration › API) : brancher le site web, l'outil d'un commanditaire ou un tableau de bord. Cinq fonctions, toutes éteintes au départ : lire le catalogue des formations, lire les sessions à venir et leurs places libres, recevoir des candidatures, recevoir des listes de stagiaires (JSON ou CSV), lire des chiffres (sessions, remplissage, candidatures par étape ; aucun montant). Une clé d'accès par outil, affichée une seule fois, révocable en un clic, avec ses fonctions cochées et, pour un commanditaire, son organisation comme prescripteur. Journal des appels sans donnée personnelle, effacé après 12 mois. Documentation pour le prestataire : `docs/api.md`.
- Candidats › Reçues par l'API : les candidatures et stagiaires reçus attendent une vérification (personnes semblables, différences) avant de créer la fiche et la candidature, avec le prescripteur et la référence de la liste. Nouveau droit « Valider les candidatures reçues par l'API » (administrateur, responsable de DAS sur ses DAS, chargé de relations, assistant). Une réception non traitée en 6 mois est effacée.

## [0.16.1] - 2026-12-18

### Modifié

- Infos collectives : un DAS éteint cache ses infos collectives pour tout le monde et ferme leurs liens (QR code, fiches à remplir) ; la rubrique « Infos collectives » (menu et page Candidats) disparaît pour qui n'a plus aucun DAS allumé dans son périmètre. Rien n'est effacé : tout revient quand on rallume le DAS.
- Formateurs : un compte relié à une fiche formateur a aussi les DAS de sa fiche (gérés par le responsable de DAS) pour tous ses droits « Ses DAS » ; la page Utilisateurs les affiche à part, en lecture seule, à côté des DAS suivis qu'on coche toujours pour un responsable de DAS. Nouvelle case « DAS pris sur la fiche formateur » sur chaque rôle (Rôles et droits), activée pour Formateur : ses titulaires n'ont plus de DAS suivis à cocher, même avec des droits « Ses DAS ». Le périmètre « Ses fiches » n'est plus proposé pour « Activer les infos collectives », et l'encadré « DAS activés » ne s'affiche plus sans DAS à gérer.

## [0.16.0] - 2026-12-18

### Ajouté

- Rôles et droits : nouvel écran, un rôle à la fois ; les droits sont rangés en cinq modules (CRM, Formations, Finances, Qualité, Admin), chacun avec un interrupteur qui accorde ou retire tous ses droits d'un coup, et les cases fines dessous. Cocher un droit coche aussi le droit « Consulter » dont il dépend.
- Infos collectives : interrupteur « DAS activés » en haut de la liste ; un DAS éteint n'accepte plus de nouvelle info collective. Nouveau droit « Activer les infos collectives » (périmètre « Ses DAS » pour le responsable de DAS, tout l'organisme pour l'administrateur et la direction). Les DAS existants restent tous activés.
- Droits plus fins pour les candidats : consulter les infos collectives, organiser et inscrire, valider les fiches reçues, scanner les pièces d'identité, envoyer et corriger les tests de positionnement ; RQTH, besoins d'adaptation, compte rendu d'entretien et NIR ont chacun leur droit.
- Résultats des questionnaires : périmètre Tout l'organisme, Ses DAS, Ses fiches ou Ses séances.

### Modifié

- « Gérer les paramètres » est remplacé par un droit par écran (sécurité, modèles d'e-mails, modèles de documents, automatismes, champs personnalisés, conservation RGPD, bac à sable, réglages du CRM, des formations, de la facturation et des marchés). La mise à jour accorde chaque nouveau droit aux rôles qui avaient l'ancien, avec le même périmètre : aucun accès ne change.
- Barre latérale : chaque entrée est rangée dans la section de son module (Catalogue et réglages des formations sous Formation, réglages du CRM sous Commercial, réglages de facturation et des marchés sous Finance, modèles de questionnaires et RGPD sous Qualité). Le droit « Gérer le RGPD » passe dans le module Qualité ; le thème CRM devient « Imports, exports ».

## [0.15.95] - 2026-12-18

### Sécurité

- Dépendances : Guzzle passe en 7.19.1 (alerte GHSA-jxpx-53gf-mvvw).

### Corrigé

- Sessions : une session prévue reste « prévue » quelles que soient ses dates ; seule une session confirmée passe « en cours » puis « terminée » (liste, tableau et bloc des sessions de la formation).

## [0.15.94] - 2026-12-16

### Ajouté

- Candidats : nouvelle étape « En attente » après l'entretien, pour reporter la décision. Bouton dans la carte « Dossier de formation » (avec « Admis » et « Non retenu »), date de mise en attente affichée, ligne « Candidatures en attente de décision » dans « À traiter », filtre de la liste et groupe « Décision en attente » dans la suite de l'info collective.

## [0.15.93] - 2026-12-16

### Modifié

- Info collective : la page commence par le tableau de bord, puis les inscrits, la suite de l'info collective et les fiches reçues en dernier ; « Envoyer la fiche » et « QR code » d'un présent passent dans la suite de l'info collective ; les boutons « Parcours à choisir » sont retirés (le parcours se choisit sur la candidature).

## [0.15.92] - 2026-12-16

### Modifié

- Administration › Référentiels plus lisible : listes rangées en neuf thèmes dans une barre latérale avec recherche (un seul thème ouvert à la fois), une phrase d'usage pour chaque liste, réglages d'une valeur en petit sous son libellé, actions secondaires dans un menu, valeurs inactives regroupées en bas, liste ouverte gardée dans l'adresse (un enregistrement y revient).

## [0.15.91] - 2026-12-16

### Modifié

- Mise à jour du serveur : après une mise à jour réussie, `update.sh` supprime les images de l'application des versions plus anciennes (il garde la version installée et la précédente) ; le disque ne se remplit plus d'une version à l'autre.

## [0.15.90] - 2026-12-15

### Ajouté

- Marchés : **lot au forfait par session** (unité « Session (forfait) ») pour les marchés payés à la session (MOAIJ : CARSAT, CPAM). Une session commencée est due une fois au prix du lot, quel que soit le nombre de stagiaires ; une session annulée avant de commencer avec le motif « Annulée par le commanditaire » doit l'indemnité d'annulation du lot (ex. 10 %). Les stagiaires ne reçoivent pas de financement et leur dossier n'est pas facturé (« Facturé par le marché »).
- Marchés : **bons de commande de plusieurs sessions** sur un lot au forfait par session (sessions commandées, sessions ajoutées au fil de l'année, suivi « réalisées sur commandées », alertes de dépassement, colonnes du bilan CSV).
- Marchés : **Facturé à** sur un bon de commande : un autre financeur que l'acheteur (ex. une CPAM de département) ; la facturation fait une facture par destinataire.

### Modifié

- Marchés : le prix, l'unité et le taux d'annulation d'un lot au forfait par session ne changent plus après une facture validée ; le mode « Par dossier » est refusé pour ce lot.

## [0.15.89] - 2026-12-14

### Ajouté

- Renseignements Région saisis tôt et une seule fois : carte « Situation à l'entrée » sur la candidature (France Travail, allocations, scolarité, certification, dernier emploi) ; partie « Votre situation » du formulaire de l'info collective, remplie par le candidat (identité administrative, n° de sécurité sociale, situation) quand une formation présentée la demande (nouvelle case du catalogue « Demander les renseignements Région à l'info collective », automatique pour une formation d'un lot d'un marché Région en cours) ; à la validation, la personne et les candidatures sont complétées sans rien écraser ; la fiche Région du dossier reprend ces valeurs comme propositions. La fiche personne du CRM permet de modifier l'identité administrative (le n° de sécurité sociale avec le droit aux données sensibles, jamais réaffiché).

### Modifié

- Fiche publique de l'info collective (QR code et lien personnel) refaite pour le téléphone : sections en cartes, grandes cases pour les formations, champs obligatoires marqués d'un astérisque, partie « Votre situation » repliable, bouton « Envoyer ma fiche » toujours visible, pages de remerciement et de lien invalide plus claires.
- Fiche de l'info collective : quand le candidat coche une formation financée par la Région, la partie « Votre situation » s'ouvre et les renseignements demandés par la Région (nationalité, France Travail, allocations, scolarité, certification, catégorie socioprofessionnelle) deviennent obligatoires ; elle reste facultative pour les autres formations.

## [0.15.88] - 2026-12-14

### Ajouté

- Infos collectives : section « Suite de l'info collective » à partir du jour de la réunion. Les présents sont classés par étape (test à envoyer, en attente, à corriger, entretien à faire, terminé) avec « Envoyer le test à tous » ; les absents se réinscrivent à une autre info collective de leur formation ou se relancent par e-mail (modèle modifiable « Relance après une info collective manquée », qui liste les prochaines dates). L'info collective d'origine garde ses absents réinscrits dans son bilan, qui compte aussi les tests envoyés et les entretiens. « À traiter » rappelle les tests à envoyer et les absents à relancer. Un présent sans parcours se règle d'un clic (Stagiaire / Alternance) avant l'envoi du test ; une candidature créée depuis une fiche de l'info collective y est inscrite, présente si la fiche est envoyée le jour même.

## [0.15.87] - 2026-12-14

### Ajouté

- Infos collectives : « Faire remplir sa fiche ». Chaque inscrit reçoit un lien personnel (valable 30 jours, fermé une fois la fiche envoyée) par e-mail, sur une convocation imprimée avec son QR code ou par un QR code à l'écran. Le formulaire est pré-rempli avec ce qui est déjà connu (identité, coordonnées, situation, diplôme, identifiant France Travail, formation, informations complémentaires) : le candidat corrige ou complète. La fiche reçue va directement à sa candidature : la personne et la candidature sont complétées sans rien écraser, et une fiche envoyée le jour de la réunion note le candidat présent. La section « Inscrits » montre où en est chaque fiche.

- Infos collectives, statistiques : bandeau « Bilan » sur chaque info collective (inscrits, présents, absents, présence non notée, taux de présence, fiches remplies, candidatures ouvertes par les fiches reçues) ; colonnes Inscrits, Présents, Absents dans la liste des infos collectives ; filtre « Info collective » (inscrit, présent, absent, présence non notée) dans la liste Candidats, et deux colonnes « Info collective » et « Présence info collective » dans son export CSV. Un absent reste candidat : son étape ne change pas.

### Modifié

- Infos collectives : à la vérification d'une fiche reçue par le QR commun, une candidature déjà ouverte pour la formation cochée est complétée (identifiant France Travail, dernier diplôme, informations complémentaires vides) au lieu d'être ignorée.

## [0.15.86] - 2026-12-14

### Ajouté

- **Fichier d'import Région (Marchés M6b)** : sur un lot ou sur l'engagement, « Fichier d'import Région » écrit les stagiaires complets au format d'import de la plateforme Région (58 colonnes, Windows-1252, sans guillemets), par défaut ceux jamais exportés ; liste des incomplets avec leurs manques ; stagiaires marqués « exporté le … », « Marquer comme non exporté » pour renvoyer une ligne rejetée ; réservé à qui gère l'engagement, inscrit au journal d'audit.
- **Fiche Région d'un stagiaire (Marchés M6b)** : sur le dossier, bloc « Fiche Région » (stagiaires d'un lot Région, « Fiche Région complète » ou nombre de champs manquants) ; fenêtre de saisie par sections (identité, adresse avec la commune choisie parmi celles du code postal, prescription, situation, France Travail, scolarité, dernier emploi, rémunération), valeurs proposées marquées « proposé » ; sur l'engagement, état des fiches de chaque lot. Lecture avec « Consulter » les marchés ou « Modifier » le dossier ; n° de sécurité sociale en clair et BOE seulement avec le droit « données sensibles ».
- **Export Région, préparation (Marchés M6b)** : seize **listes Région** (Administration › Référentiels, « Région – … ») livrées avec les valeurs et les clés du fichier d'import de la plateforme Région ; case « Prescripteur » sur les types d'organisation ; référentiel des **communes INSEE** de la Région chargé à chaque mise à jour ; **identité administrative** d'une personne (nom de naissance, nationalité, pays et commune de naissance, n° de sécurité sociale **chiffré**, jamais affiché en clair sur la fiche ni dans l'export RGPD).
- **Réglages Région des marchés (M6b)** : case « Export plateforme Région » sur un engagement ; sur ses lots, « Action interfacée AGORA », « N° de convention Région », « Objectif général par défaut » et « Action ouverte à rémunération » ; **n° d'action Région** d'une session rattachée (bloc « Marché public » de la session) ; **code prescripteur Région** d'une organisation (type, département, clé), depuis le bloc « Région » de sa fiche.

## [0.15.85] - 2026-12-14

### Ajouté

- **Inscrire une candidature à une info collective** : à la création d'une candidature, après la formation visée, on peut l'inscrire à une info collective **à venir ou en cours** qui présente cette formation. La page de l'info collective liste les **Inscrits** et, à partir de son jour, on note **Présent** / **Absent** ; la candidature affiche l'info collective et la présence. Une inscription se corrige : sur la candidature (« Info collective », « Aucune » pour la retirer ; la présence notée est effacée) ou par **Retirer** sur l'info collective.

### Modifié

- **QR code des infos collectives dès la veille** : le lien public (et son QR code) s'ouvre la veille de l'info collective, pour l'imprimer ou le préparer à l'avance ; il marche la veille et le jour même, plus le lendemain.

## [0.15.84] - 2026-12-14

### Modifié

- **Fiche session : formateurs** : la carte « Informations » affiche **Formateur(s)**, ceux qui animent les séances du planning (séances annulées exclues), à côté du **Responsable** (le compte qui suit la session).

### Corrigé

- **Envoyer le devis sur un petit écran** : les champs de la fenêtre défilent, le titre et le bouton **Envoyer** restent visibles.

## [0.15.83] - 2026-12-14

### Ajouté

- **Créer une session depuis un dossier** : dans la fenêtre *Inscrire des stagiaires* d'un dossier, le lien **Créer une session pour ce dossier** (droit « Créer et modifier les sessions et inscriptions ») ouvre la page **Nouvelle session** préremplie depuis la ligne de formation choisie : formation et son DAS, **intra** pour l'entreprise contractante, dates estimées de la ligne du devis d'origine, nombre de places = quantité de la ligne comptée en stagiaires. Le préremplissage est relu sur le dossier (jamais pris dans l'adresse) ; un dossier hors de votre périmètre répond « introuvable ». Une fois la session enregistrée, retour au dossier avec la fenêtre d'inscription rouverte sur la nouvelle session. Plus besoin de quitter le dossier quand aucune session n'existe encore.

## [0.15.82] - 2026-12-14

### Modifié

- **Candidats admis : dossier à créer plus visible** : un compteur **orange** sur **Dossiers** dans le menu (candidats admis sans dossier, pour qui peut créer leur dossier) ; sur la page de la candidature, la carte « Dossier de formation » et le badge « Dossier à créer » passent en orange. En tête de la liste des **Dossiers**, une **ligne orange par candidat** (nom, formation, « Créer le dossier ») sous un bandeau orange.

## [0.15.81] - 2026-12-13

### Ajouté

- **CA facturé, à côté du CA signé** : le chiffre d'affaires facturé = factures validées ou envoyées moins les avoirs, HT, par date d'émission (jamais un brouillon), dans le périmètre du droit « Consulter les factures ».
  - **Commercial › Chiffre d'affaires** : colonne **Facturé** par DAS (DAS de la ligne du dossier, sinon du dossier), à côté du « Total signé » ; les factures sans dossier (factures libres, marchés) comptent dans le total et sont signalées « sans DAS ». L'en-tête mène à la liste des factures de la période.
  - **Tableaux de bord › Mois / direction** : carte **CA facturé** (détail par DAS, période précédente, filtres DAS et commercial), « Voir le détail » ouvre les factures émises sur la période.
  - **Accueil** : carte **CA facturé** du mois à côté de « CA signé ».
  - **Finance › Factures** : filtre **Émise du … au …** (liste et export).
- **Candidats admis : dossier à créer** : la création des dossiers n'est pas ouverte à tous les rôles ; un candidat admis sans dossier (ou dont le dossier est à la corbeille) se signale donc à ceux qui peuvent le créer (droit de modifier la candidature **et** de créer des dossiers dans son DAS) : « À traiter » compte les **Candidats admis : dossier à créer**, la liste des candidatures gagne le filtre **Dossier › Admis, dossier à créer**, et la liste des **Dossiers** affiche un bandeau « N candidats admis : dossier à créer » vers cette liste. La page de la candidature porte le badge **Dossier à créer** ; sans le droit, elle indique « Dossier à créer par une personne habilitée ».

### Modifié

- **Marchés publics : engagement complet dès sa création** : la section « Premier lot » du nouvel engagement demande aussi les places achetées, le prix unitaire HT, les heures achetées et l'unité de prix (facultatifs), comme la fenêtre d'un lot.
- **Marchés publics : rattacher une session** : une session déjà rangée sous un autre lot apparaît grisée avec son lot (« Déjà rattachée : … ») au lieu d'être proposée ; un lien **Nouvelle session** ouvre la création d'une session de la formation du lot, à rattacher ensuite depuis la carte « Marché public » de sa page.
- **Marchés publics : bon de commande pré-rempli** : avec une seule session au lot, elle est choisie d'office ; choisir une session reprend sa capacité (places), capacité × heures prévues (heures), le montant selon l'unité du lot (heures × prix, places × prix) et ses dates, tout restant modifiable. Un avertissement (non bloquant) signale un montant au-delà de ce qui reste du montant maximum de l'engagement.
- **Heures en français** sur la fiche engagement (« 6 400 h », plus de « 6400,00 h »).
- **Convention automatique sans contact** : la convention d'un dossier créé depuis un devis signé part en signature à l'adresse du contact du dossier, sinon à celle du signataire du devis (ou à l'adresse à laquelle le devis a été envoyé). Sans aucune adresse, le bloc Documents du dossier le signale et dit quoi faire.
- **Faire signer un document** : l'adresse du signataire est proposée (contact du dossier, sinon signataire ou destinataire du devis).
- **Devis envoyé sans contact** : la fiche du devis affiche « Envoyé à <adresse> » au lieu de « - ».
- **Unités au pluriel** : « 2 stagiaires × 2 400,00 € », « 2,5 jours », « 1 forfait » sur les devis, dossiers, factures et leurs PDF ; plus de « 2,00 » pour une quantité entière.
- **Nouvelle entreprise** : le responsable proposé est l'utilisateur qui la crée (comme pour une opportunité).
- **Après « Enregistrer »** (entreprise, personne, opportunité, devis, dossier, session, formation, plaquette, règlement), la fiche s'ouvre en haut de page ; la position n'est gardée qu'en cas d'erreur de saisie.
- **Stagiaires d'une session** : sur un écran étroit, les boutons d'une inscription passent sous le nom, qui reste lisible.

### Corrigé

- **Inscrire des particuliers sur un marché** : le **type de financeur** est pré-rempli (celui du dernier financement de l'acheteur, sinon celui que son nom indique, « Région », « France Travail »…) ; l'inscription ne bloque plus sur « Choisissez le type de financeur. ». Même pré-remplissage dans **Financer les stagiaires par ce marché**.
- **Fiche engagement** : le texte « Aucun financement rattaché » indique désormais **Inscrire** sur une session du lot (ou « Financer les stagiaires par ce marché »).

## [0.15.80] - 2026-12-13

### Modifié

- **Marchés publics : inscrire et financer un stagiaire en un geste** : sur une session rattachée à un lot, **Inscrire des particuliers** coche d'office « Financé par le marché » : financeur = acheteur, état « Accordé », prix par stagiaire du lot (heures de la session × prix, prix par place, saisi au forfait). Chaque financement créé est relié au lot dans la même opération. Tout reste modifiable (décocher, autre financeur).
- **Bloc Marché public toujours lisible** : la page de la session dit toujours combien de stagiaires le marché finance (« 2/2 stagiaires financés par le marché », « 1/3 … » en alerte) ; le bouton **Financer les stagiaires par ce marché** n'apparaît que s'il en reste à financer.
- **Un seul bouton « Inscrire »** à l'étape Stagiaires d'une session : il demande « Dans un dossier existant (entreprise) » ou « Des particuliers (un dossier chacun) », chaque choix selon vos droits.

## [0.15.79] - 2026-12-13

### Ajouté

- **Marchés publics : financer les stagiaires par le marché en un geste** : sur une session rattachée à un lot, le bloc **Marché public** propose **Financer les stagiaires par ce marché**. Chaque stagiaire inscrit ou confirmé sans financement de l'acheteur reçoit un financement **accordé** de l'acheteur (type choisi, n° de convention facultatif), relié au lot, en une seule fois. Le montant vient du lot : heures prévues × prix (« Heure stagiaire »), prix par stagiaire (« Place ») ; au forfait, il se saisit. La boîte de dialogue dit combien de stagiaires seront financés et pour quel montant ; les dossiers hors de votre périmètre sont laissés de côté et signalés.
- **Marchés publics : prévu à côté du réalisé** : la fiche engagement montre, pour chaque lot, les **heures prévues** et le **montant prévu** des stagiaires financés à côté des heures réalisées et du montant consommé : un lot dont le mois n'est pas clôturé ne semble plus à zéro.
- **Inscrire des particuliers** (page d'une session, demandeurs d'emploi, actions France Travail ou Région) : pour une liste de personnes (du CRM ou saisies nom, prénom, e-mail), crée en une fois les fiches « Particulier » manquantes, un dossier par personne au prix de la formation, son inscription à la session et, au choix, le financement de son dossier par un financeur ; tout ou rien, erreurs par personne.

### Modifié

- **Marchés publics : premier lot nommé à la création** : le formulaire d'un nouvel engagement demande le numéro et l'intitulé de son premier lot (« 1 » / « Lot unique » par défaut). Un engagement issu d'un appel d'offres gagné garde ses lots gagnés.

### Corrigé

- **Dossier « Soldé »** : un dossier facturé dont toutes les factures sont réglées passe désormais à « Soldé » (il restait « Facturé ») ; un règlement modifié ou supprimé le ramène à « Facturé », un avoir qui fait revenir un dû à « Réalisé ». Un dossier en facturation mensuelle avec des mois encore à facturer reste « Réalisé » : le bloc Facturation montre ce qui reste à facturer et à encaisser.

## [0.15.78] - 2026-12-13

### Modifié

- **Ergonomie : gains rapides de l'audit du 13/12** :
  - **Créer le dossier** depuis un devis reprend les dates de session prévues sur ses lignes ;
  - documents de session : **Émettre et envoyer à tous** en un clic (et une confirmation) au lieu de deux boutons ;
  - le **chargé de relations** émet les documents de ses dossiers (droit « Émettre les documents » sur « Ses fiches », donné aux organismes installés par migration s'il consulte les documents) ; sans ce droit, un message dit qui les émet ;
  - présences : **Minutes présentes** et **Motif** n'apparaissent que pour un partiel, une absence ou une absence justifiée ; le jour d'un émargement en ligne, le QR code vient en premier et la saisie à la main est repliée ;
  - opportunités et sessions : les filtres peu utilisés se replient sous **Plus de filtres** ;
  - opportunité : le montant estimé reprend le montant proposé par les formations tant qu'il n'a pas été saisi ;
  - **À facturer** : un dossier en attente d'un mois à clôturer mène à chaque session par **Clôturer le mois** ; l'étape « Suivi » de la session s'appelle **Présences et émargement** ;
  - devis : boutons **Marquer accepté** / **Marquer refusé** ; un devis accepté (à la main ou signé en ligne) passe aussitôt l'opportunité en **« Gagné »**, à la date d'acceptation et avec le montant HT du devis, sans fenêtre de confirmation.

### Corrigé

- Pages d'erreur : l'apostrophe ne s'affiche plus « &#039; ».

## [0.15.77] - 2026-12-13

### Modifié

- **Marchés publics : design et fluidité** : la liste des engagements, la fiche engagement, les formulaires (engagement, appel d'offres, lot, bon de commande, facturation) et le bloc Appel d'offres de l'opportunité suivent le design system : filtres et tableaux communs (cartes sur mobile), états vides avec action, barre **Aller à** (places, chaque lot, facturation) et lots avant la facturation, vrais formulaires (la touche Entrée valide), sections avec champs obligatoires marqués, et **Créer l'engagement** en tête dès que l'appel d'offres est gagné.

### Sécurité

- Factures : le libellé du marché d'une facture de dossier (marché facturé par dossier) entre dans la chaîne d'intégrité des pièces validées désormais (version 2 du contenu haché) ; les pièces déjà validées restent vérifiées telles qu'elles ont été chaînées. Renommer ou renuméroter un marché ne change ni une facture validée, ni son PDF.

## [0.15.76] - 2026-12-13

### Ajouté

- **Marchés publics (M6) : bilans d'engagement** : bouton **Exporter** sur la page d'un engagement : **bilan PDF** à remettre (arrêté au jour, un bloc par lot et un total : places, heures commandées et réalisées, montant consommé, prescripteurs, sorties et résultats à la sortie et à 6 mois), le même **bilan en CSV**, et la **liste des stagiaires en CSV** (réservée à qui gère l'engagement). Chaque export est journalisé.

## [0.15.75] - 2026-12-12

### Ajouté

- **Marchés publics (M5) : stagiaires orientés** : la candidature porte le **prescripteur** (saisissable sur la fiche), le **n° et la date de prescription**. Sur la page d'un engagement, chaque lot affiche ses **prescripteurs** (stagiaires orientés, entrés, sortis ; « Sans prescription ») et ses **sorties** par situation, à la sortie et à 6 mois. Une inscription a une **sortie normale datée** (**Sortie** / **Annuler la sortie**, sans changer l'état ni le prix) et une **situation** à la sortie et à 6 mois (nouvelle liste « Situations de sortie des stagiaires »). Nouveau document **Attestation d'entrée en formation** (une fois le stagiaire entré, avec la prescription et les logos partenaires) ; l'attestation de fin de formation affiche la situation à la sortie. **À traiter** et la page **Marchés › Suivis à 6 mois** rappellent au responsable de l'engagement les stagiaires sortis depuis 6 mois sans situation à 6 mois.

## [0.15.74] - 2026-12-12

### Ajouté

- **Marchés publics (M4) : facturation au marché** : la page d'un engagement a une section **Facturation** selon son mode. « Global par lot » : **Facturer une période** crée une facture par lot, une ligne par session (heures réalisées des stagiaires financés sur les mois clôturés, moins celles déjà facturées, × prix du lot), avec en annexe du PDF les stagiaires et leurs heures. « Forfait par place » : une place est due dès la première heure réalisée. « Avance – acomptes – solde » : échéancier en montants ou en % du montant maximum, échéances dues dans **À traiter**, solde sur le consommé (avoirs s'il est négatif). « Par dossier » : la facture du dossier porte le n° du bon de commande ou du marché. Société choisie à la première facture ; référence Chorus Pro = bon de commande de la session, sinon n° du marché. Les financements facturés au marché sortent du dû de leur dossier (« Facturés au marché »). Mandataire d'un groupement : lignes des co-traitants ajoutées à la main, membres seulement. Une facture validée verrouille le rattachement des financements, le mode et la société ; la validation refuse des heures déjà facturées entre-temps.
- Finance : filtre **Origine** (Dossier, Facture libre, Marché) de la liste des factures.

## [0.15.73] - 2026-12-11

### Ajouté

- **Devis : heures par module** : une ligne liée à une formation du catalogue liste tous les modules de la formation, et chaque module reçoit un nombre d'heures propre au devis (facultatif ; « Catalogue : 7 h » rappelle en gris la durée du catalogue dans le formulaire, sans la reprendre). La page du devis et le PDF listent tous les modules sous la ligne avec uniquement les heures saisies et leur total ; jamais les durées du catalogue, qui n'est pas modifié. La quantité et le prix de la ligne ne changent pas. Une nouvelle version reprend les heures. Un devis déjà envoyé garde son PDF archivé.
- **Devis : programme joint** : le PDF d'un devis comportant des formations du catalogue (aperçu, PDF envoyé et joint à l'e-mail) réunit le devis, puis le programme de chaque formation (une fois chacune, dans l'ordre des lignes) **sans aucune durée**, puis les conditions générales de vente avec le cachet en dernier. La signature en ligne reprend ce document complet. Le programme du catalogue garde ses durées ; un devis sans formation et les devis déjà envoyés ne changent pas.

## [0.15.72] - 2026-12-11

### Ajouté

- **Marchés publics (M3) : appels d'offres** : un appel d'offres est une opportunité du pipeline CRM d'un type à part, avec ses étapes (Veille, Go/No-go, En rédaction, Déposé, Gagné, Perdu, Infructueux) ; kanban et liste se filtrent par **Type**. Bouton **Nouvel appel d'offres** (l'acheteur est un financeur de l'annuaire) ou **Transformer en appel d'offres** une opportunité ouverte d'un financeur, sans devis. Sur sa page : consultation, date limite (heure de Paris), **lots** avec leur résultat (l'étape suit une fois tous les lots décidés ; « Gagné » exige un lot gagné ; no-go = Perdu « Non répondu »), **groupement** (rôle de l'organisme, membres et parts) et **pièces de la réponse** à cocher avec leur fichier. Le responsable reçoit un e-mail 7 puis 2 jours avant la date limite et voit dans **À traiter** ses appels d'offres à déposer bientôt (préavis réglable, 7 jours par défaut). Un appel d'offres gagné **crée son engagement** (formulaire pré-rempli, lots gagnés repris, un seul engagement) ; le groupement se saisit aussi sur tout engagement. Quatre référentiels et trois motifs de perte livrés.
- Pipeline : la vue pipeline propose aussi « Nouvel appel d'offres » et « Nouvelle opportunité », comme la vue liste.

## [0.15.71] - 2026-12-11

### Modifié

- Sociétés : les conditions générales imprimées sur le devis acceptent jusqu'à 30 000 caractères (5 000 auparavant), avec un champ plus grand pour les saisir.
- Devis : les signatures et les mentions légales restent avant les conditions générales de vente, imprimées en annexe sur une nouvelle page et terminées par le cachet de l'entreprise.

## [0.15.70] - 2026-12-11

### Modifié

- **Marchés publics : carte d’un lot plus lisible** : en-tête avec une jauge des places, une seule ligne de chiffres (entrées, en attente, heures réalisées, montant consommé), puis trois sections séparées (bons de commande avec total, sessions, financements). « Rattacher une session » s’ouvre dans une fenêtre et ne propose plus les sessions déjà rattachées.

## [0.15.69] - 2026-12-11

### Ajouté

- **Marchés publics (M2) : bons de commande, consommation et alertes** : sur un lot, saisissez les **bons de commande** de l'acheteur (un par session : n°, date, places, heures et montant commandés) ; choisir la session la range sous le lot. La fiche montre pour chaque bon et chaque lot le **consommé sur le commandé** (places, heures réalisées des stagiaires financés, montant selon l'unité de prix) et signale les sessions sans bon de commande. Un encadré **Alertes** signale les dépassements (places, heures, montant du bon ou maximum du marché, gardés 90 jours après la fin) et la fin proche d'un marché ou d'un bon ; le responsable du marché les retrouve dans **À traiter** (groupe Marchés). Préavis réglable dans Administration › Réglages des marchés publics (30 jours par défaut). Liste filtrable « Avec alerte » et « Mes engagements ».

## [0.15.68] - 2026-12-10

### Ajouté

- **Validation des indisponibilités des formateurs** : une indisponibilité saisie par un formateur dans « Mon planning » est « En attente de validation » ; elle ne compte dans les alertes du planning des séances qu'une fois validée. Nouveau droit « Valider les indisponibilités des formateurs » (accordé à l'administrateur, à la direction et au Responsable DAS sur ses DAS ; jamais ses propres indisponibilités) ; nouvel écran **Formation › Indisponibilités à valider** (Valider, ou Refuser avec un motif facultatif) et ligne « Indisponibilités de formateurs à valider » dans « À traiter ». Un formateur rattaché à plusieurs DAS est validé par le responsable de n'importe lequel ; sans DAS, par qui valide pour tout l'organisme. Le formateur voit l'état (en attente, refusée avec motif) dans « Mon planning ». Les indisponibilités déjà saisies, et celles saisies par un gestionnaire sur la page du formateur, sont validées d'office.
- **Validation des formateurs externes** : un formateur indépendant ajouté par quelqu'un qui n'a pas le nouveau droit **Valider les formateurs externes** (par exemple un responsable de DAS) est créé **En attente de validation**. Il reste visible dans Formation › Formateurs avec cet état, mais ne peut être affecté à aucune séance (création, assistant, modification groupée : message clair) et n'est plus proposé dans les choix. Les détenteurs du droit, dans leur périmètre (Tout l'organisme, Ses DAS, Ses fiches), le voient dans **À traiter** et le valident ou le refusent (motif) sur le nouvel écran **Administration › Formateurs à valider** ; décisions inscrites au journal d'audit. Le droit se coche sur n'importe quel rôle dans Rôles et droits ; l'administrateur l'a par défaut (`tms:permissions:sync`). Les formateurs existants sont validés.
- **Logos partenaires sur les contrats et conventions** : dans Administration › Sociétés › fiche, la nouvelle rubrique **Logos partenaires** garde jusqu'à 12 logos par société (Région, FSE, OPCO… : un nom, une image PNG ou JPEG de 1 Mo au plus, case « Par défaut »), que l'on renomme ou retire. Sur la page du dossier, **Émettre** une convention, un contrat ou un contrat individuel de formation ouvre le choix des logos de la société émettrice (ceux « Par défaut » déjà cochés) ; les logos retenus s'impriment dans une bande « Partenaires » sous l'en-tête du PDF. Les conventions d'alternance émises automatiquement prennent les logos « Par défaut ». Un document émis garde ses logos, jamais régénéré.

## [0.15.67] - 2026-12-10

### Ajouté

- **Marchés publics (M1)** : nouveau menu pour décrire les marchés, accords-cadres, conventions et aides individuelles d'un acheteur public (acheteur pris dans l'annuaire des financeurs, n°, période, DAS, montant maximum, mode de facturation) et leurs **lots** (formations couvertes, places achetées, prix unitaire). Une session se range sous un lot ; sur la page du dossier, le champ **Marché / lot** de la carte Informations rattache au lot les financements de l'acheteur (le lot est proposé quand les sessions des stagiaires y sont rangées). Les places se comptent sur les stagiaires financés par le marché (abandons compris, liste d'attente à part, dépassement signalé) et s'affichent sur la liste, la fiche de l'engagement, la page de la session et la fiche du financeur. Deux droits avec périmètre (« Consulter » et « Gérer les marchés publics ») et trois référentiels.

## [0.15.66] - 2026-12-10

### Ajouté

- **Devis : dates de session et émetteur** : chaque ligne d'un devis reçoit une **date de début** et une **date de fin de session** facultatives, imprimées sur le PDF (« Session du 12/01/2027 au 14/01/2027 », « Session le … » pour une journée) et reprises par une nouvelle version. Le PDF et la page du devis indiquent **Devis établi par** : le nom et l'adresse e-mail de l'utilisateur qui l'a créé. Un devis déjà envoyé garde son PDF archivé.

### Modifié

- **Signature et cachet sur les devis et les factures** : la signature et le cachet réglés dans la société s'impriment désormais aussi sur le PDF des devis (à côté du « Bon pour accord ») et des factures, comme sur les documents de formation. Les PDF déjà figés ne changent pas.

## [0.15.65] - 2026-12-10

### Ajouté

- **Salle d'une session** : dans la carte « Dates et lieu » d'une session « Dans nos locaux », le champ **Salle** propose les salles de l'organisme (Salles et fermetures) ; **Autre lieu (à saisir)** garde la saisie libre (par exemple « Locaux de l'entreprise Dupont »). La salle est imprimée sur les documents, proposée d'office pour les nouvelles séances (et l'assistant « Générer les séances »), donc prise en compte par les alertes de salle occupée ou trop petite ; une salle utilisée par une session ne se supprime plus (la désactiver).

### Modifié

- **Date de fin estimée d'une session** : elle se met aussi à jour quand on choisit la formation du catalogue ou qu'on change les heures prévues après avoir saisi le début (plus seulement à la saisie du début), et saute désormais les fermetures de l'organisme en plus des week-ends et jours fériés. Une fin modifiée à la main n'est jamais écrasée.

## [0.15.64] - 2026-12-10

### Ajouté

- **Tests en ligne : versions** : l'éditeur d'un test liste ses versions publiées (date, auteur, questions, points, candidats qui l'ont passée). Une ancienne version se consulte en lecture seule et se **rétablit** : son contenu est republié sous un nouveau numéro et remplace le brouillon. Les versions passées et les tentatives des candidats ne changent jamais (preuve Qualiopi) ; le rétablissement est inscrit au journal d'audit.

### Modifié

- **Personne mise à la corbeille** : ses candidatures partent avec elle (elles disparaissent de la liste Candidats pour tous les profils) et reviennent quand la personne est restaurée ; une candidature mise à la corbeille avant elle y reste.
- **Parcours obligatoire avant le test** : tant que le parcours (Alternance ou Stagiaire, carte Orientation) n'est pas choisi, le test de positionnement ne s'envoie pas, son lien ne se génère pas et la candidature ne passe pas aux étapes « Test envoyé » ou « Test reçu ».
- **Carte Entretien, « Enregistrer »** : un entretien enregistré avec une date, un compte rendu, la RQTH ou des besoins d'adaptation fait passer la candidature à l'étape « Entretien » si elle était avant (jamais en arrière) ; la carte Dossier de formation propose alors « Admis » et « Non retenu ».
- **Carte Dossier de formation** : elle n'apparaît qu'une fois l'entretien enregistré et son compte rendu PDF produit (ou quand un dossier existe déjà) ; le bouton « Créer le dossier » de l'en-tête reste disponible pour un candidat admis.
- **Cartes Entretien et Dossier de formation** : la carte Entretien ne propose plus de passer à l'étape « Admis » ; dans la carte Dossier de formation, le bouton s'appelle simplement « Admis ».
- **Carte Test de positionnement, mise à jour automatique** : tant qu'un test est envoyé (ou son lien généré) et pas encore reçu, la fiche candidature relit le test toutes les 30 secondes (onglet affiché seulement) : score, « Reçu le », correction et étape apparaissent sans recharger la page ; la relecture s'arrête une fois le test reçu, et ce qui est en cours de saisie dans les autres cartes est gardé.

## [0.15.63] - 2026-12-10

### Ajouté

- **Compte rendu d'entretien en PDF** : avec le droit « Voir les données sensibles des candidats », « Enregistrer » sur la carte Entretien produit aussi le PDF du compte rendu (candidat, formation visée, résultat du test, date, personne qui l'a mené, compte rendu, RQTH, besoins d'adaptation), archivé sur la candidature et téléchargeable depuis la carte (« Compte rendu d'entretien (PDF du …) »). Seul le dernier est gardé ; il n'est servi que s'il n'a pas été altéré et reste réservé aux données sensibles.

### Modifié

- **Test de positionnement, « Enregistrer »** : le bouton de la carte ne s'active qu'une fois le test reçu (date de réception indiquée) et les réponses rédigées du test en ligne toutes corrigées ; l'enregistrer fait passer la candidature à l'étape « Entretien » (jamais en arrière : une candidature déjà à l'entretien, admise, non retenue ou désistée garde son étape).
- **Carte Dossier de formation** : le bouton « Créer le dossier de formation » s'y affiche aussi dès que le candidat est admis, en bas de la fiche.
- **Carte Entretien** : une fois la date de l'entretien saisie, la carte propose « Passer à l'étape « Admis » » (et non plus « Entretien »).

## [0.15.62] - 2026-12-10

### Corrigé

- **Test de positionnement reçu** : la personne qui a envoyé le test (ou généré son lien) est alertée dans « À traiter » dès que le candidat l'a renvoyé, jusqu'à l'étape « Entretien » ; le lien ouvre la liste de ces candidats. La carte Entretien attend le test demandé ; sans test pour ce candidat, elle s'affiche tout de suite.
- **Corriger les réponses rédigées** : la fenêtre montre désormais **toutes** les réponses rédigées du candidat (texte court ou long), regroupées par section : celles d'une question sans barème se lisent avec la mention « non notée », celles d'une question à points gardent leur note. Le bouton s'affiche dès qu'il existe une réponse rédigée, même sans rien à noter ; le calcul du score ne change pas. La liste défile dans la fenêtre et « Enregistrer la correction » reste visible.

## [0.15.61] - 2026-12-09

### Ajouté

- Infos collectives : **Scanner un document** dans « Ajouter une personne ». Un QR code ouvre une page sur un téléphone qui photographie une pièce d'identité ou tout document portant l'identité (attestation, CV, courrier…). La photo est lue par le serveur Octopus (Tesseract et RapidOCR, qui lit aussi le permis de conduire au format carte) puis effacée aussitôt, jamais gardée. La bande de caractères d'une pièce d'identité donne civilité, prénom, nom et date de naissance sans IA ; avec un connecteur IA, le **texte** lu (jamais la photo) lui est envoyé pour trouver aussi portable, e-mail, adresse et n° France Travail. Les champs trouvés se remplissent dans la fenêtre de l'ordinateur, à vérifier avant d'enregistrer.

## [0.15.60] - 2026-12-08

### Corrigé

- **Livret d'apprentissage, mois hors du contrat** : un mois déjà saisi qui sort d'un contrat raccourci n'affiche plus « Saisir les observations du tuteur », « Envoyer » ni « Signé sur papier » (ils répondaient une erreur) ; la mention « Mois hors du contrat : lecture seule, seul le visa reste possible » les remplace.
- **Livrets, envois automatiques** : une erreur imprévue pendant l'envoi automatique d'un lien de livret (apprentissage ou stage) ou d'un rappel ne bloque plus ce lien : il est retenté au passage suivant, et l'erreur est journalisée.

## [0.15.59] - 2026-12-07

### Ajouté

- **Droit « Gérer les sauvegardes »** (Rôles et droits › Administration) : la page Administration › Sauvegardes, sa pastille rouge et la section « Les sauvegardes » de l'aide en dépendent, au lieu de « Gérer les paramètres ». On peut donc confier les sauvegardes sans le reste de l'administration. À la mise à jour, tout rôle (ou utilisateur) qui avait « Gérer les paramètres » reçoit aussi ce droit : personne ne perd l'accès. Droit de niveau administrateur, signalé sur l'écran des rôles, double authentification conseillée.

## [0.15.58] - 2026-12-07

### Modifié

- **Administration › Sauvegardes** : la carte « Copie sur le NAS » affiche l'adresse du NAS, le dossier et la date de la dernière copie réussie (et du dernier essai s'il a échoué), que le NAS ait été branché depuis la page ou par `nas-setup.sh`. L'utilisateur du NAS n'est jamais affiché.
- **Aide** : nouvelle section « Les sauvegardes » (chapitre Administration, pour les personnes qui gèrent les réglages) : lire l'écran, sauvegarder maintenant, préparer un Synology et brancher le NAS, deuxième copie avec Hyper Backup, export pour déménager, récupérer des données (corbeille, retour à une date, serveur perdu) et exercice annuel.

## [0.15.57] - 2026-12-07

### Ajouté

- **Candidats › Infos collectives** : préparez une réunion d'information (DAS, formations présentées, responsable, origine), projetez un QR code le jour même et chaque participant remplit sa fiche complète sur son téléphone (identité, coordonnées, situation, niveau, formations qui l'intéressent, informations complémentaires). Pour une personne qui ne peut pas la remplir seule, le responsable l'ajoute lui-même.
- Les fiches reçues arrivent « à vérifier » : le responsable choisit une personne semblable du CRM (différences affichées, « Remplacer » à cocher) ou en crée une, puis une candidature « Identifié » s'ouvre pour chaque formation cochée. Elles apparaissent dans « À traiter » ; une fiche non validée est effacée trois mois après la réunion.
- Copie des sauvegardes sur un NAS en une commande : `sudo /opt/tms/ops/nas-setup.sh` pose les questions (adresse, utilisateur, dossier), dépose la clé de connexion sur le NAS (mot de passe demandé une fois, jamais enregistré), enregistre le réglage et fait un premier essai. Guide pas à pas dans `docs/install.md`, avec la deuxième copie du NAS vers un stockage en ligne.
- **Administration › Sauvegardes** sans terminal : « Brancher le NAS » (adresse, utilisateur, dossier, mot de passe du NAS chiffré dans le navigateur et lisible par le serveur seul), « Arrêter la copie sur le NAS », et « Exporter pour déménager » (export chiffré préparé par le serveur, téléchargeable 24 heures par l'administrateur qui l'a demandé). Le serveur doit avoir été mis à jour (`sudo /opt/tms/ops/update.sh`) pour activer ces boutons.
- Reconstruction guidée d'un serveur perdu à partir des sauvegardes du NAS : `install.sh --depuis-nas` sur une machine neuve, ou `sudo /opt/tms/ops/nas-restore.sh` sur un serveur installé. Questions une par une, liste des sauvegardes du NAS, sauvegarde de sécurité, récapitulatif de contrôle, et la copie de chaque nuit reprend dans le même dossier. Un mode exercice (réponse « n ») remet une sauvegarde sur une machine de test sans rien écrire sur le NAS ni envoyer d'e-mail. Guides « Reconstruire le serveur depuis le NAS » et « Exercice de reconstruction » dans `docs/install.md`.

## [0.15.56] - 2026-12-06

### Ajouté

- **Administration › Corbeille** : l'administrateur retrouve tout ce qui a été mis à la corbeille (CRM, catalogue, sessions, dossiers, candidatures…), voit qui l'a supprimé et quand, et le restaure en un clic pendant 12 mois. Une restauration impossible dit quoi faire (« Restaurez d'abord l'entreprise… »). Nouveau droit « Gérer la corbeille », accordé à l'administrateur.
- Après 12 mois, seuls les éléments sans rien de rattaché (notes, pièces jointes, tâches, séances vides, salles et tests en ligne jamais utilisés) sont effacés pour de bon, chaque nuit ; le reste sort simplement de la liste.

### Corrigé

- Restaurer une personne dont un rattachement identique a été recréé entre-temps affiche un message au lieu d'une erreur.
- Un dossier mis à la corbeille ne bloque plus la création d'un nouveau dossier depuis le même devis.
- Une formation mise à la corbeille garde ses plaquettes pour les retrouver à sa restauration.
- Une note supprimée ou restaurée met à jour le « dernier contact » de sa fiche ; une action commerciale restaurée revient dans l'agenda Outlook.

## [0.15.55] - 2026-12-04

### Ajouté

- Logo d'Octopus-ERP par défaut : menu, en-tête sur téléphone, pages de connexion et icône de l'onglet du navigateur. Le logo de la société par défaut (Administration › Sociétés) le remplace partout une fois connecté, icône de l'onglet comprise. Les PDF n'impriment toujours que le logo de la société.

## [0.15.54] - 2026-12-03

### Sécurité

- Mise à jour de Laravel en 12.75.0 : corrige deux failles publiées le 3 décembre (contournement d'une validation par une clé de tableau vide, déni de service par un corps de requête JSON piégé).
- Un échec d'envoi du courriel RGPD aux gestionnaires n'inscrit plus le texte du serveur d'envoi dans le journal (il peut citer l'adresse du destinataire) : seuls la classe de l'erreur et son code y figurent.

### Interne

- Remplacement de `BigDecimal::stripTrailingZeros()`, obsolète, par `strippedOfTrailingZeros()` (heures des modules, réponses numériques des tests en ligne).
- Règle de numérotation des nouvelles migrations ajoutée au guide du dépôt.

## [0.15.53] - 2026-12-02

### Modifié

- Sessions : l'écran s'ouvre désormais en vue **Colonnes** (la **Liste** reste à un clic, et le dernier choix est toujours retenu sur l'appareil). Le guide précise qu'une carte se déplace par sa poignée, de *Planifiée* à *Confirmée* ou l'inverse.

## [0.15.52] - 2026-12-02

### Corrigé

- Jeu de démonstration : le mot de passe généré s'affiche désormais tel qu'il est enregistré. Environ un mot de passe sur 250 contenait `\<` ou `</>`, que la console retirait, et le mot de passe affiché était alors refusé à la connexion.

## [0.15.51] - 2026-12-01

### Ajouté

- **Candidatures : « Non retenu » depuis la carte Entretien** : un bouton à côté de « Admis » ouvre le changement d'étape réglé sur « Non retenu », motif à choisir.
- **Textes de l'application** : les tirets longs « — » sont remplacés par des tirets simples « - » dans les écrans, e-mails, documents et guides.

## [0.15.50] - 2026-12-01

### Ajouté

- **Test de positionnement facultatif** : case **Test de positionnement** sur la fiche formation (cochée par défaut, comportement inchangé) et, sur la candidature, case « Test demandé pour ce candidat » pour faire une exception d'un clic. Sans test, les étapes « Test envoyé » / « Test reçu » disparaissent, l'entretien et l'admission ne le réclament plus et la mesure Qualiopi (indicateur 8) ne compte que les candidatures avec test ; un test déjà envoyé ou reçu reste affiché.

## [0.15.49] - 2026-12-01

### Ajouté

- **Alertes des responsables** : une **cloche** en haut de chaque page donne le total « À traiter » et y mène ; chaque matin du lundi au vendredi, un **récapitulatif « À traiter » par e-mail** part à chaque utilisateur qui a des éléments en attente (liste et nombres, lien vers la page, aucune donnée personnelle ; Administration › Automatismes, activé par défaut ; modèle d'e-mail « Récapitulatif À traiter »). Les lignes suivent les droits et leur périmètre : le responsable d'un DAS pour ses DAS, la direction et Admin (bureau) pour tout l'organisme.

### Modifié

- **Responsable DAS** : il reçoit par défaut « Saisir les présences » sur « Ses DAS » (valider une demi-journée d'émargement, confirmer un rattrapage), accordé une fois à la mise à jour ; « Clôturer les présences » reste à la direction.

## [0.15.48] - 2026-12-01

### Ajouté

- **Mes apprenants (formateur)** : une page **Mes apprenants** dans le menu d'un formateur liste les stagiaires des sessions où il intervient (en cours, à venir, terminées depuis moins de 90 jours), avec recherche, prochaine séance, heures réalisées et prévues, pastille « À signer » quand une demi-journée ouverte aujourd'hui n'est pas signée, et accès au suivi et au livret. Le suivi n'affiche ni motifs d'écart, ni e-mail ; les présences ne se saisissent que sur ses propres séances.

## [0.15.47] - 2026-12-01

### Ajouté

- **Documentation par rôle** : chaque utilisateur a **Ma documentation** (`/aide`, imprimable), un guide d'utilisation limité à ce que ses droits et périmètres lui permettent de faire (rôles personnalisés compris), avec captures d'écran ; un formateur n'y trouve que les écrans de son menu (son planning, ses livrets, ses appels de suivi). Administration › **Documentation** : mot d'accueil et contact, aperçu de la documentation d'un rôle ou d'un utilisateur, envoi du lien par e-mail à un utilisateur ou à tout un rôle (modèle « Lien vers la documentation »). Guide : `admin.md` § 26.
- **Jeu de démonstration du bac à sable** (`tms:demo:seed`) et captures d'écran de la documentation (`npm run guide:captures`) : voir `install.md`.

## [0.15.46] - 2026-12-01

### Modifié

- **Rôle « Admin (bureau) »** : le rôle système « Commercial » s'appelle désormais « Admin (bureau) » partout (Rôles et droits, Utilisateurs, invitations), avec pour le moment les droits et périmètres par défaut de la direction. Dans un organisme existant, le rôle est complété à la mise à jour par les droits que détient sa direction (hors gestion des utilisateurs, des rôles et des connecteurs), sans rien retirer ni réduire ; la double authentification reste au choix de l'administrateur. Le nom technique `commercial` ne change pas (`--role commercial`). Guide : `admin.md` § 10.

## [0.15.45] - 2026-12-01

### Modifié

- **Rattrapage d'émargement plus simple** : possible dès qu'une demi-journée du jour est validée (avant, il fallait attendre le lendemain) ; bouton **Signer ici** sur la ligne d'un stagiaire qui n'a pas signé (page de signature dans un nouvel onglet) à côté de **Envoyer un lien** ; dans les présences de la séance, **Faire un rattrapage** mène à la demi-journée validée où il manque des signatures.

### Corrigé

- **Rattrapage de plusieurs demi-journées** : une demi-journée validée sans la signature du stagiaire est de nouveau proposée (l'absence écrite par la validation l'excluait) ; seule une absence saisie à la main l'exclut.

## [0.15.44] - 2026-12-01

### Ajouté

- CRM : depuis la fiche d'un interlocuteur, « Nouvelle opportunité » ouvre le formulaire sur son entreprise (un lien par entreprise active) avec lui-même comme contact.

## [0.15.43] - 2026-12-01

### Ajouté

- **Entreprises : une colonne cochée devient un critère de filtre** : cocher une colonne dans « Colonnes de l'export » ajoute son critère dans la zone Filtres (la décocher le retire) : « contient » pour SIRET, IDCC, e-mail, téléphone, site web, adresse, ville et pays (code), « commence par » pour le code postal (69 = Rhône), liste pour la forme juridique, le type d'établissement et la taille, période « du … au … » pour le dernier contact et la création. La liste et l'export suivent les mêmes critères, mémorisés dans les filtres enregistrés.
- **Entreprises : « Réinitialiser les filtres »** toujours visible en haut de la zone Filtres : vide tous les critères, garde les colonnes cochées.

### Corrigé

- **Entreprises** : deux critères saisis à la suite ne s'annulent plus ; le filtre « Type » est de nouveau gardé dans un filtre enregistré.

## [0.15.42] - 2026-12-01

### Modifié

- **Livret d'apprentissage dans le livret de suivi** : la partie entreprise du livret d'un apprenti (pages du mois, liens à l'apprenti et au tuteur, signatures, visa, colonne entreprise de la grille) se suit désormais dans Formation › **Livrets**, sous-onglets **Entreprise** et **Visites** du livret de l'apprenti ; la carte Alternance de la candidature mène au livret par **Suivi du livret**. Tout ce qui avait été saisi est repris à la mise à jour, sans perte. Les liens déjà envoyés aux apprentis et aux tuteurs continuent de marcher (y compris le code déjà demandé) et les anciennes pages Livrets d'apprentissage redirigent vers les nouvelles. L'automatisme « Livret d'apprentissage » ne renvoie rien de ce qui était déjà parti. Guide : `sessions.md` § 13, `admissions.md` § 4 bis.
- **Droit « Suivre les livrets »** : il couvre aussi le livret d'apprentissage (pages entreprise, visites, envoi des liens) et remplace « Suivre le livret d'apprentissage », retiré ; chaque rôle qui avait l'ancien droit reçoit le nouveau avec le même périmètre.
- **PDF du livret d'apprentissage** : plus de lignes vierges ni de cases de signature vides à remplir à la main ; seules les parties saisies sont imprimées et chaque case indique « Signé en ligne le … par … », « Signé sur place le … par … », « Signé sur papier » ou « Non signée ».

### Ajouté

- **Signature du représentant légal en ligne** : quand l'apprenti est mineur, son représentant légal reçoit après lui le lien du mois, lit la page et la signe (code par e-mail et signature dessinée) ; le lien du tuteur suit. Nouveau modèle d'e-mail « Livret d'apprentissage : suivi du mois (représentant légal) » ; « À traiter » signale un représentant légal sans e-mail.
- **Visites en entreprise signées sur place** : le tuteur, et l'apprenti s'il est présent, signent la visite sur l'écran du formateur ; une visite signée ne se modifie plus.

## [0.15.41] - 2026-11-30

### Ajouté

- **Finance › Financeurs** : l'annuaire des OPCO et financeurs publics (fiches entreprises du CRM de type « OPCO » ou « Financeur public », jamais dupliquées), avec ce que chacun doit (accordé, facturé, encaissé, reste dû, retard), ses financements et ses factures. **+ Ajouter** reprend ou crée France Travail, la Caisse des dépôts, l'Agefiph, le FIPHFP, Transitions Pro, l'État (DREETS), les régions cochées et les 11 OPCO, ou fait d'une entreprise existante un financeur.
- **Règles de facturation d'un financeur** : paie directement l'organisme (repris sur chaque nouveau financement), dépôt Chorus Pro (code service et n° de prise en charge repris sur ses factures), délai de paiement (échéance et mention du PDF), pièces à joindre (rappelées sur la facture), contact et e-mail de facturation (adresse de ses factures). Nouveaux droits « Consulter les financeurs » et « Gérer les financeurs » (administrateur et direction).

## [0.15.40] - 2026-11-30

### Ajouté

- **Livret de stage** : chaque stagiaire (hors alternant) d'une session avec des périodes de stage a une page par stage, à ses propres dates. Le tuteur se choisit (ou se crée) dans le stage du stagiaire. Le stagiaire décrit ses activités et signe par un lien reçu par e-mail ; le lien du tuteur part alors tout seul (appréciation, grille côté stage, signature). Sous-onglet **Stage** du livret (envois, « signé sur papier », colonnes de stage dans la grille), PDF du livret de stage, et compteur dans Formation › Livrets.
- **Automatisme « Livret de stage »** (désactivé par défaut, Administration › Automatismes) : lien au stagiaire le dernier jour de son stage à 13 h 30, rappels à 7 et 14 jours ; « À traiter » signale les stages sans tuteur ou sans e-mail.

## [0.15.39] - 2026-11-30

### Corrigé

- **Correction d'un test en ligne** : les notes données à la main comptent tout de suite. La carte du candidat, « Score ou niveau » et le PDF affichent la note acquise jusqu'ici (« 17 / 30 (1 à noter) ») au lieu de la seule note automatique, qui restait à 0 pour un test sans corrigé automatique. Une question rédigée laissée sans réponse vaut 0 sans attendre la correction : « Corriger (N à noter) » ne compte plus que les réponses à lire.

## [0.15.38] - 2026-11-30

### Ajouté

- **Tableaux de bord › Semaine** : « Voir le détail » sur **Appels faits** et **Rendez-vous fixés** ouvre la liste des actions qui composent le chiffre (même périmètre et mêmes filtres que la carte) ; pour un rendez-vous fixé, la date de création et la date prévue.

## [0.15.37] - 2026-11-30

### Ajouté

- **Livret de suivi (partie centre)** : nouvelle case **Livret de suivi (centre)** sur la fiche formation et nouveau menu **Livrets** (droit « Suivre les livrets », à périmètre « Ses fiches », « Ses DAS », « Ses séances » ou « Tout »). Pour chaque stagiaire, une page par mois de séances : observations du formateur par semaine, visa, grille de compétences (A, ECA, NA), et un bouton **PDF** qui imprime la partie centre. L'anonymisation d'une personne efface ses travaux, observations, noms de signature et dessins, et son export RGPD contient une section « livrets ». Le **livret d'apprentissage** d'un alternant lit désormais sa partie centre dans ce livret : les pages, signatures et visas déjà saisis y sont repris sans perte. Guide : `sessions.md` § 13.
- **Livret dans la page Suivi d'un stagiaire** : l'onglet **Livret** de sa page **Suivi** est le livret lui-même (même écran que Formation › Livrets), avec des sous-onglets selon son profil : **Centre**, **Entreprise** pour un alternant (mois entreprise du livret d'apprentissage : envoi des liens à l'apprenti et au tuteur, signé sur papier, visa) et **Grille de compétences**. Chaque enregistrement ramène au même sous-onglet ; **Télécharger le PDF** et, pour un alternant, **PDF du livret d'apprentissage**. Guide : `sessions.md` § 3 et § 13.
- **Livret de suivi : saisie avec l'apprenant** : sur chaque mois de l'onglet Centre, **Saisir avec l'apprenant** permet au formateur de taper avec lui son travail semaine par semaine (**Enregistrer**) puis de le faire signer à l'écran (**Signer**) ; la page indique « Signé sur place », « Signé en ligne » ou « Signé sur papier ». Le lien du livret d'apprentissage reste : la première signature compte, le lien montre alors la page centre en lecture seule et l'apprenti n'y signe plus que sa page entreprise (le lien se ferme s'il n'a plus rien à signer). Guide : `sessions.md` § 13.

## [0.15.36] - 2026-11-30

### Ajouté

- **Émargement ouvert automatiquement** : chaque matin, l'émargement en ligne de chaque demi-journée qui a une séance s'ouvre tout seul (Administration › Automatismes, activé par défaut). Le formateur n'a plus qu'à afficher le QR code ; un oubli d'ouverture ne laisse plus une journée sans signatures. Une demi-journée déjà ouverte n'est pas touchée.

### Modifié

- **Générer les séances** : quand il n'y a rien à créer (heures du module déjà planifiées ou aucun créneau libre), l'assistant le dit et rappelle qu'il ne modifie pas les séances existantes : pour leur donner un formateur, une salle ou d'autres horaires, cochez-les puis « Modifier la sélection ».
- **Alertes des séances condensées** : au-delà de trois alertes après l'enregistrement de séances (formateur ou salle déjà pris, férié…), le message les regroupe par type et par personne ou salle (« severine a déjà une séance aux mêmes heures : 106 séances du 01/12/2026 au 22/02/2027 (S-2026-0004). ») au lieu de les lister une à une ; le détail reste sur chaque séance du planning.

## [0.15.35] - 2026-11-30

### Modifié

- **Planning individuel en agenda** : la page « Suivi » d'un stagiaire s'ouvre sur un onglet **Agenda** (mois ou semaine) qui montre ses séances, ses dispenses, ses rattrapages, ses horaires et, pour un alternant, ses jours en entreprise. Un clic sur une séance permet de changer ses horaires ou de le dispenser de la séance, de la journée ou de la semaine (les séances verrouillées sont ignorées et signalées), et d'annuler de la même façon. La fenêtre « Planning individuel » est remplacée par cet agenda.

## [0.15.34] - 2026-11-30

### Ajouté

- **Code RS sur la fiche formation** : nouveau champ **Code RS (Répertoire spécifique)** à côté du code RNCP. À la saisie, le même encadré affiche la fiche officielle de France compétences (intitulé, état, fin d'enregistrement ; vert, orange ou rouge) et **Reprendre du RS** remplit, s'ils sont vides, l'objectif BPF (« Certification ou habilitation enregistrée au répertoire spécifique (RS) »), la spécialité NSF et la grille de compétences. « À traiter » et le filtre du catalogue signalent aussi les codes RS inactifs, inconnus ou finissant dans 6 mois. Le répertoire est chargé par la même commande `tms:rncp:sync`, qui garde désormais les fiches RS de l'export.

## [0.15.33] - 2026-11-30

### Corrigé

- **IA Anthropic refusée à chaque utilisation** : la proposition d'une fiche formation par l'IA affichait « L'intelligence artificielle a refusé la demande (modèle ou paramètres incorrects) » alors que le test du connecteur réussissait. L'API Anthropic refuse une sortie structurée de plus de 16 champs à type union (`["string", "null"]`) et la fiche formation en comptait 20. Quand la limite serait dépassée, les textes facultatifs partent désormais comme de simples textes (texte vide = non renseigné) ; un schéma encore trop complexe est refusé avant tout appel, avec un message dédié (« format de réponse demandé trop complexe pour ce fournisseur », le connecteur n'est pas en cause), qui sert aussi quand Anthropic refuse le schéma. Le test du connecteur envoie maintenant des champs nullables et imbriqués, comme une vraie demande. Le test en ligne tiré d'un PDF envoyait aussi une liste de types (`["string", "boolean", "null"]`) dans un `anyOf`, que l'API peut refuser : chaque type a désormais sa propre branche, et tout mot-clé refusé par Anthropic (`oneOf`, objet sans `additionalProperties: false`…) est signalé avant l'appel.

## [0.15.32] - 2026-11-30

### Modifié

- **Thème visuel étendu** : fiches entreprise et personne, devis, factures, catalogue et administration suivent le nouveau thème (titres plus grands, panneaux d'informations sur fond parchemin, tableaux et liens harmonisés).

## [0.15.31] - 2026-11-30

### Corrigé

- **Nom de l'application sur un serveur installé** : l'installateur écrit `APP_NAME=` vide dans le `.env` ; le nom affiché (titres, expéditeur des e-mails, double authentification) était alors vide. Il vaut désormais « Octopus-ERP » quand `APP_NAME` est vide ou absent.

## [0.15.30] - 2026-11-29

### Modifié

- **Le logiciel s'appelle désormais Octopus-ERP** : titre des pages, nom de l'expéditeur des e-mails et de l'application de double authentification, agenda Outlook/iCal (« Mon agenda Octopus-ERP »), libellés des écrans, PDF, messages d'installation et de sauvegarde, documentation. Les noms techniques ne changent pas (`/opt/tms`, unités `tms-*`, base `tms`, commandes `tms:`) et les files d'attente, le cache et les sessions gardent leur préfixe `tms` : la mise à jour ne perd aucun travail en attente et ne déconnecte personne. Un serveur dont le `.env` fixe `APP_NAME` garde ce nom.

## [0.15.29] - 2026-11-29

### Modifié

- **Nouveau thème visuel** (`DESIGN.md`) : un seul bleu d'action, texte encre, fonds blanc et parchemin, police système (SF Pro), texte courant à 17 px, boutons en pilule, cartes arrondies sans ombre ; mode sombre adapté et couleurs d'état foncées pour rester lisibles (contraste AA).

## [0.15.28] - 2026-11-27

### Ajouté

- **Champs personnalisés des formations** : Administration › Champs personnalisés a un onglet **Formations** (texte court, texte long, liste de choix ; ordre ; obligatoire ou non). Les champs se remplissent dans la carte **Présentation** de la fiche formation, s'affichent sur sa page, sont proposés dans l'export du catalogue et figurent dans le programme (PDF).

## [0.15.27] - 2026-11-27

### Corrigé

- **Page d'un dossier** : un document d'un type que la version installée ne connaît pas (ajouté par une version plus récente) s'affiche « Type de document inconnu » au lieu de faire planter la page.

### Amélioré

- **Page d'une session plus rapide** : le bloc Documents des stagiaires ne relit plus chaque inscription, ses heures et sa formation une par une (session de 6 stagiaires : 259 → 164 requêtes, sur toutes les étapes).
- **Page d'un dossier plus rapide** : le bloc Documents lit le dossier, les signatures, les envois en échec et les sociétés une seule fois pour toute la liste, et non plus une fois par document (dossier de 6 stagiaires avec leurs documents : 401 → 148 requêtes).
- **« À facturer » et « À traiter » plus rapides** : ce qui est dû est calculé pour tous les dossiers en une fois. Le nombre de requêtes ne grandit plus avec le nombre de dossiers (« À facturer », dans les tests : 3 dossiers, environ 170 → 72 requêtes ; 9 dossiers, environ 460 → 72).

## [0.15.26] - 2026-11-25

### Ajouté

- **Documents de chaque stagiaire depuis le dossier** : bloc Documents, ligne « Pour chaque stagiaire » : **contrat individuel de formation**, **règlement intérieur et charte des droits et devoirs du stagiaire**, **autorisation de droit à l'image** (cases J'autorise / Je n'autorise pas). Un document par stagiaire inscrit, PDF archivé, envoi et signature en ligne par le stagiaire ; textes et e-mails modifiables (textes d'origine à faire vérifier).

## [0.15.25] - 2026-11-25

### Ajouté

- **Livret d'apprentissage automatique** (Administration › Automatismes, désactivé par défaut) : le lien du mois écoulé part seul à l'apprenti le 1er du mois, avec des rappels à 7 et 14 jours à qui n'a pas signé. « À traiter » : livrets avec des pages non visées depuis plus de 30 jours. Qualiopi : mesures automatiques des indicateurs 11 (savoir-faire évalués) et 28 (pages signées par le tuteur, visites en entreprise).
- **Convention de formation en alternance** : deux nouveaux documents, **Convention de formation – apprentissage** et **– professionnalisation**, choisis selon le contrat. Ils remplacent la convention de formation d'un dossier en alternance et sont **émis automatiquement à la création du dossier**, avec envoi et signature en ligne comme la convention. Sur la candidature, **Convention d'alternance (aperçu PDF)** et l'ouverture de l'aperçu après « Enregistrer le contrat » (candidat admis). Textes modifiables dans Administration › Modèles de documents (textes d'origine à faire vérifier).
- **Candidature en alternance** : enregistrer le contrat d'alternance à l'étape **Entretien** fait passer le candidat à **Admis**, avec les contrôles habituels (formation visée, test reçu, champs requis pour l'admission). S'il en manque un, le contrat est enregistré et le message dit ce qui bloque l'admission.
- **Livret d'apprentissage en ligne** : menu **Livrets d'apprentissage** (nouveau droit « Suivre le livret d'apprentissage », « Ses séances » pour les formateurs). Le formateur saisit la grille A / ECA / NA côté centre, les visites en entreprise et les observations des pages « centre », vise chaque page du mois. L'apprenti puis le tuteur reçoivent un **lien du mois** : l'apprenti décrit ses travaux, le tuteur écrit ses observations et évalue les compétences en entreprise ; chacun signe en ligne (dessin et code par e-mail). « Signé sur papier » pour une page signée à la main. Le livret PDF reprend tout ce qui a été saisi.
- **Planning individuel d'un stagiaire** (liste des inscrits et *Suivi de formation* de la fiche candidature) : **dispenser** un stagiaire de séances ou d'un module entier, lui donner **ses horaires** sur une séance (arrivée tardive, départ anticipé), lui **ajouter des séances d'une autre session** (rattrapage : présences et émargement dans la session d'accueil, heures et facturation dans son dossier). Présences, émargement, convocation, rappel de la veille, attestation, heures réalisées et facturation suivent son planning ; ses **heures prévues** se recalculent (base − dispenses, jamais plus que les heures d'un module), le prix ne change pas.

## [0.15.24] - 2026-11-25

### Ajouté

- **Suivi individuel d'un stagiaire depuis la session** : à l'étape **Stagiaires**, un bouton **Suivi individuel** sur chaque inscrit ouvre son planning, ses présences, ses heures et ses signatures (le même bloc que la fiche d'un candidat admis, avec les mêmes actions), même sans candidature. Absent pour la liste d'attente et les désinscrits.

## [0.15.23] - 2026-11-24

### Ajouté

- **Suivi de formation d'un candidat admis** : sur la fiche candidature, dès qu'il est inscrit à une session, son **planning** (séances à venir et passées : horaires, module, formateur, lieu ou distanciel), ses **présences** par séance avec heures réalisées / prévues, et ses **signatures d'émargement** par demi-journée (heure, à l'heure ou rattrapage et son état, dessin de la signature). Planning selon *Consulter les sessions*, présences et signatures selon les droits de présences (hors « Ses séances »). Un gestionnaire des présences y **note la présence** d'une séance passée, **confirme ou refuse** un rattrapage et **envoie un lien de rattrapage** pour une demi-journée non signée (jamais sur un mois clôturé).

## [0.15.22] - 2026-11-24

### Ajouté

- **Entreprises** : filtre **Code APE (NAF)** dans la liste, pour cibler un secteur : code complet (« 5610A ») ou début de code pour toute une famille (« 56 », « 56.10 ») ; point, espaces et casse indifférents. Se combine aux autres filtres, s'enregistre dans un filtre et s'applique à l'export.

## [0.15.21] - 2026-11-24

### Ajouté

- **Tableaux de bord** (onglet Mois / direction) : carte **Actions faites**, les actions réalisées dans la période, tous types confondus. « Voir le détail » de **Actions faites** et de **Rendez-vous faits** ouvre la liste de ces actions, avec les filtres du tableau de bord.

## [0.15.20] - 2026-11-24

### Ajouté

- **Tableaux de bord** (onglets Semaine et Mois / direction) : trois cartes d'actions. **Actions à faire** (non faites, en retard ou prévues dans la période), **Rendez-vous faits** (rendez-vous réalisés dans la période) et **Suivis à venir** (relances non faites hors rendez-vous, prévues de demain à la fin de la période) ; « Voir le détail » ouvre Mes actions commerciales pour les actions et les suivis.

## [0.15.19] - 2026-11-24

### Corrigé

- **Présences d'une séance** : après « Tous présents » (ou une présence notée ou effacée), les demi-journées d'émargement et leurs signatures disparaissaient de la fenêtre jusqu'à sa réouverture. Rien n'était effacé : chaque réponse les renvoie maintenant.

## [0.15.18] - 2026-11-24

### Corrigé

- **Reste à financer par ligne ou par stagiaire** : un financement du dossier entier n'était pas compté dans le détail ; une ligne visée par un autre financement affichait encore « Reste à financer » alors que le dossier était soldé. Il couvre maintenant d'abord ce que rien ne vise, puis ce qui manque aux lignes et aux stagiaires détaillés.

### Ajouté

- **Financements d'un dossier** : sous « Reste à financer », la part **Accordé** et la part **En attente d'accord** (« À demander », « Demandé »). Un financement de départ « À demander » couvrait tout le prix et affichait « Reste à financer : 0,00 € » sans rien dire de l'accord.
- **Financement OPCO** d'un dossier créé depuis un devis : le financeur est l'OPCO de la convention collective (IDCC) de l'entreprise quand sa fiche existe, sinon l'entreprise. Référentiel *Types de financeur* : case **Payé par l'OPCO de la convention collective**, cochée à la mise à jour sur « OPCO ».

## [0.15.17] - 2026-11-23

### Ajouté

- Devis : **Financement envisagé** (OPCO, CPF…), repris du mode de financement de l'opportunité, modifiable sur le brouillon, affiché sur le devis et imprimé dans son PDF.
- Dossier créé depuis un devis : le financement de départ suit ce mode (OPCO → financement OPCO « À demander », CPF → CPF). Référentiel *Modes de financement* : champ **Financement du dossier** (lien vers un type de financeur), posé à la mise à jour sur la valeur du même nom ; sans lien, le type par défaut du contractant comme avant.

### Modifié

- **Opportunité** : le **montant proposé** par les formations se calcule en direct dans le formulaire, sans enregistrer d'abord (plus de bouton « Calculer ») ; le champ s'appelle **Montant estimé HT** et dit à quoi il sert.

### Corrigé

- Tests de bout en bout alignés sur les libellés actuels (bouton du menu, « Changer le suivi… », confirmation d'« Envoyer à tous ») ; le test de visite n'attend plus indéfiniment une page qui se rafraîchit seule.

## [0.15.16] - 2026-11-23

### Ajouté

- **Date de fin estimée** : à la création d'une session, et dans l'assistant « Créer le dossier » d'un devis, saisir le début propose la fin d'après les heures, à 7 h par jour ouvré, week-ends et jours fériés exclus. Elle reste modifiable et n'écrase jamais une fin saisie à la main.
- **Test de visite** (`tests/e2e/zz-smoke.spec.ts`) : chaque page du menu et la première fiche de chaque liste s'ouvrent sans erreur serveur, sans erreur JavaScript ni texte cassé.

### Corrigé

- **Tableaux de bord, Mois / direction** : la carte **CA signé par DAS** suit maintenant les filtres **Commercial** et **Cible**. Elle affichait toujours le CA de toute l'équipe, si bien qu'« Appliquer » semblait sans effet. Filtrée, elle ne montre plus l'objectif de l'équipe.
- **Erreurs qui s'effaçaient** : le total « À traiter » du menu se chargeait en différé, et ce rechargement effaçait les erreurs lues par certains écrans (avertissement « Fiches similaires » et son bouton « Créer puis fusionner », devis, candidature, référentiels, règlements, fusion…). Il est maintenant calculé avec la page (gardé 60 s en cache).
- **Messages en double** : le message d'une action (« Formation créée. »…) s'affichait à la fois en haut de la page et dans la bannière en bas à droite ; il ne reste que la bannière (52 pages).
- **Barre de progression** des chargements : ses styles étaient refusés par la politique de sécurité du navigateur (erreur dans la console sur chaque page) ; ils reçoivent le jeton de la page.
- **Textes anglais** des composants de base : info-bulle « Toggle Sidebar » du bouton de menu, libellés lus par les lecteurs d'écran (« Close », « More »…).

## [0.15.15] - 2026-11-23

### Ajouté

- **Répertoire RNCP** (données ouvertes de France compétences, rechargées chaque semaine) : sur la fiche formation, la fiche officielle du code saisi (intitulé, niveau, état, fin d'enregistrement) et **Reprendre du RNCP** (objectif BPF, spécialité NSF, grille de compétences par blocs) ; « À traiter » signale les certifications inactives, inconnues ou finissant dans 6 mois.

## [0.15.14] - 2026-11-23

### Ajouté

- **Fiche Cerfa du contrat d'apprentissage (PDF)** sur la carte Alternance : toutes les rubriques du Cerfa, dans son ordre, remplies avec les données du TMS (dont le code RNCP), le reste marqué « à compléter », à recopier sur le portail de l'OPCO.

### Corrigé

- **Envoi d'un devis** : le destinataire proposé est l'**e-mail professionnel** de l'interlocuteur dans l'entreprise, sinon son e-mail personnel, sinon l'e-mail de l'entreprise. Il restait vide quand l'interlocuteur n'avait qu'un e-mail pro.

## [0.15.13] - 2026-11-23

### Ajouté

- **Fiche formation** : **heures en centre** et **heures en entreprise** (formulaire, page, export, programme PDF) ; durée en heures et en jours remplies l'une depuis l'autre (7 h par jour) ; bouton **Répartir les heures** entre les modules.
- **Opportunité** : avertissement quand le mode de financement choisi n'est pas prévu au catalogue pour une de ses formations, dans le formulaire (en direct) et sur la page. Il ne bloque rien.
- **Assistant IA du catalogue** : il propose aussi heures en centre et en entreprise, tarifs HT, et la durée manquante (heures ou jours) ; les heures sont réparties entre les modules au lieu d'être mises sur le premier.

## [0.15.12] - 2026-11-23

### Modifié

- **Import** : un export Entreprises ou Personnes se **réimporte tel quel**. Toutes les colonnes sont reconnues : rôles, formations d'intérêt, base légale, type particulier ou interlocuteur. Les entreprises, la fonction et les coordonnées pro d'une personne créent son rattachement, l'entreprise étant retrouvée par son nom exact. Dans l'export Personnes, les entreprises sont maintenant séparées par « ; ».
- **Menu Administration** rangé en quatre sections : Organisme, Listes et réglages, Modèles, Technique et sécurité.

## [0.15.11] - 2026-11-23

### Ajouté

- **Livret d'apprentissage (PDF)** sur la carte Alternance d'une candidature : déjà rempli (partenaires, équipe, parcours avec dispenses, planning, annexes de l'organisme, pages de suivi datées mois par mois, grilles de compétences, visites). Réglages dans Administration › Livret d'apprentissage.
- **Grille de compétences** d'une formation (activités types, compétences, savoir-faire), saisie en texte dans la fiche.

## [0.15.10] - 2026-11-23

### Ajouté

- **Fiche formation** : **Objectif (BPF)** et **Spécialité NSF** (liste officielle des 93 groupes), préparation du bilan pédagogique et financier ; colonnes de l'export.
- **Programme (PDF)** de chaque formation, mis en page depuis sa fiche et **daté de sa dernière mise à jour** (Qualiopi, indicateur 1).

## [0.15.9] - 2026-11-23

### Ajouté

- **Prochaine action** des opportunités : colonne de la liste et ligne des cartes du pipeline (date, type, objet ; en rouge si en retard), comme le demande le cahier des charges.

### Modifié

- **Fiche entreprise** : « Types » devient **Rôle(s)** (avec une aide) ; le **statut commercial** (prospect, client, inactif) ne s'affiche que pour une entreprise cliente ou sans rôle, plus pour un OPCO, un financeur ou un sous-traitant. Le rôle qui l'affiche se règle dans Administration › Référentiels (« Rôle client »).

## [0.15.8] - 2026-11-23

### Ajouté

- **Rattrapage de plusieurs demi-journées** (émargement) : un stagiaire, ses demi-journées passées encore à signer (jamais une absence notée ou excusée), un seul e-mail, un seul code, une seule signature pour toutes ; **Tout confirmer** par stagiaire.

## [0.15.7] - 2026-11-23

### Modifié

- **Questionnaire à chaud** : part tout seul **le dernier jour à 13 h 30** (avec les attestations, commande `tms:automation:last-day`) ; l'envoi du lendemain 7 h ne fait plus que rattraper.
- **Bloc Questionnaires de la session** : chaque questionnaire dit s'il est envoyé (date, réponses) ou quand il part tout seul (badge « Automatique ») ; « Lancer », « Inviter les nouveaux » et le QR code sont repliés sous « Envoyer à la main ».

## [0.15.6] - 2026-11-23

### Modifié

- **Attestations et certificats de réalisation automatiques** : envoyés **le dernier jour de formation à 13 h 30** aux stagiaires présents (l'après-midi comptée comme réalisée ; les absents du jour et les sortis exclus) ; la clôture du mois reste le rattrapage.

- **Documents des stagiaires** (session) : chaque type dit s'il part tout seul (badge « Automatique », date prévue ou « pensez à confirmer la session ») ou s'il est à faire à la main, avec le nombre émis et envoyés ; les boutons manuels sont repliés quand l'envoi est automatique, les cases vides disent « Partira seul ».
- **Inscrits** : « Inscrit » suffit (convocations, présences, attestations, factures) ; **« Confirmer » disparaît** (il ne déclenchait rien) et les inscriptions « Confirmé » redeviennent « Inscrit » (migration) ; « Promouvoir » devient **« Passer en inscrit »**.

## [0.15.5] - 2026-11-23

### Modifié

- **Générer les séances** : un créneau peut être limité à certains jours de la semaine (« un autre horaire le vendredi ») : ces jours-là, il remplace les créneaux « tous les jours » (plus de faux « Les créneaux ne doivent pas se chevaucher ») ; deux créneaux peuvent se chevaucher s'ils n'ont aucun jour en commun.
- **Suivi d'un module de session** : « Intervalle de dates » devient **« Période, heures saisies chaque mois »**, « Séances » devient **« Séances planifiées »**, chacun expliqué à l'écran ; « Passer en intervalle / en séances » devient **« Changer le suivi… »**, une fenêtre qui décrit le nouveau suivi (et pourquoi le bouton est grisé quand il y a déjà des séances ou des heures).

## [0.15.4] - 2026-11-23

### Modifié

- **Carte « Étapes » du dossier** : chaque étape dit si elle est faite (date), laquelle vient ensuite et comment elle avance seule (bloc Documents, signature en ligne, convocations automatiques, dates des sessions, factures) ; les corrections à la main (document envoyé hors du TMS, « Forcer En cours / Réalisé ») sont repliées sous « Corriger une étape à la main », avec un avertissement.

## [0.15.3] - 2026-11-23

### Ajouté

- **Acompte demandé à un financeur** : sur un financement accordé qui paie directement l'organisme, un pourcentage et une date ; dès cette date et jusqu'à la fin de la formation, le financeur reçoit une **facture d'acompte** ; la facture finale, au réalisé, la déduit (avoir si l'acompte dépassait le réalisé) et rappelle les acomptes déjà facturés.
- **« Facture d'acompte »** sur le PDF des échéances intermédiaires d'un échéancier et des acomptes de financeur.
- **Automatisme « Convention de formation »** (désactivé par défaut) : à la création d'un dossier depuis un devis signé, la convention de l'entreprise est émise et envoyée en signature en ligne au contact du dossier.
- **Financement sur la convention et le contrat** : financeurs (accord, montant, règlement direct) et reste à la charge du contractant (« sous réserve des accords en cours » tant qu'un financement n'est pas accordé).

## [0.15.2] - 2026-11-23

### Ajouté

- **Lieu « Dans nos locaux »** pour une session (fiche session et **Créer le dossier** depuis un devis) : on choisit la société ; son nom et son adresse s'impriment sur la convention, les convocations, le rappel de la veille et les calendriers.

### Modifié

- Page d'un dossier : le bloc **Documents** passe avant **Facturation** (la convention précède la facture) ; les blocs des autres modules ont une position (`DossierBlocks::register(..., $position)`).

## [0.15.1] - 2026-11-23

### Ajouté

- **OPCO officiel d'une convention collective** : table IDCC → OPCO tirée de la table SIRET-OPCO de France compétences (data.gouv.fr, mise à jour d'août 2026, 953 conventions, OPCO majoritaire de chaque IDCC). À l'ajout d'un financement, l'OPCO proposé suit cette table quand aucune fiche ne liste l'IDCC dans ses conventions couvertes (fiche retrouvée par son nom, sinon nom de l'OPCO indiqué). Sur la fiche d'un OPCO, **Reprendre les IDCC officiels de…** remplit les conventions couvertes.

## [0.15.0] - 2026-11-23

### Ajouté

- **Registres Qualiopi** (menu Qualité) : **Réclamations** (indicateur 31 : canal, réponse obligatoire pour clore) et
  **Amélioration continue** (indicateur 32 : origine, réclamation liée, responsable, échéance, résultat), avec leurs
  mesures automatiques sur 12 mois sur la fiche de l'indicateur.
- **Types d'organisation** (référentiel paramétrable) : Entreprise cliente, OPCO, Financeur public, Sous-traitant,
  Co-traitant, Prescripteur, plusieurs par fiche ; filtre de la liste, export, réunis à la fusion.
- **OPCO proposé depuis l'IDCC** : la fiche d'un OPCO liste les conventions collectives qu'il couvre ; à l'ajout d'un
  financement, l'OPCO de la convention du contractant est proposé d'office.
- **Convention de formation** : le SIRET et l'IDCC de l'entreprise contractante s'impriment sous son nom.
- **Coordonnées bancaires** de la société (Administration › Sociétés) : banque, IBAN (clé vérifiée) et BIC, imprimés
  sur chaque facture (« Règlement par virement »), jamais sur un avoir.

### Modifié

- **Financement par le contractant** : cocher « Paie directement l'organisme » n'est plus refusé ; la case est sans
  effet pour lui (il reçoit déjà la facture du reste à charge).

## [0.14.5] - 2026-11-22

### Modifié

- **Créer le dossier de formation** : le contractant se choisit (une entreprise ou le candidat comme particulier, au
  prix correspondant) ; pour une session intra visée, son entreprise est proposée d'office.
- **Créer le dossier de formation** (candidature admise) : un refus de l'inscription (session intra d'une autre
  entreprise, session complète…) s'affiche sous « Session » ; toute autre erreur s'affiche dans la fenêtre, plus de clic
  sans effet.
- **Fiche candidat** : le DAS vient avant la formation visée, qui ne propose que les formations de ce DAS ; la session
  visée doit appartenir au DAS de la candidature.

## [0.14.4] - 2026-11-22

### Ajouté

- **Justificatifs d'absence** : dans la saisie des présences, sous un stagiaire absent, partiel ou excusé, dépôt d'un PDF
  ou d'une image (10 Mo au plus) ; réservés aux gestionnaires (jamais au formateur), supprimés à l'anonymisation.
- Type de champ personnalisé **N° de sécurité sociale** (fiche candidat) : 15 caractères et clé vérifiés (Corse comprise),
  affichage par groupes, réservé aux personnes ayant le droit de voir les données sensibles.
- **IDCC** (convention collective) sur la fiche entreprise : saisie à 4 chiffres, affichage, export et import ;
  **Compléter depuis le SIRET** le remplit depuis l'annuaire officiel (Recherche d'entreprises).

### Modifié

- Un long numéro tapé dans un champ **Nombre** explique qu'il faut le type Texte (ou N° de sécurité sociale).
- **Test de positionnement** : la page utilise la largeur de l'écran au lieu d'une colonne étroite au centre.

## [0.14.3] - 2026-11-22

### Ajouté

- Commande `tms:platform-admin <e-mail>` : désigne l'opérateur de la plateforme, qui ouvre **Horizon** (suivi des
  tâches en échec), depuis le serveur seulement.
- La vérification d'intégrité des factures (`tms:finance:verify`) tourne chaque nuit à 4 h 10 ; une rupture alerte
  l'administrateur de l'instance.
- **Attestations et certificats de réalisation automatiques** (Administration › Automatismes, désactivé par
  défaut) : émis et envoyés le matin qui suit la clôture du mois du dernier jour de la session ; un document annulé
  n'est jamais refait.

### Modifié

- **Signature en ligne** : on demande d'abord son code, puis on dessine ; sous « Signer », ce qu'il reste à faire.
- **Clôture du mois** des présences : confirmation avant de clôturer.
- Bloc **Documents** : une ligne explique « Émettre » (numéro définitif) et « Envoyer » (e-mail).
- **Page du dossier** : les étapes indiquent qu'elles se mettent à jour seules depuis le bloc Documents ; les boutons de
  date à la main deviennent discrets (« Indiquer à la main… »).

## [0.14.2] - 2026-11-22

La 0.14.1 n'a pas été publiée (formatage refusé par la CI) : son contenu est livré ici.

### Ajouté

- **Planning des séances aux couleurs des sessions** : chaque session reçoit une couleur à son enregistrement (12
  couleurs à tour de rôle, les sessions existantes colorées par ordre de création) ; ses séances la portent dans le
  planning et « Mon planning », et la session l'affiche aussi (pastille dans la liste, bord de sa carte dans les
  colonnes, en tête de sa page).
- **Devis en un seul e-mail** : à l'envoi, la case **Joindre un lien de signature en ligne** (cochée par défaut) met le
  lien « bon pour accord » dans l'e-mail du devis, au lieu d'un second e-mail.
- **Bandeau des messages** : le résultat d'une action (enregistré, envoyé, refusé) s'affiche en bas de l'écran, là où
  l'on regarde ; un refus métier (document annulé, moteur PDF indisponible…) devient un message, plus une page
  d'erreur.
- **Confirmation des envois groupés** : « Envoyer à tous » et « Lancer le questionnaire » indiquent le nombre de
  stagiaires avant d'envoyer.
- Bloc **Documents** d'une session : sous « Convocation », la date de l'envoi automatique (ou « trop tard », ou « une
  fois la session confirmée ») ; **Émettre pour tous** les convocations propose alors de **laisser l'envoi automatique**
  ou d'**émettre et envoyer maintenant**, pour que les deux ne se croisent jamais.

### Modifié

- Logo neutre (plus de logo du kit de départ) sur la connexion et les pages publiques.
- Menu : « À faire » devient **Mes actions commerciales**, « Planning » (commercial) **Agenda commercial**,
  « Questionnaires » **Résultats des questionnaires** (Qualité) et **Modèles de questionnaires** (Administration).

## [0.14.0] - 2026-11-22

### Ajouté

- **Automatismes** (Administration › Automatismes) : chaque matin, **convocations** des sessions confirmées à J-7
  (ou le lendemain d'une confirmation tardive), **rappel la veille** aux stagiaires et aux formateurs, **relance des
  signatures en ligne** en attente (nouveau lien, 2 fois au plus) ; délais réglables, bouton **Exécuter maintenant**.
  Trois nouveaux modèles d'e-mails. Rien ne part deux fois.
- **À traiter** (menu, avec compteur) : ce qui attend chacun selon ses droits - sessions à préparer, rattrapages à
  confirmer, demi-journées non validées, devis sans réponse, actions à faire, candidatures, montants à facturer,
  factures à relancer.

## [0.13.0] - 2026-11-22

### Ajouté

- **Rattrapage d'émargement** : un stagiaire présent qui n'a pas signé rattrape sa signature après coup, **sur place**
  (lien de rattrapage d'une demi-journée passée, jusqu'à minuit) ou **à distance** (lien personnel par e-mail de 7 jours
  et code à 6 chiffres par e-mail). Chaque rattrapage est **confirmé ou refusé** par un gestionnaire des présences
  (onglet Présences) avant de compter ; la feuille signée l'indique. Deux nouveaux modèles d'e-mails.
- Émargement papier replié sous « Émargement papier (secours) » dans la feuille de présences d'une séance.
- Émargement en ligne : **Faire entrer ce jour-là** avance la date d'entrée d'un inscrit qui entre en formation plus
  tard, pour qu'il signe la demi-journée (nouveau droit « Faire entrer un stagiaire en formation » : administrateur,
  direction et Responsable de DAS par défaut ; mois clôturé refusé ; noté dans l'historique du dossier).
- Feuille d'émargement signée : bouton **Aperçu** (ouvre le PDF archivé dans un nouvel onglet) à côté de
  **Télécharger**.
- Rattrapage d'un jour passé **jamais ouvert** : bouton **Faire un rattrapage** dans les présences de la séance
  (gestionnaires seulement). L'ouverture d'un rattrapage est réservée aux gestionnaires des présences (jamais « Ses
  séances »).
- Onglet Suivi, **Séances du mois** : tableau qui défile, ouvert sur la semaine en cours (surlignée) ; voyant sur le
  bouton **Présences** : **vert** quand toutes les demi-journées du jour sont validées, **orange** quand une seule
  l'est.

### Corrigé

- Émargement : le badge d'un rattrapage suit sa confirmation (« à confirmer », « confirmé » avec voyant vert,
  « refusé ») au lieu de rester « à confirmer ».

## [0.12.0] - 2026-11-21

### Ajouté

- **Émargement en ligne** : par demi-journée (matin / après-midi, coupure à 13 h), le formateur affiche un **QR code** ;
  les stagiaires signent au doigt sur leur téléphone, sans compte (prénom et initiale seulement sur la page publique) ;
  le formateur (ou un gestionnaire des présences) signe et **valide** : les présences se remplissent (présent, partiel au
  prorata, absent), sans jamais écraser une saisie manuelle. **Feuille d'émargement signée** par session et par mois :
  PDF archivé avec les dessins, le valideur et les empreintes SHA-256. Service public prêt pour un futur connecteur
  (SoWeSign). Dessins effacés par l'anonymisation.
- **Questionnaires de satisfaction** (Qualiopi, indicateurs 30 et 2) : questionnaire **à chaud** en fin de session
  (e-mail avec lien personnel et **QR code** à afficher en salle, où le stagiaire choisit son nom) et **à froid** envoyé
  automatiquement N mois après (3 par défaut), questionnaire entreprise facultatif ; réponses sans compte, une seule par
  personne. Modèles paramétrables (notes de 1 à 5, choix, texte libre). Résultats sur la session, carte
  « Satisfaction », satisfaction sur la fiche de l'apprenant, page Qualité › Questionnaires avec export CSV, mesures
  Qualiopi automatiques. Droits « Consulter les résultats des questionnaires » et « Paramétrer les questionnaires ».
- Facture libre (équivalent des « factures annexes » de Formevol) : facture sans dossier pour un client, N° d'engagement et
  code service (Chorus Pro), lignes désignant un co-traitant du groupement (mention « mandataire du groupement » sur le
  PDF) ; écran Finance › À reverser pour suivre les reversements aux co-traitants (dû, reversé, reste, export CSV).

### Corrigé

- Émargement en ligne : une séance qui n'a pas lieu aujourd'hui indique pourquoi le bouton « Ouvrir l'émargement »
  manque (« S'ouvre le jour de la séance » ou « Pas d'émargement en ligne ce jour-là »).
- Émargement en ligne : quand aucun stagiaire n'est attendu à la demi-journée (date d'entrée en formation plus tardive,
  pas d'inscription), la page du stagiaire ne dit plus « Tout le monde a signé » et l'écran du formateur le signale.
- Sessions : une session passe « Terminée » dès son dernier jour quand son dernier mois est clôturé (Suivi › Clôture
  des mois), au lieu d'attendre le lendemain.
- Sessions : la carte « Clôture des mois » de la synthèse compte aussi le dernier mois d'une session à partir de son
  dernier jour, et affiche « Tous les mois sont clôturés » quand un mois a été clôturé avant la fin du mois.
- Local : page blanche sur les autres postes du réseau (lien de test de positionnement…). Le serveur Vite de
  développement ne démarre plus avec `docker compose up -d` (profil `dev`) ; les pages utilisent les fichiers construits.

## [0.11.0] - 2026-11-20

### Ajouté

- Bac à sable local (démonstration) : Administration › Bac à sable pour effacer les données de travail ou repartir de
  zéro, organisme et société fictifs ; uniquement avec `TMS_SANDBOX=true` et `APP_ENV=local`, jamais sur un serveur.
- Signature en ligne : le signataire **dessine sa signature** (obligatoire) ; elle apparaît dans l'encadré signature du
  document (convention, contrat, « Bon pour accord » du devis) et sur la page de preuve, avec son empreinte. Le document
  signé reprend exactement la page du document envoyé (gardée à l'émission) ; un document émis avant cette version porte
  le dessin sur la page de preuve seulement.
- Factures : un brouillon de facture sans ligne calculée explique pourquoi rien n'est encore dû (« Formation non
  terminée »…), ou invite à cliquer « Recalculer » quand un montant est devenu dû.
- CRM (lot 1e) : **tableaux de bord** (vues Semaine et Mois / direction, 12 indicateurs du cahier des charges avec leur
  formule, période précédente, filtres DAS / cible / commercial, exports CSV et PDF) ; **rappels de réactivation**
  automatiques 6 et 12 mois après un dossier, pour le responsable de la fiche ; **suivi formateur** 3 mois après la
  formation de chaque apprenant ; **besoins futurs** sur les fiches ; réglages du CRM (délais, étape des leads, fenêtre
  de rétention) ; résultats d'action « joint ». Le rôle Formateur voit et complète ses propres actions. Droit « Consulter les tableaux de bord », réglable par rôle.
- Admissions : compteur rouge sur « Candidats » pour le responsable de DAS, nombre de candidatures encore « Identifié »
  dans ses DAS.

### Modifié

- Sessions : un formateur peut saisir les présences de ses propres séances depuis le « Suivi » de la session.

- Documents : l'attestation de fin de formation et le certificat de réalisation s'émettent dès le dernier jour de la
  formation (et non plus le lendemain).

### Corrigé

- Dossiers : « Mettre à la corbeille » n'est plus proposé sur un dossier facturé (l'action était déjà refusée).

## [0.10.0] - 2026-11-20

### Ajouté

- Documents (0.10, livraison 1) : **convention de formation** (contractant entreprise) et **contrat de formation**
  (particulier) émis depuis le dossier avec ses données, numérotés `DOC-<année>-<NNNNN>`, archivés et figés, envoyés par
  e-mail, annulables avec motif ; textes modifiables par organisme ou par société (Administration › Modèles de
  documents) ; signature et cachet de la société ; droits `documents.view` et `documents.manage` ; le dossier passe à
  « Convention envoyée » à l'envoi.
- Documents (0.10, livraison 2) : **convocation**, **attestation de fin de formation** et **certificat de réalisation**
  (modèle du ministère) par stagiaire, émis et envoyés un par un ou pour toute la session (page de la session), cartes
  « Convocations » et « Attestations » de la synthèse ; le dossier passe à « Convocations envoyées ».
- Signature en ligne (0.10, livraison 3) : convention, contrat et devis (« Bon pour accord ») signés par un lien
  personnel et un code reçu par e-mail, PDF signé avec page de preuve (signature électronique simple) ; le dossier passe
  à « Convention signée », le devis à « Accepté » avec son exemplaire signé.
- Qualité : module **Qualiopi** (menu Qualité › Qualiopi, droits `qualite.view` et `qualite.manage`) sur le référentiel
  2026 (décret n° 2026-728, 33 indicateurs) : suivi par indicateur (applicabilité justifiée, statut, responsable, date
  de revue, notes), preuves (fichier, lien, note), mesures automatiques (indicateurs 1, 5, 8, 12 et 13) et export du
  dossier d'audit (ZIP : sommaire PDF et fichiers par indicateur, journalisé).

### Corrigé

- Admissions : le bloc « Informations complémentaires » (champs personnalisés) s'affiche dès l'ouverture de la
  candidature, et non plus seulement à partir de l'entretien.

## [0.9.2] - 2026-11-19

Admissions : parcours Alternance / Stagiaire, tests de positionnement (PDF par DAS ou formation, lien personnel, test en
ligne corrigé dans le TMS, test obligatoire avant l'entretien) ; CRM : cartes Actions et Rendez-vous de l'accueil,
« Attribuer à » plusieurs personnes ; mention d'exonération de TVA datée. L'export comptable et la facture électronique
passent à une version suivante.

### Ajouté

- **Tests de positionnement en ligne** (Formation › Tests en ligne) : éditeur de sections et de questions (réponse courte
  ou rédigée, choix unique ou multiple, vrai / faux, nombre à compléter, oui / non) avec bonnes réponses, points et durée
  limite ; **Créer depuis un PDF** par l'intelligence artificielle (brouillon à relire) ; versions figées à la
  publication. Le candidat passe le test **sur ordinateur** par son lien (réponses enregistrées au fil de l'eau,
  chronomètre, copier-coller bloqué, sorties de la page relevées) ; correction automatique des questions fermées, notation
  à la main des réponses rédigées sur la candidature, note dans « Score ou niveau » ; **copie du candidat en PDF**.
- **Test de positionnement - Générer le lien** : le lien personnel du candidat s'affiche sur la candidature avec
  **Copier**, sans e-mail obligatoire ; « Envoyer par e-mail » reste possible.
- **Accueil (CRM)** : cartes **Actions** (créées et réalisées dans le mois) et **Rendez-vous pris** (fixés dans le mois),
  comparées au mois précédent, avec les 12 derniers mois, dans le périmètre de chacun.
- **Attribuer à plusieurs personnes** une action ou un rendez-vous (champ « Attribuer à », le premier choisi est le
  responsable) : chacune la voit dans son « À faire » et son planning et peut la modifier et la terminer.
- **Tests de positionnement** : la bibliothèque (Catalogue › Plaquettes et tests) accueille les tests PDF, rattachés aux
  DAS et/ou aux formations ; la carte « Test de positionnement » d'une candidature propose ceux de sa formation ou de son
  DAS, **Envoyer le test** les envoie par e-mail avec un **lien personnel** (14 jours, sans compte) où le candidat dépose
  sa copie (PDF ou photos) : elle arrive sur la candidature, « Reçu le » et l'étape suivent.
- **Admissions - parcours du candidat** (carte Orientation) : *À définir*, *Alternance* ou *Stagiaire* (formation
  continue sans contrat). La carte Alternance n'apparaît que pour le parcours Alternance ; un contrat met le parcours à
  Alternance et le garde ; filtre **Parcours** et colonne de l'export.

### Modifié

- Admissions : le **test de positionnement est obligatoire** - Entretien et Admis exigent sa date de réception ; le
  bouton « Passer le test » est retiré, comme « Joindre le test » (les copies déposées par le candidat restent affichées).
- Menu : **Candidats** passe dans **Formation**, au-dessus de Dossiers.
- Admissions : l'onglet **Apprenants** devient **Stagiaires**, le badge « Apprenant » devient « Stagiaire ».
- **Mention d'exonération de TVA** des devis et factures, alignée sur l'expert-comptable : « Exonération de TVA, art. 261,
  4-4° a du CGI » jusqu'au 31 décembre 2026, « Exonération de TVA, art. L. 213-93 du CIBS » à partir du 1er janvier 2027
  (selon la date du devis ou de validation de la facture ; un avoir garde l'exonération de la facture qu'il corrige).

## [0.9.1] - 2026-11-19

Admissions (candidats, alternance) et suivi des paiements : règlements, factures soldées, relances, protection du
particulier. Export comptable et facture électronique en 0.9.2.

### Ajouté

- **Module Admissions** (menu **Admissions**, guide `docs/admissions.md`) : candidatures (étapes, motif de non-retenue,
  formation, code RNCP repris de la formation), pièces jointes, **contrat d'alternance** (employeur, tuteur, dates),
  **champs personnalisés** paramétrables par l'organisme ; données sensibles (RQTH, besoins d'adaptation, compte rendu
  d'entretien) réservées au droit `admissions.sensitive.view` ; liste filtrée et export CSV ; bloc Candidatures sur la
  fiche personne.
- **Création du dossier** depuis une candidature admise (inscription à la session, financement, contractant par défaut =
  employeur du contrat) ; « Apprenant » / « Alternant » se lisent du dossier et du contrat.
- **Règlements** (menu Finance › **Règlements**, droit `finance.payments.manage`) : date, montant, mode (nouveau
  référentiel « Modes de règlement »), référence ; un règlement couvre plusieurs factures du même payeur et de la même
  société (**Répartir** : plus anciennes d'abord), reste non affecté réaffectable ; **Enregistrer un règlement** depuis
  une facture.
- **État de paiement** des factures : non réglée, partiellement réglée, **soldée**, en retard, trop-perçu ; dans la liste
  (colonne **Reste dû**, filtre Paiement), sur la facture, dans le bloc Facturation du dossier et l'export CSV.
- **Relances** (menu Finance › **À relancer**) : 1 à 3 niveaux (par défaut 7, 30 et 60 jours après l'échéance), modèles
  d'e-mail `invoice_reminder_1` à `3`, PDF archivé joint, envoi groupé ou facture par facture, **Suspendre les
  relances** ; relance automatique facultative chaque matin à 8 h 30 (`tms:finance:remind`, désactivée par défaut).
- **Particulier** : aucune facture au contractant particulier pendant le délai de rétractation de 14 jours suivant la
  signature du contrat ; première échéance d'un échéancier plafonnée à 30 %.

### Modifié

- Menu CRM : **Personnes** devient **Interlocuteurs**.

### Corrigé

- Le message de confirmation (« Facture validée »…) s'affiche à nouveau sur les pages Factures, À facturer et sur la
  page d'une facture.

## [0.9.0] - 2026-11-18

Factures : le TMS émet les factures et avoirs officiels depuis le dossier, au réel des heures faites, partagés entre le
contractant et les financeurs qui paient directement l'organisme. Règlements et relances viendront en 0.9.1, export
comptable et facture électronique en 0.9.2.

### Ajouté

- **Module Finance** : menu **Finance** (À facturer, Factures, Réglages de facturation) ; guide `docs/finance.md`.
- **Rythme de facturation par dossier** (bloc Facturation) : fin de formation, mensuel au réalisé (mois clôturés
  seulement) ou échéancier (financeurs facturés à la dernière échéance seulement) ; base au réalisé ou au prévu ;
  absences non justifiées non facturées ou facturées au contractant (réglage de l'organisme, modifiable par dossier).
- **Financement « Paie directement l'organisme »** (`fundings.pays_directly`) : le financeur accordé reçoit sa facture
  pour sa part, avec son numéro d'accord ; type de financeur **« Facturé hors du TMS »** (CPF…) : part retirée de la
  facture du contractant, mention « Part réglée par … », aucune facture TMS.
- **Calcul du dû en centimes entiers** (`BillingCalculator`, service pur) : prorata des heures réalisées, abandon et
  dédit (au seul contractant, ligne distincte hors champ de la TVA, jamais en force majeure), parts des financeurs
  plafonnées, déjà facturé par destinataire.
- **Page « À facturer »** : dû par dossier et par destinataire avec détail du calcul, « Bientôt à facturer »,
  « Brouillon en cours », « À régulariser » (avoir proposé, reste à régulariser) ; filtres société, DAS, responsable,
  mois ; **Préparer les brouillons**.
- **Brouillons** de factures et d'avoirs : lignes calculées et lignes libres, **Recalculer**, un seul brouillon ouvert
  par destinataire, dossier et type.
- **Validation** (droit `finance.invoices.validate`) : numéro `<préfixe>-<année>-<NNNNN>` continu par société, type et
  année de Paris, échéance (délai de 0 à 60 jours), destinataire figé, PDF archivé, nouveau contrôle du dû ; dossier
  « Facturé » quand tout est facturé.
- **Avoirs** : corrigent toujours une facture, plafonnés à ce qui en reste, au taux de TVA de la facture corrigée,
  propositions itératives.
- **PDF** des factures et avoirs (Gotenberg) avec les mentions obligatoires : exonération de TVA, NDA, pénalités de
  retard et indemnité de 40 € pour un destinataire professionnel seulement.
- **Envoi par e-mail** (modèle « Facture », PDF archivé en pièce jointe, historique, **Renvoyer**), **export CSV** de la
  liste, bouton **Vérifier l'intégrité** et commande `tms:finance:verify`.
- **Sociétés** : préfixes de factures (`F`) et d'avoirs (`AV`), délai de paiement, pied de facture.
- **Droits** `finance.invoices.view`, `.manage`, `.validate`, à périmètre ; défauts accordés par `tms:permissions:sync`.
- **Tables** `billing_plans`, `finance_settings`, `invoices`, `invoice_lines`, `invoice_sequences`, `invoice_journal`,
  `invoice_sendings` ; colonnes `fundings.pays_directly` et `companies.invoice_prefix` / `credit_note_prefix` /
  `payment_terms_days` / `invoice_footer`.
- **Surface publique de Sessions** pour Finance : `Billing`, `DossierBlocks`, `BillingGuards`, `DossierStates`.

### Modifié

- Rythme, base, échéancier et « Paie directement » se verrouillent à la première facture validée du dossier ; un
  dossier qui porte des factures validées ne va plus à la corbeille.
- L'anonymisation d'une personne supprime ses brouillons de factures et conserve les pièces validées (10 ans).
- La page du dossier affiche des blocs déclarés par d'autres modules (`DossierBlocks`).

### Sécurité

- **Factures inaltérables** : déclencheurs PostgreSQL refusant toute modification d'une facture validée (hors passage à
  « envoyée » et suivi de l'envoi), de ses lignes et toute suppression ; journal des pièces en ajout seul.
- **Journal chaîné** : chaque pièce porte l'empreinte SHA-256 de son contenu et celle de la précédente, avec l'empreinte
  de son PDF archivé ; contrôle par `tms:finance:verify` (code de sortie 1 en cas de rupture).
- Numérotation sous verrou, sans trou ni doublon ; PDF archivé servi tel quel, jamais re-généré ; envoi refusé si
  l'archive a été altérée.
- Aucun texte du serveur de messagerie dans les erreurs d'envoi ; adresses absentes du journal d'audit.

## [0.8.2] - 2026-11-17

Sauvegardes : suivi dans l'application, sauvegarde à la demande, et export / import en un fichier chiffré pour
déménager vers un autre serveur sans perte.

### Ajouté

- **Page Administration › Sauvegardes** (droit `settings.manage`, absente en mode multi-organismes) : dernière
  sauvegarde, copie hors site, sauvegardes disponibles ; **pastille rouge** sur « Sauvegardes » dans le menu de
  l'administrateur si la dernière sauvegarde a échoué, date de plus de 36 heures ou est inconnue.
- **Sauvegarder maintenant** : demande déposée par l'application, exécutée aussitôt sur le serveur par
  `tms-backup-request.path` (`ops/backup.sh --tag manuel`) ; demande inscrite au journal d'audit, remise en attente si
  une autre opération de maintenance empêche la sauvegarde de démarrer, signalée sur la page au bout de 10 minutes sans
  prise en charge ; la page se met à jour d'elle-même tant qu'une sauvegarde est demandée ou en cours.
- **Fichier d'état** `ops/backup-status.json` (et `backup-running.json`, `backup-request.json`) dans le volume
  `storage`, hors de `storage/app` : écrit par `ops/backup.sh` à chaque fin, réussie ou non.
- **Export / import pour déménager** : `ops/export.sh` (un seul fichier chiffré par mot de passe d'export, empreinte
  SHA-256), `ops/import.sh <fichier>` et `install.sh --import <fichier>` (base, fichiers, `APP_KEY`, connecteurs et 2FA
  repris ; sauvegarde de sécurité `pre-import` ; récapitulatif de contrôle ; refus d'un export plus récent que la
  version installée).
- **Test de déménagement** (bats, piles jetables) : mêmes nombres de lignes par table, mêmes fichiers, secret de
  connecteur et 2FA valides, refus sans modification (mauvais mot de passe, fichier tronqué, version trop récente).
- **Copie hors site en SFTP** : `RESTIC_REMOTE_SSH_KEY` (clé SSH dédiée) et `RESTIC_REMOTE_SSH_KNOWN_HOSTS`
  (empreintes du NAS), obligatoires pour une adresse `sftp:` ; montés en lecture seule pour restic, empreinte vérifiée
  strictement (`StrictHostKeyChecking=yes`), clé jamais affichée.
- **`ops/export.sh --stop`** : arrête l'application de l'ancien serveur avant la sauvegarde de l'export (rien de saisi
  après l'export ne peut manquer, aucune tâche ne tourne en double), désactive ses sauvegardes automatiques après un
  export réussi et affiche la commande pour le remettre en service ; redémarre l'application si l'export échoue.
- **Guide** : copie hors site (NAS en SFTP, stockage compatible S3), vérification sur la page et procédure de
  déménagement (`docs/install.md`, `docs/admin.md` § 17).

### Modifié

- `ops/restore.sh` accepte un dépôt autre que le dépôt local (`TMS_RESTORE_REPOSITORY`, `TMS_RESTORE_PASSWORD`, par
  l'environnement uniquement) ; `ops/update.sh` et l'installateur créent `storage/ops` et activent la sauvegarde à la
  demande.

### Sécurité

- Aucune donnée téléchargeable depuis le navigateur : un compte administrateur volé ne peut pas emporter la base.
- Le conteneur `app` n'obtient ni accès Docker ni secret restic ; mots de passe d'export et d'import transmis par
  l'environnement ou saisis, jamais en argument de commande ni dans un journal.

## [0.8.1] - 2026-11-17

Écrans de la formation : la page d'une session se lit en étapes avec une Synthèse d'avancement, les sessions se suivent
en colonnes par état, la fiche d'une formation montre ses sessions, et les séances partent dans l'agenda Outlook du
formateur.

### Ajouté

- **Page de la session en étapes** (Synthèse, Configuration, Planning, Stagiaires, Suivi), l'étape figurant dans
  l'adresse (`?etape=`) ; les anciennes adresses `?tab=` sont comprises.
- **Synthèse** : cartes d'avancement (heures planifiées, formateurs, salles, conflits, inscriptions, financements,
  stages, présences, clôture des mois), chacune avec un état en texte et en icône et un lien vers la section à traiter,
  selon le périmètre de l'utilisateur (`Summary\SessionChecklist`).
- **Tâches et notes d'une session** (tables `session_tasks` et `session_notes`) : tâches avec échéance et responsable,
  notes de 5 000 caractères, journalisées sans leur texte.
- **Sessions en colonnes** : vue kanban par état (planifiée, confirmée, en cours, terminée, annulée à la demande),
  bascule Liste / Colonnes mémorisée, glisser-déposer ou menu au clavier entre planifiée et confirmée
  (`POST sessions/{session}/status`), heures et points à régler sur chaque carte.
- **Séances dans Outlook** : les séances planifiées sont créées, déplacées et retirées dans l'agenda Outlook du
  formateur connecté, sans stagiaire, note ni prix (`Connectors\Calendar\OutlookSources`, `PushSourceToOutlook`).
- **Fiche formation** (`catalogue/{formation}`) : informations, plaquettes et bloc Sessions (indicateurs, liste,
  **Créer une session** avec la formation préremplie), par le registre `Catalogue\TrainingBlocks`.

### Modifié

- `calendar_link_events` : `activity_id` devient `source_id` et reçoit une colonne `source` (`crm.activity` pour les
  actions du CRM, `sessions.seance` pour les séances) ; migration réversible.
- Dans la liste du catalogue, l'intitulé d'une formation mène à sa page ; **Modifier** reste une action.

## [0.8.0] - 2026-11-17

Planning des séances, formateurs, présences et heures réalisées : une session se découpe en modules, se planifie en
séances (assistant, stages, jours fériés, conflits), se suit par les présences et les heures du mois, et se signe sur
une feuille d'émargement imprimable.

### Ajouté

- **Modules de session** : une session est la somme de ses modules (intitulé, heures prévues en minutes entières, mode
  de planification en **séances** ou en **intervalle** de dates) ; **Reprendre les modules de la formation** copie ceux
  du catalogue (aperçu, puis remplacement refusé dès qu'un module a une séance, une présence ou des heures) ; les
  heures prévues de la session deviennent la somme des modules ; les sessions existantes reçoivent un module
  « intervalle » unique (migration).
- **Salles et fermetures** (Administration › Salles et fermetures, droit `sessions.rooms.manage`) : salles (capacité,
  adresse, actif) et périodes de fermeture exclues de la planification.
- **Formateurs** (menu Formation › Formateurs, droit `sessions.trainers.manage`) : issus des **utilisateurs du TMS** ou
  sans compte, statut, indisponibilités, compte lié (lien automatique à l'invitation si une seule fiche a l'e-mail),
  bloc « Formateur » sur la fiche Personne ; **liés à des DAS** (les formateurs du DAS de la session sont proposés en
  premier).
- **Rôle Formateur** (septième rôle système) et périmètre **« Ses séances »** (`AccessScope::Trainer`, proposé
  seulement pour « Consulter les séances » et « Saisir les présences ») : le formateur ne voit que ses séances, par
  **Mon planning** ; jamais besoins d'adaptation, notes, financements ni prix ; aucun droit CRM, devis, catalogue ni
  export. Nouveaux droits : `sessions.seances.view|manage`, `sessions.attendance.manage|close`,
  `sessions.trainers.manage`, `sessions.rooms.manage` (accordés une fois par `tms:permissions:sync`).
- **Séances** (table `seances`, heures de Paris, durée = fin − début − pause) avec salle, formateur, lieu libre, note ;
  **assistant « Générer les séances »** (aperçu, sans doublon ni modification des séances existantes, jours ouvrés,
  fermetures) ; **périodes de stage** par session avec dates et entreprise d'accueil propres à chaque stagiaire ;
  **jours fériés nationaux** (les 11, lundi de Pentecôte compris, calcul local) ; **alertes de conflits** (formateur,
  salle, stagiaire, indisponibilité, stage, fermeture) qui avertissent sans jamais bloquer ; calendrier de la session
  (mois et semaine).
- **Modification en masse des séances** : cases à cocher dans la liste ; **Modifier la sélection** (formateur, salle
  ou lieu, horaires), **Annuler la sélection** (motif commun) et **Supprimer la sélection** (séances planifiées par
  erreur, sans présences), tout ou rien.
- **Fin estimée dans l'assistant** : on choisit la date de début, et la fin se calcule d'après les heures prévues du
  module (heures déjà planifiées déduites, fériés, fermetures et stages sautés) ; ou on garde une date de fin choisie.
- **Présences** par séance (présent, partiel, absent, absence justifiée, « Tous présents »), **heures du mois** des
  modules en intervalle, **clôture mensuelle** d'une session (réouverture avec motif obligatoire, journalisée) et
  **heures réalisées** en minutes entières, base de la facturation au réalisé ; séance modifiée ou annulée après
  présences : « à revoir », recalcul atomique ; une séance avec présences ne se supprime pas.
- **Plannings** : **Planning des séances** (général, mois et semaine, filtres formateur / salle / session / DAS),
  **Mon planning** du formateur (saisie directe des présences), planning du stagiaire sur sa fiche (« Formations
  suivies »), et séances publiées dans le **flux iCal** du formateur et du responsable de session (fuseau
  `Europe/Paris` ; sans le CRM, « Mon agenda » reste ouvert au formateur). Outlook : en 0.8.1.
- **Feuille d'émargement** : PDF par séance ou par journée (organisme, session, module, date, créneaux, formateur, une
  ligne par stagiaire attendu avec case matin / après-midi, case formateur) et **dépôt du scan signé** (PDF, PNG ou
  JPEG, 10 Mo, type vérifié sur le contenu) rattaché à la séance ou à la journée, téléchargeable selon le périmètre de
  la séance, supprimable par les gestionnaires. Nouvelle zone de stockage privée `attendance_sheets`.
- **RGPD** : l'anonymisation d'un stagiaire garde ses présences et ses heures (preuve, facturation) et efface leurs
  motifs ; les scans sont gardés, sauf sur une session individuelle ; l'export RGPD de la personne contient ses
  présences et ses heures du mois.

### Mise à jour

- Un organisme qui a déjà un rôle **personnalisé** nommé « Formateur » verra deux rôles de ce libellé : renommez le rôle personnalisé.

### Modifié

- **Mois clôturé** : changer la date d'entrée d'un stagiaire, ou enregistrer son abandon, est refusé (409) quand cela
  touche un mois clôturé de la session ; les heures réalisées exposent aussi `enrolment_planned_minutes`. Supprimer un
  scan d'un mois clôturé, ou en déposer un sur une séance annulée, est refusé. Les scans portent un nom neutre
  (`emargement-<date>.<ext>`), jamais le nom envoyé.
- Les heures prévues d'un stagiaire restent plafonnées par celles de la session (somme des modules) ; un module qui
  ferait passer la session sous une inscription existante avertit sans rien modifier.
- Les alertes et le registre de calendrier du module Connecteurs acceptent désormais plusieurs sources (le CRM et les
  séances) ; le flux iCal est ouvert à tout utilisateur dont une source publie des évènements.

## [0.7.1] - 2026-11-16

L'import devine mieux les colonnes, se prépare avec un modèle Excel et s'abandonne avant exécution ; une action se
confie à un collègue, prévenu par e-mail.

### Ajouté

- **Correspondance des colonnes plus intelligente** (import, écran « Associer les colonnes ») : par ordre de priorité,
  le **choix précédent** de l'organisme pour le même en-tête (table `import_header_choices`, en-têtes seulement,
  jamais de valeur de cellule), l'**en-tête exact**, un **en-tête approchant** (abréviations « CP », « Tél », « RS »…,
  mots vides ignorés) puis le **contenu** (50 premières cellules remplies, au moins 80 % reconnues : e-mail, mobile,
  téléphone, code postal, SIRET / SIREN avec clé de Luhn, date, site web, civilité). Chaque colonne proposée affiche
  sa raison (« choix précédent », « d'après l'en-tête », « d'après le contenu ») ; une colonne ambiguë reste sur
  « Ignorer ».
- **Modèles Excel d'import** : lien « Télécharger le modèle Excel » pour le type choisi ; feuille « Données » aux
  en-têtes exacts des champs, avec une ligne d'exemple fictive (ignorée si elle est réimportée telle quelle), feuille
  « Listes » avec les valeurs actives des référentiels de l'organisme.
- **Abandonner un import** déposé, en simulation ou simulé (avec confirmation) : le lot, ses lignes et son fichier
  sont supprimés définitivement, l'import disparaît de la liste ; refusé pendant et après l'exécution (409) ; réservé
  à l'auteur ou à qui voit tous les imports ; journalisé sans contenu.
- **Confier une action** : champ « Attribuer à » dès la création d'une action, bouton « Confier à… » (À faire,
  historique des fiches, actions d'une opportunité) avec un message facultatif (500 caractères). Droit : celui de
  modifier l'action (`crm.activities.update` et son périmètre). Le nouveau responsable reçoit un e-mail (nouveau
  modèle paramétrable « Action confiée », `activity_assigned` : type, objet, échéance, motif, message, lien ; jamais le
  compte rendu ni la suite à donner), sauf s'il confie l'action à lui-même ; il voit toujours l'action (À faire,
  compteur, planning) et peut la réaliser, même sur une fiche hors de son périmètre (dont le nom s'affiche alors sans
  lien). L'historique de la fiche indique « Action confiée à X par Y » ; Outlook suit le changement de responsable.

### Modifié

- **Périmètre « Ses DAS »** des actions : inclut désormais les actions dont l'utilisateur est responsable.
- **Système source** d'un import : exigé seulement quand une colonne « Identifiant source » associée contient une
  valeur.
- Le lien de l'e-mail « Action confiée » (`/crm/todo?action=…`) ouvre directement l'action dans « À faire ».

## [0.7.0] - 2026-11-16

La fiche formation devient la **formation type** (complète au sens de Qualiopi), se duplique, et se remplit avec une
intelligence artificielle qui propose sans jamais enregistrer.

### Ajouté

- **Fiche formation complète** : description courte, objectifs pédagogiques (20 au plus, ordonnés), public et
  prérequis, **modules** (30 au plus : intitulé, durée, modalité du référentiel « Modalités de formation », contenu,
  ordonnés) avec le total des modules et un avertissement s'il diffère de la durée de la formation, méthodes et moyens
  pédagogiques, modalités d'évaluation, sanction, accessibilité, modalités et délais d'accès, indicateurs de résultats.
- **Dupliquer une formation** : copie indépendante et désactivée (fiche, modules, DAS, tarifs, financements), sans
  code ni plaquette, journalisée avec la formation d'origine.
- **Connecteur « Intelligence artificielle »** (Administration › Connecteurs, organisme entier) : Anthropic ou serveur
  compatible OpenAI (OpenAI, Mistral, IA locale Ollama / vLLM…) ; clés chiffrées ; « Serveur sur le réseau local »
  limité à l'hôte et au port enregistrés (jamais le TMS lui-même ni une adresse lien-local, aucune redirection
  suivie) ; délai de 120 s ; bouton « Tester la connexion » ; messages d'erreur fixes en français (un modèle refusé par le
  serveur est nommé : vérifier son nom, majuscules comprises) ; journal sans
  contenu.
- **Assistant IA de la fiche formation** (Nouvelle formation et Modifier) : « Depuis un PDF » (programme de 10 Mo au
  plus, texte lu sur le serveur et coupé à 60 000 caractères, fichier non conservé) ou « Depuis une demande »
  (2 000 caractères) ; proposition validée côté serveur (types, longueurs, 20 objectifs, 30 modules, durées), DAS et
  modalités ramenés aux valeurs de l'organisme ; écran de proposition champ par champ à côté de la valeur actuelle,
  case « Garder la proposition » décochée pour les champs déjà remplis ; « Appliquer » remplit le formulaire,
  l'enregistrement reste le bouton habituel. 20 demandes par heure et par utilisateur.

### Modifié

- **Image applicative** : ajout de `poppler-utils` (`pdftotext`) pour lire le texte des programmes PDF.

## [0.6.2] - 2026-11-16

### Ajouté

- Motif et suite à donner sur les actions.

## [0.6.1] - 2026-11-16

### Corrigé

- Une action se modifie depuis À faire, le planning et les fiches : **Modifier** ouvre la fenêtre de l'action
  (type, objet, échéance avec l'heure, durée, lieu, responsable ; date, résultat et compte rendu d'une action faite),
  dans le périmètre du droit « Modifier » des actions.

## [0.6.0] - 2026-11-16

Dossiers de formation, sessions, inscriptions et financements (lot 2a) : le devis signé devient un dossier.

### Ajouté

- **Sessions** (menu Formation › Sessions) : sessions **intra** (une entreprise), **inter** (plusieurs entreprises ou
  particuliers, nombre de places) et **individuelles** (un stagiaire), modalité (présentiel, distanciel, FOAD, mixte),
  dates, lieu, heures prévues, responsable, numéro `S-2026-0001`, annulation avec motif ; liste, filtres et
  **calendrier** mensuel ; « En cours » et « Terminée » d'après les dates ; **intitulé** facultatif (« Commis de
  cuisine – entrée du 30 novembre 2026 ») affiché partout où la session apparaît et cherché dans la liste.
- **Dossiers de formation** (menu Formation › Dossiers) : contractant (entreprise ou particulier), contact, société
  émettrice, DAS, lignes de formation (prix par stagiaire ou de groupe) et de frais, numéro `D-2026-0001`, étapes
  (convention envoyée, signée, convocations envoyées, en cours, réalisé) et annulation avec motif ; liste avec
  **reste à financer**, filtres, export CSV (« Exporter (.csv) ») ; **historique** du dossier (étapes, inscriptions, financements).
- **Inscriptions** des stagiaires : recherche dans toutes les personnes de l'organisme (sans doublon) ou création sur
  place ; **inscription groupée** (« Inscrire des stagiaires », depuis la session ou le dossier : plusieurs personnes
  d'un coup, date d'entrée commune modifiable par stagiaire, vagues suivantes, tout ou rien avec les erreurs par
  stagiaire) ; **liste d'attente** d'une session inter complète (promotion à la main) ; confirmation, **abandon** (date
  de sortie, motif, force majeure), désinscription ; **heures prévues par stagiaire** (celles de la session par
  défaut, jamais au-delà, journalisées) ; part de prix par stagiaire répartie au centime ; besoins d'adaptation
  (donnée personnelle).
- **Financements** par financeur (entreprise ou personne, type, montant, état, n° de prise en charge, date d'accord,
  ligne ou inscription visée) avec l'alerte « Reste à financer » / « Financements supérieurs au prix ».
- **Créer le dossier** depuis un devis accepté : assistant en trois écrans (récapitulatif, sessions, stagiaires), un
  seul dossier par devis, financement initial du prix total.
- **Règle d'abandon** de l'organisme (prorata, ou prorata et dédit de X %), remplaçable par dossier.
- **Fiches** : blocs « Formations suivies » (personne) et « Dossiers » (entreprise) ; dossiers et inscriptions dans
  l'historique des fiches, selon les droits.
- **Accueil** : carte « Sessions qui démarrent dans les 7 jours ».
- **Droits** : domaines « Dossiers » et « Sessions et inscriptions » (consulter, créer et modifier, supprimer), à
  périmètre ; accordés une fois aux rôles existants par la mise à jour.
- **Référentiels** : types de financeur, motifs d'abandon (force majeure), motifs d'annulation, catégories de stagiaires
  (BPF), niveaux de diplôme, modalités de formation ; niveau de diplôme sur la fiche d'une personne.
- Guide utilisateur `docs/sessions.md`.

### Modifié

- **RGPD** : l'export des données d'une personne contient ses inscriptions et ses dossiers, et exige aussi les droits
  « Consulter les dossiers » et « Consulter les sessions » sur « Tout l'organisme » ; l'anonymisation efface les besoins
  d'adaptation et notes de ses inscriptions et les notes des financements et dossiers qui la concernent.
- **Fusion** : sessions, dossiers, inscriptions et financements suivent la fiche conservée ; deux personnes inscrites
  sur la même session ne se fusionnent pas.
- **Annulation d'un import** : une fiche nommée par une session, un dossier, une inscription ou un financement est
  conservée.

## [0.5.3] - 2026-11-16

Envoi des e-mails par Microsoft 365 et mobile des interlocuteurs.

### Ajouté

- **Connecteur Microsoft 365 (envoi des e-mails)** : devis, plaquettes et invitations partent par Microsoft Graph depuis une boîte Microsoft 365 (permission d'application `Mail.Send`, secret chiffré, jeton en cache), y compris les e-mails volumineux (brouillon et sessions d'envoi), avec e-mail de test et procédure d'installation dans `docs/connectors.md`.
- **Mobile d'un interlocuteur** : la fenêtre « Ajouter un interlocuteur » d'une nouvelle personne demande aussi son mobile (format français ou international, enregistré sur la personne) ; l'onglet Interlocuteurs affiche e-mail, téléphone professionnels et mobile en liens cliquables, le mobile seulement pour les personnes que vous voyez.

## [0.5.2] - 2026-11-15

Plaquettes (PDF) de l'organisme : bibliothèque, pièces jointes des devis, envoi depuis une fiche.

### Ajouté

- **Bibliothèque de plaquettes** (Catalogue › Plaquettes) : dépôt de PDF (10 Mo au plus, contenu vérifié), rattachement à des formations et/ou des DAS, versions successives conservées, corbeille ; plaquettes listées sur la page d'une formation.
- **Plaquettes jointes aux devis** : case « Joindre les plaquettes » à l'envoi (plaquettes des formations du devis, 20 Mo au plus avec le PDF) ; la relance et « Renvoyer » rejoignent les mêmes versions.
- **Envoyer une plaquette** depuis une fiche entreprise, une personne ou une opportunité, avec le modèle d'e-mail « Envoi d'une plaquette » ; envoi consigné dans l'historique (date, auteur, destinataire, état), versions envoyées téléchargeables, mise à jour du dernier contact de la fiche et du destinataire, effacé par l'anonymisation et repris dans l'export RGPD.

## [0.5.1] - 2026-11-15

Publication de la 0.5.0 (même contenu) : la vérification automatique de la 0.5.0 avait échoué sur un test de la
file de traitement, sans défaut de l'application.

### Corrigé

- Test du traitement en arrière-plan : il ne dépend plus de la mémoire occupée par la suite de tests.

## [0.5.0] - 2026-11-15

Droits par domaine et par périmètre, rôles personnalisés, chiffre d'affaires par DAS.

### Ajouté

- **Droits par domaine** : Consulter, Créer et modifier, Supprimer pour les entreprises et personnes, les opportunités,
  les devis et les actions ; nouveaux droits « Voir les actions de l'équipe », « Consulter le chiffre d'affaires »,
  « Gérer les objectifs de chiffre d'affaires » et « Supprimer des formations » ; menus et pages suivent ces droits.
- **Périmètres** « Ses fiches », « Ses DAS », « Tout l'organisme » réglables par droit et par rôle.
- **Rôles personnalisés** (Administration › Rôles et droits › Nouveau rôle) : création, renommage, suppression (refusée
  tant qu'un utilisateur ou une invitation en cours porte le rôle), double authentification réglable par rôle
  (toujours obligatoire pour l'administrateur et la direction).
- **Chiffre d'affaires par DAS** (Commercial › Chiffre d'affaires) : devis acceptés et opportunités gagnées sans devis,
  par mois, trimestre ou année, avec détail, objectifs par DAS et carte « CA signé » sur l'accueil.

### Modifié

- Les droits `crm.view`, `crm.create`, `crm.update`, `crm.delete` sont remplacés par les droits par domaine. La
  migration convertit **automatiquement** les droits de chaque organisme : chaque utilisateur garde exactement ses
  accès, un droit retiré reste retiré, le Responsable DAS reste limité à ses DAS. Elle crée aussi de nouveaux index
  (verrou bref lors de la mise à jour).
- Le Responsable DAS n'est plus reconnu par son nom de rôle : la visibilité suit le périmètre « Ses DAS » du droit.
- **Import** : seules les fiches du périmètre « Créer et modifier » de l'utilisateur qui lance l'import sont complétées ;
  une ligne qui correspond à une fiche existante hors de ce périmètre est ignorée (« Fiche existante hors de votre
  périmètre »), sans doublon.
- Le pourcentage « Atteint » du total du chiffre d'affaires ne compte que les DAS qui ont un objectif.

## [0.4.2] - 2026-11-14

Ajustements après les premiers retours.

### Ajouté

- **Identité de l'organisme** : la barre latérale (et l'en-tête sur téléphone) affiche le **logo** et le **nom de la
  société par défaut** (Administration › Sociétés) à la place de l'icône et du nom génériques ; le titre de l'onglet du
  navigateur se termine par ce nom. Sans logo : icône générique ; sans société par défaut : nom de l'application.
  Le logo est servi aux seuls utilisateurs connectés, mis en cache par le navigateur ; les pages de connexion sont
  inchangées.
- **Formations d'intérêt** sur les fiches entreprise et personne : choix parmi les formations actives du catalogue,
  regroupées par DAS et filtrées par défaut sur les DAS de la fiche (« Afficher toutes les formations » pour élargir) ;
  une formation désactivée reste affichée, grisée. Même droit que la modification de la fiche, 50 formations au plus.
- Listes **Entreprises** et **Personnes** : filtre **Formation d'intérêt** et colonne d'export **Formations
  d'intérêt**.
- **Nouvelle opportunité** depuis une fiche : ses formations d'intérêt actives sont proposées dans les formations de
  l'opportunité (modifiables).
- Historique de la fiche : « Formations d'intérêt modifiées ».
- **Devis signé** : l'exemplaire signé renvoyé par le client (PDF, JPEG ou PNG, 10 Mo au maximum, type réel vérifié)
  se joint dans la fenêtre « Accepté » ou plus tard sur un devis accepté (**Joindre le devis signé**, **Remplacer**) ;
  ouverture depuis le devis, mention « Devis signé ajouté » dans l'historique. Supprimé par l'anonymisation du
  destinataire ; signalé dans l'export de ses données.

- **Rôles et droits** (Administration) : tableau des droits de chaque rôle, regroupés par thème avec une explication,
  case par case, droits différents du défaut surlignés, **Rétablir les droits par défaut** par rôle ; journalisé.
  Nouveau droit `roles.manage` (administrateur seulement). Le rôle administrateur, « Gérer les utilisateurs »,
  « Gérer les rôles et droits » et « Gérer les connecteurs » ne sont pas modifiables ; « Lancer les exports système »
  et « Gérer les paramètres » sont signalés comme droits de niveau administrateur.

- **Modèles d'e-mails** (Administration) : objet et texte de l'envoi et de la relance d'un devis, de l'invitation d'un
  utilisateur et du récapitulatif quotidien, avec variables à insérer, aperçu, e-mail de test et retour au modèle par
  défaut ; variables inconnues, caractères de contrôle dans l'objet et Markdown dans l'invitation neutralisés, aucun
  code interprété. Les e-mails de sécurité restent des modèles système.

### Modifié

- Une formation d'intérêt d'une fiche empêche sa suppression du catalogue (désactivation possible).
- Remplacer le logo d'une société ou le devis signé ne fait plus perdre l'ancien fichier si l'enregistrement échoue.
- Récapitulatif quotidien : « 0 action » au singulier.
- Devis signé : une image s'ouvre dans un bac à sable (`Content-Security-Policy: sandbox`, ajouté en second en-tête
  à la politique globale : il ne peut que la durcir) ; un PDF s'ouvre normalement (type vérifié à l'envoi). Objet
  proposé pour l'envoi d'un devis limité à 200 caractères.
- Workers : les droits sont relus à chaque tâche (plus de droits périmés pour un même organisme).
- Formations d'intérêt : une seule entrée de journal par modification.
- Fusion de fiches : les formations d'intérêt sont réunies (sans doublon). Anonymisation d'une personne : ses
  formations d'intérêt sont supprimées. Export RGPD : section « Formations d'intérêt ».

## [0.4.1] - 2026-11-14

Première publication installable du lot 1d (la 0.4.0 n'a pas pu être publiée).

### Corrigé

- Test d'intégration de la mise à jour adapté aux préfixes de devis uniques par société.

## [0.4.0] - 2026-11-14

Lot 1d : catalogue de formations et devis.

### Ajouté

- **Catalogue de formations** (menu Commercial › **Catalogue**) : intitulé, code, DAS, durées, public visé,
  prérequis, **tarifs entreprise et particulier**, modes de financement possibles ; filtres, tri, **export Excel** ;
  désactivation (la formation reste sur les opportunités et devis qui l'ont) ; suppression refusée pour une formation
  utilisée. Consultation pour tous, gestion par l'administrateur et la direction.
- **Import du catalogue** (type « Catalogue de formations ») : formations retrouvées par identifiant source puis par
  code, financements séparés par `,` ou `;`, simulation et annulation (une formation utilisée depuis est conservée).
- **Formations d'une opportunité** avec leur quantité, filtre et colonne d'export « Formations » ; **Calculer le
  montant proposé** (tarif × quantité selon le compte) et **Reporter dans le montant estimé**.
- **Sociétés** : logo, **préfixe de numérotation** propre à chaque société, durée de validité, conditions générales
  et pied de page des devis.
- **Devis** créés depuis une opportunité, préremplis avec ses formations : lignes avec unité, remise et TVA (20 %,
  10 %, 5,5 %, 2,1 %, 0 %, ou société exonérée avec la mention légale), totaux exacts au centime avec TVA par taux,
  numéro `<préfixe>-<année>-<numéro>` sans trou, par préfixe et par année (heure de Paris).
- **PDF du devis** : aperçu marqué « BROUILLON », PDF **figé et archivé** à l'envoi (il ne change plus même si la
  société ou le client changent).
- **Envoi par e-mail** avec le PDF joint (messagerie de l'organisme), suivi de l'envoi et **Renvoyer** en cas
  d'échec, **Relancer** ; l'opportunité avance d'elle-même à l'étape du devis envoyé (« Proposition » chez CAP
  FORMATION, réglable dans les référentiels).
- **Réponse du client** : « Accepté » propose de passer l'opportunité en **Gagné** avec le montant du devis, « Refusé »
  propose **Perdu** avec un motif ; **expiration** automatique chaque nuit (heure de Paris) ; **Nouvelle version**
  (l'ancien devis est marqué « Remplacé par »).
- Liste **Devis** filtrable avec **taux de réussite** du mois, du trimestre ou de l'année et **export Excel** ; onglet
  **Devis** des fiches et section **Devis** des opportunités ; devis dans l'historique ; tuile **Devis** du mois sur
  l'accueil.
- Menu **Commercial** : Pipeline, Opportunités, Devis, À faire, Planning, Compte rendu de RDV, Catalogue,
  Entreprises, Personnes, Imports, RGPD.
- Fusion, export des données d'une personne et anonymisation couvrent les devis (le PDF archivé d'une personne
  anonymisée est supprimé).
- Documentation : guide utilisateur (catalogue, devis), guide d'administration (réglages des devis, **régime de
  TVA à choisir à l'installation**, étape du devis envoyé, droits du catalogue), dictionnaire de données, installation
  derrière un proxy (Nginx Proxy Manager). Test de bout en bout du parcours devis.

### Sécurité et fiabilité

- Service **Gotenberg** (conversion des devis en PDF) ajouté à la pile, sans JavaScript ni accès réseau, non exposé ;
  documents autonomes (logo intégré), textes saisis toujours échappés.
- Logo des sociétés contrôlé (PNG ou JPEG réels, 1 Mo au plus), rangé dans le stockage privé de l'organisme.
- Échecs d'envoi d'e-mail enregistrés sans adresse ni texte du serveur ; aucune donnée personnelle des devis en clair
  dans le journal d'audit.
- Numérotation des devis sûre en cas d'envois simultanés (aucun doublon, aucun trou).
- Un brouillon ne part pas si le **régime de TVA de la société a changé** depuis son enregistrement (le brouillon
  et son formulaire le signalent) ni si sa **date de validité est dépassée** ; un devis dont le PDF archivé est
  introuvable ne se relance ni ne se renvoie (« Le PDF archivé est introuvable : contactez l'administrateur. »).
- Le taux de réussite ne compte pas les devis remplacés par une nouvelle version ; une nouvelle société reçoit
  d'emblée le premier préfixe de numérotation libre.

## [0.3.1] - 2026-11-14

Première publication installable (Proxmox / serveur) ; la 0.3.0 n'a pas pu être publiée.

### Corrigé

- Interface en français même sans `APP_LOCALE` dans la configuration.
- Pages trouvées sur les systèmes sensibles à la casse (serveurs Linux).
- Ordre des exécutions de connecteurs stable quand deux exécutions démarrent à la même seconde.
- Intégration continue : tests, vérification des types et audit des dépendances fiables sur GitHub.

## [0.3.0] - 2026-11-14

Lot 1c : pipeline commercial, actions et relances, planning, agenda.

### Ajouté

- **Opportunités** sur une entreprise ou un particulier : objet, DAS, étape, montant estimé et **montant pondéré**,
  clôture prévue, priorité, mode de financement, interlocuteurs, responsable. Liste filtrable avec totaux et
  **export Excel**.
- **Étapes du pipeline** paramétrables avec leur probabilité : la probabilité suit l'étape (une saisie manuelle est
  conservée au prochain changement d'étape, puis l'étape reprend la main), « Gagné » demande la date de gain, « Perdu » **exige un motif de perte**.
  Chaque changement est tracé dans l'historique de la fiche.
- **Pipeline (kanban)** : une colonne par étape avec nombre, montant et pondéré ; glisser-déposer à la souris ou au
  clavier ; affaires gagnées et perdues des 90 derniers jours ; liste par étape sur téléphone.
- **Actions** (appel, rendez-vous, e-mail, rappel…) et **saisie rapide « + Action »** depuis n'importe quel écran du
  CRM, préremplie avec la fiche ouverte : fait maintenant ou à faire, résultat, compte rendu, **prochaine relance**
  en un clic (demain, dans une semaine, dans un mois). Les actions faites mettent à jour le dernier contact.
- **« À faire »** : vos actions en retard, du jour et de la semaine (jours à l'heure de Paris), « Fait »,
  « Reporter », vue **Équipe** pour la direction ; compteur dans le menu.
- **Récapitulatif quotidien** par e-mail à 7 h 30, sur demande (profil).
- **Planning de la semaine** (rendez-vous et appels planifiés, jour par jour sur téléphone, planning d'un collègue
  pour la direction) ; les types d'action concernés se règlent dans les référentiels (« Planning commercial »).
- **Compte rendu de RDV** au téléphone en un seul formulaire : résultat, compte rendu, étape de l'opportunité et
  prochaine relance enregistrés ensemble.
- **Mon agenda** : lien d'abonnement **iCal** privé (Outlook, Google Agenda, Apple Calendrier) et, avec Microsoft
  365, **envoi direct des rendez-vous dans Outlook** (connecteur à déclarer dans Azure, voir `docs/connectors.md`).
  Outlook suit aussi la fiche et l'opportunité (corbeille, restauration, fusion) ; « Déconnecter Outlook » retire
  de l'agenda les rendez-vous envoyés, et une reconnexion ne crée pas de doublon.
- **Accueil** : « Mes relances » (en retard / aujourd'hui), **pipeline pondéré du mois**, **prochains
  rendez-vous**, dans le périmètre de chacun.
- Menu **Commercial** réorganisé : Pipeline, Opportunités, À faire, Planning, Compte rendu de RDV, Entreprises,
  Personnes, Imports, RGPD.
- Fusion, export RGPD et anonymisation couvrent les opportunités et les actions.
- Documentation : guide utilisateur (pipeline, relances, planning, compte rendu, agenda), guide d'administration,
  dictionnaire de données. Tests de bout en bout du parcours pipeline et du compte rendu sur téléphone.

### Modifié

- L'historique d'une fiche se pagine sans perte ni doublon, même pour des évènements à la même microseconde.
- Les fiches sont lisibles sur un téléphone de 375 px sans défilement horizontal (fil d'Ariane raccourci).
- L'export des personnes propose aussi le système source, l'identifiant source et la base légale.
- Les exports Excel écrivent montants, probabilités et dates comme de vrais nombres et de vraies dates (format
  français) : ils s'additionnent, se trient et se filtrent dans Excel.

### Sécurité et fiabilité

- **Imports** : surveillance des imports bloqués (reprise automatique une fois, puis échec signalé), une ligne
  refusée par la base passe en erreur sans arrêter l'import, contrôle du contenu réel des fichiers déposés, nom du
  fichier d'origine masqué au journal et remplacé au bout de 30 jours.
- **Connecteurs** : les connexions sortantes (Sirene, Microsoft, SMTP) sont attachées aux adresses vérifiées
  (protection contre la redirection DNS).
- **Pièces jointes** des fiches en corbeille depuis plus de 12 mois effacées du stockage (« Fichier supprimé »).
- Lien iCal : jeton aléatoire dont seule l'empreinte est stockée, limité en nombre d'appels ; jetons Microsoft
  chiffrés, jamais journalisés.
- Responsable DAS : opportunités, actions et chiffres de l'accueil limités à ses DAS.
- Test de volume : recherche sur 50 000 fiches en moins d'une seconde sous isolation des organismes.

## [0.2.0] - à publier

Lot 1b : fiches commerciales, import, export et RGPD.

### Ajouté

- **Entreprises** et **Personnes** : saisie rapide (un seul champ obligatoire), particuliers et interlocuteurs,
  rattachements avec fonction et rôle dans la décision, DAS, responsable, corbeille et restauration, interface
  utilisable sur téléphone.
- **Historique** de chaque fiche : notes, pièces jointes (20 Mo) et modifications, avec dernier contact.
- **Recherche** : recherche globale (Ctrl K) insensible aux accents, filtres de liste, filtres enregistrés
  (privés ou partagés), choix des colonnes.
- **Doublons et fusion** : avertissement à la saisie, fusion champ par champ avec conservation de l'historique
  et des rattachements ; jamais de comparaison entre organismes.
- **Complétion par SIRET** depuis l'annuaire officiel des entreprises (connecteur Sirene) ; contrôle de la clé
  du SIRET.
- **Import** CSV / Excel pas à pas (entreprises, personnes, interlocuteurs, notes) : détection de l'encodage
  et du séparateur, association des colonnes et des valeurs, simulation sans écriture, stratégie face aux
  doublons, rapport Excel, profils réutilisables, **annulation** qui préserve le travail des utilisateurs.
- **Export Excel** des listes filtrées, tracé au journal d'audit, protégé contre l'injection de formules.
- **RGPD** : base légale, consentements datés, opposition à la prospection, export des données d'une personne,
  durée de conservation paramétrable (3 ans par défaut), liste « À anonymiser », anonymisation irréversible
  automatique après 30 jours, e-mail de synthèse aux responsables RGPD.
- **Droits CRM** par rôle (huit permissions), visibilité limitée aux DAS suivis pour le Responsable DAS.
- **Gestion des utilisateurs** : changement de rôle, désactivation / réactivation, renvoi et révocation
  d'invitation, garde-fou « au moins un administrateur actif ».
- **Accueil** : raccourcis (nouvelle entreprise, nouveau particulier, recherche), compteurs et cinq dernières
  fiches consultées.
- Documentation : guide utilisateur `docs/crm.md`, dictionnaire de données et guide d'administration mis à jour.
- Tests de bout en bout du parcours de fiches (création, interlocuteur, note, doublon et fusion, recherche,
  export, affichage mobile).

### Modifié

- Le fuseau horaire de la session PostgreSQL suit celui de l'application (Europe/Paris).
- Les messages d'erreur affichés à l'utilisateur sont tous en français ; seuls les messages prévus pour lui
  sont montrés, les autres erreurs affichent un texte fixe.

### Sécurité

- Les valeurs des données personnelles n'apparaissent jamais en clair dans le journal d'audit.
- Fichiers des organismes rangés par organisme dans un stockage privé ; adresses appelées par les connecteurs
  filtrées (adresses internes refusées).

## [0.1.0] - à publier

Lot 1a : socle de l'application.

### Ajouté

- Socle Laravel 12 / Inertia / React : authentification, rôles et permissions, double authentification
  obligatoire pour l'administrateur et la direction, mots de passe Argon2id.
- Multi-organismes : isolation par `tenant_id` et sécurité au niveau des lignes PostgreSQL (rôle applicatif
  non propriétaire), mode « un organisme » ou plateforme partagée.
- Journal d'audit en ajout seul, référentiels paramétrables par organisme, interface en français.
- Socle des connecteurs externes (adaptateurs isolés, secrets chiffrés).
- Exploitation : image de production, `compose.prod.yaml` (Caddy, PostgreSQL, Redis, Horizon, Gotenberg),
  installateur en une ligne (Proxmox LXC et Debian), sauvegardes restic quotidiennes, restauration,
  mise à jour avec retour arrière automatique.
- Publication : image multi-architecture signée (cosign), archive de version, sommes de contrôle.

[Non publié]: https://github.com/sebvtl728/CRMTMS/compare/v0.12.0...HEAD
[0.12.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.11.0...v0.12.0
[0.11.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.10.0...v0.11.0
[0.10.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.9.2...v0.10.0
[0.9.2]: https://github.com/sebvtl728/CRMTMS/compare/v0.9.1...v0.9.2
[0.9.1]: https://github.com/sebvtl728/CRMTMS/compare/v0.9.0...v0.9.1
[0.8.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.7.1...v0.8.0
[0.7.1]: https://github.com/sebvtl728/CRMTMS/compare/v0.7.0...v0.7.1
[0.7.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.6.2...v0.7.0
[0.6.2]: https://github.com/sebvtl728/CRMTMS/compare/v0.6.1...v0.6.2
[0.6.1]: https://github.com/sebvtl728/CRMTMS/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.5.3...v0.6.0
[0.5.3]: https://github.com/sebvtl728/CRMTMS/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/sebvtl728/CRMTMS/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/sebvtl728/CRMTMS/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.4.2...v0.5.0
[0.4.1]: https://github.com/sebvtl728/CRMTMS/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.3.1...v0.4.0
[0.3.1]: https://github.com/sebvtl728/CRMTMS/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/sebvtl728/CRMTMS/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/sebvtl728/CRMTMS/releases/tag/v0.1.0
