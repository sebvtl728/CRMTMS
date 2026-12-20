# Livrets : saisie depuis la séance et visa groupé - conception

Date : 2026-12-20. Statut : **validée par l’utilisateur le 2026-12-20** (choix du § 12 compris). Suite de `2026-12-20-livrets-modeles-design.md` (modèles et ouverture signée, étape 1 codée) et de `2026-11-30-livrets-centre-entreprise-stage-design.md`, qui reste l'autorité pour le socle (pages, liens, signatures, visas).

## 1. Intention

Le formateur remplit aujourd'hui les livrets **un par un** : quatre champs d'observations par mois et par stagiaire, une grille cotée ligne à ligne, un visa par livret. Pour 12 apprentis : 12 livrets à ouvrir, jusqu'à 48 champs par mois. Le but : qu'il remplisse le livret de **tout le groupe** en quelques gestes, au moment où il note les présences, et qu'il **vise le mois en une fois**.

## 2. Décisions de l'utilisateur

- Le parcours actuel du formateur n'est pas assez fluide (2026-12-20).
- Saisie **depuis la séance**, plus **visa groupé** en fin de mois : proposition acceptée le 2026-12-20.
- Deux garde-fous acceptés avec elle : une cote de groupe ne remplace jamais une cote existante sans confirmation ; un mois signé ou visé ne change plus.
- Le livret s'ouvre **dès la création du dossier**, sans attendre l'inscription à une session (recommandation présentée avec cette conception).
- Principe déjà acquis : zéro papier.

Le reste est une proposition ; les choix qui engagent l'organisme sont au § 12.

## 3. Approches

| Approche | Pour | Contre |
|---|---|---|
| **A. Depuis la séance, visa groupé (retenue)** | Saisie à chaud, travail écrit une fois, trace datée | Un écran et deux tables de plus |
| B. Page « Mon groupe » par mois | Plus simple à construire | Le formateur doit se souvenir de quatre semaines |
| C. Copier un texte vers plusieurs livrets | Très peu de code | Garde 12 livrets séparés, aucun lien avec la séance |

## 4. L'écran « Séance »

**Mon planning** › clic sur une séance. La fenêtre des présences devient une **page**, pensée d'abord pour le téléphone, avec deux blocs : les présences (composant existant, inchangé) puis le livret.

```
Commis de cuisine · jeudi 14 janvier, 9 h - 12 h 30
Présences : 11 présents, 1 absent                     [Modifier]

Livret du groupe                                 Enregistré à 12:31
Travail réalisé
[ Entrées froides : taillages, vinaigrettes, dressage           ]
[Reprendre la séance précédente]

Compétences vues                                        [Choisir]
 Préparer les entrées froides      Tout le groupe : [A] [ECA] [NA]
   Léa D.       A  [ECA]  NA
   Noé L.      [A]  ECA   NA
   Inès P.     absente
   > Détailler les savoir-faire

Observations (facultatif)
   Léa D.      [ + Ajouter ]
```

- **Travail réalisé** : un texte par séance (2 000 caractères), commun au groupe. « Reprendre la séance précédente » recopie le texte et les compétences de la dernière séance documentée du même module, utile pour une journée en deux demi-séances.
- **Compétences vues** : choisies dans la grille de la formation de la session ; celles de la dernière séance documentée du module sont proposées en tête de liste, jamais cochées d'office.
- **Cotes** : § 5. **Observation** : un texte court par stagiaire (500 caractères), facultatif.
- **Enregistrement** au fil de la saisie, avec l'heure du dernier enregistrement. Sans réseau, le texte reste à l'écran et un message propose de réessayer. Deux personnes sur la même séance : la seconde est prévenue, rien n'est écrasé en silence.
- **Quand** : le jour même ou après, jamais pour une séance future ni annulée. Un mois de présences clôturé n'empêche pas de compléter le livret.
- **Sans livret** : le bloc n'apparaît que si au moins un stagiaire attendu a une partie centre. Les autres stagiaires n'y figurent pas.
- **Présences non saisies** : on peut écrire le travail, mais les cotes attendent les présences. Le bloc le dit et y renvoie.

