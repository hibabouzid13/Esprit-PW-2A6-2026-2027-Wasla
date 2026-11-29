<?php
/**
 * routes/common.php — actions communes (branche main).
 *
 * Chaque entrée joue le rôle d'un « case » du switch du workshop :
 *   'action' => function () { contrôle d'accès → appel du contrôleur → require de la vue }
 *
 * Les variables créées dans la fonction (ex. $errors, $old) sont visibles dans la vue.
 */

declare(strict_types=1);

return [

    // ---------------- PAGES PUBLIQUES ----------------
    'accueil' => function (): void {
        require __DIR__ . '/../views/frontoffice/pages/accueil.php';
    },

    'a-propos' => function (): void {
        require __DIR__ . '/../views/frontoffice/pages/a-propos.php';
    },

    'services' => function (): void {
        require __DIR__ . '/../views/frontoffice/pages/services.php';
    },

    // ---------------- INSCRIPTION ----------------
    'inscription' => function (): void {
        if (($user = AuthController::currentUser()) !== null) {
            header('Location: ' . url(AuthController::homeFor($user)));
            exit;
        }
        $errors = [];
        $old = ['prenom' => '', 'nom' => '', 'email' => '', 'telephone' => '', 'id_zone' => '', 'terms' => ''];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = (new AuthController())->register($_POST);
            foreach (array_keys($old) as $key) {
                $old[$key] = trim(AuthController::texte($_POST[$key] ?? '') ?? '');
            }
            if ($errors === []) {
                AuthController::flash('success', 'Votre compte a été créé. Vous pouvez maintenant vous connecter.');
                header('Location: ' . url('connexion'));
                exit;
            }
        }
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/frontoffice/pages/auth/inscription.php';
    },

    // ---------------- CONNEXION ----------------
    'connexion' => function (): void {
        if (($user = AuthController::currentUser()) !== null) {
            header('Location: ' . url(AuthController::homeFor($user)));
            exit;
        }
        $errors = [];
        $old = ['email' => ''];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $auth = new AuthController();
            $errors = $auth->login($_POST);
            $old['email'] = trim(AuthController::texte($_POST['email'] ?? '') ?? '');
            if ($errors === []) {
                $user = AuthController::currentUser();
                AuthController::flash('success', 'Bienvenue, ' . $user->getPrenom() . ' !');
                header('Location: ' . url(AuthController::homeFor($user)));   // redirection selon le rôle
                exit;
            }
        }
        require __DIR__ . '/../views/frontoffice/pages/auth/connexion.php';
    },

    // ---------------- DÉCONNEXION (POST + jeton CSRF) ----------------
    'deconnexion' => function (): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            (new AuthController())->logout();
            session_start();
            AuthController::flash('success', 'Vous êtes déconnecté. À bientôt !');
        }
        header('Location: ' . url('connexion'));
        exit;
    },

    // ---------------- ESPACE PERSONNEL (Front Office, tout utilisateur connecté) ----------------
    'mon-compte' => function (): void {
        AuthController::requireAuth();
        $user = AuthController::currentUser();
        $visages = new VisageController();
        $visageDisponible = $visages->disponible();
        $visageActif = $visageDisponible && $visages->aUnVisage($user->getIdUtilisateur());
        require __DIR__ . '/../views/frontoffice/pages/compte/mon-compte.php';
    },

    // ---------------- RECONNAISSANCE FACIALE (VisageController + assets/js/visage.js) ----------------
    // Connexion par le visage (fetch, réponse JSON). Jeton CSRF vérifié par index.php ET par loginVisage().
    'connexion-visage' => function (): void {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['ok' => false, 'errors' => ['form' => 'Méthode non autorisée.']], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (AuthController::currentUser() !== null) {
            echo json_encode(['ok' => true, 'redirect' => url(AuthController::homeFor(AuthController::currentUser()))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $errors = (new AuthController())->loginVisage($_POST);
        if ($errors === []) {
            $user = AuthController::currentUser();
            AuthController::flash('success', 'Bienvenue, ' . $user->getPrenom() . ' !');
            echo json_encode(['ok' => true, 'redirect' => url(AuthController::homeFor($user))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            echo json_encode(['ok' => false, 'errors' => $errors], JSON_UNESCAPED_UNICODE);
        }
        exit;
    },

    // Activation (ou remplacement) depuis « Mon espace » : mot de passe + descripteur (fetch, JSON)
    'visage-enregistrer' => function (): void {
        AuthController::requireAuth();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['ok' => false, 'errors' => ['form' => 'Méthode non autorisée.']], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $errors = (new VisageController())->enregistrer(AuthController::currentUser(), $_POST);
        if ($errors === []) {
            AuthController::flash('success', 'Reconnaissance faciale activée. Vous pourrez vous connecter avec votre visage.');
            echo json_encode(['ok' => true, 'redirect' => url('mon-compte')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            echo json_encode(['ok' => false, 'errors' => $errors], JSON_UNESCAPED_UNICODE);
        }
        exit;
    },

    // Désactivation : formulaire POST classique (jeton CSRF vérifié par index.php)
    'visage-supprimer' => function (): void {
        AuthController::requireAuth();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $ok = (new VisageController())->supprimer(AuthController::currentUser()->getIdUtilisateur());
            AuthController::flash($ok ? 'success' : 'info', $ok ? 'Reconnaissance faciale désactivée : votre visage a été effacé.' : 'La reconnaissance faciale n\'était pas activée.');
        }
        header('Location: ' . url('mon-compte'));
        exit;
    },

    // ---------------- TABLEAU DE BORD (Back Office : admin, STEG, SONEDE) ----------------
    'dashboard' => function (): void {
        AuthController::requireRole(AuthController::BACKOFFICE_ROLES);
        $auth = new AuthController();
        $user = AuthController::currentUser();
        $totalUsers = $auth->countAllUsers();
        $countByRole = $auth->countByRole();
        // Liste nominative (noms, e-mails) : super admin uniquement
        $voitLesComptes = $user->getRole() === 'admin';
        $allUsers = $voitLesComptes ? $auth->getAllUsers() : [];
        require __DIR__ . '/../views/backoffice/pages/dashboard.php';
    },
];
