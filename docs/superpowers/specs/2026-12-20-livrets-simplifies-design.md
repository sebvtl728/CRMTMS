# Livrets simplifiés : tout depuis la formation

Statut : proposée le 2026-12-20, à valider. Complète et simplifie `2026-12-20-modeles-livret-pour-tous-design.md` (même branche, non publiée).

## Pourquoi

À l'essai, l'utilisateur ne retrouve pas son livret et « ne comprend plus rien ». Pour qu'un livret apparaisse, il faut aujourd'hui connaître six notions sur trois écrans (case « Livret de suivi » du Catalogue, type de modèle, modèle et affectation par formation ou DAS, grille dans la fiche formation, contrat d'alternance, liste Livrets), et rien ne dit pourquoi un livret manque.

## Objectif

Une seule entrée, la formation : on y voit et on y règle le livret de ses stagiaires. Une vue d'ensemble par DAS pour retrouver chaque formation. Un livret qui manque dit pourquoi.

Non-objectifs : rien ne change à l'ouverture signée, à la saisie depuis la séance, à la signature à la suite ni au visa du mois. Pas d'import automatique de fichiers Word.

## Ce que voit l'utilisateur

### 1. Onglet « Livret » de la formation (Catalogue › la formation)

Deux cartes, parce qu'une même session peut mêler alternants et autres stagiaires :

```
Alternants (contrat d'alternance)          toujours, dès le contrat
  Livret : Livret d'apprentissage (par défaut)        [Aperçu PDF] [Personnaliser]

Autres stagiaires                          [ Oui | Non ]
  Livret : Livret de suivi (par défaut)                [Aperçu PDF] [Personnaliser]

Grille de compétences : 24 lignes                      [Modifier] [Coller depuis Word]
```

- L'interrupteur « Autres stagiaires » remplace la case « Livret de suivi » du formulaire (même donnée).
- « Personnaliser » crée une copie du modèle par défaut réservée à cette formation, et ouvre l'éditeur actuel. Ensuite la carte affiche « Livret propre à cette formation », avec « Modifier » et « Revenir au livret par défaut ».
- Les livrets dont l'ouverture est déjà envoyée gardent leurs textes, comme aujourd'hui.

### 2. Écran « Livrets des formations » (ancien « Modèles de livret »)

```
Livrets par défaut
  Livret d'apprentissage                     [Modifier]
  Livret de suivi                            [Modifier]

▸ Hôtellerie-restauration (4 formations)
▾ Compétences transversales (3 formations)
    Commis de cuisine      Alternants : propre   Autres : non      12 stagiaires  [Ouvrir]
    FLE                    Alternants : défaut   Autres : propre    7 stagiaires  [Ouvrir]
```

- Les formations sont regroupées par DAS, repliées par défaut, une seule ouverte à la fois (choix de l'utilisateur pour les catégories). Recherche par nom de formation.
- « Ouvrir » mène à l'onglet Livret de la formation. Le nombre mène à la liste Livrets filtrée sur cette formation.

### 3. Liste « Livrets »

- Filtres **DAS** et **Formation** en plus de Session.
- Un stagiaire inscrit dont le livret ne peut pas s'ouvrir figure quand même, avec la raison : « Livret désactivé pour les autres stagiaires de la formation » (et un lien vers l'onglet Livret, pour qui a le droit), « Contrat d'alternance à saisir », etc.
- La page d'une session a un bouton **Livrets du groupe** (la liste filtrée sur la session).

### 4. Le livret Word du commis de cuisine

Chargé une fois, à la main, sur le serveur local de l'utilisateur : textes du livret d'apprentissage dans le livret propre à « Commis de cuisine », modules et grille de compétences dans la formation. L'équipe reste vide : l'utilisateur saisit lui-même les noms et coordonnées. Rien de ce fichier n'entre dans le dépôt.

## Ce qui disparaît

- L'affectation d'un modèle à un DAS (et la table `follow_up_template_das`, jamais publiée). Une formation a au plus un livret propre par type ; sinon le livret par défaut du type.
- L'affectation d'un modèle à plusieurs formations depuis l'éditeur : un livret propre appartient à une formation. Pour reprendre le livret d'une autre formation, « Personnaliser » propose de partir de celui-ci (copie).
- Le choix du type à la création : le type vient de la carte où l'on clique.

## Contraintes

- Le Catalogue n'importe jamais Sessions : l'onglet Livret est déclaré par Sessions dans un registre de la fiche formation (comme `TrainingBlocks`).
- Droits : régler les livrets = `admissions.settings` (inchangé) ; voir l'onglet sans ce droit = lecture seule ; la liste Livrets garde `sessions.booklets.manage` et son périmètre.
- La migration de cette branche n'est pas publiée : on la modifie directement (pas de reprise de données DAS).
- Les copies figées des ouvertures déjà envoyées ne changent pas.

## Décisions laissées au développeur

- Nom exact des routes et des composants ; ordre des cartes ; libellés des raisons d'absence au-delà des deux cités.
