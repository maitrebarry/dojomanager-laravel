# DojoManager

Application de gestion administrative, pédagogique et financière pour une fédération
d'arts martiaux (disciples, grades, licences, cotisations, ceintures noires) —
réécriture en **Laravel/Blade** de l'application d'origine (backend Spring Boot +
frontend React, dossier `DojoManager/` du poste). Ce document a deux objectifs, comme
le README du frontend d'origine :

- servir de guide technique pour installer et lancer l'application ;
- servir de guide fonctionnel complet pour tous les modules, dans l'ordre de la
  navigation, **y compris les modules qui n'existaient pas dans la version
  Spring+React** et qui ont été ajoutés au fil de cette réécriture.

## 1. Base technique

- **Laravel 13** (PHP ^8.3), Blade pour les vues (pas de SPA séparée : tout est rendu
  côté serveur, contrairement à la version d'origine qui séparait un backend Spring
  et un frontend React communiquant en API).
- **MySQL/MariaDB** comme base de données.
- **barryvdh/laravel-dompdf** pour tous les documents PDF (cartes de licence, reçus,
  attestations, listes de candidats).
- **endroid/qr-code** pour les QR codes des licences.
- **SweetAlert2** (CDN) pour les confirmations et notifications, **Bootstrap 5.3**
  pour l'interface.
- Pas de build frontend (pas de npm/webpack) : les assets JS/CSS sont soit inline
  dans les vues, soit servis tels quels depuis `public/`.

Fichiers/dossiers principaux :

- `app/Http/Controllers/Admin/` : contrôleurs des modules admin ;
- `app/Models/` : modèles Eloquent ;
- `app/Models/Concerns/ScopedToUser.php` : trait de cloisonnement multi-tenant
  (fédération → ligue → salle), utilisé par la quasi-totalité des modèles via
  `Model::visibleTo($user)` ;
- `resources/views/admin/` : interfaces d'administration (une vue par module) ;
- `resources/views/layouts/sidebar.blade.php` : configuration de la navigation ;
- `routes/web.php` : toutes les routes web.

## 2. Installation (développement local)

```bash
cd DojoManager_laravel
composer install
cp .env.example .env
php artisan key:generate
```

Configurer la base de données dans `.env` :

```env
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=dojomanager
DB_USERNAME=root
DB_PASSWORD=
```

`APP_URL` doit correspondre exactement à l'adresse utilisée pour accéder au site
(y compris le port) — une valeur incorrecte casse la génération des liens vers les
fichiers uploadés (photos de disciples, etc.).

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

L'application est alors disponible sur `http://127.0.0.1:8000`.

**Déploiement en production** : voir [`DEPLOY.md`](DEPLOY.md) (procédure détaillée
pour un hébergement mutualisé de type LWS, y compris les cas particuliers sans accès
SSH, sans `symlink()`, ou sans `mod_rewrite`).

## 3. Rôles et périmètres

Quatre rôles, du plus large au plus restreint :

- `superadmin` : vue globale, seul rôle non soumis au cloisonnement de périmètre ;
- `federation` : vue sur toute sa fédération (toutes les ligues et salles qui en
  dépendent) ;
- `ligue` : vue sur sa ligue et les salles qui en dépendent ;
- `maitre` : vue sur sa seule salle.

Le cloisonnement est appliqué au niveau des requêtes Eloquent via le trait
`ScopedToUser` (`Model::visibleTo($user)`), pas seulement au niveau de l'affichage —
une ligue ne peut donc pas accéder aux données d'une autre ligue même en forgeant une
URL directement.

## 4. Navigation générale et modules

Ordre de la sidebar, piloté par les rôles et permissions (`PermissionSeeder`) :

1. Tableau de bord
2. Disciples
3. Ceintures noires
4. Passages de grades
5. Finances (Mensualités, Cotisations annuelles)
6. Paramètres

### 4.1. Tableau de bord

Statistiques adaptées au rôle connecté (vue globale pour le superadmin/la
fédération, vue ligue, vue salle pour un maître). Cartes redessinées en dégradés de
couleur avec icônes, 3 par ligne.

### 4.2. Disciples

