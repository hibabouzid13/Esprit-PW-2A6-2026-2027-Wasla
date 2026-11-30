<?php
/**
 * routes/module4.php — Module 4 : Assistance d'urgence, solaire & fournisseurs (Bechir)
 *
 * Seul Bechir modifie ce fichier (dans la branche module4-assistance).
 *
 * Comptes fournisseurs (document « Gestion des utilisateurs », partie 5)
 *   inscription-fournisseur         visiteur        Create : compte actif, non vérifié
 *   profil-fournisseur              fournisseur     Read et Update de son profil
 *   mot-de-passe-fournisseur        fournisseur     POST : Update du mot de passe (l'actuel est exigé)
 *   supprimer-compte-fournisseur    fournisseur     POST : Delete, ou désactivation s'il a des données
 *   admin-fournisseurs              admin           liste, recherche, filtres spécialité / statut / vérification
 *   admin-fournisseur-voir          admin           fiche et données liées
 *   admin-fournisseur-form          admin           Create et Update (sans mot de passe en modification)
 *   admin-fournisseur-verifier      admin, POST     vérifier / retirer la vérification
 *   admin-fournisseur-statut        admin, POST     suspendre / réactiver
 *   admin-fournisseur-supprimer     admin, POST     Delete si aucune donnée
 *
 * Demandes d'assistance et réponses
 *   relais, fournisseurs            pages publiques ; les POST exigent un rôle du Front Office
 *   demande-modifier, demande-statut, demande-supprimer, reponse-statut, reponse-supprimer
 *   admin-demandes, admin-demande   Back Office (admin)
 *
 * Comptes bénévoles et propriétaires solaires (table utilisateur, role benevole | proprietaire) — admin
 *   mot-de-passe-solidaire          bénévole / propriétaire connecté : changer SON mot de passe (l'actuel est exigé)
 *   admin-solidaires                liste, filtres rôle / statut, recherche ; formulaire « attribuer un rôle »
 *   admin-solidaire-voir            fiche et données liées
 *   admin-solidaire-form            Create et Update (sans mot de passe en modification)
 *   admin-solidaire-attribuer       POST : donner le rôle à un compte citoyen existant
 *   admin-solidaire-retirer         POST : le compte redevient citoyen (refusé s'il a des installations)
 *   admin-solidaire-statut          POST : suspendre / réactiver
 *   admin-solidaire-supprimer       POST : Delete si aucune donnée
 *
 * Installations solaires (table installation_solaire)
 *   installations                   propriétaire : liste + ajout (POST)
 *   installation-modifier           propriétaire : ses installations uniquement
 *   installation-disponibilite      propriétaire ou admin, POST
 *   installation-supprimer          propriétaire ou admin, POST, refusée si une demande en cours en dépend
 *   admin-installations             admin : liste filtrée
 *   admin-installation              admin : fiche + réponses qui la proposent
 *
 * Priorité santé (personnes prioritaires, table personne_prioritaire)
 *   sante                           public ; connecté : déclarer (POST) et suivre ses déclarations
 *   sante-modifier                  déclarant, tant que la déclaration est en attente ou vérifiée
 *   sante-supprimer                 déclarant, POST, à tout moment
 *   admin-prioritaires              admin : liste filtrée (nom et téléphone masqués)
 *   admin-prioritaire               admin : fiche complète
 *   admin-prioritaire-statut        admin, POST : vérifier, suivre, ajuster la priorité
 *   admin-prioritaire-supprimer     admin, POST
 *
 * Lecture des entrées : un id ne contient que des chiffres ; une valeur reçue sous forme de liste
 * est remplacée par "" (aucun avertissement PHP, aucune valeur « Array » enregistrée).
 */

declare(strict_types=1);

/** Rôles du Front Office autorisés à agir sur les demandes, plus l'admin (modération). */
const M4_DEMANDE_ROLES = ['citoyen', 'benevole', 'fournisseur', 'proprietaire', 'entreprise', 'admin'];

/** $_POST nettoyé : chaque valeur qui n'est pas un texte devient "". */
$m4Post = function (): array {
    $clean = [];
    foreach ($_POST as $key => $value) {
        $clean[(string) $key] = is_string($value) ? $value : '';
    }
    return $clean;
};

/** Texte reçu (GET ou POST), "" si absent ou si c'est une liste. */
$m4Txt = function (array $source, string $key): string {
    $value = $source[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};

/** Identifiant reçu : null si absent, 0 s'il n'est pas composé uniquement de chiffres (→ « introuvable »). */
$m4Id = function (array $source, string $key): ?int {
    if (!array_key_exists($key, $source)) {
        return null;
    }
    $value = $source[$key];
    return is_string($value) && ctype_digit($value) && strlen($value) <= 10 ? (int) $value : 0;
};

/** Valeurs d'un formulaire renvoyées à la vue après une erreur (textes uniquement). */
$m4Old = function (array $keys) use ($m4Txt): array {
    $old = [];
    foreach ($keys as $key) {
        $old[$key] = $m4Txt($_POST, $key);
    }
    return $old;
};

/** Filtres GET d'une liste. */
$m4Filters = function (array $keys) use ($m4Txt): array {
    $filters = [];
    foreach ($keys as $key) {
        $filters[$key] = $m4Txt($_GET, $key);
    }
    return $filters;
};

/** Refuse toute méthode autre que POST pour les actions qui modifient la base. */
$m4RequirePost = function (string $fallback): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . url($fallback));
        exit;
    }
};

/** Retour après une action POST (liste blanche : pas de redirection ouverte). */
$m4Back = function (string $default) use ($m4Txt, $m4Id): void {
    $allowed = ['relais', 'fournisseurs', 'admin-demandes', 'admin-demande', 'admin-fournisseurs', 'admin-fournisseur-voir'];
    $retour = $m4Txt($_POST, 'retour');
    if (!in_array($retour, $allowed, true)) {
        $retour = $default;
    }
    $params = [];
    $id = (int) $m4Id($_POST, 'id');
    if (in_array($retour, ['admin-demande', 'admin-fournisseur-voir'], true)) {
        if ($id > 0) {
            $params['id'] = $id;
        } else {
            $retour = $retour === 'admin-demande' ? 'admin-demandes' : 'admin-fournisseurs';
        }
    }
    $tab = $m4Txt($_POST, 'tab');
    if ($retour === 'relais' && in_array($tab, ['demande', 'offre', 'mine'], true)) {
        $params['tab'] = $tab;
    }
    header('Location: ' . url($retour, $params));
    exit;
};

