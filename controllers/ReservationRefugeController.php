<?php
/**
 * controllers/ReservationRefugeController.php — Module 3 (Louay)
 * Réservations de places dans une refuge zone (table reservation_refuge).
 *
 * Règle métier : une réservation « en_attente » ou « confirmee » OCCUPE des places
 * (refuge_zone.places_disponibles diminue) ; « annulee » ou « terminee » les LIBÈRE.
 * Chaque changement se fait dans une transaction avec verrou (SELECT … FOR UPDATE)
 * pour que deux citoyens ne puissent pas réserver la dernière place en même temps.
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/Module3Saisie.php';
require_once __DIR__ . '/../models/ReservationRefugeModel.php';

class ReservationRefugeController extends Controller
{
    use Module3Saisie;

    /** Nombre maximal de personnes par réservation (contrainte chk_reservation_personnes). */
    public const PERSONNES_MAX = 8;

    /**
     * Rôles autorisés à réserver une place. Le fournisseur (compte professionnel) n'en fait pas partie ;
     * un bénévole ou un propriétaire de panneaux solaires est un citoyen (pas de rôle à part).
     */
    public const ROLES_RESERVATION = ['citoyen'];

    /** Messages du formulaire de réservation : utilisés par PHP ET écrits dans la vue (data-message-*). */
    public const MESSAGES = [
        'nom_contact'      => ['required' => 'Indiquez votre nom.'],
        'telephone'        => ['required' => 'Indiquez un numéro de téléphone.'],
        'nombre_personnes' => ['required'  => 'Indiquez le nombre de personnes.',
                               'max-value' => 'Au plus {max} personnes par réservation.'],
    ];

    private const SELECT = 'SELECT x.*, r.nom AS nom_refuge, r.adresse AS adresse_refuge, r.horaires AS horaires_refuge, z.nom_zone
                            FROM reservation_refuge x
                            JOIN refuge_zone r ON r.id_refuge = x.id_refuge
                            JOIN zone z ON z.id_zone = r.id_zone';

    // ==============================================================
    // LECTURE
    // ==============================================================

    /** @return ReservationRefugeModel[] réservations d'un citoyen */
    public function getByUser(int $idUtilisateur): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE x.id_utilisateur = :id ORDER BY x.date_reservation DESC');
        $stmt->execute(['id' => $idUtilisateur]);
        return $this->hydrate($stmt->fetchAll());
    }

    public function findByUser(int $idReservation, int $idUtilisateur): ?ReservationRefugeModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE x.id_reservation = :reservation AND x.id_utilisateur = :owner LIMIT 1');
        $stmt->execute(['reservation' => $idReservation, 'owner' => $idUtilisateur]);
        $row = $stmt->fetch();
        return $row ? ReservationRefugeModel::fromArray($row) : null;
    }

    /** @return ReservationRefugeModel[] réservations reçues sur les refuges d'une entreprise */
    public function getByEntreprise(int $idEntreprise): array
    {
        $stmt = $this->db->prepare(
            self::SELECT . " WHERE r.id_entreprise = :id
                             ORDER BY x.statut = 'en_attente' DESC, x.date_reservation DESC"
        );
        $stmt->execute(['id' => $idEntreprise]);
        return $this->hydrate($stmt->fetchAll());
    }

    /** Réservations d'un refuge précis, avec vérification de propriété par jointure. */
    public function getByRefuge(int $idRefuge, int $idEntreprise): array
    {
        $stmt = $this->db->prepare(
            self::SELECT . " WHERE x.id_refuge = :refuge AND r.id_entreprise = :entreprise
                             ORDER BY x.date_reservation DESC, x.id_reservation DESC"
        );
        $stmt->execute(['refuge' => $idRefuge, 'entreprise' => $idEntreprise]);
        return $this->hydrate($stmt->fetchAll());
    }

    /** Nombre de réservations actives par refuge (y compris les refuges à zéro). */
    public function countsByRefuge(int $idEntreprise): array
    {
        $stmt = $this->db->prepare(
            "SELECT r.id_refuge, COUNT(x.id_reservation) AS total
               FROM refuge_zone r
               LEFT JOIN reservation_refuge x ON x.id_refuge = r.id_refuge
                    AND x.statut IN ('en_attente','confirmee')
              WHERE r.id_entreprise = :entreprise
              GROUP BY r.id_refuge"
        );
        $stmt->execute(['entreprise' => $idEntreprise]);
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['id_refuge']] = (int) $row['total'];
        }
        return $counts;
    }

    /**
     * Refuge d'une réservation, seulement si ce refuge appartient à l'entreprise (sinon null).
     * Sert à revenir sur la bonne « Liste des réservations » après Confirmer / Refuser / Terminer.
     */
    public function refugeOf(int $idReservation, int $idEntreprise): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT x.id_refuge
               FROM reservation_refuge x
               JOIN refuge_zone r ON r.id_refuge = x.id_refuge
              WHERE x.id_reservation = :reservation AND r.id_entreprise = :entreprise'
        );
        $stmt->execute(['reservation' => $idReservation, 'entreprise' => $idEntreprise]);
        $idRefuge = $stmt->fetchColumn();
        return $idRefuge === false ? null : (int) $idRefuge;
    }

    /**
     * Vue d'administration : toutes les réservations, avec refuge, gouvernorat, entreprise et citoyen.
     *
     * @return ReservationRefugeModel[]
     */
    public function getAllForAdmin(string $statut = '', string $recherche = ''): array
    {
        $where = '';
        $params = [];
        if (in_array($statut, ReservationRefugeModel::STATUTS, true)) {
            $where .= ' AND x.statut = :statut';
            $params['statut'] = $statut;
        }
        if ($recherche !== '') {
            $where .= " AND (r.nom LIKE :q1 OR e.nom_organisation LIKE :q2 OR CONCAT(c.prenom, ' ', c.nom) LIKE :q3 OR z.nom_zone LIKE :q4)";
            $like = '%' . addcslashes($recherche, '%_\\') . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $stmt = $this->db->prepare(
            "SELECT x.*, r.nom AS nom_refuge, r.adresse AS adresse_refuge, z.nom_zone,
                    e.nom_organisation AS nom_entreprise, CONCAT(c.prenom, ' ', c.nom) AS nom_citoyen
               FROM reservation_refuge x
               JOIN refuge_zone r ON r.id_refuge = x.id_refuge
               JOIN zone z ON z.id_zone = r.id_zone
               JOIN utilisateur e ON e.id_utilisateur = r.id_entreprise
               JOIN utilisateur c ON c.id_utilisateur = x.id_utilisateur
              WHERE 1=1$where ORDER BY x.date_reservation DESC, x.id_reservation DESC"
        );
        $stmt->execute($params);
        return $this->hydrate($stmt->fetchAll());
    }

    /** @return array<int, int> id_refuge => personnes réservées par cet utilisateur (réservations actives) */
    public function activeByUser(int $idUtilisateur): array
    {
        $stmt = $this->db->prepare(
            "SELECT id_refuge, SUM(nombre_personnes) AS n FROM reservation_refuge
              WHERE id_utilisateur = :id AND statut IN ('en_attente','confirmee')
              GROUP BY id_refuge"
        );
        $stmt->execute(['id' => $idUtilisateur]);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['id_refuge']] = (int) $row['n'];
        }
        return $map;
    }

    // ==============================================================
    // RÉSERVER (citoyen)
    // ==============================================================

    /**
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs par champ (vide = succès)
     */
    public function reserve(int $idRefuge, array $post, UserModel $user): array
    {
        if (!in_array($user->getRole(), self::ROLES_RESERVATION, true)) {
            return ['form' => 'Votre type de compte ne permet pas de réserver une place.'];
        }

        [$errors, $data] = $this->validateReservationInput($post);
        if ($errors !== []) {
            return $errors;
        }

        $this->db->beginTransaction();
        try {
            // Verrou sur le refuge : personne d'autre ne peut modifier ses places pendant ce temps
            $stmt = $this->db->prepare(
                "SELECT r.places_disponibles, r.statut
                   FROM refuge_zone r JOIN utilisateur u ON u.id_utilisateur = r.id_entreprise
                  WHERE r.id_refuge = :id AND u.compte_verifie = 1 AND u.statut_compte = 'actif'
                  FOR UPDATE"
            );
            $stmt->execute(['id' => $idRefuge]);
            $refuge = $stmt->fetch();

            if (!$refuge || $refuge['statut'] !== 'ouvert') {
                $this->db->rollBack();
                return ['form' => "Ce lieu n'accepte pas de réservation pour le moment."];
            }
            if ($data['nombre_personnes'] > (int) $refuge['places_disponibles']) {
                $this->db->rollBack();
                return ['nombre_personnes' => 'Il ne reste que ' . (int) $refuge['places_disponibles'] . ' place(s).'];
            }

            $stmt = $this->db->prepare(
                "SELECT 1 FROM reservation_refuge
                  WHERE id_refuge = :refuge AND id_utilisateur = :user AND statut IN ('en_attente','confirmee') LIMIT 1"
            );
            $stmt->execute(['refuge' => $idRefuge, 'user' => $user->getIdUtilisateur()]);
            if ($stmt->fetchColumn()) {
                $this->db->rollBack();
                return ['form' => 'Vous avez déjà une réservation en cours dans ce lieu. Annulez-la pour en faire une nouvelle.'];
            }

            $stmt = $this->db->prepare(
                "INSERT INTO reservation_refuge (id_refuge, id_utilisateur, nom_contact, telephone, nombre_personnes, besoins, statut)
                 VALUES (:refuge, :user, :nom, :tel, :personnes, :besoins, 'en_attente')"
            );
            $stmt->execute([
                'refuge'    => $idRefuge,
                'user'      => $user->getIdUtilisateur(),
                'nom'       => $data['nom_contact'],
                'tel'       => $data['telephone'],
                'personnes' => $data['nombre_personnes'],
                'besoins'   => $data['besoins'],
            ]);

            $this->changePlaces($idRefuge, -$data['nombre_personnes']);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Réservation refuge : ' . $e->getMessage());
            return ['form' => "La réservation n'a pas pu être enregistrée. Veuillez réessayer."];
        }
        return [];
    }

    // ==============================================================
    // MODIFIER / SUPPRIMER (citoyen)
    // ==============================================================

    /** Modification autorisée uniquement pour la réservation du citoyen encore en attente. */
    public function update(int $idReservation, array $post, UserModel $user): array
    {
        if ($user->getRole() !== 'citoyen') {
            return ['form' => 'Votre type de compte ne permet pas de modifier cette réservation.'];
        }
        [$errors, $data] = $this->validateReservationInput($post);
        if ($errors !== []) {
            return $errors;
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "SELECT x.id_refuge, x.nombre_personnes, x.statut
                   FROM reservation_refuge x
                  WHERE x.id_reservation = :id AND x.id_utilisateur = :owner
                  FOR UPDATE"
            );
            $stmt->execute(['id' => $idReservation, 'owner' => $user->getIdUtilisateur()]);
            $reservation = $stmt->fetch();
            if (!$reservation || $reservation['statut'] !== 'en_attente') {
                $this->db->rollBack();
                return ['form' => 'Seule une réservation en attente peut être modifiée.'];
            }
            $idRefuge = (int) $reservation['id_refuge'];
            $ancien = (int) $reservation['nombre_personnes'];
            $stmt = $this->db->prepare(
                "SELECT r.places_disponibles, r.statut
                   FROM refuge_zone r JOIN utilisateur u ON u.id_utilisateur = r.id_entreprise
                  WHERE r.id_refuge = :id AND u.compte_verifie = 1 AND u.statut_compte = 'actif'
                  FOR UPDATE"
            );
            $stmt->execute(['id' => $idRefuge]);
            $refuge = $stmt->fetch();
            if (!$refuge || !in_array($refuge['statut'], ['ouvert', 'complet'], true)) {
                $this->db->rollBack();
                return ['form' => 'Ce refuge ne peut plus recevoir de modification.'];
            }
            $maximum = min(self::PERSONNES_MAX, (int) $refuge['places_disponibles'] + $ancien);
            if ($data['nombre_personnes'] > $maximum) {
                $this->db->rollBack();
                return ['nombre_personnes' => 'Vous pouvez réserver au maximum ' . $maximum . ' personne(s) pour ce refuge.'];
            }
            $stmt = $this->db->prepare(
                "UPDATE reservation_refuge
                    SET nom_contact = :nom, telephone = :tel, nombre_personnes = :personnes, besoins = :besoins
                  WHERE id_reservation = :id AND id_utilisateur = :owner AND statut = 'en_attente'"
            );
            $stmt->execute([
                'nom' => $data['nom_contact'],
                'tel' => $data['telephone'],
                'personnes' => $data['nombre_personnes'],
                'besoins' => $data['besoins'],
                'id' => $idReservation,
                'owner' => $user->getIdUtilisateur(),
            ]);
            $this->changePlaces($idRefuge, $ancien - $data['nombre_personnes']);
            $this->db->commit();
            return [];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Modification réservation refuge : ' . $e->getMessage());
            return ['form' => 'La modification n\'a pas pu être enregistrée. Veuillez réessayer.'];
        }
    }

    /** Suppression définitive de sa réservation uniquement si les places ont déjà été libérées. */
    public function delete(int $idReservation, UserModel $user): bool
    {
        if ($user->getRole() !== 'citoyen') return false;
        $stmt = $this->db->prepare(
            "DELETE FROM reservation_refuge
              WHERE id_reservation = :id AND id_utilisateur = :owner AND statut IN ('annulee','terminee')"
        );
        $stmt->execute(['id' => $idReservation, 'owner' => $user->getIdUtilisateur()]);
        return $stmt->rowCount() === 1;
    }

    // ==============================================================
    // CHANGEMENTS DE STATUT
    // ==============================================================

    /** Le citoyen annule SA réservation (seulement si elle est encore active). */
    public function cancelByUser(int $idReservation, UserModel $user): bool
    {
        return $this->changeStatut($idReservation, 'annulee', 'x.id_utilisateur = :owner', ['owner' => $user->getIdUtilisateur()]);
    }

    /**
     * L'entreprise traite une réservation reçue sur un de SES refuges :
     * confirmee (accueil prévu), annulee (refusée) ou terminee (personnes reparties).
     */
    public function setStatutByEntreprise(int $idReservation, string $statut, UserModel $entreprise): bool
    {
        if ($entreprise->getRole() !== 'entreprise' || !in_array($statut, ['confirmee', 'annulee', 'terminee'], true)) {
            return false;
        }
        return $this->changeStatut($idReservation, $statut, 'r.id_entreprise = :owner', ['owner' => $entreprise->getIdUtilisateur()]);
    }

    /** L'administrateur peut confirmer ou annuler une demande depuis le backoffice. */
    public function setStatutByAdmin(int $idReservation, string $statut, UserModel $admin): bool
    {
        if ($admin->getRole() !== 'admin' || !in_array($statut, ['confirmee', 'annulee'], true)) {
            return false;
        }
        return $this->changeStatut($idReservation, $statut, '1=1', []);
    }

    /**
     * @param string $ownerCondition condition SQL fixe (jamais saisie par l'utilisateur) qui vérifie la propriété
     * @param array<string, int|string> $params  paramètres SQL complémentaires (hors :id)
     */
    private function changeStatut(int $idReservation, string $statut, string $ownerCondition, array $params = []): bool
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "SELECT x.id_refuge, x.nombre_personnes, x.statut
                   FROM reservation_refuge x JOIN refuge_zone r ON r.id_refuge = x.id_refuge
                  WHERE x.id_reservation = :id AND $ownerCondition
                  FOR UPDATE"
            );
            $stmt->execute(['id' => $idReservation] + $params);
            $row = $stmt->fetch();

            $transitions = [
                'en_attente' => ['confirmee', 'annulee'],
                'confirmee' => ['terminee', 'annulee'],
            ];
            if (!$row || !in_array($statut, $transitions[$row['statut']] ?? [], true)) {
                $this->db->rollBack();
                return false;
            }

            $stmt = $this->db->prepare('UPDATE reservation_refuge SET statut = :statut WHERE id_reservation = :id');
            $stmt->execute(['statut' => $statut, 'id' => $idReservation]);

            if (!in_array($statut, ReservationRefugeModel::STATUTS_ACTIFS, true)) {
                $this->changePlaces((int) $row['id_refuge'], (int) $row['nombre_personnes']); // places libérées
            }
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Statut réservation refuge : ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Ajoute (+n) ou retire (−n) des places, puis met à jour « ouvert » / « complet ».
     * Un refuge fermé ou en attente garde son statut.
     * (MySQL évalue les SET de gauche à droite : le CASE voit déjà les nouvelles places.)
     */
    private function changePlaces(int $idRefuge, int $delta): void
    {
        $stmt = $this->db->prepare(
            "UPDATE refuge_zone
                SET places_disponibles = LEAST(capacite, GREATEST(0, places_disponibles + :delta)),
                    statut = CASE WHEN statut IN ('ouvert','complet')
                                  THEN IF(places_disponibles = 0, 'complet', 'ouvert')
                                  ELSE statut END
              WHERE id_refuge = :id"
        );
        $stmt->execute(['delta' => $delta, 'id' => $idRefuge]);
    }

    /** Validation commune à la création et à la modification d'une réservation. */
    private function validateReservationInput(array $post): array
    {
        $errors = $this->validateWithMessages($post, [
            'nom_contact' => 'required|min:3|max:100',
            'telephone' => 'required|phone',
            'nombre_personnes' => 'required|int|positive',
        ]);
        $personnes = (int) self::text($post, 'nombre_personnes');
        if (!isset($errors['nombre_personnes']) && $personnes > self::PERSONNES_MAX) {
            $errors['nombre_personnes'] = self::message('nombre_personnes', 'max-value', ['{max}' => self::PERSONNES_MAX]);
        }
        $besoins = $post['besoins'] ?? [];
        $besoins = is_array($besoins) ? array_values(array_unique(array_filter($besoins, 'is_string'))) : [];
        if (array_diff($besoins, ReservationRefugeModel::BESOINS) !== []) {
            $errors['besoins'] = 'Besoin non autorisé.';
        }
        return [$errors, [
            'nom_contact' => self::text($post, 'nom_contact'),
            'telephone' => preg_replace('/[\s.-]/u', '', self::text($post, 'telephone')),
            'nombre_personnes' => $personnes,
            'besoins' => $besoins === [] ? null : implode(',', $besoins),
        ]];
    }

    /** @return ReservationRefugeModel[] */
    private function hydrate(array $rows): array
    {
        return array_map(fn (array $row) => ReservationRefugeModel::fromArray($row), $rows);
    }
}