Dans **Mon planning**, une séance passée dont le livret est vide porte la mention « Livret à compléter ». Les gestionnaires ouvrent la même page depuis la séance (planning, onglet Présences de la session).

**Qui peut saisir** : il faut atteindre la séance avec le droit « Saisir les présences » **et** avoir « Suivre les livrets ». Un formateur saisit pour toutes les personnes attendues à **sa** séance, y compris un stagiaire en rattrapage venu d'une autre session. Pour ce dernier, le droit se limite à la page Séance : son livret complet reste fermé au formateur. Pour les autres périmètres, une personne dont le livret est hors périmètre est affichée sans saisie.

## 5. La cote par compétence

Le livret commis de cuisine compte 8 compétences et environ 400 savoir-faire. Cette étape reprend la cotation par compétence du § 8 de la conception précédente, côté **centre** :

- on cote la **compétence** (A, ECA, NA) ; **Détailler** ouvre ses savoir-faire, facultatifs ;
- la cote d'une compétence est saisie, jamais calculée ; les cotes déjà données par savoir-faire sont gardées dans le détail ;
- **Tout le groupe** cote les présents (complets ou partiels) qui n'ont pas encore de cote. S'il en existe de différentes, une question les nomme : « Léa et Noé sont déjà en ECA. Passer aussi en A ? » **Garder** / **Remplacer** ;
- un absent n'est pas coté par le groupe ; il reste cotable à la main dans son livret, par qui y a accès ;
- un stagiaire dont la formation n'a pas cette compétence (autre titre, rattrapage) n'est pas proposé ;
- la cote est la **cote actuelle** de la grille, comme aujourd'hui : la séance garde les compétences vues, le journal d'audit garde les changements de cote.

La grille du livret individuel prend la même forme. Côté entreprise et stage, le tuteur continue de coter par savoir-faire jusqu'à l'espace « Mon livret » ; sa colonne reste vide sur la ligne de la compétence.

## 6. Ce que devient le livret individuel

Chaque mois de la partie centre affiche ses **séances**, sans recopie :

| Date | Module | Travail réalisé | Observation |
|---|---|---|---|
| 14/01 matin | Cuisine | Entrées froides : taillages… | Bonne organisation |
| 15/01 | Hygiène | *Absent* | |

- Le travail n'est porté qu'aux **présents** (complets ou partiels). Un absent voit « Absent », **sans motif**. Tant que la présence n'est pas saisie, la ligne n'apparaît qu'au formateur, avec « Présence à saisir ».
- La lecture est faite à partir des séances et présences du moment : corriger une présence corrige le livret, tant que le mois n'est pas figé.
- Les quatre champs d'**observations** par semaine restent, repliés sous « Observation libre », et ouverts s'ils sont déjà remplis. Rien n'est perdu ni converti.
- **Travail de l'apprenant** : ses quatre champs deviennent facultatifs et s'intitulent « Ce que je veux ajouter ». Il relit les séances, complète s'il le souhaite, puis signe. On ne met jamais le texte du formateur à sa place.
- Même contenu sur sa page en ligne et dans les PDF. Une séance annulée ou supprimée n'y figure pas. Le PDF imprime les séances par date, puis les textes libres s'il y en a.
- Le **tuteur** ne voit toujours pas la partie centre par son lien.

Sous le champ d'observation, une phrase rappelle : « Lue par l'apprenti et imprimée dans son livret. Ne notez rien sur la santé ou la vie privée. »

## 7. Signature et gel

