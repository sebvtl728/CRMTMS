# Admissions : candidats, apprenants, alternants

Le module **Admissions** suit le recrutement des candidats, de leur identification à leur entrée en formation. Menu **Formation › Candidats** (au-dessus de Dossiers). Réglages : `admin.md` § 19 ; tables : `data-dictionary.md`.

## 1. Le parcours

Une **candidature** relie une personne du CRM à une formation visée. Elle avance par étapes :

1. **Identifié** - la candidature est ouverte ;
2. **Test envoyé** - le test de positionnement est parti (par **Envoyer le test**, ou hors d'Octopus-ERP) ;
3. **Test reçu** - le candidat l'a renvoyé ;
4. **Entretien** - quand le **test est demandé**, on ne passe à Entretien (ni à Admis) qu'une fois sa date de réception enregistrée (à la main, ou par la copie / les réponses du candidat) ;
5. **Admis** - ou **Non retenu** (motif obligatoire, référentiel « Motifs de non-admission ») ou **Désisté**.

**Test demandé ou non** : la case **Test de positionnement** de la fiche formation (Catalogue, bloc « Admission », cochée par défaut) le règle pour toutes ses candidatures ; sur la candidature, la case en tête de la carte « Test de positionnement » le change pour ce seul candidat (« Pas de test pour ce candidat »), d'un clic, enregistré tout de suite ; la remettre comme la formation reprend le réglage de la formation. Sans formation choisie, le test est demandé. Sans test : « Test envoyé » et « Test reçu » disparaissent de la barre d'étapes, la prochaine action après « Identifié » est « Planifier l'entretien », la carte Entretien s'affiche tout de suite et rien n'est envoyé au candidat. Avec un test demandé, la carte Entretien n'apparaît qu'une fois le test reçu. Un test déjà envoyé ou reçu reste affiché (dates, copies, étape) : rien n'est effacé. La mesure Qualiopi de l'indicateur 8 ne compte que les candidatures dont le test est demandé.

On peut sauter une étape (sans test : directement à l'entretien) et revenir en arrière tant que le dossier de formation n'existe pas. Saisir une date (envoi ou retour du test, entretien) **propose** de passer à l'étape correspondante, sans le faire tout seul.

Une fois admis, **Créer le dossier** fait du candidat un **stagiaire** de la formation continue (dossier de formation, inscription à la session visée) ou, avec un contrat d'alternance, un **alternant**. Ces deux mots ne sont pas des étapes : ils se lisent dans le dossier et le contrat.

## 2. Ouvrir une candidature

- **Depuis le CRM** : sur la fiche d'un interlocuteur, onglet **Candidatures**, bouton **Ouvrir une candidature** : l'interlocuteur devient candidat, sans ressaisie.
- **Depuis Candidats › Nouvelle candidature** : choisissez une personne du CRM ou créez-la (elle est créée comme **particulier** ; une personne semblable est signalée avant création).

Une personne peut avoir plusieurs candidatures (autre formation, autre année) : chacune garde son historique.

## 3. La fiche candidature

- **Identité** : lue dans le CRM (nom, naissance, coordonnées). **Modifier dans le CRM** n'apparaît que si vos droits sur le CRM le permettent. Un candidat **mineur** (à la date de début du contrat, sinon de la session visée, sinon aujourd'hui) affiche un avertissement : renseignez le **représentant légal**.
- **Orientation** : **parcours** (*À définir*, *Alternance* ou *Stagiaire* - formation continue sans contrat), **DAS** d'abord, puis la formation visée (la liste ne montre que les formations du DAS choisi ; changer de DAS retire une formation d'un autre DAS) et son **code RNCP** (repris de la fiche formation du catalogue, modifiable), puis la **session visée**, qui doit appartenir à la formation et au DAS de la candidature (enregistrez d'abord un changement de DAS ou de formation pour voir ses sessions), responsable, origine, **prescripteur** (France Travail, Mission locale, Cap emploi… : une entreprise du CRM) avec le **n° et la date de la prescription** (date jamais future ; le n° et la date exigent un prescripteur ; repris sur l'attestation d'entrée et dans les décomptes des marchés, voir `marches.md` § 12), identifiant France Travail, situation avant la formation et niveau de diplôme (enregistrés **sur la fiche du CRM** de la personne), dernier diplôme.
- **Test de positionnement** : les **tests de la bibliothèque** rattachés à la formation visée ou à son DAS (Catalogue › Plaquettes et tests, type « Test de positionnement »), téléchargeables ; **Générer le lien** (droit de modifier) : crée le **lien personnel** du candidat sans e-mail ; il s'affiche sur la carte avec **Copier**, à transmettre comme vous voulez (SMS, e-mail…), tant qu'il est valable. **Envoyer par e-mail** : tests à joindre (cochés), destinataire (adresse de la fiche, modifiable), objet et message du modèle « Envoi d'un test de positionnement », qui doit garder **{lien}** - le **lien personnel** du candidat, valable **14 jours** ; un nouvel envoi remplace le lien précédent. L'envoi remplit « Envoyé le » s'il est vide et passe « Identifié » à « Test envoyé ». Le candidat ouvre son lien **sans compte**, télécharge le test et **dépose sa copie une seule fois** (1 à 5 fichiers PDF, JPG ou PNG, 20 Mo chacun, vérifiés par leur contenu) : les fichiers arrivent dans la carte, « Reçu le » se remplit s'il est vide et l'étape passe à « Test reçu » si elle était avant (jamais en arrière). La personne qui a généré le lien ou envoyé le test en est **alertée** dans « À traiter » (cloche) : « Tests de positionnement reçus (que vous avez envoyés) », jusqu'au passage à l'étape « Entretien » (test en ligne compris). Un lien inconnu, expiré, remplacé, déjà utilisé, ou d'une candidature non retenue, désistée ou à la corbeille affiche « Lien invalide ou expiré ». La page du candidat ne montre que son prénom, la formation et les tests. L'historique des envois (état de l'e-mail et du lien) suit la liste des tests. Aussi : dates d'envoi et de retour, score ou niveau ; leur **Enregistrer** ne s'active qu'une fois « Reçu le » rempli et les réponses rédigées du test en ligne toutes corrigées, et fait passer la candidature à « Entretien » si elle était avant (refusé avec un message sinon) ; les copies déposées par le candidat s'affichent sous la carte (pas d'ajout de fichier à la main : pour un test papier fait sur place, saisissez la date de réception et le score).
- **Entretien** : date, personne qui l'a mené ; **compte rendu, RQTH et besoins d'adaptation** sont réservés au droit « Voir les données sensibles des candidats » (ils ne sont même pas envoyés à l'écran des autres). Avec ce droit, **Enregistrer** produit aussi le **PDF du compte rendu d'entretien** (candidat, formation, résultat du test, date, personne, compte rendu, RQTH, besoins d'adaptation), archivé sur la candidature (le dernier seulement, vérifié à chaque téléchargement) et ouvert par le lien « Compte rendu d'entretien (PDF du …) » de la carte ; il reste réservé à ce droit. Si le PDF ne peut pas être produit, l'entretien est tout de même enregistré : enregistrez à nouveau.
- **Alternance** (parcours *Alternance*, à partir de l'entretien ; carte masquée pour un stagiaire) : contrat d'apprentissage ou de professionnalisation, entreprise d'accueil, maître d'apprentissage ou tuteur, dates, OPCO, contrat signé (fichier). Le contrat ne se retire plus une fois le dossier créé. **Convention d'alternance (aperçu PDF)** (droit « Consulter les candidatures ») : la convention de formation – apprentissage ou – professionnalisation du contrat, avec les textes d'Administration › Modèles de documents, pour la société par défaut ; le prix et le numéro de dossier sont « à compléter ». Elle s'ouvre aussi dans un nouvel onglet après **Enregistrer le contrat** quand le candidat est (ou devient) admis. Jamais numérotée ni stockée : la vraie convention est émise à la création du dossier (`documents.md` § 2). Enregistrer le contrat à l'étape **Entretien** fait passer le candidat à **Admis** (mêmes contrôles que le changement d'étape : formation visée, test reçu, champs requis ; sinon le contrat est gardé et le message dit ce qui manque). Enregistrer un contrat met le parcours à *Alternance* ; il ne change plus tant que le contrat existe, et un contrat est refusé à un candidat au parcours *Stagiaire*.
- **Informations complémentaires** : les champs personnalisés de votre organisme (`admin.md` § 19), affichés dès l'ouverture de la candidature, quelle que soit l'étape. Un champ « requis pour l'admission » vide empêche de passer à **Admis**.
- **Historique** : ouverture et changements d'étape.

Le CERFA, le calcul NPEC et les échanges avec les OPCO ne sont pas gérés par Octopus-ERP.

## 3 bis. Tests en ligne

Menu **Formation › Tests en ligne** (droit « Gérer le catalogue ») : des tests de positionnement passés **à l'écran** par le candidat.

- **Nouveau test** (titre), ou **Créer depuis un PDF** : l'intelligence artificielle de l'organisme (Administration › Connecteurs) lit un test papier et prépare les sections et les questions en **brouillon**, **en tâche de fond** (jusqu'à 10 minutes avec une IA locale : la page affiche « Import en cours… » et se met à jour seule ; en cas d'échec, le motif s'affiche et le test reste saisissable à la main) - jamais les bonnes réponses, absentes du papier. Relisez, complétez, puis publiez.
- **Éditeur** : sections (titre, consigne), questions - réponse courte, réponse rédigée, choix unique, choix multiple, vrai / faux, nombre à compléter, oui / non -, texte d'appui (texte à corriger, article), **bonne réponse** et **points** ; DAS et formations concernés ; durée limite (5 à 240 minutes, ou libre). Une question à bonne réponse se corrige seule (choix multiple : tout ou rien ; nombre : à la tolérance près, 0,01 par défaut) ; une réponse rédigée ou une question sans bonne réponse mais avec des points se note à la main ; sans points, c'est une question de profil.
- **Publier** fige une **version** : un candidat répond toujours à la version qu'il a ouverte ; vos modifications suivantes restent en brouillon jusqu'à la publication suivante.
- **Versions publiées** (bas de l'éditeur) : numéro, date, auteur, questions, points, candidats l'ayant passée. **Consulter** ouvre une version en lecture seule (avec les bonnes réponses) ; **Rétablir** republie son contenu et sa durée **en nouvelle version** (n+1) et remplace le brouillon. L'historique n'est jamais réécrit : anciennes versions et tentatives des candidats restent liées (preuve Qualiopi). Même droit que la publication ; journal d'audit `online_test.version_restored` (version remplacée, nouvelle version, version rétablie). Rétablir la version déjà proposée est refusé.

Sur la candidature, la carte « Test de positionnement » propose les tests en ligne publiés de la formation ou du DAS : choisissez « En ligne : … » puis **Générer le lien** (ou **Envoyer par e-mail**). Le candidat :
- ouvre le lien **sur un ordinateur** (écran d'au moins 1024 px et souris) ; sur un téléphone ou une tablette, la page dit « Ouvrez ce lien sur un ordinateur » ;
- clique **Commencer** (le chronomètre démarre), répond partie par partie ; ses réponses sont **enregistrées au fur et à mesure** (il peut rouvrir le lien après une coupure) ; **Envoyer mes réponses** termine, la fin du temps envoie seule ;
- ne peut ni coller, ni copier le texte des questions, ni ouvrir le menu du clic droit ; chaque **sortie de la page** (autre onglet, autre fenêtre) et chaque collage refusé sont relevés. Rien n'empêche une IA sur un second appareil : ces mesures rendent la triche plus difficile et visible.

À l'envoi : « Reçu le » se remplit, l'étape passe à « Test reçu » (jamais en arrière), « Score ou niveau » affiche la note automatique (« 8 / 20 (réponses rédigées à corriger) »). La carte reste courte : test et version, note, date d'envoi, temps passé, sorties de la page et collages refusés. **Aperçu du PDF** ouvre la copie du candidat dans un nouvel onglet (réponses à côté des bonnes, points, temps, traces, note, toujours à jour de la dernière correction) ; le bouton **Télécharger** apparaît ensuite. **Corriger** (dès qu'il y a une réponse rédigée) ouvre toutes les réponses rédigées, par section : notez chaque réponse d'une question à points de 0 à son barème, puis **Enregistrer la correction** ; une question sans barème se lit seulement (« non notée ») ; la note provisoire compte tout de suite les notes données (« 12 / 20 (1 à noter) »), et la note finale (« 17 / 20 ») la remplace quand tout est noté. Une question rédigée laissée sans réponse vaut 0 d'office (elle ne fait pas partie des réponses à noter ; on peut toujours lui donner des points).

## 4. Créer le dossier de formation

Sur une candidature **admise**, **Créer le dossier** (droits : modifier la candidature **et** créer des dossiers dans son DAS) propose :

- le **contractant** : l'entreprise d'accueil du contrat, sinon l'entreprise de la session visée si elle est **intra** (seuls ses stagiaires y entrent), sinon la personne si c'est un particulier, sinon une entreprise à choisir. Vous pouvez toujours basculer entre **Une entreprise** et **Le candidat (particulier)** : le prix suit (tarif entreprise ou particulier) ;
- un refus de l'inscription (session intra d'une autre entreprise, session complète…) s'affiche sous **Session** ; toute autre erreur s'affiche dans la fenêtre ;
- une ligne de formation au **tarif** du catalogue (entreprise ou particulier), modifiable ;
- l'**inscription** à la session visée (facultative : sans session, le dossier est créé sans inscription) ;
- avec un OPCO renseigné, un **financement** par l'OPCO (type et montant à indiquer), payé directement à l'organisme.

Une candidature n'a qu'un dossier ; mis à la corbeille, il peut être recréé. La page du dossier affiche le bloc **Candidature**.

**Dossier à créer.** Tant qu'un candidat admis n'a pas de dossier (ou que son dossier est à la corbeille), sa page porte le badge orange **Dossier à créer** et la carte « Dossier de formation » passe en orange. La personne qui l'a admis n'a pas toujours le droit de créer les dossiers : sans ce droit, la page indique « Dossier à créer par une personne habilitée ». Ceux qui ont les deux droits ci-dessus dans le DAS de la candidature le voient dans « À traiter » (**Candidats admis : dossier à créer**), dans un bandeau orange en tête de la liste des **Dossiers**, suivi d'une ligne orange par candidat (nom, formation, lien **Créer le dossier** vers sa candidature), par un compteur orange sur **Dossiers** dans le menu, et par le filtre **Dossier › Admis, dossier à créer** de la liste des candidatures : le compteur et la liste comptent les mêmes candidatures. Aucun e-mail n'est envoyé.

### Suivi de formation

Une fois le candidat inscrit à une session par son dossier, la fiche candidature affiche le bloc **Suivi de formation** (sous les cartes) :

- **Planning** : les séances de sa session entre son entrée et sa sortie (date, horaires, module, formateur, salle, lieu ou distanciel), les **10 prochaines** séances d'abord (**Afficher toutes les séances à venir** pour la suite, **Réduire** pour revenir), **Afficher les séances passées** pour l'historique ; une séance annulée est barrée. Il faut **Consulter les sessions** sur la session (son périmètre) ; sans ce droit, le bloc n'apparaît pas.
- **Présences** : pour chaque séance passée, présent / partiel / absent / absence justifiée (ou « Non saisie »), et ses **heures réalisées** sur ses **heures prévues**. Il faut **Saisir les présences** sur un autre périmètre que « Ses séances » (ou **Clôturer les présences**) sur la session.
- **Émargement en ligne** (mêmes droits que les présences) : chaque demi-journée ouverte à la signature sur ses jours de séance, signée ou non, l'heure, le type (à l'heure, rattrapage sur place ou à distance, avec son état : à confirmer, confirmé, refusé) et la signature dessinée (cliquez pour l'agrandir).

**Actions** (gestionnaire des présences : **Saisir les présences** hors « Ses séances » sur la session ; jamais sur un mois clôturé, ni pour qui ne fait que clôturer) :

- **Noter la présence** (ou **Modifier**) sur une séance passée : présent, partiel (minutes de présence) ou absent ;
- **Confirmer** / **Refuser** (motif obligatoire) une signature en rattrapage à confirmer ;
- **Envoyer un lien de rattrapage** sur une demi-journée passée non signée : l'e-mail du stagiaire est prérempli et modifiable ; le lien vaut 7 jours, pour une seule signature (un nouvel envoi annule le précédent). La date du dernier lien envoyé s'affiche.

Ces actions passent par les mêmes contrôles que l'écran de la session ; le bloc se met à jour après chacune.

Seul ce stagiaire apparaît : jamais les autres inscrits de la session.

## 4 bis. Livret d'apprentissage

> Le livret d'apprentissage d'un alternant (pages entreprise et centre, liens, signatures, visas, grille, visites) se suit dans le **livret de suivi** de Sessions : menu Formation › **Livrets**, sous-onglets **Entreprise** et **Visites** (`sessions.md` § 13). Admissions garde le contrat, le tuteur du contrat, les dispenses de modules et les réglages du livret (Administration › Livret d'apprentissage : équipe, mot de la direction, annexes).

Dès qu'un contrat d'alternance est saisi, la carte **Alternance** propose **Suivi du livret** (le livret de l'apprenti dans Formation › Livrets, avec le droit « Suivre les livrets » sur ce livret) et, une fois le dossier créé, **Livret d'apprentissage (PDF)** (droit « Consulter les candidatures »). Sans dossier, la carte indique « Le livret s'ouvre à la création du dossier. ». Le PDF sort **déjà rempli** avec ce qu'Octopus-ERP sait :

1. **Couverture** : entreprise, apprenti, période du contrat, titre visé, mot de la direction.
2. **Partenaires** : apprenti, représentant légal (s'il est renseigné), employeur (activité = secteur de la fiche), maître d'apprentissage (= tuteur du contrat), OPCO, centre de formation (société par défaut) ; seules les lignes renseignées sont imprimées.
3. **Équipe** : les rôles d'Administration › Livret d'apprentissage et les formateurs des séances avec les modules qu'ils animent.
4. **Parcours individualisé** : modules de la formation avec leur durée et la case **Dispensé**, plus la durée en centre (séances prévues de la session du dossier).
5. **Planning** mois par mois du contrat (heures en centre), puis les périodes en entreprise.
6. **Annexes** de l'organisme (PDF déposés une fois : statut de l'apprenti, règlements…), insérées telles quelles.
7. **Pages de suivi mensuel** : une page « entreprise » chaque mois du contrat, plus une page « centre de formation » les mois où il y a des séances, avec ce qui a été saisi et l'état de chaque signature (« Signé en ligne le … par … », « Signé sur place le … par … », « Signé sur papier » ou « Non signée ») ; aucune ligne vierge à remplir à la main.
8. **Grilles d'évaluation** : la grille de compétences de la formation (Catalogue › la formation › Modifier, section « Compétences »), colonnes A / ECA / NA centre et entreprise.
9. **Suivis en entreprise** : les visites saisies, avec leurs signatures sur place.

Le PDF est une archive de ce qui a été fait en ligne : il est généré à chaque clic, jamais stocké, et suit donc les dernières données. Le même PDF s'obtient depuis le livret (sous-onglet Entreprise).

**Anciennes adresses** : les liens déjà envoyés aux apprentis et aux tuteurs (`livret/…`) continuent de marcher, avec le code demandé avant la mise à jour ; les anciennes pages Formation › Livrets d'apprentissage redirigent vers Formation › Livrets.

**Modules dispensés** : sous le bouton, cochez les modules dont l'apprenti est dispensé, puis **Enregistrer les dispenses** (droit « Modifier les candidatures »).

## 4 ter. Fiche Cerfa du contrat d'apprentissage

À côté du livret, **Fiche Cerfa (PDF)** (droit « Consulter les candidatures ») reprend les rubriques du Cerfa du contrat d'apprentissage, dans son ordre, pour les recopier sur le portail de l'OPCO :

- **employeur** : dénomination, SIRET, NAF, IDCC, adresse, contacts, OPCO ;
- **apprenti** : identité, date de naissance, adresse, contacts, situation, diplômes, RQTH (montrée seulement à qui voit les données sensibles), représentant légal ;
- **maître d'apprentissage** ;
- **contrat** : type et dates ;
- **formation et CFA** : société par défaut (SIRET, n° de déclaration d'activité, adresse), titre visé, **code RNCP**, heures en centre (sinon durée totale), dates de la session.

Ce qu'Octopus-ERP ne connaît pas (NIR, nationalité, effectif, salaire, durée hebdomadaire, UAI…) est marqué **« à compléter »**. La fiche est générée à chaque clic, jamais stockée.

## 4 quater. Infos collectives

**Candidats › Infos collectives** (droits des candidatures, même périmètre : « Ses DAS » = DAS de la réunion, « Ses fiches » = responsable ou créateur). Une info collective a un intitulé, un jour, une heure de début et de fin, un lieu, un **DAS**, les **formations présentées** (de ce DAS, 30 au plus), un **responsable** et une **origine** des candidatures. Le DAS se fige dès qu'une fiche est validée ; une formation cochée par une fiche ne se retire plus.

- **Lien public** : **Ouvrir le lien** affiche un QR code (la veille et le jour de l'info collective seulement, pour l'imprimer ou le préparer à l'avance ; nouveau lien à chaque ouverture, **Fermer le lien** l'arrête). La page `info-collective/<jeton>` demande l'identité, les coordonnées, la situation, le niveau, le dernier diplôme, l'identifiant France Travail, les formations qui intéressent et les informations complémentaires des candidatures (sauf fichiers et données sensibles), puis l'accord du participant. Tout lien invalide ou fermé : la même page « lien invalide ». 200 fiches au plus par réunion.
- **Inscrits** : à la création d'une candidature (**Nouvelle candidature**), après la formation visée, la liste facultative **Inscrire à une info collective** propose les infos collectives à venir ou en cours (non terminées, hors corbeille, dans votre périmètre) qui présentent cette formation. La page de l'info collective liste ses inscrits (nom, n° de candidature, formation) ; à partir du jour de la réunion, qui a le droit de modifier note **Présent** ou **Absent** (un second clic efface). La candidature affiche l'info collective (date, heure, lieu) et la présence. **Corriger** : sur la candidature, le champ **Info collective** (bloc Orientation) change de réunion ou passe à « Aucune » (la présence notée est effacée ; une réunion passée déjà choisie reste) ; sur l'info collective, **Retirer** enlève l'inscrit.
- **Statistiques** (`InfoMeetingStats`) : bandeau `stats` de la page (inscrits, présents, absents, non notés, taux = présents / notés arrondi, fiches remplies = liens personnels envoyés d'inscrits actuels, candidatures créées par les fiches validées hors lien personnel) ; `attendance` par réunion dans la liste (une requête groupée) ; filtre `info_coll` de la liste Candidats (`inscrit`, `present`, `absent`, `non_note`) et colonnes « Info collective » et « Présence info collective » de l'export.
- **Suite de l'info collective** (`InfoMeetingFollowUp`, à partir du jour de la réunion, droit de modification) : les présents sont groupés par étape de leur candidature (test à envoyer, en attente, à corriger, entretien, terminé) ; « Envoyer le test à tous » envoie à chaque présent encore « Identifié » les tests proposés pour sa formation avec le modèle `positioning_test` (`PositioningSendings::send`, mêmes règles qu'un envoi seul ; sans test ou sans adresse : nommé dans le message). Un présent sans parcours est nommé (« parcours à choisir ») et se règle dans la section (`registrations.pathway`, `CandidatureWriter`). Une candidature ouverte ou complétée depuis une fiche de la réunion, sans info collective, y est inscrite (présente si la fiche est envoyée le jour même, `EntryReview::register`). Les absents : « Réinscrire » (`InfoMeetingRegistrations::move`, une réunion à venir qui présente sa formation ; l'ancienne garde la ligne `moved_to_meeting_id`, donc son bilan) ou « Relancer » (modèle `info_meeting_reminder`, `{prochaines}` = 5 prochaines réunions de sa formation, job chiffré `SendInfoMeetingReminder`) ; « Relancer tous » saute les déjà relancés. Bilan : `tests_sent` et `interviews` (entretien ou admis) parmi les présents. « À traiter » `admissions.info_meeting_follow_up` : présents encore « Identifié » et absents ni réinscrits ni relancés, réunions des 60 derniers jours.
- **Faire remplir sa fiche** (`InfoMeetingInvitations`) : un lien personnel par (réunion, candidature), jeton de 40 caractères (sha256 en base, chiffré pour réafficher), valable 30 jours, fermé dès l'envoi de la fiche ou si la candidature quitte la réunion ; même page publique que le QR commun, pré-remplie (`InfoMeetingInvitations::prefill` : `Trainees::comparable` de la personne, puis diplôme, identifiant France Travail, formation présentée et champs personnalisés de la candidature ; références inactives et consentement jamais repris ; le QR commun ne pré-remplit rien) (`/info-collective/fiche/{token}`, mêmes limites de débit, même 404 pour tout lien invalide). Trois canaux : e-mail (modèle `info_meeting_invitation`, `{lien}` obligatoire, job chiffré `SendInfoMeetingInvitation`, 3 essais), convocations PDF (une page par inscrit dont la fiche n'est pas envoyée, QR personnel) et QR à l'écran. La fiche reçue porte `candidature_id` : à la validation, la personne est celle de la candidature (pas de choix parmi les semblables), puis complétée comme d'habitude ; les champs vides de la candidature sont remplis ; une fiche envoyée le jour de la réunion note « Présent ». Par le QR commun aussi, une candidature déjà ouverte pour la formation cochée est complétée (et non plus ignorée).
- **Ajouter une personne** : le responsable saisit la fiche (accord recueilli à l'oral) ; validée tout de suite si personne de semblable n'existe.
  - **Scanner un document** (dans la fenêtre) : un QR code s'affiche ; avec un téléphone, on le scanne puis on photographie une pièce d'identité (carte d'identité ancienne ou nouvelle, passeport, titre de séjour : côté bande de caractères « <<< », **au dos** de la nouvelle carte) ou tout document portant l'identité (attestation France Travail, CV, courrier…). La photo est lue par **le serveur Octopus** puis effacée aussitôt, jamais gardée. La bande d'une pièce d'identité donne civilité, prénom, nom et date de naissance sans aucun service externe (contrôlés par ses chiffres : ils priment). Si l'organisme a un **connecteur IA** (Administration › Connecteurs), le **texte** lu sur la page — jamais la photo — lui est envoyé pour trouver aussi le portable, l'e-mail, l'adresse et le n° France Travail ; une valeur de forme invalide est écartée. Sans connecteur IA, seule la bande est lue. La fenêtre de l'ordinateur se remplit en quelques secondes : vérifiez chaque champ avant d'enregistrer (la bande n'a ni accents ni tirets). Si la lecture échoue, le téléphone affiche un « Détail » (forme des lignes de bande lues, identité masquée). Le lien du QR code meurt au bout de 10 minutes, accepte 8 photos au plus, et rien n'est gardé côté serveur après la lecture ; le journal du connecteur IA ne garde ni le texte ni la réponse.
- **Vérifier** : choisir une personne semblable du CRM (différences affichées, « Remplacer » décoché par défaut ; les champs vides sont complétés ; sans droit de modifier la personne, seules les candidatures sont créées) ou en créer une (particulier, DAS de la réunion). Une candidature « Identifié » par formation cochée (origine et responsable de la réunion), sauf si une candidature en cours existe déjà pour cette formation ou si la formation a quitté le catalogue. **Écarter** retire une fiche (motif facultatif). **Valider toutes sans personne semblable** traite d'un coup les autres.
- **Données** : la saisie est chiffrée tant que la fiche est à vérifier et effacée à la validation ; une fiche à vérifier ou écartée est effacée **3 mois** après la réunion (`tms:admissions:purge`). Ni adresse IP ni navigateur ne sont gardés. « À traiter » compte les fiches à vérifier. Une info collective à la corbeille se restaure dans Administration › Corbeille.

## 5. Liste « Candidats »

Onglets **Candidats** (sans dossier en cours ; non retenus et désistés seulement avec le filtre d'étape), **Stagiaires** (dossier sans contrat), **Alternants** (dossier et contrat), **Tous** ; filtres étape, formation, DAS, responsable, **parcours** (dont *À définir*), type de contrat, **dossier** (*Admis, dossier à créer* : ceux dont vous pouvez créer le dossier) ; recherche par nom ou numéro. **Exporter (.csv)** (droit « Exporter ») : numéro, nom, prénom, étape, parcours, formation, code RNCP, DAS, responsable, contrat, employeur, dates, dossier - jamais de donnée sensible.

## 6. Données personnelles

Livret : le livret de suivi suit les règles de `sessions.md` § 13 (RGPD). Les lignes de l'ancien livret d'apprentissage, gardées en lecture seule jusqu'à une version suivante, sont effacées de la même façon avec l'apprenti (textes, observations, points de visite, dessins, adresses IP, e-mails des liens ; les évaluations restent) et avec un tuteur (nom, dessin, e-mails) ; l'export RGPD d'une candidature (`livret`) ne contient plus que ce qui n'a pas été repris dans le livret de suivi (lignes d'une candidature sans dossier, par exemple).

- Les données personnelles et sensibles ne figurent jamais en clair dans le journal d'audit.
- L'**export RGPD** d'une personne contient ses candidatures (données sensibles et champs personnalisés compris) : il est réservé à qui voit tout l'organisme, candidatures et données sensibles comprises.
- L'**anonymisation** d'une personne efface aussi les données personnelles, sensibles, personnalisées et les fichiers de ses candidatures (numéro, étape, formation et dates restent).
- **Conservation** : une candidature **non retenue** ou **désistée** est anonymisée automatiquement **2 ans** après sa dernière modification (commande `tms:admissions:purge`, chaque nuit à 3 h 50). La partie entreprise de son livret d'apprentissage repris dans le livret de suivi est effacée avec elle (travaux, observations, noms, dessins et adresses des signatures, dont ceux du représentant légal ; adresses des liens, liens fermés ; points et signatures des visites) ; les dates, visas et cotes restent, la partie centre reste avec le dossier. La fiche du CRM suit sa propre règle.

## Pastille « Candidats » du responsable de DAS

Un utilisateur dont le droit « Candidats » est sur **Ses DAS** (le responsable de DAS) voit dans le menu, à côté de
« Candidats », un **compteur rouge** : le nombre de candidatures encore à l'étape **Identifié** dans ses DAS. Une
candidature sort du compteur dès qu'elle quitte cette étape (test envoyé, entretien, non retenu…). Le compteur se met à
jour en une minute au plus ; les utilisateurs qui voient toutes les candidatures (ou seulement les leurs) n'en ont pas.

