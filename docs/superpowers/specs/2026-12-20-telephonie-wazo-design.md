# Téléphonie Wazo : journal des appels et clic pour appeler

Date : 2026-12-20. Statut : validée par l'utilisateur le 2026-12-20. Modules : nouvel adaptateur `tms/app/Modules/Connectors/Wazo/`, nouveau module métier `tms/app/Modules/Telephonie/`, petits ajouts dans `Crm\Public`.

## 1. Intention

Le standard téléphonique de l'organisme est un **Wazo**. Aujourd'hui Octopus ne connaît aucun appel : il faut noter chaque échange à la main, et un appel manqué se perd. But : que les appels s'ajoutent seuls à l'historique des fiches, qu'un appel manqué devienne une action « Rappeler », et qu'un clic sur un numéro lance l'appel.

Décidé par l'utilisateur (19 et 20/12/2026) : standard Wazo ; conception du journal et du clic pour appeler d'abord. La fiche de l'appelant à la sonnerie est un lot 2, après usage.

## 2. Ce que permet l'API de Wazo

Lu dans les spécifications publiques de Wazo Platform le 20/12/2026 (branche `master` des dépôts) ; **rien n'a été essayé sur le standard réel**, dont la version est inconnue.

| Besoin | Appel | Droit Wazo |
|---|---|---|
| Jeton | `POST /api/auth/0.1/token` (identifiant et mot de passe, durée choisie) | aucun |
| Version | `GET /api/confd/1.1/infos` (`wazo_version`) | `confd.infos.read` |
| Utilisateurs du standard | `GET /api/confd/1.1/users` | `confd.users.read` |
| Journal | `GET /api/call-logd/1.0/cdr` : filtres `from_id`, `from`, `limit`, `order`, `direction` | `call-logd.cdr.read` |
| Lancer un appel | `POST /api/calld/1.0/calls` : `source.user` (uuid), `destination` (`extension`, `context`, `priority`) | `calld.calls.create` |

- Un appel du journal donne : `id` (entier), `start`, `answer`, `end`, `duration`, `answered`, `call_direction` (`inbound`, `outbound`, `internal`), `call_status`, numéros et utilisateurs (`source_user_uuid`, `destination_user_uuid`, `requested_user_uuid`).
- `from_id` **inclut** l'appel demandé (`id >= from_id` dans le code de Wazo) : l'enregistrement doit ignorer un appel déjà connu.
- Lancer un appel fait d'abord sonner le poste de l'utilisateur, puis compose le numéro quand il décroche.

## 3. Objectifs et limites

**Objectifs**
1. Configurer l'accès au Wazo et relier chaque utilisateur Octopus à son utilisateur Wazo.
2. Relever le journal et rattacher chaque appel à une fiche par son numéro.
3. Afficher les appels dans l'historique de la fiche et dans une page « Appels ».
4. Créer une action « Rappeler » pour un appel manqué.
5. Lancer un appel d'un clic.

**Hors lot 1** : fiche à la sonnerie, 3CX, envoi des fiches vers l'annuaire de Wazo, SMS, statistiques par salarié.

**À ne jamais faire**
- Récupérer ou lire un **enregistrement** de conversation.
- Créer une fiche à partir d'un appel sans geste de l'utilisateur.
- Servir d'outil de surveillance : pas de classement ni de durée moyenne par salarié.
- Bloquer ou ralentir Octopus quand Wazo ne répond pas.

## 4. Approches

- **A. Relève régulière du journal (retenue).** Octopus interroge Wazo toutes les 5 minutes. Wazo n'a pas à joindre Octopus ; après une panne, la relève reprend où elle s'était arrêtée. Contrepartie : jusqu'à 5 minutes de délai.
- **B. Notifications envoyées par Wazo (webhooks).** Immédiat, mais il faut ouvrir Octopus à Wazo, et un appel survenu pendant une coupure peut manquer. Réservé au lot 2.
- **C. Liens `tel:` seuls.** Presque gratuit, mais ni journal ni appels manqués.

## 5. Connecteur

`WazoConnector` (clé `wazo`, type « Synchronisation », `OrganismeWide`), **éteint par défaut**.

- **Réglages** : adresse du serveur, identifiant, contexte des appels sortants, préfixe pour sortir (vide, ou par exemple `0`), certificat de l'autorité locale si le Wazo a un certificat privé.
- **Secret** : mot de passe, chiffré, jamais réaffiché.
- **HTTPS obligatoire**, certificat toujours vérifié. `HostPolicy` à l'enregistrement et à l'appel : politique ordinaire (`violation`) : réseau local permis sur une installation propre à un organisme, refusé sur une plateforme partagée ; adresses de bouclage et réservées toujours refusées. Redirections refusées.
- **Compte Wazo** dédié, avec les cinq droits du § 2 seulement. `tms/docs/connectors.md` donnera la marche à suivre.
- **Test de connexion** : jeton, version, lecture des utilisateurs et d'un appel du journal. Il nomme le droit qui manque. Il ne lance aucun appel.
- Jeton gardé en cache, chiffré, clé préfixée par l'organisme ; renouvelé une fois sur réponse 401. Jamais dans les journaux, ni les numéros.

