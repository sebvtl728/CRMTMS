# Guide d'administration

Ce guide s'adresse à l'**administrateur de l'organisme** (rôle « Administrateur de l'organisme »), qui dispose de toutes les permissions d'administration. Chaque entrée du menu **Administration** n'apparaît que si votre rôle porte la permission correspondante.

| Écran | Chemin | Permission |
|---|---|---|
| Sociétés | `/admin/companies` | `companies.manage` |
| Rôles et droits | `/admin/roles` | `roles.manage` |
| Modèles d'e-mails | `/admin/mail-templates` | `settings.mail_templates` |
| Utilisateurs | `/admin/users` | `users.manage` |
| Référentiels | `/admin/references` | `references.manage` |
| Connecteurs | `/admin/connectors` | `connectors.manage` |
| Journal d'audit | `/admin/audit` | `audit.view` |
| Sécurité | `/admin/security` | `settings.security` |
| Documentation | `/admin/guide` | `users.manage` |

Par défaut, l'administrateur détient toutes les permissions d'administration ; la direction a seulement `audit.view` et `exports.run` ; les autres rôles n'ont aucune permission d'administration. Les droits propres au CRM (fiches, import, RGPD, devis) et au catalogue font l'objet de la section 10 ci-dessous.

## 1. Première connexion

1. L'installation (`php artisan tms:install`, voir `install.md`) affiche un **lien d'activation** et l'envoie par e-mail si la messagerie est configurée. Il est à **usage unique** et valable **24 heures**. S'il a expiré, un autre administrateur peut renvoyer une invitation ; sinon l'exploitant en émet un nouveau en ligne de commande (voir *Récupérer l'accès administrateur*).
2. Ouvrez le lien : choisissez un mot de passe d'au moins **12 caractères** (les mots de passe connus pour avoir fuité sont refusés).
3. Connectez-vous avec votre adresse e-mail et ce mot de passe. La double authentification vous est alors imposée (voir ci-dessous).
4. Après la connexion, vous arrivez sur **Accueil**. Le menu de gauche liste les écrans d'administration.

Aucun compte par défaut n'existe : chaque compte est créé par invitation.

## 2. Double authentification (2FA)

La 2FA par code à usage unique (TOTP, 6 chiffres, renouvelé toutes les 30 secondes) est **obligatoire** pour les rôles *Administrateur de l'organisme* et *Direction* (toujours), pour les autres rôles dont l'interrupteur « Double authentification obligatoire » est actif (§ 10), et pour tous les comptes si l'option « Imposer la double authentification » est cochée (voir *Sécurité*).

Activation, à la première connexion :

1. Installez une application d'authentification (Microsoft Authenticator, Google Authenticator, FreeOTP…).
2. Scannez le QR code, ou saisissez la clé affichée sous le QR code.
3. Saisissez le code à 6 chiffres affiché par l'application, puis **Activer**.
4. **Conservez les 8 codes de récupération** affichés : chacun permet une seule connexion si vous perdez votre application. Ils ne sont plus jamais réaffichés ; vous pouvez en générer de nouveaux (l'opération demande votre mot de passe et invalide les anciens).

Tant que la 2FA n'est pas activée, toutes les pages (sauf la page d'activation et la déconnexion) redirigent vers la page d'activation. La 2FA ne peut pas être désactivée par un compte pour lequel elle est obligatoire.

## 3. Sociétés

Une **société** est une entité juridique émettrice de vos devis et factures. Un organisme peut en avoir plusieurs. À l'installation, une société par défaut est créée au nom de l'organisme (forme « Autre », SIRET à compléter).

Pour chaque société : raison sociale, forme juridique, capital (montant et « capital variable »), SIRET (14 chiffres, contrôle de la clé), ville du RCS, régime de TVA (assujetti / exonéré), n° de TVA intracommunautaire, n° de déclaration d'activité (NDA), adresse, e-mail, téléphone.

- **SCOP / SCIC** : la forme sous-jacente (SARL, SA ou SAS) est obligatoire.
- Pour SARL, SAS, SASU, SA, EURL, SCOP et SCIC, le capital (montant strictement positif) est obligatoire, sauf si « Capital variable » est coché.
- Les **mentions légales** se construisent automatiquement et s'affichent en aperçu pendant la saisie, par exemple : « CAP FORMATION – SCOP SARL à capital variable – RCS Lyon 732 829 320 – SIRET 732 829 320 00074 ». Une société exonérée de TVA porte en plus la mention d'exonération.
- Le SIRET est obligatoire à l'enregistrement.
- Exactement **une société par défaut** par organisme ; pour en changer, cochez « Société par défaut » sur une autre société.
- **Identité dans l'application** : la barre latérale (et l'en-tête sur téléphone) affiche le **nom** et le **logo** de la société par défaut, et le titre de l'onglet du navigateur se termine par ce nom. Sans logo, le logo d'Octopus-ERP s'affiche ; sans société par défaut, le nom de l'application. Un changement de nom ou de logo se voit dès la page suivante. L'icône de l'onglet du navigateur suit la même règle : logo de la société par défaut une fois connecté, sinon l'icône d'Octopus-ERP. Les pages de connexion n'affichent ni ce nom ni ce logo (rien n'est révélé avant la connexion) : elles montrent le logo d'Octopus-ERP. Les PDF (devis, factures, documents, feuilles d'émargement) n'impriment que le logo de la société, jamais celui d'Octopus-ERP. Le logo est servi aux seuls utilisateurs connectés (`/branding/logo`, mis en cache une heure par le navigateur).

**Établissements** (fiche d'une société enregistrée) : un établissement par site qui a son propre SIRET (par exemple Saint-Herblain et Mayenne). Nom et SIRET (14 chiffres, clé contrôlée, jamais deux fois le même) obligatoires ; adresse et n° UAI (7 chiffres et une lettre) facultatifs. Une facture d'échéance OPCO porte l'établissement dont l'OPCO indique le SIRET sur l'échéance, ou « Siège » quand c'est le SIRET de la société ; un SIRET inconnu bloque le brouillon (« SIRET … inconnu : ajoutez l'établissement dans Administration › Sociétés »). Une facture validée garde l'établissement imprimé, même s'il est modifié ou supprimé ensuite.

**Section « Devis »** de la société :

- **Logo** : PNG ou JPEG, 1 Mo au maximum (un SVG ou un fichier renommé est refusé) ; enregistrez d'abord la société, puis ajoutez-le. Il est intégré au PDF des devis et, pour la société par défaut, affiché dans la barre latérale. **Supprimer le logo** le retire. Chaque changement est journalisé (nom, taille et empreinte du fichier, jamais son contenu).
- **E-mail d'expédition des devis** (facultatif) : adresse d'où partent les devis et leurs relances. Vide : l'adresse du connecteur d'envoi. La connexion et le nom d'expéditeur restent ceux du connecteur ; les autres e-mails (factures, documents, code et lien de signature envoyés à part) ne changent pas. La messagerie doit autoriser le compte du connecteur à envoyer depuis cette adresse : alias ou « Envoyer en tant que » en SMTP, boîte couverte par l'autorisation de l'application pour Microsoft 365. Sinon le devis affiche « L'e-mail n'est pas parti ».
- **Préfixe de numérotation** : lettres majuscules et chiffres, 10 caractères au plus (`DEV` par défaut). Les numéros sont `<préfixe>-<année>-<numéro sur 4 chiffres>` (`CF-2026-0001`), sans trou, avec un compteur par préfixe et par année civile (heure de Paris) qui repart à 1 le 1er janvier. **Chaque société a son propre préfixe** dans l'organisme : un préfixe déjà pris est refusé (« Ce préfixe est déjà celui d'une autre société »). Pour une nouvelle société, remplacez donc le `DEV` proposé, déjà porté par la société créée à l'installation. Changer de préfixe ne renumérote pas les devis existants.
- **Durée de validité (jours)** : 1 à 365, 30 par défaut ; date « Valable jusqu'au » proposée sur un nouveau devis.
- **Conditions générales** et **Pied de page** (5 000 caractères chacun) : imprimés sur chaque devis, sous les lignes et en bas du document.

**Section « Factures »** de la société (0.9) :

- **Préfixe des factures** (`F` par défaut) et **préfixe des avoirs** (`AV` par défaut) : lettres majuscules et chiffres, 10 caractères au plus, **différents l'un de l'autre**. Les numéros sont `<préfixe>-<année>-<numéro sur 5 chiffres>` (`F-2026-00001`), sans trou, avec un compteur par société, par type (facture, avoir) et par année civile (heure de Paris) qui repart à 1 le 1er janvier. Changer de préfixe ne renumérote pas les pièces existantes. Un préfixe qui a déjà numéroté l'autre type de pièce de la société est refusé (« Ce préfixe a déjà servi pour un autre type de pièce. ») : les factures et les avoirs ne se croisent jamais.
- **Délai de paiement** : 0 à 60 jours (30 par défaut) ; l'échéance d'une facture = date d'émission + ce délai.
- **Pied de facture** (2 000 caractères) : texte libre imprimé sur chaque facture (RIB, précisions de règlement…). Les pénalités de retard et l'indemnité de 40 € sont ajoutées automatiquement aux factures destinées à un professionnel.
- Le **régime de TVA** de la société commande aussi les factures : exonérée, toutes les lignes sont à 0 % avec la mention d'exonération ; assujettie, taux par ligne (20 % proposé). Une facture validée garde le régime de sa validation.

**Régime de TVA : à décider à l'installation.** Le **régime de TVA** de la société (« Assujetti à la TVA » ou « Exonéré de TVA ») commande les devis : exonérée, toutes les lignes sont à 0 % et le devis et la facture portent la mention « Exonération de TVA, art. 261, 4-4° a du CGI » (document daté jusqu'au 31/12/2026), puis « Exonération de TVA, art. L. 213-93 du CIBS » à partir du 1er janvier 2027 (rédaction de l'expert-comptable, à confirmer par la loi de finances 2027) ; assujettie, chaque ligne a son taux (20 %, 10 %, 5,5 %, 2,1 % ou 0 %, 20 % proposé). Un organisme de formation peut relever de l'exonération de l'article 261-4-4° a du CGI ou être assujetti : Pour CAP FORMATION, l'expert-comptable a confirmé l'exonération de la formation professionnelle continue (attachée à l'activité, pas à la forme SCOP ; attestation de la DREETS à actualiser après la transformation) : régler « Exonéré de TVA » sur la société de formation. Les activités annexes taxables (location de salle, coaching…) relèvent de la franchise en base tant que leur chiffre d'affaires reste sous le seuil (37 500 €, peut-être 27 500 € en 2027) et demandent des comptes 706 distincts. Un brouillon suit le régime actuel de sa société ; un devis envoyé garde celui de son envoi (PDF archivé).

## 4. Utilisateurs et rôles

