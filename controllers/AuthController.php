<?php
/**
 * controllers/AuthController.php
 * Authentification, sessions, rôles et CSRF (workshop « Sessions et Sécurité »).
 *
 * Partagé par les 4 modules : chaque module protège ses actions avec
 *   AuthController::requireAuth();                          // être connecté
 *   AuthController::requireRole(['admin']);                 // avoir un des rôles
 *   AuthController::requireRole(AuthController::BACKOFFICE_ROLES);
 *
 * La gestion des comptes propres à chaque module (citoyens, sous-admins,
 * entreprises, fournisseurs…) se fait dans le contrôleur du module, pas ici.
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/ZoneController.php';
require_once __DIR__ . '/DeviceController.php';

class AuthController extends Controller
{
    /** Rôles qui ont accès au Back Office. */
    public const BACKOFFICE_ROLES = ['admin', 'steg', 'sonede'];

    /**
     * Anti force brute (table tentative_connexion) : au plus 5 échecs par e-mail et 20 par adresse IP
     * sur 15 minutes. Au-delà, la connexion est refusée jusqu'à la fin de la fenêtre, même avec le bon
     * mot de passe. Si la table n'existe pas encore (base pas réimportée), repli sur la session.
     */
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const MAX_LOGIN_ATTEMPTS_IP = 20;
    private const LOGIN_WINDOW = 900;
    private const LOCK_SECONDS = 60;   // repli en session uniquement

    private const EMAIL_EN_DOUBLE = 'Un compte existe déjà avec cette adresse e-mail.';

    /** Utilisateur connecté, chargé une seule fois par requête. */
    private static ?UserModel $current = null;
    private static bool $loaded = false;

    // ==============================================================
    // ÉTAT DE LA SESSION
    // ==============================================================

    public static function isAuthenticated(): bool
    {
        return !empty($_SESSION['user_id']);
    }

    /**
     * Utilisateur connecté, relu en base à CHAQUE requête : si l'admin change son rôle,
     * le suspend ou le supprime, c'est pris en compte immédiatement (pas seulement à la connexion).
     */
    public static function currentUser(): ?UserModel
    {
        if (!self::$loaded) {
            self::$loaded = true;
            if (self::isAuthenticated()) {
                $user = (new self())->findById((int) $_SESSION['user_id']);
                if ($user === null || $user->getStatutCompte() !== 'actif') {
                    (new self())->logout();   // compte supprimé ou suspendu entre-temps
                    session_start();
                } elseif (self::motDePasseChange($user)) {
                    (new self())->logout();   // mot de passe changé depuis une autre session
                    session_start();
                    self::flash('info', 'Votre mot de passe a été modifié : veuillez vous reconnecter.');
                } elseif (($appareils = new DeviceController())->disponible() && !$appareils->isSessionValid($user)) {
                    // Appareil déconnecté à distance depuis « Mon espace › Appareils connectés »
                    // (tables absentes : aucun contrôle, personne n'est déconnecté)
                    (new self())->logout();
                    session_start();
                    self::flash('info', 'Cet appareil a été déconnecté depuis un autre appareil. Veuillez vous reconnecter.');
                } else {
                    $_SESSION['role'] = $user->getRole(); // rôle toujours à jour
                    self::$current = $user;
                }
            }
        }
        return self::$current;
    }

    /**
     * Le mot de passe a-t-il changé depuis l'ouverture de cette session ?
     * La session garde une empreinte du hachage. Un module qui change le mot de passe de l'utilisateur
     * connecté écrit la nouvelle : $_SESSION['mdp_empreinte'] = hash('sha256', $nouveauHachage);
     */
    private static function motDePasseChange(UserModel $user): bool
    {
        $empreinte = hash('sha256', $user->getMotDePasse());
        $_SESSION['mdp_empreinte'] ??= $empreinte;
        return !hash_equals($_SESSION['mdp_empreinte'], $empreinte);
    }

    public static function isBackOffice(?UserModel $user = null): bool
    {
        $user ??= self::currentUser();
        return $user !== null && in_array($user->getRole(), self::BACKOFFICE_ROLES, true);
    }

    // ==============================================================
    // CONTRÔLE D'ACCÈS
    // ==============================================================

    /** Arrête la page et renvoie vers la connexion si personne n'est connecté. */
    public static function requireAuth(): void
    {
        if (self::currentUser() === null) {
            if (empty($_SESSION['flash'])) {   // pas de doublon avec « mot de passe modifié » / « appareil déconnecté »
                self::flash('info', 'Veuillez vous connecter pour accéder à cette page.');
            }
            header('Location: ' . url('connexion'));
            exit;
        }
    }

    /** @param string[] $roles */
    public static function hasRole(array $roles): bool
    {
        $user = self::currentUser();
        return $user !== null && in_array($user->getRole(), $roles, true);
    }

    /**
     * À appeler au début de CHAQUE action sensible (jamais seulement à la connexion).
     * Pas connecté → page de connexion ; connecté sans le bon rôle → erreur 403.
     *
     * @param string[] $roles
     */
    public static function requireRole(array $roles): void
    {
        self::requireAuth();
        if (!self::hasRole($roles)) {
            self::forbidden();
        }
    }

    /** Page « Accès refusé » (HTTP 403). */
    public static function forbidden(string $message = "Vous n'avez pas les droits nécessaires pour accéder à cette page."): void
    {
        http_response_code(403);
        $errorCode = 403;
        $errorTitle = 'Accès refusé';
        $errorMessage = $message;
        require __DIR__ . '/../views/frontoffice/pages/erreurs/erreur.php';
        exit;
    }

    // ==============================================================
    // CSRF
    // ==============================================================

    public static function getCsrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrfToken(mixed $token): bool
    {
        if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }

    // ==============================================================
    // VALEURS REÇUES DU NAVIGATEUR
    // ==============================================================

    /** Texte exploitable, sinon null (liste envoyée à la place d'un texte, UTF-8 invalide, octet nul). */
    public static function texte(mixed $valeur): ?string
    {
        return is_string($valeur) && !str_contains($valeur, "\0") && mb_check_encoding($valeur, 'UTF-8') ? $valeur : null;
    }

    /**
     * Champs illisibles : refusés avant toute conversion en texte.
     * @param string[] $champs
     * @return array<string, string>
     */
    private static function illisibles(array $post, array $champs): array
    {
        $errors = [];
        foreach ($champs as $champ) {
            if (isset($post[$champ]) && self::texte($post[$champ]) === null) {
                $errors[$champ] = 'Valeur non autorisée.';
            }
        }
        return $errors;
    }

    // ==============================================================
    // MESSAGES FLASH (affichés une seule fois, après une redirection)
    // ==============================================================

    public static function flash(string $type, string $message): void
    {
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return array<int, array{type: string, message: string}> */
    public static function takeFlashes(): array
    {
        $messages = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $messages;
    }

    // ==============================================================
    // ACCÈS AUX DONNÉES (requêtes préparées — protection injection SQL)
    // ==============================================================

    public function findById(int $id): ?UserModel
    {
        $stmt = $this->db->prepare(
            'SELECT u.*, z.nom_zone FROM utilisateur u
             LEFT JOIN zone z ON z.id_zone = u.id_zone
             WHERE u.id_utilisateur = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? UserModel::fromArray($row) : null;
    }

    public function findByEmail(string $email): ?UserModel
    {
        $stmt = $this->db->prepare('SELECT * FROM utilisateur WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => mb_strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row ? UserModel::fromArray($row) : null;
    }

    private function insertUser(UserModel $user): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO utilisateur (nom, prenom, email, telephone, mot_de_passe, role, statut_compte, id_zone)
             VALUES (:nom, :prenom, :email, :telephone, :mot_de_passe, :role, :statut, :id_zone)'
        );
        $stmt->execute([
            'nom'          => $user->getNom(),
            'prenom'       => $user->getPrenom(),
            'email'        => $user->getEmail(),
            'telephone'    => $user->getTelephone(),
            'mot_de_passe' => $user->getMotDePasse(),
            'role'         => $user->getRole(),
            'statut'       => $user->getStatutCompte(),
            'id_zone'      => $user->getIdZone(),
        ]);
        return (int) $this->db->lastInsertId();
    }

    // ==============================================================
    // INSCRIPTION
    // ==============================================================

    /**
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs par champ (vide = succès)
     */
    public function register(array $post): array
    {
        // Workshop 7.4 : le jeton CSRF est vérifié au tout début de register()
        // (index.php le vérifie aussi pour TOUS les formulaires POST : double protection).
        if (!self::verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Jeton de sécurité invalide ou expiré. Veuillez réessayer.'];
        }

        $illisibles = self::illisibles($post, ['prenom', 'nom', 'email', 'telephone', 'id_zone', 'password', 'password_confirm', 'terms']);
        if ($illisibles !== []) {
            return $illisibles;
        }
        $errors = $this->validate($post, [
            'prenom'           => 'required|name',
            'nom'              => 'required|name',
            'email'            => 'required|email',
            'telephone'        => 'phone',
            'id_zone'          => 'required|int',
            'password'         => 'required|password',
            'password_confirm' => 'required|match:password',
            'terms'            => 'accepted',
        ]);

        $idZone = (int) ($post['id_zone'] ?? 0);
        // Un gouvernorat, pas une délégation ; même message que le formulaire
        $gouvernorats = array_map(fn ($zone) => $zone->getIdZone(), (new ZoneController())->getGouvernorats());
        if (isset($errors['id_zone']) || !in_array($idZone, $gouvernorats, true)) {
            $errors['id_zone'] = 'Veuillez choisir votre gouvernorat.';
        }
        if (isset($errors['terms'])) {
            $errors['terms'] = "Veuillez accepter les conditions d'utilisation.";
        }
        if (isset($errors['password_confirm']) && $errors['password_confirm'] === 'Les deux valeurs ne correspondent pas.') {
            $errors['password_confirm'] = 'Les mots de passe ne correspondent pas.';
        }

        $email = mb_strtolower(trim((string) ($post['email'] ?? '')));
        if (!isset($errors['email']) && $this->findByEmail($email) !== null) {
            $errors['email'] = self::EMAIL_EN_DOUBLE;
        }
        if ($errors !== []) {
            return $errors;
        }

        $telephone = preg_replace('/[\s.-]/u', '', trim((string) ($post['telephone'] ?? ''))) ?: null;

        $user = new UserModel();
        $user->setNom(trim((string) $post['nom']));
        $user->setPrenom(trim((string) $post['prenom']));
        $user->setEmail($email);
        $user->setTelephone($telephone);
        $user->setMotDePasse(password_hash((string) $post['password'], PASSWORD_DEFAULT)); // bcrypt + sel automatique
        $user->setRole('citoyen');      // rôle FORCÉ : un visiteur ne peut jamais se créer un compte admin
        $user->setStatutCompte('actif');
        $user->setIdZone($idZone);

        try {
            $this->insertUser($user);
        } catch (PDOException $e) {
            // Deux inscriptions au même moment : la clé uq_utilisateur_email refuse la seconde
            if (($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'uq_utilisateur_email')) {
                return ['email' => self::EMAIL_EN_DOUBLE];
            }
            throw $e;
        }
        return [];
    }

    // ==============================================================
    // CONNEXION / DÉCONNEXION
    // ==============================================================

    /**
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs (vide = succès)
     */
    public function login(array $post): array
    {
        // Workshop 7.4 : vérification du jeton CSRF au tout début de login()
        if (!self::verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Jeton de sécurité invalide ou expiré. Veuillez réessayer.'];
        }

        $illisibles = self::illisibles($post, ['email', 'password']);
        if ($illisibles !== []) {
            return $illisibles;
        }
        $errors = $this->validate($post, ['email' => 'required|email', 'password' => 'required']);
        if ($errors !== []) {
            // Champ vide : même message que le formulaire
            foreach (['email' => 'Veuillez saisir votre adresse e-mail.', 'password' => 'Veuillez saisir votre mot de passe.'] as $champ => $message) {
                if (isset($errors[$champ]) && trim($post[$champ] ?? '') === '') {
                    $errors[$champ] = $message;
                }
            }
            return $errors;
        }

        // Anti force brute : blocage temporaire après plusieurs échecs (par e-mail ET par adresse IP).
        // Vérifié AVANT le mot de passe : même le bon mot de passe est refusé pendant le blocage.
        $emailHash = hash('sha256', mb_strtolower(trim((string) $post['email'])));
        $attente = $this->secondesDeBlocage($emailHash);
        if ($attente > 0) {
            $minutes = (int) ceil($attente / 60);
            return ['form' => 'Trop de tentatives. Réessayez dans ' . ($attente < 60 ? $attente . ' secondes' : $minutes . ' minute' . ($minutes > 1 ? 's' : '')) . '.'];
        }

        $user = $this->findByEmail((string) $post['email']);

        // Message volontairement générique : on ne révèle jamais si l'e-mail existe
        if ($user === null || !password_verify((string) $post['password'], $user->getMotDePasse())) {
            $this->noterEchec($emailHash);
            return ['form' => 'Adresse e-mail ou mot de passe incorrect.'];
        }

        if ($user->getStatutCompte() !== 'actif') {
            return ['form' => "Votre compte est suspendu. Contactez l'administration de WASLA."];
        }

        $this->ouvrirSession($user, $emailHash, 'mot_de_passe');
        return [];
    }

    /**
     * Connexion par reconnaissance faciale : e-mail + descripteur du visage (calculé par face-api.js).
     * Mêmes protections que login() : jeton CSRF, blocage après plusieurs échecs (compteur commun
     * avec le mot de passe), message générique, compte actif, nouvel identifiant de session.
     *
     * @param array<string, mixed> $post  email, descripteur (JSON de 128 nombres)
     * @return array<string, string> erreurs (vide = succès)
     */
    public function loginVisage(array $post): array
    {
        if (!self::verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Jeton de sécurité invalide ou expiré. Rechargez la page.'];
        }
        $illisibles = self::illisibles($post, ['email']);
        if ($illisibles !== []) {
            return $illisibles;
        }
        $errors = $this->validate($post, ['email' => 'required|email']);
        if ($errors !== []) {
            if (trim((string) ($post['email'] ?? '')) === '') {
                $errors['email'] = 'Saisissez votre adresse e-mail, puis regardez la caméra.';
            }
            return $errors;
        }
        $descripteur = VisageController::lireDescripteur($post['descripteur'] ?? null);
        if ($descripteur === null) {
            return ['form' => 'Aucun visage exploitable. Placez-vous bien en face de la caméra et réessayez.'];
        }

        $emailHash = hash('sha256', mb_strtolower(trim((string) $post['email'])));
        $attente = $this->secondesDeBlocage($emailHash);
        if ($attente > 0) {
            $minutes = (int) ceil($attente / 60);
            return ['form' => 'Trop de tentatives. Réessayez dans ' . ($attente < 60 ? $attente . ' secondes' : $minutes . ' minute' . ($minutes > 1 ? 's' : '')) . '.'];
        }

        $user = $this->findByEmail((string) $post['email']);
        $enregistre = $user !== null ? (new VisageController())->descripteurDe($user->getIdUtilisateur()) : null;

        // Message générique : on ne révèle ni si l'e-mail existe, ni si la reconnaissance faciale est activée
        if ($enregistre === null || VisageController::distance($descripteur, $enregistre) > VisageController::SEUIL) {
            $this->noterEchec($emailHash);
            return ['form' => 'Visage non reconnu pour cette adresse e-mail. Réessayez ou utilisez votre mot de passe.'];
        }
        if ($user->getStatutCompte() !== 'actif') {
            return ['form' => "Votre compte est suspendu. Contactez l'administration de WASLA."];
        }

        $this->ouvrirSession($user, $emailHash, 'visage');
        return [];
    }

    /**
     * Connexion réussie : session neuve et informations du compte.
     * Public pour la connexion par QR Code (QrLoginController), qui l'appelle seulement après la
     * confirmation explicite sur un appareil déjà connecté. $emailHash est null dans ce cas
     * (aucun échec de connexion à effacer : aucun mot de passe n'a été saisi).
     *
     * @param string $methode mot_de_passe | visage | qr_code (affichée dans « Appareils connectés »)
     */
    public function ouvrirSession(UserModel $user, ?string $emailHash, string $methode = 'mot_de_passe'): void
    {
        // Nouvel identifiant de session : protection contre la fixation de session
        session_regenerate_id(true);
        unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
        if ($emailHash !== null) {
            $this->effacerEchecs($emailHash);
        }
        $_SESSION['user_id'] = $user->getIdUtilisateur();
        $_SESSION['prenom'] = $user->getPrenom();
        $_SESSION['role'] = $user->getRole();
        $_SESSION['login_time'] = time();        // début de la session authentifiée
        $_SESSION['mdp_empreinte'] = hash('sha256', $user->getMotDePasse());
        $_SESSION['last_activity'] = time();

        $stmt = $this->db->prepare('UPDATE utilisateur SET derniere_connexion = NOW() WHERE id_utilisateur = :id');
        $stmt->execute(['id' => $user->getIdUtilisateur()]);

        // Appareil enregistré pour « Appareils connectés » (et la déconnexion à distance), si les tables existent
        $appareils = new DeviceController();
        if ($appareils->disponible()) {
            $appareils->register($user, $methode);
        }

        self::$loaded = false; // currentUser() relira le compte
    }

    // ==============================================================
    // ANTI FORCE BRUTE (table tentative_connexion)
    // ==============================================================

    /** Adresse IP du visiteur (jamais X-Forwarded-For, que n'importe qui peut inventer). */
    private static function adresseIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
    }

    /**
     * Secondes restantes avant de pouvoir réessayer (0 = pas de blocage).
     * Bloqué si 5 échecs pour cet e-mail, ou 20 depuis cette IP, dans les 15 dernières minutes ;
     * le blocage dure jusqu'à 15 minutes après le 5e (ou 20e) échec le plus récent.
     */
    private function secondesDeBlocage(string $emailHash): int
    {
        try {
            $attente = 0;
            foreach ([['email_hash', $emailHash, self::MAX_LOGIN_ATTEMPTS], ['adresse_ip', self::adresseIp(), self::MAX_LOGIN_ATTEMPTS_IP]] as [$colonne, $valeur, $max]) {
                // $colonne vient de la liste ci-dessus (jamais de l'utilisateur) ; $valeur et $max sont liés
                $stmt = $this->db->prepare(
                    "SELECT UNIX_TIMESTAMP(date_tentative) FROM tentative_connexion
                     WHERE $colonne = :valeur AND date_tentative > NOW() - INTERVAL :fenetre SECOND
                     ORDER BY date_tentative DESC LIMIT 1 OFFSET :rang"
                );
                $stmt->bindValue(':valeur', $valeur);
                $stmt->bindValue(':fenetre', self::LOGIN_WINDOW, PDO::PARAM_INT);
                $stmt->bindValue(':rang', $max - 1, PDO::PARAM_INT);
                $stmt->execute();
                $date = $stmt->fetchColumn();
                if ($date !== false) {
                    $attente = max($attente, (int) $date + self::LOGIN_WINDOW - time());
                }
            }
            return max(0, $attente);
        } catch (PDOException $e) {
            // Table absente (base pas encore réimportée) : ancien blocage en session
            $lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);
            return max(0, $lockedUntil - time());
        }
    }

    private function noterEchec(string $emailHash): void
    {
        try {
            $stmt = $this->db->prepare('INSERT INTO tentative_connexion (email_hash, adresse_ip) VALUES (:email, :ip)');
            $stmt->execute(['email' => $emailHash, 'ip' => self::adresseIp()]);
            // Ménage : on ne garde pas les échecs de plus d'un jour
            $this->db->exec('DELETE FROM tentative_connexion WHERE date_tentative < NOW() - INTERVAL 1 DAY');
        } catch (PDOException $e) {
            $_SESSION['login_attempts'] = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
            if ($_SESSION['login_attempts'] >= self::MAX_LOGIN_ATTEMPTS) {
                $_SESSION['login_locked_until'] = time() + self::LOCK_SECONDS;
                $_SESSION['login_attempts'] = 0;
            }
        }
    }

    /** Connexion réussie : les échecs de CET e-mail sont oubliés (ceux de l'IP restent). */
    private function effacerEchecs(string $emailHash): void
    {
        try {
            $stmt = $this->db->prepare('DELETE FROM tentative_connexion WHERE email_hash = :email');
            $stmt->execute(['email' => $emailHash]);
        } catch (PDOException $e) {
            // table absente : rien à effacer
        }
    }

    public function logout(): void
    {
        $appareils = new DeviceController();
        if ($appareils->disponible()) {
            $appareils->revokeCurrent();   // l'appareil disparaît de « Appareils connectés »
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        self::$current = null;
        self::$loaded = true;
    }

    /** Espace d'arrivée selon le rôle : Back Office pour admin/STEG/SONEDE, espace personnel sinon. */
    public static function homeFor(UserModel $user): string
    {
        return self::isBackOffice($user) ? 'dashboard' : 'mon-compte';
    }

    // ==============================================================
    // DONNÉES DU TABLEAU DE BORD (Back Office)
    // ==============================================================

    public function countAllUsers(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM utilisateur')->fetchColumn();
    }

    /** @return array<string, int> rôle => nombre de comptes (tous les rôles, même à 0) */
    public function countByRole(): array
    {
        $counts = array_fill_keys(UserModel::ROLES, 0);
        foreach ($this->db->query('SELECT role, COUNT(*) AS n FROM utilisateur GROUP BY role') as $row) {
            $counts[$row['role']] = (int) $row['n'];
        }
        return $counts;
    }

    /** @return UserModel[] tous les comptes (tableau du Back Office, comme admin_space du workshop) */
    public function getAllUsers(): array
    {
        $stmt = $this->db->query(
            'SELECT u.*, z.nom_zone FROM utilisateur u
             LEFT JOIN zone z ON z.id_zone = u.id_zone
             ORDER BY u.date_inscription DESC, u.id_utilisateur DESC'
        );
        return array_map(fn (array $row) => UserModel::fromArray($row), $stmt->fetchAll());
    }
}
