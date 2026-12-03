# Alertes des responsables — conception courte (2026-12-01)

## Demande

« Quand une action est attendue par un responsable, il faut une alerte » — exemple : une signature (rattrapage) à
valider. Le **responsable du DAS** concerné reçoit l'alerte ; quand le responsable de DAS est alerté, **Admin (bureau)**
l'est aussi. L'utilisateur a délégué les choix (réunion) : décisions ci-dessous, à relire au débrief.

## Décisions (prises pour l'utilisateur)

1. **Source unique = « À traiter »** (`Core\Todo\TodoSources`) : chaque ligne suit déjà le droit et son périmètre
   (« Ses DAS » pour le Responsable DAS, « Tout l'organisme » pour la direction et Admin (bureau)). Pas de seconde
   mécanique d'alerte : ce qui est compté à l'écran est ce qui est alerté.
2. **Responsable DAS** : reçoit par défaut le droit « Saisir les présences » (`sessions.attendance.manage`) sur
   « Ses DAS » — sans lui, il ne pouvait ni confirmer un rattrapage ni valider une demi-journée, donc jamais être
   alerté (cas de l'exemple). Accordé une fois aux organismes existants par `tms:permissions:sync` (mécanique
   habituelle, un administrateur peut le retirer). « Clôturer les présences » reste à la direction.
3. **Admin (bureau) en copie** : il a les droits de la direction sur « Tout l'organisme » (PR #120), il voit donc
   chaque ligne de chaque DAS en même temps que le responsable du DAS. Pas de relais à délai (plus simple, rien ne
   reste sans destinataire).
4. **Forme** :
   - **cloche** dans la barre du haut avec le total « À traiter » (même prop `todo_total`, cache 60 s), lien vers
     `/a-traiter` ; masquée sans aucune source ;
   - **récapitulatif par e-mail chaque matin de semaine** (automatisme `todo_digest`, `tms:automation:daily`,
     7 h 15 Paris, lundi à vendredi) aux utilisateurs actifs qui ont au moins une ligne non nulle : la liste
     « libellé : nombre » et le lien vers « À traiter » à l'adresse de l'organisme (`TenantUrl`). Aucune donnée
     personnelle dans l'e-mail. Un seul envoi par utilisateur et par jour (`AutomationSends`). Réglage
     Administration › Automatismes « Récapitulatif À traiter par e-mail » (activé par défaut). Modèle d'e-mail
     modifiable `todo_digest`.
   - Pas d'e-mail à chaque évènement (trop bruyant), pas de notification temps réel (hors périmètre).

## Hors périmètre

Désabonnement individuel (réglage par utilisateur), relais après délai, notifications push.
