<?php
/**
 * controllers/LieuSuiviController.php — Module 1 (Houssem)
 * Métier simple « Mes lieux » : le citoyen enregistre les lieux qu'il surveille
 * (domicile, travail, proche…) dans la table « lieu_suivi ». Ajout, modification,
 * pause / reprise des alertes et suppression.
 *
 * Règles métier vérifiées ICI (côté serveur), pas seulement en JavaScript :
 *   - au plus MAX_LIEUX lieux par citoyen ;
 *   - deux lieux du même citoyen ne peuvent pas porter le même nom ;
 *   - la zone doit être un gouvernorat existant ;
 *   - un citoyen ne voit, ne modifie et ne supprime QUE ses propres lieux.
 * Le contrôle d'accès (rôle citoyen) est fait dans la route, avant tout appel.
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/FormMessages.php';
require_once __DIR__ . '/ZoneController.php';
require_once __DIR__ . '/../models/LieuSuiviModel.php';

class LieuSuiviController extends Controller
{
    use FormMessages;

    public const MAX_LIEUX = 5;
    public const TYPES = ['domicile', 'travail', 'proche', 'autre'];

    /** Messages du formulaire « Suivre un lieu » : les mêmes dans alertes.php et ici. */
    public const MESSAGES = [
        'type_lieu' => ['required' => 'Choisissez un type de lieu.'],
        'libelle'   => ['required' => 'Donnez un nom à ce lieu.'],
        'id_zone'   => ['required' => 'Choisissez un gouvernorat.'],
    ];

    public const INTROUVABLE = 'Lieu introuvable.';

    /**
     * Lieux du citoyen, du plus ancien au plus récent.
     *
     * @return LieuSuiviModel[]
     */
    public function getByUser(int $idUtilisateur): array
    {
        $stmt = $this->db->prepare(
            'SELECT l.*, z.nom_zone FROM lieu_suivi l JOIN zone z ON z.id_zone = l.id_zone
              WHERE l.id_utilisateur = :moi
              ORDER BY l.date_ajout ASC, l.id_lieu ASC'
        );
        $stmt->execute(['moi' => $idUtilisateur]);
        return array_map(fn (array $row) => LieuSuiviModel::fromArray($row), $stmt->fetchAll());
    }

    /** Le lieu $id, seulement s'il appartient à $idUtilisateur (sinon null). */
    public function getMine(int $id, int $idUtilisateur): ?LieuSuiviModel
    {
        $stmt = $this->db->prepare(
            'SELECT l.*, z.nom_zone FROM lieu_suivi l JOIN zone z ON z.id_zone = l.id_zone
              WHERE l.id_lieu = :id AND l.id_utilisateur = :moi'
        );
        $stmt->execute(['id' => $id, 'moi' => $idUtilisateur]);
        $row = $stmt->fetch();
        return $row ? LieuSuiviModel::fromArray($row) : null;
    }

    /**
     * Ajoute un lieu.
     *
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs (vide = enregistré)
     */
    public function create(array $post, int $idUtilisateur): array
    {
        $errors = $this->check($post, $idUtilisateur, null);
        if ($errors) {
            return $errors;
        }

        $stmt = $this->db->prepare('SELECT COUNT(*) FROM lieu_suivi WHERE id_utilisateur = :moi');
        $stmt->execute(['moi' => $idUtilisateur]);
        if ((int) $stmt->fetchColumn() >= self::MAX_LIEUX) {
            return ['libelle' => 'Vous suivez déjà ' . self::MAX_LIEUX . ' lieux : supprimez-en un pour en ajouter un nouveau.'];
        }

        $stmt = $this->db->prepare(
            'INSERT INTO lieu_suivi (id_utilisateur, type_lieu, libelle, id_zone, quartier)
             VALUES (:moi, :type_lieu, :libelle, :id_zone, :quartier)'
        );
        $stmt->execute(['moi' => $idUtilisateur] + $this->params($post));
        return [];
    }

    /**
     * Modifie un lieu du citoyen.
     *
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs par champ, ou ['_' => message général] ; vide = enregistré
     */
    public function update(int $id, int $idUtilisateur, array $post): array
    {
        if ($this->getMine($id, $idUtilisateur) === null) {
            return ['_' => self::INTROUVABLE];
        }
        $errors = $this->check($post, $idUtilisateur, $id);
        if ($errors) {
            return $errors;
        }

        $stmt = $this->db->prepare(
            'UPDATE lieu_suivi
                SET type_lieu = :type_lieu, libelle = :libelle, id_zone = :id_zone, quartier = :quartier
              WHERE id_lieu = :id AND id_utilisateur = :moi'
        );
        $stmt->execute($this->params($post) + ['id' => $id, 'moi' => $idUtilisateur]);
        return [];
    }

    /**
     * Met en pause ou réactive les alertes d'un lieu (le lieu reste enregistré).
     *
     * @return string|null message d'erreur, ou null si changé
     */
    public function toggle(int $id, int $idUtilisateur): ?string
    {
        $stmt = $this->db->prepare(
            'UPDATE lieu_suivi SET actif = 1 - actif WHERE id_lieu = :id AND id_utilisateur = :moi'
        );
        $stmt->execute(['id' => $id, 'moi' => $idUtilisateur]);
        return $stmt->rowCount() === 1 ? null : self::INTROUVABLE;
    }

    /** @return string|null message d'erreur, ou null si supprimé */
    public function delete(int $id, int $idUtilisateur): ?string
    {
        $stmt = $this->db->prepare('DELETE FROM lieu_suivi WHERE id_lieu = :id AND id_utilisateur = :moi');
        $stmt->execute(['id' => $id, 'moi' => $idUtilisateur]);
        return $stmt->rowCount() === 1 ? null : self::INTROUVABLE;
    }

    /**
     * Lieux sous forme de tableau simple, pour le bloc JSON lu par js/services/alertes.js.
     *
     * @param LieuSuiviModel[] $lieux
     * @return array<int, array<string, mixed>>
     */
    public static function toJs(array $lieux): array
    {
        return array_map(fn (LieuSuiviModel $l) => [
            'id'      => (string) $l->getIdLieu(),
            'kind'    => $l->getTypeLieu(),
            'label'   => $l->getLibelle(),
            'zone'    => $l->getIdZone(),
            'gov'     => $l->getNomZone(),
            'area'    => $l->getQuartier() ?? '',
            'enabled' => $l->isActif(),
        ], $lieux);
    }

    // ==============================================================
    // CONTRÔLE DE SAISIE (mêmes règles que les data-rules de alertes.php)
    // ==============================================================

    /**
     * @param array<string, mixed> $post
     * @param int|null $idLieu  lieu en cours de modification (exclu du contrôle « même nom »)
     * @return array<string, string>
     */
    private function check(array $post, int $idUtilisateur, ?int $idLieu): array
    {
        $errors = $this->withMessages($this->validate($post, [
            'type_lieu' => 'required|in:' . implode(',', self::TYPES),
            'libelle'   => 'required|min:2|max:40',
            'id_zone'   => 'required|int',
            'quartier'  => 'max:60',
        ]));

        // Seul un gouvernorat est accepté (comme pour les signalements)
        $gouvernorats = array_map(fn (ZoneModel $z) => $z->getIdZone(), (new ZoneController())->getGouvernorats());
        if (!isset($errors['id_zone']) && !in_array((int) $post['id_zone'], $gouvernorats, true)) {
            $errors['id_zone'] = 'Gouvernorat inconnu.';
        }

        // Même nom déjà utilisé par ce citoyen (comparaison sans tenir compte des majuscules : collation _ci)
        if (!isset($errors['libelle'])) {
            $stmt = $this->db->prepare(
                'SELECT COUNT(*) FROM lieu_suivi
                  WHERE id_utilisateur = :moi AND libelle = :libelle AND id_lieu <> :id'
            );
            $stmt->execute(['moi' => $idUtilisateur, 'libelle' => trim((string) $post['libelle']), 'id' => $idLieu ?? 0]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors['libelle'] = 'Vous suivez déjà un lieu portant ce nom.';
            }
        }
        return $errors;
    }

    /**
     * @param array<string, mixed> $post  déjà validé par check()
     * @return array<string, mixed> paramètres SQL
     */
    private function params(array $post): array
    {
        $s        = static fn (string $k): string => is_string($post[$k] ?? null) ? trim($post[$k]) : '';
        $quartier = $s('quartier');
        return [
            'type_lieu' => $s('type_lieu'),
            'libelle'   => $s('libelle'),
            'id_zone'   => (int) $s('id_zone'),
            'quartier'  => $quartier !== '' ? $quartier : null,
        ];
    }
}