*Utilisateurs* liste les comptes (statut : actif, en attente d'activation, désactivé, dernière connexion) et les **invitations en attente**.

Inviter : **Inviter un utilisateur** → nom, adresse e-mail, rôle → **Envoyer l'invitation**. Un e-mail contenant le lien d'activation (usage unique, 24 h) est envoyé par le connecteur SMTP de l'organisme (voir *Connecteurs*), à défaut par la messagerie de l'instance ; l'invitation apparaît dans « Invitations en attente » avec sa date d'expiration. Si l'e-mail ne peut pas partir (serveur refusé, erreur SMTP) ou si aucune messagerie n'est configurée, l'invitation est conservée et le lien d'activation s'affiche une seule fois à l'écran, avec un bouton « Copier le lien » : transmettez-le vous-même à la personne invitée (journal : « Échec d'envoi de l'invitation », avec la raison). Il est impossible d'inviter une adresse qui a déjà un compte actif dans l'organisme. L'envoi est consigné dans le journal d'audit (« Invitation envoyée »).

Rôles disponibles : les sept rôles système (Administrateur de l'organisme, Direction, Admin (bureau), Chargé de relations, Assistant, Responsable DAS, Formateur) et les rôles personnalisés de l'organisme (voir § 10). Les changements de rôle sont consignés (« Changement de rôle »).

Autres actions de la liste :

- **Changer le rôle** : la personne est déconnectée de ses autres sessions pour que ses nouveaux droits s'appliquent aussitôt.
- **Désactiver** / **Réactiver** un compte (sessions révoquées à la désactivation). Vous ne pouvez pas désactiver votre propre compte, et **il doit toujours rester au moins un administrateur actif** : l'application refuse sinon, avec un message.
- **Renvoyer** une invitation (le lien précédent est annulé, nouveau délai de 24 h) ou la **Révoquer**.
- **DAS suivis** : choisissez les DAS d'un utilisateur dont un droit a le périmètre « Ses DAS » (par défaut le *Responsable DAS*). Il ne voit alors dans le CRM que les entreprises rattachées à ces DAS, et les personnes liées à ces entreprises ou, sans entreprise, rattachées à l'un de ces DAS. Sans DAS suivi, il ne voit aucune fiche pour ce droit. Les droits à un autre périmètre ne dépendent pas des DAS suivis. Un DAS utilisé comme DAS suivi ne peut pas être supprimé des référentiels (désactivez-le). **Formateur** : un compte relié à une fiche formateur a aussi les DAS de cette fiche (Formateurs › fiche › DAS, gérés par le responsable de DAS) ; la page Utilisateurs les affiche sous les DAS suivis avec la mention « géré par la fiche formateur », sans permettre de les changer. Les DAS suivis se cochent toujours ici (responsable de DAS) ; un rôle « DAS pris sur la fiche formateur » (Formateur par défaut, § 10) n'a rien à cocher.

## 5. Référentiels

Les listes de valeurs (DAS, étapes du pipeline, types et résultats d'action, origines de contact, motifs de perte, motifs d'annulation des devis, types d'établissement, secteurs, tailles d'entreprise, priorités, modes de financement, situations professionnelles, formes juridiques des organisations clientes, rôles dans la décision ; pour les dossiers et sessions : types de financeur, motifs d'abandon, motifs d'annulation, catégories de stagiaires (BPF), niveaux de diplôme, modalités de formation - voir § 15) sont **propres à votre organisme**. Pour chaque liste vous pouvez ajouter, renommer, réordonner, désactiver / réactiver et supprimer des valeurs.

**Lire la page** : à gauche, les listes sont rangées en neuf thèmes (Commercial, Fiches CRM, Dossiers et financement, Sessions et stagiaires, Candidatures et admissions, Facturation, Marchés et appels d'offres, Qualité, Région), avec une recherche sur le nom et l'usage de la liste ; un seul thème est ouvert à la fois (au départ, celui de la liste ouverte) : ouvrir un thème replie l'autre, un clic sur le thème ouvert le referme, et une recherche ouvre tous les thèmes qui y répondent. À droite, la liste choisie dit en une phrase à quoi elle sert ; chaque valeur montre son libellé et, en petit dessous, ses réglages (probabilité, planning, indemnité facturée…, « Valeur système », « Utilisée »). Le crayon modifie la valeur ; le menu **⋯** la monte, la descend, la désactive ou la supprime ; le glisser-déposer change aussi l'ordre. Les valeurs inactives sont regroupées en bas, sous **Inactives**. La liste ouverte figure dans l'adresse (`?liste=…`) : un lien ou un enregistrement y ramène.

- Les étapes du pipeline portent une **probabilité de closing** (0 à 100), reprise par une opportunité à chaque changement d'étape ; les étapes « gagné » et « perdu » ont une probabilité fixe (100 / 0) et un **motif de perte** est exigé pour « perdu » (liste **Motifs de perte**). Une étape désactivée disparaît des colonnes du pipeline ; les opportunités qui y sont gardent leur étape.
- Les **types d'action** ont un champ **Planning commercial** : *Rendez-vous* (planning de la semaine, **Compte rendu de RDV**, accueil « Prochains rendez-vous », agenda iCal / Outlook) ou *Appel* (planning et agenda, s'il a une échéance) ; vide, le type n'y apparaît pas. Chez CAP FORMATION : « Prise de rendez-vous » et « Rendez-vous physique » (rendez-vous), « Appel » (appel). Le réglage s'applique aussitôt, y compris aux actions existantes.
- **Étape d'un devis envoyé** (étapes du pipeline) : une seule étape ouverte porte cette case (badge « Étape du devis envoyé ») ; à l'envoi d'un devis, l'opportunité y avance si elle est à une étape antérieure (jamais en arrière, jamais depuis une affaire close). Cocher une autre étape retire la case de la précédente ; une étape gagnée ou perdue ne peut pas la porter ; sans étape cochée, l'envoi ne déplace pas l'opportunité. Chez CAP FORMATION : « Proposition » (posée à l'installation et par la mise à jour, sans écraser un choix déjà fait).
- Une valeur **système** ne peut être ni désactivée ni supprimée.
- Une valeur **déjà utilisée** ne peut pas être supprimée : désactivez-la, elle n'est plus proposée mais l'historique reste lisible.
- Les libellés sont uniques au sein d'une liste.

## 6. Connecteurs (messagerie SMTP, Microsoft 365)

*Connecteurs* regroupe les liens avec les logiciels externes. Le connecteur **SMTP** fait envoyer les e-mails (devis, invitations) par votre propre serveur de messagerie.

1. Ouvrez le connecteur **SMTP**.
2. Renseignez le serveur (hôte), le port, le chiffrement (TLS, SSL ou aucun), l'adresse et le nom d'expédition, puis l'identifiant et le mot de passe.
3. **Tester la connexion** : le résultat s'affiche sans bloquer l'écran (10 secondes maximum).
4. Cochez **Activé** et enregistrez.

Un réglage peut s'appliquer à tout l'organisme ou à une société précise (la société prend alors le pas). Les identifiants sont stockés **chiffrés** et ne sont jamais réaffichés : laisser un champ vide conserve la valeur actuelle ; l'effacement est une action explicite. Les adresses locales ou de réseau interne sont refusées selon la politique de l'installation (`TMS_ALLOW_INTERNAL_SMTP_HOSTS`, `TMS_ALLOW_PRIVATE_SMTP_HOSTS` ; pour l'intelligence artificielle, `TMS_ALLOW_LOCAL_AI`, voir `connectors.md`). Chaque envoi ou test est tracé dans le journal d'exécution du connecteur, et une exécution en échec peut être rejouée. Pour ajouter un autre connecteur, voir `connectors.md`.

Le connecteur **Microsoft 365 (envoi des e-mails)** fait partir tous les e-mails d'Octopus-ERP (devis, plaquettes, invitations) depuis **une boîte Microsoft 365** de l'organisme, au lieu d'un serveur SMTP. Il se règle pour tout l'organisme (pas par société), demande une application déclarée dans Azure avec la permission **d'application** `Mail.Send` limitée à cette boîte, et **Tester la connexion** envoie un e-mail de test à votre adresse. Il prime sur le SMTP de l'organisme (non sur celui d'une société). Procédure pas à pas : `connectors.md`, section « Connecteur Microsoft 365 (envoi des e-mails) ».

Le connecteur **Microsoft 365** envoie les rendez-vous et appels planifiés des utilisateurs qui ont **connecté Outlook** (**Paramètres › Mon agenda**) dans leur agenda Outlook. Il demande une application déclarée dans Azure (identifiant de l'annuaire, identifiant client, secret) : la procédure pas à pas est dans `connectors.md`, section « Connecteur Microsoft 365 ». Sans ce connecteur, chacun peut toujours s'abonner à son **lien iCal** privé (même écran), qui ne demande aucun réglage.

Le connecteur **Wazo (téléphonie)** relie Octopus-ERP au standard Wazo. Cette première étape règle et teste l'accès, puis relie chaque compte à son utilisateur Wazo (lien « Relier les utilisateurs à leur poste » de la configuration) ; elle ne relève encore aucun appel. Compte à créer sur le standard et droits à lui donner : `connectors.md`, section « Connecteur Wazo (téléphonie) ».

## 7. Journal d'audit

Historique **en lecture seule et non modifiable** (même par l'administrateur ou en base : un déclencheur PostgreSQL refuse toute modification ou suppression) des évènements de l'organisme : création, modification, suppression et restauration des fiches (avec anciennes et nouvelles valeurs, les secrets étant remplacés par « [masqué] »), connexions et échecs, déconnexions, activation / désactivation de la 2FA, changements de rôle, invitations, changements des paramètres de sécurité, exports.

Filtres : utilisateur, évènement, type d'objet, période (du / au). Chaque ligne indique la date (heure de Paris), l'utilisateur, l'évènement, l'objet concerné, le détail et l'adresse IP. La liste est paginée par 50.

## 8. Sécurité

*Sécurité* (permission `settings.security`) règle deux paramètres, propres à l'organisme :

| Paramètre | Valeurs | Défaut |
|---|---|---|
| Imposer la double authentification à tous les comptes | oui / non | non |
| Déconnexion après inactivité | 15 à 480 minutes | 120 |

- **Double authentification imposée** : chaque compte non encore enrôlé est redirigé vers la page d'activation à sa prochaine action.
- **Inactivité** : une session sans aucune requête pendant la durée choisie est fermée ; l'utilisateur est renvoyé vers la page de connexion avec le message « Votre session a expiré après une période d'inactivité ». Le contrôle ne concerne ni la page de santé `/health`, ni les visiteurs non connectés. La nouvelle durée s'applique dès la requête suivante.
- La durée de vie de session du framework (`SESSION_LIFETIME`, 480 minutes par défaut) est un plafond d'inactivité lui aussi : elle doit rester **au moins égale** à la plus grande durée que vous réglez ici (480), sinon la session expire plus tôt que prévu. C'est ce réglage par organisme qui fait foi en dessous.
- Il n'y a pas de « Se souvenir de moi » : un cookie de reconnexion survivrait à l'expiration. Les anciens cookies de ce type sont refusés et la personne est renvoyée vers la connexion.
- Chaque modification est consignée dans le journal d'audit (« Paramètres de sécurité modifiés », valeurs avant / après).

Autres garanties (non paramétrables) : mots de passe Argon2id d'au moins 12 caractères, limitation du nombre d'essais de code 2FA, codes de récupération à usage unique, journal d'audit non modifiable, isolation stricte des données entre organismes.

### Modèles d'e-mails

Administration › **Modèles d'e-mails** (droit `settings.mail_templates` : l'administrateur par défaut). Six e-mails sont modifiables (objet de 200 caractères au plus, texte brut de 10 000 caractères au plus) :

- **Envoi d'un devis** et **Relance d'un devis** : proposés dans la fenêtre d'envoi, toujours modifiables au cas par cas avant l'envoi ; le PDF est joint par le système.
- **Envoi d'une plaquette** (modèle `brochure`) : proposé dans la fenêtre « Envoyer une plaquette » (variables `{destinataire}`, `{commercial}`, `{organisme}`), toujours modifiable avant l'envoi ; les plaquettes choisies sont jointes par le système (20 Mo au plus en tout), le message part en texte simple. Droits : envoyer demande `crm.activities.update`, télécharger une version depuis l'historique `catalogue.view`.
- **Invitation d'un utilisateur** : votre texte (la première ligne sert de formule d'appel) ; le bouton d'activation, la durée de validité du lien et la mention « Si vous n'attendiez pas cette invitation » sont toujours ajoutés.
- **Récapitulatif quotidien des relances** : le texte avant `{actions}` sert d'introduction, celui après de signature ; la liste des actions et le lien vers « À faire » restent générés. `{actions}` est obligatoire.
- **Rattrapage d'émargement** (`attendance_catch_up`, `{lien}` obligatoire) et **Code de rattrapage d'émargement** (`attendance_catch_up_code`, `{code}` obligatoire) : le lien personnel envoyé au stagiaire qui n'a pas signé une demi-journée, puis le code qui valide sa signature à distance.
- **Action confiée** (modèle `activity_assigned`) : envoyé à l'utilisateur à qui une action à faire est confiée (« Attribuer à » à la création, « Confier à… » ou « Modifier »), jamais à celui qui la confie. Variables `{auteur}`, `{type}`, `{objet}`, `{echeance}` (« 20/11/2026 à 09:00 », heure de Paris), `{motif}` (« - » s'il est vide), `{message}` (message facultatif de « Confier à… », vide sinon) et `{lien}` (obligatoire : ouvre l'action dans « À faire »). Le compte rendu et la suite à donner n'y figurent jamais.

Chaque modèle liste ses **variables** (`{numero_devis}`, `{societe}`, `{destinataire}`, `{montant_ttc}`, `{date_validite}`, `{commercial}`, `{organisme}`, `{prenom_utilisateur}`…) : un clic les insère à l'endroit du curseur. Une variable inconnue ou une accolade mal formée est refusée à l'enregistrement. Rien n'est interprété comme du code : chaque `{variable}` est simplement remplacée par sa valeur, en texte (échappée dans les e-mails HTML). **Aperçu** montre le résultat avec des données d'exemple ; **Envoyer un e-mail de test** l'envoie à votre adresse par la messagerie de l'organisme (objet préfixé « [Test] », 10 par minute au plus) ; **Rétablir le modèle par défaut** reprend le texte d'Octopus-ERP. Les e-mails de sécurité (réinitialisation du mot de passe, double authentification, alertes d'exploitation) sont affichés en lecture seule (« modèle système »). Les modèles sont propres à chaque organisme et journalisés.

## 9. Récupérer l'accès administrateur

Deux commandes d'exploitation, lancées sur le serveur, rétablissent l'accès sans jamais afficher ni fixer de mot de passe. Elles agissent dans un seul organisme (`--tenant=<identifiant>`, par défaut celui de l'installation) et sont consignées dans le journal d'audit.

```bash
cd /opt/tms
# Nouveau lien d'activation (24 h, usage unique) pour un compte qui n'a jamais choisi son mot de passe :
docker compose -f compose.prod.yaml --env-file .env exec app php artisan tms:user:activation-link admin@exemple.fr
# … ou invitation d'une nouvelle adresse, avec son rôle :
docker compose -f compose.prod.yaml --env-file .env exec app php artisan tms:user:activation-link secours@exemple.fr --role=admin_organisme --name="Admin de secours"
# Téléphone et codes de récupération perdus : réinitialise la 2FA et ferme toutes les sessions du compte.
docker compose -f compose.prod.yaml --env-file .env exec app php artisan tms:user:reset-2fa admin@exemple.fr
```

- `tms:user:activation-link` affiche le lien à transmettre au seul titulaire de l'adresse ; tout lien précédent est annulé. Un compte déjà activé est refusé : utilisez « Mot de passe oublié » sur la page de connexion. Journal : « Lien d'activation réémis » (`users.activation_reissued`).
- `tms:user:reset-2fa` efface le secret et les codes de récupération ; un administrateur ou un membre de la direction devra enrôler un nouvel appareil à sa prochaine connexion. Journal : `auth.2fa_reset_by_operator`.
- Rôles possibles pour `--role` : `admin_organisme`, `direction`, `commercial` (rôle « Admin (bureau) »), `charge_relations`, `assistant`, `responsable_das`.

## 10. Rôles et droits

### Les droits, par domaine

Chaque domaine du CRM a ses droits **Consulter**, **Créer et modifier** (créer est inclus dans « modifier ») et **Supprimer**. Un rôle peut donc, par exemple, voir les devis sans pouvoir les modifier. L'écran regroupe les droits en neuf thèmes : *Entreprises et personnes*, *Opportunités*, *Devis*, *Actions et agenda*, *Chiffre d'affaires*, *Partenaires*, *Catalogue*, *Imports, exports et RGPD*, *Administration*.

| Droit | Ce qu'il permet |
|---|---|
| `crm.fiches.view` / `.update` / `.delete` | Voir les entreprises et personnes (rattachements, notes, pièces jointes) ; les créer et les modifier ; les mettre à la corbeille et les restaurer |
| `crm.merge` | Fusionner deux fiches en double |
| `crm.opportunities.view` / `.update` / `.delete` | Voir les opportunités et le pipeline ; les créer, les modifier, changer leur étape ; les mettre à la corbeille |
| `crm.quotes.view` / `.update` / `.delete` | Voir les devis et leur PDF ; créer, modifier, envoyer, relancer, enregistrer la réponse du client, **Nouvelle version** ; supprimer un brouillon |
| `crm.activities.view` / `.update` / `.delete` | Voir les actions, **À faire**, **Planning**, **Mon agenda** (iCal, Outlook) ; les créer, les modifier, les terminer, les reporter, saisir un compte rendu de RDV ; les supprimer |
| `crm.activities.team` | **À faire › Équipe** et planning d'un collègue (remplace l'ancien test « administrateur ou direction ») |
| `crm.revenue.view` | Consulter le chiffre d'affaires par DAS (à périmètre) |
| `crm.partners.view` | Consulter les partenaires : mouvements, marges, cartes « CA partenaires » (à périmètre) |
| `crm.partners.manage` | Gérer les partenaires : saisir les mouvements et le réel (à périmètre) ; les formations partenaires demandent le périmètre « Tout » |
| `crm.partners.delete` | Supprimer les formations partenaires : supprimer une formation utilisée avec ses mouvements, sur justification (demande « Gérer les partenaires » ; administrateur seul par défaut) |
| `crm.revenue.manage` | Fixer les objectifs de chiffre d'affaires |
| `crm.import`, `crm.export`, `crm.gdpr` | Imports ; exports Excel des listes ; écran RGPD, export des données d'une personne, anonymisation, durée de conservation |
| `catalogue.view` | Menu **Catalogue** : voir les formations (tout le catalogue, quel que soit le DAS) ; voir et télécharger les plaquettes |
| `catalogue.manage` (« Modifier le catalogue ») | Créer, modifier, désactiver une formation ; importer un catalogue (avec `crm.import`) ; déposer et modifier des plaquettes |
| `catalogue.delete` | Supprimer une formation ; mettre une plaquette à la corbeille |

Les dossiers et sessions (lot 2a) ont deux domaines de plus, eux aussi à périmètre, dans les thèmes *Dossiers* et *Sessions et inscriptions* :

| Droit | Ce qu'il permet |
|---|---|
| `sessions.dossiers.view` / `.update` / `.delete` | Voir les dossiers de formation, leurs lignes, leur prix et leurs financements ; créer un dossier (depuis un devis accepté ou à la main), modifier ses lignes et ses financements, changer son état ; le mettre à la corbeille et le restaurer |
| `sessions.sessions.view` / `.update` / `.delete` | Voir les sessions, leur calendrier et leurs inscrits ; planifier et modifier les sessions, inscrire et désinscrire des stagiaires, enregistrer un abandon ; mettre une session à la corbeille |

Inscrire un stagiaire depuis un dossier demande les deux : modifier la session et consulter le dossier. « Ses fiches » = responsable ou créateur du dossier ou de la session ; « Ses DAS » = DAS du dossier, DAS de la formation de la session.

Les factures (0.9) ajoutent le thème *Factures*, à périmètre (celui du dossier : « Ses fiches », « Ses DAS », tout l'organisme) :

| Droit | Ce qu'il permet |
|---|---|
| `finance.invoices.view` (« Consulter les factures ») | Menu **Finance** : À facturer, Factures ; voir factures, avoirs, PDF, export CSV ; bloc Facturation d'un dossier |
| `finance.invoices.manage` (« Préparer les factures ») | Régler le rythme d'un dossier ; préparer et modifier les brouillons ; créer un brouillon d'avoir ; envoyer et renvoyer |
| `finance.invoices.validate` (« Valider les factures ») | Valider une facture ou un avoir ; **Vérifier l'intégrité** |
| `finance.payments.manage` (« Enregistrer les règlements », 0.9.1, **sans périmètre** : tout l'organisme) | Menu **Finance › Règlements** : saisir, modifier, supprimer un règlement et sa répartition sur les factures |
| `finance.funders.view` (« Consulter les financeurs », **sans périmètre**) | Menu **Finance › Financeurs** : annuaire, règles de facturation et encours de chaque financeur |
| `finance.funders.manage` (« Gérer les financeurs », **sans périmètre**) | Ajouter des financeurs (annuaire ou fiche existante) et modifier leurs règles de facturation |

**Défauts** (accordés une fois par `tms:permissions:sync` lors de la mise à jour vers la 0.9.0) : administrateur de l'organisme, direction et Admin (bureau), les trois droits ; chargé de relations et assistant, *Consulter* et *Préparer* ; Responsable DAS et Formateur, aucun. Seuls l'administrateur et la direction valident par défaut. Le menu **Finance › Réglages de facturation** exige `finance.settings`. **Financeurs** : `finance.funders.view` et `finance.funders.manage` sont accordés une fois à l'administrateur et à la direction par `tms:permissions:sync`. **0.9.1** : `finance.payments.manage` est accordé une fois à l'administrateur et à la direction par `tms:permissions:sync` ; **Finance › À relancer** et l'envoi des relances suivent `finance.invoices.manage` et son périmètre.

Le planning (0.8.0) ajoute les thèmes *Planning et présences* (droits à périmètre) et *Formateurs et salles* (organisme entier) :

| Droit | Ce qu'il permet |
|---|---|
| `sessions.seances.view` / `.manage` | Voir le planning des séances, leurs formateurs et leurs salles ; créer, déplacer, annuler, supprimer des séances, générer les séances d'un module |
| `sessions.attendance.manage` | Saisir les présences des séances et les heures réalisées par mois |
| `sessions.attendance.close` | Clôturer un mois de présences d'une session et le rouvrir (motif obligatoire) |
| `sessions.attendance.advance_entry` | **Faire entrer un stagiaire en formation** : depuis l'écran d'émargement en ligne, avancer la date d'entrée d'un inscrit au jour de la demi-journée pour qu'il puisse signer (droit à périmètre ; par défaut administrateur, direction et Responsable de DAS sur « Ses DAS »). L'écran d'émargement exige aussi « Saisir les présences » |
| `sessions.trainers.manage` | Menu **Formateurs** (droit à périmètre : « Ses fiches » = formateurs créés par l'utilisateur ou liés à son compte ; « Ses DAS » = formateurs d'un DAS suivi **ou sans DAS** ; tout l'organisme ; Responsable de DAS : Ses DAS par défaut) : déclarer des formateurs, leur statut, leurs DAS, leurs indisponibilités, leur compte ; bloc « Formateur » des fiches Personne |
| `sessions.trainers.validate_unavailabilities` | Menu **Indisponibilités à valider** et ligne « À traiter » (0.15.65, droit à périmètre : « Ses fiches » = formateurs créés par l'utilisateur ; « Ses DAS » = formateurs rattachés à un DAS suivi, **jamais ceux sans DAS** ; tout l'organisme) : valider ou refuser (motif facultatif) les indisponibilités saisies par les formateurs dans « Mon planning » ; jamais les siennes. Accordé une fois par `tms:permissions:sync` à l'administrateur, à la direction (et Admin (bureau)) et au Responsable DAS (Ses DAS) |
| `sessions.rooms.manage` | Administration › **Salles et fermetures** |

Les séances et présences suivent le périmètre de leur session (« Ses fiches », « Ses DAS »). « Consulter les séances » et « Saisir les présences » proposent aussi le périmètre **Ses séances** : les séances dont l'utilisateur est le formateur (fiche formateur liée à son compte), et les sessions qui les portent, en lecture. Ce périmètre n'est proposé, ni appliqué, pour aucun autre droit.

Les droits d'**administration** (`users.manage`, `roles.manage`, `companies.manage`, `references.manage`, `connectors.manage`, `audit.view`, `exports.run`) sont inchangés ; les paramètres ont un droit par écran (« Mise à jour : droits rangés par module » ci-dessous).

**Mes apprenants (formateur)** : aucun droit nouveau. La page suit le droit « Consulter les séances » et le lien entre l'utilisateur et sa fiche
formateur ; elle ne donne jamais le droit de voir les sessions des autres. La saisie d'une présence depuis le suivi exige
« Saisir les présences » (sur ses seules séances).

### Périmètres

Les droits **Consulter**, **Créer et modifier**, **Supprimer** des quatre domaines, ainsi que « Consulter le chiffre d'affaires », ont un **périmètre**, réglé par une liste à côté de la case :

- **Ses fiches** : uniquement ce dont l'utilisateur est le **responsable** ou le **créateur** (fiche, opportunité ou action). Un devis est « à soi » quand son opportunité l'est ou qu'il en est le créateur. Une fiche sans responsable créée par un collègue n'est pas visible ; celle qu'il vient de créer lui-même l'est.
- **Ses DAS** : ce qui touche les DAS qu'il suit (**DAS suivis** de la page Utilisateurs). Sans DAS suivi, rien n'est visible. Pour les actions, « Ses DAS » couvre aussi celles dont il est le **responsable** (consulter et modifier, jamais supprimer), même sur une fiche hors de ses DAS.
- **Tout l'organisme** : tout.
- **Ses séances** (« Consulter les séances » et « Saisir les présences » seulement) : les séances dont il est le formateur.

Le périmètre d'un droit sans réglage enregistré vaut « Tout l'organisme ». Les périmètres de consultation et de modification sont indépendants : avec « Consulter : Ses DAS » et « Modifier : Tout l'organisme », une fiche hors de ses DAS reste introuvable (404), même par son adresse directe. Créer un devis (ou une nouvelle version) exige de voir son opportunité ; modifier ou supprimer un devis existant suit les périmètres des droits « Devis » eux-mêmes. Un droit détenu par une permission accordée directement à un utilisateur (hors rôle, sans écran pour le faire) vaut « Tout l'organisme ».

- **Import** (`crm.import`) : l'import ne complète que les fiches du périmètre « Créer et modifier » des fiches de l'utilisateur qui le lance. Une ligne qui correspond (SIRET, e-mail, identifiant source, fiche d'une note) à une fiche existante hors de ce périmètre est **ignorée** avec le motif « Fiche existante hors de votre périmètre », sans modifier la fiche ni créer de doublon ; le rapport et la simulation l'indiquent. L'écran « Rôles et droits » le rappelle sous le droit.
- **Chiffre d'affaires sous « Ses DAS »** : le détail d'un DAS liste les devis dont une ligne porte ce DAS, même si l'opportunité du devis est rattachée à un DAS que l'utilisateur ne suit pas ; le lien vers ce devis aboutit alors à une page introuvable (404).

### Droits par défaut

Un nouvel organisme reçoit ces droits (identiques au comportement de la version 0.4, plus les nouveautés) :

| Rôle | Fiches, opportunités, devis, actions | Autres droits |
|---|---|---|
| Administrateur de l'organisme | Consulter, modifier, supprimer, périmètre « Tout » | `crm.activities.team`, chiffre d'affaires (consulter « Tout », objectifs), `catalogue.delete`, fusion, import, export, RGPD, catalogue |
| Direction | Consulter, « Tout » | `crm.activities.team`, chiffre d'affaires (consulter « Tout », objectifs), `catalogue.delete`, export, RGPD, catalogue |
| Admin (bureau) | Comme la direction | Comme la direction (voir ci-dessous) |
| Chargé de relations | Consulter, modifier, supprimer, « Tout » | Chiffre d'affaires : consulter « Ses fiches » ; fusion, import, export, consulter le catalogue |
| Assistant | Consulter, modifier, « Tout » ; supprimer des actions (`crm.activities.delete`) | Consulter le catalogue |
| Responsable DAS | Consulter, « Ses DAS » | Chiffre d'affaires : consulter « Ses DAS » ; export, consulter le catalogue |
| Formateur | Aucun | Aucun droit CRM, devis, catalogue, export, dossier ni financement |

Dossiers et sessions (`tms:permissions:sync` les accorde une fois aux rôles existants lors de la mise à jour) : l'administrateur a tous les droits ; la direction et l'Admin (bureau) consultent ; le chargé de relations et l'assistant consultent, créent et modifient ; le Responsable DAS consulte « Ses DAS ».

Planning (0.8.0, accordé une fois de la même façon, rôle Formateur créé dans chaque organisme) : l'administrateur, la direction et l'Admin (bureau) ont les six droits ; le chargé de relations et l'assistant ont tout sauf « Clôturer les présences » ; le Responsable DAS consulte les séances et gère les formateurs (`sessions.trainers.manage`, droit à périmètre) sur « Ses DAS » ; le **Formateur** a « Consulter les séances » et « Saisir les présences » sur « Ses séances », rien d'autre. Un utilisateur qui n'a que des droits « Ses séances » voit un menu réduit à **Mon planning** (l'accueil l'y renvoie).

**Mise à jour vers la 0.8.0** : le septième rôle système « Formateur » est créé dans chaque organisme. Si un rôle **personnalisé** s'appelle déjà « Formateur », deux rôles porteront ce libellé : renommez le rôle personnalisé (Rôles et droits › Renommer).

**Admin (bureau)** (2026-12-01) : l'ancien rôle « Commercial » s'affiche désormais « Admin (bureau) » (nom technique inchangé : `commercial`, à utiliser pour `--role`). Ses droits et périmètres par défaut sont, pour le moment, ceux de la direction (y compris « Revenir aux droits par défaut »). La double authentification n'est pas imposée : réglez-la dans l'en-tête de sa colonne. À la mise à jour, dans chaque organisme existant, le rôle est **complété** : il reçoit les droits que détient le rôle Direction de l'organisme (hors gestion des utilisateurs, des rôles et des connecteurs), avec le périmètre de la direction quand il est plus large ; aucun droit déjà accordé n'est retiré et aucun périmètre n'est réduit. Un droit que l'administrateur avait retiré à la direction n'est pas donné à l'Admin (bureau).

### Correspondance avec les anciens droits (mise à jour vers la 0.5.0)

La migration convertit **automatiquement** les droits de chaque organisme, rôle par rôle : chaque utilisateur garde exactement ses accès, un droit que vous aviez retiré reste retiré, et un Responsable DAS reste limité à ses DAS (périmètre « Ses DAS »).

| Ancien droit | Nouveaux droits |
|---|---|
| `crm.view` | `crm.fiches.view`, `crm.opportunities.view`, `crm.quotes.view`, `crm.activities.view` |
| `crm.update` | `crm.fiches.update`, `crm.opportunities.update`, `crm.quotes.update`, `crm.activities.update`, et `crm.activities.delete` (retirer une action faisait partie de « modifier ») |
| `crm.create` | aucun droit propre : absorbé par les droits « Créer et modifier » |
| `crm.delete` | `crm.fiches.delete`, `crm.opportunities.delete`, `crm.quotes.delete`, `crm.activities.delete` |
| `catalogue.manage` | `catalogue.manage` (renommé « Modifier le catalogue ») et `catalogue.delete` |
| (nouveaux) | `crm.activities.team`, `crm.revenue.view`, `crm.revenue.manage` : accordés une fois selon le tableau des droits par défaut |

Un rôle qui n'avait que `crm.create` sans `crm.update` ne reçoit aucun droit de modification (aucun rôle par défaut n'est dans ce cas). La migration crée aussi de nouveaux index sur les tables des fiches : le verrou est bref lors de la mise à jour.

### Mises à jour

À chaque installation ou mise à jour (`ops/migrate.sh` lance `php artisan tms:permissions:sync`), la synchronisation accorde à chaque organisme les droits par défaut **nouveaux** de chaque rôle, une seule fois : un droit que vous avez retiré n'est pas rétabli. La matrice rôle → droit est propre à chaque organisme.

### L'écran « Rôles et droits »

Administration › **Rôles et droits** (droit `roles.manage`, accordé au seul administrateur). L'écran montre **un rôle à la fois** : la liste des rôles à gauche (sous chaque nom, les modules qu'il utilise), le rôle choisi à droite. L'adresse garde le rôle choisi (`?role=`).

- **En-tête du rôle** : nombre d'utilisateurs, interrupteurs « Double authentification obligatoire » et « DAS pris sur la fiche formateur » (activé d'office pour *Formateur* : ses titulaires n'ont pas de DAS suivis sur la page Utilisateurs, leurs « Ses DAS » sont ceux de leur fiche formateur ; l'activer efface leurs DAS suivis) et menu **Renommer** / **Revenir aux droits par défaut** (avec confirmation : remet exactement le tableau ci-dessus pour un rôle système, retire tous les droits d'un rôle personnalisé) / **Supprimer**. Un rôle **sans** double authentification obligatoire qui détient « Gérer la sécurité », « Régler la conservation RGPD », « Gérer le bac à sable », « Gérer les sauvegardes », « Consulter le journal d'audit » ou « Lancer les exports système » affiche un avertissement (non bloquant).
- **Cinq modules** : CRM, Formations, Finances, Qualité, Admin, chacun avec un **interrupteur**, le compteur « n droits sur m » et ses droits rangés par thème. Activer un module accorde d'un coup tous ses droits (rôle système : périmètres par défaut ; rôle personnalisé : « Ses DAS » ; un droit déjà accordé garde son périmètre) ; le désactiver retire tous ses droits, après confirmation. Un module actif apparaît dans la barre latérale ; les cases règlent ensuite finement ce que le rôle y fait.
- **Dépendances** : certains droits exigent un droit « Consulter » (par exemple « Scanner les pièces d'identité » exige « Consulter les infos collectives »). Cocher le droit coche aussi celui dont il dépend ; décocher le droit « Consulter » décoche ceux qui en dépendent. Le message de l'écran le dit.
- **Cases** : chaque case est enregistrée aussitôt ; les utilisateurs du rôle ont leurs nouveaux droits dès leur page suivante, sans être déconnectés. La liste de périmètre est grisée tant que la case est décochée. « Modifié » signale un droit ou un périmètre qui diffère du défaut (rôles système).

### Mise à jour : droits rangés par module

La mise à jour qui range les droits par module découpe plusieurs droits larges, sans changer aucun accès : chaque rôle (et chaque utilisateur à qui l'ancien droit était donné directement) reçoit les nouveaux droits issus de l'ancien, avec le même périmètre quand le nouveau droit en a un.

| Ancien droit | Nouveaux droits |
|---|---|
| `settings.manage` (retiré) | `settings.security`, `settings.mail_templates`, `settings.document_texts`, `settings.automation`, `settings.custom_fields`, `settings.gdpr`, `settings.sandbox`, `crm.settings`, `sessions.settings`, `admissions.settings`, `finance.settings`, `marches.settings` |
| `admissions.candidatures.view` | `admissions.info_meetings.view` |
| `admissions.candidatures.update` | `admissions.info_meetings.manage`, `admissions.info_meetings.validate`, `admissions.positioning.manage`, `admissions.id_scan` |
| `admissions.sensitive.view` (garde le NIR) | `admissions.rqth.view`, `admissions.adaptation.view`, `admissions.interview_report.view` |

Ces droits sont enregistrés comme déjà proposés : `tms:permissions:sync` ne les accorde plus ensuite, et un droit retiré reste retiré.

### Rôles personnalisés

**Nouveau rôle** crée un rôle propre à l'organisme : libellé (unique, 80 caractères au plus), rôle dont reprendre les droits et périmètres (ou aucun) et double authentification (cochée par défaut). Le rôle apparaît ensuite dans la liste des rôles des invitations et du changement de rôle. Un rôle personnalisé se renomme et se supprime.

- **Suppression** : impossible tant qu'un utilisateur (actif **ou** désactivé) porte le rôle ou qu'une invitation non expirée le vise ; réattribuez-les d'abord. Les sept rôles système (Administrateur de l'organisme, Direction, Admin (bureau), Chargé de relations, Assistant, Responsable DAS, Formateur) ne se suppriment jamais ; leurs libellés se renomment.
- **DAS suivis** : un utilisateur dont un droit a le périmètre « Ses DAS » se voit attribuer ses DAS suivis sur la page Utilisateurs, sauf si son rôle prend ses DAS sur la fiche formateur ; sans DAS suivi, il ne voit aucune fiche pour ce droit. Un DAS suivi ne peut pas être supprimé des référentiels (désactivez-le).

### Double authentification par rôle

La double authentification est **toujours obligatoire** pour l'Administrateur et la Direction (interrupteur verrouillé). Pour les autres rôles, système ou personnalisés, l'interrupteur est libre ; elle est désactivée par défaut pour le Formateur. Quand elle devient obligatoire pour un rôle, ses utilisateurs déjà connectés sont envoyés vers l'activation à leur prochaine page, sans attendre une nouvelle connexion.

### Règles qui ne changent pas

- Le rôle **Administrateur de l'organisme** n'est pas modifiable (droits, périmètres, libellé, double authentification, suppression) : il garde tous les droits.
- **Gérer les utilisateurs** (`users.manage`), **Gérer les rôles et droits** (`roles.manage`) et **Gérer les connecteurs** (`connectors.manage`) ne s'accordent à aucun autre rôle, système ou personnalisé : qui les détiendrait pourrait se donner tous les droits (pour les connecteurs : faire passer la messagerie de l'organisme par son propre serveur et intercepter le lien d'invitation suivant).
- **Lancer les exports système** (`exports.run`), **Paramétrer la sécurité** (`settings.security`), **Régler la conservation RGPD** (`settings.gdpr`) et **Gérer le bac à sable** (`settings.sandbox`) sont des droits de niveau administrateur, signalés sur l'écran : les exports système portent sur tout l'organisme sans tenir compte des périmètres ; la sécurité règle les sessions et la conservation RGPD efface des données. Les modèles d'e-mails (`settings.mail_templates`) contiennent le texte de l'invitation. **Gérer les sauvegardes** (`backups.manage`) l'est aussi : l'export complet contient toutes les données de l'organisme.
- Chaque changement est journalisé (`roles.permission_granted`, `roles.permission_revoked`, `roles.scope_changed`, `roles.reset`, création, renommage, suppression d'un rôle, double authentification). Les modifications n'ont aucun effet sur un autre organisme, et une mise à jour ne rétablit jamais un droit retiré.

## 11. RGPD : durée de conservation et anonymisation

Depuis l'écran **RGPD** (permission `crm.gdpr`), le champ **Années après le dernier contact** fixe la durée de conservation des personnes **sans relation contractuelle** :

- de **1 à 10 ans**, **3 ans** par défaut ; la valeur est propre à l'organisme (réglage `gdpr.retention_years`) ;
- chaque modification est consignée dans le journal d'audit (« settings.gdpr_changed », valeurs avant / après) ;
- chaque nuit à 3 h 30 (heure de Paris), le traitement `tms:crm:gdpr-retention` inscrit les personnes dont le dernier contact (ou, à défaut, la création) dépasse la durée sur la liste **À anonymiser**, puis anonymise celles qui y figurent depuis **30 jours** et restent dépassées. Il envoie aux détenteurs de `crm.gdpr` un e-mail avec le nombre de personnes nouvellement listées (sans noms) ;
- sont **exclues** : les clients (particuliers clients, interlocuteurs rattachés à une entreprise cliente), les personnes déjà anonymisées ou fusionnées, celles marquées **Conserver** jusqu'à une date, et celles que le module Sessions retient pendant la même durée : stagiaire d'une inscription non annulée dont la session se termine dans la période (ou plus tard), particulier contractant ou contact d'un dossier créé dans la période, financeur (personne) d'un financement créé dans la période. Une personne déjà listée qui entre dans l'un de ces cas est retirée de la liste à la vérification suivante ;
- une anonymisation est reportée à la nuit suivante si un import est en cours ;
- l'anonymisation est **irréversible** : elle efface les données personnelles de la fiche, de son historique, des pièces jointes et des lignes d'import, et, dans les dossiers et sessions, les besoins d'adaptation et notes de ses inscriptions, les notes des financements qui la concernent et de ses dossiers de particulier (inscriptions, dossiers et montants restent) ; le journal d'audit ne contenant jamais de valeur personnelle en clair, il n'a rien à effacer. Un import peut encore être annulé pour ses autres lignes.

- **Factures (0.9)** : une facture ou un avoir **validé** est une pièce comptable à conserver **10 ans** (obligation légale, prioritaire sur l'effacement) : l'anonymisation d'une personne ne le modifie pas, même quand il la nomme (stagiaire d'une facture de financeur) ; elle **supprime ses brouillons** et ceux des dossiers où elle est ou a été stagiaire (ils se préparent à nouveau depuis « À facturer »). Les e-mails d'envoi conservent l'adresse et le message de chaque envoi, comme la pièce qu'ils accompagnent.

Ce traitement repose sur le **planificateur** (service `scheduler` de `compose.prod.yaml`) et sur le *worker* ; vérifiez qu'ils tournent (`docker compose ps`).

## 12. Imports : file d'attente et conservation

Les imports de fichiers (CRM) s'exécutent en arrière-plan.

- **Simulation** : file `imports` (superviseur Horizon `supervisor-imports`, connexion `redis-long`, 1 processus en développement, 2 en production, délai maximal de 15 minutes par fichier). L'**exécution** et l'**annulation** d'un import passent par la file par défaut, par tranches, et reprennent là où elles se sont arrêtées en cas d'interruption.
- **Suivre l'activité** : le tableau de bord **Horizon** (`/horizon`) de l'installation montre les files `default` et `imports` et les tâches en échec. Il est réservé à l'opérateur de la plateforme, désigné depuis le serveur : `docker compose exec app php artisan tms:platform-admin <e-mail>` (compte actif avec double authentification ; `--revoke` pour retirer). Un import qui n'avance plus affiche un message d'arrêt et peut être relancé ou marqué en échec depuis son rapport.
- **Surveillance** : toutes les 10 minutes, le traitement `tms:crm:import-watchdog` reprend **une fois**, depuis la dernière tranche enregistrée, un import en cours sans avancement depuis **15 minutes** (processus arrêté, serveur redémarré) ; s'il se bloque de nouveau, l'import est marqué **échoué** avec la raison (ce qu'il a créé reste annulable). Les deux évènements figurent dans le journal d'audit. Un import encore traité par son processus n'est jamais repris en double.
- **Lignes refusées par la base** : une ligne qu'une contrainte de la base refuse passe **en erreur** (code de l'erreur dans le rapport, aucune valeur dans les journaux techniques) ; l'import continue.
- **Type de fichier** : le contenu réel est vérifié au dépôt (un `.xlsx` doit être un classeur Office, un `.csv` du texte UTF-8 ou Windows-1252) ; un fichier renommé est refusé avec un message.
- **Taille** : le fichier déposé est limité en poids (le message de l'écran **Déposer le fichier** donne la limite) ; les gros fichiers sont lus en continu.
- **Conservation** : le traitement quotidien `tms:crm:purge-imports` (3 h 30) supprime le **fichier importé et les valeurs brutes** des lignes de plus de **30 jours**, et remplace le nom du fichier par `fichier-import.<ext>` (il peut contenir un nom de personne) ; les totaux, le rapport et l'historique restent. Le rapport Excel téléchargeable est conservé.
- **Pièces jointes des fiches en corbeille** : le traitement quotidien `tms:crm:purge-attachments` (3 h 45) efface du stockage les fichiers joints des entreprises et personnes **en corbeille depuis plus de 12 mois** ; la ligne reste dans l'historique avec la mention « Fichier supprimé » (même si la fiche est restaurée ensuite).
- **Stockage** : les pièces jointes et fichiers d'import sont rangés par organisme dans le stockage privé de l'application (hors dossier public) et sont inclus dans la sauvegarde restic.

## 13. Pipeline et relances : traitements planifiés

- **Récapitulatif quotidien** : chaque jour à **7 h 30** (heure de Paris), `tms:crm:daily-digest` envoie à chaque utilisateur qui l'a demandé (**Paramètres › Profil › Recevoir le récapitulatif quotidien**, désactivé par défaut) la liste de ses actions en retard et du jour. Aucun e-mail aux comptes désactivés, sans droit « Consulter les actions » (`crm.activities.view`), ni les jours sans action. L'envoi passe par la messagerie de l'organisme (connecteur SMTP).
- **Envoi vers Outlook** : file par défaut, en arrière-plan, quelques instants après chaque modification d'une action ; une indisponibilité de Microsoft est retentée pendant 24 h (journal d'exécution du connecteur, sans donnée personnelle).
- **Lien iCal** : l'adresse est privée (jeton aléatoire dont seule l'empreinte est stockée) et limitée en nombre d'appels ; un utilisateur désactivé, ou qui n'a ni « Consulter les actions » ni séance à publier (formateur lié, responsable de session avec « Consulter les séances »), n'obtient plus rien. Révoquer un lien : l'utilisateur le fait lui-même dans **Mon agenda** ; désactiver son compte coupe aussi le flux.
- Ces traitements reposent, comme les autres, sur le **planificateur** et le *worker* (voir § 11).

## 14. Devis : envoi, expiration et archives

- **Envoi des e-mails** : file par défaut, en arrière-plan, juste après l'enregistrement. Un envoi qui échoue est tenté 3 fois en tout (nouvel essai après 1 puis 5 minutes) ; ensuite le devis affiche « L'e-mail n'est pas parti » avec une raison fixe en français (code SMTP au plus, jamais le texte du serveur ni les adresses) et **Renvoyer**. Chaque essai figure dans le journal d'exécution du connecteur SMTP.
- **Expiration** : chaque nuit à **0 h 05** (heure de Paris), `tms:crm:expire-quotes` passe **Expiré** les devis envoyés ou relancés dont la validité est dépassée, dans chaque organisme (journalisé, visible dans l'historique).
- **PDF** : rendus par le service **Gotenberg** de la pile (voir `install.md`). Le PDF d'un devis envoyé est archivé dans le stockage privé (`tenants/<organisme>/quotes/<devis>/<numéro>.pdf`, inclus dans la sauvegarde) et n'est plus jamais régénéré. L'anonymisation d'une personne supprime les PDF de ses devis ; leur page affiche alors « Document supprimé (données anonymisées) ».
- Comme les autres traitements, l'envoi et l'expiration reposent sur le **planificateur** et le *worker* (voir § 11).

## 15. Dossiers et sessions : listes, droits et règle d'abandon (lot 2a)

Guide utilisateur : `sessions.md`.


- **Référentiels** (Administration > Référentiels) : *Types de financeur*, *Motifs d'abandon*, *Motifs d'annulation*, *Catégories de stagiaires (BPF)*, *Niveaux de diplôme* et *Modalités de formation* (Présentiel, Distanciel (classe virtuelle), FOAD / e-learning, Mixte ; obligatoire sur une session). Les valeurs par défaut sont créées à la mise à jour pour les organismes existants (migration `seed_sessions_reference_lists`, sans toucher à ce qui existe ni recréer une valeur supprimée) et à l'installation par le jeu de valeurs CAP FORMATION. Un motif d'abandon porte la case **Force majeure** (par défaut : Maladie, Accident) : un abandon pour ce motif n'entraîne jamais de dédit. Un type de financeur porte le champ **Financement initial d'un dossier** (une valeur au plus pour une entreprise contractante, une pour un particulier ; par défaut « Entreprise » et « Personnel », posés une fois pour les organismes existants par la migration `flag_default_funding_types`) : c'est le type du financement créé avec un dossier issu d'un devis ; sans valeur marquée, pas de financement initial. La situation professionnelle d'un stagiaire réutilise la liste existante *Situations professionnelles*.
- **Droits** : domaines *Dossiers* (`sessions.dossiers.*`) et *Sessions et inscriptions* (`sessions.sessions.*`, et `sessions.archive.export` « Exporter l'archive d'une session », à périmètre : administrateur, direction, Admin (bureau) et assistant tout, responsable DAS ses DAS ; il exige de consulter les sessions et n'ouvre aucune pièce de plus), voir § 10. Thème *Livrets* : `sessions.booklets.manage` (« Suivre les livrets » : observations du centre, grille, visites, visa des pages centre, entreprise et stage, envoi des liens à l'apprenti, au représentant légal, au stagiaire et au tuteur), à périmètre « Ses fiches », « Ses DAS », « Ses séances » ou « Tout » ; par défaut administrateur, chargé de relations et assistant tout, responsable DAS ses DAS, formateur « Ses séances » (`sessions.md` § 13). L'ancien droit `admissions.booklet.manage` (« Suivre le livret d'apprentissage ») n'existe plus : à la mise à jour, chaque rôle ou utilisateur qui l'avait sans `sessions.booklets.manage` reçoit ce dernier avec le même périmètre.
- **Export RGPD d'une personne** : il contient aussi ses inscriptions et ses dossiers ; toujours complet, il exige désormais, en plus des quatre droits « Consulter » du CRM, « Consulter les dossiers » et « Consulter les sessions » sur « Tout l'organisme ».
- **Corbeille et fusion** : une personne inscrite peut aller à la corbeille (ses inscriptions restent et reviennent avec elle) ; une fusion déplace sessions, dossiers, inscriptions et financements, et est refusée pour deux personnes inscrites sur la même session. L'annulation d'un import conserve les fiches qu'un dossier, une session, une inscription ou un financement nomme.
- **Règle d'abandon** (Formation › Règle d'abandon et suivi, droit `sessions.settings`) : *prorata seulement* (défaut) ou *prorata et dédit* de 1 à 100 %. Réglage `sessions.abandon_rule` de l'organisme (changement journalisé) ; un dossier pourra la remplacer par la sienne. Le lot 2a l'enregistre et l'affiche ; les heures suivies (2d) et la facturation (lot 3) l'appliqueront.

## 16. Planning : salles, fermetures et formateurs (0.8.0)

Guide utilisateur : `sessions.md` (§ 9).

- **Salles et fermetures** (Administration › Salles et fermetures, droit `sessions.rooms.manage`, qui couvre les salles **et** les périodes de fermeture) : une salle a un nom (120 caractères), une capacité facultative (places), une adresse facultative et un état actif / inactif ; seules les salles actives sont proposées au planning. Une salle utilisée par des séances ne se supprime pas : désactivez-la. Une **période de fermeture** (intitulé, du … au …, bornes incluses) est exclue de la génération des séances ; les jours fériés nationaux le sont d'office.
- **Formateurs** (menu Formation › Formateurs, droit `sessions.trainers.manage`) : voir `sessions.md`. Pour donner un accès au formateur, **Inviter à se connecter** sur sa page (visible avec `users.manage`) ouvre l'invitation habituelle préremplie (nom, e-mail, rôle Formateur). À l'activation du compte, il est lié automatiquement à la fiche formateur **si une seule** fiche formateur a cet e-mail (e-mail principal de la personne, sans tenir compte des majuscules) ; sinon, liez-le à la main (« Compte lié » sur la page du formateur). Un utilisateur qui reçoit le rôle Formateur (invitation ou changement de rôle) sans fiche formateur en reçoit une, créée avec une fiche Personne reprise par e-mail (une seule correspondance) ou nouvelle ; plusieurs formateurs avec son e-mail : rien n'est créé, liez à la main. Un compte n'est lié qu'à un formateur. Un formateur lié à son compte saisit lui-même ses indisponibilités dans « Mon planning » : elles attendent la validation d'un titulaire de `sessions.trainers.validate_unavailabilities` avant de compter dans les alertes du planning ; les gestionnaires (`sessions.trainers.manage`) les saisissent pour tous, validées d'office.
- **RGPD** : une personne formateur est conservée par l'annulation d'un import ; la fusion de deux personnes formateurs est refusée (supprimez d'abord l'une des deux fiches formateur) ; l'anonymisation efface les motifs de ses indisponibilités. Le motif d'une indisponibilité n'apparaît jamais en clair dans le journal d'audit.
- **Feuilles d'émargement et scans signés** (voir `sessions.md` § 10) : le PDF est généré par le service Gotenberg de la pile (comme les devis), à partir du nom et du logo de la **société par défaut** ; les scans signés (PDF, PNG, JPEG, 10 Mo) sont rangés dans l'espace privé de l'organisme (`tenants/<id>/attendance_sheets/`), inclus dans les sauvegardes de l'espace de fichiers. Ils ne se suppriment que par un gestionnaire de présences ; l'anonymisation d'un stagiaire les garde (preuve collective) sauf sur une session individuelle, et garde aussi présences et heures (elle n'en efface que les motifs).

## 17. Sauvegardes (0.8.2)

Guide d'installation et d'exploitation : `install.md` (« Sauvegardes » et « Déménager vers un autre serveur »).

- **Qui la voit** : Administration › Sauvegardes, droit « Gérer les sauvegardes » (`backups.manage`), distinct des autres paramètres ; donné par défaut à l'administrateur de l'organisme et, à la mise à jour 0.15.59, à tout rôle qui avait « Gérer les paramètres ». Droit de niveau administrateur (l'export contient toutes les données) : activez la double authentification du rôle qui le porte. En mode multi-organismes, la page et la pastille n'existent pas : l'hébergeur gère le serveur.
- **Contenu** : dernière sauvegarde (date en heure de Paris, résultat, message d'erreur en français en cas d'échec, taille, version, identifiant court), **copie hors site** (« Non configurée », « Configurée, dernière copie réussie », « Configurée, dernière copie échouée » ou « résultat inconnu »), liste des sauvegardes disponibles (au plus 60, avec leurs étiquettes : `manuel`, `export`, `pre-import`, `pre-update-…`, `version:…`) et un rappel de conserver hors du serveur le mot de passe des sauvegardes et la clé de l'application.
- **Durée de conservation** : toutes les sauvegardes des **7 derniers jours** sont gardées, même plusieurs le même jour (une sauvegarde manuelle ou de sécurité n'efface pas celle de la nuit) ; au-delà, seule la dernière de chaque jour reste, sur 14 jours, puis 8 semaines et 12 mois. Même règle sur le NAS.
- **États** : *Réussie* ; *Échouée* (alerte rouge avec le message) ; *Réussie depuis plus de 36 heures* (alerte) ; *Aucune sauvegarde connue* (alerte : le serveur n'a jamais écrit son état, ou le fichier est illisible ; la page n'affiche jamais « réussie » sans preuve).
- **Pastille** : point rouge sur « Sauvegardes » dans le menu des détenteurs de « Gérer les sauvegardes » (son libellé accessible donne le message « La dernière sauvegarde… ») quand la dernière sauvegarde a échoué, date de plus de **36 heures** ou est inconnue ; aucune alerte sur l'accueil. Le détail s'affiche en haut de la page.
- **Sauvegarder maintenant** : dépose une demande que le serveur lance aussitôt (étiquette `manuel`) ; le bouton est désactivé (« Sauvegarde demandée… », « Sauvegarde en cours… ») tant qu'une demande est en attente ou qu'une sauvegarde tourne, la page se met alors à jour d'elle-même toutes les 15 secondes, et la demande est inscrite au journal d'audit (« Sauvegarde demandée », qui et quand). Une demande que le serveur n'a pas prise en charge au bout de 10 minutes est signalée (« La demande n'a pas été prise en charge par le serveur. ») et peut être renouvelée. L'application ne lance rien elle-même et ne détient aucun secret de sauvegarde.
- **Copie sur le NAS** : se branche depuis la page (section « Copie sur le NAS » : adresse, port, utilisateur, dossier, mot de passe de l'utilisateur du NAS, puis « Brancher le NAS ») ou par la commande guidée `sudo /opt/tms/ops/nas-setup.sh` (voir `install.md`, « Copie sur un NAS en une commande »). Le mot de passe du NAS est chiffré dans le navigateur avec la clé publique du serveur (`storage/ops/request-key.pem`) : l'application ne peut pas le lire, il n'est ni journalisé ni gardé. Le serveur traite la demande (`ops/nas-apply.sh`), puis la page affiche le résultat (« Le NAS est branché… » ou la raison de l'échec) et la première copie démarre comme une sauvegarde ordinaire. Si le NAS ne présente plus le même code de sécurité, le branchement est refusé et la case « J'ai réinstallé ou remplacé ce NAS » apparaît. La carte affiche ensuite l'adresse du NAS, le dossier et la date de la dernière copie réussie (et la date du dernier essai s'il a échoué), lus dans l'état de la dernière sauvegarde (`backup-status.json`, champs `remote.host`, `remote.folder`, `remote.last_success_at`) : ils sont donc à jour quel que soit le moyen de branchement, mais n'apparaissent qu'après la première sauvegarde qui suit la mise à jour. « Arrêter la copie sur le NAS » retire le réglage. Un essai raté n'allume pas la pastille : l'ancien réglage continue de fonctionner.
- **Exporter pour déménager** : prépare un export chiffré (`ops/export-apply.sh`, même fichier que `ops/export.sh`, sans arrêt de l'application) avec un mot de passe choisi dans la page (12 caractères minimum, saisi deux fois) ; seul l'administrateur qui l'a demandé le télécharge, pendant 24 heures, puis l'export est effacé. Un seul export est gardé.
- **Gardes** : mot de passe Octopus-ERP reconfirmé (bouton « Confirmer mon mot de passe »), 5 demandes par heure et par utilisateur, une seule opération à la fois ; journal d'audit « Branchement du NAS demandé » (adresse et dossier), « Arrêt de la copie demandé », « Export demandé », « Export téléchargé », jamais de mot de passe. Un traitement sans résultat après 15 minutes est affiché comme échoué et peut être relancé.
- **Perte du serveur** : une machine neuve se reconstruit à partir du NAS par `install.sh --depuis-nas` (voir `install.md`, « Reconstruire le serveur depuis le NAS ») ; il faut le mot de passe des sauvegardes de l'ancien serveur. Faites l'exercice une fois par an sur une machine de test (« Exercice de reconstruction »).
- **Ce que la page ne fait pas** : ni restauration, ni import (commandes sur le serveur : `ops/restore.sh`, `ops/import.sh`, `ops/nas-restore.sh`).

## 18. Factures : réglages et exploitation (0.9)

Guide utilisateur : `finance.md`.

- **Finance › Réglages de facturation** (droit `finance.settings`) : **absences non justifiées** de l'organisme, « Non facturées » (défaut) ou « Facturées au contractant » ; chaque dossier peut remplacer ce réglage. Il ne s'applique qu'aux **dossiers pas encore facturés** : la première facture validée fige la règle du dossier, qu'un changement ultérieur du réglage de l'organisme ne touche plus. Changement journalisé.
- **Sociétés** : préfixes de factures et d'avoirs, délai de paiement (0 à 60 jours), **banque, IBAN et BIC** (IBAN vérifié par sa clé, imprimés sur chaque facture, jamais sur un avoir), pied de facture ; voir § 3.
- **Référentiel « Modes de financement »** : champ **Financement du dossier** (un type de financeur). Le dossier créé depuis un devis de ce mode commence avec un financement de ce type, « À demander », pour tout son prix ; sans valeur, le type par défaut du contractant. Posé à l'installation et à la mise à jour sur le type du même nom (OPCO, CPF, France Travail, Entreprise, Personnel, Région), sauf choix déjà fait ; « Autre » n'en a pas.
- **Référentiel « Types de financeur »** : case **Payé par l'OPCO de la convention collective** (cochée d'origine sur « OPCO », et par la mise à jour 0.15.18 sauf réglage déjà fait) : le dossier créé depuis un devis donne ce financement à l'OPCO de la convention collective de l'entreprise quand sa fiche existe.
- **Référentiel « Types de financeur »** : case **Facturé hors d'Octopus-ERP** (par exemple CPF). Un financement de ce type retire sa part de la facture du contractant et n'émet aucune facture Octopus-ERP. Cochée d'origine sur « CPF » ; la mise à jour 0.9 la coche, dans chaque organisme existant, sur le seul type nommé exactement « CPF » (s'il ne porte pas déjà ce réglage). Vérifiez les autres types, et décochez « CPF » si l'organisme le facture lui-même.
- **Modèle d'e-mail « Facture »** : Administration › Modèles d'e-mails (variables : numéro, pièce, type, société, destinataire, montant TTC, échéance, règlement, organisme).
- **PDF** : mêmes exigences que les devis (Gotenberg démarré, `GOTENBERG_URL`) ; une facture ne se valide pas si le PDF ne peut pas être produit. Les PDF validés sont archivés par organisme (zone `invoices`) et **font partie de la sauvegarde** : ne les excluez pas.
- **Intégrité** : `docker compose exec app php artisan tms:finance:verify` (tous les organismes ; code de sortie 1 et numéro de la première pièce en cause en cas de rupture). À lancer après une restauration ou un déménagement (`ops/import.sh`), et à intervalles réguliers.
- **Conservation** : une facture validée est une pièce comptable conservée **10 ans** ; elle n'est ni supprimée ni modifiée, même par l'anonymisation RGPD d'une personne (voir § 11). Un **règlement** aussi (montant, date, mode, répartition) ; l'anonymisation de son payeur particulier efface seulement ses notes et sa référence.
- **Relances (0.9.1)** : Finance › Réglages de facturation, 1 à 3 **niveaux** (jours après l'échéance, défaut 7, 30, 60) et **relance automatique** (désactivée par défaut). La commande `tms:finance:remind` tourne chaque jour à **8 h 30** (heure de Paris) et n'envoie rien pour un organisme qui ne l'a pas activée ; les e-mails partent par la messagerie de l'organisme (Connecteurs). Modèles : « Relance de facture - niveau 1, 2, 3 » (Administration › Modèles d'e-mails).
- **Référentiel « Types d'organisation »** : Entreprise cliente, OPCO, Financeur public, Sous-traitant, Co-traitant, Prescripteur, créés à la mise à jour pour chaque organisme existant ; OPCO et Financeur public portent le drapeau `meta.funder` (financeurs, base du futur BPF), Entreprise cliente le drapeau `meta.client` (« Rôle client : affiche le statut commercial », réglable dans Administration › Référentiels) ; un type porté par une entreprise ne se supprime pas.
- **Référentiel « Modes de règlement »** (0.9.1) : Virement, Chèque, Carte bancaire, Espèces, Prélèvement, créés à la mise à jour pour chaque organisme existant ; un mode utilisé par un règlement ne se supprime pas.

## 19. Admissions : candidats et champs personnalisés

Guide utilisateur : `admissions.md`.

- **Droits** (Rôles et droits, thèmes « Candidatures » et « Données sensibles des candidats ») : `admissions.candidatures.view`, `admissions.candidatures.update` (créer, modifier, changer d'étape, contrat, fichiers), `admissions.candidatures.delete` (corbeille), à périmètre (« Ses fiches » : responsable ou créateur ; « Ses DAS » : DAS de la candidature) ; thème « Infos collectives » : `admissions.info_meetings.view` (consulter), `admissions.info_meetings.activate` (activer les infos collectives d'un DAS : « Ses DAS » = les DAS suivis, « Tout l'organisme » = tous, « Ses fiches » n'est pas proposé ; par défaut responsable de DAS sur « Ses DAS », administrateur et direction sur tout), `admissions.info_meetings.manage` (organiser et inscrire), `admissions.info_meetings.validate` (valider les fiches reçues), à périmètre, et `admissions.id_scan` (scanner les pièces d'identité, exige de consulter les infos collectives) ; `admissions.positioning.manage` (envoyer et corriger les tests de positionnement, à périmètre) ; données sensibles, sans périmètre, un droit chacune : `admissions.rqth.view` (RQTH), `admissions.adaptation.view` (besoins d'adaptation), `admissions.interview_report.view` (compte rendu d'entretien ; son PDF exige aussi la RQTH et les besoins d'adaptation), `admissions.sensitive.view` (NIR). Le suivi en ligne du livret d'apprentissage relève du droit `sessions.booklets.manage` (§ 15). Par défaut : administrateur tout ; direction et Admin (bureau) consulter + données sensibles ; responsable DAS consulter et modifier sur ses DAS ; chargé de relations et assistant consulter et modifier ; formateur rien. « Créer le dossier » exige en plus `sessions.dossiers.update`. L'export CSV exige `crm.export`. L'**export RGPD** d'une personne exige désormais aussi `admissions.candidatures.view` et les quatre droits des données sensibles (RQTH, besoins d'adaptation, compte rendu d'entretien, NIR) sur « Tout l'organisme ». Le **PDF du compte rendu d'entretien** imprime aussi la RQTH et les besoins d'adaptation : il n'est listé, ouvert et archivé que par qui détient les trois droits correspondants.
- **Administration › Champs personnalisés** (droit `settings.custom_fields`) : champs propres à l'organisme sur la fiche candidat (texte court ou long, nombre, date, oui/non, liste de choix, fichier joint, **N° de sécurité sociale**), ordonnés, « obligatoire pour l'admission » au choix. Le type **N° de sécurité sociale** vérifie les 15 caractères et la clé (Corse 2A / 2B comprise), l'affiche par groupes (« 1 85 05 78 006 084 91 ») et le traite en **donnée sensible** : sans le droit « Voir les données sensibles », il n'apparaît pas et ne se modifie pas. Un numéro de téléphone ou un autre identifiant se met en **Texte court**, jamais en **Nombre** (12 chiffres au plus). Un champ rempli sur au moins une candidature ne se supprime pas : **masquez-le** (ses valeurs restent dans l'historique et l'export RGPD) ; son type ne change plus et un choix utilisé ne peut pas être retiré.
- **Référentiel « Motifs de non-admission (candidatures) »** : Niveau insuffisant, Projet non adapté, Pas d'entreprise d'accueil, Places complètes, Autre (ajoutés à chaque organisme existant par la mise à jour).
- **Catalogue** : champ **Code RNCP** sur la fiche formation (`RNCP` suivi de chiffres), repris par les candidatures ; champ **Code RS** (`RS` suivi de chiffres), vérifié de la même façon.
- **Fichiers** : zone `admissions` du disque privé de l'organisme (`TenantStorage`), comprise dans la sauvegarde.
- **Conservation** : `tms:admissions:purge` (chaque nuit, 3 h 50, heure de Paris) anonymise les candidatures non retenues ou désistées sans modification depuis 2 ans, et efface les fiches d'info collective non validées (à vérifier ou écartées) 3 mois après leur réunion.

### 19 bis. Livrets des formations

**Formation › Livrets des formations** (droit `admissions.settings`) règle ce qui est imprimé dans le livret de chaque stagiaire et ce qui se signe à son ouverture (voir `sessions.md` § 13). La liste **Par formation**, rangée par DAS (un DAS ouvert à la fois, recherche par nom), dit pour chaque formation active le livret des alternants et celui des autres stagiaires, pourquoi (choisi pour la formation, pour son DAS, par défaut) et combien de stagiaires sont suivis (lien vers la liste Livrets filtrée). Le même réglage se fait depuis la fiche formation, bloc **Livret** : **Changer** (le livret choisi passe avant celui du DAS ; « Livret du DAS, sinon par défaut » retire ce choix), **Personnaliser** (copie du livret qui s'applique, réservée à cette formation) et l'interrupteur **Autres stagiaires** (même réglage que la case « Livret de suivi (centre) »).

**Nouveau modèle** demande d'abord son type, qui ne change plus ensuite : **Alternance (centre et entreprise)** ou **Formation continue (centre)**. Chaque type a un modèle **par défaut** ; celui de la formation continue, créé à la mise à jour, ne demande aucune signature. **À qui sert ce modèle** : cochez des formations, des DAS ou les deux. Le modèle de la formation passe avant celui de son DAS, puis vient le modèle par défaut. Une formation ou un DAS n'a qu'un modèle par type : le cocher ici le retire de l'autre modèle, nommé à l'écran avant d'enregistrer. Le modèle par défaut ne s'affecte pas : copiez-le.

Un modèle contient :

- la **page de garde** : titre, mot de la direction, logos des partenaires ;
- l'**équipe** : rôle, nom, téléphone, e-mail. Les formateurs des séances s'ajoutent tout seuls ;
- les **parties**, dans l'ordre d'impression : textes, engagements et leurs signataires, PDF de 20 Mo au plus au contenu vérifié (zone `admissions`, `booklet/`). Une partie masquée n'est pas imprimée.

**Aperçu PDF** imprime le modèle avec une personne fictive. Un modèle s'archive, et se copie vers son type ou vers l'autre : les parties et signataires qui n'existent pas dans l'autre type sont retirés, et l'écran le dit. Un modèle archivé ne sert plus à personne. Un livret dont l'ouverture est déjà envoyée garde ses textes.

## 20. Documents de formation (0.10)

- **Modèles de documents** (droit `settings.document_texts`) : textes de la convention et du contrat, pour l'organisme ou par
  société, avec retour au texte d'origine ; détails dans `documents.md` § 4.
- **Signature et cachet** : Administration › Sociétés, image PNG ou JPEG (1 Mo), imprimée sur les documents émis.
- **Logos partenaires** : Administration › Sociétés › fiche, 12 logos au plus par société (nom, PNG ou JPEG de 1 Mo, case « Par défaut ») ; choisis à l'émission des conventions et contrats (ceux « Par défaut » cochés), journal `company.partner_logo_added|changed|removed` (nom, taille et empreinte, jamais l'image).
- **Droits** : `documents.view` et `documents.manage`, à périmètre (celui du dossier) ; défauts dans `documents.md` § 1.
- **Modèles d'e-mails** : envoi de chaque document (convention, contrat, convocation, attestation, certificat) et
  signature en ligne (« Demande de signature en ligne » avec `{lien}`, « Code de signature » avec `{code}`,
  « Confirmation de signature »).
- **Signature en ligne** : lien personnel de 30 jours, code e-mail de 10 minutes (5 essais), page de preuve ajoutée au
  PDF (signature électronique simple) ; aucun prestataire externe.

## 21. Réglages du CRM et suivis (lot 1e)

- **Administration › Réglages du CRM** (droit « Paramètres ») : délais des rappels de réactivation en mois après la fin
  d'un dossier (« 6, 12 » par défaut ; vide = aucun rappel ; de 1 à 36), étape à partir de laquelle une fiche devient un
  lead (« Contacté » par défaut) et fenêtre du taux de rétention (24 mois par défaut). Modifications journalisées.
- **Administration › Règle d'abandon et suivi** : délai du suivi formateur (3 mois par défaut, 0 = aucun).
- **Référentiels › Résultats d'action** : case « Compte comme joint » (taux de réponse des tableaux de bord).
- La commande `tms:sessions:follow-ups` (6 h 30, heure de Paris) crée les actions de suivi et de réactivation dues.

## 22. Questionnaires de satisfaction (0.11)

- **Administration › Questionnaires** (droit « Paramétrer les questionnaires », par défaut administrateur et
  direction) : modèles (types, destinataires, actif, par défaut, questions) et délai du questionnaire à froid (3 mois par
  défaut, de 0 à 24 ; 0 = jamais). Le changement de délai est journalisé. Guide : `questionnaires.md`.
- Droit « Consulter les résultats des questionnaires » : par défaut administrateur, direction, responsable de DAS,
  assistant, sur tout l'organisme. Périmètre au choix : « Tout l'organisme », « Ses DAS » (sessions de ses DAS),
  « Ses fiches » (sessions dont il est responsable ou qu'il a créées) ou « Ses séances » (sessions où il est formateur) ;
  la liste et l'export suivent ce périmètre. Il est aussi exigé (sur tout l'organisme) pour télécharger l'export RGPD
  d'une personne.
- **Modèles d'e-mails** : « Questionnaire de satisfaction à chaud », « à froid », « entreprise » (`{lien}` obligatoire).
- Le questionnaire à chaud part le **dernier jour à 13 h 30** (`tms:automation:last-day`, avec les attestations) ; la
  commande `tms:questionnaires:daily` (7 h, heure de Paris) rattrape les questionnaires à chaud non lancés et lance les
  questionnaires à froid dus, organisme par organisme.

## 23. Automatismes et « À traiter »

- **Administration › Automatismes** (droit « Gérer les automatismes ») : ce qui part tout seul chaque matin à 7 h 15
  (commande `tms:automation:daily`, organisme par organisme) :
  - **Convocations** : émises et envoyées aux stagiaires des sessions **confirmées** dont la première séance est dans
    *N* jours (7 par défaut, de 0 à 30 ; 0 = désactivé). Une session confirmée plus tard reçoit ses convocations le
    lendemain matin ; la veille du début, plus rien ne part. Une convocation déjà émise, envoyée à la main ou
    **annulée** n'est jamais refaite ; un stagiaire sans e-mail reçoit une convocation émise mais non envoyée.
  - **Livret d'apprentissage** (désactivé par défaut) : le 1er du mois, ou les jours suivants s'il n'a pas pu partir,
    le lien du mois écoulé à chaque apprenti dont le contrat couvre ce mois (sauf page entreprise déjà signée, en
    ligne ou sur papier, ou lien ouvert ; jamais à un apprenti à la corbeille ou anonymisé) ; le lien du représentant
    légal (apprenti mineur) suit la signature de l'apprenti, celui du tuteur la sienne (ou celle de l'apprenti sans
    représentant). Un mois signé sur papier par l'apprenti envoie le lien du représentant légal le lendemain matin.
    Rappel à 7 puis 14 jours du premier lien à qui n'a pas signé, avec un nouveau lien (l'ancien est fermé). Jamais
    deux fois le même envoi, y compris ce que l'automatisme d'avant la mise à jour avait déjà envoyé ; un apprenti sans
    e-mail est retenté les jours suivants. Lu dans le livret de suivi (`Sessions\Booklets\CompanyAutomation`). Les rappels
    de l'ouverture du livret, alternants ou non, partent avec cet automatisme.
  - **Livret de stage** (désactivé par défaut) : le **dernier jour de stage du stagiaire** (ses propres dates s'il en a,
    sinon celles de la période) à 13 h 30 (`tms:automation:last-day`), le lien de sa page de stage part à son e-mail,
    sauf page déjà signée par lui (en ligne ou sur papier) ou lien ouvert ; un passage manqué est rattrapé pendant
    30 jours. Le lien du tuteur suit la signature du stagiaire. Chaque matin, rappel à 7 puis 14 jours du premier lien
    à qui n'a pas signé, avec un nouveau lien (l'ancien est fermé). Une page n'en reçoit qu'un (`automation_sends`) ;
    un stagiaire sans e-mail est retenté aux passages suivants. Jamais pour un alternant.
  - **Rappel la veille** (activé par défaut) : un e-mail à chaque stagiaire attendu et à chaque formateur des séances
    du lendemain (horaires, module, lieu ; jamais de prix ni la liste des autres stagiaires). Sessions confirmées
    seulement.
  - **Émargement en ligne** (activé par défaut) : chaque matin, l'émargement de chaque demi-journée qui a une séance
    prévue (session non annulée) s'ouvre tout seul ; le formateur n'a plus qu'à afficher le QR code. Une demi-journée
    déjà ouverte, fermée ou validée n'est pas touchée (son QR code reste valable) ; un mois clôturé est ignoré. Une
    demi-journée passée jamais ouverte se rattrape par **Faire un rattrapage** dans les présences de la séance
    (gestionnaire).
  - **Relance des signatures en attente** : une convention, un contrat ou un devis non signé en ligne est relancé après
    *N* jours (3 par défaut, 0 = désactivé), au plus *M* fois (2 par défaut, de 1 à 5). Chaque relance envoie un
    **nouveau lien** qui remplace le précédent ; pas de relance si le signataire a demandé son code dans les 24 h.
  - **Attestations et certificats de réalisation** (désactivé par défaut) : émis et envoyés **le dernier jour de
    formation à 13 h 30** (`tms:automation:last-day`) aux stagiaires encore là (ni sortis, ni notés absents
    ce jour-là) : les séances du jour pas encore saisies (l'après-midi) comptent comme réalisées ; un stagiaire qui part
    l'après-midi : annuler puis réémettre à la main. Les autres (sessions sans séances, oubliés) : le matin qui suit la
    **clôture de tous les mois** de la session (heures définitives ; jamais à 0 h réalisée). Un document annulé n'est
    jamais refait ; un stagiaire sans e-mail : émis, non envoyé.
  - **Convention de formation** (désactivé par défaut) : à la création d'un dossier depuis un devis signé, pour une
    entreprise, la convention est émise au nom de qui crée le dossier puis envoyée en **signature en ligne** au contact
    du dossier, sinon à l'adresse du signataire du devis (ou celle à laquelle le devis a été envoyé) ; sans aucune
    adresse valide : émise seulement, et le bloc Documents du dossier le signale. Les financements y figurent « sous réserve des accords en
    cours ». Jamais de seconde convention (une annulée compte) ; le contrat d'un particulier reste émis à la main.
    Immédiat (pas à 7 h 15) : crochet `Sessions\Public\DossierHooks::onCreatedFromQuote`, une erreur journalisée
    n'annule jamais le dossier.
  - **Exécuter maintenant** lance les mêmes automatismes tout de suite (mêmes règles). Rien ne part deux fois : chaque
    envoi automatique est noté (`automation_sends`). Les réglages sont journalisés (`automation.settings.updated`).
- **Modèles d'e-mails** : « Rappel la veille (stagiaire) », « Rappel la veille (formateur) », « Relance de signature en
  ligne » (`{lien}` obligatoire) ; la convocation reprend le modèle « Convocation ». Livret d'apprentissage : « suivi
  du mois (apprenti) », « (tuteur) », « (représentant légal) » (`booklet_legal`, nouveau) et « code de signature » ;
  les modèles déjà personnalisés par l'organisme (mêmes clés) continuent de servir.
- **Alertes des responsables** (2026-12-01) : la **cloche** en haut à droite de chaque page donne le même total
  qu'« À traiter » et y mène. Chaque matin du lundi au vendredi (case « Envoyer chaque matin… le récapitulatif
  À traiter par e-mail », activée par défaut), chaque utilisateur actif qui a des éléments en attente reçoit leur
  liste et leur nombre, avec le lien vers « À traiter » (modèle d'e-mail « Récapitulatif À traiter », `{lien}`
  obligatoire ; aucun nom de stagiaire ni donnée personnelle ; un envoi par jour). Les lignes suivent le droit et
  son périmètre : le **Responsable DAS** est alerté pour les sessions de ses DAS - il a désormais par défaut
  « Saisir les présences » sur « Ses DAS » (valider une demi-journée, confirmer un rattrapage), jamais « Clôturer
  les présences » ; la **direction** et **Admin (bureau)** (« Tout l'organisme ») le sont pour tous les DAS, en
  même temps.
- **À traiter** (menu, sous Accueil, avec un compteur) : ce qui attend l'utilisateur selon ses droits et son périmètre -
  sessions qui démarrent dans 7 jours avec des étapes à faire, rattrapages d'émargement à confirmer, demi-journées
  passées non validées, devis sans réponse depuis plus de 15 jours, actions commerciales à faire, candidatures
  identifiées, montants à facturer, factures à relancer, livrets de stage sans tuteur (ou sans e-mail du tuteur) et
  sans e-mail du stagiaire (stages finis ou finissant dans 7 jours, non signés, mêmes stagiaires que Formation ›
  Livrets filtré sur « Stage »), livrets dont une page centre ou entreprise d'un mois fini depuis plus de 30 jours
  n'est pas visée (`sessions.booklet_visa`) et livrets d'apprentissage dont le représentant légal n'a pas d'e-mail pour
  signer (`sessions.booklet_legal`). Lecture seule ; chaque ligne mène à l'écran concerné.

## 24. Répertoire RNCP (données ouvertes)

La table commune `rncp_certifications` contient les certifications RNCP et RS (Répertoire spécifique) de France compétences (data.gouv.fr, Licence Ouverte). Elle est commune à tous les organismes et ne contient aucune donnée personnelle. La commande **`tms:rncp:sync`** la recharge depuis le dernier export publié : elle retrouve l'export par l'API v2 de data.gouv.fr (son adresse change chaque nuit), télécharge l'export CSV d'environ 10 Mo et remplace la table en une transaction ; un export vide ou illisible garde l'ancienne table. Elle tourne **chaque lundi à 4 h 20** et peut se lancer à la main :

```bash
docker compose exec app php artisan tms:rncp:sync
```

Le serveur doit pouvoir joindre `www.data.gouv.fr` et `static.data.gouv.fr`. Tant que la table n'a jamais été chargée, la fiche formation l'indique et « À traiter » ne signale rien.

## 25. Champs personnalisés des formations

- **Administration › Champs personnalisés** (droit `settings.custom_fields`) a un onglet par fiche : **Candidatures** (§ 19) et **Formations**. Un champ de formation est un **texte court** (255 caractères), un **texte long** (5 000) ou une **liste de choix** (50 choix au plus) ; on choisit son libellé, son ordre (flèches) et s'il est **obligatoire pour enregistrer une formation** (une formation existante sans valeur ne s'enregistre plus tant qu'il n'est pas rempli).
- Les champs se remplissent dans la carte **Présentation** de la fiche formation (Catalogue › Modifier), s'affichent sur la page de la formation, sont proposés comme colonnes de l'export du catalogue et, remplis, figurent dans le programme (PDF). **Dupliquer** les copie.
- Un champ rempli sur au moins une formation (supprimée comprise) ne se supprime pas : **masquez-le** (il disparaît de la fiche, de l'export et du programme, ses valeurs restent) ; son type ne change plus et un choix utilisé ne peut pas être retiré.
- Technique : socle commun `Core\CustomFields` (registre `CustomFieldEntities`, chaque module déclare sa fiche) ; valeurs dans `trainings.custom_values`.

## 26. Documentation des utilisateurs

Chaque utilisateur a sa documentation, **Ma documentation** (`/aide`, dans le menu de l'utilisateur), limitée à ce que son rôle lui permet de faire : une section n'apparaît que si l'utilisateur détient le droit qu'elle décrit, au périmètre voulu (« Ses fiches », « Ses DAS », « Tout l'organisme », « Ses séances »). Un utilisateur qui n'a de droits que sur ses séances (formateur) ne voit que les sections de son menu : son planning, ses livrets, ses appels de suivi, jamais les écrans commerciaux. Elle suit donc les droits et périmètres réglés dans **Rôles et droits** (§ 10), rôles personnalisés compris : changer un droit change aussitôt la documentation, sans rien republier. Elle s'imprime (aperçu avant impression du navigateur).

**Administration › Documentation** (`/admin/guide`, droit `users.manage`) :

- **Mot d'accueil et contact** : un texte d'accueil (2 000 caractères au plus) et un contact pour toute question (300 au plus), affichés en tête de la documentation de tous les utilisateurs de l'organisme. Ils s'affichent en texte brut (aucune balise n'est interprétée) ; seuls les champs modifiés sont journalisés (`guide.settings.updated`), jamais leur texte.
- **Aperçu** : la documentation d'un **rôle** (système ou personnalisé) ou d'un **utilisateur** actif, telle qu'il la verra, avec un bandeau « Aperçu ». Pratique pour contrôler ce qu'un rôle personnalisé voit avant d'envoyer le lien.
- **Envoyer la documentation** : à **un utilisateur** actif, ou à **tout un rôle** (les utilisateurs actifs dont c'est le rôle principal, après confirmation du nombre de destinataires ; un rôle sans utilisateur actif est refusé). Chaque envoi est un e-mail mis en file (`SendUserGuide`) qui porte le lien vers `/aide` (connexion requise : aucune donnée n'est jointe) ; chaque appel est journalisé (`guide.sent`) et limité à 20 envois par minute et par administrateur.
- **E-mail** : le modèle **Lien vers la documentation** (`user_guide`, § 8 « Modèles d'e-mails ») est modifiable ; `{lien}` est obligatoire ; variables `{destinataire}`, `{role}`, `{organisme}`.

Le contenu lui-même est livré avec l'application (une section par fonction, saisie d'écrans comprise) ; il n'est pas modifiable depuis l'interface. Technique : `Core\Guide` (registre `UserGuide`), sections Markdown dans `resources/guide`, réglages dans `tenants.settings.guide` (voir `data-dictionary.md`).

## 27. Corbeille

**Administration › Corbeille** (`/admin/corbeille`, droit « Gérer la corbeille » `trash.manage`, accordé par défaut au seul rôle Administrateur ; double authentification conseillée) répare une suppression faite par erreur, quel que soit l'utilisateur qui l'a faite.

- **Ce qu'on y trouve** : les données métier mises à la corbeille - entreprises, personnes, rattachements supprimés seuls, opportunités, devis, actions commerciales, notes et pièces jointes du CRM ; formations et documents de la bibliothèque (plaquettes, tests de positionnement) ; sessions, dossiers, modules, séances, notes et tâches de session, visites en entreprise, salles, formateurs ; candidatures et tests en ligne. Pour chaque élément : type, libellé, **Supprimé par** (lu dans le journal d'audit : « Traitement automatique » pour une tâche planifiée, « Inconnu » sans ligne de journal), date de suppression et date **Jusqu'au**. Filtres par type, par période (7, 30, 90 jours) et recherche ; « Afficher plus » charge la page suivante.
- **Ce qu'on n'y trouve pas** : les réglages (référentiels, modèles d'e-mails, rôles, utilisateurs, connecteurs), les fiches fusionnées, les personnes anonymisées, les factures (jamais supprimées : un avoir les corrige), et ce qui est effacé pour de bon dès la suppression (financements, inscriptions, présences…, voir la livraison suivante).
- **Restaurer** : chaque restauration passe par la même porte que le bouton « Restaurer » des écrans, dans une transaction, et est journalisée (`trash.restored`). Elle refuse avec un message ce qui créerait une incohérence : un parent encore à la corbeille (« Restaurez d'abord l'entreprise « … » (Administration › Corbeille). »), un rattachement ou un code recréé entre-temps, un autre dossier créé depuis le même devis, une séance d'un mois clôturé ou dont le créneau est pris, une personne anonymisée. Un formateur restauré revient sans son compte utilisateur : refaites le lien sur sa fiche. Une formation revient avec ses plaquettes.
- **12 mois** : un élément reste récupérable 12 mois après sa suppression (le délai court au plus tôt à partir du 15 décembre 2026 pour ce qui était déjà à la corbeille). Ensuite il sort de la liste ; la tâche `tms:trash:purge` (4 h 10, chaque organisme) n'efface pour de bon que les éléments sans rien de rattaché (notes, pièces jointes avec leur fichier, tâches de session, séances sans présence, salles et tests en ligne jamais utilisés) et journalise `trash.purged` ; une fiche, une session ou un dossier reste en base, hors de la liste.
- **Au-delà** : la sauvegarde reste le recours. Restaurée sur une machine d'essai (voir « Sauvegardes » dans `install.md`), elle permet de relire l'ancienne valeur et de la ressaisir ; la sauvegarde ne remplace jamais le serveur en service pour une seule donnée.

Technique : registre `Core\Trash\TrashSources` (chaque module déclare ses types dans son `boot()`), voir `tms/app/Modules/Core/CLAUDE.md`.


## 28. Marchés publics (M1 à M6)

Module **Marchés publics** (menu du même nom, guide utilisateur : `marches.md`) : marchés, accords-cadres, conventions et aides individuelles d'un acheteur public, leurs lots et leurs places.

- **Droits** (groupe « Marchés publics », avec périmètre « Les siens » = responsable ou créateur, « Ses DAS », « Tout l'organisme ») : « Consulter les marchés publics » (`marches.view` : par défaut administrateur, direction, responsable de DAS sur ses DAS, assistant) et « Gérer les marchés publics » (`marches.manage` : administrateur, direction, responsable de DAS sur ses DAS). Un engagement sans DAS n'est vu, sur le périmètre « Ses DAS », que par son responsable ou son créateur.
- **Référentiels** (Administration › Référentiels) : « Types d'engagement public » (Marché, Accord-cadre, Convention / subvention, Aide individuelle), « Modes de facturation des marchés » et « Unités de prix des lots ». Les valeurs livrées portent une clé technique (`meta.billing` : `dossier`, `lot_hours`, `per_place`, `schedule` ; `meta.unit` : `hour`, `place`, `flat`) que la facturation des marchés (incrément M4) lira : renommez-les librement, mais une valeur ajoutée à la main n'a pas de clé. Une valeur utilisée ne se supprime pas.
- **Forfait par session (MOAIJ)** : l'unité de prix livrée **Session (forfait)** (`meta.unit` = `session`) facture une session au prix du lot, quel que soit le nombre de stagiaires. Le motif d'annulation livré **Annulée par le commanditaire** porte la case **Annulation imputable au commanditaire : facturer l'indemnité** (`meta.billable_cancellation`, badge « Indemnité facturée ») : une session d'un tel lot annulée pour ce motif avant de commencer doit l'indemnité du lot. Cochez la case sur un autre motif si besoin. Les deux valeurs sont ajoutées aux organismes existants à la mise à jour (sans recréer une valeur supprimée).
- **Acheteur** : toujours un financeur de l'annuaire (Finance › Financeurs). Créez-le d'abord s'il manque.
- **Préavis des fins de marché (M2)** : Administration › **Réglages des marchés publics** (droit « Gérer les réglages », 2FA) : nombre de jours (1 à 365, 30 par défaut) avant la fin d'un marché ou d'un bon de commande à partir duquel son responsable est prévenu dans « À traiter » (groupe **Marchés**). Les dépassements (places, heures, montant) restent signalés 90 jours après la fin du marché.
- **Appels d'offres (M3)** : référentiels « Étapes des appels d'offres » (Veille, Go/No-go, En rédaction, Déposé, Gagné, Perdu, Infructueux ; `meta.outcome` `won` / `lost`, Infructueux porte `meta.tender` = `unsuccessful`), « Rôles en groupement » (`meta.role` : `solo`, `lead`, `member`, `subcontractor`), « Résultats des lots d'appel d'offres » (`meta.outcome` : `won`, `lost`, `unsuccessful` ; En attente sans clé) et « Pièces des appels d'offres » (liste cochée à la création d'un appel d'offres). Trois motifs de perte sont ajoutés : « Non répondu » (no-go), « Lots non retenus », « Infructueux » (`meta.tender`). Le seuil « lead » des tableaux de bord est, pour les appels d'offres, la 2e étape de leur liste (Go/No-go). **Préavis de la date limite** : Administration › Réglages des marchés publics, 1 à 60 jours (7 par défaut), pour « À traiter » ; les e-mails partent toujours 7 puis 2 jours avant (`tms:marches:tender-deadlines`, 7 h Paris).
- **Stagiaires orientés (M5)** : référentiel « Situations de sortie des stagiaires » (Emploi, Formation, Recherche d'emploi, Autre ; `meta.family` : `employment`, `training`, `seeking`, `other`, lue par les décomptes des sorties des lots ; une valeur ajoutée à la main compte en « Autre »). Modèle d'e-mail « Envoi d'une attestation d'entrée en formation » et textes de l'attestation d'entrée (Administration › Modèles de documents ; champs `{prescripteur}`, `{numero_prescription}`, `{date_prescription}`, `{reference_prescription}` (« , prescription n° … du … » avec les seules parties connues), `{situation_sortie}`). Pas de réglage : les suivis à 6 mois sont rappelés au responsable de l'engagement de 6 à 18 mois après la sortie.
- **Bilans (M6)** : pas de réglage. Bilan PDF et CSV avec le droit de lecture des marchés ; liste nominative des stagiaires avec le droit de gestion, dans son périmètre ; chaque export est journalisé (`marches.report.exported`).
- **Listes Région (M6b)** : seize référentiels « Région – … » (types et extensions de voie, objectifs généraux, situations professionnelles, obligation d'emploi, niveaux de scolarité et de certification, dernières classes, certifications, catégories socioprofessionnelles, types et durées de contrat, domaines professionnels, catégories de public, types de rémunération, régimes de protection sociale, types de prescripteur) sont livrés remplis avec les valeurs du fichier « Format d'import » de la plateforme Région. Chaque valeur porte sa **clé Région** (le code écrit dans le fichier d'import) : renommez ou masquez librement ; si la Région ajoute une valeur, créez-la et saisissez sa clé (chiffres et lettres, 10 caractères au plus). Sans clé, une valeur ne peut pas partir dans le fichier. Une valeur utilisée ne se supprime pas.
- **Communes INSEE (M6b)** : le référentiel des communes de la Région (code postal, code INSEE, nom), utilisé par la fiche Région, est rechargé à chaque mise à jour par `ops/migrate.sh` (`tms:region:load-communes`, identifiants propriétaire : table commune à tous les organismes, en lecture seule pour l'application). Rien à régler.
- **Types d'organisation prescripteurs (M6b)** : la case « Prescripteur : oriente des stagiaires » (cochée sur « Prescripteur », livré) donne aux organisations de ce type leur code prescripteur Région.
- **Limite connue** : un engagement supprimé ne passe pas encore par Administration › Corbeille ; il reste en base (suppression logique) et se restaure par l'équipe technique.

## 29. API externe

**Administration › API** (droit « Gérer l'API », `api.manage`, administrateur par défaut). Documentation à transmettre au prestataire : `docs/api.md`.

- **Fonctions** : cinq interrupteurs (catalogue, sessions, candidatures, listes de stagiaires, chiffres), **tous éteints** à l'installation (`tenants.settings.api.functions`). Éteindre une fonction la ferme tout de suite pour toutes les clés. Chaque bascule est journalisée (`api.function.enabled|disabled`).
- **Origine des candidatures** : la valeur du référentiel « Origines » posée sur les candidatures validées depuis l'API (une seule pour toutes les clés ; inactive ou vide : aucune origine).
- **Clés d'accès** : une par outil ; le secret (`oct_…`) s'affiche une seule fois, seul son sha256 est gardé. Une clé n'ouvre que ses fonctions cochées **et** allumées. Une clé peut être liée à une organisation du CRM : elle devient le **prescripteur** des candidatures validées reçues par cette clé. Révoquer est définitif (créer une nouvelle clé). Pas d'expiration : la colonne « Dernier appel » montre une clé dormante. Journal : `api.key.created|updated|revoked` (jamais le secret).
- **Limites** : 60 requêtes par minute et par clé en lecture, 30 en réception ; après 30 clés refusées en une minute, une adresse IP est bloquée une minute.
- **Journal des appels** : clé, fonction, motif d'adresse, statut, durée, nombre d'éléments ; ni contenu, ni paramètres, ni IP en clair (empreinte). Effacé après **12 mois** (`tms:api:purge-calls`, 4 h 20 Paris).
- **Réceptions** : candidatures et stagiaires reçus attendent dans **Candidats › Reçues par l'API** (droit « Valider les candidatures reçues par l'API », voir `admissions.md` § 4 quinquies).

