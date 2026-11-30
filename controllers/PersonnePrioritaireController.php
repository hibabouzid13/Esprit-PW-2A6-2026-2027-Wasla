<?php
/**
 * controllers/PersonnePrioritaireController.php — Module 4 (Bechir)
 *
 * RÔLE DANS LE MVC : c'est le « C » (Controller) de l'entité « personne prioritaire ».
 * Il contient TOUT ce qui n'est ni de la donnée pure (Model) ni de l'affichage (View) :
 *   - les requêtes SQL préparées (PDO) sur la table personne_prioritaire ;
 *   - la validation côté serveur des formulaires ;
 *   - les règles métier (qui peut modifier, supprimer, vérifier… et quand) ;
 *   - le masquage des données personnelles dans les listes ;
 *   - les notifications envoyées au déclarant (table commune notification).
 *
 * ---------------------------------------------------------------------------------------------
 * PARCOURS D'UNE REQUÊTE (exemple : un citoyen enregistre une personne prioritaire)
 *
 *   1. Navigateur : le formulaire de views/frontoffice/pages/assistance/sante.php est envoyé
 *      en POST vers index.php?action=sante (champs + jeton caché csrf_token).
 *   2. index.php : démarre la session, vérifie le jeton CSRF (sinon refus), puis cherche la clé
 *      'sante' dans les tableaux renvoyés par routes/*.php et exécute la fonction trouvée.
 *   3. routes/module4.php, 'sante' : AuthController::requireRole(...) vérifie que l'utilisateur est
 *      connecté avec un rôle autorisé, puis appelle (new PersonnePrioritaireController())->create(...).
 *   4. Ce contrôleur : validate() + contrôles métier ; si tout est bon, INSERT préparé via PDO
 *      ($this->db, la connexion unique fournie par Database::getConnexion()).
 *   5. MySQL : exécute la requête, vérifie les contraintes (clés étrangères, CHECK consentement = 1…).
 *   6. Retour : create() renvoie [] (succès) → la route redirige (Post-Redirect-Get) vers sante ;
 *      sinon elle renvoie les erreurs → la route réaffiche la vue avec un message sous chaque champ.
 * ---------------------------------------------------------------------------------------------
 *
 * Statuts (colonne statut) et droits :
 *   en_attente → le déclarant peut modifier / supprimer ; l'admin vérifie (et ajuste la priorité)
 *   verifiee   → le déclarant peut modifier (la déclaration REPASSE en_attente) / supprimer
 *   en_cours   → le déclarant peut seulement supprimer
 *   resolue    → le déclarant peut seulement supprimer
 *   L'administrateur peut choisir n'importe quel statut et supprimer.
 */

declare(strict_types=1);

// require_once : inclut le fichier UNE seule fois, même si on le demande plusieurs fois
// (sinon PHP signalerait « classe déjà déclarée »). L'autoload d'index.php le ferait aussi,
// mais l'écrire rend les dépendances du fichier visibles.
require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/ZoneController.php';
require_once __DIR__ . '/../models/PersonnePrioritaireModel.php';
require_once __DIR__ . '/../models/UserModel.php';

// « extends Controller » : on hérite de $this->db (connexion PDO) et de validate().
class PersonnePrioritaireController extends Controller
{
    /** Rôles du Front Office qui peuvent déclarer une personne prioritaire. */
    public const DECLARANT_ROLES = ['citoyen', 'benevole', 'fournisseur', 'proprietaire', 'entreprise'];

    /** Statuts dans lesquels le déclarant peut encore modifier sa déclaration. */
    private const EDITABLE_STATUTS = ['en_attente', 'verifiee'];

    /** Autonomie maximale acceptée (heures) et première année de naissance acceptée. */
    private const AUTONOMIE_MAX = 72;
    private const ANNEE_MIN = 1900;   // même borne que la contrainte CHECK de la table

