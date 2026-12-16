<?php
/**
 * controllers/DeviceController.php
 * « Appareils connectés » (module commun, tous les rôles) : chaque session connectée est un appareil.
 *
 * Principe :
 *   - à la connexion (mot de passe, visage ou QR Code), AuthController::ouvrirSession() appelle register() :
 *     un jeton d'appareil aléatoire est gardé dans $_SESSION['device_token'] ; seul son hachage SHA-256 est en base ;
 *   - à CHAQUE requête, AuthController::currentUser() appelle isSessionValid() : si la ligne a été
 *     révoquée (bouton « Déconnecter » depuis un autre appareil), la session est fermée immédiatement ;
 *   - quand CETTE session change le mot de passe (Mon espace, profil entreprise ou fournisseur…), les autres
 *     appareils sont révoqués (voir syncMotDePasse()) : aucun contrôleur de module n'a besoin d'être modifié ;
 *   - à la déconnexion, revokeCurrent() marque la ligne comme révoquée.
 *
 * Si les tables appareil_session / connexion_qr n'existent pas encore (base pas réimportée, ou
 * database/commun-qr-appareils.sql pas encore exécuté), disponible() renvoie false : AuthController
 * n'enregistre ni ne contrôle aucun appareil et ne déconnecte personne ; Mon espace masque la section.
 *
 * Toutes les requêtes sont préparées (PDO) ; un utilisateur ne peut agir que sur SES appareils.
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/AppareilSessionModel.php';

class DeviceController extends Controller
{
    /** Clé de session du jeton d'appareil. */
    private const SESSION_KEY = 'device_token';

    /** Empreinte du mot de passe connue de l'appareil (comparée à $_SESSION['mdp_empreinte'] d'AuthController). */
    private const MDP_KEY = 'device_mdp';

    /** Méthodes de connexion enregistrées (ENUM appareil_session.methode). */
    public const METHODES = ['mot_de_passe' => 'par mot de passe', 'visage' => 'par reconnaissance faciale', 'qr_code' => 'par QR Code'];

    /** derniere_activite n'est réécrite qu'une fois par minute au plus (une requête légère par page). */
    private const ACTIVITY_REFRESH = 60;

    /** Résultat de disponible(), calculé une seule fois par requête. */
    private static ?bool $disponible = null;

    /**
     * Les tables appareil_session et connexion_qr existent-elles ?
     * Même principe que VisageController::disponible() : base pas encore à jour = fonctionnalité
     * indisponible, sans erreur et sans déconnecter personne.
     */
    public function disponible(): bool
    {
        if (self::$disponible === null) {
            try {
                $this->db->query('SELECT 1 FROM appareil_session LIMIT 1');
                $this->db->query('SELECT 1 FROM connexion_qr LIMIT 1');
                self::$disponible = true;
            } catch (PDOException $e) {
                self::$disponible = false;
            }
        }
        return self::$disponible;
    }

    // ==============================================================
    // INFORMATIONS SUR L'APPAREIL (lues dans l'en-tête User-Agent)
    // ==============================================================

    /**
     * Type d'appareil, navigateur et système déduits du User-Agent (indicatif : cet en-tête est déclaratif).
     *
     * @return array{type: string, navigateur: string, systeme: string}
     */
    public static function describe(?string $userAgent = null): array
    {
        $ua = (string) ($userAgent ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''));

        $type = 'ordinateur';
        if (preg_match('/iPad|Tablet|PlayBook|Silk|(Android(?!.*Mobile))/i', $ua)) {
            $type = 'tablette';
        } elseif (preg_match('/Mobi|iPhone|iPod|Android|Windows Phone/i', $ua)) {
            $type = 'mobile';
        }

        $navigateur = match (true) {
            (bool) preg_match('/Edg(e|A|iOS)?\//', $ua)          => 'Microsoft Edge',
            (bool) preg_match('/OPR\/|Opera/', $ua)              => 'Opera',
            (bool) preg_match('/SamsungBrowser\//', $ua)         => 'Samsung Internet',
            (bool) preg_match('/Firefox\/|FxiOS\//', $ua)        => 'Firefox',
            (bool) preg_match('/Chrome\/|CriOS\//', $ua)         => 'Chrome',
            (bool) preg_match('/Safari\//', $ua)                 => 'Safari',
            default                                              => 'Navigateur inconnu',
        };

        $systeme = match (true) {
            (bool) preg_match('/Windows NT/', $ua)               => 'Windows',
            (bool) preg_match('/Android/', $ua)                  => 'Android',
            (bool) preg_match('/iPhone|iPad|iPod/', $ua)         => 'iOS',
            (bool) preg_match('/Mac OS X|Macintosh/', $ua)       => 'macOS',
            (bool) preg_match('/CrOS/', $ua)                     => 'ChromeOS',
            (bool) preg_match('/Linux/', $ua)                    => 'Linux',
            default                                              => 'Système inconnu',
        };

        return ['type' => $type, 'navigateur' => $navigateur, 'systeme' => $systeme];
    }

    /** Adresse IP du client (REMOTE_ADDR uniquement : X-Forwarded-For peut être falsifié). */
    public static function clientIp(): ?string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    /** Libellé lisible d'un type d'appareil. */
    public static function typeLabel(string $type): string
    {
        return ['ordinateur' => 'Ordinateur', 'mobile' => 'Téléphone', 'tablette' => 'Tablette'][$type] ?? 'Appareil';
    }

    // ==============================================================
    // CYCLE DE VIE D'UNE SESSION
    // ==============================================================

    /** Enregistre la session courante comme appareil connecté (appelé juste après session_regenerate_id). */
    public function register(UserModel $user, string $methode = 'mot_de_passe'): void
    {
        $token = bin2hex(random_bytes(32));
        $info = self::describe();
        $now = date('Y-m-d H:i:s');

        $stmt = $this->db->prepare(
            'INSERT INTO appareil_session
                (id_utilisateur, jeton_hash, type_appareil, navigateur, systeme, ip, methode, date_connexion, derniere_activite)
             VALUES (:id, :hash, :type, :nav, :sys, :ip, :methode, :now, :now2)'
        );
        $stmt->execute([
            'id'      => $user->getIdUtilisateur(),
            'hash'    => hash('sha256', $token),
            'type'    => $info['type'],
            'nav'     => $info['navigateur'],
            'sys'     => $info['systeme'],
            'ip'      => self::clientIp(),
            'methode' => isset(self::METHODES[$methode]) ? $methode : 'mot_de_passe',
            'now'     => $now,
            'now2'    => $now,
        ]);
        $_SESSION[self::SESSION_KEY] = $token;
        $_SESSION[self::MDP_KEY] = (string) ($_SESSION['mdp_empreinte'] ?? '');
    }

    /**
     * true si la session courante est toujours autorisée pour $user.
     * Une session ouverte AVANT l'arrivée de cette fonctionnalité (sans jeton) est enregistrée à la volée,
     * pour ne déconnecter personne lors de la mise en ligne.
     */
    public function isSessionValid(UserModel $user): bool
    {
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($token) || $token === '') {
            $this->register($user, 'mot_de_passe');
            return true;
        }
        $this->syncMotDePasse($user);

        $stmt = $this->db->prepare(
            'SELECT id_appareil, derniere_activite FROM appareil_session
             WHERE jeton_hash = :hash AND id_utilisateur = :id AND date_revocation IS NULL LIMIT 1'
        );
        $stmt->execute(['hash' => hash('sha256', $token), 'id' => $user->getIdUtilisateur()]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;   // appareil révoqué (ou jeton inconnu) : la session doit être fermée
        }

        if (strtotime((string) $row['derniere_activite']) < time() - self::ACTIVITY_REFRESH) {
            $upd = $this->db->prepare('UPDATE appareil_session SET derniere_activite = :now, ip = :ip WHERE id_appareil = :id');
            $upd->execute(['now' => date('Y-m-d H:i:s'), 'ip' => self::clientIp(), 'id' => (int) $row['id_appareil']]);
        }
        return true;
    }

    /**
     * AuthController::currentUser() a déjà vérifié que $_SESSION['mdp_empreinte'] correspond au mot de passe
     * en base. Si elle diffère de celle que l'appareil connaissait, c'est CETTE session qui vient de changer le
     * mot de passe (les modules réécrivent mdp_empreinte) : les autres appareils sont déconnectés.
     * (Les autres sessions, elles, sont déjà fermées par AuthController::motDePasseChange().)
     */
    private function syncMotDePasse(UserModel $user): void
    {
        $empreinte = (string) ($_SESSION['mdp_empreinte'] ?? '');
        $connue = $_SESSION[self::MDP_KEY] ?? null;
        if (is_string($connue) && $connue !== '' && !hash_equals($connue, $empreinte)) {
            $this->revokeOthers($user->getIdUtilisateur());
        }
        $_SESSION[self::MDP_KEY] = $empreinte;
    }

    /** Marque l'appareil courant comme révoqué (déconnexion). */
    public function revokeCurrent(): void
    {
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($token) || $token === '') {
            return;
        }
        $stmt = $this->db->prepare(
            'UPDATE appareil_session SET date_revocation = :now WHERE jeton_hash = :hash AND date_revocation IS NULL'
        );
        $stmt->execute(['now' => date('Y-m-d H:i:s'), 'hash' => hash('sha256', $token)]);
    }

    // ==============================================================
    // « APPAREILS CONNECTÉS » (Mon espace)
    // ==============================================================

    /**
     * Appareils actifs d'un compte : non révoqués et actifs depuis moins que la durée de vie d'une session
     * (au-delà, index.php a déjà fermé la session pour inactivité). L'appareil courant est en tête.
     *
     * @return AppareilSessionModel[]
     */
    public function listActive(int $idUtilisateur): array
    {
        $lifetime = defined('SESSION_LIFETIME') ? (int) SESSION_LIFETIME : 1800;
        $stmt = $this->db->prepare(
            'SELECT * FROM appareil_session
             WHERE id_utilisateur = :id AND date_revocation IS NULL AND derniere_activite > :depuis
             ORDER BY derniere_activite DESC, id_appareil DESC'
        );
        $stmt->execute(['id' => $idUtilisateur, 'depuis' => date('Y-m-d H:i:s', time() - $lifetime)]);

        $currentHash = is_string($_SESSION[self::SESSION_KEY] ?? null) ? hash('sha256', $_SESSION[self::SESSION_KEY]) : '';
        $devices = [];
        foreach ($stmt->fetchAll() as $row) {
            $device = AppareilSessionModel::fromArray($row);
            $device->setCourant(hash_equals((string) $row['jeton_hash'], $currentHash));
            $devices[] = $device;
        }
        usort($devices, fn (AppareilSessionModel $a, AppareilSessionModel $b) => (int) $b->isCourant() <=> (int) $a->isCourant());
        return $devices;
    }

    /**
     * Déconnecte à distance UN appareil du compte connecté (jamais celui d'un autre utilisateur,
     * jamais l'appareil courant : pour lui, c'est le bouton « Se déconnecter »).
     *
     * @return bool true si un appareil a été déconnecté
     */
    public function revoke(UserModel $current, int $idAppareil): bool
    {
        $currentHash = is_string($_SESSION[self::SESSION_KEY] ?? null) ? hash('sha256', $_SESSION[self::SESSION_KEY]) : '';
        $stmt = $this->db->prepare(
            'UPDATE appareil_session SET date_revocation = :now
             WHERE id_appareil = :id AND id_utilisateur = :user AND date_revocation IS NULL AND jeton_hash <> :courant'
        );
        $stmt->execute([
            'now'     => date('Y-m-d H:i:s'),
            'id'      => $idAppareil,
            'user'    => $current->getIdUtilisateur(),
            'courant' => $currentHash,
        ]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Déconnecte tous les appareils d'un compte sauf la session courante
     * (« Déconnecter tous les autres appareils », et après un changement de mot de passe).
     *
     * @return int nombre d'appareils déconnectés
     */
    public function revokeOthers(int $idUtilisateur): int
    {
        $currentHash = is_string($_SESSION[self::SESSION_KEY] ?? null) ? hash('sha256', $_SESSION[self::SESSION_KEY]) : '';
        $stmt = $this->db->prepare(
            'UPDATE appareil_session SET date_revocation = :now
             WHERE id_utilisateur = :user AND date_revocation IS NULL AND jeton_hash <> :courant'
        );
        $stmt->execute(['now' => date('Y-m-d H:i:s'), 'user' => $idUtilisateur, 'courant' => $currentHash]);
        return $stmt->rowCount();
    }
}
