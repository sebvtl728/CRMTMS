# Modèles de livret pour tous les stagiaires : conception

Suite de `2026-12-20-livret-depuis-la-seance-design.md`. État : à valider.

## 1. But

Aujourd'hui, un modèle de livret ne sert qu'à l'alternant : ouverture signée et PDF du livret d'apprentissage. Les autres stagiaires (FLE, titre professionnel hors alternance…) n'ont que les pages du centre, et leur PDF n'a ni couverture ni textes. Décision de l'utilisateur (20/12/2026) : le modèle sert à **tous** les stagiaires dont la formation a la case « Livret de suivi (centre) ».

Hors périmètre : le PDF du livret de stage, l'espace « Mon livret », la création d'un livret sans cette case ni contrat.

## 2. Approches

- **A. Un type par modèle, choisi à la création** (retenue par l'utilisateur le 20/12/2026) : « Alternance (centre et entreprise) » ou « Formation continue (centre) ». Chaque modèle ne montre que ce qui concerne son public. Coût : un texte commun aux deux (règlement) se corrige dans deux modèles.
- B. Un seul modèle par formation, chaque partie disant à qui elle s'adresse. Proposée d'abord, écartée : un réglage de plus sur chaque partie.
- C. Le même contenu pour tout le monde. Écartée : un stagiaire lirait et signerait des engagements d'apprenti.

## 3. Modèle

« Nouveau modèle » demande d'abord le **type**, qui ne change plus ensuite :

| | Alternance (centre et entreprise) | Formation continue (centre) |
|---|---|---|
| Pour qui | l'alternant d'un contrat | les stagiaires des formations à « Livret de suivi (centre) » |
| Parties remplies seules | partenaires, équipe, parcours, planning, suivi mensuel, grille, visites | équipe, suivi mensuel, grille |
| Parties libres | texte, PDF, engagement | les mêmes |
| Signataires possibles | apprenti, représentant légal, maître d'apprentissage, entreprise | stagiaire, représentant légal |
| Champs des textes | ceux d'aujourd'hui | `{stagiaire}`, `{representant_legal}`, `{formation}`, `{debut}`, `{fin}` (sa session), `{entreprise}` (celle du dossier, s'il y en a une), `{organisme}` |
| Titre de couverture par défaut | « Livret d'apprentissage » | « Livret de suivi » |

- Les modèles existants deviennent « Alternance », sans autre changement.
- Un **modèle par défaut pour chaque type**. Celui de la formation continue est créé à la mise à jour : équipe, suivi mensuel et grille, aucun engagement ; rien n'est donc à signer tant qu'on n'en ajoute pas.
- La liste des modèles est rangée par type.
- « Copier » propose l'un ou l'autre type ; vers l'autre type, les parties et les signataires qui n'y existent pas sont retirés, et l'écran le dit. Un engagement sans signataire restant devient un texte.

## 4. Quel modèle pour quel stagiaire

L'affectation d'un modèle se règle dans une section **« À qui sert ce modèle »**, en haut de sa page :

- **Formations** : celles qu'on coche (existe déjà, mais seulement hors du modèle par défaut) ;
- **DAS** : ceux qu'on coche ; le modèle sert alors à toutes les formations de ces DAS, y compris celles créées plus tard (demande de l'utilisateur du 20/12/2026).

Le plus précis l'emporte : **formation, puis DAS, puis modèle par défaut**. Un modèle archivé est ignoré. Une formation et un DAS ont au plus un modèle **de chaque type** : les cocher ici les retire du précédent, et l'écran nomme ce modèle avant l'enregistrement.

Le modèle par défaut ne s'affecte pas : sa page l'explique et propose « Copier pour une formation ou un DAS ». La liste des modèles montre DAS et formations de chacun ; la fiche formation montre le modèle utilisé pour chaque type, pourquoi (choisi, par son DAS, par défaut) et un lien vers lui. Le livret d'un stagiaire prend le type Alternance s'il est l'alternant du contrat du dossier, sinon Formation continue.

Pour un stagiaire, la formation est celle de sa session à livret. S'il suit plusieurs sessions à livret dans le même dossier, c'est la première commencée qui compte. Le contenu est figé au premier envoi ou à la première signature, comme pour un alternant.

## 5. Ouverture signée

- L'onglet **Ouverture** apparaît dans le suivi individuel, la page Livrets et « Mes apprenants » dès que le modèle contient, pour ce stagiaire, une partie à approuver.
- Signataires : le stagiaire et, s'il est mineur, son représentant légal. Le type Formation continue n'a ni maître d'apprentissage ni entreprise parmi ses signataires.
- Le reste ne change pas : lien par e-mail et code, signature sur place ou papier, erreur signalée, visa du centre, archive PDF, copie, rappels J+7 et J+14. Les textes disent « stagiaire » au lieu d'« apprenti ».

## 6. Pour tout un groupe

Page **Livrets** filtrée par session, bouton **Ouverture du groupe** :

- état de chacun : à envoyer, en attente, signé, visé, et ce qui manque (e-mail, représentant légal) ;
- **Envoyer à tous** : un lien à chaque personne qui n'a pas signé et qui a une adresse ;
- **Faire signer à la suite** : la tablette passe d'un stagiaire au suivant, l'écran entre deux n'affiche que des noms. C'est le cas courant pour un groupe sans e-mail ;
- **Viser les prêts**.

Un stagiaire en échec n'arrête pas les autres ; le bilan dit qui et pourquoi.

## 7. PDF du livret centre

Il prend la couverture, les logos, le mot de la direction, l'équipe et les textes du modèle, dans son ordre, avec les signatures ; puis les mois et la grille comme aujourd'hui. Avec le modèle par défaut non modifié, seule la couverture s'ajoute.

## 8. À traiter

L'alerte « ouverture non terminée » ne vise, hors alternance, que les ouvertures **déjà envoyées** et inachevées 30 jours après. Sans cela, toutes les sessions passées apparaîtraient d'un coup. Les erreurs signalées apparaissent comme aujourd'hui.

## 9. Données

- `follow_up_templates.kind` (`alternance|centre`), `alternance` pour l'existant ; index unique du modèle par défaut par organisme **et** type.
- `follow_up_template_trainings` : `kind` recopié du modèle, unicité par organisme, formation et type.
- Nouvelle table `follow_up_template_das` (modèle, type, `das_id` vers `reference_items`, unique par organisme, DAS et type ; RLS, `ReferenceUsage` : un DAS utilisé ne se supprime pas).
- `follow_up_booklets.kind`, `alternance` pour l'existant, figé à l'ouverture.
- Droits, périmètres, anonymisation, fusion et export RGPD inchangés.

## 10. Cas limites

- Contrat d'alternance saisi **après** une ouverture de stagiaire : tant que personne n'a signé, l'ouverture reprend le modèle Alternance ; ensuite, elle reste telle que signée et l'écran le dit.
- Inscription annulée ou case décochée après l'ouverture : l'onglet reste lisible, plus rien ne s'envoie.
- Deux envois en même temps : un seul livret, comme aujourd'hui.

## 11. Tests

Priorité formation, DAS, défaut (modèle archivé, DAS changé) ; parties, signataires et champs refusés selon le type ; copie vers l'autre type ; signataires hors alternance (majeur, mineur) ; refus hors périmètre ; envoi de groupe avec une adresse manquante ; signature à la suite sans fuite d'un stagiaire à l'autre ; PDF centre avec et sans modèle ; alternants inchangés (tests actuels) ; nombre de requêtes borné sur la page de groupe.

## 12. Livraisons

1. Modèles (type, affectation par DAS et formation, copie, aperçu) et PDF du centre.
2. Ouverture signée individuelle.
3. Ouverture du groupe et documentation.
