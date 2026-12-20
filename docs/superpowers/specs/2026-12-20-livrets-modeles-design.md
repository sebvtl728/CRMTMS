# Livrets : un modèle par formation, ouverture signée, espace personnel - conception

Date : 2026-12-20. Statut : **validée par l'utilisateur le 2026-12-20**. Suite de `2026-11-30-livrets-centre-entreprise-stage-design.md`, qui reste l'autorité pour le socle (pages, liens, signatures, visas, visites).

## 1. Intention

Le livret d'apprentissage de CAP FORMATION est un document Word par titre professionnel (exemple étudié : commis de cuisine). Octopus-ERP en couvre déjà une grande partie, avec une trame unique. Le but : que chaque formation ait **son** livret, que ce qui est connu de l'apprenti y soit **déjà saisi**, que tout se **remplisse et se signe en ligne**, sans impression, et que le **PDF** reste disponible à tout moment comme archive.

## 2. Décisions de l'utilisateur

- Un **modèle de livret par formation** (2026-12-20), et non une trame unique.
- Remplir et signer sans sortir le document ; un export PDF malgré tout.
- Principe déjà acquis : zéro papier, le PDF est une archive, pas un formulaire.

Tout le reste de ce document est une proposition ; les choix qui engagent l'organisme sont repris au § 13.

## 3. Ce qui existe et ce qui manque

| Partie du livret Word | Aujourd'hui | À faire |
|---|---|---|
| Couverture, partenaires, planning | Prérempli depuis la candidature, le contrat et les séances | Logos et présentation du modèle |
| Équipe pédagogique | Une seule pour l'organisme | Une par modèle |
| Parcours individualisé | Modules, durées, dispenses | Familles de modules (blocs disciplinaires, transversaux, remise à niveau) |
| Statut, règlements, textes | PDF annexés, les mêmes pour tous | Textes ou PDF par modèle |
| Prise de connaissance et engagements | Rien | Ouverture signée (§ 6) |
| Suivi mensuel, représentant légal, visa | Complet | Accès par l'espace personnel (§ 7) |
| Grille A / ECA / NA | Savoir-faire par savoir-faire | Cotation par compétence, commentaires (§ 8) |
| Retards et départs anticipés | Centre : émargement seulement | Côté entreprise (§ 9) |
| Accompagnement (OP, P, S, PRO) | Rien | Relevé réservé au centre (§ 10) |
| Visites | Complet, signées sur place | Rien |

## 4. Approches

- **A. Modèle par formation sur le socle actuel (retenue).** Chaque titre a ses parties et ses textes ; pages, signatures et visites déjà saisies ne bougent pas. Coût : préparer un modèle par titre, réduit par la duplication.
- **B. Trame unique complétée.** Plus courte à livrer, mais la même équipe et les mêmes textes partout. Écartée par l'utilisateur.
- **C. Remplir le Word ou un PDF en ligne.** Fidèle à la mise en page, mais les données sont à ressaisir, sans suivi, relances ni lecture sur téléphone. Écartée.

## 5. Le modèle de livret

**Écran** : Formation › **Modèles de livret** (remplace « Réglages du livret », droit existant `admissions.settings`). Liste des modèles, avec les formations reliées ; **Nouveau**, **Dupliquer**, **Aperçu PDF** (données fictives), **Archiver**.

Un modèle contient :

- un nom, le titre de couverture, les logos supplémentaires (Europe, Région…) et le mot de la direction ;
- l'**équipe** (rôle, nom, téléphone, e-mail) ; les formateurs des séances s'ajoutent toujours seuls ;
- une **liste ordonnée de parties**, chacune avec un titre, une position et un interrupteur :

| Type | Contenu | Qui la voit |
|---|---|---|
| Texte | Texte mis en forme simple, avec champs (`{apprenti}`, `{entreprise}`, `{formation}`…) | Tous |
| Document PDF | Annexe insérée telle quelle | Tous |
| Partenaires, Équipe, Parcours, Planning | Rempli par Octopus-ERP | Tous |
| Engagement | Texte à signer et signataires demandés (§ 6) | Tous |
| Suivi mensuel, Grille, Visites, Assiduité | Pages du socle | Règles actuelles |

L'accompagnement n'est pas une partie du modèle : il ne sort jamais dans le livret (§ 10).

Une formation a **un** modèle au plus, un modèle sert à plusieurs formations. Sans modèle, la formation utilise le modèle **par défaut**, créé à la mise à jour depuis les réglages actuels (équipe, mot de la direction, annexes) : **aucun livret existant ne change d'aspect**.

**La grille reste dans le catalogue** (fiche formation, section « Compétences »). Le collage depuis Word est assoupli : « ACTIVITE TYPE 1 : … » et « COMPETENCE 1 : … » sont reconnus, une ligne sans tiret devient un savoir-faire, et un aperçu montre ce qui a été compris et les lignes en double avant d'enregistrer.

