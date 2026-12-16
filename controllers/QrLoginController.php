<?php
/**
 * controllers/QrLoginController.php
 * « Se connecter avec QR Code » (module commun, tous les rôles) — principe de WhatsApp Web.
 *
 * Deux appareils :
 *   NOUVEL APPAREIL (pas connecté)             APPAREIL DÉJÀ CONNECTÉ (Mon espace → Appareils connectés)
 *   1. init()   : crée une demande, affiche     2. scan()     : lit le QR (caméra) ou le code court,
 *                 le QR (jeton aléatoire)                       voit les infos du nouvel appareil
 *   4. status() : interroge toutes les 2 s ;    3. decide()   : CONFIRME ou REFUSE (obligatoire :
 *                 si « confirmé », la session                    un scan seul ne connecte personne)
 *                 s'ouvre sur CET appareil
 *
 * Sécurité :
 *   - le QR ne contient que « WASLA-QR:<jeton> » : 256 bits aléatoires (random_bytes), jamais de mot de
 *     passe ni d'identifiant de session ; en base, seuls les HACHAGES du jeton, du code court et du
 *     secret du demandeur sont stockés ;
 *   - la session ne s'ouvre que dans le navigateur qui a créé la demande (secret gardé dans SA session) :
 *     un QR photographié ne sert à rien ailleurs ;
 *   - expiration courte (60 s, puis 2 min après le scan), une seule utilisation (UPDATE conditionnel),
 *     limitation des demandes et des codes erronés, jeton CSRF sur chaque POST (index.php + ici).
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/DeviceController.php';
require_once __DIR__ . '/../models/ConnexionQrModel.php';

class QrLoginController extends Controller
{
    /** Durée de vie d'un QR Code non scanné, puis délai pour confirmer après le scan, puis pour se connecter. */
    public const QR_TTL = 60;
    private const CONFIRM_TTL = 120;
    private const LOGIN_TTL = 60;

    /** Préfixe du contenu du QR Code (ce n'est pas une URL : un appareil photo ne peut pas ouvrir de lien piégé). */
    public const PAYLOAD_PREFIX = 'WASLA-QR:';

    /** Code court de secours : 8 caractères sans ambiguïté (pas de 0/O, 1/I/L). */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const CODE_LENGTH = 8;

    /** Limites : 10 QR par session et par 10 minutes ; 5 codes erronés → 60 s de blocage. */
    private const MAX_INIT = 10;
    private const INIT_WINDOW = 600;
    private const MAX_SCAN_FAILS = 5;
    private const SCAN_LOCK = 60;

    public const INVALID_MESSAGE = 'QR Code invalide ou expiré. Demandez un nouveau QR Code sur le nouvel appareil.';

    // ==============================================================
    // 1. NOUVEL APPAREIL : création de la demande
    // ==============================================================

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed> réponse JSON
     */
    public function init(array $post): array
    {
        if (!AuthController::verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['ok' => false, 'message' => 'Jeton de sécurité invalide ou expiré. Rechargez la page.'];
        }

        $now = time();
        $recent = array_values(array_filter(
            (array) ($_SESSION['qr_init_times'] ?? []),
            fn ($t) => is_int($t) && $t > $now - self::INIT_WINDOW
        ));
        if (count($recent) >= self::MAX_INIT) {
            $wait = (int) ceil(($recent[0] + self::INIT_WINDOW - $now) / 60);
            $_SESSION['qr_init_times'] = $recent;
            return ['ok' => false, 'message' => 'Trop de QR Codes demandés. Réessayez dans ' . $wait . ' minute' . ($wait > 1 ? 's' : '') . '.'];
        }
        $recent[] = $now;
        $_SESSION['qr_init_times'] = $recent;

        // Secret propre à CE navigateur : seule la session qui l'a peut récupérer la connexion
        if (!is_string($_SESSION['qr_secret'] ?? null)) {
            $_SESSION['qr_secret'] = bin2hex(random_bytes(32));
        }
        $demandeurHash = hash('sha256', $_SESSION['qr_secret']);
        $nowSql = date('Y-m-d H:i:s', $now);

        // Une seule demande vivante par navigateur ; ménage des demandes de plus d'un jour
        $stmt = $this->db->prepare(
            "UPDATE connexion_qr SET statut = 'expire'
             WHERE demandeur_hash = :d AND statut IN ('en_attente', 'scanne', 'confirme')"
        );
        $stmt->execute(['d' => $demandeurHash]);
        $stmt = $this->db->prepare('DELETE FROM connexion_qr WHERE date_creation < :limite');
        $stmt->execute(['limite' => date('Y-m-d H:i:s', $now - 86400)]);

        $info = DeviceController::describe();
        for ($attempt = 0; ; $attempt++) {
            $token = bin2hex(random_bytes(32));
            $code = $this->randomCode();
            try {
                $stmt = $this->db->prepare(
                    'INSERT INTO connexion_qr
                        (token_hash, code_hash, demandeur_hash, type_appareil, navigateur, systeme, ip, date_creation, date_expiration)
                     VALUES (:t, :c, :d, :type, :nav, :sys, :ip, :creation, :expiration)'
                );
                $stmt->execute([
                    't' => hash('sha256', $token), 'c' => hash('sha256', $code), 'd' => $demandeurHash,
                    'type' => $info['type'], 'nav' => $info['navigateur'], 'sys' => $info['systeme'],
                    'ip' => DeviceController::clientIp(), 'creation' => $nowSql,
                    'expiration' => date('Y-m-d H:i:s', $now + self::QR_TTL),
                ]);
                break;
            } catch (PDOException $e) {
                // Code court déjà pris (doublon UNIQUE, extrêmement rare) : on en tire un autre
                if ($attempt >= 3 || ($e->errorInfo[1] ?? 0) !== 1062) {
                    error_log('[WASLA QR] ' . $e->getMessage());
                    return ['ok' => false, 'message' => 'Impossible de créer le QR Code. Réessayez.'];
                }
            }
        }
        $_SESSION['qr_request_id'] = (int) $this->db->lastInsertId();

        return [
            'ok'         => true,
            'payload'    => self::PAYLOAD_PREFIX . $token,
            'code'       => substr($code, 0, 4) . '-' . substr($code, 4),
            'expires_in' => self::QR_TTL,
        ];
    }

    /** Valeur texte d'un champ ; "" si absent ou envoyé sous forme de liste (pas d'avertissement « Array »). */
    private static function texte(array $post, string $key): string
    {
        return is_string($post[$key] ?? null) ? $post[$key] : '';
    }

    private function randomCode(): string
    {
        $code = '';
        $max = strlen(self::CODE_ALPHABET) - 1;
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, $max)];
        }
        return $code;
    }

    // ==============================================================
    // 4. NOUVEL APPAREIL : suivi de la demande (et connexion si confirmée)
    // ==============================================================

    /** @return array<string, mixed> réponse JSON : statut, secondes restantes, redirection si connecté */
    public function status(): array
    {
        $request = $this->ownRequest();
        if ($request === null) {
            return ['ok' => true, 'statut' => 'aucun'];
        }

        $now = time();
        $expiresIn = max(0, strtotime($request->getDateExpiration()) - $now);
        $statut = $request->getStatut();

        if (in_array($statut, ['en_attente', 'scanne', 'confirme'], true) && $expiresIn === 0) {
            $this->setStatus($request->getIdConnexionQr(), 'expire', $statut);
            return ['ok' => true, 'statut' => 'expire', 'expires_in' => 0];
        }

        if ($statut === 'confirme') {
            return $this->completeLogin($request);
        }

        return ['ok' => true, 'statut' => $statut, 'expires_in' => $expiresIn];
    }

    /** Ouvre la session sur le nouvel appareil, une seule fois, si la demande est bien confirmée. */
    private function completeLogin(ConnexionQrModel $request): array
    {
        $nowSql = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            "UPDATE connexion_qr SET statut = 'utilise', date_utilisation = :now
             WHERE id_connexion_qr = :id AND statut = 'confirme' AND date_expiration > :now2"
        );
        $stmt->execute(['now' => $nowSql, 'now2' => $nowSql, 'id' => $request->getIdConnexionQr()]);
        if ($stmt->rowCount() !== 1) {
            return ['ok' => true, 'statut' => 'expire', 'expires_in' => 0];
        }

        $auth = new AuthController();
        $user = $request->getIdUtilisateur() !== null ? $auth->findById($request->getIdUtilisateur()) : null;
        if ($user === null || $user->getStatutCompte() !== 'actif') {
            return ['ok' => true, 'statut' => 'refuse', 'expires_in' => 0];
        }

        unset($_SESSION['qr_request_id'], $_SESSION['qr_secret'], $_SESSION['qr_init_times']);
        // Même ouverture de session que le mot de passe ou le visage (session_regenerate_id, appareil enregistré)
        $auth->ouvrirSession($user, null, 'qr_code');
        AuthController::flash('success', 'Connexion par QR Code réussie. Bienvenue, ' . $user->getPrenom() . ' !');

        return ['ok' => true, 'statut' => 'connecte', 'redirect' => url(AuthController::homeFor($user))];
    }

    /** Demande créée par CE navigateur (identifiant ET secret de la session), sinon null. */
    private function ownRequest(): ?ConnexionQrModel
    {
        $id = (int) ($_SESSION['qr_request_id'] ?? 0);
        $secret = $_SESSION['qr_secret'] ?? null;
        if ($id <= 0 || !is_string($secret)) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT * FROM connexion_qr WHERE id_connexion_qr = :id AND demandeur_hash = :d LIMIT 1');
        $stmt->execute(['id' => $id, 'd' => hash('sha256', $secret)]);
        $row = $stmt->fetch();
        return $row ? ConnexionQrModel::fromArray($row) : null;
    }

    private function setStatus(int $id, string $statut, string $from): void
    {
        $stmt = $this->db->prepare('UPDATE connexion_qr SET statut = :s WHERE id_connexion_qr = :id AND statut = :from');
        $stmt->execute(['s' => $statut, 'id' => $id, 'from' => $from]);
    }

    // ==============================================================
    // 2. APPAREIL CONNECTÉ : lecture du QR Code (ou du code court)
    // ==============================================================

    /**
     * @param array<string, mixed> $post qr (contenu lu par la caméra) ou code (8 caractères), csrf_token
     * @return array<string, mixed> réponse JSON (infos du nouvel appareil si OK)
     */
    public function scan(UserModel $current, array $post): array
    {
        if (!AuthController::verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['ok' => false, 'message' => 'Jeton de sécurité invalide ou expiré. Rechargez la page.'];
        }
        $lockedUntil = (int) ($_SESSION['qr_scan_locked_until'] ?? 0);
        if ($lockedUntil > time()) {
            return ['ok' => false, 'message' => 'Trop de tentatives. Réessayez dans ' . ($lockedUntil - time()) . ' secondes.'];
        }

        $qr = trim(self::texte($post, 'qr'));
        $code = strtoupper((string) preg_replace('/[\s-]/', '', self::texte($post, 'code')));
        $column = null;
        $hash = '';
        if ($qr !== '') {
            if (preg_match('/^' . preg_quote(self::PAYLOAD_PREFIX, '/') . '([a-f0-9]{64})$/', $qr, $m)) {
                [$column, $hash] = ['token_hash', hash('sha256', $m[1])];
            }
        } elseif ($code !== '') {
            if (preg_match('/^[' . self::CODE_ALPHABET . ']{' . self::CODE_LENGTH . '}$/', $code)) {
                [$column, $hash] = ['code_hash', hash('sha256', $code)];
            }
        } else {
            return ['ok' => false, 'message' => 'Scannez le QR Code ou saisissez le code affiché sous le QR Code.'];
        }

        $request = null;
        if ($column !== null) {
            $stmt = $this->db->prepare(
                "SELECT * FROM connexion_qr WHERE $column = :h AND statut = 'en_attente' AND date_expiration > :now LIMIT 1"
            );
            $stmt->execute(['h' => $hash, 'now' => date('Y-m-d H:i:s')]);
            $row = $stmt->fetch();
            $request = $row ? ConnexionQrModel::fromArray($row) : null;
        }
        if ($request === null) {
            return $this->scanFailed();
        }

        // Le QR affiché par CE navigateur ne peut pas être validé par lui-même
        $ownSecret = $_SESSION['qr_secret'] ?? null;
        if (is_string($ownSecret) && (int) ($_SESSION['qr_request_id'] ?? 0) === $request->getIdConnexionQr()) {
            return ['ok' => false, 'message' => 'Ce QR Code est affiché sur cet appareil : scannez-le depuis un autre appareil.'];
        }

        $nowSql = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            "UPDATE connexion_qr SET statut = 'scanne', id_utilisateur = :user, date_scan = :now, date_expiration = :exp
             WHERE id_connexion_qr = :id AND statut = 'en_attente' AND date_expiration > :now2"
        );
        $stmt->execute([
            'user' => $current->getIdUtilisateur(), 'now' => $nowSql, 'now2' => $nowSql,
            'exp' => date('Y-m-d H:i:s', time() + self::CONFIRM_TTL), 'id' => $request->getIdConnexionQr(),
        ]);
        if ($stmt->rowCount() !== 1) {
            return $this->scanFailed();
        }

        unset($_SESSION['qr_scan_fails']);
        $_SESSION['qr_scanned_id'] = $request->getIdConnexionQr();

        return [
            'ok'      => true,
            'id'      => $request->getIdConnexionQr(),
            'appareil' => [
                'type'       => DeviceController::typeLabel($request->getTypeAppareil()),
                'navigateur' => $request->getNavigateur(),
                'systeme'    => $request->getSysteme(),
                'ip'         => $request->getIp() ?? 'inconnue',
                'heure'      => date('H:i', strtotime($request->getDateCreation())),
            ],
            'expires_in' => self::CONFIRM_TTL,
        ];
    }

    private function scanFailed(): array
    {
        $_SESSION['qr_scan_fails'] = (int) ($_SESSION['qr_scan_fails'] ?? 0) + 1;
        if ($_SESSION['qr_scan_fails'] >= self::MAX_SCAN_FAILS) {
            $_SESSION['qr_scan_locked_until'] = time() + self::SCAN_LOCK;
            $_SESSION['qr_scan_fails'] = 0;
        }
        return ['ok' => false, 'message' => self::INVALID_MESSAGE];
    }

    // ==============================================================
    // 3. APPAREIL CONNECTÉ : confirmation explicite (ou refus)
    // ==============================================================

    /**
     * @param array<string, mixed> $post id (demande scannée par CETTE session), csrf_token
     * @return array<string, mixed> réponse JSON
     */
    public function decide(UserModel $current, array $post, bool $confirm): array
    {
        if (!AuthController::verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['ok' => false, 'message' => 'Jeton de sécurité invalide ou expiré. Rechargez la page.'];
        }
        $id = ctype_digit(self::texte($post, 'id')) ? (int) $post['id'] : 0;
        // Seule la session qui a scanné peut décider (et seulement pour SON compte)
        if ($id <= 0 || $id !== (int) ($_SESSION['qr_scanned_id'] ?? 0)) {
            return ['ok' => false, 'message' => self::INVALID_MESSAGE];
        }

        $nowSql = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            'UPDATE connexion_qr SET statut = :statut, date_confirmation = :now, date_expiration = :exp
             WHERE id_connexion_qr = :id AND id_utilisateur = :user AND statut = :scanne AND date_expiration > :now2'
        );
        $stmt->execute([
            'statut' => $confirm ? 'confirme' : 'refuse', 'now' => $nowSql, 'now2' => $nowSql,
            'exp'    => date('Y-m-d H:i:s', time() + ($confirm ? self::LOGIN_TTL : 0)),
            'id'     => $id, 'user' => $current->getIdUtilisateur(), 'scanne' => 'scanne',
        ]);
        unset($_SESSION['qr_scanned_id']);

        if ($stmt->rowCount() !== 1) {
            return ['ok' => false, 'message' => 'Cette demande a expiré. Demandez un nouveau QR Code sur le nouvel appareil.'];
        }
        return [
            'ok'      => true,
            'message' => $confirm
                ? 'Connexion autorisée. Le nouvel appareil va se connecter dans quelques secondes.'
                : 'Demande refusée. Le nouvel appareil ne sera pas connecté.',
        ];
    }
}