/** Formulaire de réponse envoyé depuis le Relais ou la page Fournisseurs. @return array{0: array, 1: int, 2: array} */
$m4HandleReponse = function (DemandeAssistanceController $ctrl, string $retour) use ($m4Old, $m4Id, $m4Post): array {
    AuthController::requireRole(DemandeAssistanceController::FRONT_ROLES);
    $user = AuthController::currentUser();
    $idDemande = (int) $m4Id($_POST, 'id_demande');
    $demande = $ctrl->findById($idDemande);
    if ($demande === null) {
        AuthController::flash('error', 'Demande introuvable.');
        header('Location: ' . url($retour));
        exit;
    }
    $errors = $ctrl->addReponse($demande, $m4Post(), $user);
    if (isset($errors['form'])) {
        // Refus global (propre demande, rôle, déjà répondu…) : le formulaire n'est pas affiché, on passe par un message flash
        AuthController::flash('error', $errors['form']);
        header('Location: ' . url($retour));
        exit;
    }
    if ($errors === []) {
        AuthController::flash('success', 'Votre réponse a été envoyée.');
        header('Location: ' . url($retour, [], $retour === 'relais' ? 'demande-' . $idDemande : 'demandes-recues'));
        exit;
    }
    return [$errors, $idDemande, $m4Old(['message', 'id_installation'])];
};

/** Page « Mon profil » du fournisseur, avec les erreurs éventuelles de chacun des trois formulaires. */
$m4Profil = function (array $errors = [], ?array $old = null, array $pwdErrors = [], array $delErrors = []): void {
    $user = AuthController::currentUser();
    $old ??= [
        'prenom'           => $user->getPrenom(),
        'nom'              => $user->getNom(),
        'email'            => $user->getEmail(),
        'telephone'        => (string) $user->getTelephone(),
        'id_zone'          => (string) ($user->getIdZone() ?? ''),
        'adresse'          => (string) $user->getAdresse(),
        'nom_organisation' => (string) $user->getNomOrganisation(),
        'specialite'       => (string) $user->getSpecialite(),
        'description'      => (string) $user->getDescription(),
    ];
    $gouvernorats = (new ZoneController())->getGouvernorats();
    require __DIR__ . '/../views/frontoffice/pages/fournisseurs/profil.php';
};

/** Champs du formulaire de compte fournisseur. */
const M4_FOURNISSEUR_FIELDS = ['prenom', 'nom', 'email', 'telephone', 'id_zone', 'adresse', 'nom_organisation', 'specialite', 'description'];

/** Champs du formulaire de compte bénévole / propriétaire (le mot de passe n'est jamais réaffiché). */
const M4_SOLIDAIRE_FIELDS = ['role', 'prenom', 'nom', 'email', 'telephone', 'id_zone', 'adresse'];

/**
 * Page « Bénévoles et propriétaires » (liste), avec les erreurs éventuelles du formulaire « attribuer un rôle ».
 * Utilisée par la route de la liste ET par la route d'attribution quand elle échoue.
 */
$m4Solidaires = function (array $attrErrors = [], array $attrOld = ['email_citoyen' => '', 'role_attribue' => '']) use ($m4Filters): void {
    $ctrl = new CompteSolidaireController();
    $filters = $m4Filters(['role', 'statut', 'q']);
    $comptes = $ctrl->search($filters);
    $countByRole = $ctrl->countByRole();
    require __DIR__ . '/../views/backoffice/pages/solidaires/liste.php';
};

/** Champs du formulaire d'installation solaire (disponible est une case à cocher : '1' ou absente). */
const M4_INSTALLATION_FIELDS = ['id_zone', 'adresse', 'puissance_kwc', 'capacite_batterie_kwh', 'places_recharge', 'disponible'];

/**
 * Retour après une action POST sur une installation : page du propriétaire ou du Back Office.
 * Liste blanche des destinations (jamais une adresse reçue telle quelle : pas de redirection ouverte).
 */
$m4InstBack = function (int $id) use ($m4Txt): void {
    $retour = $m4Txt($_POST, 'retour');
    if ($retour === 'admin-installation' && $id > 0) {
        header('Location: ' . url('admin-installation', ['id' => $id]));
    } elseif ($retour === 'admin-installations') {
        header('Location: ' . url('admin-installations'));
    } else {
        header('Location: ' . url('installations'));
    }
    exit;
};

/** Champs du formulaire « Priorité santé » (colonnes de personne_prioritaire saisies par l'utilisateur). */
const M4_PRIORITAIRE_FIELDS = ['pour_qui', 'prenom', 'nom', 'annee_naissance', 'lien', 'telephone', 'id_zone', 'quartier', 'adresse',
                               'besoin', 'ressource', 'autonomie_heures', 'priorite', 'description',
                               'contact_urgence_nom', 'contact_urgence_tel'];