## 6. Données

Trois tables (`tenant_id`, RLS, `BelongsToTenant`) :

- **`phone_connections`** (une par organisme) : dernier `id` relevé, début du journal, dernière relève, dernière erreur.
- **`phone_extensions`** : utilisateur Octopus, uuid Wazo, nom affiché. Unique des deux côtés.
- **`phone_calls`** : identifiant Wazo (unique par organisme), sens, état (`answered`, `missed`, `voicemail`, `unanswered`), début, durée en secondes, numéro de l'autre partie au format international, utilisateur Octopus, fiche (type et id, ou vide), action créée, date de classement sans suite.

Règles :
- **Appels internes** : jamais enregistrés.
- **Appel sortant vers un numéro inconnu** : pas enregistré. Ce peut être un appel personnel. Conséquence acceptée : créer la fiche après l'appel ne le fait pas apparaître.
- **Appel entrant d'un numéro inconnu** : gardé 30 jours dans « À rattacher », puis effacé.
- **Numéro masqué** : pas enregistré.
- **Appel rattaché** : gardé 12 mois, puis effacé par une tâche de nuit (durée à confirmer par le référent RGPD).
- Le nom présenté par l'opérateur n'est pas gardé.

À la première activation, le journal **commence au jour de l'activation** : aucun historique ancien n'est repris.

## 7. Relève et rattachement

`tms:telephonie:sync` toutes les 5 minutes, jour et nuit, par `ForEachTenant`, un `TenantAwareJob` unique par organisme.

1. Lire les appels depuis le dernier `id`, par pages de 200, ordre croissant. La position avance dans la même transaction que les appels enregistrés.
2. Ignorer un appel déjà connu : relire deux fois la même page ne change rien.
3. Normaliser le numéro (`PhoneNumber`), après retrait du préfixe de sortie pour un appel sortant.
4. Chercher la fiche : `Crm\Public\Fiches::withPhone(list<string>)`, une requête par page. Elle lit téléphone et mobile des personnes, téléphone professionnel des rattachements actifs et téléphone des entreprises.

Choix de la fiche :
- une seule personne : elle ;
- une personne et son entreprise : la personne ;
- seulement une entreprise : elle ;
- plusieurs personnes : l'entreprise si elles ont toutes la même et que le numéro est celui de l'entreprise, sinon « À rattacher » avec les fiches possibles. Octopus ne devine pas.

**Panne** : nouvel essai à la relève suivante. Après une heure d'échecs, l'erreur s'affiche dans Administration › Connecteurs et dans « À traiter » pour qui gère les connecteurs. Identifiants refusés : relève arrêtée jusqu'à correction, pour ne pas bloquer le compte Wazo. Si le Wazo est réinstallé, ses numéros d'appel repartent de zéro : la relève le détecte (dernier `id` du serveur inférieur au nôtre) et demande à l'administrateur de repartir de la date du jour.

## 8. Appels manqués

Un appel entrant non répondu d'une fiche connue crée une action « Rappeler [nom] » par `Crm\Public\Activities::planCall`, échéance au jour même (au prochain jour ouvré après 18 h ou le week-end).

- **Pour qui** : l'utilisateur appelé ; sinon (groupe, accueil) le responsable de la fiche ; sinon aucune action, l'appel reste visible dans « Appels ».
- **Pas de doublon** : une action « Rappeler » encore à faire pour la même fiche et le même utilisateur suffit.
- **Déjà rappelé** : si un appel répondu avec la même fiche a suivi avant la relève, aucune action. Ensuite, l'utilisateur marque l'action faite lui-même.
- Un message vocal compte comme manqué.
- Réglage de l'organisme pour éteindre ces actions.

## 9. Écrans

**Historique d'une fiche** (`FicheHistory`) : « Appel reçu de … », « Appel passé à … », « Appel manqué », avec durée et utilisateur. Un appel répondu compte comme dernier contact.

**Page « Appels »** (section CRM du menu) : deux onglets.
- **Journal** : date, sens, fiche, utilisateur, durée ; filtres par période, sens, manqués.
- **À rattacher** : numéro, date, fiches possibles. Actions : choisir une fiche, créer une personne avec le numéro rempli, classer sans suite. Rattacher un numéro rattache tous ses appels en attente. Le numéro n'est ajouté à la fiche que si l'utilisateur coche la case.

