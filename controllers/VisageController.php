<?php
/**
 * controllers/VisageController.php — reconnaissance faciale (commun, branche commun-reconnaissance-faciale).
 *
 * Principe :
 *   - Dans le NAVIGATEUR, face-api.js (assets/vendor/face-api) trouve le visage dans l'image de la caméra
 *     et le résume en un « descripteur » : 128 nombres. Aucune photo n'est envoyée ni stockée.
 *   - Activation (Mon espace) : le descripteur est enregistré en base après vérification du mot de passe.
 *   - Connexion : le navigateur envoie e-mail + nouveau descripteur ; le SERVEUR calcule la distance
 *     avec celui enregistré (AuthController::loginVisage). Distance < SEUIL = même personne.
 *
 * Limite assumée : sans détection du vivant, une photo nette de la personne peut tromper le système.
 * C'est pourquoi la connexion par mot de passe reste toujours disponible et l'activation est facultative.
 */

declare(strict_types=1);

class VisageController extends Controller
{
    /** Taille d'un descripteur face-api.js. */
    public const DIMENSION = 128;

    /**
     * Distance euclidienne maximale pour reconnaître la même personne.
     * face-api.js conseille 0,6 ; 0,5 est plus strict (moins de faux positifs).
     */
    public const SEUIL = 0.5;

    /**
     * Lit un descripteur reçu en JSON : exactement 128 nombres finis et raisonnables.
     * @return list<float>|null
     */
    public static function lireDescripteur(mixed $json): ?array
    {
        if (!is_string($json) || strlen($json) > 8000) {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data) || !array_is_list($data) || count($data) !== self::DIMENSION) {
            return null;
        }
        $out = [];
        foreach ($data as $n) {
            if ((!is_int($n) && !is_float($n)) || !is_finite((float) $n) || abs((float) $n) > 2) {
                return null;
            }
            $out[] = (float) $n;
        }
        return $out;
    }

    /** @param list<float> $a @param list<float> $b */
    public static function distance(array $a, array $b): float
    {
        $somme = 0.0;
        foreach ($a as $i => $x) {
            $d = $x - $b[$i];
            $somme += $d * $d;
        }
        return sqrt($somme);
    }

    /** La table existe-t-elle ? (base pas encore réimportée = fonction indisponible, sans erreur) */
    public function disponible(): bool
    {
        try {
            $this->db->query('SELECT 1 FROM visage_utilisateur LIMIT 1');
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }

    public function aUnVisage(int $idUtilisateur): bool
    {
        return $this->descripteurDe($idUtilisateur) !== null;
    }

    /** @return list<float>|null */
    public function descripteurDe(int $idUtilisateur): ?array
    {
        try {
            $stmt = $this->db->prepare('SELECT descripteur FROM visage_utilisateur WHERE id_utilisateur = :id');
            $stmt->execute(['id' => $idUtilisateur]);
            $json = $stmt->fetchColumn();
        } catch (PDOException $e) {
            return null;
        }
        return $json === false ? null : self::lireDescripteur((string) $json);
    }

    /**
     * Active (ou remplace) la reconnaissance faciale du compte connecté.
     * Le mot de passe est redemandé : quelqu'un qui trouve une session ouverte ne peut pas y enregistrer SON visage.
     *
     * @param array<string, mixed> $post  password, descripteur (JSON)
     * @return array<string, string> erreurs (vide = succès)
     */
    public function enregistrer(UserModel $user, array $post): array
    {
        $password = is_string($post['password'] ?? null) ? (string) $post['password'] : '';
        if (trim($password) === '') {
            return ['password' => 'Veuillez saisir votre mot de passe.'];
        }
        if (!password_verify($password, $user->getMotDePasse())) {
            return ['password' => 'Mot de passe incorrect.'];
        }
        $descripteur = self::lireDescripteur($post['descripteur'] ?? null);
        if ($descripteur === null) {
            return ['form' => 'Visage non reconnu. Recommencez la capture, bien en face de la caméra.'];
        }
        if (!$this->disponible()) {
            return ['form' => 'La reconnaissance faciale n\'est pas encore installée (réimportez database/wasla.sql).'];
        }
        $stmt = $this->db->prepare(
            'INSERT INTO visage_utilisateur (id_utilisateur, descripteur) VALUES (:id, :d)
             ON DUPLICATE KEY UPDATE descripteur = VALUES(descripteur), date_enregistrement = NOW()'
        );
        $stmt->execute(['id' => $user->getIdUtilisateur(), 'd' => json_encode($descripteur)]);
        return [];
    }

    public function supprimer(int $idUtilisateur): bool
    {
        try {
            $stmt = $this->db->prepare('DELETE FROM visage_utilisateur WHERE id_utilisateur = :id');
            $stmt->execute(['id' => $idUtilisateur]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }
}
