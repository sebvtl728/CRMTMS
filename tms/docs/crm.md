# Guide utilisateur : fiches, pipeline, relances, catalogue, devis, import et RGPD

Ce guide s'adresse aux personnes qui utilisent Octopus-ERP au quotidien (commerciaux, chargés de relations, assistants, direction, responsables de DAS). Les écrans sont désignés par leur libellé à l'écran. Ce que vous voyez dépend de votre rôle : les boutons auxquels vous n'avez pas droit n'apparaissent pas (voir `admin.md` pour la liste des droits par rôle).

Le menu de gauche, section **Commercial**, donne accès, dans cet ordre, à **Pipeline**, **Opportunités**, **Devis**, **À faire** (avec le nombre d'actions en retard ou du jour), **Planning**, **Compte rendu de RDV**, **Entreprises**, **Interlocuteurs**, **Imports** et **Réglages du CRM**. **Catalogue** et **Candidats** (voir `admissions.md`) sont dans la section **Formation**, **RGPD** dans la section **Qualité**. Le mot « entreprise » désigne ici toute organisation cliente ou prospect : entreprise, association, collectivité.

## 1. L'écran d'accueil

**Accueil** rassemble vos raccourcis :

- **Nouvelle entreprise** et **Nouveau particulier** ouvrent directement le formulaire de saisie ;
- **Rechercher** (ou les touches **Ctrl K**) ouvre la recherche (voir plus bas) ;
- le nombre d'entreprises et de personnes que vous pouvez voir ;
- **Mes relances** : le nombre de vos actions **en retard** et à faire **aujourd'hui** (les mêmes que l'écran **À faire**) ; un clic ouvre **À faire** ;
- **Pipeline pondéré** du mois : la somme des montants pondérés de vos opportunités **en cours** (ni gagnées, ni perdues) dont la **clôture prévue** tombe dans le mois en cours ; un clic ouvre la liste **Opportunités** filtrée sur ce mois ;
- **Devis** du mois : le **taux de réussite** des devis envoyés dans le mois en cours (heure de Paris), avec le nombre d'envoyés et d'acceptés (« - » si aucun devis n'est parti) ; un clic ouvre la liste **Devis** ;
- **Actions** et **Rendez-vous pris** du mois (droit « Consulter les actions », dans son périmètre) : actions **créées** et **réalisées** (cochées « faite ») dans le mois, rendez-vous **fixés** dans le mois (types d'action « rendez-vous » du référentiel, quelle que soit la date du rendez-vous), comparés au mois précédent, avec les 12 derniers mois ; une action attribuée à plusieurs personnes compte pour son responsable seulement ;
- **Prochains rendez-vous** : vos 5 prochains rendez-vous à faire, avec le jour, l'heure et le lieu ; un clic ouvre la fiche ;
- **Sessions qui démarrent dans les 7 jours** (avec le droit « Consulter les sessions ») : les sessions de formation qui commencent d'aujourd'hui à dans 7 jours (jours de Paris), ni annulées ni à la corbeille, avec leurs dates, leur type et les places prises d'une session inter ; un clic ouvre la session (voir `sessions.md`) ;
- **Dernières fiches consultées** : les 5 dernières fiches que vous avez ouvertes, les plus récentes en premier. Cette liste est personnelle ; elle ne garde que le fait que vous avez ouvert la fiche, pas son contenu. Une fiche supprimée, fusionnée ou hors de votre périmètre n'y figure plus.

Tous ces chiffres respectent votre périmètre : un Responsable de DAS n'y compte que ses DAS.

## 2. Les fiches

### Entreprises

Écran **Entreprises**. Une fiche entreprise porte : raison sociale, SIRET, code NAF, **IDCC** (convention collective, 4 chiffres : « 843 » devient « 0843 » ; exporté et importable, colonne « IDCC » ou « convention collective » ; rempli par **Compléter depuis le SIRET** quand l'annuaire officiel le connaît, les autres conventions de l'établissement signalées ; sur la fiche d'un **OPCO**, **Conventions couvertes** liste les IDCC qu'il finance (**Reprendre les IDCC officiels de…** les remplit depuis la table SIRET-OPCO de France compétences) : à l'ajout d'un financement sur un dossier, l'OPCO de la convention du contractant est proposé d'office - d'abord la fiche dont les conventions couvertes contiennent l'IDCC, sinon l'OPCO de la table officielle, retrouvé par son nom parmi les fiches (sans fiche à ce nom, son nom est indiqué) ; le SIRET et l'IDCC de l'entreprise s'impriment sur sa convention de formation), forme juridique, secteur, type d'établissement, taille, origine, **statut commercial** (**Prospect**, **Client** ou **Inactif** ; affiché seulement pour une entreprise sans rôle ou ayant un rôle « client », Entreprise cliente par défaut - un OPCO ou un sous-traitant n'en a pas besoin), responsable, coordonnées, **rôle(s)** (plusieurs possibles : Entreprise cliente, OPCO, Financeur public, Sous-traitant, Co-traitant, Prescripteur - référentiel « Types d'organisation », paramétrable ; les OPCO et financeurs sont proposés dans les financements, les co-traitants dans la facturation ; filtre **Type** de la liste, colonne « Types » de l'export, réunis à la fusion), DAS concernés et un résumé libre.

- **Saisie rapide** : seule la **raison sociale** est obligatoire. Complétez le reste quand vous l'avez.
- **Compléter depuis le SIRET** : saisissez les 14 chiffres, puis ce bouton va chercher l'annuaire officiel des entreprises et remplit **uniquement les champs encore vides**. Rien n'est enregistré tant que vous n'avez pas cliqué sur **Enregistrer**. Si l'annuaire ne répond pas, saisissez les informations à la main.
- Un même SIRET ne peut pas servir à deux fiches : le formulaire vous propose d'ouvrir la fiche existante.
- Sur une fiche, les onglets sont **Informations**, **Interlocuteurs**, **Opportunités**, **Devis** et **Historique**.

### Interlocuteurs (personnes)

Écran **Interlocuteurs** (menu anciennement « Personnes » ; particuliers compris). L'onglet **Candidatures** de la fiche liste ses candidatures (badges « Apprenant », « Alternant ») et propose **Ouvrir une candidature** : l'interlocuteur devient candidat (voir `admissions.md`). Une personne peut être :

- un **particulier** (stagiaire à titre individuel, financement personnel…) : case « Particulier » cochée ;
- un **interlocuteur** : personne rattachée à une ou plusieurs entreprises, avec sa fonction et son **rôle dans la décision** ;
- les deux à la fois.

**Identité administrative** (renseignements de l'import Région) : sur **Modifier**, nom de naissance, nationalité, pays et commune de naissance (code INSEE), **n° de sécurité sociale**. Le n° n'est jamais réaffiché (« renseigné » / « à renseigner ») : on le saisit pour le changer (vide = inchangé), et seulement avec le droit « Voir les données sensibles des candidats ». Ces champs se remplissent aussi par la fiche Région et par la partie « Votre situation » de l'info collective.

Seul le **nom** est obligatoire. Pour rattacher quelqu'un à une entreprise, ouvrez la fiche de l'entreprise, onglet **Interlocuteurs**, puis **Ajouter un interlocuteur** : **Nouvelle personne** (nom, prénom, **mobile**, enregistré sur la personne ; pour une personne existante, le mobile se modifie sur sa fiche) ou **Personne existante** (recherche par nom, e-mail ou téléphone). La liste affiche e-mail, téléphone professionnels et mobile, cliquables (le mobile n'apparaît que pour les personnes que vous voyez). Vous pouvez désigner un **référent**. **Mettre fin au rattachement** (avec une date) conserve la trace dans **Anciens rattachements** ; **Supprimer le rattachement** l'efface.

### Formations d'intérêt

Sur l'onglet **Informations** d'une entreprise ou d'une personne, le bloc **Formations d'intérêt** liste les formations du catalogue qui l'intéressent, regroupées par DAS. **Modifier** (même droit que pour modifier la fiche) ouvre la liste des formations **actives** du catalogue, regroupées par DAS et filtrées par défaut sur les **DAS de la fiche** : cochez **Afficher toutes les formations** pour élargir, ou tapez quelques lettres dans **Rechercher une formation**. 50 formations au plus par fiche.

- Une formation **désactivée** dans le catalogue reste affichée (grisée, « inactive ») sur les fiches qui l'avaient ; elle ne peut plus être ajoutée ailleurs. Une formation d'intérêt d'une fiche ne peut pas être supprimée du catalogue (seulement désactivée).
- **Nouvelle opportunité** depuis la fiche : ses formations d'intérêt actives sont proposées dans les **Formations** de l'opportunité (quantité 1), à garder, retirer ou compléter avant d'enregistrer.
- La liste **Entreprises** a un filtre **Code APE (NAF)** pour cibler un secteur : un code complet (« 5610A ») ou son début pour toute une famille (« 56 » : restauration, « 56.10 » : restaurants) ; le point, les espaces et la casse ne comptent pas (« 56.10a » = « 5610A »), une saisie qui ne peut pas être un début de code est ignorée. Il se combine aux autres filtres, s'enregistre dans un filtre et s'applique à l'export.
- Les listes **Entreprises** et **Interlocuteurs** ont un filtre **Formation d'intérêt** (enregistrable dans un filtre) et une colonne d'export **Formations d'intérêt** (intitulés séparés par « ; »).
- Chaque changement apparaît dans l'**Historique** de la fiche : « Formations d'intérêt modifiées ».
- Une fiche dans la corbeille ne se modifie pas : restaurez-la d'abord.

### Historique, notes et pièces jointes

L'onglet **Historique** d'une fiche liste, du plus récent au plus ancien, les **notes**, les **pièces jointes**, les **actions** (appels, rendez-vous… voir plus bas), les **étapes de ses opportunités**, les **devis** (« Devis CF-2026-0001 créé / envoyé / relancé / accepté / refusé / expiré / annulé »), les **dossiers de formation** dont l'entreprise ou la personne est contractante (ou contact) - création et étapes, avec le motif d'une annulation - et, sur une personne, ses **inscriptions** (inscription, liste d'attente, confirmation, abandon avec la date de sortie et le motif, annulation), chacun selon vos droits sur les dossiers et les sessions (voir `sessions.md`), et les **modifications** de la fiche (qui a changé quoi et quand ; les données personnelles modifiées sont signalées sans afficher leur valeur).

- **Ajouter une note** : écrivez dans la zone « Ajouter une note » (appel, rendez-vous, information utile), puis **Ajouter la note**. Une note met à jour la date de **dernier contact** de la fiche.
- **Joindre un fichier** : PDF, images, Word, Excel, OpenDocument, texte, CSV, 20 Mo maximum.
- Vous pouvez supprimer une note ou retirer un fichier ; la suppression est tracée dans l'historique.

### Suppression et restauration

**Supprimer** une fiche la place dans la corbeille : elle disparaît des listes mais peut être restaurée (case **Corbeille** de la liste, puis **Restaurer** sur la fiche). Un administrateur peut aussi restaurer depuis **Administration › Corbeille** (voir `admin.md` § 27). Les rattachements, notes et pièces jointes suivent la fiche. Au-delà de **12 mois** en corbeille, les fichiers joints sont effacés : l'historique indique alors « Fichier supprimé ».

### Mobile

Les écrans fonctionnent sur téléphone (listes en cartes, fiche en une colonne, saisie d'une note sur place, pipeline en liste par étape, planning jour par jour, **Compte rendu de RDV** en un seul formulaire). L'export et l'import sont réservés à l'ordinateur.

## 3. Pipeline et opportunités

Une **opportunité** est une affaire en cours avec une entreprise ou un **particulier**. Une personne qui n'est pas particulier (simple interlocuteur) ne peut pas porter d'opportunité : on la crée sur son entreprise et on la coche comme **interlocuteur** de l'affaire.

### Créer une opportunité

Depuis la fiche, onglet **Opportunités**, **Nouvelle opportunité** (ou depuis l'écran **Opportunités**, qui demande d'abord l'entreprise ou le particulier). Renseignez l'**objet**, le **DAS**, l'**étape**, le **montant estimé**, la **clôture prévue**, la priorité, le **mode de financement** (prérempli depuis la fiche d'un particulier) et le responsable. Pour une entreprise, cochez ses interlocuteurs concernés. Depuis la fiche d'un **interlocuteur**, onglet **Opportunités**, **Nouvelle opportunité** ouvre le formulaire sur son entreprise avec lui-même déjà coché comme interlocuteur ; rattaché à plusieurs entreprises, il a un lien par entreprise active (sans entreprise : rattachez-le d'abord). Si le mode de financement choisi n'est pas prévu au catalogue pour une des formations de l'opportunité (champ « Financements possibles » de la formation), un **avertissement** s'affiche dans le formulaire et sur la page de l'opportunité, par exemple « Mode de financement « CPF » non prévu au catalogue pour : HACCP 3 jours ». Rien n'est bloqué. Une formation qui ne liste aucun financement n'en déclenche pas.

**Formations** : ajoutez les formations du catalogue concernées (formations actives uniquement) et leur **quantité** (par défaut 1 ; « 2,5 » accepté). Sans DAS choisi, celui de la première formation est repris. Le **montant proposé** (somme tarif × quantité, tarif entreprise ou particulier selon le compte) s'affiche **en direct** sous les formations, dès la saisie, avant même d'enregistrer ; une formation sans tarif compte 0 et est signalée. Le montant proposé n'est jamais enregistré seul : **Reporter dans le montant estimé** le recopie dans le champ, puis **Enregistrer**. Une formation désactivée depuis reste sur les opportunités qui l'ont (« (inactive) ») mais ne peut plus être ajoutée ; une formation utilisée par une opportunité ne peut pas être supprimée du catalogue.

> Pour un particulier, ne mettez pas son nom dans l'**objet** (« Formation HACCP 3 jours », pas « Formation de M. Dupont ») : l'objet est conservé pour les statistiques même après l'anonymisation de la personne (voir RGPD).

### Étapes et probabilité

Les étapes (Nouveau, Contacté, Étude, Proposition, Négociation, Gagné, Perdu chez CAP FORMATION) sont paramétrées par l'administrateur, chacune avec une **probabilité** par défaut. Le **montant pondéré** = montant × probabilité.

- À chaque changement d'étape, la probabilité reprend celle de la nouvelle étape. Une probabilité saisie à la main est conservée au prochain changement d'étape, puis l'étape reprend la main (Gagné et Perdu imposent toujours la leur).
- **Gagné** fixe la probabilité à 100 % et demande la **date de gain** (aujourd'hui par défaut, jamais dans le futur).
- **Perdu** fixe la probabilité à 0 % et **exige un motif de perte** (liste paramétrable : Prix, Financement refusé, Concurrent…), avec un commentaire facultatif. Sans motif, le changement est refusé.
- Rouvrir une affaire gagnée ou perdue efface la date, le motif et le commentaire ; l'historique garde le motif donné à l'époque.
- Chaque changement d'étape est tracé dans l'**Historique** de la fiche (« Opportunité « X » : Étude → Proposition », « Opportunité perdue », avec le motif ; le commentaire n'y est pas affiché).

Sur la page d'une opportunité, **Changer d'étape** ouvre la même fenêtre.

### Types d'opportunité

Une opportunité a un **type** : « Opportunité » (le pipeline ci-dessus) ou, avec le module Marchés publics, « Appel d'offres » (guide `marches.md` § 9). Chaque type a **ses propres étapes** : le kanban et la liste se filtrent par **Type**, et le kanban montre les colonnes du type choisi (« Opportunité » par défaut). Un appel d'offres n'a pas de devis ; il compte dans les tableaux de bord (gagnés, perdus, leads à partir de Go/No-go) comme les autres.

### Pipeline (kanban)

**Pipeline** affiche une colonne par étape avec, en tête, le nombre d'opportunités, le montant et le montant pondéré. **Glissez** une carte par sa poignée vers une autre colonne (souris, ou clavier : Espace pour saisir, flèches, Espace pour déposer). Vers **Gagné** ou **Perdu**, la fenêtre demande la date ou le motif ; **Annuler** remet la carte en place. Si le serveur refuse le déplacement, la carte revient et le message s'affiche. Une étape désactivée par l'administrateur qui contient encore des opportunités reste affichée, sous le nom « <étape> (inactif) » : on peut en sortir ses cartes, pas y en déposer.

- Les colonnes **Gagné** et **Perdu** ne montrent que les affaires closes depuis **90 jours**.
- Une colonne affiche au plus 100 cartes (les totaux comptent tout) : affinez les filtres.
- Sur téléphone, le pipeline devient une liste groupée par étape, avec **Changer d'étape** sur chaque carte.
- Chaque carte montre sa **prochaine action** (la plus proche action à faire datée de l'opportunité, en rouge si elle est en retard) ; visible seulement avec le droit « Consulter les actions ».

### Liste, filtres et export

**Opportunités** liste les affaires avec les totaux (montant et pondéré). Filtres : recherche (objet ou nom de la fiche), DAS, **formation**, entreprises ou particuliers, responsable, priorité, étape, clôture prévue du / au, **Mes opportunités** ; tri par clôture prévue, montant, montant pondéré ou création. La colonne **Prochaine action** donne la date, le type et l'objet de la plus proche action à faire datée (en rouge si en retard, « Aucune action prévue » sinon). **Vue pipeline** / **Vue liste** passent de l'une à l'autre en gardant les filtres. **Exporter (.xlsx)** exporte la liste filtrée (mêmes règles que les autres exports ; la colonne **Formations** donne leurs intitulés séparés par « ; »).

## 4. Catalogue de formations

**Catalogue** liste les formations proposées par l'organisme : intitulé, code (facultatif, unique), **DAS**, durées en heures et en jours, public visé, prérequis, **tarif entreprise** et **tarif particulier** HT par stagiaire, modes de financement possibles (CPF, OPCO…), état (active ou désactivée).

- Tout le monde voit le catalogue ; seuls l'administrateur et la direction le modifient (droit `catalogue.manage`, voir `admin.md`) : **Nouvelle formation**, **Modifier**, **Désactiver** / **Activer**, **Supprimer**.
- Montants et durées se saisissent à la française (« 1 250,50 », « 7,5 »).
- **Objectif (BPF)** et **Spécialité NSF (BPF)** : deux listes de la fiche, utilisées par le bilan pédagogique et financier (cadres F-3 et F-4). La liste NSF est la nomenclature officielle des 93 groupes de spécialités (ex. 221 « Agro-alimentaire, alimentation, cuisine », 334 « Accueil, hôtellerie, tourisme ») ; les deux colonnes sont dans l'export.
- **Durées** : durée totale en heures et en jours, sur une base de **7 h par jour**. Quand l'un des deux champs est vide, il se remplit tout seul en quittant l'autre ; une valeur saisie n'est jamais écrasée. Pour l'alternance, **Heures en centre** (période de formation) et **Heures en entreprise** ; un avertissement s'affiche si leur somme diffère de la durée totale. Les modules sont comparés aux heures en centre quand elles sont renseignées. **Répartir les heures** (section Modules) partage ces heures entre les modules par demi-heure, le dernier prenant le reste ; chaque durée reste modifiable à la main.
- **Assistant IA** : il propose aussi les heures en centre et en entreprise et les tarifs HT. Quand le programme ne donne qu'une durée, l'autre est déduite (7 h par jour). Les heures en centre sont réparties entre les modules qu'il laisse sans durée, et une durée totale posée sur un seul module n'est pas retenue comme durée du module.
- **Code RNCP et répertoire national** : à la saisie du code, un encadré affiche la fiche officielle de France compétences : intitulé, niveau, état, date de fin d'enregistrement, nombre de blocs. Il est **vert** si la certification est active, **orange** si elle finit dans moins de 6 mois, **rouge** si elle est inactive ou inconnue. **Reprendre du RNCP** remplit, **seulement s'ils sont vides**, l'objectif BPF (« Diplôme ou titre RNCP, niveau X »), la spécialité NSF (groupe du premier code NSF de la fiche) et la grille de compétences (une activité type par bloc ; le détail des savoir-faire reste à compléter). « À traiter » (groupe Catalogue, droit `catalogue.manage`) compte les formations actives dont la certification est inactive, inconnue ou finit dans 6 mois ; le lien ouvre le catalogue filtré.
- **Code RS (Répertoire spécifique)** : même fonctionnement que le code RNCP, à partir de la même source : encadré de la fiche officielle (intitulé, état, fin d'enregistrement), **Reprendre du RS** (objectif BPF « répertoire spécifique », spécialité NSF, grille si la fiche a des blocs), et même signalement dans « À traiter ».
- **Compétences** (grilles du livret d'apprentissage) : zone de texte de la fiche, une ligne par élément, « AT » pour une activité type, « CP » pour une compétence, un tiret pour un savoir-faire. Une erreur indique la ligne fautive. La grille est imprimée dans le livret d'apprentissage (`admissions.md` § 4 bis) ; le journal note sa modification sans son contenu.
- **Programme (PDF)** (page de la formation, droit `catalogue.view`) : le programme mis en page depuis la fiche (en-tête de la société par défaut, objectifs, modules, public, prérequis, méthodes, évaluation, sanction, délais d'accès, accessibilité, résultats, tarifs), **daté du jour de la dernière modification** de la fiche ou de ses modules (indicateur Qualiopi 1). Il est toujours rendu à la demande, jamais archivé : il reflète la fiche du moment. Gotenberg indisponible = message d'erreur, rien n'est perdu.
- Filtres : recherche (intitulé ou code, sans souci d'accents), **DAS**, **Financement**, **État** ; tri par intitulé, code ou tarif entreprise.
- Une formation **désactivée** n'est plus proposée sur les nouvelles opportunités ni les nouveaux devis, mais reste sur ceux qui l'ont déjà. Une formation **utilisée** (par une opportunité ou un devis, même supprimés) ne peut pas être supprimée : désactivez-la.
- **Exporter (.xlsx)** (avec le droit d'export) : la liste filtrée, tarifs et durées en vrais nombres.
- **Importer un catalogue** : menu **Imports**, type **Catalogue de formations** (gestionnaires du catalogue ayant aussi le droit d'import), voir § 11.

### La fiche formation (formation type)

La fiche d'une formation regroupe ce que Qualiopi attend de la présentation d'une offre (indicateur 1), par blocs :

- **Présentation** : intitulé, code, DAS, durées, tarifs, **description courte**, puis les **champs personnalisés** de l'organisme (texte court, texte long ou liste de choix, définis dans Administration › Champs personnalisés, onglet **Formations**, `admin.md` § 25). Un champ marqué obligatoire doit être rempli pour enregistrer la formation. Ces champs s'affichent sur la page de la formation, sont proposés comme colonnes de l'**export (.xlsx)** et, remplis, figurent dans le **programme (PDF)** ; ils sont copiés par **Dupliquer** ;
- **Objectifs pédagogiques** : 20 au plus, une phrase chacun (500 caractères), dans l'ordre choisi (flèches pour monter ou descendre) ;
- **Public et prérequis** ;
- **Modules** : 30 au plus, chacun avec un **intitulé**, une **durée** en heures, une **modalité** (référentiel « Modalités de formation » de l'organisme : présentiel, distanciel…) et un **contenu** ; flèches pour les réordonner. Le total des modules s'affiche sous la liste ; s'il ne correspond pas à la durée de la formation, un **avertissement** apparaît, mais l'enregistrement reste possible ;
- **Méthodes et évaluation** : méthodes et moyens pédagogiques, modalités d'évaluation, sanction (attestation, certification…) ;
- **Accessibilité et accès** : accessibilité aux personnes en situation de handicap, modalités et délais d'accès ;
- **Résultats** : indicateurs de résultats (satisfaction, réussite…), saisis par l'organisme.

Journal d'audit : les textes de la fiche (description, objectifs, public, méthodes…) sont des contenus du catalogue, pas des données personnelles, et sont journalisés en clair à chaque modification ; le **contenu des modules**, souvent long, est masqué (« [masqué] ») - seuls ses intitulé, durée, modalité et ordre apparaissent.

### Page de la formation et « Créer une session » (0.8.1)

Dans la liste, cliquez sur l'**intitulé** d'une formation : sa page présente ses informations (durées, tarifs, public, modules), ses **plaquettes** et, avec le droit de consulter les sessions, le bloc **Sessions** :

- des indicateurs : sessions **à venir**, **en cours**, **terminées sur les 12 derniers mois** et **stagiaires** (inscriptions non annulées ni en attente des sessions démarrées sur 12 mois) ; les sessions annulées et à la corbeille ne comptent pas ;
- la liste des sessions en cours et à venir, puis des terminées récentes (20 au plus), chacune avec son état, ses dates, ses inscrits et son lien ;
- **Créer une session** (avec le droit de créer les sessions) : ouvre le formulaire de session avec la formation, ses heures et ses modules déjà choisis. Une formation désactivée ou hors de vos DAS n'est pas préremplie.

Les sessions affichées suivent votre périmètre de consultation. **Modifier** (droit `catalogue.manage`) reste sur la page de la formation et dans la liste.

### Dupliquer une formation

**Dupliquer** (page de modification d'une formation, `catalogue.manage`) crée une copie **indépendante** de la formation enregistrée : tous les champs de la fiche, les modules, le DAS, les tarifs et les financements. La copie s'intitule « Copie de … », n'a pas de code, n'est rattachée à aucune plaquette et est **désactivée** : vérifiez-la, puis activez-la. Modifier la copie ne touche jamais l'original (ni ses sessions, devis ou dossiers). Des modifications non enregistrées de la page ne sont pas copiées (une confirmation le rappelle).

### Assistant IA

Sur **Nouvelle formation** et **Modifier**, le bloc **Assistant IA** propose de remplir la fiche :

- **Depuis un PDF** : le programme de la formation (PDF de **10 Mo** au plus, le contenu est vérifié). Seul son **texte** est lu sur le serveur et transmis à l'intelligence artificielle, jamais le fichier, qui n'est pas conservé. Un programme très long est coupé à **60 000 caractères** (l'écran le signale) ; un PDF scanné (sans texte) est refusé : utilisez alors une demande ;
- **Depuis une demande** : une description libre de la formation souhaitée (**2 000 caractères** au plus).

L'assistant affiche ensuite une **proposition**, champ par champ et module par module, à côté de la **valeur actuelle**. Chaque ligne a une case **« Garder la proposition »** : cochée d'avance quand le champ est vide, **décochée quand il est déjà rempli** - une valeur saisie n'est remplacée que si vous cochez sa case. Un module proposé remplace le module de même rang si vous le cochez, sinon il est ajouté à la suite. Le DAS et les modalités proposés sont ramenés aux valeurs **actives** des référentiels de l'organisme ; une valeur inconnue reste vide.

**Appliquer** remplit le formulaire : **rien n'est enregistré** tant que vous ne cliquez pas sur **Enregistrer**. Relisez toujours la fiche : l'IA peut se tromper.

- Droit : `catalogue.manage`. Limite : **20 demandes par heure** et par utilisateur.
- Si l'organisme n'a pas d'IA : « Configurez l'intelligence artificielle dans Administration → Connecteurs. » (l'administrateur règle le connecteur « Intelligence artificielle », voir `connectors.md`).
- IA injoignable, saturée ou réponse inutilisable (trop longue, mal formée) : un message en français s'affiche et rien n'est proposé ; réessayez ou remplissez la fiche à la main.
- Le journal des connecteurs garde la date, l'utilisateur, le fournisseur, la durée et le résultat de chaque demande, **jamais** le texte du programme ni la demande.

**Plaquettes et tests** (bouton **Plaquettes** du catalogue) : la bibliothèque des documents PDF de l'organisme, de deux **types** : **plaquettes** (devis, envoi depuis une fiche) et **tests de positionnement** (**Nouveau test de positionnement** ; proposés sur les candidatures de leur formation ou DAS, jamais joints à un devis ni envoyés depuis une fiche - voir `admissions.md`). Filtre **Type** dans la liste. Une plaquette a un **titre**, un fichier **PDF de 10 Mo au plus** (le contenu est vérifié : un fichier renommé en .pdf est refusé) et se rattache à des **formations** et/ou à des **DAS** (toutes les formations du DAS). Tout le monde les voit et les télécharge (`catalogue.view`) ; **Nouvelle plaquette** et **Modifier** demandent `catalogue.manage`, **Corbeille** `catalogue.delete`. **Remplacer le fichier** crée une nouvelle **version** : les anciennes restent téléchargeables depuis **Modifier** et les envois déjà faits gardent la version envoyée. Une plaquette à la corbeille n'est plus proposée mais son fichier n'est jamais effacé. La page de modification d'une formation liste ses plaquettes (rattachées directement ou par son DAS) ; une formation mise à la corbeille ne porte plus ses plaquettes et les retrouve à sa restauration.

## 5. Devis

Un **devis** se crée depuis une **opportunité** : il en reprend le compte (entreprise ou particulier), les formations et le DAS. Écran **Devis** pour la liste, section **Devis** de la page d'une opportunité, onglet **Devis** des fiches.

### Créer et modifier un brouillon

Sur la page de l'opportunité, **Nouveau devis** ouvre un formulaire prérempli :

- **Société émettrice** (la société par défaut ; elle donne le **numéro** et ne change plus ensuite), **Destinataire** (le particulier, ou le premier interlocuteur de l'opportunité), **Date du devis** (aujourd'hui), **Valable jusqu'au** (date + durée de validité de la société, 30 jours par défaut), **Financement envisagé** (le mode de financement de l'opportunité, OPCO, CPF… ; modifiable sur le brouillon, imprimé sur le devis sous la date de validité ; il donne le financement de départ du dossier créé depuis le devis), **Mentions particulières** ;
- une **ligne par formation** de l'opportunité : intitulé, quantité, unité « stagiaire », tarif entreprise ou particulier selon le compte, TVA 20 %. Une formation sans tarif est signalée : indiquez le prix de la ligne.

Chaque ligne porte un libellé, une description, une **quantité** (« 2,5 » accepté), une **unité** (stagiaire, jour, heure, forfait, session), un **prix unitaire HT**, une **remise** en % et un **taux de TVA** (20 %, 10 %, 5,5 %, 2,1 % ou 0 %). On peut ajouter une ligne libre ou une formation du catalogue, déplacer et retirer des lignes (1 à 100 lignes). Les totaux s'affichent pendant la saisie et sont recalculés au centime près à l'enregistrement : total HT de chaque ligne, TVA **par taux** (sur la somme des lignes du même taux), total TTC.

**Bénéficiaires** (facultatif) : les personnes formées, à ne pas confondre avec le client ni le destinataire. Choisissez un interlocuteur du compte d'un clic, ou cherchez une personne du CRM (50 au plus). Le devis imprime « Bénéficiaire : … » (ou « Bénéficiaires : … ») sous l'objet ; sans bénéficiaire, rien ne s'imprime. Sur le devis d'un **particulier**, il est proposé d'office et peut être retiré. Une nouvelle version reprend les bénéficiaires.

**Certification** : sous une ligne de formation dont la fiche du catalogue porte un code **RNCP** (ou **RS**), le devis imprime « Certification : RNCP38430 - Commis de cuisine » (l'intitulé vient du répertoire de France compétences ; s'il n'y est pas, le code seul). Sans code, rien ne s'affiche. Un brouillon suit la fiche ; un devis envoyé garde ce qui a été imprimé, et un devis envoyé avant cette nouveauté ne change pas.

**Modules** : sous une ligne de formation, chaque module a une case. **Décochez** un module pour ne l'afficher ni dans le tableau du devis, ni dans le **programme** joint à la suite ; **Tout afficher** et **Tout masquer** règlent la ligne d'un coup. Tout est affiché par défaut. Le masquage ne change ni le prix, ni la quantité, ni les heures (le total, intitulé alors « Total de la formation », compte aussi les modules masqués), ni le dossier ou la session créés ensuite. La page du devis signale les modules masqués, et une nouvelle version reprend le choix. Le programme est joint une seule fois par formation : si elle a plusieurs lignes, un module n'en est retiré que s'il est décoché sur toutes. Le **Programme (PDF)** de la page de la formation reste complet.

**Session** (facultatif) : sous une ligne de formation, choisissez une session à venir de cette formation (les vôtres selon votre droit de consulter les sessions ; une session intra n'est proposée que pour son entreprise). Ses dates remplacent celles de la ligne et son **planning prévisionnel** est joint au PDF, une fois par session, après les programmes et avant les conditions générales : séances (date, horaires, module, lieu), modules datés sans séance, périodes en entreprise. Il ne contient ni formateur, ni stagiaire, ni note, ni séance annulée ; un module masqué sur le devis n'y est pas nommé. Tant que le devis est brouillon, dates et planning suivent la session ; à l'envoi ils sont figés. Session sans planning : rien n'est joint, le formulaire et la page du devis le signalent. Session annulée ou supprimée : **Envoyer** est indisponible jusqu'à ce qu'une autre soit choisie. Une nouvelle version garde la session si elle est encore disponible, et **Créer le dossier** la propose d'office.

Si la société est **exonérée de TVA** (régime choisi par l'administrateur), toutes les lignes sont à 0 % et le devis porte la mention « Exonération de TVA, art. 261, 4-4° a du CGI » (document daté jusqu'au 31/12/2026), puis « Exonération de TVA, art. L. 213-93 du CIBS » à partir du 1er janvier 2027 (rédaction de l'expert-comptable, à confirmer par la loi de finances 2027) selon sa date ; un brouillon suit le régime actuel de sa société, un devis envoyé garde celui du jour de l'envoi.

**Enregistrer le brouillon** attribue le numéro `<préfixe>-<année>-<numéro>` (par exemple `CF-2026-0001`) : un compteur par préfixe et par année civile (heure de Paris, l'année du jour de création), sans trou ; le numéro d'un brouillon supprimé n'est pas réattribué. Tant qu'il est **brouillon**, le devis se **modifie** et se **supprime** ; une fois envoyé, il ne se modifie plus.

### PDF

**Aperçu PDF** ouvre le devis dans un nouvel onglet, marqué **BROUILLON** en filigrane. Le document porte le logo, l'adresse et les mentions légales de la société, le destinataire, l'objet (celui de l'opportunité), les lignes, la TVA par taux, les totaux, les mentions particulières, les conditions générales et le pied de page de la société, et une case « Bon pour accord ». À l'**envoi**, le PDF est **figé et archivé** (sans filigrane) : le bouton **PDF** d'un devis envoyé rouvre toujours ce même document, même si la société ou le client changent ensuite.

### Envoyer, relancer

Le destinataire proposé est l'**e-mail professionnel** de l'interlocuteur (rattachement à l'entreprise), sinon son e-mail personnel, sinon l'e-mail de l'entreprise ; pour un particulier, son e-mail.

- **Envoyer** : destinataire (prérempli avec l'e-mail du destinataire, ou à défaut de l'entreprise), jusqu'à 5 adresses en copie, objet et message préremplis, modifiables. Le message part en texte simple avec le PDF joint, par la messagerie de l'organisme (connecteur SMTP de la société, sinon de l'organisme) ; sans serveur d'envoi configuré, la fenêtre prévient que le message ne partira pas réellement. Le devis passe **Envoyé** ; l'opportunité avance d'elle-même à l'étape du devis envoyé (« Proposition » chez CAP FORMATION, réglage de l'administrateur) si elle était à une étape antérieure ; la date de **dernier contact** des fiches est mise à jour.
- L'envoi se fait en arrière-plan : « E-mail en cours d'envoi… » s'affiche quelques instants. S'il échoue (serveur refusé…), le bandeau **L'e-mail n'est pas parti** donne la raison et **Renvoyer** réessaie le même message. Le devis reste envoyé.
- **Relancer** (devis envoyé ou déjà relancé) : nouveau message, même PDF ; le devis passe **Relancé**. Impossible tant qu'un envoi est en cours ou en échec (utilisez **Renvoyer**).
- **Envoyer** est indisponible (la raison s'affiche) quand la **date de validité est dépassée** (modifiez les dates) ou quand le **régime de TVA de la société a changé** depuis l'enregistrement du brouillon : ouvrez-le, vérifiez les taux (une société devenue assujettie laisse les lignes à 0 % : choisissez le taux de chaque ligne) et enregistrez-le.
- **Plaquettes** : la case **Joindre les plaquettes** est cochée par défaut ; la liste reprend les plaquettes rattachées aux formations du devis (ou à leur DAS), chacune une seule fois. Décochez une plaquette pour ne pas la joindre, ou cherchez-en une autre par son titre. Le total des pièces jointes (PDF du devis compris) est limité à 20 Mo (« Les pièces jointes dépassent 20 Mo : retirez une plaquette. »). Les versions choisies sont enregistrées à l'envoi : **Relancer** et **Renvoyer** joignent exactement les mêmes fichiers, même si la plaquette a été remplacée ou mise à la corbeille depuis.
- Si le PDF archivé d'un devis envoyé est introuvable, **PDF**, **Relancer** et **Renvoyer** sont indisponibles (« Le PDF archivé est introuvable : contactez l'administrateur. ») : le devis n'est jamais régénéré avec les données du jour.

### Réponse du client

Les boutons **Marquer accepté** et **Marquer refusé** apparaissent sur un devis envoyé ou relancé (pour un devis expiré, faites une nouvelle version).

- **Marquer accepté** (date d'acceptation : aujourd'hui par défaut, jamais dans le futur ni avant la date du devis) : l'opportunité ouverte passe aussitôt en **« Gagné »**, à la date d'acceptation, et son montant devient le total HT du devis (« Devis … accepté, opportunité passée en « Gagné » »). Si l'opportunité refuse ce passage (règle d'un autre type d'opportunité), Octopus-ERP le propose comme avant, avec la case **Mettre le montant de l'opportunité à jour**.
- **Marquer refusé** (date et motif facultatif) : Octopus-ERP propose de **passer l'opportunité en « Perdu »**, motif de perte obligatoire.
- Rien n'est proposé si l'opportunité est déjà gagnée ou perdue.
- **Bon pour accord en ligne** (0.10) : sur un devis envoyé (en attente de réponse), **Faire signer en ligne** envoie au client un lien personnel (30 jours) ; il lit le devis, dessine sa signature (elle apparaît dans l'encadré « Bon pour accord ») et la valide avec un code reçu par e-mail (voir `documents.md` § 7). Une fois signé, le devis passe à **Accepté** (date du jour) et le PDF signé, avec sa page de preuve, devient son **exemplaire signé** ; l'opportunité passe en « Gagné » avec le montant du devis, comme pour **Marquer accepté**, et aucun dossier n'est créé (**Créer le dossier** reste à faire). Un devis refusé, annulé, expiré ou remplacé entre-temps rend le lien invalide.
- **Devis signé** : la fenêtre **Marquer accepté** permet de joindre, si vous l'avez, l'exemplaire signé renvoyé par le client (PDF, JPEG ou PNG, 10 Mo au maximum ; un fichier renommé ou un SVG est refusé). Sur un devis accepté, **Joindre le devis signé** (ou **Remplacer le devis signé**) l'ajoute plus tard ; le nouveau fichier remplace l'ancien. Il s'ouvre depuis la ligne **Devis signé** du devis. L'historique indique « Devis signé ajouté (CF-2026-0001) », sans le nom du fichier. L'anonymisation du particulier ou de l'interlocuteur destinataire supprime l'exemplaire signé ; son export de données indique pour chaque devis s'il y en a un.

- **Créer le dossier** : sur un devis accepté, ce bouton ouvre l'assistant du dossier de formation (une seule fois par devis ; ensuite **Voir le dossier**). Un dossier mis à la corbeille ne bloque plus la création d'un nouveau dossier pour ce devis ; l'ancien ne peut alors plus être restauré.

### Annuler un devis

Un devis **annulé** n'est pas un refus du client (doublon, erreur de saisie, projet reporté…) : il ne compte pas dans les statistiques de devis.

- **Annuler le devis** apparaît sur un devis **envoyé**, **relancé** ou **expiré**. Le **motif d'annulation** est obligatoire (liste **Motifs d'annulation (devis)**, Administration › Référentiels) ; le commentaire est facultatif. L'annulation est définitive. Un brouillon se supprime, un devis accepté ne s'annule pas.
- Le devis annulé sort du **taux de réussite** et des **devis envoyés** des tableaux de bord. Il reste dans la liste (filtre **Annulé**), dans l'export (**Annulé le**, **Motif d'annulation**) et dans l'historique. Un lien de signature en ligne encore ouvert devient invalide.
- **L'opportunité ne change pas d'étape.** Si elle avait été passée en « Perdu », elle compte toujours comme perdue dans les statistiques d'opportunités : changez son étape si besoin.
- **Requalifier en annulé** : un devis **refusé avant l'arrivée de cette fonction** peut passer de « Refusé » à « Annulé », **une seule fois**, avec la même justification. La date et le motif du refus restent affichés, et l'opération est inscrite au journal d'audit. Le bouton n'apparaît ni sur un devis refusé depuis, ni sur un devis remplacé par une nouvelle version (déjà hors du taux).

### Expiration

Chaque nuit à **0 h 05** (heure de Paris), un devis **envoyé** ou **relancé** dont la date de validité est dépassée passe **Expiré** : un devis valable jusqu'au 14 l'est encore toute la journée du 14. Les brouillons et les devis acceptés, refusés ou annulés ne changent pas.

### Nouvelle version

**Nouvelle version** crée un nouveau brouillon (nouveau numéro, daté du jour, mêmes lignes sauf les formations désactivées depuis ; le destinataire est repris s'il est toujours interlocuteur) à modifier puis envoyer. Le devis d'origine, s'il était envoyé, relancé ou expiré, s'affiche **Remplacé**, avec la mention **Remplacé par** le nouveau numéro (filtre **Remplacé** de la liste ; il n'est pas compté parmi les refus) ; un devis déjà accepté, refusé ou annulé garde son statut.

### Liste, taux de réussite et export

**Devis** liste les devis visibles (un Responsable DAS ne voit que ceux des opportunités de ses DAS). Filtres : recherche (numéro, objet de l'opportunité, nom du compte), **Statut**, **Société**, **DAS**, **Responsable**, date du devis du / au ; tri par date, numéro ou total.

Le bandeau **Taux de réussite** donne, pour la période choisie (**Mois**, **Trimestre**, **Année**, heure de Paris), le nombre de devis **envoyés** dans la période et la part de ceux qui ont été **acceptés** (quelle que soit la date d'acceptation), dans les filtres de la liste. Un devis remplacé par une **nouvelle version** n'est pas compté : seule la nouvelle version compte, une fois envoyée. Un devis **annulé** n'est pas compté non plus. **Exporter (.xlsx)** exporte la liste filtrée : numéro, dates, statut, société, compte, opportunité, DAS, responsable, totaux HT / TVA / TTC, dates d'envoi et de réponse (ni texte libre, ni coordonnées).

### Fusion et RGPD

Les devis suivent la fiche conservée lors d'une fusion (compte, destinataire, bénéficiaire). L'anonymisation d'un **bénéficiaire** le retire des devis et supprime les PDF archivés qui le nomment ; son export RGPD liste ces devis (rôle « Bénéficiaire »). L'anonymisation d'une personne efface de ses devis le destinataire figé, les mentions, le motif de refus, le commentaire d'annulation, le message envoyé et **supprime le PDF archivé** (il n'est plus jamais régénéré : le bouton **PDF** affiche « Document supprimé (données anonymisées) ») ; numéro, lignes, montants, statut et dates restent pour les statistiques. Pour un interlocuteur d'une entreprise, seule sa part est effacée (son nom et son e-mail dans le destinataire figé, le message envoyé, le PDF archivé ; ses adresses en copie d'autres devis) ; le nom et l'adresse de l'entreprise, les mentions et le motif de refus du devis sont conservés. L'export des données d'une personne contient ses devis.

### Plaquettes

Le bouton **Envoyer une plaquette** des fiches entreprise et particulier/interlocuteur et des opportunités (droit `crm.activities.update` sur une fiche que vous voyez). Choisissez le destinataire (les interlocuteurs actifs de l'entreprise, la personne elle-même, les contacts d'une opportunité ; une personne sans adresse e-mail est grisée), une ou plusieurs plaquettes (versions actuelles seulement, 20 Mo au plus en tout), puis ajustez l'objet et le message proposés par le modèle « Envoi d'une plaquette ». L'envoi apparaît dans l'**Historique** de la fiche (et la section **Plaquettes envoyées** de l'opportunité) avec la date, l'auteur, le destinataire, les titres et l'état **En attente**, **Envoyée** ou **Échec** (jamais le texte du serveur). Chaque titre se télécharge (droit `catalogue.view`) dans la version exactement envoyée, même si la plaquette a été remplacée ou mise à la corbeille depuis ; une version jamais envoyée d'une plaquette à la corbeille reste introuvable. 20 envois par minute au plus par utilisateur. L'adresse, l'objet et le message sont des données personnelles : absents du journal d'audit, effacés par l'anonymisation du destinataire (l'objet et le message le sont aussi par celle de la personne dont la fiche ou l'opportunité est à l'origine de l'envoi). Chaque envoi est un **contact** : il met à jour le **dernier contact** de la fiche d'où il part et du destinataire. Un envoi fait depuis une **opportunité mise à la corbeille** disparaît de l'historique de la fiche tant que l'opportunité n'est pas restaurée (il revient avec elle). L'envoi vers une personne apparaît aussi sur sa propre fiche, si vous voyez la fiche d'où il est parti.

## 6. Actions, relances et « À faire »

Une **action** est un échange ou une tâche commerciale : appel, rendez-vous, e-mail, rappel… (types et résultats paramétrables). Elle concerne une entreprise, une personne et/ou une opportunité, et figure dans l'**Historique** de la fiche.

### Saisie rapide : « + Action »

Le bouton **+ Action** (en haut de chaque écran du CRM, et sur les fiches et opportunités) ouvre une fenêtre préremplie avec la fiche ouverte :

- choisissez le type en un clic (**Appel**, **RDV**, **E-mail**, **Rappel**, ou **Autre type…**) ;
- l'**objet** est facultatif (par défaut « Type – fiche ») ;
- **Motif** (pourquoi l'appel ou le rendez-vous) et **Suite à donner** : deux textes facultatifs (2 000 caractères chacun), modifiables ensuite avec **Modifier**, **Fait** et le **Compte rendu de RDV** ; le motif s'affiche sous l'objet dans **À faire** (sur une ligne, **Voir tout** pour le texte entier) et dans le planning, les deux dans l'historique des fiches et les actions d'une opportunité ; le motif est repris dans l'évènement Outlook, jamais la suite à donner ni le compte rendu. Comme le compte rendu, ils sont masqués dans le journal et effacés par l'anonymisation ;
- **Fait maintenant** (coché par défaut) enregistre un échange qui vient d'avoir lieu, avec son **résultat** et son **compte rendu** ; décoché, l'action est **à faire** le jour et à l'heure choisis (une date sans heure = 9 h) ;
- **Prochaine relance** : **Demain**, **Dans 1 semaine**, **Dans 1 mois** ou une date, et un type (Rappel par défaut) : une action à faire est créée sur les mêmes fiches, pour le même responsable ;
- **Attribuer à** : le responsable de l'action, vous par défaut ; choisissez un autre utilisateur actif de l'organisme (quel que soit son rôle) pour la lui confier dès la création (voir « Confier une action » ci-dessous).

Une action faite met à jour la date de **dernier contact** de la fiche. Une action ne peut pas être datée « faite » dans le futur.

### L'écran « À faire »

**À faire** liste vos actions à faire, triées par échéance, en trois parties : **En retard** (en rouge : échéance avant aujourd'hui), **Aujourd'hui**, **Cette semaine** (jusqu'à dimanche soir). Les jours sont ceux de l'heure de Paris : une relance prévue aujourd'hui n'est pas en retard avant minuit.

- **Fait** ouvre la fenêtre de compte rendu (résultat, motif, compte rendu, suite à donner, prochaine relance) ;
- **Reporter** : **Demain**, **Dans 1 semaine** ou une date (une date seule = 9 h) ;
- **Modifier** ouvre la fenêtre de l'action (type, objet, échéance et heure, durée, lieu, responsable ; les fiches concernées ne changent pas) : le même bouton figure dans le planning, l'historique des fiches et les actions d'une opportunité ;
- **Confier à…** (voir ci-dessous) ;
- **Ouvrir la fiche** (absent si vous n'avez pas accès à la fiche : son nom seul est affiché) ;
- **Équipe** (direction et administrateur) affiche les actions de toute l'équipe.

Le nombre affiché à côté de **À faire** dans le menu (en retard + aujourd'hui) se met à jour dans la minute.

### Confier une action à un collègue

**Attribuer à plusieurs personnes** (champ **Attribuer à** de la création et de **Modifier**) : cochez une ou plusieurs personnes - tout utilisateur actif qui a le droit de **consulter les actions** (direction, chargés de relations…). La **première** choisie est le **responsable** ; les autres voient l'action (même hors de leur périmètre), la retrouvent dans leur **À faire** et leur **Planning** (« avec … » dans les listes) et peuvent la **modifier et la terminer**, jamais la supprimer à ce seul titre. Dans les cartes de l'accueil, l'action compte une seule fois, pour son responsable.

**Confier à…** (dans **À faire**, l'historique des fiches et les actions d'une opportunité, sur une action à faire) ouvre une petite fenêtre : choisissez l'utilisateur (tout utilisateur actif de l'organisme) et, si vous le souhaitez, un **message** (500 caractères au plus). Il faut le droit de **modifier** l'action (`crm.activities.update` et son périmètre) ; le champ **Responsable** de **Modifier** et **Attribuer à** à la création font de même.

- Le nouveau responsable reçoit un **e-mail** (modèle « Action confiée », paramétrable par l'administrateur) : qui la confie, type, objet, échéance, motif, votre message et un lien qui ouvre l'action dans **À faire**. Jamais le compte rendu ni la suite à donner. Pas d'e-mail quand vous vous confiez l'action à vous-même, quand le responsable ne change pas, ni pour une action déjà faite.
- Il **voit toujours** l'action (À faire, compteur du menu, planning, agenda) et peut la réaliser ou la modifier, même si la fiche ou l'opportunité est hors de son périmètre : il n'en voit alors que le nom, sans pouvoir l'ouvrir (le lien de son agenda ouvre l'action dans « À faire »). Avec le périmètre « Ses DAS », les actions dont on est responsable sont couvertes pour les consulter et les modifier, pas pour les supprimer.
- L'action quitte votre **À faire** ; l'historique de la fiche indique « Action confiée à X par Y ».
- Si l'agenda Outlook est relié, le rendez-vous quitte l'agenda de l'ancien responsable et rejoint celui du nouveau.

### Récapitulatif quotidien par e-mail

Dans **Paramètres › Profil**, cochez **Recevoir le récapitulatif quotidien** : chaque matin à **7 h 30**, un e-mail liste vos actions en retard et du jour (titres, fiches, heures ; jamais de compte rendu ni de lieu). Pas d'e-mail les jours où il n'y a rien. L'option est désactivée par défaut.

## 7. Planning et compte rendu de rendez-vous

### Planning de la semaine

**Planning** montre vos **rendez-vous** (à faire et faits) et vos **appels planifiés** de la semaine, du lundi au dimanche, à leur heure. **Semaine précédente** / **Semaine suivante** / **Cette semaine** ; sur téléphone, un jour à la fois. La direction et l'administrateur peuvent choisir un **Collègue**.

Les types d'action qui comptent comme rendez-vous ou comme appels sont réglés par l'administrateur (**Administration › Référentiels**, types d'action, champ **Planning commercial**). Chez CAP FORMATION : « Prise de rendez-vous » et « Rendez-vous physique » (rendez-vous), « Appel » (appel, s'il a une échéance).

### Compte rendu de RDV (téléphone)

**Compte rendu de RDV** (menu, ou bouton **Compte rendu** sur un rendez-vous du jour dans le planning) est un formulaire unique pensé pour le téléphone :

1. choisissez le rendez-vous du jour (présélectionné s'il n'y en a qu'un), ou **Sans rendez-vous prévu : choisir une fiche** ;
2. le **résultat**, le **motif** (repris du rendez-vous), le **compte rendu** et la **suite à donner** ;
3. si besoin, l'**étape** de l'opportunité concernée (motif obligatoire pour **Perdu**) ;
4. la **prochaine relance** ;
5. **Enregistrer le compte rendu**.

Tout est enregistré ensemble ou rien ne l'est (par exemple si le motif de perte manque).

## 8. Votre agenda : abonnement iCal et Outlook

**Paramètres › Mon agenda** envoie vos rendez-vous et appels planifiés vers votre agenda habituel (et, pour un formateur ou un responsable de session, ses séances : `sessions.md` § 10).

- **Lien d'abonnement (iCal)** : **Créer mon lien d'abonnement** donne une adresse privée, **affichée une seule fois** (copiez-la). Abonnez-y Outlook (web ou nouvel Outlook : Calendrier › Ajouter un calendrier › S'abonner à partir du web ; Outlook classique : Accueil › Ajouter un calendrier › À partir d'Internet), Google Agenda ou Apple Calendrier (instructions sur la page). L'agenda montre les 30 derniers jours et les 6 prochains mois, sans compte rendu, et se met à jour selon le rythme de votre agenda (souvent plusieurs heures chez Google et Outlook). **Ce lien donne accès à votre agenda sans mot de passe** : ne le partagez pas ; **Créer un nouveau lien** annule l'ancien, **Révoquer le lien** coupe l'accès.
- **Connecter Outlook** (Microsoft 365, si l'administrateur l'a activé) : vos rendez-vous et appels sont créés, modifiés et supprimés directement dans votre agenda Outlook, en quelques instants. Si Microsoft demande de vous reconnecter, un message l'indique : **Reconnecter Outlook**. **Déconnecter Outlook** arrête l'envoi (les évènements déjà créés restent). Mise en place par l'administrateur : voir `connectors.md` (section Microsoft 365).

## 9. Rechercher

- **Recherche globale** : **Ctrl K** (ou **Cmd K** sur Mac, ou la touche **/** hors d'un champ) ouvre une fenêtre de recherche. Tapez au moins 2 caractères : nom, SIRET, e-mail ou téléphone, sans souci d'accents ni de majuscules ni d'espaces dans le SIRET ou le téléphone. Les résultats sont groupés **Entreprises** et **Personnes** ; **flèches** pour choisir, **Entrée** pour ouvrir.
- **Recherche dans une liste** : le champ en haut de **Entreprises** ou **Interlocuteurs** filtre la liste en tapant. Les filtres (statut, DAS, secteur, responsable, origine…) se combinent.
- **Mes fiches** : n'affiche que les fiches dont vous êtes le responsable.
- **Filtres enregistrés** : **Enregistrer ce filtre** mémorise vos critères et les colonnes choisies sous un nom. Un filtre peut rester **privé** ou être **partagé** avec tout l'organisme (seul son auteur peut le modifier).
- **Colonnes** : choisissez les colonnes de la liste et de l'export.

> Les **Responsables de DAS** ne voient que les fiches rattachées aux DAS qui leur sont attribués (par l'administrateur). Les autres rôles voient toutes les fiches de l'organisme.

## 10. Doublons et fusion

### Avertissement à la saisie

Quand vous créez ou modifiez une fiche qui ressemble à une autre (même SIRET, même e-mail, même téléphone, nom très proche), le formulaire affiche **Fiches similaires** avec la raison de la ressemblance. Pour chaque fiche, vous pouvez :

- **Ouvrir** la fiche existante dans un nouvel onglet ;
- **Créer puis fusionner** (ou **Fusionner** sur une fiche déjà enregistrée) ;
- **Créer quand même** si ce n'est pas un doublon.

Les doublons ne sont jamais cherchés dans les données d'un autre organisme.

### Fusionner deux fiches

L'écran **Fusionner deux fiches** montre la **fiche conservée** et la **fiche absorbée**. Pour chaque champ qui diffère, choisissez la valeur à garder. Les champs identiques sont regroupés. Au clic sur **Fusionner**, une confirmation rappelle que **la fusion est définitive** :

- l'historique, les notes, les pièces jointes, les rattachements, les **opportunités** et les **actions** de la fiche absorbée passent sur la fiche conservée ; si les deux fiches avaient le même rattachement, il n'en reste qu'un ;
- ses **sessions** (entreprise d'une session intra), **dossiers** (contractant, contact), **inscriptions** et **financements** passent aussi sur la fiche conservée. Deux personnes inscrites chacune sur la **même session** ne peuvent pas être fusionnées : annulez d'abord l'une des deux inscriptions (le message nomme la session) ;
- les DAS et les **formations d'intérêt** sont réunis (une formation présente sur les deux fiches n'apparaît qu'une fois) ;
- l'adresse de la fiche absorbée renvoie vers la fiche conservée ;
- la fiche absorbée ne peut pas être restaurée et ses données personnelles sont effacées.

## 11. Importer un fichier

L'import (menu **Imports**) charge des fiches depuis un fichier **Excel (.xlsx)** ou **CSV**. Il se fait depuis un ordinateur. Vous pouvez aussi y accéder par le bouton **Importer** de la liste **Entreprises**.

### Étape 1 : Déposer le fichier

**Réimporter un export** : un fichier exporté depuis **Entreprises** ou **Personnes** (bouton **Exporter (.xlsx)**), retouché dans Excel, se réimporte tel quel. Toutes ses colonnes sont reconnues, sauf « Dernier contact », « Création » et « Système source », calculées par Octopus-ERP. Les **Rôles** (Types) et les **Formations d'intérêt** sont ajoutés à ceux de la fiche, jamais retirés ; une formation inconnue du catalogue est signalée. La **Base légale** est reprise. L'annulation d'un import ne retire pas ces ajouts sur une fiche qui existait déjà.

Une fois le type choisi, **Télécharger le modèle Excel** fournit un classeur prêt à remplir : l'onglet **Données** porte les colonnes attendues (reconnues automatiquement à l'étape suivante) et une **ligne d'exemple fictive** marquée « Exemple - à supprimer » (si vous la laissez, elle est ignorée à l'import, motif « Ligne d'exemple du modèle ignorée ») ; l'onglet **Listes** donne les valeurs actives de vos listes (origines, DAS, secteurs…).

Choisissez ce que contient votre fichier :

- **Entreprises** : une ligne par entreprise ;
- **Personnes** : une ligne par personne. Quand la ligne nomme une entreprise (colonne **Entreprises** de l'export), la personne y est rattachée comme interlocuteur avec sa **Fonction** et ses coordonnées pro. L'entreprise est retrouvée par son nom exact s'il est unique, sinon créée. Si plusieurs entreprises sont séparées par `;`, seule la première est rattachée et les autres sont signalées. La colonne **Type** (« Particulier », « Interlocuteur ») règle le particulier ;
- **Interlocuteurs (personne et entreprise)** : une ligne par interlocuteur, la personne et son entreprise sont créées ensemble et reliées ;
- **Historique d'échanges (notes)** : échanges passés (appels, rendez-vous…) rattachés à une fiche déjà présente, retrouvée par SIRET, e-mail ou identifiant source ;
- **Catalogue de formations** (gestionnaires du catalogue) : une ligne par formation (intitulé et DAS obligatoires ; code, durées, public, prérequis, tarifs, financements séparés par `,` ou `;`, active, identifiant source). Une formation est retrouvée par son identifiant source, puis par son code ; **Mettre à jour la formation existante** remplace ses valeurs par celles du fichier (cellules vides exceptées) et ses financements par ceux du fichier.

Déposez le fichier (CSV avec séparateur `;`, `,` ou tabulation, en UTF-8 ou en Windows-1252 comme l'export Excel français : l'encodage et le séparateur sont reconnus tout seuls ; si le fichier est mal lu, ouvrez « Le fichier est mal lu ? Options avancées »). Si vous avez déjà enregistré un **profil** pour ce type de fichier, choisissez-le : les colonnes seront associées d'avance. Puis **Continuer : associer les colonnes**.

### Étape 2 : Associer les colonnes

Pour chaque colonne du fichier, indiquez le champ d'Octopus-ERP correspondant, ou **Ignorer**. L'écran propose les associations et indique sous chaque liste pourquoi (le texte disparaît dès que vous changez la valeur) :

- **Proposé : choix précédent** : l'organisme a déjà associé (ou ignoré) une colonne de même titre pour ce type d'import ; seuls les choix délibérés sont mémorisés à la validation (un champ choisi ou changé, une proposition d'après l'en-tête gardée, une proposition remplacée par **Ignorer**), jamais une proposition d'après le contenu laissée telle quelle ni une colonne laissée sur **Ignorer** sans proposition ; ce choix passe avant tout le reste ;
- **Proposé d'après l'en-tête** : le titre est celui d'un champ ou un synonyme connu, ou il s'en approche (« Tél portable contact » → Mobile, « CP » → Code postal, « Raison sociale client » → Raison sociale ; les abréviations courantes sont comprises, les petits mots comme « de », « client », « contact » ignorés) ;
- **Proposé d'après le contenu** : au moins 3 cellules remplies parmi les 50 premières lignes non vides, dont 80 % ont la forme attendue (e-mail, mobile ou téléphone français - y compris sans le 0 initial retiré par Excel -, code postal, SIRET valide, date de l'échange pour les notes, site web, civilité). Une colonne de dates n'est jamais proposée comme date de naissance d'après son contenu. Les valeurs ne sont lues que pour cette proposition, jamais conservées.

Chaque champ n'est proposé qu'une fois, à la colonne la plus sûre ; une colonne qui ressemble autant à deux champs reste sur **Ignorer**. Un profil choisi au dépôt, ou une association déjà enregistrée pour ce fichier, est repris tel quel, sans proposition. L'écran indique les **champs obligatoires** manquants et prévient si une colonne est vide dans les 5 premières lignes. Vous pouvez enregistrer l'association sous un nom de **profil** : au prochain fichier du même format, les colonnes seront déjà associées. Puis **Continuer : analyser le fichier**.

### Étape 3 : Associer les valeurs (si besoin)

Quand le fichier contient des valeurs inconnues (un secteur, un DAS, un statut, un responsable qui n'existent pas encore), l'écran **Associer les valeurs** vous demande pour chacune de :

- **l'associer à une valeur existante** de la liste, ou à un statut, ou à un utilisateur ;
- **la créer** comme nouvelle valeur de la liste (**Créer la valeur**, ou **Tout créer**) ;
- **laisser vide**.

### Étape 4 : Vérifier la simulation

Rien n'est encore écrit. La **simulation** annonce, pour votre fichier : les fiches qui seraient **créées** (Fiches créées), **mises à jour** (Fiches mises à jour), les lignes **ignorées** (Lignes ignorées) et les lignes **en erreur** (Lignes en erreur), avec le détail ligne par ligne. Lignes vides en fin de fichier : ignorées. SIRET abîmé par Excel (notation scientifique du type `7,32829E+13`) : la ligne est refusée avec un message clair, jamais devinée.

Choisissez **Que faire quand la fiche existe déjà ?** :

- **Ignorer la ligne** : la fiche existante n'est pas touchée ;
- **Compléter la fiche existante** : si la ligne correspond **à coup sûr** à une fiche (même SIRET, même e-mail ou téléphone, ou même nom dans la même ville), seuls ses champs **vides** sont remplis avec les valeurs du fichier ; rien de ce qui est déjà saisi n'est écrasé. Une ressemblance seulement possible est ignorée ;
- **Créer quand même** : une nouvelle fiche est créée (impossible si le SIRET existe déjà).

Quand une ligne porte un **identifiant source** déjà importé, c'est cette fiche qui est mise à jour, quelle que soit la stratégie.

L'import ne modifie que les fiches que vous pouvez vous-même modifier (votre périmètre « Créer et modifier » des fiches, par exemple « Ses fiches ») : une ligne qui correspond à une fiche existante hors de ce périmètre, ou une note destinée à une telle fiche, est **ignorée** avec le motif « Fiche existante hors de votre périmètre » ; la fiche n'est pas touchée et aucun doublon n'est créé.

### Étape 5 : Lancer l'import

**Lancer l'import**, puis confirmez. Une barre de progression suit l'avancement ; vous pouvez fermer la page et revenir plus tard dans **Imports**.

### Étape 6 : Rapport

Le **Rapport d'import** donne les totaux (fiches créées, mises à jour, ignorées, lignes en erreur) et un fichier **Télécharger le rapport (Excel)** avec le sort de chaque ligne et la raison des erreurs. Corrigez les lignes en erreur dans votre fichier et réimportez-le : les fiches déjà créées ne sont pas dupliquées.

### Abandonner un import

Tant qu'un import **n'a pas été lancé** (fichier déposé, simulation en cours ou import prêt), le bouton **Abandonner** (dans **Imports** et sur les écrans Colonnes, Valeurs et Simulation) le supprime **définitivement** après confirmation : fichier, correspondance et lignes disparaissent, l'import n'apparaît plus dans la liste, et aucune fiche n'est touchée. Seul l'auteur de l'import (ou qui voit tous les imports) peut l'abandonner. Une fois l'import lancé, il n'y a plus d'abandon : utilisez **Annuler l'import** ci-dessous. L'abandon est inscrit au journal d'audit (type de données, jamais le contenu du fichier).

### Annuler un import

Dans **Imports**, **Annuler l'import** ouvre une confirmation qui annonce combien de fiches seront supprimées. L'annulation :

- **supprime** (met à la corbeille) les fiches **créées** par cet import ;
- **conserve** une fiche créée par l'import si quelqu'un l'a **modifiée depuis**, si une note, un rattachement ou une pièce jointe y a été ajouté par ailleurs, ou si elle a été fusionnée. Ces fiches sont signalées dans le rapport ;
- **ne défait pas** les mises à jour : les fiches existantes que l'import avait complétées restent telles quelles ;
- pour un catalogue : supprime les formations créées, sauf celles modifiées depuis ou **utilisées** depuis par une opportunité ou un devis (signalées dans le rapport ; l'aperçu de la confirmation peut encore les compter). Réimporter ensuite le fichier crée de nouvelles formations.

Réimporter plus tard le même fichier peut restaurer les fiches mises à la corbeille par l'annulation, mais jamais celles que quelqu'un a supprimées volontairement.

L'historique des imports est conservé ; le fichier d'origine (et les valeurs brutes de ses lignes) est supprimé automatiquement au bout de 30 jours.

## 12. Exporter

Dans les listes **Entreprises**, **Personnes**, **Opportunités**, **Devis** et **Catalogue** (sur ordinateur), **Exporter (.xlsx)** télécharge un fichier Excel de **la liste telle qu'elle est filtrée**, avec les colonnes choisies dans **Colonnes**. Un contrôle préalable refuse l'export, avec un message, s'il dépasse la limite de lignes (50 000 par défaut) ou si vous exportez trop souvent. Chaque export est tracé dans le journal d'audit. Les valeurs commençant par `=`, `+`, `-` ou `@` sont neutralisées pour ne pas être exécutées par Excel. Les montants, probabilités et dates sont de vrais nombres et de vraies dates (affichés « 1 234,50 € » et « 20/12/2026 ») : Excel peut les additionner, les trier et les filtrer. Les autres colonnes (SIRET, téléphones…) restent du texte. Les exports des entreprises et des personnes proposent la colonne **Formations d'intérêt**. L'export des personnes propose aussi les colonnes **Système source**, **Identifiant source** (fiches importées) et **Base légale** (RGPD).

## 13. RGPD

Les données de personnes sont des données personnelles. Octopus-ERP aide à respecter la durée de conservation, le droit d'opposition et le droit d'accès.

### Sur la fiche d'une personne

La section **RGPD** de la fiche affiche :

- la **Base légale** du traitement (intérêt légitime par défaut ; consentement, contrat ou obligation légale) ;
- les **Consentements** par canal (e-mail, SMS, téléphone, prospection) : **Enregistrer un consentement** ajoute un choix daté (**Accordé** ou **Refusé ou retiré**) avec sa source. L'historique est conservé : un nouveau choix s'ajoute sans effacer les précédents ;
- **Opposition à la prospection** : enregistre que la personne ne veut plus être sollicitée ; une mention **Opposé à la prospection** apparaît sur la fiche, dans les listes et la recherche ;
- **Exporter ses données** : fichier contenant toutes les données qu'Octopus-ERP détient sur la personne, y compris ses opportunités, ses actions, ses devis, les **plaquettes** envoyées (date, plaquettes, état, adresse, objet, message) et ses **formations d'intérêt**, ses **inscriptions** (session, formation, dates, état, motif d'abandon, besoins d'adaptation), les **dossiers** dont elle est contractante ou contact et ses **candidatures** (droit d'accès). L'export étant toujours complet, il est réservé aux personnes qui voient tout l'organisme, y compris les dossiers, les sessions, les candidatures et leurs données sensibles ;
- **Anonymiser maintenant** : efface définitivement les données personnelles de la fiche (nom, coordonnées, notes, pièces jointes, formations d'intérêt, comptes rendus et lieux des actions, commentaire de perte des opportunités, destinataire et PDF archivé des devis, adresse, objet et message des plaquettes envoyées, besoins d'adaptation et notes de ses inscriptions, notes des financements qui la concernent et de ses dossiers de particulier, données personnelles, sensibles et fichiers de ses candidatures…). Ses inscriptions et ses dossiers restent (dates, états, montants : statistiques, bilan pédagogique et financier). Pour confirmer, tapez le nom de la personne. Seules des données statistiques (statut, DAS, rattachements, montants et étapes des opportunités, types et dates des actions) restent. **Cette opération est irréversible.**

> **Objet des opportunités d'un particulier** : il est **conservé** après l'anonymisation, pour les statistiques. S'il contient le nom de la personne, ce nom reste : ne mettez jamais de nom dans l'objet d'une opportunité.

### Durée de conservation

Une personne **sans relation contractuelle** (ni client, ni rattachée à une entreprise cliente) dont le **dernier contact** date de plus de **3 ans** (réglable de 1 à 10 ans, voir ci-dessous) est inscrite chaque nuit sur la liste **À anonymiser**. Elle y reste **30 jours**, puis est anonymisée automatiquement. Un nouveau contact (une note ou une action faite, par exemple) la retire de la liste.

### L'écran RGPD

L'écran **RGPD** (menu Qualité, réservé aux personnes ayant ce droit) présente :

- **Anonymisation prévue** : les personnes listées, leur dernier contact, la date d'inscription et la date d'anonymisation prévue. **Conserver** suspend l'anonymisation jusqu'à une date, avec un **motif** (formation en cours, litige…) ;
- **Durée de conservation en cours** : les personnes que vous avez choisi de conserver ;
- **Années après le dernier contact** : la durée de conservation de votre organisme, **Enregistrer** pour la modifier.

Chaque nuit où des personnes sont nouvellement listées, les responsables RGPD reçoivent un e-mail avec le nombre de personnes concernées (sans leurs noms).

## 13 bis. Chiffre d'affaires par DAS

Menu **Commercial > Chiffre d'affaires** (droit « Consulter le chiffre d'affaires »). Le tableau donne, pour la période choisie (**Mois**, **Trimestre** ou **Année**, flèches pour changer de période), le chiffre d'affaires HT de chaque DAS :

- **CA devis acceptés** : lignes des devis acceptés dans la période (date d'acceptation), par DAS de la ligne ;
- **CA opportunités gagnées sans devis** : montant des opportunités gagnées dans la période qui n'ont aucun devis accepté (une opportunité gagnée avec un devis accepté n'est jamais comptée deux fois) ;
- **Total**, **Objectif** et **Atteint** (barre et pourcentage). Sur la ligne Total, « Atteint » compare l'objectif au seul chiffre d'affaires des DAS **qui ont un objectif** (un DAS sans objectif ne gonfle pas le pourcentage) ; une phrase sous le tableau le rappelle quand certains DAS n'en ont pas. La carte « CA signé » de l'accueil fait de même.

Règles de calcul :

- une ligne de devis sans DAS compte pour le DAS de l'opportunité du devis ;
- les devis et les opportunités en corbeille ne comptent pas ;
- une opportunité gagnée ne compte que si elle n'a **aucun devis accepté** hors corbeille (sinon c'est le devis qui compte).

Cliquez sur un DAS pour ouvrir le détail (devis et opportunités, au centime, avec un lien vers chacun). Avec le droit « Gérer les objectifs de chiffre d'affaires », le bouton **Objectifs** fixe l'objectif de chaque DAS pour la période affichée (montant en euros, par exemple « 10 000 » ou « 10 000,50 » ; champ vide pour retirer l'objectif). L'objectif d'un trimestre n'est pas la somme de ses mois : chaque type de période a ses propres objectifs.

Avec le périmètre « Ses fiches », le tableau ne compte que vos devis et vos opportunités, sans objectif. L'accueil affiche la carte « CA signé » du mois dans votre périmètre.

**CA facturé.** Avec aussi le droit « Consulter les factures », le tableau ajoute la colonne **Facturé** : factures validées ou envoyées moins les avoirs validés, HT, émises dans la période (date d'émission), dans votre périmètre sur les factures. Une ligne de facture compte pour le DAS de sa ligne de dossier, sinon pour celui du dossier ; les factures sans dossier (factures libres, marchés) comptent dans le total de la colonne et une phrase sous le tableau donne leur montant « sans DAS ». Cliquez sur **Facturé** pour ouvrir la liste des factures émises sur la période. L'accueil affiche aussi la carte « CA facturé » du mois, et les tableaux de bord (vue Mois) la carte « CA facturé ».

## 13 bis 2. Partenaires : sous-traitants et revendeurs

Menu **Commercial > Partenaires** (droit « Consulter les partenaires »). Un partenaire est une entreprise du CRM dont un type d'organisation est marqué partenaire dans **Administration › Référentiels › Types d'organisation** : « Sous-traitant » (il réalise une formation que vous vendez) ou « Revendeur » (il vend une de vos formations).

**Formations partenaires** (onglet du même nom, périmètre « Tout l'organisme » du droit « Gérer les partenaires ») : nom, partenaire, sens, prix de vente HT par jour, par stagiaire ou au forfait (liste « Unités de prix des partenaires »), part du partenaire en **pourcentage** du prix ou en **montant par unité**, DAS. En revente, choisissez **qui facture le client** : le revendeur ou l'organisme. Une formation déjà utilisée par un mouvement est archivée au lieu d'être supprimée ; avec le droit « Supprimer les formations partenaires », la corbeille propose aussi de la supprimer avec ses mouvements, sur justification (colonne `deletion_reason`, journal `crm.partners.offer_deleted`, justification masquée) ; modifier une formation ne change pas les mouvements déjà saisis.

**Mouvements** : une vente réalisée avec un partenaire. Choisissez la formation (prix et part se pré-remplissent, modifiables), le client (entreprise ou particulier, obligatoire en sous-traitance), la date de la formation, la quantité et les frais annexes HT (déplacement, salle, supports, repas). La marge prévue s'affiche pendant la saisie. Calculs :

- **Marge (CA de l'organisme)** = prix de vente − part du partenaire − frais ;
- **Taux de marque** = marge ÷ prix de vente ;
- **Taux de marge** = marge ÷ (part du partenaire + frais).

Exemple : 1 500 € vendus, 900 € de sous-traitant, 100 € de frais → marge 500 €, taux de marque 33,3 %, taux de marge 50 %.

**Saisir le réel** remplace la part prévue par la part réelle : le montant de la facture du sous-traitant, la commission versée (revente facturée par l'organisme) ou le **montant reçu du revendeur** (revente facturée par le revendeur : la commission réelle = prix de vente − montant reçu ; un montant reçu supérieur au prix est refusé). Champ vide : retour au prévu. La marge passe alors de « Prévue » à « Réelle ».

Filtres : période (date de la formation), sens, partenaire, formation, DAS ; les totaux suivent les filtres. **Exporter** produit le fichier Excel des mouvements (droit « Exporter »). Périmètre : « Tout l'organisme », « Ses DAS » (DAS du mouvement) ou « Ses fiches » (mouvements dont vous êtes responsable).

**Tableaux de bord.** La vue Mois des tableaux de bord affiche la carte **CA partenaires** (marge de la période, par partenaire, avec la part facturée par l'organisme et celle facturée par les partenaires) ; l'accueil affiche la carte « CA partenaires » du mois ; la fiche d'un partenaire a un onglet **Partenaire** (ses formations et leur marge sur 12 mois). Cette marge **ne s'ajoute pas au CA signé** : une sous-traitance liée à un devis accepté y compte déjà pour son prix complet.

RGPD : à l'anonymisation d'une personne, ses mouvements gardent leurs montants mais perdent leurs notes ; une fusion de fiches reporte les mouvements et les formations partenaires sur la fiche gardée.

## 13 ter. Tableaux de bord, rappels et besoins futurs (lot 1e)

**Tableaux de bord** (menu Commercial › Tableaux de bord, droit « **Consulter les tableaux de bord** », réglable dans
Administration › Rôles et droits ; accordé par défaut aux rôles qui voient le CRM, jamais au formateur ; lien aussi sur
l'accueil). Deux vues, mêmes filtres (période : cette semaine, semaine dernière, ce mois, mois dernier, ce trimestre,
cette année ou dates libres ; DAS ; cible entreprises / particuliers ; commercial) :

- **Semaine** (réunion commerciale) : appels faits, rendez-vous fixés, rendez-vous faits, taux de réponse, actions à faire,
  suivis à venir, nouveaux leads, pipeline pondéré, opportunités à clôturer, devis envoyés et acceptés ;
- **Mois / direction** : CA signé par DAS et objectifs, taux de conversion, CA prévisionnel, durée du cycle de vente
  (moyenne et médiane), formations vendues, entreprises / particuliers, origine des leads, motifs de perte, taux de
  rétention (clients ayant au moins deux dossiers sur la fenêtre glissante) et réachats ; les cartes d'actions de la vue
  Semaine (actions à faire, rendez-vous faits, suivis à venir) y figurent aussi, sur le mois choisi.

Chaque carte montre sa **formule**, la valeur de la **période précédente** et l'écart, et « Voir le détail » ouvre la liste
qui la compose. Chaque carte suit le périmètre de son droit : un commercial sur « ses fiches » ne compte que les siennes.
« CA signé » suit la règle de l'écran Chiffre d'affaires (devis accepté, sinon opportunité gagnée sans devis, jamais deux
fois). Le taux de réponse compte les appels dont le résultat est marqué « Compte comme joint » (Administration ›
Référentiels › Résultats d'action ; « Réussi » par défaut). Un lead est une fiche dont une opportunité atteint pour la
première fois l'étape choisie dans les réglages du CRM (« Contacté » par défaut). Exports : **Excel (CSV)** et **PDF**
(droits « Consulter les tableaux de bord » et « Exporter vers Excel », journalisés). Le filtre DAS ne s'applique pas aux cartes d'actions (une action n'a pas de DAS).
**Actions à faire** compte les actions non faites dont l'échéance est dépassée ou tombe dans la période ; **Rendez-vous
faits**, les actions d'un type dont le champ Planning commercial vaut « Rendez-vous » (Administration › Référentiels) faites dans
la période ; **Suivis à venir**, les relances non faites (tout type sauf rendez-vous) prévues de demain à la fin de la
période (zéro pour une période passée). Dans **Mois / direction** seulement, **Actions faites** compte les actions
réalisées dans la période, tous types confondus. « Voir le détail » d'**Actions faites** et de **Rendez-vous faits** ouvre
la liste de ces actions (date, type, objet, fiche, résultat, responsable), avec les filtres du tableau de bord ; de même,
dans **Semaine**, pour **Appels faits** (date de réalisation) et **Rendez-vous fixés** (date de création, avec la date
prévue du rendez-vous). Les actions d'une fiche ou d'une opportunité à la corbeille ne comptent pas.

**Rappels de réactivation** : chaque matin, une action « Appel » est créée **6 et 12 mois** (réglables, Administration ›
Réglages du CRM) après la fin d'un dossier, sur la fiche du client (l'entreprise, ou le particulier), pour le **responsable
de la fiche** (à défaut, celui du dossier). Aucun rappel si le client a déjà une opportunité ouverte ou un dossier plus
récent ; jamais deux fois le même rappel. Le **suivi formateur** à 3 mois est décrit dans `sessions.md` § 11.

**Besoins futurs** : carte de la fiche entreprise ou personne, texte libre (2000 caractères) avec la date et l'auteur de
la dernière mise à jour ; modifiable avec le droit de modifier la fiche ; effacé par l'anonymisation d'une personne et
présent dans son export RGPD.

## 14. Utilisateurs et droits (administrateur)

Le menu **Administration › Utilisateurs** permet à l'administrateur de l'organisme d'**inviter** des collègues, de **changer leur rôle**, de **désactiver** / **réactiver** un compte, de **renvoyer** ou **révoquer** une invitation et d'attribuer les **DAS suivis** à un Responsable de DAS. Un organisme garde toujours au moins un administrateur actif. L'administrateur règle aussi les **droits par domaine et leur périmètre** (« Ses fiches », « Ses DAS », « Tout l'organisme ») et crée des **rôles personnalisés** dans **Administration › Rôles et droits** ; tout est détaillé dans `admin.md` (§ 10). Avec « Ses fiches », vous ne voyez et ne modifiez que les fiches, opportunités et actions dont vous êtes le responsable ou le créateur.
