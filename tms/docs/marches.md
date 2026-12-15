# Marchés publics (M1 à M6)

Guide de l'utilisateur. Réglages et droits : `admin.md` (§ 28) ; tables : `data-dictionary.md` (« Module Marchés publics »).

Le module décrit ce qu'un acheteur public (la Région, France Travail…) achète à l'organisme : un **engagement** (marché, accord-cadre, convention ou aide individuelle) découpé en **lots**. On y rattache les **sessions** et les **financements** des stagiaires pour suivre les places consommées. La facturation et le reporting des marchés viendront dans les incréments suivants.

## 1. Créer un engagement

Menu **Marchés publics** › **Nouvel engagement** (droit « Gérer les marchés publics »).

- **Type**, **Acheteur** (un financeur de l'annuaire), **Intitulé**, **N°** du marché ou de la convention (unique pour un même acheteur), **DAS**, **Début** et **Fin**, **Montant maximum HT**, **Mode de facturation**, **Responsable**, **Notes**.
- **Premier lot** : numéro et intitulé du premier lot (« 1 » / « Lot unique » par défaut, par exemple « 9 » / « Restauration »), et si vous les avez ses **places achetées**, **prix unitaire HT**, **heures achetées** et **unité de prix** (comme la fenêtre d'un lot). Les autres lots s'ajoutent ensuite sur la fiche. Un engagement créé depuis un appel d'offres gagné reprend ses lots gagnés à la place. Un engagement garde toujours au moins un lot.
- L'acheteur ne se change plus une fois des financements rattachés.
- L'**état** se calcule chaque jour : *À venir*, *En cours*, *Terminé*.

## 2. Les lots

Sur la fiche de l'engagement, **Ajouter un lot** ou le crayon d'un lot : numéro, intitulé, **places achetées** (vide = sans plafond), **prix unitaire HT** et son **unité**, **heures achetées**, **formations couvertes** (aucune cochée = toute formation).

- Une formation ne se retire pas d'un lot tant qu'une session de cette formation y est rattachée.
- Un lot qui a des sessions ou des financements rattachés ne se supprime pas.
- Une formation couverte par un lot ne se supprime pas du catalogue.

### Lot au forfait par session

Pour un marché payé **à la session** (ex. MOAIJ : 16 000 € la session, quel que soit le nombre de stagiaires), choisissez l'unité **Session (forfait)**. Deux champs apparaissent : **Sessions prévues** (au lot) et **Indemnité d'annulation (%)** (ex. 10).

- Une session rattachée est **due une fois, au prix du lot, dès sa première heure réalisée** ; le nombre de stagiaires ne compte pas. Commencée puis annulée, elle reste due au forfait.
- Une session annulée **avant de commencer** avec le motif **Annulée par le commanditaire** doit l'**indemnité** (prix × taux, ex. 1 600 €). Une session annulée pour un autre motif ne doit rien.
- Les stagiaires restent inscrits normalement (attestations, documents), mais **aucun financement** n'est proposé pour eux et **leur dossier n'est pas facturé** : le bloc Facturation du dossier indique « Facturé par le marché n° … – lot … ».
- Ce lot ne se facture pas en mode **Par dossier** (refusé à l'enregistrement).
- Le prix, l'unité et le taux ne changent plus après une facture validée de forfait ou d'indemnité : faites d'abord un avoir.

## 3. Rattacher une session

Depuis la fiche de l'engagement (**Rattacher une session** sous le lot, recherche par intitulé, numéro ou formation) ou depuis la page de la session (bloc **Marché public**).

- La formation de la session doit être couverte par le lot ; une session ne relève que d'un lot : une session déjà rangée sous un autre lot apparaît grisée avec ce lot.
- La session n'existe pas encore : **Nouvelle session** (sous la recherche) ouvre sa création, formation du lot choisie ; rattachez-la ensuite depuis le bloc **Marché public** de sa page.
- Ce rattachement **ne compte aucune place** : il range la session sous le marché et fait **proposer** le lot sur le dossier de ses stagiaires. Pour que les stagiaires comptent, financez-les par le marché (ci-dessous) ou rattachez leurs dossiers (§ 4).

### Financer les stagiaires par ce marché

Sur la page d'une session rattachée à un lot, le bloc **Marché public** propose **Financer les stagiaires par ce marché** (droit « Gérer les marchés publics » sur l'engagement, et droit de modifier les dossiers concernés).

- Chaque stagiaire **inscrit ou confirmé** de la session qu'aucun financement de l'acheteur ne couvre encore (un financement refusé ne compte pas) reçoit un financement **accordé** de l'acheteur, **payé directement à l'organisme**, relié au lot. Liste d'attente, annulés, abandons et dossiers annulés sont laissés de côté.
- Un stagiaire sur une ligne au **prix par stagiaire** reçoit son propre financement ; une ligne au **prix de groupe** reçoit un seul financement pour toute la ligne.
- **Montant** repris du lot : « Heure stagiaire » → heures prévues du stagiaire (les siennes, sinon celles de la session) × prix ; « Place » → prix du lot par stagiaire ; au forfait ou sans prix, saisissez le montant de chaque financement.
- Choisissez le **type de financement** (proposé : celui du dernier financement de l'acheteur, sinon celui que son nom indique, « Région », « France Travail »…) et, si vous l'avez, le **n° de convention**. La boîte de dialogue dit avant validation combien de stagiaires seront financés et pour quel montant total.
- Tout est créé en une fois, ou rien en cas d'erreur. Les dossiers que vous ne pouvez pas modifier sont laissés de côté et signalés sous le bloc.
- Le bloc dit toujours où en est le financement : « 2/2 stagiaires financés par le marché » (coche) quand tout est financé, « 1/3 stagiaires financés par le marché » (alerte) sinon, « Aucun stagiaire inscrit pour l'instant » sans inscrit. Le bouton n'apparaît que s'il reste des stagiaires à financer.

### Inscrire des particuliers financés par le marché

Sur une session rattachée à un lot, **Inscrire** › **Des particuliers (un dossier chacun)** (voir `sessions.md` § 3) propose d'office **Financé par le marché** : financeur = acheteur, **type de financeur** proposé comme ci-dessus, état **Accordé**, prix par stagiaire du lot (même règle que ci-dessus, heures de la session pour un nouveau stagiaire ; au forfait, saisi). Chaque financement créé est relié au lot dans la même opération : un seul geste inscrit et finance. Décocher la case ou changer de financeur garde le comportement habituel. Proposé seulement avec le droit « Gérer les marchés publics » sur l'engagement.

## 4. Rattacher un dossier (ses financements)

Sur la page du dossier, la carte **Informations** montre le champ **Marché / lot** dès que le dossier a un financement dont le financeur est l'acheteur d'un engagement.

- Le lot est **proposé** quand toutes les sessions des stagiaires financés sont rattachées au même lot de cet acheteur (rien n'est enregistré tant que vous ne cliquez pas sur **Rattacher**).
- **Rattacher** relie au lot tous les financements de l'acheteur sur ce dossier (sauf un financement refusé). « Aucun lot » puis **Détacher** les retire.
- Sans financement de l'acheteur sur le dossier, ajoutez-le d'abord dans la section Financements.

## 5. Lire les places

Règle : **une place = un stagiaire financé par le lot**, compté une fois par lot.

- **Entrées** : inscrits, confirmés et abandons (un abandon consomme la place) ;
- **En attente** : liste d'attente, à part ;
- **Restantes** : achetées moins entrées ; *Dépassement de N places* quand le lot est dépassé.
- Un financement refusé, une inscription annulée ne comptent pas.
- Dans une session mixte (stagiaires de la Région et d'un OPCO), seuls les stagiaires de la Région occupent une place. Une session rattachée signale les stagiaires **sans financement du marché**.

Les places apparaissent dans la liste des engagements, sur la fiche de l'engagement (par lot et au total), sur la page de la session et sur la fiche du financeur (bloc **Marchés publics**).

## 6. Bons de commande (M2)

Sur un marché à bons de commande, l'acheteur lance chaque action par un **bon de commande** : une session, avec des places, des heures et un montant commandés.

- Sur la fiche de l'engagement, dans le lot : **Ajouter un bon de commande**. Indiquez son **N°** (unique dans le marché), sa **Date**, la **Session** visée (à préciser plus tard si elle n'est pas encore créée), les **places**, **heures** et le **montant HT** commandés, et si besoin sa période.
- Avec une seule session au lot, elle est choisie d'office. Choisir une session reprend sa **capacité** (places), capacité × ses **heures prévues** (heures), le **montant** selon l'unité du lot (heures × prix pour « Heure stagiaire », places × prix pour « Place ») et ses **dates** ; tout reste modifiable. Un montant au-delà de ce qui reste du **montant maximum** de l'engagement est signalé, sans bloquer.
- Choisir la session la range sous le lot. Une session rangée sous un autre lot, ou qui a déjà un bon de commande, est refusée.
- Une période qui dépasse celle du marché est acceptée avec un avertissement.
- Une session visée par un bon de commande ne se détache pas du lot ; un lot ou un engagement qui a des bons de commande ne se supprime pas.
- **Facturé à** (tout bon) : par défaut l'acheteur du marché ; choisissez un autre financeur de l'annuaire (ex. la CPAM d'un département) pour que les sessions de ce bon lui soient facturées. Ce choix ne change plus une fois une session du bon facturée.
- **Lot au forfait par session** : un bon couvre **plusieurs sessions**. Indiquez les **Sessions commandées** (ex. 11) et ajoutez les sessions au fil de l'année (**Ajouter une session**, **Retirer**). Une session a un seul bon ; une session déjà facturée ne se retire pas, et un bon dont une session est facturée ne se supprime pas. La ligne du bon montre « 3 sessions réalisées sur 11 commandées · 48 000,00 € ».

## 7. Lire la consommation

Pour chaque bon de commande, le tableau montre le **consommé / commandé** : places, heures réalisées (émargement et heures saisies) et montant. Seuls comptent les stagiaires **financés par le lot** (même règle que les places) ; leurs heures ne comptent que s'ils sont inscrits, confirmés ou ont abandonné.

- **Montant consommé** : selon l'unité du lot, heures réalisées × prix unitaire (« Heure stagiaire ») ou places × prix (« Place ») ; un lot au forfait ou sans unité n'a pas de montant calculé.
- **Prévu** : sous chaque lot, les **heures prévues** et le **montant prévu** des stagiaires financés (leurs heures prévues, au prix du lot) s'affichent à côté des heures réalisées et du montant consommé. Les heures réalisées ne comptent qu'une fois l'émargement saisi : en début de session, le prévu montre ce que le lot va consommer.
- Sous le tableau, deux totaux : **consommé sous bons de commande / commandé**, puis **consommé sur tout le lot / places et heures du lot**. Une session avec des stagiaires financés mais **sans bon de commande** est signalée.

## 8. Alertes

En tête de la fiche, un encadré **Alertes** liste :

- les **dépassements** : places ou heures du lot, places, heures ou montant d'un bon de commande, montant maximum du marché ; ils restent signalés jusqu'à 90 jours après la fin du marché ;
- les **fins proches** : fin du marché ou d'un bon de commande dans le préavis réglé par l'administrateur (30 jours par défaut).

La liste des engagements montre le nombre d'alertes et se filtre sur **Avec alerte** et **Mes engagements**. Le **responsable** de l'engagement voit ses marchés en alerte dans **À traiter** (groupe **Marchés**).

## 9. Appels d'offres (M3)

Un **appel d'offres** est une opportunité du pipeline CRM d'un type à part, avec ses propres étapes : **Veille**, **Go/No-go**, **En rédaction**, **Déposé**, **Gagné**, **Perdu**, **Infructueux** (référentiel « Étapes des appels d'offres »). Il suit les droits des opportunités (« Consulter » et « Modifier » les opportunités, avec leur périmètre).

- **Créer** : écran **Opportunités** (ou **Pipeline**), bouton **Nouvel appel d'offres**. L'**acheteur** est le compte de l'opportunité et doit être un financeur de l'annuaire. Renseignez la référence de la consultation, l'objet, l'adresse de la plateforme, la **date limite de dépôt** (heure de Paris) et la date de réponse attendue. L'appel d'offres commence en **Veille**, avec la liste des pièces type à fournir.
- **Transformer** : sur la page d'une opportunité ouverte dont l'entreprise est un financeur et qui n'a pas de devis, le bloc **Appel d'offres** propose **Transformer en appel d'offres** (sans retour possible). Un appel d'offres n'a pas de devis : la réponse chiffrée est la pièce BPU / DPGF.
- **Lots** : sur la page de l'appel d'offres, ajoutez les lots visés (n°, intitulé, montant HT proposé) et indiquez leur **résultat** (En attente, Gagné, Perdu, Infructueux). Le montant de l'opportunité = somme des lots encore en jeu. Une fois **tous** les lots décidés, l'étape suit : au moins un lot gagné → **Gagné** ; tous infructueux → **Infructueux** (motif « Infructueux ») ; sinon **Perdu** (motif « Lots non retenus »). On ne passe pas un appel d'offres en **Gagné** à la main sans lot gagné. Un **no-go** se fait en le passant en **Perdu** avec le motif « Non répondu ».
- **Groupement** : le **rôle de l'organisme** (Seul, Mandataire, Co-traitant, Sous-traitant) et les **autres membres** (entreprises de l'annuaire) avec leur rôle et leur part (0 à 100 %).
- **Pièces de la réponse** : liste à cocher (DC1, DC2, mémoire technique, BPU / DPGF, attestations, Kbis, références : référentiel « Pièces des appels d'offres »), chaque pièce avec son fichier (20 Mo au plus). Déposer un fichier coche la pièce.
- **Date limite** : le responsable reçoit un e-mail **7 jours** puis **2 jours** avant la date limite (une fois chacun ; une date déplacée en renvoie), et voit dans **À traiter** (groupe Marchés) ses appels d'offres dont la date limite tombe dans le préavis (7 jours par défaut, réglable) ou à moins de 7 jours avec une pièce manquante.

## 10. Créer l'engagement d'un appel d'offres gagné

Sur un appel d'offres **gagné**, quiconque gère les marchés publics voit **Créer l'engagement** : le formulaire d'engagement s'ouvre déjà rempli (acheteur, référence, intitulé, DAS, responsable, rôle et membres du groupement, montant maximum = somme des lots gagnés). Complétez le **type** et les **dates**, puis enregistrez : l'engagement reprend les **lots gagnés** (n° et intitulé). Un appel d'offres ne donne qu'**un** engagement ; la page de l'engagement renvoie à l'appel d'offres.

Le **groupement** se modifie ensuite sur l'engagement (bouton **Modifier**), et peut aussi se saisir sur un engagement créé sans appel d'offres. La facturation des marchés (M4) le lit.

## 11. Facturer un engagement (M4)

La section **Facturation** de la page de l'engagement suit le **mode de facturation** de l'engagement :

- **Par dossier** : rien ne change, chaque dossier se facture depuis sa page ; la facture d'un financement rattaché porte le n° du bon de commande du lot (s'il n'en a qu'un) ou du marché, et la mention « Marché n° … – lot … ».
- **Global par lot** : **Facturer une période** (mois de début et de fin) crée **une facture par lot**, **une ligne par session** : heures réalisées des stagiaires financés (financement **accordé**) sur les **mois clôturés**, moins celles déjà facturées, × prix du lot. Un mois non clôturé est signalé et part sur la facture suivante ; des heures de mois antérieurs restées à facturer sont reprises, et la période de la facture (libellé, annexe) commence alors à leur premier mois. Le PDF porte en **annexe** (même document) les stagiaires et leurs heures sur la période. Un lot à la place ou au forfait se facture par **Facturer les places**.
- **Forfait par place** : **Facturer les places** : une place est due dès la **première heure réalisée** du stagiaire financé (accordé) ; un abandon ne change rien.
- **Avance – acomptes – solde** : saisissez l'**échéancier** (libellé, date, montant ou % du montant maximum, qui est exigé ; total ≤ maximum). Une échéance dont la date est passée apparaît dans **À traiter** du responsable ; **Facturer une échéance** crée une facture d'une ligne. **Facturer le solde** : consommé de l'engagement (plafonné au maximum) moins les échéances facturées ; négatif, il crée des **avoirs** sur les dernières échéances.

**Lot au forfait par session** : **Facturer les places** crée une ligne « Lot n – session » par session due (prix du lot) et une ligne « Indemnité d'annulation (10 %) – session » par session annulée par le commanditaire. Il y a **une facture par destinataire** : l'acheteur, et chaque financeur choisi en « Facturé à » sur un bon. La référence Chorus est le n° du bon quand toutes les lignes en relèvent.

La **société** qui facture se choisit à la première facture et reste mémorisée. Le destinataire est l'acheteur (ou le « Facturé à » du bon) ; la référence Chorus Pro est le n° du bon de commande quand toutes les lignes relèvent d'une session qui en a un, sinon le n° du marché. Les financements des lots facturés au marché (modes autres que « Par dossier ») **sortent du dû de leur dossier** : le bloc Facturation du dossier les liste comme « Facturés au marché ».

**Groupement** : si l'organisme est **mandataire**, ajoutez à la main sur le brouillon les lignes des co-traitants (membres du groupement seulement, contrôlé à la validation) ; le reversement se suit dans Finance › À reverser.

**Droits** : facturer demande la gestion des marchés sur l'engagement **et** la gestion de toutes les factures (comme une facture libre). Les montants des factures ne s'affichent qu'avec la lecture de toutes les factures. Valider, envoyer et régler se font dans Finance.

**Garde-fous** : une seule facture brouillon par lot et période (ou échéance) ; à la validation, si une autre facture a réglé les mêmes heures entre-temps, la validation est refusée : recalculez le brouillon. Une fois une facture validée, le financement d'un lot facturé ne se détache plus, le mode de facturation et la société ne changent plus : faites d'abord un avoir. Une échéance dont la facture est entièrement annulée par un avoir redevient facturable. Une période ne peut pas dépasser le mois en cours.

## 12. Stagiaires orientés et sorties (M5)

**Qui a orienté le stagiaire** : la candidature porte le **prescripteur** et le **n° / la date de prescription** (`admissions.md` § 3). Ils valent pour le seul candidat de la candidature, pas pour les autres stagiaires de son dossier. Un stagiaire inscrit sans candidature n'a pas de prescription.

**Carte du lot › Prescripteurs** : une ligne par prescripteur (puis « Sans prescription ») avec les stagiaires **orientés** (financés par le lot, hors liste d'attente), **entrés** (inscrits, confirmés ou sortis en abandon) et **sortis**. Il n'y a pas de quota par prescripteur : c'est un décompte. Dessous, les **sorties** par situation (Emploi, Formation, Recherche d'emploi, Autre, Non renseignée), à la sortie et à 6 mois (sorties d'il y a 6 mois au moins).

**Sortie d'un stagiaire** (page du dossier, liste des stagiaires) : **Sortie** enregistre une sortie normale datée (avant la fin de la session) ; sans elle, la sortie est la fin de la session une fois passée ; un abandon est aussi une sortie. **Situation** saisit la situation à la sortie, puis la situation à 6 mois et la date de prise de nouvelles (liste *Situations de sortie des stagiaires*).

**Attestation d'entrée en formation** : bloc Documents de la session, une fois le stagiaire entré (date d'entrée, sinon début de la session) ; elle reprend le prescripteur, le n° et la date de prescription, et les logos partenaires de la société. **Émettre pour tous** saute les stagiaires pas encore entrés. L'attestation de fin de formation affiche la situation à la sortie quand elle est saisie.

**Suivis à 6 mois** : **À traiter** compte, pour le responsable de l'engagement, les stagiaires financés d'un lot sortis depuis 6 mois sans situation à 6 mois (pendant un an : au-delà, plus de rappel). La page **Marchés › Suivis à 6 mois** (`/marches/suivis`) les liste avec un lien vers leur dossier.

## 13. Bilans d'engagement (M6)

Bouton **Exporter** en haut de la page d'un engagement :

- **Bilan (PDF)** : document à remettre (comité de pilotage, chargé de mission), **arrêté à la date du jour**. En-tête de l'engagement (acheteur, n°, période, mode de facturation), puis un bloc par lot et un bloc **Total de l'engagement** : places achetées, entrées, abandons, liste d'attente, restantes ; heures commandées et réalisées ; montant consommé ; prescripteurs (orientés, entrés, sortis) ; sorties et résultats par situation, à la sortie et à 6 mois. Les chiffres sont ceux de la page.
- **Bilan (CSV)** : les mêmes chiffres, une ligne par lot et une ligne « Total », pour un tableur (« ; », dates JJ/MM/AAAA, heures décimales « 12,5 »).
- **Liste des stagiaires (CSV)** : une ligne par stagiaire financé par un lot (liste d'attente comprise) : session, nom, prénom, prescripteur et prescription, état, financement accordé, entrée, sortie (seulement une fois passée ; date et motif d'un abandon), heures prévues et réalisées, situations à la sortie et à 6 mois. **Réservée à qui peut gérer l'engagement** (donnée personnelle).

Un total est « — » dès qu'un lot n'a pas la donnée (par exemple des places achetées non saisies). Les montants facturés n'y figurent pas (section Facturation). Chaque export est inscrit au journal d'audit. Un bilan à une date passée n'est pas possible. L'export au format d'import de la plateforme Région est au § 14.

## 14. Fiche Région et fichier d'import (M6b)

La plateforme Région (Atexo) importe les stagiaires d'une action par un fichier de 58 colonnes. Octopus le produit à partir de la **fiche Région** de chaque stagiaire.

**Préparer l'engagement.** Dans **Modifier**, cochez **Export plateforme Région (fichier d'import des stagiaires)**. Sur chaque lot : **Action interfacée AGORA** (cochée par défaut : le NIR devient obligatoire), **Action ouverte à rémunération**, **N° de convention Région** s'il diffère du n° de l'engagement, **Objectif général par défaut** (proposé dans chaque fiche). Sur chaque session rangée sous le lot, saisissez le **N° d'action Région** (bloc Marché public de la session).

**Codes prescripteurs.** Sur la fiche d'une organisation dont le type est prescripteur, l'action **Code prescripteur Région** donne son type, son département et sa clé Région. On peut aussi les saisir depuis la fiche Région d'un stagiaire, la première fois. Sans prescription, le fichier porte « Aucun » (type 1, département 00).

**Remplir la fiche.** Sur le dossier, le bloc **Fiche Région** liste les stagiaires d'un lot Région : **Compléter** ouvre la fiche (identité, adresse, prescription, situation, France Travail et allocations, scolarité, dernier emploi, rémunération). Octopus **propose** ce qu'il sait déjà (adresse découpée de la fiche personne, code INSEE et ville d'après le code postal, situation et niveau, objectif du lot, identifiant France Travail et BOE d'après la candidature, NIR du champ de la candidature, et la **situation à l'entrée** de la candidature : France Travail, allocations, scolarité, certification, dernier emploi) : ces champs sont marqués « proposé » tant que personne n'a enregistré. La ville se choisit parmi les communes du code postal. Ouvrent la fiche : qui peut modifier le dossier, ou consulter les marchés (lecture) et les gérer (saisie). Le **n° de sécurité sociale** en clair et l'**obligation d'emploi (BOE)** exigent le droit « données sensibles » ; sans lui, on lit seulement « renseigné » ou « à renseigner ».

**D'où viennent les données.** L'identité administrative (nom de naissance, nationalité, naissance, NIR) est celle de la **fiche personne** du CRM : on la saisit dans la fiche Région, sur la fiche personne (**Modifier**, partie « Identité administrative ») ou le candidat la donne à l'info collective. La situation à l'entrée est saisie **une fois, tôt** : par le candidat sur le formulaire de l'info collective (formations cochées « Demander les renseignements Région », ou d'un lot d'un engagement Région en cours : automatique), ou sur la candidature (carte « Situation à l'entrée ») ; la fiche Région la reprend à sa première ouverture, marquée « proposé ».

**Complète** veut dire : la ligne passe tous les contrôles de la notice Région (champs obligatoires, formats, âge de 15 à 100 ans, couple code postal / INSEE / ville, cohérences France Travail et rémunération, NIR pour une action AGORA…). La fiche affiche en tête ce qui manque, colonne par colonne. Sur l'engagement, chaque lot montre « N complètes sur M » et les manques de chacun.

**Télécharger.** Bouton **Fichier d'import Région** sur un lot, ou **Exporter › Fichier d'import Région** pour tous les lots (réservé à qui gère l'engagement). Seuls les stagiaires complets partent ; **Seulement ceux jamais exportés** est coché par défaut. Le fichier (`import_stagiaires_<n° d'engagement>_<date>.csv`, « ; », Windows-1252, sans guillemets) se dépose tel quel sur la plateforme. Les stagiaires écrits sont marqués « exporté le … » ; chaque téléchargement est inscrit au journal d'audit.

**Renvoyer une ligne rejetée.** Corrigez la fiche, puis **Marquer comme non exporté** sur la ligne du lot : elle repartira au prochain fichier « jamais exportés ».

**Points ouverts avec la Région** : la liste officielle des prescripteurs (colonne 27) manque, la clé se saisit à la main ; la commune de naissance (57) est écrite en code INSEE ; les colonnes 32, 33, 56, 57 et 58 sont traitées comme facultatives ; « interfacée AGORA » se confirme action par action ; les codes corses (INSEE 2A…/2B…, département 2A/2B) sont acceptés, à confirmer avec la Région si la plateforme les refuse.