Public principal : `maitre`. Gestion des disciples d'une salle : fiche complète
(identité, naissance, contact, grade), photo, reçu d'inscription imprimable. Sert de
source de vérité pour les autres modules (passages de grade, mensualités,
cotisations, cartes de licence).

### 4.3. Ceintures noires

Public principal : `superadmin`, `federation`, `ligue`. Liste consolidée des
ceintures noires (grade `DAN`), à partir de **trois sources** (voir aussi § 5.5) :

- les disciples au grade DAN ;
- les saisies manuelles (personnes non enregistrées comme disciple) ;
- les maîtres/responsables de ligue ou fédération eux-mêmes, dès lors qu'ils ont un
  grade DAN **et** sont responsables d'au moins une salle.

### 4.4. Passages de grades

Cycle complet : configuration (frais, grille tarifaire), soumission des candidats,
examen (notation), finalisation, attestations PDF. Types de session `KEUP` (portée
par une ligue) et `DAN` (portée par une fédération), avec délégation possible des
privilèges de validation/examen — logique reprise de la version Spring+React.

**Validation des candidatures** : une candidature est **validée d'office dès que
les frais de passage sont entièrement payés** (session gratuite : validée tout de
suite) ; avant, elle reste « en attente ». Seules les candidatures validées
apparaissent dans l'onglet Examen et peuvent être notées. Le résultat de l'examen
(admis / ajourné) est distinct de la validation ; l'attestation est réservée aux
admis. Un maître ne voit et ne soumet que les candidats de sa salle.

