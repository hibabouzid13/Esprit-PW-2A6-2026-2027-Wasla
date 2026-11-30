<?php
/**
 * controllers/CompteSolidaireController.php — Module 4 (Bechir)
 *
 * RÔLE DANS LE MVC : « C » (Controller) des comptes BÉNÉVOLE et PROPRIÉTAIRE SOLAIRE, gérés par le super admin.
 *
 * Ce ne sont PAS des tables : ce sont des lignes de « utilisateur » dont la colonne role vaut
 * 'benevole' ou 'proprietaire'. On réutilise donc le Model commun UserModel (aucun nouveau Model).
 *
 * Règles appliquées partout :
 *   - PÉRIMÈTRE : chaque requête de lecture / modification / suppression contient
 *     « AND role IN ('benevole', 'proprietaire') » → ces écrans ne peuvent jamais toucher un admin,
 *     un fournisseur, une entreprise, un agent STEG/SONEDE ;
 *   - le rôle vient d'une LISTE BLANCHE (self::ROLES), jamais d'une valeur libre du formulaire ;
 *   - mot de passe haché avec password_hash() (bcrypt + sel aléatoire), jamais stocké en clair ;
 *   - un propriétaire qui possède encore des installations ne peut pas perdre son rôle ;
 *   - suppression seulement si le compte n'a AUCUNE donnée liée (sinon : le suspendre).
 *
 * ---------------------------------------------------------------------------------------------
 * PARCOURS D'UNE REQUÊTE (exemple : l'admin crée un compte bénévole)
 *   1. Navigateur : POST index.php?action=admin-solidaire-form (champs + csrf_token).
 *   2. index.php  : session, contrôle du jeton CSRF, appel de la route.
 *   3. Route      : AuthController::requireRole(['admin']) puis (new CompteSolidaireController())->create($post).
 *   4. Contrôleur : validate() + gouvernorat existant + e-mail unique + rôle autorisé,
 *                   puis INSERT préparé avec password_hash().
 *   5. MySQL      : vérifie la clé UNIQUE sur email (erreur 1062 si deux envois simultanés).
 *   6. Retour     : [] → redirection vers la liste ; erreurs → formulaire réaffiché avec les messages.
 * ---------------------------------------------------------------------------------------------
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/ZoneController.php';
require_once __DIR__ . '/FournisseurController.php';   // pour réutiliser donneesLiees() (16 clés étrangères)
require_once __DIR__ . '/../models/UserModel.php';

class CompteSolidaireController extends Controller
{
    /** Rôles gérés par ces écrans (clé = valeur SQL, valeur = libellé). C'est la liste blanche. */
    public const ROLES = ['benevole' => 'Bénévole', 'proprietaire' => 'Propriétaire solaire'];

    /** Condition SQL du périmètre, écrite en dur (aucune valeur saisie dedans). */
    private const ROLE_SQL = "u.role IN ('benevole', 'proprietaire')";

    private const SELECT = 'SELECT u.*, z.nom_zone FROM utilisateur u LEFT JOIN zone z ON z.id_zone = u.id_zone';

    // ==============================================================
    // RÈGLES DE SAISIE (les mêmes dans la vue : data-rules)
    // ==============================================================

    /**
     * @param bool $isNew true = création (mot de passe exigé), false = modification (sans mot de passe)
     * @return array<string, string>
     */
    public static function rules(bool $isNew): array
    {
        $rules = [
            'role'      => 'required|in:' . implode(',', array_keys(self::ROLES)),
            'prenom'    => 'required|name',
            'nom'       => 'required|name',
            'email'     => 'required|email',
            'telephone' => 'phone',
            'id_zone'   => 'required|int',
            'adresse'   => 'max:255',
        ];
        if ($isNew) {
            $rules['password'] = 'required|password';
            $rules['password_confirm'] = 'required|match:password';
        }
        return $rules;
    }

    /** Règles du petit formulaire « attribuer le rôle à un citoyen existant ». */
    public static function attribuerRules(): array
    {
        return ['email_citoyen' => 'required|email', 'role_attribue' => 'required|in:' . implode(',', array_keys(self::ROLES))];
    }

    // ==============================================================
    // LECTURE
    // ==============================================================

    /** Un compte bénévole ou propriétaire ; null pour tout autre rôle (périmètre). */
    public function find(int $id): ?UserModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE u.id_utilisateur = :id AND ' . self::ROLE_SQL . ' LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? UserModel::fromArray($row) : null;
    }

    /**
     * Liste filtrée du Back Office.
     *
     * @param array<string, string> $filters role, statut (actif|suspendu), q
     * @return UserModel[]
     */
    public function search(array $filters = []): array
    {
        $where = [self::ROLE_SQL];
        $params = [];
        $role = (string) ($filters['role'] ?? '');
        if (isset(self::ROLES[$role])) {
            $where[] = 'u.role = :role';
            $params['role'] = $role;
        }
        $statut = (string) ($filters['statut'] ?? '');
        if (in_array($statut, ['actif', 'suspendu'], true)) {
            $where[] = 'u.statut_compte = :statut';
            $params['statut'] = $statut;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
            $where[] = '(u.nom LIKE :q1 OR u.prenom LIKE :q2 OR u.email LIKE :q3)';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        $stmt = $this->db->prepare(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY u.date_inscription DESC, u.id_utilisateur DESC');
        $stmt->execute($params);
        return array_map(fn (array $row) => UserModel::fromArray($row), $stmt->fetchAll());
    }

    /** @return array<string, int> rôle => nombre de comptes */
    public function countByRole(): array
    {
        $counts = array_fill_keys(array_keys(self::ROLES), 0);
        foreach ($this->db->query("SELECT role, COUNT(*) AS n FROM utilisateur u WHERE " . self::ROLE_SQL . ' GROUP BY role') as $row) {
            $counts[$row['role']] = (int) $row['n'];
        }
        return $counts;
    }

    /** Données liées au compte (libellé => nombre), calculées par FournisseurController (valable pour tout compte). */
    public function donneesLiees(int $id): array
    {
        return (new FournisseurController())->donneesLiees($id);
    }

    // ==============================================================
    // CRÉATION / MODIFICATION
    // ==============================================================

    /**
     * Création d'un compte par l'admin.
     *
     * @param array<string, string> $post $_POST nettoyé
     * @return array<string, string> erreurs ; vide = créé
     */
    public function create(array $post): array
    {
        $errors = $this->checkFields($post, self::rules(true), null);
        if ($errors !== []) {
            return $errors;
        }
        $stmt = $this->db->prepare(
            "INSERT INTO utilisateur (nom, prenom, email, telephone, mot_de_passe, role, statut_compte, id_zone, adresse)
             VALUES (:nom, :prenom, :email, :tel, :mdp, :role, 'actif', :zone, :adresse)"
        );
        try {
            // password_hash() : bcrypt avec un sel aléatoire ; le résultat commence par « $2y$ »
            $stmt->execute($this->fields($post) + ['mdp' => password_hash($post['password'] ?? '', PASSWORD_DEFAULT)]);
        } catch (PDOException $e) {
            return $this->duplicateError($e);   // e-mail déjà pris entre le contrôle et l'INSERT
        }
        return [];
    }

    /**
     * Modification des coordonnées et du rôle (jamais du mot de passe).
     *
     * @return array<string, string>
     */
    public function update(UserModel $compte, array $post): array
    {
        $errors = $this->checkFields($post, self::rules(false), $compte->getIdUtilisateur());
        if (!isset($errors['role']) && $compte->getRole() === 'proprietaire' && trim($post['role'] ?? '') !== 'proprietaire'
            && $this->countInstallations($compte->getIdUtilisateur()) > 0) {
            $errors['role'] = 'Ce propriétaire possède encore des installations : supprimez-les avant de changer son rôle.';
        }
        if ($errors !== []) {
            return $errors;
        }
        $stmt = $this->db->prepare(
            'UPDATE utilisateur u
                SET u.nom = :nom, u.prenom = :prenom, u.email = :email, u.telephone = :tel, u.role = :role,
                    u.id_zone = :zone, u.adresse = :adresse
              WHERE u.id_utilisateur = :id AND ' . self::ROLE_SQL
        );
        try {
            $stmt->execute($this->fields($post) + ['id' => $compte->getIdUtilisateur()]);
        } catch (PDOException $e) {
            return $this->duplicateError($e);
        }
        return [];
    }

    // ==============================================================
    // ATTRIBUER / RETIRER LE RÔLE
    // ==============================================================

    /**
     * Donne le rôle bénévole ou propriétaire à un compte CITOYEN existant (retrouvé par son e-mail).
     *
     * @param array<string, string> $post email_citoyen, role_attribue
     * @return array<string, string> erreurs ; vide = rôle attribué
     */
    public function attribuer(array $post): array
    {
        $errors = $this->validate($post, self::attribuerRules());
        if ($errors !== []) {
            return $errors;
        }
        $role = trim($post['role_attribue']);
        // « AND role = 'citoyen' » : on ne peut pas transformer un admin ou un fournisseur
        $stmt = $this->db->prepare("SELECT * FROM utilisateur WHERE email = :email AND role = 'citoyen' LIMIT 1");
        $stmt->execute(['email' => mb_strtolower(trim($post['email_citoyen']))]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['email_citoyen' => 'Aucun compte citoyen avec cette adresse e-mail.'];
        }
        $citoyen = UserModel::fromArray($row);

        $upd = $this->db->prepare("UPDATE utilisateur SET role = :role WHERE id_utilisateur = :id AND role = 'citoyen'");
        $upd->execute(['role' => $role, 'id' => $citoyen->getIdUtilisateur()]);

        $this->notify(
            $citoyen->getIdUtilisateur(),
            'Nouveau rôle : ' . self::ROLES[$role],
            $role === 'proprietaire'
                ? "Vous êtes maintenant propriétaire solaire sur WASLA : déclarez vos installations pour proposer des recharges."
                : "Vous êtes maintenant bénévole sur WASLA : vous pouvez répondre aux demandes d'aide du Relais.",
            $role === 'proprietaire' ? url('installations') : url('relais', ['tab' => 'demande'])
        );
        return [];
    }

    /**
     * Le compte redevient « citoyen ». Refusé pour un propriétaire qui a encore des installations.
     *
     * @return string|null erreur, ou null si c'est fait
     */
    public function retirer(UserModel $compte): ?string
    {
        if ($compte->getRole() === 'proprietaire' && $this->countInstallations($compte->getIdUtilisateur()) > 0) {
            return 'Ce propriétaire possède encore des installations : supprimez-les avant de lui retirer son rôle, ou suspendez le compte.';
        }
        $stmt = $this->db->prepare("UPDATE utilisateur u SET u.role = 'citoyen' WHERE u.id_utilisateur = :id AND " . self::ROLE_SQL);
        $stmt->execute(['id' => $compte->getIdUtilisateur()]);
        $this->notify(
            $compte->getIdUtilisateur(),
            'Rôle retiré',
            'Votre rôle « ' . self::ROLES[$compte->getRole()] . ' » a été retiré : votre compte est maintenant un compte citoyen.',
            url('mon-compte')
        );
        return null;
    }

    // ==============================================================
    // MOT DE PASSE (le bénévole ou le propriétaire connecté change le sien)
    // ==============================================================

    /** Règles du formulaire « Changer mon mot de passe » (les mêmes que pour les fournisseurs). */
    public static function passwordRules(): array
    {
        return [
            'current_password' => 'required',
            'password'         => 'required|password',
            'password_confirm' => 'required|match:password',
        ];
    }

    /**
     * Change le mot de passe de l'utilisateur CONNECTÉ.
     *
     * Sécurité :
     *   - l'id vient de la session ($current), jamais du formulaire : on ne peut changer que SON mot de passe ;
     *   - le mot de passe actuel est exigé et vérifié avec password_verify() (protège une session laissée ouverte) ;
     *   - le nouveau est haché avec password_hash() avant l'UPDATE ;
     *   - session_regenerate_id(true) : nouvel identifiant de session après un changement sensible.
     *
     * @param UserModel             $current utilisateur connecté (AuthController::currentUser(), relu en base)
     * @param array<string, string> $post    current_password, password, password_confirm
     * @return array<string, string> erreurs ; vide = mot de passe changé
     */
    public function changePassword(UserModel $current, array $post): array
    {
        if (!isset(self::ROLES[$current->getRole()])) {
            return ['form' => 'Cette page est réservée aux bénévoles et aux propriétaires solaires.'];
        }
        $errors = $this->validate($post, self::passwordRules());
        // password_verify() compare le texte saisi au hachage enregistré, sans jamais le « déchiffrer »
        if (!isset($errors['current_password']) && !password_verify($post['current_password'] ?? '', $current->getMotDePasse())) {
            $errors['current_password'] = 'Mot de passe actuel incorrect.';
        }
        if (!isset($errors['password']) && !isset($errors['current_password'])
            && password_verify($post['password'] ?? '', $current->getMotDePasse())) {
            $errors['password'] = "Choisissez un mot de passe différent de l'actuel.";
        }
        if (isset($errors['password_confirm']) && $errors['password_confirm'] === 'Les deux valeurs ne correspondent pas.') {
            $errors['password_confirm'] = 'Les mots de passe ne correspondent pas.';
        }
        if ($errors !== []) {
            return $errors;
        }
        $stmt = $this->db->prepare('UPDATE utilisateur u SET u.mot_de_passe = :mdp WHERE u.id_utilisateur = :id AND ' . self::ROLE_SQL);
        $stmt->execute(['mdp' => password_hash($post['password'], PASSWORD_DEFAULT), 'id' => $current->getIdUtilisateur()]);
        session_regenerate_id(true);
        return [];
    }

    // ==============================================================
    // STATUT ET SUPPRESSION
    // ==============================================================

    /** Suspendre / réactiver. @return bool true si un compte du périmètre a été trouvé */
    public function setStatut(int $id, string $statut): bool
    {
        if (!in_array($statut, ['actif', 'suspendu'], true) || $this->find($id) === null) {
            return false;
        }
        $stmt = $this->db->prepare('UPDATE utilisateur u SET u.statut_compte = :s WHERE u.id_utilisateur = :id AND ' . self::ROLE_SQL);
        $stmt->execute(['s' => $statut, 'id' => $id]);
        return true;
    }

    /**
     * Suppression sûre : transaction + verrou FOR UPDATE, puis contrôle des données liées.
     * Sans ce contrôle, les clés étrangères en ON DELETE CASCADE effaceraient ses réponses, installations…
     *
     * @return string|null erreur, ou null si supprimé
     */
    public function delete(int $id): ?string
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT u.id_utilisateur FROM utilisateur u WHERE u.id_utilisateur = :id AND ' . self::ROLE_SQL . ' FOR UPDATE');
            $stmt->execute(['id' => $id]);
            if ($stmt->fetch() === false) {
                $erreur = 'Compte introuvable.';
            } elseif ($this->donneesLiees($id) !== []) {
                $erreur = 'Ce compte a des données (réponses, installations, notifications…) : suspendez-le plutôt.';
            } else {
                $del = $this->db->prepare('DELETE u FROM utilisateur u WHERE u.id_utilisateur = :id AND ' . self::ROLE_SQL);
                $del->execute(['id' => $id]);
                $erreur = null;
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

    // ==============================================================
    // OUTILS PRIVÉS
    // ==============================================================

    /**
     * Validation commune + gouvernorat existant + e-mail unique.
     *
     * @param int|null $exceptId id du compte modifié (son propre e-mail n'est pas un doublon)
     * @return array<string, string>
     */
    private function checkFields(array $post, array $rules, ?int $exceptId): array
    {
        $errors = $this->validate($post, $rules);
        if (!isset($errors['id_zone']) && !(new ZoneController())->exists((int) ($post['id_zone'] ?? 0))) {
            $errors['id_zone'] = 'Veuillez choisir un gouvernorat.';
        }
        if (!isset($errors['email'])) {
            $stmt = $this->db->prepare('SELECT 1 FROM utilisateur WHERE email = :email AND id_utilisateur <> :id LIMIT 1');
            $stmt->execute(['email' => mb_strtolower(trim($post['email'] ?? '')), 'id' => $exceptId ?? 0]);
            if ($stmt->fetchColumn()) {
                $errors['email'] = 'Un compte existe déjà avec cette adresse e-mail.';
            }
        }
        if (isset($errors['password_confirm']) && $errors['password_confirm'] === 'Les deux valeurs ne correspondent pas.') {
            $errors['password_confirm'] = 'Les mots de passe ne correspondent pas.';
        }
        return $errors;
    }

    /** Valeurs nettoyées pour l'INSERT et l'UPDATE. @return array<string, mixed> */
    private function fields(array $post): array
    {
        $tel = preg_replace('/[\s.-]/', '', trim($post['telephone'] ?? '')) ?? '';
        return [
            'nom'     => trim($post['nom'] ?? ''),
            'prenom'  => trim($post['prenom'] ?? ''),
            'email'   => mb_strtolower(trim($post['email'] ?? '')),
            'tel'     => $tel === '' ? null : $tel,
            'role'    => trim($post['role'] ?? ''),   // déjà validé par la règle in:benevole,proprietaire
            'zone'    => (int) ($post['id_zone'] ?? 0),
            'adresse' => trim($post['adresse'] ?? '') ?: null,
        ];
    }

    private function countInstallations(int $id): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM installation_solaire WHERE id_utilisateur = :id');
        $stmt->execute(['id' => $id]);
        return (int) $stmt->fetchColumn();
    }

    /** Erreur MySQL 1062 (clé UNIQUE email) → message sous le champ ; toute autre erreur remonte. */
    private function duplicateError(PDOException $e): array
    {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
            return ['email' => 'Un compte existe déjà avec cette adresse e-mail.'];
        }
        throw $e;
    }

    private function notify(int $idUser, string $titre, string $message, string $lien): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO notification (id_utilisateur, titre, message, lien) VALUES (:u, :titre, :message, :lien)'
        );
        $stmt->execute(['u' => $idUser, 'titre' => mb_substr($titre, 0, 150), 'message' => $message, 'lien' => mb_substr($lien, 0, 255)]);
    }
}
