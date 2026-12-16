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

/**
 * Réponse JSON des routes appelées en fetch par la connexion par QR Code (qr-login.js, qr-scan.js).
 */
$commonJson = function (array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

/**
 * Routes QR en POST uniquement. Si index.php a refusé le jeton CSRF, il redirige en GET vers la même
 * action : on renvoie alors le message d'erreur en attente en JSON (au lieu d'une page HTML) ;
 * les autres messages restent pour la page suivante.
 */
/** Connexion par QR Code et appareils connectés : tables absentes = fonctionnalité indisponible (sans erreur SQL). */
$commonQrDisponible = function (bool $json = false) use ($commonJson): void {
    if ((new DeviceController())->disponible()) {
        return;
    }
    $message = "La connexion par QR Code n'est pas encore disponible : la base de données doit être mise à jour.";
    if ($json) {
        $commonJson(['ok' => false, 'message' => $message], 503);
    }
    AuthController::flash('info', $message);
    header('Location: ' . url(AuthController::currentUser() !== null ? 'mon-compte' : 'connexion'));
    exit;
};

$commonPostOnly = function () use ($commonJson): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $message = 'Requête invalide. Rechargez la page.';
        foreach (AuthController::takeFlashes() as $flash) {
            if ($flash['type'] === 'error') {
                $message = $flash['message'];
            } else {
                AuthController::flash($flash['type'], $flash['message']);
            }
        }
        $commonJson(['ok' => false, 'message' => $message], 405);
    }
};

