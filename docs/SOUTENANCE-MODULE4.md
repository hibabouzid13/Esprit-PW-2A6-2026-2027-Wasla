# WASLA — Module 4 : guide de soutenance

**Module 4 — Assistance d'urgence, solaire & fournisseurs** · Bechir Hellali · PW 2A6, Esprit 2026-2027

Ce document sert à présenter le module, à faire la démonstration et à répondre aux questions.
Chaque notion renvoie à une ligne précise du code : ouvrez le fichier et montrez-la.

---

## 1. Le module en 30 secondes

> Pendant une coupure d'eau ou d'électricité, WASLA met les citoyens en relation avec ceux qui peuvent les aider.
> Un citoyen publie une **demande d'aide** sur le *Relais de voisinage* ou envoie une **demande d'intervention** à un
> **fournisseur** vérifié (plombier, électricien…). Les **citoyens** (bénévoles), les **fournisseurs** et les
> citoyens **propriétaires d'installations solaires** répondent ; l'auteur accepte ou refuse les réponses. Les **personnes prioritaires**
> (dialyse, oxygène…) sont déclarées puis vérifiées par l'administrateur. Tout est en PHP natif, MVC, PDO et MySQL.

---

## 2. Les fichiers du module

| Couche | Fichier | Rôle |
|---|---|---|
| Model | `models/DemandeAssistanceModel.php` | Une ligne de `demande_assistance` |
| Model | `models/ReponseModel.php` | Une ligne de `reponse` |
| Model | `models/PersonnePrioritaireModel.php` | Une ligne de `personne_prioritaire` |
| Model | `models/InstallationSolaireModel.php` | Une ligne de `installation_solaire` |
| Model (commun) | `models/UserModel.php` | Une ligne de `utilisateur` (citoyens, fournisseurs) |
| Controller | `controllers/DemandeAssistanceController.php` | Demandes + réponses : CRUD, statuts, droits, notifications |
| Controller | `controllers/FournisseurController.php` | Comptes fournisseurs (Front et Back Office) |
| Controller | `controllers/PersonnePrioritaireController.php` | Déclarations « Priorité santé » + vérification admin |
| Controller | `controllers/InstallationSolaireController.php` | Installations solaires des citoyens + gestion admin |
| Routes | `routes/module4.php` | Actions : contrôle d'accès → contrôleur → vue |
| Vues Front | `views/frontoffice/pages/assistance/` et `.../fournisseurs/` | Relais, fournisseurs, priorité santé, installations, formulaires |
| Vues Back | `views/backoffice/pages/assistance/`, `.../fournisseurs/` | Listes, fiches, vérification |
| JS | `views/frontoffice/assets/js/services/assistance.js` | Champs conditionnels, ouverture des fenêtres |

---

## 3. Les tables utilisées et leurs relations

Le module ne crée aucune table : tout est dans le script commun `database/wasla.sql`.

```text
utilisateur (role = citoyen | fournisseur | entreprise | admin | steg | sonede)
   │ 1
   ├──< demande_assistance.id_utilisateur      (auteur)              ON DELETE CASCADE
   ├──< demande_assistance.id_fournisseur      (fournisseur visé)    ON DELETE SET NULL
   ├──< reponse.id_utilisateur                 (qui répond : bénévole) ON DELETE CASCADE
   ├──< installation_solaire.id_utilisateur    (citoyen propriétaire) ON DELETE CASCADE
   ├──< personne_prioritaire.id_utilisateur    (déclarant)           ON DELETE CASCADE
   └──< notification.id_utilisateur                                  ON DELETE CASCADE

demande_assistance 1 ──< reponse.id_demande                          ON DELETE CASCADE
installation_solaire 1 ──< reponse.id_installation (recharge proposée) ON DELETE SET NULL
zone 1 ──< (presque toutes les tables).id_zone                       ON DELETE RESTRICT
```

**À savoir expliquer :**