    /**
     * Requête de base : la déclaration + le nom du gouvernorat + le déclarant.
     * JOIN zone        : chaque déclaration a obligatoirement une zone (id_zone NOT NULL).
     * JOIN utilisateur : pour afficher le déclarant dans le Back Office.
     * « private const » : utilisable seulement dans cette classe, avec self::SELECT.
     */
    private const SELECT =
        'SELECT p.*, z.nom_zone,
                u.prenom AS declarant_prenom, u.nom AS declarant_nom, u.email AS declarant_email
           FROM personne_prioritaire p
           JOIN zone z        ON z.id_zone = p.id_zone
           JOIN utilisateur u ON u.id_utilisateur = p.id_utilisateur';

    // ==============================================================
    // RÈGLES DE SAISIE (les MÊMES dans la vue : attribut data-rules lu par validation.js)
    // ==============================================================

    /**
     * Règles du formulaire, au format de Controller::validate() (séparées par « | »).
     * Les règles « in: » sont fabriquées à partir des constantes du Model : si une valeur ENUM change,
     * la liste déroulante ET la validation changent ensemble.
     *
     * @param bool $isNew true pour une déclaration (consentement exigé), false pour une modification
     * @return array<string, string> champ => règles
     */
    public static function rules(bool $isNew): array
    {
        $rules = [
            'pour_qui'            => 'required|in:' . implode(',', array_keys(PersonnePrioritaireModel::POUR_QUI)),
            'prenom'              => 'required|name',
            'nom'                 => 'required|name',
            'annee_naissance'     => 'required|int',
            'lien'                => 'max:50',      // exigé seulement « pour un proche » : contrôlé dans fill()
            'telephone'           => 'required|phone',
            'id_zone'             => 'required|int',
            'quartier'            => 'required|min:2|max:100',
            'adresse'             => 'required|min:6|max:255',
            'besoin'              => 'required|in:' . implode(',', array_keys(PersonnePrioritaireModel::BESOINS)),
            'ressource'           => 'required|in:' . implode(',', array_keys(PersonnePrioritaireModel::RESSOURCES)),
            'autonomie_heures'    => 'int',
            'priorite'            => 'required|in:' . implode(',', array_keys(PersonnePrioritaireModel::PRIORITES)),
            'description'         => 'max:1000',
            'contact_urgence_nom' => 'name',
            'contact_urgence_tel' => 'phone',
        ];
        if ($isNew) {
            // La table impose consentement = 1 (CHECK) : sans accord, aucune donnée de santé n'est enregistrée
            $rules['consentement'] = 'accepted';
        }
        return $rules;
    }

    // ==============================================================
    // LECTURE (Read)
    // ==============================================================

