# Importer un fichier

**À quoi ça sert** : charger d'un coup des entreprises, des personnes, des interlocuteurs ou un historique d'échanges depuis un fichier Excel ou CSV (par exemple un export de votre ancien logiciel), en vérifiant tout avant que rien ne soit créé. L'import se fait depuis un ordinateur.

## Préparer et déposer le fichier

1. Dans le menu, rubrique **Commercial**, ouvrez **Imports**, puis cliquez sur **Nouvel import** (ou **Importer** depuis la liste **Entreprises**).
2. Choisissez ce que contient le fichier : **Entreprises**, **Personnes**, **Interlocuteurs (personne et entreprise)**, **Historique d'échanges (notes)** ou, si vous gérez le catalogue, **Catalogue de formations**.
3. Pas de fichier prêt ? **Télécharger le modèle Excel** fournit un classeur avec les bonnes colonnes, une ligne d'exemple à supprimer et, dans l'onglet « Listes », les valeurs possibles.
4. Choisissez le fichier et, si vous en avez enregistré un, un profil d'import. Cliquez sur **Continuer : associer les colonnes**.

![Déposer le fichier](capture:imports-depot)

> **Bon à savoir** : un fichier exporté depuis Octopus-ERP, retouché dans Excel, se réimporte tel quel : toutes ses colonnes sont reconnues.

## Associer les colonnes et les valeurs

1. Pour chaque colonne du fichier, choisissez le champ correspondant, ou **Ignorer**. L'écran fait des propositions (« Proposé d'après l'en-tête », « Proposé d'après le contenu », « Proposé : choix précédent ») : vérifiez-les. Les champs obligatoires manquants sont signalés.
2. Donnez si vous le souhaitez un nom de profil : au prochain fichier du même format, les colonnes seront déjà associées.
3. Cliquez sur **Continuer : analyser le fichier**.
4. Si le fichier contient des valeurs inconnues (un secteur, un DAS, un responsable…), l'écran **Associer les valeurs** demande pour chacune de l'associer à une valeur existante, de la créer (**Tout créer** pour toutes) ou de la laisser vide.

![Associer les colonnes](capture:imports-colonnes)

## Vérifier la simulation, puis lancer

1. La **simulation** annonce, sans rien écrire, les **Fiches créées**, les **Fiches mises à jour**, les **Lignes ignorées** et les **Lignes en erreur**, avec le détail ligne par ligne.
2. Choisissez **Que faire quand la fiche existe déjà ?** : **Ignorer la ligne**, **Compléter la fiche existante** (seuls les champs vides sont remplis, rien n'est écrasé) ou **Créer quand même**.
3. Cliquez sur **Lancer l'import**, puis confirmez. Vous pouvez quitter la page : l'import continue et reste visible dans **Imports**.
4. Le **Rapport d'import** donne les totaux et **Télécharger le rapport (Excel)** fournit le sort de chaque ligne. Corrigez les lignes en erreur dans votre fichier et réimportez-le : les fiches déjà créées ne sont pas dupliquées.

![La simulation d'un import](capture:imports-simulation)

> **Bon à savoir** : l'import ne touche que les fiches que vous avez vous-même le droit de modifier. Une ligne qui correspond à une fiche hors de votre périmètre est ignorée (« Fiche existante hors de votre périmètre »), sans créer de doublon.

## Abandonner ou annuler un import

- Tant qu'un import n'est pas lancé, **Abandonner** le supprime pour de bon : aucune fiche n'est touchée.
- Une fois lancé, **Annuler l'import** (dans **Imports**) met à la corbeille les fiches qu'il a créées. La fenêtre annonce combien. Les fiches modifiées depuis par quelqu'un, ou enrichies d'une note ou d'un rattachement, sont conservées ; les fiches existantes que l'import avait complétées restent telles quelles.

> **Bon à savoir** : le fichier d'origine est effacé automatiquement au bout de 30 jours ; l'historique des imports est conservé.
