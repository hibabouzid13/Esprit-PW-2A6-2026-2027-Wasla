<?php
/**
 * controllers/InstallationSolaireController.php — Module 4 (Bechir)
 *
 * RÔLE DANS LE MVC : le « C » (Controller) de l'entité « installation solaire ».
 *   - SQL préparé sur la table installation_solaire (CRUD) ;
 *   - validation côté serveur du formulaire ;
 *   - règles de propriété : un propriétaire ne gère QUE ses installations ;
 *   - suppression sûre (transaction + verrou) ;
 *   - notifications au propriétaire quand l'administrateur agit sur son installation.
 *
 * ---------------------------------------------------------------------------------------------
 * PARCOURS D'UNE REQUÊTE (exemple : un propriétaire modifie son installation n° 5)
 *   1. Navigateur : POST index.php?action=installation-modifier&id=5 (champs + csrf_token).
 *   2. index.php  : session, vérification du jeton CSRF, puis appel de la route 'installation-modifier'.
 *   3. Route      : requireRole(['citoyen']) ; findById(5) ; isOwner() ? sinon « introuvable ».
 *   4. Contrôleur : update() → validate() + contrôles métier → UPDATE … WHERE id_installation = :id
 *                   AND id_utilisateur = :me (la requête ne peut toucher QUE ses propres lignes).
 *   5. MySQL      : exécute, vérifie les contraintes (CHECK puissance > 0, clé étrangère vers zone).
 *   6. Retour     : [] → redirection vers « Mes installations » avec un message flash ;
 *                   erreurs → la route réaffiche le formulaire avec un message sous chaque champ.
 * ---------------------------------------------------------------------------------------------
 *
 * Pourquoi une « suppression sûre » ? La clé étrangère reponse.id_installation est en ON DELETE SET NULL :
 * supprimer une installation viderait silencieusement le lien dans les réponses. Si un citoyen compte
 * encore dessus (réponse proposée ou acceptée sur une demande ouverte / prise en charge), on refuse
 * et on propose de la rendre indisponible.
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/ZoneController.php';
require_once __DIR__ . '/../models/InstallationSolaireModel.php';
require_once __DIR__ . '/../models/ReponseModel.php';
require_once __DIR__ . '/../models/UserModel.php';

class InstallationSolaireController extends Controller
{
    /**
     * Seul ce rôle possède des installations (colonne utilisateur.role).
     * Un « propriétaire solaire » n'est pas un rôle : c'est un citoyen qui a au moins
     * une installation (installation_solaire.id_utilisateur) — décision d'équipe, commit 03accab.
     */
    public const OWNER_ROLE = 'citoyen';

    /** Bornes métier : DECIMAL(5,2) va jusqu'à 999,99 ; nombre de places raisonnable. */
    private const DECIMAL_MAX = 999.99;
    private const PLACES_MAX = 20;

    /**
     * Requête de base : installation + gouvernorat + propriétaire + nombre de réponses qui la proposent.
     * La sous-requête (SELECT COUNT(*) …) est calculée pour chaque ligne.
     */
    private const SELECT =
        'SELECT i.*, z.nom_zone,
                u.prenom AS proprietaire_prenom, u.nom AS proprietaire_nom, u.email AS proprietaire_email,
                (SELECT COUNT(*) FROM reponse r WHERE r.id_installation = i.id_installation) AS nb_reponses
           FROM installation_solaire i
           JOIN zone z        ON z.id_zone = i.id_zone
           JOIN utilisateur u ON u.id_utilisateur = i.id_utilisateur';

    // ==============================================================
    // RÈGLES DE SAISIE (reprises telles quelles dans la vue : data-rules)
    // ==============================================================

    /** @return array<string, string> champ => règles de Controller::validate() */
    public static function rules(): array
    {
        return [
            'id_zone'               => 'required|int',
            'adresse'               => 'required|min:6|max:255',
            'puissance_kwc'         => 'required|decimal|positive',   // + entre 0,01 et 999,99 après arrondi, vérifié dans fill()
            'capacite_batterie_kwh' => 'decimal|positive',            // facultatif ; même contrôle dans fill()
            'places_recharge'       => 'required|int',                // + entre 1 et 20 vérifié dans fill()
        ];
    }

    // ==============================================================
    // LECTURE
    // ==============================================================

    /** Une installation par son id, ou null. Requête préparée : l'id n'est jamais collé dans le SQL. */
    public function findById(int $id): ?InstallationSolaireModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE i.id_installation = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? InstallationSolaireModel::fromArray($row) : null;
    }

    /**
     * Les installations d'UN propriétaire (page « Mes installations »).
     *
     * @return InstallationSolaireModel[]
     */
    public function getMine(int $idUser): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE i.id_utilisateur = :me ORDER BY i.date_creation DESC, i.id_installation DESC');
        $stmt->execute(['me' => $idUser]);
        return array_map(fn (array $row) => InstallationSolaireModel::fromArray($row), $stmt->fetchAll());
    }

    /**
     * Toutes les installations (Back Office).
     *
     * @param array<string, string> $filters id_zone, disponible ('0' | '1'), q (adresse ou propriétaire)
     * @return InstallationSolaireModel[]
     */
    public function getAll(array $filters = []): array
    {
        $where = ['1 = 1'];
        $params = [];

        $idZone = (string) ($filters['id_zone'] ?? '');
        if (ctype_digit($idZone)) {
            $where[] = 'i.id_zone = :zone';
            $params['zone'] = (int) $idZone;
        }
        $dispo = (string) ($filters['disponible'] ?? '');
        if (isset(InstallationSolaireModel::DISPONIBILITES[$dispo])) {   // liste blanche : '0' ou '1'
            $where[] = 'i.disponible = :dispo';
            $params['dispo'] = (int) $dispo;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
            $where[] = '(i.adresse LIKE :q1 OR u.nom LIKE :q2 OR u.prenom LIKE :q3 OR u.email LIKE :q4)';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $stmt = $this->db->prepare(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY i.date_creation DESC, i.id_installation DESC');
        $stmt->execute($params);
        return array_map(fn (array $row) => InstallationSolaireModel::fromArray($row), $stmt->fetchAll());
    }

    /** @return array{1: int, 0: int} nombre d'installations disponibles / indisponibles */
    public function countByDisponibilite(): array
    {
        $counts = [1 => 0, 0 => 0];
        foreach ($this->db->query('SELECT disponible, COUNT(*) AS n FROM installation_solaire GROUP BY disponible') as $row) {
            $counts[(int) $row['disponible']] = (int) $row['n'];
        }
        return $counts;
    }

    /**
     * Les réponses (Relais) qui proposent cette installation, avec la demande concernée (fiche admin).
     *
     * @return ReponseModel[]
     */
    public function getReponsesLiees(int $idInstallation): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, d.titre AS demande_titre, u.prenom AS auteur_prenom, u.nom AS auteur_nom, u.role AS auteur_role
               FROM reponse r
               JOIN demande_assistance d ON d.id_demande = r.id_demande
               JOIN utilisateur u        ON u.id_utilisateur = r.id_utilisateur
              WHERE r.id_installation = :id
              ORDER BY r.date_reponse DESC'
        );
        $stmt->execute(['id' => $idInstallation]);
        return array_map(fn (array $row) => ReponseModel::fromArray($row), $stmt->fetchAll());
    }

    // ==============================================================
    // CRÉATION / MODIFICATION
    // ==============================================================

    /**
     * Ajout d'une installation par le propriétaire connecté.
     *
     * @param array<string, string> $post $_POST nettoyé par la route
     * @param UserModel             $user utilisateur de la SESSION (le propriétaire n'est jamais lu dans le formulaire)
     * @return array<string, string> erreurs ; vide = enregistrée
     */
    public function create(array $post, UserModel $user): array
    {
        if ($user->getRole() !== self::OWNER_ROLE) {
            return ['form' => 'Seuls les comptes citoyens peuvent ajouter une installation solaire.'];
        }
        $inst = new InstallationSolaireModel();
        $errors = $this->fill($inst, $post);
        if ($errors !== []) {
            return $errors;
        }
        $inst->setIdUtilisateur($user->getIdUtilisateur());

        $stmt = $this->db->prepare(
            'INSERT INTO installation_solaire
                (id_utilisateur, id_zone, adresse, puissance_kwc, capacite_batterie_kwh, places_recharge, disponible)
             VALUES (:me, :zone, :adresse, :kwc, :kwh, :places, :dispo)'
        );
        $stmt->execute($this->params($inst) + ['me' => $inst->getIdUtilisateur()]);
        return [];
    }

    /**
     * Modification par son propriétaire.
     *
     * @return array<string, string> erreurs ; vide = modifiée
     */
    public function update(InstallationSolaireModel $inst, array $post, UserModel $user): array
    {
        if (!$this->isOwner($inst, $user)) {
            return ['form' => 'Installation introuvable.'];
        }
        $errors = $this->fill($inst, $post);
        if ($errors !== []) {
            return $errors;
        }
        // « AND id_utilisateur = :me » : même si un id d'un autre propriétaire arrivait ici, rien ne serait modifié
        $stmt = $this->db->prepare(
            'UPDATE installation_solaire
                SET id_zone = :zone, adresse = :adresse, puissance_kwc = :kwc, capacite_batterie_kwh = :kwh,
                    places_recharge = :places, disponible = :dispo
              WHERE id_installation = :id AND id_utilisateur = :me'
        );
        $stmt->execute($this->params($inst) + ['id' => $inst->getIdInstallation(), 'me' => $user->getIdUtilisateur()]);
        return [];
    }

    /**
     * Rendre disponible / indisponible : par le propriétaire, ou par l'administrateur (modération).
     *
     * @return string|null erreur, ou null si c'est fait
     */
    public function setDisponible(InstallationSolaireModel $inst, bool $disponible, UserModel $user): ?string
    {
        if (!$this->canManage($inst, $user)) {
            return 'Installation introuvable.';
        }
        $stmt = $this->db->prepare('UPDATE installation_solaire SET disponible = :dispo WHERE id_installation = :id');
        $stmt->execute(['dispo' => $disponible ? 1 : 0, 'id' => $inst->getIdInstallation()]);

        // L'administrateur agit sur l'installation de quelqu'un d'autre : on prévient le propriétaire
        if (!$this->isOwner($inst, $user) && $disponible !== $inst->isDisponible()) {
            $this->notify(
                $inst->getIdUtilisateur(),
                $disponible ? 'Installation de nouveau disponible' : 'Installation rendue indisponible',
                "L'administration a rendu votre installation « " . $inst->getAdresse() . ' » '
                    . ($disponible ? 'de nouveau disponible.' : 'indisponible : elle ne peut plus être proposée dans une réponse.'),
                url('installations')
            );
        }
        return null;
    }

    // ==============================================================
    // SUPPRESSION SÛRE
    // ==============================================================

    /**
     * Supprime une installation si personne ne compte dessus.
     *
     * Transaction + « SELECT … FOR UPDATE » : la ligne est verrouillée pendant la vérification, pour qu'une
     * réponse ne puisse pas être ajoutée entre le contrôle et le DELETE. try/catch : en cas d'erreur, rollBack()
     * annule tout, puis l'exception est relancée (elle sera journalisée, jamais affichée au visiteur).
     *
     * @return string|null message d'erreur, ou null si supprimée
     */
    public function delete(InstallationSolaireModel $inst, UserModel $user): ?string
    {
        if (!$this->canManage($inst, $user)) {
            return 'Installation introuvable.';
        }
        $id = $inst->getIdInstallation();
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT id_installation FROM installation_solaire WHERE id_installation = :id FOR UPDATE');
            $lock->execute(['id' => $id]);
            if ($lock->fetch() === false) {
                $this->db->rollBack();
                return 'Installation introuvable.';
            }
            // Une réponse encore « active » (proposée ou acceptée) sur une demande encore ouverte ?
            $used = $this->db->prepare(
                "SELECT COUNT(*) FROM reponse r
                   JOIN demande_assistance d ON d.id_demande = r.id_demande
                  WHERE r.id_installation = :id
                    AND r.statut IN ('proposee', 'acceptee')
                    AND d.statut IN ('ouverte', 'prise_en_charge')"
            );
            $used->execute(['id' => $id]);
            if ((int) $used->fetchColumn() > 0) {
                $this->db->rollBack();
                return 'Cette installation est proposée à une demande en cours : rendez-la indisponible plutôt que de la supprimer.';
            }
            $del = $this->db->prepare('DELETE FROM installation_solaire WHERE id_installation = :id');
            $del->execute(['id' => $id]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        if (!$this->isOwner($inst, $user)) {
            $this->notify(
                $inst->getIdUtilisateur(),
                'Installation supprimée',
                "L'administration a supprimé votre installation « " . $inst->getAdresse() . ' ».',
                url('installations')
            );
        }
        return null;
    }

    // ==============================================================
    // DROITS
    // ==============================================================

    /** true si $u est le propriétaire de l'installation. */
    public function isOwner(InstallationSolaireModel $inst, ?UserModel $u): bool
    {
        return $u !== null && $inst->getIdUtilisateur() === $u->getIdUtilisateur();
    }

    /** Propriétaire OU administrateur : peut changer la disponibilité et supprimer. */
    public function canManage(InstallationSolaireModel $inst, ?UserModel $u): bool
    {
        return $u !== null && ($this->isOwner($inst, $u) || $u->getRole() === 'admin');
    }

    /** Affichage d'un nombre décimal à la française : 6.5 → « 6,5 » (utilisé par les vues). */
    public static function formatNombre(?float $n): string
    {
        return $n === null ? '' : str_replace('.', ',', rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.'));
    }

    // ==============================================================
    // OUTILS PRIVÉS
    // ==============================================================

    /**
     * Valide $post puis remplit $inst.
     *
     * @param array<string, string> $post
     * @return array<string, string>
     */
    private function fill(InstallationSolaireModel $inst, array $post): array
    {
        $errors = $this->validate($post, self::rules());
        $v = fn (string $key): string => trim($post[$key] ?? '');
        // La règle « decimal » accepte « 6,5 » : on convertit la virgule en point avant le calcul
        $num = fn (string $key): float => (float) str_replace(',', '.', $v($key));

        // On contrôle la valeur APRÈS l'arrondi à 2 décimales, c'est-à-dire celle que MySQL enregistrera
        // (DECIMAL(5,2)). Sans cela, « 0,001 » passait la règle « positive » mais devenait 0.00 en base,
        // et la contrainte CHECK puissance_kwc > 0 provoquait une erreur fatale (bug corrigé après la revue de sécurité).
        if (!isset($errors['puissance_kwc'])) {
            $kwc = round($num('puissance_kwc'), 2);
            if ($kwc < 0.01 || $kwc > self::DECIMAL_MAX) {
                $errors['puissance_kwc'] = 'Entre 0,01 et 999,99 kWc.';
            }
        }
        if (!isset($errors['capacite_batterie_kwh']) && $v('capacite_batterie_kwh') !== '') {
            $kwh = round($num('capacite_batterie_kwh'), 2);
            if ($kwh < 0.01 || $kwh > self::DECIMAL_MAX) {
                $errors['capacite_batterie_kwh'] = 'Entre 0,01 et 999,99 kWh.';
            }
        }
        if (!isset($errors['places_recharge'])) {
            $places = (int) $v('places_recharge');
            if ($places < 1 || $places > self::PLACES_MAX) {
                $errors['places_recharge'] = 'Entre 1 et ' . self::PLACES_MAX . ' places.';
            }
        }
        if (!isset($errors['id_zone']) && !(new ZoneController())->exists((int) $v('id_zone'))) {
            $errors['id_zone'] = 'Veuillez choisir un gouvernorat.';
        }
        if ($errors !== []) {
            return $errors;
        }

        $inst->setIdZone((int) $v('id_zone'));
        $inst->setAdresse($v('adresse'));
        $inst->setPuissanceKwc(round($num('puissance_kwc'), 2));   // DECIMAL(5,2) : deux décimales
        $inst->setCapaciteBatterieKwh($v('capacite_batterie_kwh') === '' ? null : round($num('capacite_batterie_kwh'), 2));
        $inst->setPlacesRecharge((int) $v('places_recharge'));
        $inst->setDisponible($v('disponible') === '1');             // case à cocher : absente = indisponible
        return [];
    }

    /** Valeurs communes à l'INSERT et à l'UPDATE. @return array<string, mixed> */
    private function params(InstallationSolaireModel $inst): array
    {
        return [
            'zone'    => $inst->getIdZone(),
            'adresse' => $inst->getAdresse(),
            'kwc'     => $inst->getPuissanceKwc(),
            'kwh'     => $inst->getCapaciteBatterieKwh(),
            'places'  => $inst->getPlacesRecharge(),
            'dispo'   => $inst->isDisponible() ? 1 : 0,
        ];
    }

    /** Ajoute une notification (table commune à tous les modules). */
    private function notify(int $idUser, string $titre, string $message, string $lien): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO notification (id_utilisateur, titre, message, lien) VALUES (:u, :titre, :message, :lien)'
        );
        $stmt->execute([
            'u'       => $idUser,
            'titre'   => mb_substr($titre, 0, 150),
            'message' => $message,
            'lien'    => mb_substr($lien, 0, 255),
        ]);
    }
}