- La **première** signature de l'apprenant (en ligne, sur place ou papier) ou le visa **fige** le mois pour lui : une copie exacte des lignes **complètes** est gardée sur sa page. Une ligne est complète quand la présence est saisie et, s'il était présent, le travail renseigné. Écran et PDF lisent alors la copie. Modifier ensuite la séance change le livret des autres, pas le sien ; l'écran Séance le signale (« Déjà signé : Léa »).
- Une ligne **incomplète** à la signature est montrée à l'apprenant (« À compléter par le formateur ») mais n'est pas couverte. Complétée ensuite, elle apparaît dans un bloc « Ajouté après la signature », comme les séances suivantes s'il a signé avant la fin du mois. L'écran prévient : « 3 séances de janvier ne seront pas couvertes. » Le visa fige ce bloc à son tour.
- Le **visa** n'est possible qu'après la dernière séance du mois. Les visas déjà donnés restent valables. Une fois le mois visé, plus rien ne s'écrit pour cette personne : l'écran Séance dit « Mois visé : retirez d'abord le visa ».
- Une séance **déplacée** vers un mois visé est signalée « Hors visa » au centre et n'est pas imprimée, jusqu'à ce que le visa soit retiré puis redonné.
- **Retirer le visa** rouvre ce que l'apprenant n'a pas signé ; la partie signée ne change jamais.
- Signature en ligne : la page envoie l'empreinte de ce qui est affiché. Si le formateur a modifié le mois entre-temps, la signature est refusée et la page se recharge.
- La signature d'un mois déjà signé avant cette version reste telle quelle, sans lignes de séances.
- Les **cotes** ne sont pas liées à un mois : elles restent modifiables, comme aujourd'hui.

## 8. Le visa groupé

**Livrets** › filtre par session › **Viser le mois** (lien aussi depuis Mon planning quand un mois est terminé).

```
Commis de cuisine · janvier 2027                    [Viser les 10 prêts]
              Séances     Apprenti          Visa
 Léa D.       8 / 8       Signé le 31/01    Prêt
 Noé L.       8 / 8       À signer          [Faire signer]
 Inès P.      6 / 8       Signé en ligne    2 séances à compléter
```

- Un livret est **prêt** quand la dernière séance du mois est passée, que l'apprenant a signé et que toutes ses lignes sont complètes (§ 7). Une absence saisie compte comme complète ; une présence non saisie bloque. Les lignes complétées après la signature comptent aussi. « Viser les prêts » ne vise que ceux-là et dit combien.
- Les autres se visent un par un, après une confirmation qui dit ce qui manque.
- **Faire signer à la suite** : sur une tablette, l'écran passe d'un apprenant au suivant ; chacun relit **son** mois, signe, puis rend la tablette. Entre deux, l'écran n'affiche que « Passer à Noé », jamais le contenu du précédent.
- Une séance donnée par un **autre** formateur compte dans « à compléter », avec son nom ; on ne la remplit pas à sa place.
- Le visa porte le nom de qui vise et la date, comme aujourd'hui. Qui peut viser un livret aujourd'hui peut le viser ici.
- **Sans contrat d'alternance**, la partie centre se signe sur place ou sur papier, comme aujourd'hui. Aucun nouveau lien en ligne dans cette étape.
- Seule la partie **centre** est visée ici. Les pages entreprise gardent leur visa actuel.

## 9. Ouvrir le livret dès le dossier

Aujourd'hui, un livret n'existe que si l'apprenti est inscrit à une session. Un **contrat d'alternance** avec un dossier suffira : le livret apparaît dans la liste (« Pas encore inscrit »), avec l'onglet **Ouverture** et la partie entreprise. L'apprenti signe ses engagements avant le premier cours.