return [

    // ---------------- PAGES PUBLIQUES ----------------
    'accueil' => function (): void {
        $mapStatuses = (new InterruptionController())->getMapStatuses();   // carte d'accueil = interruptions réelles (module 1)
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
                $nonLues = (new NotificationController())->nombreNonLues($user->getIdUtilisateur());
                if ($nonLues > 0) {
                    AuthController::flash('info', 'Vous avez ' . $nonLues . ' nouvelle' . ($nonLues > 1 ? 's' : '') . ' notification'
                        . ($nonLues > 1 ? 's' : '') . ' : cliquez sur la cloche en haut de la page.');
                }
                header('Location: ' . url(AuthController::homeFor($user)));   // redirection selon le rôle
                exit;
            }
        }
        $qrDisponible = (new DeviceController())->disponible();   // bouton « Se connecter avec QR Code »
        require __DIR__ . '/../views/frontoffice/pages/auth/connexion.php';
    },

    // ---------------- MOT DE PASSE OUBLIÉ (ReinitialisationController + Mailer) ----------------
    // Étape 1 : saisir son e-mail. Réponse toujours identique (ne révèle pas si le compte existe).
    'mot-de-passe-oublie' => function (): void {
        if (($user = AuthController::currentUser()) !== null) {
            header('Location: ' . url(AuthController::homeFor($user)));
            exit;
        }
        $errors = [];
        $old = ['email' => ''];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = (new ReinitialisationController())->demander($_POST);
            $old['email'] = trim(AuthController::texte($_POST['email'] ?? '') ?? '');
            if ($errors === []) {
                AuthController::flash('success', ReinitialisationController::MESSAGE_ENVOYE);
                header('Location: ' . url('mot-de-passe-oublie'));   // PRG : pas de renvoi en rechargeant
                exit;
            }
        }
        require __DIR__ . '/../views/frontoffice/pages/auth/mot-de-passe-oublie.php';
    },

    // Étape 2 : lien reçu par e-mail (?jeton=…), valable 30 minutes et une seule fois.
    'reinitialiser-mot-de-passe' => function (): void {
        header('Referrer-Policy: no-referrer');   // le jeton de l'adresse n'est jamais transmis à un autre site
        $ctrl = new ReinitialisationController();
        $jeton = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['jeton'] ?? '') : ($_GET['jeton'] ?? '');
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $ctrl->reinitialiser($jeton, $_POST);
            if ($errors === []) {
                // Toute session ouverte sur ce navigateur est fermée : on se reconnecte avec le nouveau mot de passe
                if (AuthController::currentUser() !== null) {
                    (new AuthController())->logout();
                    session_start();
                }
                AuthController::flash('success', 'Votre mot de passe a été modifié. Vous pouvez maintenant vous connecter.');
                header('Location: ' . url('connexion'));
                exit;
            }
        }
        $lienValide = $ctrl->lienValide($jeton) !== null;
        $jeton = $lienValide ? (string) $jeton : '';
        require __DIR__ . '/../views/frontoffice/pages/auth/reinitialiser-mot-de-passe.php';
    },

    // ---------------- NOTIFICATIONS (NotificationController, cloche du Front Office) ----------------
    // Ouvrir une notification (?id=N) : elle passe en « lue », puis on suit son lien (jamais en dehors du site)
    'notification-ouvrir' => function (): void {
        AuthController::requireAuth();
        $id = is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
        $lien = (new NotificationController())->ouvrir($id, AuthController::currentUser()->getIdUtilisateur());
        if ($lien === null) {
            AuthController::flash('error', 'Notification introuvable.');
            $lien = url('mon-compte');
        }
        header('Location: ' . $lien);
        exit;
    },

    // Tout marquer comme lu : POST + jeton CSRF (vérifié par index.php). Réponse JSON pour la cloche (fetch).
    'notifications-lues' => function (): void {
        AuthController::requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('mon-compte'));
            exit;
        }
        (new NotificationController())->toutMarquerLu(AuthController::currentUser()->getIdUtilisateur());
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => true]);
        exit;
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
        // « Appareils connectés » : section masquée si les tables n'existent pas encore
        $appareils = new DeviceController();
        $appareilsDisponible = $appareils->disponible();
        $devices = $appareilsDisponible ? $appareils->listActive($user->getIdUtilisateur()) : [];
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
            $nonLues = (new NotificationController())->nombreNonLues($user->getIdUtilisateur());
            if ($nonLues > 0) {
                AuthController::flash('info', 'Vous avez ' . $nonLues . ' nouvelle' . ($nonLues > 1 ? 's' : '') . ' notification'
                    . ($nonLues > 1 ? 's' : '') . ' : cliquez sur la cloche en haut de la page.');
            }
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

    // ================================================================
    // CONNEXION PAR QR CODE (principe de WhatsApp Web) — QrLoginController
    // Nouvel appareil   : qr-connexion (page) → qr-init (POST) → qr-statut (GET, toutes les 2 s)
    // Appareil connecté : appareils (page de scan) → qr-scan → qr-confirmer / qr-refuser (POST)
    // Le jeton CSRF est vérifié par index.php ET par QrLoginController.
    // ================================================================
    'qr-connexion' => function () use ($commonQrDisponible): void {
        $commonQrDisponible();
        if (($user = AuthController::currentUser()) !== null) {
            header('Location: ' . url(AuthController::homeFor($user)));
            exit;
        }
        require __DIR__ . '/../views/frontoffice/pages/auth/qr-connexion.php';
    },

    'qr-init' => function () use ($commonJson, $commonPostOnly, $commonQrDisponible): void {
        $commonPostOnly();
        $commonQrDisponible(true);
        if (AuthController::currentUser() !== null) {
            $commonJson(['ok' => false, 'message' => 'Vous êtes déjà connecté sur cet appareil.'], 409);
        }
        $commonJson((new QrLoginController())->init($_POST));
    },

    'qr-statut' => function () use ($commonJson, $commonQrDisponible): void {
        $commonQrDisponible(true);
        if (($user = AuthController::currentUser()) !== null) {
            $commonJson(['ok' => true, 'statut' => 'deja_connecte', 'redirect' => url(AuthController::homeFor($user))]);
        }
        $commonJson((new QrLoginController())->status());
    },

    'appareils' => function () use ($commonQrDisponible): void {
        AuthController::requireAuth();
        $commonQrDisponible();
        $user = AuthController::currentUser();
        require __DIR__ . '/../views/frontoffice/pages/compte/appareils.php';
    },

    'qr-scan' => function () use ($commonJson, $commonPostOnly, $commonQrDisponible): void {
        $commonPostOnly();
        $commonQrDisponible(true);
        if (($user = AuthController::currentUser()) === null) {
            $commonJson(['ok' => false, 'message' => 'Votre session a expiré. Reconnectez-vous.', 'login' => url('connexion')], 401);
        }
        $commonJson((new QrLoginController())->scan($user, $_POST));
    },

    'qr-confirmer' => function () use ($commonJson, $commonPostOnly, $commonQrDisponible): void {
        $commonPostOnly();
        $commonQrDisponible(true);
        if (($user = AuthController::currentUser()) === null) {
            $commonJson(['ok' => false, 'message' => 'Votre session a expiré. Reconnectez-vous.', 'login' => url('connexion')], 401);
        }
        $commonJson((new QrLoginController())->decide($user, $_POST, true));
    },

    'qr-refuser' => function () use ($commonJson, $commonPostOnly, $commonQrDisponible): void {
        $commonPostOnly();
        $commonQrDisponible(true);
        if (($user = AuthController::currentUser()) === null) {
            $commonJson(['ok' => false, 'message' => 'Votre session a expiré. Reconnectez-vous.', 'login' => url('connexion')], 401);
        }
        $commonJson((new QrLoginController())->decide($user, $_POST, false));
    },

    // ---------------- APPAREILS CONNECTÉS : déconnexion à distance (POST + jeton CSRF) — DeviceController ----------------
    'appareil-deconnecter' => function () use ($commonQrDisponible): void {
        AuthController::requireAuth();
        $commonQrDisponible();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = $_POST['id_appareil'] ?? '';
            $id = is_string($id) && ctype_digit($id) ? (int) $id : 0;   // une liste (id_appareil[]=…) ne vaut jamais 1
            $ok = $id > 0 && (new DeviceController())->revoke(AuthController::currentUser(), $id);
            AuthController::flash($ok ? 'success' : 'error', $ok
                ? "L'appareil a été déconnecté."
                : 'Appareil introuvable ou déjà déconnecté.');
        }
        header('Location: ' . url('mon-compte', [], 'appareils'));
        exit;
    },

    'appareils-deconnecter-autres' => function () use ($commonQrDisponible): void {
        AuthController::requireAuth();
        $commonQrDisponible();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $n = (new DeviceController())->revokeOthers(AuthController::currentUser()->getIdUtilisateur());
            AuthController::flash('success', $n > 0
                ? ($n === 1 ? 'Un autre appareil a été déconnecté.' : $n . ' autres appareils ont été déconnectés.')
                : "Aucun autre appareil n'était connecté.");
        }
        header('Location: ' . url('mon-compte', [], 'appareils'));
        exit;
    },

    // ---------------- TABLEAU DE BORD (Back Office : admin, STEG, SONEDE) ----------------
    // Export de TOUS les comptes (CSV ou PDF) : super admin uniquement (noms, e-mails, téléphones)
    'admin-utilisateurs-export' => function (): void {
        AuthController::requireRole(['admin']);
        [$entetes, $lignes, $largeurs] = Export::tableauUtilisateurs((new AuthController())->getAllUsers());
        if (($_GET['format'] ?? '') === 'pdf') {
            Export::pdf('utilisateurs', 'Tous les comptes WASLA', 'Exporté le ' . date('d/m/Y à H:i') . ' — tous les rôles', $entetes, $lignes, $largeurs);
        }
        Export::csv('utilisateurs', $entetes, $lignes);
    },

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
