# Gérer les formateurs

**À quoi ça sert** : déclarer les formateurs (salariés ou indépendants), leurs domaines, leurs indisponibilités et leur accès à Octopus-ERP, pour les proposer au planning des séances.

## Ajouter un formateur

1. Dans le menu de gauche, section **Formation**, cliquez sur **Formateurs**, puis sur **Ajouter un formateur**.
2. Choisissez **Utilisateur d'Octopus-ERP** (un compte existant, les comptes de formateurs en tête) ou **Formateur sans compte** (saisissez son **Nom**, son **Prénom** et son **E-mail**).
3. Choisissez son **Statut** (salarié ou indépendant) et cliquez sur **Ajouter**.

![La liste des formateurs](capture:formateurs-et-salles-liste)

Un formateur **indépendant** ajouté par quelqu'un qui n'a pas le droit **Valider les formateurs externes** est créé **En attente de validation** : il apparaît dans la liste avec cet état, mais ne peut être affecté à aucune séance tant qu'un détenteur du droit ne l'a pas validé (voir **Valider les formateurs externes**). Refusé, il garde l'état **Refusé** et le motif s'affiche sur sa page. Un formateur salarié, ou un indépendant ajouté par un détenteur du droit, est validé d'office.

Un utilisateur dont les droits se limitent à ses propres séances obtient sa fiche formateur tout seul. La liste se filtre par **DAS** (grand domaine de formation) et indique, pour chacun, son statut, ses DAS, son compte et s'il est **Actif**.

## La page d'un formateur

Cliquez sur un formateur pour régler :

- son **Statut** et **Actif (proposé au planning)** : seuls les formateurs actifs et validés sont proposés pour les séances ;
- ses **DAS** : il est proposé en premier pour les sessions de ces domaines ; sans DAS, il reste visible de tous ;
- son **Compte Octopus-ERP** : le **Compte lié** lui donne accès à **Mon planning** ; pour un formateur sans compte, **Inviter à se connecter** (proposé si vous pouvez aussi inviter des utilisateurs) lui crée un accès ;
- ses **Indisponibilités** : **Du**, **Au**, un **Motif** facultatif, puis **Ajouter**. Celles que vous saisissez ici sont validées d'office ; celles que le formateur saisit dans **Mon planning** affichent **En attente de validation** ou **Refusée** tant qu'elles ne sont pas validées (voir « Valider les indisponibilités des formateurs »).

![La page d'un formateur](capture:formateurs-et-salles-fiche)

**Supprimer** retire le formateur (sa fiche de personne reste dans le CRM). Un formateur qui a des séances ne se supprime pas : décochez **Actif (proposé au planning)**.

> **Bon à savoir** : pour couper l'accès d'un formateur à son planning, retirez le compte lié sur sa page.