**Texte figé.** À l'ouverture d'un livret, les parties du modèle sont **copiées** dans ce livret. Modifier le modèle ne change que les livrets ouverts ensuite ; **Reprendre le modèle à jour** reste possible tant que personne n'a signé l'ouverture.

## 6. L'ouverture signée

Le livret s'ouvre dès que le contrat et le dossier existent. Le centre voit une liste de contrôle (date de naissance, adresses, e-mails, tuteur, représentant légal d'un mineur) avec un lien vers la fiche à compléter, puis clique **Envoyer l'ouverture**.

Chaque signataire reçoit son lien et fait tout en une fois :

1. il **vérifie ses informations**, déjà remplies ; **Signaler une erreur** envoie une note au centre, qui corrige la fiche (il ne modifie pas lui-même le CRM) ;
2. il **lit** les documents et coche « J'ai lu et j'approuve » pour chacun ;
3. il **signe** une fois : code par e-mail, puis dessin. La signature couvre tous les engagements qui le concernent.

| Signataire | Signe |
|---|---|
| Apprenti | Règlements, engagement de l'apprenti |
| Représentant légal (mineur au jour de l'ouverture) | Engagement du représentant légal |
| Maître d'apprentissage | Prise de connaissance des règlements |
| Entreprise (dirigeant ou délégataire) | Engagement de l'entreprise |
| Centre | Visa d'ouverture, en dernier |

Si le maître d'apprentissage signe aussi pour l'entreprise, il reçoit **un seul** lien. Les liens partent ensemble : personne n'attend personne, sauf le visa du centre. Signature **sur place** possible sur l'écran du centre ; « Signé sur papier » reste le secours. Le cachet de l'entreprise est remplacé par le nom et la fonction du signataire.

Une fois toutes les signatures reçues, un **PDF d'ouverture** est archivé avec son empreinte sha256, et chacun en reçoit une copie. Rappels à 7 et 14 jours ; une ouverture incomplète 30 jours après le début du contrat apparaît dans **À traiter**. Le suivi mensuel n'est **jamais bloqué** par une ouverture incomplète.

## 7. L'espace « Mon livret »

Un lien durable par personne au lieu d'un lien par mois.

```
Mon livret · Commis de cuisine            Mois 4 sur 12
[!] Décembre : décrire mes travaux            [Compléter]
[ ] Grille : 3 compétences sur 8              [Continuer]
[✓] Engagements signés le 12/09               [Lire]
    Prochain passage au centre : 14 janvier   [Télécharger le PDF]
```

- **Apprenti** : travaux du mois, planning, visites, documents. **Tuteur** : observations, grille, retards ; s'il suit plusieurs apprentis, une seule page les liste. **Représentant légal** : lecture des pages entreprise et signatures demandées.
- **Accès** : le lien ouvre une page qui demande un **code par e-mail** ; l'appareil est reconnu 30 jours. Le lien seul ne montre donc rien. **Signer demande toujours un nouveau code**, comme aujourd'hui.
- **Durée** : jusqu'à 60 jours après la fin du contrat. Le centre peut fermer ou renvoyer un accès. Un tuteur remplacé perd l'accès à l'apprenti aussitôt.
- Les e-mails mensuels mènent à l'espace, sur la bonne page. Les **anciens liens** continuent de marcher.
- Pensé d'abord pour le téléphone ; enregistrement au fil de la frappe.

Les limites actuelles restent : le tuteur ne voit ni la page centre ni la candidature.

## 8. La grille, plus rapide

Le livret commis de cuisine compte **8 compétences et environ 400 lignes** à coter, dont beaucoup se répètent d'une compétence à l'autre.

- On cote d'abord la **compétence** (A, ECA, NA). **Détailler** ouvre ses savoir-faire, facultatifs.
- La cote d'une compétence est **saisie**, jamais calculée ; si un détail la contredit, un simple repère le montre.
- **Commentaire** du centre et de l'entreprise pour chaque activité type.
- Les cotes déjà saisies par savoir-faire sont gardées et affichées dans le détail.
- Le PDF imprime les compétences, les savoir-faire cotés et les commentaires. Une option imprime tous les savoir-faire.

## 9. L'assiduité

- **Centre** : absences et présences partielles, avec leur durée, lues dans les présences, sans ressaisie. Les présences ne distinguent pas un retard d'un départ anticipé : le livret affiche « Présence partielle ».
- **Entreprise** : le tuteur (ou le centre pour lui) note une date, un type et une durée. La signature mensuelle du tuteur couvre les lignes du mois ; elles ne se modifient plus ensuite.

## 10. L'accompagnement

Le tableau Word range dans un même document des sujets de **santé**, de **handicap** et de **situation familiale**, alors que l'employeur consulte le livret. Dans Octopus-ERP :

- le relevé est **réservé au centre**, avec un droit séparé (« Suivre l'accompagnement », à périmètre ; accordé par défaut à l'administrateur seulement) ;
- une ligne : date, durée, thèmes, personne qui a accompagné ; signatures de l'apprenti et du formateur, sur place ;
- les thèmes sont un **référentiel** de l'organisme ; **aucun champ libre**, pour ne pas y écrire de détail médical ;
- les thèmes sont **chiffrés** ; les consultations du relevé sont journalisées ;
- il **n'est ni visible du tuteur, ni imprimé** dans le livret ; un PDF à part est réservé aux personnes ayant ce droit.

## 11. Le PDF

- Mise en page du modèle, logos, sommaire et pagination ; seulement ce qui est saisi, aucune ligne vierge.
- **Version complète** (centre) et **version entreprise** (sans les pages centre), à tout moment.
- **Clôture** : après la fin du contrat, le centre clique **Clôturer le livret**. Octopus-ERP montre ce qui manque, demande un motif s'il reste des pages non signées, puis archive le PDF final avec son empreinte. Un livret clos est en lecture seule ; **Rouvrir** demande un motif, journalisé, et garde l'ancienne archive.

## 12. Cadre technique

- **Module** : Sessions (`Booklets/`). Admissions continue de fournir contrat, partenaires et dispenses par `Sessions\Public`. Les réglages actuels du livret sont repris par `Sessions`.
- **Tables nouvelles** (toutes : `tenant_id`, RLS, `BelongsToTenant`, audit) : `follow_up_templates` (parties en jsonb validé), `follow_up_template_trainings` (une formation, un modèle), `follow_up_booklets` (un par dossier et personne : copie figée du modèle, ouverture, clôture, archives), `follow_up_commitments` (une signature d'ouverture par signataire, avec l'empreinte des textes lus), `follow_up_accesses` (espace personnel), `follow_up_comments`, `follow_up_delays`, `follow_up_supports`.
- **Réutilisé tel quel** : pages, visites, visas, `LinkSigning` (code, dessin), chaîne des signataires, `PdfRenderer`, automatismes.
- **Textes** : jamais de HTML saisi ; mise en forme simple convertie et échappée par le serveur.
- **Jetons et codes** : sha256 du jeton seul, code HMAC de 10 minutes, 5 essais, même réponse pour tout lien invalide, limites par jeton et adresse ; appareil reconnu par un cookie signé, révoqué avec l'accès.
- **RGPD** : anonymisation, fusion et export étendus à chaque nouvelle table. Un PDF archivé signé est gardé comme preuve, selon la règle des documents émis.
- **Qualiopi** : l'ouverture signée et la clôture alimentent les preuves du livret (mesures 11 et 28 inchangées).

## 13. Choix à confirmer par l'organisme

1. **Entreprise** : l'engagement est signé par le dirigeant **ou** par le maître d'apprentissage s'il a délégation, au choix dans le contrat.
2. **Accompagnement** : jamais visible de l'employeur, contrairement au livret papier.
3. **Grille** : coter les 8 compétences suffit, le détail est facultatif.
4. **Textes** : à relire avant de créer le premier modèle. Le Word étudié cite un article L117-7 (ancienne numérotation), un règlement daté de 2017 et des montants de salaire à vérifier ; les numéros d'activités et de compétences diffèrent entre le parcours et les grilles. Octopus-ERP ne fournit pas de texte juridique.

## 14. Hors périmètre

- Reproduire à l'identique la mise en page Word, ou importer un Word entier.
- Comptes utilisateurs pour les apprentis et les tuteurs.
- Signature électronique avancée ou qualifiée : signature **simple** avec preuve, comme les conventions.
- Historique des cotes de la grille dans le temps (le journal d'audit garde les changements).
- Modèles pour les livrets de **stage** et de **centre** seuls : même mécanique, après l'essai sur l'apprentissage. Le modèle de données le permet dès le départ.

## 15. Découpage

1. **Modèles et ouverture** : modèles, reprise des réglages, collage de la grille, familles de modules, ouverture signée, PDF. Essai sur le commis de cuisine.
2. **Espace personnel et grille** : espace « Mon livret », cotation par compétence, commentaires.
3. **Assiduité, accompagnement, clôture.**

> **Ordre revu le 2026-12-20** : la saisie depuis la séance (`2026-12-20-livret-depuis-la-seance-design.md`) passe avant l'étape 2 et en reprend la cotation par compétence côté centre.

Chaque étape est livrable seule et laisse les livrets en cours utilisables.

## 16. Points de vigilance

- Une signature doit toujours pouvoir être rapprochée du **texte exact** signé, même si le modèle a changé.
- Deux personnes avec la **même adresse e-mail** (parent et apprenti) : deux accès distincts, jamais confondus.
- Apprenti devenu **majeur** en cours de contrat : la règle du mois s'applique, l'ouverture signée reste valable.
- **Rupture** du contrat ou **changement de tuteur** : l'ouverture reste archivée ; le nouveau tuteur signe à son tour.
- Reprise : les livrets en cours gardent leur aspect et **ne demandent pas** d'ouverture signée, sauf si le centre l'envoie.
