<?php
/**
 * controllers/SignalementController.php — Module 1 (Houssem)
 * Signalements de coupure envoyés par les utilisateurs connectés (table « signalement »).
 * Le contrôle d'accès (être connecté) est fait dans la route, avant tout appel.
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/FormMessages.php';
require_once __DIR__ . '/ZoneController.php';
require_once __DIR__ . '/InterruptionController.php';
require_once __DIR__ . '/../models/SignalementModel.php';

class SignalementController extends Controller
{
    use FormMessages;

    /** Messages du formulaire « Signaler une coupure » : les mêmes dans carte.php et ici. */
    public const MESSAGES = [
        'zone'    => ['required' => 'Sélectionnez le gouvernorat.'],
        'type'    => ['required' => 'Choisissez le type de réseau.'],
        'address' => ['required' => "Indiquez l'adresse ou la zone."],
    ];

    /** Message affiché quand le signalement n'existe pas ou n'appartient pas à l'utilisateur (on ne dit pas lequel). */
    public const INTROUVABLE = 'Signalement introuvable.';
    /** Message affiché quand le Back Office a déjà traité le signalement. */
    public const DEJA_TRAITE = 'Ce signalement a déjà été traité : il ne peut plus être modifié ni supprimé.';

    /**
     * Valide puis enregistre un signalement.
     *
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs (vide = enregistré)
     */
    public function create(array $post, int $idUtilisateur): array
    {
        $errors = $this->check($post);
        if ($errors) {
            return $errors;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO signalement (id_utilisateur, id_zone, type_ressource, adresse, message)
             VALUES (:id_utilisateur, :id_zone, :type_ressource, :adresse, :message)'
        );
        $stmt->execute(['id_utilisateur' => $idUtilisateur] + $this->params($post));

        return [];
    }

    // ==============================================================
    // FRONT OFFICE : « Historique de mes signalements »
    // Le citoyen modifie ou supprime SES signalements, tant qu'ils sont
    // « en attente » et non rattachés à une interruption.
    // ==============================================================

    /** Un signalement reste modifiable tant que STEG / SONEDE ne l'a pas traité. */
    public static function isEditable(SignalementModel $signalement): bool
    {
        return $signalement->getStatut() === 'en_attente' && $signalement->getIdInterruption() === null;
    }

    /** Le signalement $id, seulement s'il appartient à $idUtilisateur (sinon null). */
    public function getMine(int $id, int $idUtilisateur): ?SignalementModel
    {
        $stmt = $this->db->prepare(
            'SELECT s.*, z.nom_zone FROM signalement s JOIN zone z ON z.id_zone = s.id_zone
              WHERE s.id_signalement = :id AND s.id_utilisateur = :moi'
        );
        $stmt->execute(['id' => $id, 'moi' => $idUtilisateur]);
        $row = $stmt->fetch();
        return $row ? SignalementModel::fromArray($row) : null;
    }

    /**
     * Modifie un signalement de l'utilisateur.
     * La ligne est verrouillée (FOR UPDATE) : si un agent le traite au même moment, la modification est refusée.
     *
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs par champ, ou ['_' => message général] ; vide = enregistré
     */
    public function updateMine(int $id, int $idUtilisateur, array $post): array
    {
        $errors = $this->check($post);
        if ($errors) {
            return $errors;
        }

        $this->db->beginTransaction();
        try {
            $erreur = $this->lockMine($id, $idUtilisateur);
            if ($erreur === null) {
                $stmt = $this->db->prepare(
                    'UPDATE signalement
                        SET id_zone = :id_zone, type_ressource = :type_ressource, adresse = :adresse, message = :message
                      WHERE id_signalement = :id AND id_utilisateur = :moi'
                );
                $stmt->execute($this->params($post) + ['id' => $id, 'moi' => $idUtilisateur]);
            }
            $this->db->commit();
            return $erreur === null ? [] : ['_' => $erreur];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Supprime un signalement de l'utilisateur (ses « moi aussi » partent avec : ON DELETE CASCADE).
     *
     * @return string|null message d'erreur, ou null si supprimé
     */
    public function deleteMine(int $id, int $idUtilisateur): ?string
    {
        $this->db->beginTransaction();
        try {
            $erreur = $this->lockMine($id, $idUtilisateur);
            if ($erreur === null) {
                $stmt = $this->db->prepare('DELETE FROM signalement WHERE id_signalement = :id AND id_utilisateur = :moi');
                $stmt->execute(['id' => $id, 'moi' => $idUtilisateur]);
            }
            $this->db->commit();
            return $erreur;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Dans une transaction : verrouille la ligne et dit pourquoi on ne peut pas y toucher (null = OK). */
    private function lockMine(int $id, int $idUtilisateur): ?string
    {
        $stmt = $this->db->prepare(
            'SELECT statut, id_interruption FROM signalement
              WHERE id_signalement = :id AND id_utilisateur = :moi FOR UPDATE'
        );
        $stmt->execute(['id' => $id, 'moi' => $idUtilisateur]);
        $row = $stmt->fetch();
        if (!$row) {
            return self::INTROUVABLE;
        }
        if ($row['statut'] !== 'en_attente' || $row['id_interruption'] !== null) {
            return self::DEJA_TRAITE;
        }
        return null;
    }

    // ==============================================================
    // CONTRÔLE DE SAISIE (mêmes règles que les data-rules de carte.php)
    // ==============================================================

    /**
     * @param array<string, mixed> $post
     * @return array<string, string>
     */
    private function check(array $post): array
    {
        $errors = $this->withMessages($this->validate($post, [
            'zone'    => 'required|int',
            'type'    => 'required|in:electricite,eau',
            'address' => 'required|min:3|max:255',
            'message' => 'max:1000',
        ]));

        // Seul un gouvernorat est accepté (pas une délégation), comme pour les sous-admins
        $gouvernorats = array_map(fn (ZoneModel $z) => $z->getIdZone(), (new ZoneController())->getGouvernorats());
        if (!isset($errors['zone']) && !in_array((int) $post['zone'], $gouvernorats, true)) {
            $errors['zone'] = 'Gouvernorat inconnu.';
        }
        return $errors;
    }

    /**
     * @param array<string, mixed> $post  déjà validé par check()
     * @return array<string, mixed> paramètres SQL
     */
    private function params(array $post): array
    {
        $s       = static fn (string $k): string => is_string($post[$k] ?? null) ? trim($post[$k]) : '';
        $message = $s('message');
        return [
            'id_zone'        => (int) $s('zone'),
            'type_ressource' => $s('type'),
            'adresse'        => $s('address'),
            'message'        => $message !== '' ? $message : null,
        ];
    }

    // ==============================================================
    // BACK OFFICE (admin, STEG, SONEDE) — mêmes droits par ressource
    // que les interruptions : voir InterruptionController::typesFor()
    // ==============================================================

    public const STATUTS = ['en_attente', 'confirme', 'rejete'];

    /**
     * Tous les signalements visibles par ce rôle, avec l'auteur et le nombre de « moi aussi ».
     *
     * @return array<int, array{signalement: SignalementModel, auteur: string, email: string, confirmations: int}>
     */
    public function getAllForAdmin(string $role): array
    {
        $types = InterruptionController::typesFor($role);
        if (!$types) {
            return [];
        }
        $in = implode(',', array_fill(0, count($types), '?'));
        $stmt = $this->db->prepare(
            "SELECT s.*, z.nom_zone, u.prenom, u.nom, u.email,
                    (SELECT COUNT(*) FROM confirmation c WHERE c.id_signalement = s.id_signalement) AS nb_confirmations
               FROM signalement s
               JOIN zone z        ON z.id_zone = s.id_zone
               JOIN utilisateur u ON u.id_utilisateur = s.id_utilisateur
              WHERE s.type_ressource IN ($in)
              ORDER BY s.date_signalement DESC, s.id_signalement DESC"
        );
        $stmt->execute($types);
        return array_map(fn (array $row) => [
            'signalement'   => SignalementModel::fromArray($row),
            'auteur'        => trim($row['prenom'] . ' ' . $row['nom']),
            'email'         => (string) $row['email'],
            'confirmations' => (int) $row['nb_confirmations'],
        ], $stmt->fetchAll());
    }

    public function getById(int $id): ?SignalementModel
    {
        $stmt = $this->db->prepare(
            'SELECT s.*, z.nom_zone FROM signalement s JOIN zone z ON z.id_zone = s.id_zone
              WHERE s.id_signalement = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? SignalementModel::fromArray($row) : null;
    }

    /**
     * Traitement par le Back Office : nouveau statut + rattachement facultatif à une interruption
     * officielle (même zone et même ressource que le signalement).
     *
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs (vide = enregistré)
     */
    public function process(SignalementModel $signalement, array $post): array
    {
        $errors = $this->validate($post, [
            'statut'          => 'required|in:' . implode(',', self::STATUTS),
            'id_interruption' => 'int',
        ]);
        if ($errors) {
            return $errors;
        }

        $idInterruption = trim((string) ($post['id_interruption'] ?? ''));
        $idInterruption = $idInterruption === '' ? null : (int) $idInterruption;

        if ($idInterruption !== null) {
            $interruption = (new InterruptionController())->getById($idInterruption);
            if ($interruption === null) {
                return ['id_interruption' => 'Interruption introuvable.'];
            }
            if ($interruption->getIdZone() !== $signalement->getIdZone()
                || $interruption->getTypeRessource() !== $signalement->getTypeRessource()) {
                return ['id_interruption' => 'L\'interruption doit concerner la même zone et la même ressource.'];
            }
            if ($post['statut'] === 'rejete') {
                return ['statut' => 'Un signalement rejeté ne peut pas être rattaché à une interruption.'];
            }
        }

        $stmt = $this->db->prepare(
            'UPDATE signalement SET statut = :statut, id_interruption = :id_interruption
              WHERE id_signalement = :id'
        );
        $stmt->execute([
            'statut'          => (string) $post['statut'],
            'id_interruption' => $idInterruption,
            'id'              => $signalement->getIdSignalement(),
        ]);
        return [];
    }

    /** Les « moi aussi » liés sont supprimés avec (clé étrangère ON DELETE CASCADE). */
    public function delete(int $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM signalement WHERE id_signalement = :id');
        $stmt->execute(['id' => $id]);
    }

    // ==============================================================
    // FRONT OFFICE
    // ==============================================================

    /**
     * Historique de l'utilisateur, du plus récent au plus ancien, avec l'interruption officielle
     * à laquelle STEG / SONEDE a rattaché chaque signalement (jointure signalement → interruption).
     * LEFT JOIN : un signalement pas encore rattaché est quand même renvoyé (interruption = null).
     *
     * @return array<int, array{signalement: SignalementModel, interruption: ?InterruptionModel}>
     */
    public function getByUser(int $idUtilisateur, int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT s.*, z.nom_zone,
                    i.id_interruption  AS i_id,     i.type_ressource  AS i_type,
                    i.id_zone          AS i_zone,   i.statut          AS i_statut,
                    i.cause            AS i_cause,  i.date_debut      AS i_debut,
                    i.date_fin_prevue  AS i_fin_prevue, i.date_fin_reelle AS i_fin_reelle
               FROM signalement s
               JOIN zone z              ON z.id_zone = s.id_zone
               LEFT JOIN interruption i ON i.id_interruption = s.id_interruption
              WHERE s.id_utilisateur = :id
              ORDER BY s.date_signalement DESC, s.id_signalement DESC
              LIMIT ' . max(1, $limit)
        );
        $stmt->execute(['id' => $idUtilisateur]);
        return array_map(fn (array $row) => [
            'signalement'  => SignalementModel::fromArray($row),
            'interruption' => $row['i_id'] !== null ? InterruptionModel::fromArray([
                'id_interruption' => $row['i_id'],
                'type_ressource'  => $row['i_type'],
                'id_zone'         => $row['i_zone'],
                'statut'          => $row['i_statut'],
                'cause'           => $row['i_cause'],
                'date_debut'      => $row['i_debut'],
                'date_fin_prevue' => $row['i_fin_prevue'],
                'date_fin_reelle' => $row['i_fin_reelle'],
            ]) : null,
        ], $stmt->fetchAll());
    }
}