- **Clé étrangère** : la colonne `reponse.id_demande` ne peut contenir que l'id d'une demande qui existe.
- **`ON DELETE CASCADE`** : supprimer une demande supprime ses réponses.
- **`ON DELETE SET NULL`** : supprimer une installation vide `reponse.id_installation` ; la réponse est gardée.
- **`ON DELETE RESTRICT`** : on ne peut pas supprimer une zone encore utilisée.
- **`UNIQUE (id_demande, id_utilisateur)`** sur `reponse` : une seule réponse par personne et par demande, garanti par la base.
- **`CHECK`** : `consentement = 1`, `puissance_kwc > 0`, `annee_naissance BETWEEN 1900 AND 2100`.
- **Fournisseur est un RÔLE**, pas une table : une seule table `utilisateur`, avec une colonne `role`.
- **Bénévole et propriétaire solaire ne sont PAS des rôles** (décision de l'équipe, commit `03accab`) : ce sont des **citoyens**.
  Un bénévole est un citoyen qui répond à une demande (`reponse.id_utilisateur`) ; un propriétaire solaire est un citoyen
  qui a au moins une installation (`installation_solaire.id_utilisateur`).
  La base ne peut pas vérifier que `id_fournisseur` désigne bien un fournisseur : c'est le contrôleur qui le vérifie
  (`isFournisseurDisponible()`).

---

## 4. L'architecture MVC et le parcours d'une requête

| Couche | Fait | Ne fait jamais |
|---|---|---|
| **Model** | Stocke les valeurs d'UNE ligne : attributs privés, getters/setters, `fromArray()` | SQL, HTML, règles métier |
| **Controller** | SQL préparé, validation, droits, règles métier | HTML |
| **View** | Affiche le HTML, échappe chaque donnée avec `e()` | SQL, décision de droits |
| **Routes** | Pour une action : contrôle d'accès → contrôleur → vue | — |

> Convention de l'équipe : le SQL est dans les **contrôleurs**, les modèles ne contiennent que des données
> (README, `docs/GUIDE-EQUIPE.md`). Une seule source de vérité pour les requêtes et les droits.

### Exemple complet : un citoyen déclare une personne prioritaire

1. **Navigateur** : le formulaire de `sante.php` est envoyé en `POST` vers `index.php?action=sante`, avec le champ caché `csrf_token`.
2. **`index.php`** :
   - démarre la session sécurisée ;
   - charge les classes automatiquement (`spl_autoload_register`, `index.php:65`) ;
   - lit toutes les routes (`index.php:78`) ;
   - **refuse tout POST sans jeton CSRF valide** (`index.php:104`).
3. **Route `'sante'`** (`routes/module4.php:600`) :
   - `AuthController::requireRole(PersonnePrioritaireController::DECLARANT_ROLES)` : non connecté → connexion ; mauvais rôle → 403 ;
   - `$m4Post()` (`routes/module4.php:60`) nettoie `$_POST` : une valeur envoyée sous forme de liste devient `""`.
4. **Contrôleur** `PersonnePrioritaireController::create()` (`:217`) :
   - `fill()` (`:390`) appelle `validate()` avec `rules()` (`:85`), puis fait les contrôles métier : année entre 1900 et l'année en cours, lien obligatoire pour un proche, gouvernorat existant… ;
   - le déclarant est pris dans la **session**, jamais dans le formulaire ; le statut est forcé à `en_attente` ;
   - `INSERT` préparé (`:233`).
5. **MySQL** : vérifie les clés étrangères et le `CHECK consentement = 1`.
6. **Retour** :
   - succès : message flash puis **redirection** (patron Post-Redirect-Get : recharger la page ne renvoie pas le formulaire) ;
   - échec : la route réaffiche la vue avec `$errors`, et `fieldError()` écrit le message sous chaque champ.
7. **Vue** `sante.php` :
   - `ob_start()` (`:27`) capture le HTML ;
   - le HTML est placé dans `$content`, puis `layout.php` (`:192`) l'entoure de l'en-tête et du pied de page.

---

## 5. Les notions PHP à savoir expliquer (avec l'exemple à montrer)

| Notion | Explication courte | Où le montrer |
|---|---|---|
| `require_once` | Inclut un fichier **une seule fois** (sinon : « classe déjà déclarée ») | haut de `PersonnePrioritaireController.php` |
| `class … extends Controller` | Héritage : le contrôleur récupère `$this->db` et `validate()` | `PersonnePrioritaireController.php` (déclaration de la classe) |
| `__construct()` | Exécuté à la création de l'objet (`new`). Ici, il récupère la connexion PDO | `controllers/Controller.php:29` |
| `$this` | L'objet courant : `$this->db`, `$this->idPersonne` | partout dans les classes |
| `private` / `protected` / `public` | `private` : seulement dans la classe ; `protected` : la classe et ses enfants (`$db`) ; `public` : partout | `PersonnePrioritaireModel.php:58`, `Controller.php` |
| Getters / setters | Seule façon de lire ou écrire un attribut privé ; le type est imposé (`int`, `?string`) | `PersonnePrioritaireModel.php` |
| `static` / `self::` | Appelé sur la classe, sans objet : `PersonnePrioritaireModel::fromArray($row)`, `self::SELECT` | `PersonnePrioritaireModel.php:164` |
| `const` | Valeur fixe de la classe (listes des ENUM) ; une seule source pour la vue et la validation | `PersonnePrioritaireModel.php:34` (`BESOINS`) |
| **PDO / Singleton** | Une seule connexion par requête, partagée : `Database::getConnexion()` | `config/database.php:23` |
| `prepare()` + `execute()` | La requête part avec des marqueurs `:id` ; les valeurs sont envoyées **séparément** : MySQL ne les lit jamais comme du SQL | `PersonnePrioritaireController.php:124` (`findById`) |
| `bindValue()` / `bindParam()` | Le projet passe les valeurs dans `execute([...])`, ce qui revient à un `bindValue()` par marqueur. `bindParam()` lie une **variable** (lue au moment de `execute`) ; on n'en a pas besoin | même exemple |
| `ATTR_EMULATE_PREPARES = false` | Vraies requêtes préparées côté MySQL (pas une simulation par PHP) | `config/database.php:34` |
| `fetch()` / `fetchAll()` | Une ligne (ou `false`) / toutes les lignes, en tableaux associatifs (`FETCH_ASSOC`) | `findById` (`:124`) / `getMine` (`:139`) |
| `try` / `catch` | Attraper une exception : erreur MySQL 1062 (doublon) → message propre | `DemandeAssistanceController.php:735` |
| Transaction | `beginTransaction()` → `commit()` ou `rollBack()` : tout ou rien | `DemandeAssistanceController.php:777`, `InstallationSolaireController.php:263` |
| `SELECT … FOR UPDATE` | Verrouille la ligne pendant la vérification (suppression sûre) | `InstallationSolaireController.php:257` |
| `$_GET` / `$_POST` | Paramètres de l'URL / champs du formulaire ; **jamais utilisés bruts** : `$m4Id`, `$m4Post` | `routes/module4.php:60` et `:75` |
| `$_SESSION` | Données de l'utilisateur gardées sur le **serveur** ; le navigateur n'a que l'identifiant (cookie `PHPSESSID`) | `AuthController.php:47` (`currentUser`) |
| `htmlspecialchars()` | Transforme `<` en `&lt;` : un `<script>` saisi s'affiche comme du texte. Fonction `e()` | `config/helpers.php:13` |
| `password_hash()` / `password_verify()` | bcrypt avec un sel aléatoire (résultat en `$2y$…`) ; vérification sans jamais déchiffrer | `FournisseurController.php:242`, `AuthController.php:285` |
| Validation JS **et** PHP | Mêmes règles dans `data-rules` (navigateur) et dans `validate()` (serveur). **Seul le PHP protège la base** : le JS peut être désactivé | `_champs-prioritaire.php:38`, `Controller.php:43` |
| Routes et paramètres | `index.php?action=installation-modifier&id=5` → clé `'installation-modifier'` dans `routes/module4.php` ; `id` lu avec `$m4Id` | `routes/module4.php:762` |
| Fonction anonyme + `use` | Chaque route est une `function () use ($m4Id) { … }` ; `use` lui donne accès aux petites fonctions du haut du fichier | `routes/module4.php` |

---

## 6. Les fonctionnalités et leurs règles

### 6.1 Demandes d'assistance et réponses

| Opération | Qui | Règle |
|---|---|---|
| Publier sur le Relais (demande ou offre) | Compte du Front Office | **Aucun numéro de téléphone** dans le texte public (`checkNoPhone`, `:493`) |
| Demander une intervention | Idem | Le fournisseur doit être **actif ET vérifié** ; la date ne peut pas être passée |
| Modifier | Auteur | Seulement si la demande est **ouverte** |
| Changer le statut | Auteur, fournisseur visé, admin | Transitions définies dans `allowedStatuts()` (`:535`) |
| Répondre | Citoyen (bénévole), fournisseur vérifié | Pas sur sa propre demande ; une seule réponse (clé UNIQUE + `try/catch` 1062) |
| Accepter / refuser une réponse | **Auteur de la demande** | Accepter passe la demande à `prise_en_charge` (transaction) ; refusé si la demande est fermée (`:761`) |
| Supprimer | Auteur ou admin | Les réponses partent avec la demande (`ON DELETE CASCADE`) |

### 6.2 Comptes fournisseurs

| État | `statut_compte` | `compte_verifie` | Conséquence |
|---|---|---|---|
| En attente | actif | 0 | Se connecte ; absent de l'annuaire ; ne répond pas |
| Vérifié | actif | 1 | Annuaire, reçoit et traite les demandes |
| Suspendu | suspendu | — | Ne peut plus se connecter ; données conservées |

Le **rôle, le statut et la vérification sont écrits par le serveur**, jamais lus dans le formulaire. Le changement de mot de passe exige le mot de passe actuel (`changePassword`, `:290`).

### 6.3 Priorité santé (personnes prioritaires)

| Statut | Déclarant | Administrateur |
|---|---|---|
| `en_attente` | modifier, supprimer | vérifier, ajuster la priorité |
| `verifiee` | modifier (la déclaration **repasse en attente**, `:279`), supprimer | suivre |
| `en_cours` / `resolue` | supprimer seulement | changer le statut, supprimer |

**Confidentialité** :
- rien n'est affiché publiquement (seulement des compteurs) ;
- chacun ne voit que ses déclarations ;
- dans la liste admin, nom et téléphone sont **masqués** (`masquerNom`, `:366`) ;
- les notifications ne contiennent aucune donnée de santé ;
- plus rien n'est stocké dans le `localStorage` (l'ancienne démo JavaScript a été remplacée).