**Admission groupée** : dans l'onglet Examen, on coche les candidats voulus (ou tous)
et on les déclare **admis** (ou ajournés) en un clic, sans saisir de notes ; les notes
déjà saisies sont gardées et les candidatures non validées ignorées. À la
**finalisation**, chaque disciple admis passe automatiquement au grade visé, avec la
date de la session dans son historique des grades (et donc sur sa carte de licence) ;
jamais de rétrogradation. Une session finalisée ne peut plus être modifiée, sauf à
la **rouvrir** (bouton « Rouvrir la session » de l'onglet Examen), par exemple si elle
a été finalisée avant de faire passer les candidats : on complète les résultats, puis
on finalise de nouveau, ce qui applique les grades.

**Ordre de passage et examen manuel** : l'onglet Examen se filtre par salle. Le
grade passe toujours en premier : tous les candidats au 9e Keup, puis au 8e, et ainsi
de suite jusqu'au 1er Keup. À l'intérieur de chaque grade, on choisit l'un des trois
ordres suivants :

- par salle puis par nom (ordre par défaut) ;
- salle par salle ;
- **mixé** : les salles alternent par groupes de 3, de 5 ou d'un autre nombre de
  candidats choisi, et les groupes sont numérotés. Le bouton « Imprimer (examen manuel) » donne la fiche
de notation PDF avec le même filtre et le même ordre, plus la colonne du groupe en
mode mixé.

Voir aussi § 5.1 et 5.2 pour la voie alternative de mise à jour des grades, ajoutée
dans cette version Laravel.

### 4.5. Finances

- **Mensualités** (public : `maitre`) : suivi des paiements mensuels au niveau de la
  salle, reçus imprimables (voir § 5.3).
- **Cotisations annuelles** (public : `superadmin`, `federation`, `ligue`) :
  campagnes de cotisation annuelle des ceintures noires — fige la liste des
  ceintures noires du moment (les trois sources du § 4.3, y compris les
  maîtres/responsables) et leur applique un montant.

### 4.6. Paramètres

Fédérations, Ligues, Grades, Salles, Utilisateurs, Permissions, Assigner Permission
(cet ordre — voir § 5.9 pour le détail des deux derniers onglets, ajoutés/complétés
dans cette version).

### 4.7. Module présent mais non relié à la navigation

Un module **Compétitions/Combats** existe (contrôleurs et vues complets, routes
`admin.competitions.*` / `admin.combats.*`) mais n'a pas d'entrée dans la sidebar —
hérité de la version d'origine, jamais branché côté Laravel. À relier si le besoin
se confirme.

## 5. Modules absents de la version Spring+React d'origine

Cette section documente tout ce qui a été **ajouté** pendant la réécriture Laravel et
qui n'a pas d'équivalent dans `DojoManager/dojo-frontend` / `dojomanager_backend`.

### 5.1. Mise à jour directe des grades (sans session de passage formelle)

Écran `admin/disciples/grades` (bouton "Mise à jour des grades" depuis la liste des
disciples), réservé au rôle `maitre` avec la permission `DISCIPLE_UPDATE`.

Raison d'être : dans la version d'origine, un passage de grade nécessite une session
créée par une ligue ou une fédération. Un maître qui utilise l'application sans que
sa ligue/fédération n'y adhère encore ne pourrait donc jamais faire progresser ses
disciples. Ce module permet au maître de faire progresser un disciple au grade
suivant (ou à un grade choisi) directement, sans passer par le cycle complet de
session/soumission/examen.

Fonctions :

- mise à jour individuelle ou en lot (sélection multiple) ;
- mode "grade suivant" (calculé automatiquement à partir de la séquence de grades de
  la fédération, `niveau` croissant, KEUP puis DAN) ou "grade choisi" ;
- option pour rafraîchir la date d'obtention du grade ;
- impression d'attestations de grade (individuelle ou pour la sélection) ;
- génération de la **liste des candidats au passage de grade**, avec l'en-tête
  officiel (ministère / fédération / ligue à gauche, République du Mali à droite),
  utilisable par un maître pour préparer une passation même sans que ligue/fédération
  ne l'ait organisée.

### 5.2. Historique des grades par disciple

Écran `admin/disciples/{disciple}/grades-historique` (bouton "Historique des grades"
depuis la fiche disciple). Permet de saisir, pour chaque grade de la séquence, la
date d'obtention exacte — alimente automatiquement le tableau des grades au verso de
la carte de licence de salle (§ 5.4), et est renseigné automatiquement à chaque
mise à jour de grade (§ 5.1).

### 5.3. Reçus thermiques et envoi WhatsApp automatique

Reçu d'inscription disciple et reçu de mensualité, au format ticket thermique
(80 mm, fidèle au rendu d'une imprimante de caisse), imprimables et **envoyables
directement par WhatsApp** :

- `whatsapp-bridge/` : passerelle Node.js locale (Baileys, protocole WhatsApp Web
  non officiel) qui tourne sur un poste du club et reste connectée en continu — voir
  son propre [README](whatsapp-bridge/README.md) ;
- le navigateur du poste appelle cette passerelle en local (`127.0.0.1:9300` par
  défaut) pour capturer le reçu à l'écran et l'envoyer, sans jamais transiter par le
  serveur web (important pour un hébergement mutualisé comme LWS, qui ne peut pas
  faire tourner un processus permanent — voir `DEPLOY.md` § 6) ;
- envoi automatique proposé juste après la création d'un disciple ou l'encaissement
  d'une mensualité, en plus du bouton d'envoi manuel.

### 5.4. Cartes de licence étendues au-delà des disciples

Dans la version d'origine, seuls les disciples ont une carte de licence. Cette
version permet aussi d'imprimer une carte régionale/fédérale pour :

- un **maître ou responsable de ligue/fédération** lui-même (il est souvent
  lui-même une ceinture noire, cf. § 4.3) ;
- une **ceinture noire saisie manuellement**.

Techniquement : `LicenceController::disciples()` accepte `?ids=` (disciples,
existant), `?user_ids=` (maîtres/responsables, nouveau) et `?manuelle_ids=` (saisies
manuelles, nouveau), avec la même logique de cloisonnement `visibleTo()`. La case à
cocher correspondante a été ajoutée sur les trois types de lignes de l'écran
Ceintures noires.

Sur la **carte de salle** (verso, imprimée par un maître pour ses disciples) : le
tableau des grades KEUP est désormais rempli automatiquement (date d'obtention +
signature/nom/grade du maître) à partir de l'historique du § 5.2, au lieu d'un
tableau vide à remplir à la main. L'en-tête "Signature du Directeur Technique" a été
renommé "Signature du Maître de salle" sur cette carte uniquement (les cartes
ligue/fédération gardent leur libellé d'origine).

### 5.5. Matricule automatique

Les ceintures noires saisies manuellement et les maîtres/responsables imprimant leur
propre carte reçoivent désormais un **matricule attribué automatiquement**
(`App\Support\MatriculeGenerator`) : préfixe dérivé de la ligue (ex. `SEG-`) suivi
d'un compteur séquentiel partagé entre les deux sources pour éviter toute collision
(ex. `SEG-0001`, `SEG-0002`...). Plus de saisie manuelle du matricule, jamais
modifiable une fois attribué.

### 5.6. Interface mobile / PWA

L'application peut être installée comme une application (Progressive Web App) :
`public/manifest.webmanifest`, `public/sw.js` (mode hors-ligne basique), bannière
d'installation adaptée iOS/Android/desktop. Interface responsive pensée mobile-first.

### 5.7. Mode sombre

Thème sombre complet (variables CSS dédiées, corrections spécifiques pour les
composants Bootstrap qui ne suivent pas les variables globales par défaut : tableaux,
modales, SweetAlert2).

### 5.8. Sécurité de connexion

- **Limitation des tentatives** : blocage temporaire (3 minutes) après 5 échecs
  consécutifs, avec compteur de tentatives restantes affiché à chaque échec.
- **Blocage d'utilisateur avec motif personnalisé** : un superadmin peut désactiver
  n'importe quel compte (sauf un autre superadmin) avec un motif libre — ce motif
  est alors affiché à l'utilisateur bloqué à sa prochaine tentative de connexion
  (par défaut, un message générique l'invite à contacter l'administrateur pour une
  mise à jour). Deux permissions dédiées et indépendantes contrôlent la
  fonctionnalité : voir l'icône (`UTILISATEUR_ACTIVATION_READ`) et
  bloquer/débloquer (`UTILISATEUR_ACTIVATE`).

### 5.9. Gestion des permissions : deux écrans distincts

La version d'origine n'a qu'un seul écran de gestion des permissions (assignation à
un utilisateur). Cette version sépare :

- **Permissions** (onglet Paramètres, réservé au superadmin) : CRUD des permissions
  elles-mêmes (créer/renommer/supprimer un droit), groupé par module pour la
  lisibilité ;
- **Assigner Permission** (inchangé dans son principe) : cocher les permissions
  existantes pour un utilisateur donné de son périmètre.

### 5.10. Module Abonnement (documenté, non implémenté)

Un modèle de facturation par palier (fédération/ligue/salle, avec couverture en
cascade) a été conçu et documenté en détail dans
[`ABONNEMENT.md`](ABONNEMENT.md), à la demande explicite du club pour une mise en
œuvre future — **non implémenté à ce jour**, le fichier sert de spécification.

### 5.11. Licences régionales payantes

Menu **Finances → Licences régionales** (rôles ligue et fédération, permission
`COTISATION_MANAGE`). La carte de licence régionale d'un disciple ne s'imprime
qu'une fois sa licence de l'année payée à la ligue :

- la ligue fixe son **tarif pour l'année** (une licence payée vaut pour l'année
  civile, à repayer l'année suivante ; pas de paiement partiel) ;
- elle encaisse **par groupe** : une salle, la salle d'attente « SANS SALLE », ou
  les disciples cochés dans **Pratiquants** (bouton « Payer les licences ») ; un
  seul **reçu groupé** (PDF A4, numéro `LR<ligue>-<année>-0001`) pour tout le
  groupe, annulable s'il a été saisi par erreur ;
- depuis **Pratiquants**, le bouton des cartes n'imprime que les disciples payés :
  les autres sont listés dans un bandeau (non imprimé) avec un lien pour encaisser
  leur licence ; si aucun n'est payé, on arrive directement sur la page de paiement.

Seules les cartes des disciples sont concernées : les cartes des ceintures noires
(comptes et fiches manuelles) et les cartes fédérales ne sont pas bloquées.

### 5.12. Doublons de disciples entre salles

À la saisie, une même personne ne peut pas être enregistrée deux fois **dans la même
salle**. La page **Pratiquants → Doublons** retrouve en plus les fiches de la
circonscription qui semblent être la même personne **dans deux salles différentes**
(par exemple un combattant placé dans « SANS SALLE » puis inscrit par son maître) :
même prénom et nom (accents et majuscules ignorés) et date de naissance compatible
(identique, même année quand l'une n'est connue qu'à l'année, ou inconnue). Deux
homonymes nés à des dates différentes ne sont pas signalés.

Pour chaque groupe, on choisit la fiche à garder et on **fusionne** : mensualités
et leurs paiements, licences régionales, historique des grades, inscriptions et
combats de compétition, passages de grade et cotisations annuelles passent sur la
fiche gardée ; ses cases vides sont complétées (photo, téléphone, date de naissance
précise, grade le plus élevé…) ; les autres fiches sont **archivées**, pas
supprimées. Si la licence de la même année avait été payée sur deux fiches,
l'application le signale pour annuler un reçu ou rembourser. Un bandeau dans
Pratiquants et un repère « doublon ? » sur la page de paiement préviennent avant
d'encaisser.

### 5.13. Bureau de la ligue et vice-présidents en lecture seule

La page **Bureau de la ligue** (menu de la ligue et de la fédération, qui choisit
la ligue) enregistre les membres du bureau : président, 1er, 2e et 3e
vice-présidents, secrétaire général, trésorier et DTN. Chaque fonction n'est tenue
que par une personne à la fois. Chaque membre reçoit un compte de rôle ligue ; il
se connecte avec son téléphone et un mot de passe à 6 chiffres, affiché une seule
fois. Un compte de la ligue qui existe déjà peut recevoir une fonction depuis la
liste. Retirer un membre désactive son compte.

La fonction de **président de la ligue** est attribuée, changée ou retirée uniquement
par la **fédération** ou le **superadmin** ; la ligue gère les autres fonctions.

Les **vice-présidents** voient toute leur ligue, comme le président, mais **en
lecture seule** : toute modification est refusée, sauf la déconnexion, la langue,
le profil et le mot de passe. Un bandeau le rappelle sur chaque page.

Les membres du bureau apparaissent avec leur fonction dans **Pratiquants → Photos →
« Maîtres et membres des bureaux »**, pour la photo de leur carte.

### 5.14. Salles mères

La page **Salles mères** permet de :

- désigner une salle comme salle mère, même avant d'y rattacher une salle ;
- enregistrer son **responsable** : nom, téléphone, grade et compte de maître ;
- rattacher ou détacher ses **salles affiliées**, qui doivent être de la même ligue,
  sans boucle possible.

Dès qu'une salle est désignée, son maître voit l'espace « Mes salles affiliées ».
La migration `2026_12_13_000002` désigne comme mères les salles qui ont déjà des
salles dérivées.

### 5.15. Signatures et cachet de la licence régionale

La page **Licences régionales → Signatures et cachet** est aussi accessible depuis
**Bureau de la ligue**. On y enregistre une fois :

- la **signature du président** de la ligue : dessinée à l'écran, ou image téléversée.
  Seul le compte ayant la fonction « Président de la ligue » peut l'enregistrer, la
  remplacer ou la supprimer ;
- le **cachet** de la ligue (image téléversée, de préférence un PNG à fond
  transparent) ;
- la **signature du directeur technique** : une image téléversée, ou une signature
  dessinée dans le cadre à la souris, au doigt ou au stylet.

Sur chaque licence régionale imprimée, la signature du président et le cachet
figurent au bas de la carte. La signature du DTN est apposée dans le tableau des
grades, sur chaque grade **jusqu'au grade actuel du titulaire** : un 7e Keup est signé
aux 9e, 8e et 7e Keup, une ceinture noire sur tout le tableau. La colonne « Date
d'obtention » reprend l'historique des grades du disciple.

### 5.16. Contrôle des grades : verrou, demandes, journal

**Fiche en saisie.** Tant qu'aucune licence régionale n'a été payée pour un
disciple, son maître règle librement son grade et ses dates d'obtention : ce sont
les données de départ.

**Fiche verrouillée.** Une fois une licence payée, la fiche est verrouillée 🔒 :
la ligue l'a vue. Le grade ne change plus que de deux façons :

- par une **passation de grades** finalisée ;
- par une **demande motivée** du maître, envoyée depuis « Mise à jour des grades ».

Le président de la ligue, ou toute personne ayant la permission
`GRADES_VALIDER`, accepte ou refuse la demande. Un refus doit être motivé. La
fiche disciple, la saisie et l'import du recensement ne contournent pas le verrou.

**Dates des grades déjà atteints.** Le bouton « Modifier les dates » n'apparaît
que si la fiche est en saisie, ou avec la permission `GRADES_DATES`. Sans cette
permission, le maître **demande la rectification des dates**, avec un motif. Si la
ligue accepte, un bouton « Corriger » ouvre la page des dates **une seule fois** :
dès l'enregistrement, elle se referme. On ne peut dater que les grades déjà
atteints. Les présidents de ligue et de fédération ont
ces droits d'office. Les nouveaux comptes de ligue et de fédération ne les
reçoivent pas par défaut : le président les donne dans les permissions.

**Suivi.** La page **Changements de grade** (ligue, fédération) présente les
demandes à décider. Elle tient aussi le **journal** de chaque changement : passation,
demande acceptée, changement direct, saisie et correction de dates, avec l'auteur
et la date.

**Annuler un changement.** Une demande acceptée par erreur se corrige depuis le
journal. Le président, ou la permission `GRADES_VALIDER`, clique sur « Annuler ce
changement » ↺ et donne un motif obligatoire. Le disciple retrouve le grade
précédent avec sa date, et la date du grade annulé est retirée. La ligne passe
« Annulé », la demande devient « Annulée », et l'annulation est inscrite au
journal. Le bouton n'apparaît que si le disciple est encore à ce grade.

Sur « Mise à jour des grades », aucun disciple n'est coché d'office. « Appliquer »
demande une confirmation qui rappelle le nombre de disciples, le grade visé et la date.

**Passation sur deux jours.** Dans « Modifier » une session, renseigner le
« Second jour » et le grade visé à partir duquel on passe ce jour-là. Exemple : 9e
à 6e Keup le premier jour, les autres à partir du 5e Keup le lendemain. À la
clôture, chaque admis reçoit la date de **son** jour : historique, licence et
attestation. La liste et l'examen affichent « 28/06/2026 et 29/06/2026 ».

**Date d'obtention.** Le champ « Obtenu le » de « Mise à jour des grades » est rempli
avec la date du jour et peut être changé ; une date future est refusée. Pour un
disciple admis à une passation clôturée, c'est toujours la **date de la session**
qui est inscrite (celle de son jour si la session dure deux jours). La clôture d'une session inscrit aussi sa date pour les disciples
déjà montés à la main. Pour réparer les dates déjà enregistrées avec la date du jour :

```bash
php artisan grades:dates-sessions --dry-run   # liste
php artisan grades:dates-sessions             # corrige
```

### 5.17. Modèles de la licence de la salle

La planche de cartes que le maître imprime (86 × 54 mm, recto et verso) est une
carte de **club**. Elle met en avant le nom de la salle et son maître ; la ligue
n'apparaît qu'en petit. Elle est volontairement différente de la licence régionale,
qui porte l'en-tête officiel (ministère, République, drapeau).

Quatre modèles se choisissent dans la liste « Modèle de carte » en haut de la
planche. Le choix est retenu pour la salle :

- **Élégant** (par défaut) : vert nuit et or, corps blanc fermé par une vague ;
- **Vagues** : fond blanc, vagues vertes et filet or ;
- **Prestige** : noir et or, double cadre ;
- **Moderne** : fond blanc, colonne verte, photo à droite.

Les fonds sont dessinés en SVG (`App\Support\DecorLicence`), donc identiques à
l'écran, à l'impression et dans le PDF. Le verso (tableau des grades signé par le
maître) n'a ni fond ni cadre, pour que le décalage recto/verso de l'imprimante
reste invisible.

Chaque dos porte le nom et le n° du disciple. Avec un retournement sur le **bord
long**, chaque verso tombe exactement au dos de son recto : sur la page verso, les
colonnes sont inversées, et une carte seule en fin de planche va à droite.

### 5.18. Atelier des cartes de licence

Menu **Cartes de licence** : la salle comme la ligue y préparent leurs cartes, sur le
modèle des cartes scolaires et des bulletins de KalanNet. Les boutons « Imprimer les
licences » des listes (Disciples, Pratiquants, Ceintures noires) y mènent avec la
sélection.

1. **Modèle** : vignettes, aperçu avec un vrai disciple, modèle retenu marqué
   « Choisi ». Salle : Élégant, Vagues, Prestige, Moderne. Ligue : Officiel pliable
   (Kieup).
2. **Disciples** : la sélection reçue, ou une salle à choisir, avec une recherche.
   Pour la ligue, les licences non payées sont grisées, avec un lien pour les régler.
3. **Génération** : un écran plein page montre la roue tricolore, la barre de
   progression, les pages en attente, les pages prêtes et l'aperçu. Chaque page est
   dessinée dans le navigateur, puis assemblée en un PDF A4. On peut ensuite le
   **télécharger**, l'**imprimer** ou l'**envoyer** :
   - partage natif (sur téléphone, WhatsApp, e-mail…, fichier joint) ;
   - ou **lien de téléchargement** valable 7 jours (signé, sans compte), à copier ou
     à envoyer par WhatsApp ou e-mail, pour qu'un tiers (imprimerie, secrétariat)
     l'imprime.

Les fichiers partagés sont gardés dans `storage/app/private/licences-partages` et
supprimés après 7 jours.

### 5.19. Paiement des cartes de la salle

Menu **Paiement des cartes** (Finances, maître de salle), sur le modèle de la licence
régionale :

1. **Tarif** : le maître fixe le prix de la carte pour l'année. Sans tarif, la carte
   reste gratuite et s'imprime librement.
2. **Encaissement groupé** : on coche les disciples non payés, on choisit le mode de
   paiement, et un seul **reçu PDF** (`CS{salle}-{année}-0001`) couvre tout le groupe.
   Un disciple ne peut pas payer deux fois la même année. Un reçu peut être annulé.
3. **Impression** : dès qu'un tarif existe, seules les cartes payées s'impriment.
   Dans l'atelier, les non payées sont grisées avec un lien vers l'encaissement. Sur
   la planche, un bandeau indique les cartes écartées.

Tables : `carte_salle_tarifs`, `carte_salle_paiements` (à migrer sur le serveur).

### 5.20. Sélection nationale de la ligue

Une compétition peut durer plusieurs jours : sa **date de fin** est facultative, le rapport
journalier propose chacun de ses jours.


Menu **Sélection nationale** (ligue et fédération). La ligue choisit les combattants qui la
représenteront à la compétition nationale de la fédération, avec la délégation qui les
accompagne :

1. **Nouvelle sélection** : intitulé, compétition nationale visée (si la fédération l'a déjà
   créée), dates (un championnat dure souvent deux jours) et lieu.
   Deux épreuves : **combat** et **poomsae** (kata en karaté et en judo), en individuel,
   paire mixte ou équipe de 3, avec les catégories d'âge de la discipline
   (`config/disciplines.php`, clé `forms`). Une même personne peut faire les deux.
2. **Prospection des combats** : pour une compétition de la ligue, chaque catégorie est
   classée (or, argent, bronze, puis les autres par nombre de victoires), avec la pesée et le
   club. Filtres par catégorie (ou groupe entier) et par résultat ; coche rapide de tout
   l'or, l'argent, le bronze ou le podium affiché, ou de toute une catégorie. On coche les athlètes à retenir, comme titulaires ou remplaçants. Résultat, pesée,
   catégorie et fiche du disciple (licence, grade, salle) sont repris.
3. **Ajout manuel** : toutes les infos d'une compétition (identité, naissance, poids,
   catégorie d'âge et de poids, salle ou club, grade, n° de licence, téléphone, statut). On
   peut partir d'une personne déjà enregistrée : disciple de la ligue, ceinture noire (saisie
   à la main ou compte maître) ou combattant des compétitions de la ligue. Ses infos et son
   dernier poids de compétition sont repris. La catégorie est proposée d'après la date de
   naissance, le sexe et le poids. Une même personne n'est jamais ajoutée deux fois. À
   l'ouverture de la sélection, les cases vides des athlètes déjà retenus sont complétées
   d'après leur fiche, sans rien remplacer de ce qui est saisi.
   **Cartes de licence régionale** : le bouton « Cartes de licence » ouvre l'atelier des cartes
   avec les sélectionnés, la délégation ou les deux (disciples, comptes, ceintures noires ;
   seules les licences payées de l'année s'impriment). Un sélectionné sans fiche est signalé ;
   « Créer leurs fiches » lui crée une fiche disciple (salle de son club, sinon « SANS SALLE »,
   matricule de la ligue) et relie ses inscriptions aux compétitions.
   **Paiement groupé** : « Payer les licences » encaisse, sur un seul reçu et au tarif de
   l'année, les licences régionales des sélectionnés et de la délégation ayant une fiche
   disciple et pas encore payées (droit `COTISATION_MANAGE`).
   **Fiches à compléter** : chaque sélectionné et membre de la délégation montre sa photo et,
   en rouge, ce qui lui manque (photo, naissance, sexe, grade, licence, téléphone, club, poids,
   fiche). Un compteur « fiches complètes » et des filtres (incomplètes, sans photo…) aident à
   tout renseigner ; un clic sur un manque ouvre la fiche. La photo déposée est enregistrée
   sur la fiche d'origine (disciple, ceinture noire, compte) pour la carte de licence, et ce
   qui est saisi complète les cases vides de cette fiche.
4. **Délégation** : chef de délégation, coachs, arbitres, médecin, officiels, chacun avec
   grade, licence et téléphone. Un membre se choisit parmi le bureau de la ligue, les
   maîtres des salles ou les disciples (sa qualité est reprise : « Maître — Nieleni »,
   « Secrétaire général de la ligue »), ou se saisit librement (personne extérieure).
5. **Envoi à la fédération** : la liste n'est plus modifiable. La ligue peut la reprendre,
   ou la fédération la renvoyer pour correction.
6. **Inscription** (fédération) : les combattants titulaires (et les remplaçants si on le
   coche) sont inscrits dans la compétition nationale ; les athlètes de poomsae restent sur
   la liste et le PDF, avec la ligue comme club et leur catégorie
   d'âge, prêts pour la pesée et le tirage.

Le **PDF** liste les athlètes par catégorie et la délégation, avec la signature et le cachet
du président de la ligue. Tables : `selections_nationales`, `selection_athletes`,
`selection_delegues`.

## 6. Structure du projet

```text
app/
├── Http/Controllers/Admin/      Contrôleurs des modules admin
├── Http/Controllers/Concerns/   Traits partagés (scoping, génération PDF thermique)
├── Models/                      Modèles Eloquent
├── Models/Concerns/             ScopedToUser (cloisonnement multi-tenant)
├── Support/                     Utilitaires (MatriculeGenerator, WhatsAppPhone, CardSettings)
└── Services/                    Services applicatifs (Auth, User, Permission)

database/
├── migrations/                  Structure de la base de données
└── seeders/                     Données initiales, dont PermissionSeeder

resources/views/
├── admin/                       Interfaces d'administration, une vue par module
├── auth/                        Authentification et profil
└── layouts/                     Layouts, sidebar et navigation

routes/
└── web.php                      Routes web de l'application

whatsapp-bridge/                 Passerelle Node.js d'envoi WhatsApp (voir son README)
```

## 7. Commandes utiles

```bash
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan migrate:fresh --seed   # développement uniquement, réinitialise la base
```

## 8. Git

```bash
git add <fichiers>
git commit -m "..."
git push origin main
```

## 9. Documents associés

- [`DEPLOY.md`](DEPLOY.md) : déploiement en production (hébergement mutualisé LWS).
- [`ABONNEMENT.md`](ABONNEMENT.md) : spécification du futur module d'abonnement.
- [`whatsapp-bridge/README.md`](whatsapp-bridge/README.md) : installation et
  utilisation de la passerelle WhatsApp locale.

## 10. Licence

Projet propriétaire.