return [

    // ==================================================================
    // COMPTES FOURNISSEURS — FRONT OFFICE
    // ==================================================================

    'inscription-fournisseur' => function () use ($m4Old, $m4Post): void {
        if (($user = AuthController::currentUser()) !== null) {
            header('Location: ' . url(AuthController::homeFor($user)));
            exit;
        }
        $errors = [];
        $old = array_fill_keys(array_merge(M4_FOURNISSEUR_FIELDS, ['terms']), '');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = (new FournisseurController())->register($m4Post());
            if ($errors === []) {
                AuthController::flash('success', "Votre compte fournisseur est créé. Connectez-vous : il apparaîtra dans l'annuaire après vérification par l'administrateur.");
                header('Location: ' . url('connexion'));
                exit;
            }
            $old = $m4Old(array_keys($old));
        }
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/frontoffice/pages/fournisseurs/inscription.php';
    },

    'profil-fournisseur' => function () use ($m4Old, $m4Post, $m4Profil): void {
        AuthController::requireRole(['fournisseur']);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = (new FournisseurController())->updateProfil(AuthController::currentUser(), $m4Post());
            if ($errors === []) {
                AuthController::flash('success', 'Votre profil a été mis à jour.');
                header('Location: ' . url('profil-fournisseur'));
                exit;
            }
            $m4Profil($errors, $m4Old(M4_FOURNISSEUR_FIELDS));
            return;
        }
        $m4Profil();
    },

    'mot-de-passe-fournisseur' => function () use ($m4RequirePost, $m4Post, $m4Profil): void {
        AuthController::requireRole(['fournisseur']);
        $m4RequirePost('profil-fournisseur');
        $errors = (new FournisseurController())->changePassword(AuthController::currentUser(), $m4Post());
        if ($errors === []) {
            AuthController::flash('success', 'Votre mot de passe a été changé.');
            header('Location: ' . url('profil-fournisseur'));
            exit;
        }
        $m4Profil([], null, $errors);
    },

    'supprimer-compte-fournisseur' => function () use ($m4RequirePost, $m4Post, $m4Profil): void {
        AuthController::requireRole(['fournisseur']);
        $m4RequirePost('profil-fournisseur');
        $outcome = (new FournisseurController())->deleteOwn(AuthController::currentUser(), $m4Post());
        if ($outcome['result'] === null) {
            $m4Profil([], null, [], $outcome['errors']);
            return;
        }
        (new AuthController())->logout();
        session_start();
        AuthController::flash('success', $outcome['result'] === 'supprime'
            ? 'Votre compte a été supprimé.'
            : 'Votre compte a des demandes enregistrées : il a été désactivé et vos données sont conservées.');
        header('Location: ' . url('connexion'));
        exit;
    },

    // ==================================================================
    // COMPTES FOURNISSEURS — BACK OFFICE (super admin)
    // ==================================================================

    'admin-fournisseurs' => function () use ($m4Filters): void {
        AuthController::requireRole(['admin']);
        $filters = $m4Filters(['q', 'specialite', 'statut', 'verifie']);
        $fournisseurs = (new FournisseurController())->search($filters);
        require __DIR__ . '/../views/backoffice/pages/fournisseurs/liste.php';
    },

    'admin-fournisseur-voir' => function () use ($m4Id): void {
        AuthController::requireRole(['admin']);
        $ctrl = new FournisseurController();
        $fournisseur = $ctrl->find((int) $m4Id($_GET, 'id'));
        if ($fournisseur === null) {
            AuthController::flash('error', 'Fournisseur introuvable.');
            header('Location: ' . url('admin-fournisseurs'));
            exit;
        }
        $donnees = $ctrl->donneesLiees($fournisseur->getIdUtilisateur());
        $demandesRecues = (new DemandeAssistanceController())->getRecuesParFournisseur($fournisseur->getIdUtilisateur());
        require __DIR__ . '/../views/backoffice/pages/fournisseurs/voir.php';
    },

    'admin-fournisseur-form' => function () use ($m4Id, $m4Old, $m4Post): void {
        AuthController::requireRole(['admin']);
        $ctrl = new FournisseurController();
        $id = $m4Id($_GET, 'id');
        $fournisseur = null;
        if ($id !== null && ($fournisseur = $ctrl->find($id)) === null) {
            // Un id fourni mais introuvable donne « introuvable », jamais un ajout
            AuthController::flash('error', 'Fournisseur introuvable.');
            header('Location: ' . url('admin-fournisseurs'));
            exit;
        }
        $errors = [];
        $old = $fournisseur === null
            ? array_fill_keys(M4_FOURNISSEUR_FIELDS, '')
            : [
                'prenom'           => $fournisseur->getPrenom(),
                'nom'              => $fournisseur->getNom(),
                'email'            => $fournisseur->getEmail(),
                'telephone'        => (string) $fournisseur->getTelephone(),
                'id_zone'          => (string) ($fournisseur->getIdZone() ?? ''),
                'adresse'          => (string) $fournisseur->getAdresse(),
                'nom_organisation' => (string) $fournisseur->getNomOrganisation(),
                'specialite'       => (string) $fournisseur->getSpecialite(),
                'description'      => (string) $fournisseur->getDescription(),
            ];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $fournisseur === null ? $ctrl->adminCreate($m4Post()) : $ctrl->adminUpdate($fournisseur, $m4Post());
            if ($errors === []) {
                AuthController::flash('success', $fournisseur === null
                    ? 'Fournisseur créé. Il reste non vérifié tant que vous n\'avez pas cliqué « Vérifier ».'
                    : 'Fournisseur modifié.');
                header('Location: ' . ($fournisseur === null ? url('admin-fournisseurs') : url('admin-fournisseur-voir', ['id' => $fournisseur->getIdUtilisateur()])));
                exit;
            }
            $old = $m4Old(M4_FOURNISSEUR_FIELDS);
        }
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/backoffice/pages/fournisseurs/form.php';
    },

    'admin-fournisseur-verifier' => function () use ($m4RequirePost, $m4Id, $m4Txt, $m4Back): void {
        AuthController::requireRole(['admin']);
        $m4RequirePost('admin-fournisseurs');
        $verifie = $m4Txt($_POST, 'verifie') === '1';
        if ((new FournisseurController())->setVerifie((int) $m4Id($_POST, 'id'), $verifie)) {
            AuthController::flash('success', $verifie
                ? 'Fournisseur vérifié : il apparaît dans l\'annuaire et peut répondre aux demandes.'
                : 'Vérification retirée : le fournisseur n\'apparaît plus dans l\'annuaire.');
        } else {
            AuthController::flash('error', 'Fournisseur introuvable.');
        }
        $m4Back('admin-fournisseurs');
    },

    'admin-fournisseur-statut' => function () use ($m4RequirePost, $m4Id, $m4Txt, $m4Back): void {
        AuthController::requireRole(['admin']);
        $m4RequirePost('admin-fournisseurs');
        $statut = $m4Txt($_POST, 'statut');
        if ((new FournisseurController())->setStatut((int) $m4Id($_POST, 'id'), $statut)) {
            AuthController::flash('success', $statut === 'actif' ? 'Compte réactivé.' : 'Compte suspendu : il ne peut plus se connecter.');
        } else {
            AuthController::flash('error', 'Fournisseur introuvable ou statut invalide.');
        }
        $m4Back('admin-fournisseurs');
    },

    'admin-fournisseur-supprimer' => function () use ($m4RequirePost, $m4Id, $m4Back): void {
        AuthController::requireRole(['admin']);
        $m4RequirePost('admin-fournisseurs');
        $error = (new FournisseurController())->delete((int) $m4Id($_POST, 'id'));
        if ($error !== null) {
            AuthController::flash('error', $error);
            $m4Back('admin-fournisseurs');
        }
        AuthController::flash('success', 'Fournisseur supprimé.');
        header('Location: ' . url('admin-fournisseurs'));
        exit;
    },

    // ==================================================================
    // DEMANDES D'ASSISTANCE — FRONT OFFICE
    // ==================================================================

    'relais' => function () use ($m4Old, $m4Post, $m4Filters, $m4HandleReponse, $m4Txt): void {
        $ctrl = new DemandeAssistanceController();
        $errors = [];
        $old = ['sens' => 'demande', 'categorie' => '', 'titre' => '', 'description' => '', 'id_zone' => '',
                'quartier' => '', 'urgence' => '', 'creneau' => '', 'regles' => ''];
        $openModal = null;
        $replyErrors = [];
        $replyTo = 0;
        $replyOld = ['message' => '', 'id_installation' => ''];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($m4Txt($_POST, 'form') === 'reponse') {
                [$replyErrors, $replyTo, $replyOld] = $m4HandleReponse($ctrl, 'relais');
            } else {
                AuthController::requireRole(DemandeAssistanceController::FRONT_ROLES);
                $errors = $ctrl->createRelais($m4Post(), AuthController::currentUser());
                if ($errors === []) {
                    AuthController::flash('success', 'Votre publication est en ligne.');
                    header('Location: ' . url('relais', ['tab' => 'mine']));
                    exit;
                }
                $old = $m4Old(array_keys($old));
                $openModal = 'post-modal';
            }
        }

        $user = AuthController::currentUser();
        $filters = $m4Filters(['tab', 'categorie', 'id_zone', 'q', 'resolues', 'tri']);
        if ($filters['tab'] === 'mine' && $user === null) {
            $filters['tab'] = 'all';
        }
        if (!ctype_digit($filters['id_zone'])) {
            $filters['id_zone'] = '';
        }
        $demandes = $ctrl->getRelais($filters, $user?->getIdUtilisateur());
        $reponses = $ctrl->getReponsesFor(array_map(fn ($d) => $d->getIdDemande(), $demandes));
        $counts = $ctrl->countRelais($user?->getIdUtilisateur());
        $repondues = $user ? $ctrl->getDemandesRepondues($user->getIdUtilisateur()) : [];
        $installations = $user && $user->getRole() === 'proprietaire' ? $ctrl->getInstallations($user->getIdUtilisateur()) : [];
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/frontoffice/pages/assistance/relais.php';
    },

    'fournisseurs' => function () use ($m4Old, $m4Post, $m4Filters, $m4HandleReponse, $m4Txt, $m4Id): void {
        $ctrl = new DemandeAssistanceController();
        $comptes = new FournisseurController();
        $errors = [];
        $pro = $m4Id($_GET, 'pro');
        $old = ['id_fournisseur' => $pro ? (string) $pro : '', 'categorie' => '', 'titre' => '', 'urgence' => '',
                'description' => '', 'id_zone' => '', 'quartier' => '', 'date_souhaitee' => '', 'creneau' => '',
                'telephone' => '', 'consentement' => ''];
        $openModal = $pro ? 'request-modal' : null;
        $replyErrors = [];
        $replyTo = 0;
        $replyOld = ['message' => '', 'id_installation' => ''];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($m4Txt($_POST, 'form') === 'reponse') {
                [$replyErrors, $replyTo, $replyOld] = $m4HandleReponse($ctrl, 'fournisseurs');
            } else {
                AuthController::requireRole(DemandeAssistanceController::FRONT_ROLES);
                $errors = $ctrl->createDemandeFournisseur($m4Post(), AuthController::currentUser());
                if ($errors === []) {
                    AuthController::flash('success', "Votre demande d'intervention a été envoyée au professionnel.");
                    header('Location: ' . url('fournisseurs', [], 'mes-demandes'));
                    exit;
                }
                $old = $m4Old(array_keys($old));
                $openModal = 'request-modal';
            }
        }

        $user = AuthController::currentUser();
        if ($user !== null && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            $old['telephone'] = (string) $user->getTelephone();
            $old['id_zone'] = (string) ($user->getIdZone() ?? '');
        }
        $filters = $m4Filters(['specialite', 'id_zone', 'q', 'tri']);
        $fournisseurs = $comptes->getPublics($filters);
        $tousFournisseurs = $comptes->getPublics();
        $parSpecialite = $comptes->countPublicsParSpecialite();
        $mesDemandes = $user ? $ctrl->getEnvoyeesAuxFournisseurs($user->getIdUtilisateur()) : [];
        $recues = $user && $user->getRole() === 'fournisseur' ? $ctrl->getRecuesParFournisseur($user->getIdUtilisateur()) : [];
        $reponses = $ctrl->getReponsesFor(array_map(fn ($d) => $d->getIdDemande(), array_merge($mesDemandes, $recues)));
        $repondues = $user ? $ctrl->getDemandesRepondues($user->getIdUtilisateur()) : [];
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/frontoffice/pages/assistance/fournisseurs.php';
    },

    'demande-modifier' => function () use ($m4Old, $m4Post, $m4Id): void {
        AuthController::requireRole(DemandeAssistanceController::FRONT_ROLES);
        $user = AuthController::currentUser();
        $ctrl = new DemandeAssistanceController();
        $demande = $ctrl->findById((int) $m4Id($_GET, 'id'));
        if ($demande === null || !$ctrl->isOwner($demande, $user)) {
            AuthController::flash('error', 'Demande introuvable.');
            header('Location: ' . url('relais'));
            exit;
        }
        $retour = $demande->getIdFournisseur() === null ? 'relais' : 'fournisseurs';
        if (!$ctrl->canEdit($demande, $user)) {
            AuthController::flash('info', 'Seules les demandes encore ouvertes peuvent être modifiées.');
            header('Location: ' . url($retour));
            exit;
        }

        $errors = [];
        $old = [
            'sens'           => $demande->getSens(),
            'categorie'      => $demande->getCategorie(),
            'titre'          => $demande->getTitre(),
            'description'    => $demande->getDescription(),
            'id_zone'        => (string) $demande->getIdZone(),
            'quartier'       => (string) $demande->getQuartier(),
            'urgence'        => $demande->getUrgence(),
            'creneau'        => (string) $demande->getCreneau(),
            'date_souhaitee' => (string) $demande->getDateSouhaitee(),
            'telephone'      => (string) $demande->getTelephone(),
        ];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $ctrl->update($demande, $m4Post(), $user);
            if ($errors === []) {
                AuthController::flash('success', 'Votre demande a été modifiée.');
                header('Location: ' . ($retour === 'relais' ? url('relais', ['tab' => 'mine']) : url('fournisseurs', [], 'mes-demandes')));
                exit;
            }
            $old = $m4Old(array_keys($old));
        }
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/frontoffice/pages/assistance/demande-form.php';
    },

    'demande-statut' => function () use ($m4Back, $m4RequirePost, $m4Id, $m4Txt): void {
        AuthController::requireRole(M4_DEMANDE_ROLES);
        $m4RequirePost('relais');
        $ctrl = new DemandeAssistanceController();
        $demande = $ctrl->findById((int) $m4Id($_POST, 'id'));
        $statut = $m4Txt($_POST, 'statut');
        if ($demande === null) {
            AuthController::flash('error', 'Demande introuvable.');
        } elseif (($error = $ctrl->changeStatut($demande, $statut, AuthController::currentUser())) !== null) {
            AuthController::flash('error', $error);
        } else {
            AuthController::flash('success', 'Statut mis à jour : ' . DemandeAssistanceModel::STATUTS[$statut] . '.');
        }
        $m4Back('relais');
    },

    'demande-supprimer' => function () use ($m4Back, $m4RequirePost, $m4Id, $m4Txt): void {
        AuthController::requireRole(M4_DEMANDE_ROLES);
        $m4RequirePost('relais');
        $ctrl = new DemandeAssistanceController();
        $demande = $ctrl->findById((int) $m4Id($_POST, 'id'));
        if ($demande !== null && $ctrl->delete($demande, AuthController::currentUser())) {
            AuthController::flash('success', 'La demande a été supprimée.');
            if ($m4Txt($_POST, 'retour') === 'admin-demande') {
                $_POST['retour'] = 'admin-demandes';
            }
        } else {
            AuthController::flash('error', 'Demande introuvable ou suppression non autorisée.');
        }
        $m4Back('relais');
    },

    'reponse-statut' => function () use ($m4Back, $m4RequirePost, $m4Id, $m4Txt): void {
        AuthController::requireRole(DemandeAssistanceController::FRONT_ROLES);
        $m4RequirePost('relais');
        $ctrl = new DemandeAssistanceController();
        $reponse = $ctrl->findReponse((int) $m4Id($_POST, 'id_reponse'));
        $statut = $m4Txt($_POST, 'statut');
        if ($reponse === null) {
            AuthController::flash('error', 'Réponse introuvable.');
        } elseif (($error = $ctrl->changeReponseStatut($reponse, $statut, AuthController::currentUser())) !== null) {
            AuthController::flash('error', $error);
        } else {
            AuthController::flash('success', $statut === 'acceptee' ? 'Réponse acceptée : la demande est prise en charge.' : 'Réponse refusée.');
        }
        $m4Back('relais');
    },

    'reponse-supprimer' => function () use ($m4Back, $m4RequirePost, $m4Id): void {
        AuthController::requireRole(M4_DEMANDE_ROLES);
        $m4RequirePost('relais');
        $ctrl = new DemandeAssistanceController();
        $reponse = $ctrl->findReponse((int) $m4Id($_POST, 'id_reponse'));
        if ($reponse === null) {
            AuthController::flash('error', 'Réponse introuvable.');
        } elseif (($error = $ctrl->deleteReponse($reponse, AuthController::currentUser())) !== null) {
            AuthController::flash('error', $error);
        } else {
            AuthController::flash('success', 'La réponse a été supprimée.');
        }
        $m4Back('relais');
    },

    // ==================================================================
    // PRIORITÉ SANTÉ (table personne_prioritaire) — FRONT OFFICE
    // Chaque route suit le même schéma :
    //   1. contrôle d'accès (requireRole)   2. lecture sûre des entrées ($m4Id, $m4Post)
    //   3. appel du contrôleur (SQL)        4. redirection après un POST réussi, sinon affichage de la vue
    // ==================================================================

    // Page publique : informations + compteurs. Connecté : formulaire de déclaration + « Mes déclarations ».
    'sante' => function () use ($m4Old, $m4Post): void {
        $ctrl = new PersonnePrioritaireController();
        $errors = [];
        // Valeurs initiales du formulaire (toutes vides) ; array_fill_keys crée [champ => ''] pour chaque champ
        $old = array_fill_keys(array_merge(M4_PRIORITAIRE_FIELDS, ['consentement']), '');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Le jeton CSRF a déjà été vérifié par index.php. Ici : être connecté avec un rôle autorisé.
            AuthController::requireRole(PersonnePrioritaireController::DECLARANT_ROLES);
            $errors = $ctrl->create($m4Post(), AuthController::currentUser());
            if ($errors === []) {
                // Post-Redirect-Get : après la redirection, un rechargement de la page ne renvoie pas le formulaire
                AuthController::flash('success', "La déclaration est enregistrée. Elle sera vérifiée par l'administrateur.");
                header('Location: ' . url('sante', [], 'mes-declarations'));
                exit;
            }
            $old = $m4Old(array_keys($old));   // on réaffiche ce que l'utilisateur avait saisi
        }

        $user = AuthController::currentUser();   // null si visiteur
        $canDeclare = $user !== null && in_array($user->getRole(), PersonnePrioritaireController::DECLARANT_ROLES, true);
        if ($canDeclare && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            $old['telephone'] = (string) $user->getTelephone();     // pré-remplissage pratique
            $old['id_zone'] = (string) ($user->getIdZone() ?? '');
        }
        $mesDeclarations = $canDeclare ? $ctrl->getMine($user->getIdUtilisateur()) : [];
        $counts = $ctrl->countByStatut();
        $gouvernorats = (new ZoneController())->getGouvernorats();
        // Toutes les variables ci-dessus sont visibles dans la vue incluse par require
        require __DIR__ . '/../views/frontoffice/pages/assistance/sante.php';
    },

    // Modifier SA déclaration (GET : formulaire pré-rempli ; POST : enregistrement)
    'sante-modifier' => function () use ($m4Old, $m4Post, $m4Id): void {
        AuthController::requireRole(PersonnePrioritaireController::DECLARANT_ROLES);
        $user = AuthController::currentUser();
        $ctrl = new PersonnePrioritaireController();
        $personne = $ctrl->findById((int) $m4Id($_GET, 'id'));
        // Déclaration d'un autre utilisateur → même message que si elle n'existait pas :
        // on ne révèle pas l'existence des données des autres.
        if ($personne === null || !$ctrl->isOwner($personne, $user)) {
            AuthController::flash('error', 'Déclaration introuvable.');
            header('Location: ' . url('sante', [], 'mes-declarations'));
            exit;
        }
        if (!$ctrl->canEdit($personne, $user)) {
            AuthController::flash('info', 'Une déclaration en cours de traitement ou résolue ne peut plus être modifiée.');
            header('Location: ' . url('sante', [], 'mes-declarations'));
            exit;
        }

        $errors = [];
        $old = [
            'pour_qui'            => $personne->getPourQui(),
            'prenom'              => $personne->getPrenom(),
            'nom'                 => $personne->getNom(),
            'annee_naissance'     => (string) $personne->getAnneeNaissance(),
            'lien'                => (string) $personne->getLien(),
            'telephone'           => $personne->getTelephone(),
            'id_zone'             => (string) $personne->getIdZone(),
            'quartier'            => (string) $personne->getQuartier(),
            'adresse'             => $personne->getAdresse(),
            'besoin'              => $personne->getBesoin(),
            'ressource'           => $personne->getRessource(),
            'autonomie_heures'    => (string) ($personne->getAutonomieHeures() ?? ''),
            'priorite'            => $personne->getPriorite(),
            'description'         => (string) $personne->getDescription(),
            'contact_urgence_nom' => (string) $personne->getContactUrgenceNom(),
            'contact_urgence_tel' => (string) $personne->getContactUrgenceTel(),
        ];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $ctrl->update($personne, $m4Post(), $user);
            if ($errors === []) {
                AuthController::flash('success', $personne->getStatut() === 'verifiee'
                    ? "Déclaration modifiée. Elle repasse en attente : l'administrateur va vérifier les changements."
                    : 'Déclaration modifiée.');
                header('Location: ' . url('sante', [], 'mes-declarations'));
                exit;
            }
            $old = $m4Old(M4_PRIORITAIRE_FIELDS);
        }
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/frontoffice/pages/assistance/prioritaire-form.php';
    },

    // Supprimer SA déclaration (POST uniquement : une suppression n'est jamais un simple lien)
    'sante-supprimer' => function () use ($m4RequirePost, $m4Id): void {
        AuthController::requireRole(PersonnePrioritaireController::DECLARANT_ROLES);
        $m4RequirePost('sante');
        $ctrl = new PersonnePrioritaireController();
        $personne = $ctrl->findById((int) $m4Id($_POST, 'id'));
        if ($personne !== null && $ctrl->isOwner($personne, AuthController::currentUser())
            && $ctrl->delete($personne, AuthController::currentUser())) {
            AuthController::flash('success', 'La déclaration et ses informations de santé ont été supprimées.');
        } else {
            AuthController::flash('error', 'Déclaration introuvable.');
        }
        header('Location: ' . url('sante', [], 'mes-declarations'));
        exit;
    },

    // ==================================================================
    // DEMANDES D'ASSISTANCE — BACK OFFICE (admin)
    // ==================================================================

    'admin-demandes' => function () use ($m4Filters): void {
        AuthController::requireRole(['admin']);
        $ctrl = new DemandeAssistanceController();
        $filters = $m4Filters(['type', 'statut', 'categorie', 'id_zone', 'q']);
        if (!ctype_digit($filters['id_zone'])) {
            $filters['id_zone'] = '';
        }
        $demandes = $ctrl->getAll($filters);
        $countByStatut = $ctrl->countByStatut();
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/backoffice/pages/assistance/demandes.php';
    },

    'admin-demande' => function () use ($m4Id): void {
        AuthController::requireRole(['admin']);
        $ctrl = new DemandeAssistanceController();
        $demande = $ctrl->findById((int) $m4Id($_GET, 'id'));
        if ($demande === null) {
            AuthController::flash('error', 'Demande introuvable.');
            header('Location: ' . url('admin-demandes'));
            exit;
        }
        $reponses = $ctrl->getReponses($demande->getIdDemande());
        $auteur = (new AuthController())->findById($demande->getIdUtilisateur());
        $statutsPossibles = $ctrl->allowedStatuts($demande, AuthController::currentUser());
        require __DIR__ . '/../views/backoffice/pages/assistance/demande.php';
    },

    // ==================================================================
    // INSTALLATIONS SOLAIRES — FRONT OFFICE (rôle « proprietaire »)
    // ==================================================================

    // « Mes installations » (GET) + ajout (POST sur la même page)
    'installations' => function () use ($m4Old, $m4Post): void {
        AuthController::requireRole([InstallationSolaireController::OWNER_ROLE]);
        $user = AuthController::currentUser();
        $ctrl = new InstallationSolaireController();
        $errors = [];
        // Nouvelle installation : disponible coché par défaut, 1 place
        $old = ['id_zone' => (string) ($user->getIdZone() ?? ''), 'adresse' => '', 'puissance_kwc' => '',
                'capacite_batterie_kwh' => '', 'places_recharge' => '1', 'disponible' => '1'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $ctrl->create($m4Post(), $user);
            if ($errors === []) {
                AuthController::flash('success', 'Installation ajoutée. Vous pouvez maintenant la proposer dans vos réponses du Relais.');
                header('Location: ' . url('installations'));
                exit;
            }
            $old = $m4Old(M4_INSTALLATION_FIELDS);
        }
        $installations = $ctrl->getMine($user->getIdUtilisateur());
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/frontoffice/pages/assistance/installations.php';
    },

    // Modifier SON installation
    'installation-modifier' => function () use ($m4Old, $m4Post, $m4Id): void {
        AuthController::requireRole([InstallationSolaireController::OWNER_ROLE]);
        $user = AuthController::currentUser();
        $ctrl = new InstallationSolaireController();
        $installation = $ctrl->findById((int) $m4Id($_GET, 'id'));
        // L'installation d'un autre propriétaire donne le même message qu'une installation inexistante
        if ($installation === null || !$ctrl->isOwner($installation, $user)) {
            AuthController::flash('error', 'Installation introuvable.');
            header('Location: ' . url('installations'));
            exit;
        }
        $errors = [];
        $old = [
            'id_zone'               => (string) $installation->getIdZone(),
            'adresse'               => $installation->getAdresse(),
            'puissance_kwc'         => InstallationSolaireController::formatNombre($installation->getPuissanceKwc()),
            'capacite_batterie_kwh' => InstallationSolaireController::formatNombre($installation->getCapaciteBatterieKwh()),
            'places_recharge'       => (string) $installation->getPlacesRecharge(),
            'disponible'            => $installation->isDisponible() ? '1' : '',
        ];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $ctrl->update($installation, $m4Post(), $user);
            if ($errors === []) {
                AuthController::flash('success', 'Installation modifiée.');
                header('Location: ' . url('installations'));
                exit;
            }
            $old = $m4Old(M4_INSTALLATION_FIELDS);
        }
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/frontoffice/pages/assistance/installation-form.php';
    },

    // Rendre disponible / indisponible (POST) : le propriétaire OU l'admin
    'installation-disponibilite' => function () use ($m4RequirePost, $m4Id, $m4Txt, $m4InstBack): void {
        AuthController::requireRole([InstallationSolaireController::OWNER_ROLE, 'admin']);
        $m4RequirePost('installations');
        $ctrl = new InstallationSolaireController();
        $id = (int) $m4Id($_POST, 'id');
        $installation = $ctrl->findById($id);
        $dispo = $m4Txt($_POST, 'disponible') === '1';
        $error = $installation === null ? 'Installation introuvable.' : $ctrl->setDisponible($installation, $dispo, AuthController::currentUser());
        AuthController::flash($error === null ? 'success' : 'error', $error ?? ($dispo ? 'Installation de nouveau disponible.' : 'Installation rendue indisponible.'));
        $m4InstBack($id);
    },

    // Supprimer (POST) : le propriétaire OU l'admin, seulement si aucune demande en cours n'en dépend
    'installation-supprimer' => function () use ($m4RequirePost, $m4Id, $m4InstBack): void {
        AuthController::requireRole([InstallationSolaireController::OWNER_ROLE, 'admin']);
        $m4RequirePost('installations');
        $ctrl = new InstallationSolaireController();
        $id = (int) $m4Id($_POST, 'id');
        $installation = $ctrl->findById($id);
        $error = $installation === null ? 'Installation introuvable.' : $ctrl->delete($installation, AuthController::currentUser());
        if ($error !== null) {
            AuthController::flash('error', $error);
            $m4InstBack($id);
        }
        AuthController::flash('success', 'Installation supprimée.');
        // Après suppression, la fiche n'existe plus : retour à la liste correspondante
        if (($_POST['retour'] ?? '') === 'admin-installation') {
            $_POST['retour'] = 'admin-installations';
        }
        $m4InstBack(0);
    },

    // ==================================================================
    // INSTALLATIONS SOLAIRES — BACK OFFICE (super admin)
    // ==================================================================

    'admin-installations' => function () use ($m4Filters): void {
        AuthController::requireRole(['admin']);
        $ctrl = new InstallationSolaireController();
        $filters = $m4Filters(['id_zone', 'disponible', 'q']);
        $installations = $ctrl->getAll($filters);
        $countDispo = $ctrl->countByDisponibilite();
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/backoffice/pages/assistance/installations.php';
    },

    'admin-installation' => function () use ($m4Id): void {
        AuthController::requireRole(['admin']);
        $ctrl = new InstallationSolaireController();
        $installation = $ctrl->findById((int) $m4Id($_GET, 'id'));
        if ($installation === null) {
            AuthController::flash('error', 'Installation introuvable.');
            header('Location: ' . url('admin-installations'));
            exit;
        }
        $reponses = $ctrl->getReponsesLiees($installation->getIdInstallation());
        require __DIR__ . '/../views/backoffice/pages/assistance/installation.php';
    },

    // ==================================================================
    // COMPTES BÉNÉVOLES ET PROPRIÉTAIRES SOLAIRES — BACK OFFICE (super admin)
    // Ces rôles n'ont pas d'inscription publique : l'admin crée le compte ou attribue le rôle à un citoyen.
    // ==================================================================

    // Front Office : le bénévole ou le propriétaire connecté change SON mot de passe (GET : formulaire ; POST : enregistrement)
    'mot-de-passe-solidaire' => function () use ($m4Post): void {
        AuthController::requireRole(array_keys(CompteSolidaireController::ROLES));
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = (new CompteSolidaireController())->changePassword(AuthController::currentUser(), $m4Post());
            if ($errors === []) {
                AuthController::flash('success', 'Votre mot de passe a été changé.');
                header('Location: ' . url('mot-de-passe-solidaire'));
                exit;
            }
        }
        $user = AuthController::currentUser();
        require __DIR__ . '/../views/frontoffice/pages/solidaires/mot-de-passe.php';
    },

    'admin-solidaires' => function () use ($m4Solidaires): void {
        AuthController::requireRole(['admin']);
        $m4Solidaires();
    },

    'admin-solidaire-voir' => function () use ($m4Id): void {
        AuthController::requireRole(['admin']);
        $ctrl = new CompteSolidaireController();
        // find() ne renvoie qu'un bénévole ou un propriétaire : un autre rôle donne « introuvable »
        $compte = $ctrl->find((int) $m4Id($_GET, 'id'));
        if ($compte === null) {
            AuthController::flash('error', 'Compte introuvable.');
            header('Location: ' . url('admin-solidaires'));
            exit;
        }
        $donnees = $ctrl->donneesLiees($compte->getIdUtilisateur());
        $installations = $compte->getRole() === 'proprietaire'
            ? (new InstallationSolaireController())->getMine($compte->getIdUtilisateur())
            : [];
        require __DIR__ . '/../views/backoffice/pages/solidaires/voir.php';
    },

    // Création (sans id) et modification (avec id) dans le même formulaire
    'admin-solidaire-form' => function () use ($m4Id, $m4Old, $m4Post): void {
        AuthController::requireRole(['admin']);
        $ctrl = new CompteSolidaireController();
        $id = $m4Id($_GET, 'id');
        $compte = null;
        if ($id !== null && ($compte = $ctrl->find($id)) === null) {
            // Un id fourni mais hors périmètre (admin, fournisseur…) donne « introuvable », jamais un ajout
            AuthController::flash('error', 'Compte introuvable.');
            header('Location: ' . url('admin-solidaires'));
            exit;
        }
        $errors = [];
        $old = $compte === null
            ? array_fill_keys(M4_SOLIDAIRE_FIELDS, '')
            : [
                'role'      => $compte->getRole(),
                'prenom'    => $compte->getPrenom(),
                'nom'       => $compte->getNom(),
                'email'     => $compte->getEmail(),
                'telephone' => (string) $compte->getTelephone(),
                'id_zone'   => (string) ($compte->getIdZone() ?? ''),
                'adresse'   => (string) $compte->getAdresse(),
            ];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $compte === null ? $ctrl->create($m4Post()) : $ctrl->update($compte, $m4Post());
            if ($errors === []) {
                AuthController::flash('success', $compte === null ? 'Compte créé.' : 'Compte modifié.');
                header('Location: ' . ($compte === null ? url('admin-solidaires') : url('admin-solidaire-voir', ['id' => $compte->getIdUtilisateur()])));
                exit;
            }
            $old = $m4Old(M4_SOLIDAIRE_FIELDS);
        }
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/backoffice/pages/solidaires/form.php';
    },

    // Attribuer le rôle à un citoyen existant (POST depuis la liste)
    'admin-solidaire-attribuer' => function () use ($m4RequirePost, $m4Post, $m4Old, $m4Solidaires): void {
        AuthController::requireRole(['admin']);
        $m4RequirePost('admin-solidaires');
        $errors = (new CompteSolidaireController())->attribuer($m4Post());
        if ($errors === []) {
            AuthController::flash('success', 'Rôle attribué. Le compte a été prévenu par une notification.');
            header('Location: ' . url('admin-solidaires'));
            exit;
        }
        $m4Solidaires($errors, $m4Old(['email_citoyen', 'role_attribue']));   // liste réaffichée avec les erreurs
    },

    // Retirer le rôle : le compte redevient citoyen (POST)
    'admin-solidaire-retirer' => function () use ($m4RequirePost, $m4Id): void {
        AuthController::requireRole(['admin']);
        $m4RequirePost('admin-solidaires');
        $ctrl = new CompteSolidaireController();
        $id = (int) $m4Id($_POST, 'id');
        $compte = $ctrl->find($id);
        $error = $compte === null ? 'Compte introuvable.' : $ctrl->retirer($compte);
        if ($error !== null) {
            AuthController::flash('error', $error);
            header('Location: ' . ($compte === null ? url('admin-solidaires') : url('admin-solidaire-voir', ['id' => $id])));
            exit;
        }
        AuthController::flash('success', 'Rôle retiré : le compte est redevenu un compte citoyen.');
        header('Location: ' . url('admin-solidaires'));
        exit;
    },

    // Suspendre / réactiver (POST)
    'admin-solidaire-statut' => function () use ($m4RequirePost, $m4Id, $m4Txt): void {
        AuthController::requireRole(['admin']);
        $m4RequirePost('admin-solidaires');
        $id = (int) $m4Id($_POST, 'id');
        $statut = $m4Txt($_POST, 'statut');
        if ((new CompteSolidaireController())->setStatut($id, $statut)) {
            AuthController::flash('success', $statut === 'actif' ? 'Compte réactivé.' : 'Compte suspendu : il ne peut plus se connecter.');
            header('Location: ' . url('admin-solidaire-voir', ['id' => $id]));
        } else {
            AuthController::flash('error', 'Compte introuvable ou statut invalide.');
            header('Location: ' . url('admin-solidaires'));
        }
        exit;
    },

    // Supprimer (POST) : seulement un compte sans aucune donnée liée
    'admin-solidaire-supprimer' => function () use ($m4RequirePost, $m4Id): void {
        AuthController::requireRole(['admin']);
        $m4RequirePost('admin-solidaires');
        $id = (int) $m4Id($_POST, 'id');
        $error = (new CompteSolidaireController())->delete($id);
        AuthController::flash($error === null ? 'success' : 'error', $error ?? 'Compte supprimé.');
        header('Location: ' . ($error === null || $error === 'Compte introuvable.' ? url('admin-solidaires') : url('admin-solidaire-voir', ['id' => $id])));
        exit;
    },

    // ==================================================================
    // PRIORITÉ SANTÉ — BACK OFFICE (super admin uniquement : données de santé)
    // ==================================================================

    // Liste avec filtres (GET) : nom et téléphone masqués dans le tableau
    'admin-prioritaires' => function () use ($m4Filters): void {
        AuthController::requireRole(['admin']);
        $ctrl = new PersonnePrioritaireController();
        $filters = $m4Filters(['statut', 'priorite', 'besoin', 'id_zone', 'q']);
        $personnes = $ctrl->getAll($filters);
        $countByStatut = $ctrl->countByStatut();
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/backoffice/pages/assistance/prioritaires.php';
    },

    // Fiche complète d'une déclaration
    'admin-prioritaire' => function () use ($m4Id): void {
        AuthController::requireRole(['admin']);
        $personne = (new PersonnePrioritaireController())->findById((int) $m4Id($_GET, 'id'));
        if ($personne === null) {
            AuthController::flash('error', 'Déclaration introuvable.');
            header('Location: ' . url('admin-prioritaires'));
            exit;
        }
        require __DIR__ . '/../views/backoffice/pages/assistance/prioritaire.php';
    },

    // Vérification / suivi : nouveau statut et priorité confirmée (POST)
    'admin-prioritaire-statut' => function () use ($m4RequirePost, $m4Id, $m4Txt): void {
        AuthController::requireRole(['admin']);
        $m4RequirePost('admin-prioritaires');
        $ctrl = new PersonnePrioritaireController();
        $id = (int) $m4Id($_POST, 'id');
        $personne = $ctrl->findById($id);
        if ($personne === null) {
            AuthController::flash('error', 'Déclaration introuvable.');
            header('Location: ' . url('admin-prioritaires'));
            exit;
        }
        $error = $ctrl->changeStatut($personne, $m4Txt($_POST, 'statut'), $m4Txt($_POST, 'priorite'), AuthController::currentUser());
        AuthController::flash($error === null ? 'success' : 'error', $error ?? 'Déclaration mise à jour. Le déclarant a été prévenu.');
        header('Location: ' . url('admin-prioritaire', ['id' => $id]));
        exit;
    },

    // Suppression par l'administrateur (POST)
    'admin-prioritaire-supprimer' => function () use ($m4RequirePost, $m4Id): void {
        AuthController::requireRole(['admin']);
        $m4RequirePost('admin-prioritaires');
        $ctrl = new PersonnePrioritaireController();
        $personne = $ctrl->findById((int) $m4Id($_POST, 'id'));
        if ($personne !== null && $ctrl->delete($personne, AuthController::currentUser())) {
            AuthController::flash('success', 'Déclaration supprimée.');
        } else {
            AuthController::flash('error', 'Déclaration introuvable.');
        }
        header('Location: ' . url('admin-prioritaires'));
        exit;
    },
];