### 6.4 Installations solaires

- **Tout citoyen** peut déclarer des installations (il devient alors « propriétaire solaire ») et ne gère **que les siennes** (`AND id_utilisateur = :me`, `InstallationSolaireController.php:212`).
- Les valeurs sont contrôlées **après l'arrondi** à 2 décimales (`:348`), c'est-à-dire telles que MySQL les enregistrera.
- Une installation indisponible ne peut plus être proposée dans une réponse.
- **Suppression sûre** (`delete`, `:257`) : refusée si l'installation est proposée à une demande encore en cours, car `ON DELETE SET NULL` viderait le lien. On propose alors de la rendre indisponible.

### 6.5 Bénévoles et propriétaires solaires

- Ce ne sont **pas des comptes à part** : aucun rôle `benevole` ni `proprietaire` (la colonne `utilisateur.role` les refuse).
- Un **bénévole** est un citoyen qui répond à une demande : `DemandeAssistanceController::HELPER_ROLES = ['citoyen', 'fournisseur']`.
- Un **propriétaire solaire** est un citoyen qui a au moins une installation : `InstallationSolaireController::OWNER_ROLE = 'citoyen'` ;
  le Relais ne lui propose « recharge sur mon installation » que si `getInstallations()` en trouve une disponible.
- Le mot de passe se change dans « Mon espace », comme pour tous les citoyens.

