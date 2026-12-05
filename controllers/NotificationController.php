<?php
/**
 * controllers/NotificationController.php — notifications du site (commun).
 *
 * Les modules écrivent dans la table commune « notification » (titre, message, lien vers la page concernée) :
 *   - module 2 : réponse de l'agent à une réclamation (ReclamationController) ;
 *   - module 4 : réponses aux demandes d'assistance (DemandeAssistanceController).
 * Ce contrôleur les LIT pour la cloche du Front Office (partials/navbar.php + assets/js/layout.js),
 * ouvre une notification (elle passe en « lue », puis redirection vers son lien) et marque tout comme lu.
 *
 * Sécurité : chaque requête est limitée à l'utilisateur connecté (id de la SESSION, jamais du formulaire) ;
 * un lien n'est suivi que s'il reste sur le site (index.php?action=…), sinon retour à « Mon espace ».
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';

class NotificationController extends Controller
{
    /** Nombre de notifications affichées dans la cloche. */
    public const LIMITE = 8;

    /**
     * Dernières notifications de l'utilisateur (non lues d'abord, puis les plus récentes).
     * @return list<array{id: int, titre: string, message: string, lien: ?string, lue: bool, date: string}>
     */
    public function recentes(int $idUtilisateur, int $limite = self::LIMITE): array
    {
        $stmt = $this->db->prepare(
            'SELECT id_notification, titre, message, lien, est_lue, date_creation FROM notification
             WHERE id_utilisateur = :id
             ORDER BY est_lue ASC, date_creation DESC, id_notification DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':id', $idUtilisateur, PDO::PARAM_INT);
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(fn (array $r) => [
            'id'      => (int) $r['id_notification'],
            'titre'   => (string) $r['titre'],
            'message' => (string) $r['message'],
            'lien'    => $r['lien'] !== null ? (string) $r['lien'] : null,
            'lue'     => (bool) $r['est_lue'],
            'date'    => (string) $r['date_creation'],
        ], $stmt->fetchAll());
    }

    public function nombreNonLues(int $idUtilisateur): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM notification WHERE id_utilisateur = :id AND est_lue = 0');
        $stmt->execute(['id' => $idUtilisateur]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Ouvre une notification de l'utilisateur : elle passe en « lue ».
     * @return ?string lien sûr à suivre, ou null si la notification n'existe pas (ou appartient à un autre)
     */
    public function ouvrir(int $idNotification, int $idUtilisateur): ?string
    {
        $stmt = $this->db->prepare('SELECT lien FROM notification WHERE id_notification = :id AND id_utilisateur = :user');
        $stmt->execute(['id' => $idNotification, 'user' => $idUtilisateur]);
        $lien = $stmt->fetchColumn();
        if ($lien === false) {
            return null;
        }
        $stmt = $this->db->prepare('UPDATE notification SET est_lue = 1 WHERE id_notification = :id AND id_utilisateur = :user');
        $stmt->execute(['id' => $idNotification, 'user' => $idUtilisateur]);
        return self::lienSur($lien === null ? null : (string) $lien);
    }

    public function toutMarquerLu(int $idUtilisateur): int
    {
        $stmt = $this->db->prepare('UPDATE notification SET est_lue = 1 WHERE id_utilisateur = :id AND est_lue = 0');
        $stmt->execute(['id' => $idUtilisateur]);
        return $stmt->rowCount();
    }

    /**
     * Le lien enregistré n'est suivi que s'il reste sur le site : « index.php?action=… » avec des paramètres
     * simples. Tout autre lien (site extérieur, //…, javascript:…) renvoie vers « Mon espace » (pas de redirection ouverte).
     */
    public static function lienSur(?string $lien): string
    {
        $lien = (string) $lien;
        return preg_match('/^index\.php\?action=[a-z0-9-]+(&[a-z0-9_]+=[A-Za-z0-9_.%-]*)*(#[A-Za-z0-9_-]+)?\z/', $lien) === 1
            ? $lien : url('mon-compte');
    }

    /** « il y a 5 min », « il y a 2 h », « hier », « le 03/12/2026 ». */
    public static function depuis(string $date): string
    {
        $ts = strtotime($date);
        if ($ts === false) {
            return '';
        }
        $secondes = max(0, time() - $ts);
        return match (true) {
            $secondes < 60    => "à l'instant",
            $secondes < 3600  => 'il y a ' . intdiv($secondes, 60) . ' min',
            $secondes < 86400 => 'il y a ' . intdiv($secondes, 3600) . ' h',
            $secondes < 172800 => 'hier',
            default           => 'le ' . date('d/m/Y', $ts),
        };
    }

    /**
     * Données de la cloche pour assets/js/layout.js (attribut data-notifications, JSON échappé par e()).
     * @return list<array{title: string, text: string, time: string, url: string, unread: bool}>
     */
    public static function pourCloche(array $notifications): array
    {
        return array_map(fn (array $n) => [
            'title'  => $n['titre'],
            'text'   => $n['message'],
            'time'   => self::depuis($n['date']),
            'url'    => url('notification-ouvrir', ['id' => $n['id']]),
            'unread' => !$n['lue'],
        ], $notifications);
    }
}