**Clic pour appeler** : le numéro d'une fiche reste un lien. Si l'utilisateur a un poste relié, un clic demande à Octopus de lancer l'appel ; message « Décrochez votre poste ». Sinon, ou si Wazo ne répond pas en 5 secondes, le lien `tel:` habituel reste proposé.
- Le serveur reçoit la **fiche et le champ**, jamais un numéro libre : il relit le numéro, vérifie le droit sur la fiche, et n'appelle que des numéros français ordinaires (01 à 07 et 09). Les autres, surtaxés et internationaux compris, restent en lien `tel:`. Un compte détourné ne peut donc pas lancer d'appels coûteux.
- 10 appels par minute et par utilisateur au plus. Aucun nouvel essai automatique : un délai dépassé ne doit pas faire sonner deux fois.

**Administration › Connecteurs › Wazo** : réglages, test, tableau des utilisateurs (Octopus en face de Wazo, proposé par adresse e-mail identique, à confirmer), état de la relève.

Toute l'interface suit `DESIGN.md`.

## 10. Droits

Groupe « Téléphonie » du module CRM :
- `telephonie.calls.view`, périmètre « Les siens » ou « Tout l'organisme ». Il vaut aussi dans l'historique des fiches, en plus du droit de voir la fiche.
- `telephonie.calls.link` : traiter « À rattacher », visible de tous ceux qui ont ce droit.
- `telephonie.dial` : clic pour appeler.

Par défaut : direction et administrateur, tout ; rôles commerciaux, « Les siens », rattacher et appeler ; formateur, rien. Réglable dans Rôles et droits.

## 11. Données personnelles

- Numéro dans `$auditPersonal` ; absent des journaux techniques et des erreurs.
- Branchements `FicheLinks` : fusion (les appels suivent la fiche gardée), anonymisation (appels effacés), export RGPD (liste des appels).
- À la corbeille, la fiche garde ses appels ; un nouvel appel de ce numéro va dans « À rattacher ».
- **Avant la mise en service, côté organisme** : informer les salariés (et le CSE s'il existe), compléter le registre des traitements, confirmer les durées. La documentation le rappellera.

## 12. Frontières

`Telephonie` n'utilise que `Crm\Public\*`, `Connectors\Core` et `Connectors\Wazo`. Aucun module ne l'importe ; il se déclare dans les registres. Seul `Connectors\Wazo` parle HTTP et connaît les champs de Wazo : il rend des objets neutres (`PhoneCall`, `PhoneUser`), ce qui laisse la place à un adaptateur 3CX.

Ajouts dans `Crm\Public` : `Fiches::withPhone`, `Activities::openIds` (actions encore à faire), accès public à la source du dernier contact. Index à prévoir sur le téléphone des entreprises et des rattachements, vérifiés par `EXPLAIN` sous `tms_app`.

## 13. Tests

- Adaptateur contre de fausses réponses HTTP tirées de la spécification : jeton expiré, droit manquant, délai dépassé, certificat refusé, pages, champs absents.
- Relève : rejouée deux fois, arrêtée au milieu, position remise à zéro, 1 000 appels en un nombre fixe de requêtes.
- Rattachement : chaque cas du § 7 ; préfixe de sortie ; numéro masqué.
- Appels manqués : chaque cas du § 8.
- Droits et isolation entre organismes ; clic refusé hors périmètre, vers un numéro surtaxé, au-delà de la limite.
- **Essai réel obligatoire avant publication**, sur le standard de l'organisme.

## 14. Ordre de réalisation

1. Connecteur, test de connexion, liaison des utilisateurs.
2. Relève, rattachement, historique.
3. Page « Appels », appels manqués.
4. Clic pour appeler.

L'étape 1 servira à essayer l'accès réel avant de construire le reste. Le module reste éteint tant qu'un administrateur ne l'active pas.

**Lot 2, plus tard** : fiche de l'appelant à la sonnerie (webhooks et écran en direct).

## 15. À fournir par l'utilisateur

1. Version de Wazo, et lieu : réseau local d'Octopus ou prestataire.
2. Compte Wazo dédié, créé par qui administre le standard (mot de passe saisi dans Octopus, jamais transmis autrement).
3. Contexte des appels sortants et préfixe éventuel, connus de l'installateur.
4. Durées de conservation confirmées.

## 16. Choix faits sans l'utilisateur, à relire

- Relève toutes les 5 minutes.
- Appels sortants vers un numéro inconnu non gardés ; entrants inconnus gardés 30 jours.
- Appels d'un collègue invisibles sur une fiche partagée avec le périmètre « Les siens ».
- Clic limité aux numéros français ordinaires.
- Pas de reprise des appels antérieurs à l'activation.
- Un appel répondu compte comme dernier contact.