---

## 7. La sécurité (tableau à présenter)

| Risque | Protection | Où | Comment le montrer |
|---|---|---|---|
| Injection SQL | Requêtes préparées ; vraies préparations (`EMULATE_PREPARES = false`) ; les noms de tables/colonnes ne viennent jamais d'une saisie | tous les contrôleurs | Recherche `' OR '1'='1` dans un filtre → aucun effet |
| XSS | `e()` = `htmlspecialchars()` sur chaque sortie ; CSP sans script en ligne | vues, `helpers.php:13` | Saisir `<script>alert(1)</script>` dans une description → affiché comme du texte |
| CSRF | Jeton par session dans chaque formulaire POST, vérifié pour **tout** POST avec `hash_equals()` | `index.php:104`, `helpers.php:73` | F12 → modifier `csrf_token` → « Jeton de sécurité invalide » |
| Accès non autorisé | `requireRole()` au début de **chaque** route sensible ; rôle relu en base | `AuthController.php:98` | En citoyen : `index.php?action=admin-prioritaires` → **403** |
| Accès aux données des autres (IDOR) | `isOwner()` + `AND id_utilisateur = :me` ; même message « introuvable » | contrôleurs du module | En `benevole@wasla.tn` : `sante-modifier&id=<déclaration du citoyen>` → « introuvable » |
| Entrées malformées | `$m4Id` (chiffres uniquement), `$m4Post` (pas de liste) | `routes/module4.php:60-75` | `id[]=1` → « introuvable », jamais l'enregistrement n° 1 |
| Élévation de privilèges | Rôle forcé par le serveur (jamais lu dans le formulaire) | `FournisseurController.php` (`register`) | Injecter `role=admin` dans le formulaire → compte créé en `fournisseur` |
| Mots de passe | `password_hash()` / `password_verify()` | `FournisseurController.php:242` | phpMyAdmin → colonne `mot_de_passe` en `$2y$…` |
| Redirection ouverte | Destinations de retour en liste blanche | `routes/module4.php:110` (`$m4Back`) | — |
| Données de santé | Masquage, accès admin seul, consentement obligatoire (`CHECK`) | `PersonnePrioritaireController.php` | Liste admin : « Fatma B. », « 22 ··· 457 » |
| Suppression dangereuse | Transaction + `FOR UPDATE` + contrôle des données liées | `InstallationSolaireController.php:257`, `FournisseurController.php:190` | Supprimer l'installation n° 1 → refusé |