    /**
     * Une déclaration par son identifiant (ou null si elle n'existe pas).
     *
     * prepare() envoie la requête à MySQL avec un MARQUEUR (:id) à la place de la valeur ;
     * execute() envoie ensuite la valeur séparément. MySQL ne la lit jamais comme du SQL :
     * c'est ce qui empêche l'injection SQL (ex. id = "1 OR 1=1").
     * fetch() lit UNE ligne (tableau associatif) ou false s'il n'y en a pas.
     */
    public function findById(int $id): ?PersonnePrioritaireModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE p.id_personne = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? PersonnePrioritaireModel::fromArray($row) : null;
    }

    /**
     * Les déclarations faites PAR un utilisateur (onglet « Mes déclarations »).
     * Le filtre id_utilisateur = :me garantit qu'on ne voit jamais celles des autres.
     * fetchAll() lit TOUTES les lignes ; array_map les transforme une à une en objets.
     *
     * @return PersonnePrioritaireModel[]
     */
    public function getMine(int $idUser): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE p.id_utilisateur = :me ORDER BY p.date_creation DESC, p.id_personne DESC');
        $stmt->execute(['me' => $idUser]);
        return array_map(fn (array $row) => PersonnePrioritaireModel::fromArray($row), $stmt->fetchAll());
    }

    /**
     * Toutes les déclarations (Back Office), avec filtres facultatifs.
     * Chaque filtre ajoute une condition AVEC marqueur : aucune valeur reçue n'est collée dans le SQL.
     *
     * @param array<string, string> $filters statut, priorite, besoin, id_zone, q (recherche)
     * @return PersonnePrioritaireModel[]
     */
    public function getAll(array $filters = []): array
    {
        $where = ['1 = 1'];   // condition toujours vraie : permet d'ajouter « AND … » sans cas particulier
        $params = [];

        // Liste blanche : on n'accepte qu'une valeur présente dans les constantes du Model
        foreach (['statut' => PersonnePrioritaireModel::STATUTS, 'priorite' => PersonnePrioritaireModel::PRIORITES,
                  'besoin' => PersonnePrioritaireModel::BESOINS] as $col => $allowed) {
            $value = (string) ($filters[$col] ?? '');
            if (isset($allowed[$value])) {
                $where[] = "p.$col = :$col";   // $col vient de notre tableau ci-dessus, jamais de l'utilisateur
                $params[$col] = $value;
            }
        }
        $idZone = (string) ($filters['id_zone'] ?? '');
        if (ctype_digit($idZone)) {
            $where[] = 'p.id_zone = :zone';
            $params['zone'] = (int) $idZone;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            // Avec de vraies requêtes préparées, un marqueur ne peut servir qu'une fois : q1, q2, q3
            // addcslashes() neutralise % et _ (jokers de LIKE) tapés par l'utilisateur
            $like = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
            $where[] = '(p.nom LIKE :q1 OR p.prenom LIKE :q2 OR p.quartier LIKE :q3)';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }

        // Les cas critiques non encore résolus en premier (FIELD() = ordre personnalisé)
        $stmt = $this->db->prepare(
            self::SELECT . ' WHERE ' . implode(' AND ', $where) . "
             ORDER BY p.statut = 'resolue', FIELD(p.priorite, 'critique', 'elevee', 'moderee'), p.date_creation DESC"
        );
        $stmt->execute($params);
        return array_map(fn (array $row) => PersonnePrioritaireModel::fromArray($row), $stmt->fetchAll());
    }

    /**
     * Nombre de déclarations par statut (compteurs de la page publique et du Back Office).
     * Ce ne sont que des chiffres : aucune donnée personnelle n'est exposée.
     * query() suffit ici : la requête ne contient aucune valeur venant de l'utilisateur.
     *
     * @return array<string, int> statut => nombre (tous les statuts, même à 0)
     */
    public function countByStatut(): array
    {
        $counts = array_fill_keys(array_keys(PersonnePrioritaireModel::STATUTS), 0);
        foreach ($this->db->query('SELECT statut, COUNT(*) AS n FROM personne_prioritaire GROUP BY statut') as $row) {
            $counts[$row['statut']] = (int) $row['n'];
        }
        return $counts;
    }

    // ==============================================================
    // CRÉATION (Create)
    // ==============================================================

    /**
     * Nouvelle déclaration par l'utilisateur connecté.
     *
     * @param array<string, string> $post $_POST nettoyé par la route (uniquement des textes)
     * @param UserModel             $user l'utilisateur connecté (vient de la SESSION, jamais du formulaire)
     * @return array<string, string> erreurs par champ ; tableau vide = déclaration enregistrée
     */
    public function create(array $post, UserModel $user): array
    {
        if (!in_array($user->getRole(), self::DECLARANT_ROLES, true)) {
            return ['form' => 'Votre compte ne permet pas de déclarer une personne prioritaire.'];
        }
        $p = new PersonnePrioritaireModel();
        $errors = $this->fill($p, $post, true);
        if ($errors !== []) {
            return $errors;
        }
        // Valeurs écrites par le serveur, jamais lues dans le formulaire :
        $p->setIdUtilisateur($user->getIdUtilisateur());   // le déclarant = l'utilisateur de la session
        $p->setStatut('en_attente');                       // toute déclaration doit être vérifiée par l'admin
        $p->setConsentement(true);

        $stmt = $this->db->prepare(
            'INSERT INTO personne_prioritaire
                (id_utilisateur, pour_qui, nom, prenom, annee_naissance, lien, telephone, id_zone, quartier, adresse,
                 besoin, ressource, autonomie_heures, priorite, description, contact_urgence_nom, contact_urgence_tel,
                 consentement, statut)
             VALUES
                (:id_utilisateur, :pour_qui, :nom, :prenom, :annee, :lien, :telephone, :id_zone, :quartier, :adresse,
                 :besoin, :ressource, :autonomie, :priorite, :description, :cu_nom, :cu_tel,
                 1, :statut)'
        );
        $stmt->execute($this->params($p) + [
            'id_utilisateur' => $p->getIdUtilisateur(),
            'statut'         => $p->getStatut(),
        ]);
        return [];
    }

    // ==============================================================
    // MODIFICATION (Update)
    // ==============================================================

    /**
     * Modification par son déclarant, tant que le statut le permet.
     * Une déclaration déjà vérifiée qui est modifiée repasse « en_attente » : l'administrateur doit
     * revérifier les nouvelles informations (ex. la priorité a été changée en « critique »).
     *
     * @param PersonnePrioritaireModel $p    la déclaration lue en base (findById)
     * @param array<string, string>    $post $_POST nettoyé
     * @param UserModel                $user utilisateur connecté
     * @return array<string, string> erreurs ; vide = modifiée
     */
    public function update(PersonnePrioritaireModel $p, array $post, UserModel $user): array
    {
        if (!$this->canEdit($p, $user)) {
            return ['form' => 'Cette déclaration ne peut plus être modifiée.'];
        }
        $errors = $this->fill($p, $post, false);
        if ($errors !== []) {
            return $errors;
        }
        // « AND id_utilisateur = :me » : double sécurité, la requête ne peut toucher QUE ses propres lignes
        $stmt = $this->db->prepare(
            "UPDATE personne_prioritaire
                SET pour_qui = :pour_qui, nom = :nom, prenom = :prenom, annee_naissance = :annee, lien = :lien,
                    telephone = :telephone, id_zone = :id_zone, quartier = :quartier, adresse = :adresse,
                    besoin = :besoin, ressource = :ressource, autonomie_heures = :autonomie, priorite = :priorite,
                    description = :description, contact_urgence_nom = :cu_nom, contact_urgence_tel = :cu_tel,
                    statut = 'en_attente'
              WHERE id_personne = :id AND id_utilisateur = :me"
        );
        $stmt->execute($this->params($p) + ['id' => $p->getIdPersonne(), 'me' => $user->getIdUtilisateur()]);
        return [];
    }

    /**
     * Changement de statut et/ou de priorité par l'administrateur (vérification, suivi).
     *
     * @param string $statut   nouveau statut (doit exister dans PersonnePrioritaireModel::STATUTS)
     * @param string $priorite priorité confirmée par l'administrateur
     * @return string|null message d'erreur, ou null si c'est enregistré
     */
    public function changeStatut(PersonnePrioritaireModel $p, string $statut, string $priorite, UserModel $admin): ?string
    {
        if ($admin->getRole() !== 'admin') {
            return "Seul l'administrateur peut vérifier une déclaration.";
        }
        if (!isset(PersonnePrioritaireModel::STATUTS[$statut]) || !isset(PersonnePrioritaireModel::PRIORITES[$priorite])) {
            return 'Statut ou priorité non autorisé.';
        }
        if ($statut === $p->getStatut() && $priorite === $p->getPriorite()) {
            return 'Aucun changement à enregistrer.';
        }
        $stmt = $this->db->prepare('UPDATE personne_prioritaire SET statut = :statut, priorite = :priorite WHERE id_personne = :id');
        $stmt->execute(['statut' => $statut, 'priorite' => $priorite, 'id' => $p->getIdPersonne()]);

        // Notification au déclarant. CONFIDENTIALITÉ : aucun détail de santé (besoin, appareil…) dans le texte,
        // seulement le prénom et le nouveau statut.
        if ($statut !== $p->getStatut()) {
            $this->notify(
                $p->getIdUtilisateur(),
                'Priorité santé : ' . PersonnePrioritaireModel::STATUTS[$statut],
                'Votre déclaration pour ' . $p->getPrenom() . ' est maintenant : '
                    . mb_strtolower(PersonnePrioritaireModel::STATUTS[$statut]) . '.',
                url('sante', [], 'mes-declarations')
            );
        }
        return null;
    }

    // ==============================================================
    // SUPPRESSION (Delete)
    // ==============================================================

    /**
     * Suppression par le déclarant (à tout moment : il garde la maîtrise de ses données de santé)
     * ou par l'administrateur.
     *
     * @return bool true si la ligne a été supprimée, false si l'utilisateur n'en a pas le droit
     */
    public function delete(PersonnePrioritaireModel $p, UserModel $user): bool
    {
        if (!$this->canDelete($p, $user)) {
            return false;
        }
        $stmt = $this->db->prepare('DELETE FROM personne_prioritaire WHERE id_personne = :id');
        $stmt->execute(['id' => $p->getIdPersonne()]);
        return true;
    }

    // ==============================================================
    // DROITS (utilisés par les routes ET par les vues pour afficher ou non les boutons)
    // ==============================================================

    /** true si $u est le déclarant de $p. « ?UserModel » : $u peut être null (visiteur). */
    public function isOwner(PersonnePrioritaireModel $p, ?UserModel $u): bool
    {
        return $u !== null && $p->getIdUtilisateur() === $u->getIdUtilisateur();
    }

    public function canEdit(PersonnePrioritaireModel $p, ?UserModel $u): bool
    {
        return $this->isOwner($p, $u) && in_array($p->getStatut(), self::EDITABLE_STATUTS, true);
    }

    public function canDelete(PersonnePrioritaireModel $p, ?UserModel $u): bool
    {
        return $u !== null && ($this->isOwner($p, $u) || $u->getRole() === 'admin');
    }

    // ==============================================================
    // CONFIDENTIALITÉ : masquage dans les listes
    // ==============================================================

    /** « Fatma Ben Salah » → « Fatma B. » (la fiche détaillée affiche le nom complet). */
    public static function masquerNom(string $prenom, string $nom): string
    {
        return $prenom . ' ' . mb_strtoupper(mb_substr($nom, 0, 1)) . '.';
    }

    /** « 22123457 » → « 22 ··· 457 » : assez pour reconnaître le numéro, pas pour l'utiliser. */
    public static function masquerTelephone(?string $tel): string
    {
        $digits = preg_replace('/\D/', '', (string) $tel) ?? '';
        return strlen($digits) < 5 ? '—' : substr($digits, 0, 2) . ' ··· ' . substr($digits, -3);
    }

    // ==============================================================
    // OUTILS PRIVÉS
    // ==============================================================

    /**
     * Valide $post puis, si tout est correct, remplit l'objet $p.
     * D'abord les règles génériques (validate), ensuite les contrôles que seul le serveur sait faire.
     * Les erreurs sont un tableau champ => message, affiché par fieldError() dans la vue.
     *
     * @param array<string, string> $post
     * @return array<string, string>
     */
    private function fill(PersonnePrioritaireModel $p, array $post, bool $isNew): array
    {
        $errors = $this->validate($post, self::rules($isNew));
        $v = fn (string $key): string => trim($post[$key] ?? '');   // petite fonction de lecture

        // Année de naissance : la règle « int » ne vérifie pas l'intervalle → contrôle ici
        if (!isset($errors['annee_naissance'])) {
            $annee = (int) $v('annee_naissance');
            if ($annee < self::ANNEE_MIN || $annee > (int) date('Y')) {
                $errors['annee_naissance'] = 'Année comprise entre ' . self::ANNEE_MIN . ' et ' . date('Y') . '.';
            }
        }
        // « Pour un proche » : on doit savoir quel est le lien avec le déclarant
        if (!isset($errors['pour_qui']) && !isset($errors['lien']) && $v('pour_qui') === 'proche' && $v('lien') === '') {
            $errors['lien'] = 'Précisez votre lien avec cette personne.';
        }
        // Autonomie : nombre d'heures réaliste (et compatible avec la colonne SMALLINT)
        if (!isset($errors['autonomie_heures']) && $v('autonomie_heures') !== '') {
            $h = (int) $v('autonomie_heures');
            if ($h < 0 || $h > self::AUTONOMIE_MAX) {
                $errors['autonomie_heures'] = 'Entre 0 et ' . self::AUTONOMIE_MAX . ' heures.';
            }
        }
        // Contact d'urgence : les deux champs vont ensemble (un nom sans numéro est inutile aux secours)
        if (!isset($errors['contact_urgence_nom']) && !isset($errors['contact_urgence_tel'])) {
            if ($v('contact_urgence_nom') !== '' && $v('contact_urgence_tel') === '') {
                $errors['contact_urgence_tel'] = 'Indiquez le téléphone de ce contact.';
            } elseif ($v('contact_urgence_nom') === '' && $v('contact_urgence_tel') !== '') {
                $errors['contact_urgence_nom'] = 'Indiquez le nom de ce contact.';
            }
        }
        // Le gouvernorat doit exister dans la table zone (la liste déroulante peut être modifiée par l'utilisateur)
        if (!isset($errors['id_zone']) && !(new ZoneController())->exists((int) $v('id_zone'))) {
            $errors['id_zone'] = 'Veuillez choisir un gouvernorat.';
        }

        if ($errors !== []) {
            return $errors;   // on ne remplit pas l'objet : la route réaffiche le formulaire
        }

        $pourQui = $v('pour_qui');
        $p->setPourQui($pourQui);
        $p->setPrenom($v('prenom'));
        $p->setNom($v('nom'));
        $p->setAnneeNaissance((int) $v('annee_naissance'));
        $p->setLien($pourQui === 'proche' ? $v('lien') : null);   // « moi » : pas de lien
        $p->setTelephone((string) self::normalizePhone($v('telephone')));
        $p->setIdZone((int) $v('id_zone'));
        $p->setQuartier($v('quartier'));
        $p->setAdresse($v('adresse'));
        $p->setBesoin($v('besoin'));
        $p->setRessource($v('ressource'));
        $p->setAutonomieHeures($v('autonomie_heures') === '' ? null : (int) $v('autonomie_heures'));
        $p->setPriorite($v('priorite'));
        $p->setDescription($v('description') ?: null);   // chaîne vide → NULL en base
        $p->setContactUrgenceNom($v('contact_urgence_nom') ?: null);
        $p->setContactUrgenceTel(self::normalizePhone($v('contact_urgence_tel')));
        return [];
    }

    /**
     * Valeurs communes à l'INSERT et à l'UPDATE (mêmes noms de marqueurs dans les deux requêtes).
     *
     * @return array<string, mixed>
     */
    private function params(PersonnePrioritaireModel $p): array
    {
        return [
            'pour_qui'    => $p->getPourQui(),
            'nom'         => $p->getNom(),
            'prenom'      => $p->getPrenom(),
            'annee'       => $p->getAnneeNaissance(),
            'lien'        => $p->getLien(),
            'telephone'   => $p->getTelephone(),
            'id_zone'     => $p->getIdZone(),
            'quartier'    => $p->getQuartier(),
            'adresse'     => $p->getAdresse(),
            'besoin'      => $p->getBesoin(),
            'ressource'   => $p->getRessource(),
            'autonomie'   => $p->getAutonomieHeures(),
            'priorite'    => $p->getPriorite(),
            'description' => $p->getDescription(),
            'cu_nom'      => $p->getContactUrgenceNom(),
            'cu_tel'      => $p->getContactUrgenceTel(),
        ];
    }

    /** « 22 123 456 » → « 22123456 » ; chaîne vide → null. */
    private static function normalizePhone(string $phone): ?string
    {
        $clean = preg_replace('/[\s.-]/', '', trim($phone)) ?? '';
        return $clean === '' ? null : $clean;
    }

    /** Ajoute une notification (table commune à tous les modules). */
    private function notify(int $idUser, string $titre, string $message, string $lien): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO notification (id_utilisateur, titre, message, lien) VALUES (:u, :titre, :message, :lien)'
        );
        $stmt->execute([
            'u'       => $idUser,
            'titre'   => mb_substr($titre, 0, 150),   // la colonne titre fait 150 caractères
            'message' => $message,
            'lien'    => mb_substr($lien, 0, 255),
        ]);
    }
}
