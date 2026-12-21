# Livrets simplifiés : tout depuis la formation

Statut : **validée le 2026-12-20** (choix A : l'affectation par DAS et par formation reste). Complète et simplifie `2026-12-20-modeles-livret-pour-tous-design.md` (même branche, non publiée).

## Pourquoi

À l'essai, l'utilisateur ne retrouve pas son livret et « ne comprend plus rien ». Pour qu'un livret apparaisse, il faut aujourd'hui connaître six notions sur trois écrans (case « Livret de suivi » du Catalogue, type de modèle, modèle et affectation par formation ou DAS, grille dans la fiche formation, contrat d'alternance, liste Livrets), et rien ne dit pourquoi un livret manque.

## Objectif

La formation montre et règle le livret de ses stagiaires ; l'écran des livrets garde la création et l'affectation par DAS et par formation, et montre le résultat formation par formation, rangé par DAS. Un livret qui manque dit pourquoi.

## Approches considérées

- **A, retenue** : garder l'affectation d'un livret à des DAS et des formations (pratique avec beaucoup de formations par DAS), et montrer partout ce qui s'applique et pourquoi, avec « Changer » depuis la formation.
- B : un livret par formation, rien par DAS. Plus simple à lire, trop long à poser sur un DAS entier.

Non-objectifs : rien ne change à l'ouverture signée, à la saisie depuis la séance, à la signature à la suite ni au visa du mois. Pas d'import automatique de fichiers Word.

## Ce que voit l'utilisateur

### 1. Onglet « Livret » de la formation (Catalogue › la formation)

Deux cartes, parce qu'une même session peut mêler alternants et autres stagiaires :

```
Alternants (contrat d'alternance)          toujours, dès le contrat
  Livret Hôtellerie, choisi pour le DAS Hôtellerie-restauration
                                     [Aperçu PDF] [Changer] [Personnaliser]

Autres stagiaires                          [ Oui | Non ]
  Livret de suivi, livret par défaut  [Aperçu PDF] [Changer] [Personnaliser]

Grille de compétences : 24 lignes                      [Modifier] [Coller depuis Word]
```

- C'est le bloc actuel « Modèles de livret » de la fiche formation, refait en deux cartes, renommé « Livret ».
- L'interrupteur « Autres stagiaires » écrit la même donnée que la case « Livret de suivi (centre) » du formulaire de la formation, qui reste (Catalogue › Modifier). Il passe par un service public du Catalogue.
- La raison est toujours écrite : « choisi pour cette formation », « choisi pour le DAS … », « livret par défaut ».
- « Changer » : liste des livrets de ce type ; en choisir un l'affecte à cette formation (il passe avant celui du DAS). « Revenir au livret du DAS » ou « … par défaut » retire ce choix.
- « Personnaliser » : copie du livret qui s'applique, affectée à cette formation seule, puis ouverture de l'éditeur.
- Boutons d'action réservés au droit de régler les livrets ; les autres voient la carte en lecture.
- Les livrets dont l'ouverture est déjà envoyée gardent leurs textes, comme aujourd'hui.

### 2. Écran « Livrets des formations » (ancien « Modèles de livret »)

```
[Nouveau livret]
Livrets (création, affectation à des DAS et des formations : comme aujourd'hui)
  Livret d'apprentissage   par défaut                         [Modifier]
  Livret Hôtellerie        DAS Hôtellerie-restauration        [Modifier]

Par formation

▸ Hôtellerie-restauration (4 formations)
▾ Compétences transversales (3 formations)
    Commis de cuisine      Alternants : propre   Autres : non      12 stagiaires  [Ouvrir]
    FLE                    Alternants : défaut   Autres : propre    7 stagiaires  [Ouvrir]
```

- La création d'un livret garde le choix du type (alternants ou autres stagiaires) puis des DAS et des formations.
- Dans « Par formation », les formations sont regroupées par DAS, repliées par défaut, une seule ouverte à la fois (choix de l'utilisateur pour les catégories). Recherche par nom de formation.
- « Ouvrir » mène à l'onglet Livret de la formation. Le nombre mène à la liste Livrets filtrée sur cette formation.

### 3. Liste « Livrets »

- Filtres **DAS** et **Formation** en plus de Session.
- Un stagiaire inscrit dont le livret ne peut pas s'ouvrir figure quand même, avec la raison : « Livret désactivé pour les autres stagiaires de la formation » (et un lien vers l'onglet Livret, pour qui a le droit), « Contrat d'alternance à saisir », etc.
- La page d'une session a un bouton **Livrets du groupe** (la liste filtrée sur la session).

### 4. Le livret Word du commis de cuisine

Chargé une fois, à la main, sur le serveur local de l'utilisateur : textes du livret d'apprentissage dans le livret propre à « Commis de cuisine », modules et grille de compétences dans la formation. L'équipe reste vide : l'utilisateur saisit lui-même les noms et coordonnées. Rien de ce fichier n'entre dans le dépôt.

## Règle inchangée

Le livret choisi pour la formation passe avant celui de son DAS, puis vient le livret par défaut du type (`BookletTemplates::resolve`).

## Contraintes

- Le Catalogue n'importe jamais Sessions : l'onglet Livret est déclaré par Sessions dans un registre de la fiche formation (comme `TrainingBlocks`).
- Droits : régler les livrets = `admissions.settings` (inchangé) ; voir l'onglet sans ce droit = lecture seule ; la liste Livrets garde `sessions.booklets.manage` et son périmètre.
- Les copies figées des ouvertures déjà envoyées ne changent pas.

## Décisions laissées au développeur

- Nom exact des routes et des composants ; ordre des cartes ; libellés des raisons d'absence au-delà des deux cités.