---

## 8. Scénario de démonstration (environ 10 minutes)

Comptes : `citoyen@wasla.tn` / `Citoyen@2026`, `benevole@wasla.tn` · `fournisseur@wasla.tn` · `solaire@wasla.tn` / `Demo@2026`, `admin@wasla.tn` / `Admin@2026`.
(`benevole@` et `solaire@` sont des **citoyens** : l'un répond aux demandes, l'autre a une installation solaire.)

1. **Citoyen** :
   - publier une demande sur le Relais (montrer un message d'erreur, puis un succès) ;
   - envoyer une demande d'intervention au fournisseur.
2. **Bénévole** (`benevole@wasla.tn`, un citoyen) : répondre à la demande. Tenter de modifier la demande du citoyen → « introuvable ».
3. **Citoyen** : accepter la réponse → la demande passe « prise en charge ».
4. **Fournisseur** : « Demandes reçues » → accepter l'intervention, puis la marquer résolue.
5. **Propriétaire solaire** (`solaire@wasla.tn`, un citoyen) :
   - « Mes installations » : ajouter une installation (`6,5` kWc), la rendre indisponible ;
   - montrer qu'elle n'est plus proposée dans le Relais.
6. **Citoyen** : « Priorité santé » → déclarer un proche (montrer le champ « lien » qui apparaît).
7. **Admin** :
   - Personnes prioritaires (noms masqués) → vérifier la déclaration et ajuster la priorité ;
   - Comptes fournisseurs → vérifier ou suspendre ;
   - Installations solaires → fiche d'une installation et réponses qui la proposent.
8. **Sécurité en direct** : 403 en citoyen sur le Back Office ; jeton CSRF modifié ; `<script>` affiché comme du texte.
9. **phpMyAdmin** : montrer les lignes créées, `$2y$` dans `mot_de_passe`, et l'effet de `ON DELETE CASCADE`.

---

## 9. Questions probables et réponses

**Pourquoi le SQL est-il dans les contrôleurs et pas dans les modèles ?**
C'est la convention de l'équipe (README) : le modèle représente une ligne, le contrôleur décide. Les requêtes et les droits sont au même endroit, ce qui évite d'oublier un contrôle d'accès.

**Que se passe-t-il si on désactive le JavaScript ?**
Le formulaire part sans contrôle dans le navigateur, mais `validate()` revérifie tout en PHP avec les mêmes règles. Le JavaScript sert au confort ; seul le PHP protège la base.

**Comment empêchez-vous un utilisateur de modifier la demande d'un autre en changeant l'id dans l'URL ?**
La route relit la ligne en base, appelle `isOwner()`, et répond « introuvable ». Pour les installations, la requête elle-même contient `AND id_utilisateur = :me` : même si le contrôle était oublié, rien ne serait modifié.

**Pourquoi répondre « introuvable » et pas « accès refusé » ?**
Pour ne pas révéler que la donnée existe : un attaquant ne doit pas pouvoir deviner quels identifiants sont utilisés.

**Pourquoi une transaction pour accepter une réponse ?**
Deux `UPDATE` (la réponse, puis la demande) doivent réussir ensemble. En cas d'erreur, `rollBack()` annule le premier : la base ne reste jamais dans un état incohérent.

**À quoi sert `FOR UPDATE` ?**
Il verrouille la ligne entre la vérification (« personne ne l'utilise ») et le `DELETE`, pour qu'une autre requête ne puisse pas intervenir entre les deux.

**La base vérifie déjà l'unicité des réponses. Pourquoi la vérifier aussi en PHP ?**
Pour afficher un message clair dans le cas normal. La clé UNIQUE reste la garantie finale quand deux envois arrivent en même temps ; l'erreur 1062 est alors attrapée par le `try/catch`.

**Pourquoi un fournisseur n'est-il pas une table ?**
C'est un utilisateur avec un rôle : il se connecte comme les autres, avec le même e-mail et le même mot de passe. Ses informations propres sont des colonnes facultatives de `utilisateur`. Le contrôleur vérifie le rôle, car la base ne le peut pas.

**Comment protégez-vous les données de santé ?**
- consentement obligatoire (case cochée + `CHECK` en base) ;
- aucun affichage public ;
- accès limité au déclarant et à l'admin ;
- masquage dans les listes ;
- notifications sans aucune donnée médicale ;
- possibilité de supprimer à tout moment ;
- plus de stockage dans le navigateur.

**Pourquoi `password_hash()` plutôt que `md5()` ?**
`md5()` est très rapide et n'a pas de sel. `password_hash()` utilise bcrypt, lent volontairement, avec un sel aléatoire par compte. Voir aussi `docs/SECURITE.md`, question 3.

**Que se passe-t-il si on supprime un utilisateur ?**
`ON DELETE CASCADE` supprimerait ses demandes, réponses, installations… C'est pourquoi la suppression d'un compte est refusée tant qu'il a des données liées (`donneesLiees()`) : on le suspend à la place.

**Pourquoi ne pas faire confiance à la liste déroulante du gouvernorat ?**
Le HTML se modifie avec F12. Le contrôleur vérifie que l'id existe dans la table `zone` (`ZoneController::exists()`).

---

## 10. Limites connues (à dire honnêtement si on vous le demande)

- `display_errors` est activé dans le `php.ini` de XAMPP (environnement de développement). Pour la démo, le passer à `Off` avec `log_errors=On`.
- Quand le jeton CSRF est refusé, `index.php` (fichier commun) perd les paramètres de l'URL. À corriger par une pull request vers `main`.
- Pas de limite d'essais sur le changement de mot de passe d'un fournisseur (il faut déjà être connecté).
- Les notifications comptent comme « données liées » : un compte qui a reçu une notification ne peut plus être supprimé, seulement suspendu.

---

## 11. Liste de contrôle avant la soutenance

- [ ] Fusionner sa branche dans `main` (pull request relue), puis `git pull` sur la machine de démo.
- [ ] Supprimer la base `wasla`, la recréer, réimporter `database/wasla.sql`.
- [ ] `display_errors=Off` dans `php.ini`, puis redémarrer Apache.
- [ ] Se connecter une fois avec chaque compte de démonstration.
- [ ] Ouvrir à l'avance : phpMyAdmin, l'onglet F12 (Application → Cookies), les fichiers à montrer (section 5).
- [ ] Répéter le scénario de la section 8 en chronométrant.