- Visible selon le **dossier** : « Ses fiches » (responsable ou créateur), « Ses DAS » (DAS du dossier), « Tout ». Après l'inscription, ces accès demeurent et s'ajoutent à ceux de la session : personne ne perd un livret le jour de l'inscription. Le libellé du droit est mis à jour. Un formateur le voit quand l'apprenti rejoint une session où il a une séance.
- Le modèle est celui de la formation du contrat. Un dossier annulé ou à la corbeille n'ouvre rien ; un livret déjà ouvert reste lisible.
- Aucun envoi automatique : le centre décide quand envoyer l'ouverture. « À traiter » compte aussi ces livrets (ouverture en retard, mois d'entreprise à viser).
- Conséquence technique : l'accès aux livrets part aujourd'hui des inscriptions. Il faut l'élargir pour tous ses lecteurs (liste, À traiter, alertes, Mes apprenants), avec une seule règle.

## 10. Cadre technique

- Module `Sessions`, dossier `Booklets/Journal`. Tables métier avec `tenant_id`, RLS, audit et dictionnaire de données :
  - `seance_journals` : une ligne par séance (`seance_id` unique), texte, clés des compétences vues, auteur ;
  - `seance_observations` : une ligne par séance, dossier et personne, texte ;
  - `follow_up_pages` gagne la **copie figée** des séances (contenu et empreinte).
- **Cote de compétence** : même table `follow_up_evaluations`, clé propre au chemin « activité | compétence », distincte des clés de savoir-faire ; elle ne compte pas comme orpheline.
- **Une seule lecture** du mois (séances, présences, textes, copie figée), partagée par l'écran individuel, la page en ligne, les PDF et le visa groupé. `IndividualPlanning` reste la seule source de « qui est attendu ».
- Tous les écrivains prennent les verrous dans le même ordre : séance, puis page. Visa groupé : une transaction par livret ; un échec n'annule pas les autres et il est nommé.
- Une séance qui a un journal ou une observation ne se supprime pas (même règle que les présences) ; l'annuler garde le texte sans l'imprimer.
- Textes personnels hors du journal d'audit en clair ; anonymisation, export RGPD et fusion de fiches couvrent observations et copies figées. Le travail réalisé est un texte de groupe : à l'anonymisation il reste sur la séance, et disparaît de la copie figée de la personne.
- Nombre de requêtes borné pour la page Séance et le visa groupé, quel que soit l'effectif.
- Accessibilité et `DESIGN.md` : cibles tactiles suffisantes, sélection non portée par la seule couleur, cotes utilisables au clavier.

## 11. Découpage

La saisie depuis la séance passe **avant** l'espace « Mon livret ».

1. Modèles et ouverture : codés, sur la branche locale.
2. **Cette conception**, en trois livraisons utilisables seules : (a) livret dès le dossier ; (b) écran Séance, cote par compétence, livret individuel, gel et PDF ; (c) visa groupé et signatures à la suite.
3. Espace « Mon livret » de l'apprenti et du tuteur, cote par compétence côté entreprise, commentaires par activité.
4. Assiduité, accompagnement, clôture.

## 12. Choix à confirmer par l'organisme

1. Remplir le livret n'est **pas obligatoire** pour valider les présences : simple rappel « Livret à compléter ».
2. L'apprenti **lit** les observations du formateur avant de signer. Aujourd'hui, sa page en ligne ne les montre pas, alors que le PDF les imprime.
3. Un livret est « prêt » seulement si l'apprenti a signé ; le visa individuel reste possible sans sa signature.

## 13. Hors périmètre

- Historique des cotes séance par séance affiché à l'écran.
- Photos ou fichiers joints au travail réalisé.
- Saisie sans réseau, avec synchronisation ultérieure.
- Programme de formation préparé à l'avance et lié aux modules.

## 14. Points de vigilance

- Séance **déplacée** vers un mois signé : elle y apparaît comme ajout après la signature, jamais dans la partie signée.
- Séance à cheval entre deux sessions (rattrapage) : le travail va dans le livret de l'inscription d'origine.
- Personne inscrite à **deux sessions** du même dossier : ses séances sont réunies dans un seul mois.
- Changement de formateur : l'ancien ne peut plus modifier la séance ; ce qu'il a écrit reste.
