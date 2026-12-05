<?php
/**
 * controllers/ReclamationController.php — Module 2 (Hiba)
 * CRUD de l'entité Réclamation, 2e entité du module, liée à Facture par la clé étrangère id_facture.
 *
 *  - Front Office (citoyen) : il crée, consulte, modifie et supprime SES réclamations.
 *    Modifier / supprimer : seulement tant que la réclamation est « en attente ».
 *  - Back Office : l'agent répond (en cours, acceptée, refusée) dans son périmètre :
 *    admin = toutes ; STEG = factures d'électricité ; SONEDE = factures d'eau.
 *
 * La table reclamation n'a PAS de colonne « citoyen » : le titulaire est retrouvé par la
 * JOINTURE reclamation → facture → utilisateur. Toutes les requêtes passent donc par facture,
 * et le périmètre (FactureController::scopeFor) s'applique à la facture jointe.
 *
 * Règles métier :
 *  - une seule réclamation ouverte (en attente / en cours) par facture : après une réponse,
 *    une nouvelle réclamation est possible (relation 1-N) ;
 *  - le montant contesté ne dépasse jamais le montant de la facture ;
 *  - une réclamation acceptée ou refusée est définitive.
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/FactureController.php';
require_once __DIR__ . '/../models/ReclamationModel.php';
require_once __DIR__ . '/../models/FactureModel.php';

class ReclamationController extends Controller
{
    /** Règles du formulaire citoyen (mêmes noms que data-rules dans la vue). */
    public const RULES = [
        'id_facture'       => 'required|int',
        'motif'            => 'required|in:montant_eleve,erreur_releve,deja_payee,compteur_defectueux,autre',
        'montant_conteste' => 'decimal|positive',
        'description'      => 'required|min:20|max:1000',
    ];

    /** Règles du formulaire de réponse de l'agent. */
    public const RULES_REPONSE = [
        'statut'  => 'required|in:en_cours,acceptee,refusee',
        'reponse' => 'max:1000',
    ];

    /**
     * Messages : source unique pour PHP (verifier) et pour JavaScript (attributs data-message-* des vues).
     * Clé = champ, puis règle.
     */
    public const MESSAGES = [
        'id_facture'       => ['required' => 'Choisissez la facture que vous contestez.',
                               'int'      => 'Choisissez la facture que vous contestez.'],
        'motif'            => ['required' => 'Choisissez le motif de votre réclamation.',
                               'in'       => 'Choisissez le motif de votre réclamation.'],
        'montant_conteste' => ['decimal'  => 'Nombre attendu, avec au plus 3 décimales (ex. 60,500).',
                               'positive' => 'Le montant contesté doit être supérieur à 0.',
                               'max-montant' => 'Le montant contesté ne peut pas dépasser le montant de la facture ({max} TND).'],
        'description'      => ['required' => 'Expliquez votre réclamation.',
                               'min'      => 'Votre explication doit contenir au moins 20 caractères.',
                               'max'      => 'Votre explication ne doit pas dépasser 1000 caractères.'],
        'statut'           => ['required' => 'Choisissez la suite donnée à la réclamation.',
                               'in'       => 'Choisissez la suite donnée à la réclamation.'],
        'reponse'          => ['required' => 'Écrivez votre réponse au citoyen (au moins 10 caractères).',
                               'min'      => 'Votre réponse doit contenir au moins 10 caractères.',
                               'max'      => 'Votre réponse ne doit pas dépasser 1000 caractères.'],
    ];

    public const MOTIF_LABELS = [
        'montant_eleve'       => 'Montant trop élevé',
        'erreur_releve'       => 'Erreur de relevé du compteur',
        'deja_payee'          => 'Facture déjà payée',
        'compteur_defectueux' => 'Compteur défectueux',
        'autre'               => 'Autre',
    ];

    public const STATUT_LABELS = [
        'en_attente' => 'En attente',
        'en_cours'   => 'En cours',
        'acceptee'   => 'Acceptée',
        'refusee'    => 'Refusée',
    ];

    /** Tri autorisé : clé reçue dans l'URL → ORDER BY (jamais la valeur de l'utilisateur dans le SQL). */
    public const TRIS = [
        'recentes'  => 'r.date_creation DESC, r.id_reclamation DESC',
        'anciennes' => 'r.date_creation ASC, r.id_reclamation ASC',
        'statut'    => "FIELD(r.statut, 'en_attente', 'en_cours', 'acceptee', 'refusee'), r.date_creation DESC",
    ];

    /**
     * Requête de base : LA JOINTURE de la 2e entité avec la 1re.
     *   reclamation r  ──(id_facture)──►  facture f  ──(id_utilisateur)──►  utilisateur c (citoyen)
     *   reclamation r  ──(id_agent)────►  utilisateur a (agent, LEFT JOIN : pas encore de réponse = NULL)
     */
    private const SELECT = "SELECT r.*,
                                   f.type_ressource AS facture_type, f.reference_abonnement AS facture_reference,
                                   f.periode_debut AS facture_debut, f.periode_fin AS facture_fin, f.montant AS facture_montant,
                                   c.id_utilisateur AS id_citoyen, CONCAT(c.prenom, ' ', c.nom) AS nom_citoyen, c.email AS email_citoyen,
                                   CONCAT(a.prenom, ' ', a.nom) AS nom_agent
                            FROM reclamation r
                            INNER JOIN facture f ON f.id_facture = r.id_facture
                            INNER JOIN utilisateur c ON c.id_utilisateur = f.id_utilisateur
                            LEFT JOIN utilisateur a ON a.id_utilisateur = r.id_agent";

    // ==============================================================
    // PÉRIMÈTRE (le même que pour les factures)
    // ==============================================================

    /** Ajoute le périmètre de FactureController::scopeFor() à une clause WHERE. */
    private function scopeSql(array $scope, array &$params): string
    {
        $sql = '';
        if (isset($scope['user'])) {
            $sql .= ' AND f.id_utilisateur = :scope_user';
            $params['scope_user'] = $scope['user'];
        }
        if (isset($scope['type'])) {
            $sql .= ' AND f.type_ressource = :scope_type';
            $params['scope_type'] = $scope['type'];
        }
        return $sql;
    }

    // ==============================================================
    // LECTURE
    // ==============================================================

    /**
     * Filtres reçus de l'URL, nettoyés : seules les valeurs autorisées sont gardées.
     * @return array{q: string, statut: string, motif: string, type: string, tri: string}
     */
    public static function cleanFilters(array $get): array
    {
        $texte = fn (string $k): string => is_string($get[$k] ?? null) && mb_check_encoding($get[$k], 'UTF-8') ? trim($get[$k]) : '';
        return [
            'q'      => mb_substr($texte('q'), 0, 50),
            'statut' => in_array($texte('statut'), ReclamationModel::STATUTS, true) ? $texte('statut') : '',
            'motif'  => in_array($texte('motif'), ReclamationModel::MOTIFS, true) ? $texte('motif') : '',
            'type'   => in_array($texte('type'), FactureModel::TYPES, true) ? $texte('type') : '',
            'tri'    => array_key_exists($texte('tri'), self::TRIS) ? $texte('tri') : 'recentes',
        ];
    }

    /**
     * Réclamations du périmètre (jointure avec la facture et le citoyen), avec recherche, filtres et tri.
     * $idFacture > 0 : uniquement les réclamations de CETTE facture (page « Réclamations de cette facture »).
     *
     * @return ReclamationModel[]
     */
    public function search(array $scope, array $filters, int $idFacture = 0): array
    {
        $params = [];
        $sql = self::SELECT . ' WHERE 1 = 1' . $this->scopeSql($scope, $params);

        if ($idFacture > 0) {
            $sql .= ' AND r.id_facture = :facture';
            $params['facture'] = $idFacture;
        }
        if ($filters['q'] !== '') {
            // Recherche dans l'explication, la référence de la facture et, pour le Back Office, le citoyen
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $ref = '%' . addcslashes((string) preg_replace('/\s+/u', '', $filters['q']), '%_\\') . '%';
            $sql .= ' AND (r.description LIKE :q1 OR f.reference_abonnement LIKE :q2';
            $params['q1'] = $like;
            $params['q2'] = $ref;
            if (!isset($scope['user'])) {
                $sql .= " OR CONCAT(c.prenom, ' ', c.nom) LIKE :q3 OR c.email LIKE :q4";
                $params['q3'] = $like;
                $params['q4'] = $like;
            }
            $sql .= ')';
        }
        foreach (['statut' => 'r.statut', 'motif' => 'r.motif', 'type' => 'f.type_ressource'] as $filtre => $colonne) {
            if ($filters[$filtre] !== '') {
                $sql .= " AND $colonne = :$filtre";   // colonne fixe (liste ci-dessus), valeur préparée
                $params[$filtre] = $filters[$filtre];
            }
        }
        $sql .= ' ORDER BY ' . self::TRIS[$filters['tri']];

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map(fn (array $row) => ReclamationModel::fromArray($row), $stmt->fetchAll());
    }

    /** Une réclamation, seulement si sa facture est dans le périmètre (sinon null). */
    public function find(int $id, array $scope): ?ReclamationModel
    {
        $params = ['id' => $id];
        $stmt = $this->db->prepare(self::SELECT . ' WHERE r.id_reclamation = :id' . $this->scopeSql($scope, $params) . ' LIMIT 1');
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ? ReclamationModel::fromArray($row) : null;
    }

    /**
     * Nombre de réclamations d'une facture (bouton « Réclamations de cette facture (N) »).
     * @return array{total: int, ouvertes: int}
     */
    public function compterParFacture(int $idFacture, array $scope): array
    {
        $params = ['facture' => $idFacture];
        $stmt = $this->db->prepare(
            "SELECT COUNT(r.id_reclamation) AS total,
                    COALESCE(SUM(r.statut IN ('en_attente', 'en_cours')), 0) AS ouvertes
             FROM reclamation r
             INNER JOIN facture f ON f.id_facture = r.id_facture
             WHERE r.id_facture = :facture" . $this->scopeSql($scope, $params)
        );
        $stmt->execute($params);
        $row = $stmt->fetch() ?: [];
        return ['total' => (int) ($row['total'] ?? 0), 'ouvertes' => (int) ($row['ouvertes'] ?? 0)];
    }

    /**
     * Nombre de réclamations de CHAQUE facture du périmètre (bouton « Mes réclamations (N) » de chaque ligne).
     * Une facture absente du tableau n'a aucune réclamation.
     * @return array<int, int> id_facture => nombre
     */
    public function compterParFactures(array $scope): array
    {
        $params = [];
        $stmt = $this->db->prepare(
            'SELECT r.id_facture, COUNT(*) AS n FROM reclamation r
             INNER JOIN facture f ON f.id_facture = r.id_facture
             WHERE 1 = 1' . $this->scopeSql($scope, $params) . ' GROUP BY r.id_facture'
        );
        $stmt->execute($params);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['id_facture']] = (int) $row['n'];
        }
        return $out;
    }

    /**
     * Chiffres de synthèse du périmètre (Back Office et « Mes réclamations »).
     * @return array<string, int> statut => nombre, plus 'total'
     */
    public function summary(array $scope): array
    {
        $params = [];
        $stmt = $this->db->prepare(
            'SELECT r.statut, COUNT(*) AS n FROM reclamation r
             INNER JOIN facture f ON f.id_facture = r.id_facture
             WHERE 1 = 1' . $this->scopeSql($scope, $params) . ' GROUP BY r.statut'
        );
        $stmt->execute($params);
        $out = array_fill_keys(ReclamationModel::STATUTS, 0);
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['statut']] = (int) $row['n'];
        }
        $out['total'] = array_sum($out);
        return $out;
    }

    /**
     * Factures que le citoyen peut contester (liste déroulante du formulaire), avec, pour chacune,
     * le nombre de réclamations ouvertes (LEFT JOIN : une facture sans réclamation affiche 0).
     *
     * @return array<int, array{facture: FactureModel, ouvertes: int}> id_facture => données
     */
    public function facturesDuCitoyen(int $idCitoyen): array
    {
        $stmt = $this->db->prepare(
            "SELECT f.*, COUNT(r.id_reclamation) AS ouvertes
             FROM facture f
             LEFT JOIN reclamation r ON r.id_facture = f.id_facture AND r.statut IN ('en_attente', 'en_cours')
             WHERE f.id_utilisateur = :id
             GROUP BY f.id_facture
             ORDER BY f.periode_debut DESC, f.id_facture DESC"
        );
        $stmt->execute(['id' => $idCitoyen]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['id_facture']] = ['facture' => FactureModel::fromArray($row), 'ouvertes' => (int) $row['ouvertes']];
        }
        return $out;
    }

    // ==============================================================
    // CONTRÔLE DE SAISIE
    // ==============================================================

    /** Texte reçu, nettoyé (null si ce n'est pas un texte UTF-8 : liste, octet nul…). */
    private static function texte(array $post, string $champ): ?string
    {
        $v = $post[$champ] ?? '';
        return is_string($v) && !str_contains($v, "\0") && mb_check_encoding($v, 'UTF-8') ? trim($v) : null;
    }

    /**
     * Applique des règles champ par champ, avec les messages de MESSAGES (les mêmes qu'en JavaScript).
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    private function verifier(array $post, array $rules): array
    {
        $errors = [];
        foreach ($rules as $champ => $ruleString) {
            $valeur = self::texte($post, $champ);
            if ($valeur === null) {
                $errors[$champ] = 'Valeur non autorisée.';
                continue;
            }
            foreach (explode('|', $ruleString) as $rule) {
                $nom = explode(':', $rule, 2)[0];
                if ($this->validate([$champ => $valeur], [$champ => $rule]) !== []) {
                    $errors[$champ] = self::MESSAGES[$champ][$nom]
                        ?? $this->validate([$champ => $valeur], [$champ => $rule])[$champ];
                    break;
                }
            }
        }
        return $errors;
    }

    /** « 60,5 » → 60.5 (champ facultatif : null s'il est vide). */
    private static function montant(string $valeur): ?float
    {
        return $valeur === '' ? null : (float) str_replace(',', '.', $valeur);
    }

    // ==============================================================
    // CRÉATION / MODIFICATION / SUPPRESSION (citoyen)
    // ==============================================================

    /**
     * Le citoyen conteste une de SES factures.
     * @return array<string, string> erreurs par champ (vide = succès)
     */
    public function create(array $post, UserModel $citoyen): array
    {
        if ($citoyen->getRole() !== 'citoyen') {
            return ['form' => 'Seul un citoyen peut contester une facture.'];
        }
        $errors = $this->verifier($post, self::RULES);
        if ($errors !== []) {
            return $errors;
        }
        $idFacture = FactureController::idRecu($post['id_facture'] ?? '');

        $this->db->beginTransaction();
        try {
            // Verrou sur la facture : deux envois simultanés ne peuvent pas créer deux réclamations ouvertes
            $stmt = $this->db->prepare('SELECT f.montant FROM facture f WHERE f.id_facture = :id AND f.id_utilisateur = :user FOR UPDATE');
            $stmt->execute(['id' => $idFacture, 'user' => $citoyen->getIdUtilisateur()]);
            $montantFacture = $stmt->fetchColumn();
            if ($montantFacture === false) {
                $this->db->rollBack();
                return ['id_facture' => self::MESSAGES['id_facture']['required']];   // facture d'un autre : jamais révélé
            }
            if ($erreur = $this->erreurMontant(self::texte($post, 'montant_conteste') ?? '', (float) $montantFacture)) {
                $this->db->rollBack();
                return ['montant_conteste' => $erreur];
            }
            $stmt = $this->db->prepare("SELECT 1 FROM reclamation WHERE id_facture = :id AND statut IN ('en_attente', 'en_cours') LIMIT 1");
            $stmt->execute(['id' => $idFacture]);
            if ($stmt->fetchColumn()) {
                $this->db->rollBack();
                return ['id_facture' => 'Une réclamation est déjà en cours pour cette facture : attendez la réponse ou modifiez-la.'];
            }

            $stmt = $this->db->prepare(
                'INSERT INTO reclamation (id_facture, motif, description, montant_conteste)
                 VALUES (:facture, :motif, :description, :montant)'
            );
            $stmt->execute([
                'facture'     => $idFacture,
                'motif'       => self::texte($post, 'motif'),
                'description' => self::texte($post, 'description'),
                'montant'     => self::montant(self::texte($post, 'montant_conteste') ?? ''),
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Réclamation (ajout) : ' . $e->getMessage());
            return ['form' => "La réclamation n'a pas pu être enregistrée. Veuillez réessayer."];
        }
        return [];
    }

    /**
     * Le citoyen modifie SA réclamation, seulement si elle est encore « en attente ».
     * La facture contestée ne change pas (id_facture reçu ignoré).
     *
     * @return array<string, string>
     */
    public function update(int $id, array $post, UserModel $citoyen): array
    {
        $rules = self::RULES;
        unset($rules['id_facture']);
        $errors = $this->verifier($post, $rules);
        if ($errors !== []) {
            return $errors;
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'SELECT r.statut, f.montant FROM reclamation r
                 INNER JOIN facture f ON f.id_facture = r.id_facture
                 WHERE r.id_reclamation = :id AND f.id_utilisateur = :user FOR UPDATE'
            );
            $stmt->execute(['id' => $id, 'user' => $citoyen->getIdUtilisateur()]);
            $row = $stmt->fetch();
            if (!$row || $row['statut'] !== 'en_attente') {
                $this->db->rollBack();
                return ['form' => 'Cette réclamation a déjà été prise en charge : elle ne peut plus être modifiée.'];
            }
            if ($erreur = $this->erreurMontant(self::texte($post, 'montant_conteste') ?? '', (float) $row['montant'])) {
                $this->db->rollBack();
                return ['montant_conteste' => $erreur];
            }
            $stmt = $this->db->prepare(
                'UPDATE reclamation SET motif = :motif, description = :description, montant_conteste = :montant
                 WHERE id_reclamation = :id'
            );
            $stmt->execute([
                'motif'       => self::texte($post, 'motif'),
                'description' => self::texte($post, 'description'),
                'montant'     => self::montant(self::texte($post, 'montant_conteste') ?? ''),
                'id'          => $id,
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Réclamation (modification) : ' . $e->getMessage());
            return ['form' => "La réclamation n'a pas pu être modifiée. Veuillez réessayer."];
        }
        return [];
    }

    /**
     * Le citoyen supprime SA réclamation, seulement si elle est encore « en attente ».
     * Jointure dans le DELETE : la propriété est vérifiée par la facture.
     */
    public function delete(int $id, UserModel $citoyen): bool
    {
        $stmt = $this->db->prepare(
            "DELETE r FROM reclamation r
             INNER JOIN facture f ON f.id_facture = r.id_facture
             WHERE r.id_reclamation = :id AND f.id_utilisateur = :user AND r.statut = 'en_attente'"
        );
        $stmt->execute(['id' => $id, 'user' => $citoyen->getIdUtilisateur()]);
        return $stmt->rowCount() === 1;
    }

    /** Montant contesté (facultatif) : jamais plus que le montant de la facture. */
    private function erreurMontant(string $valeur, float $montantFacture): ?string
    {
        $montant = self::montant($valeur);
        if ($montant !== null && round($montant, 3) > round($montantFacture, 3)) {
            return strtr(self::MESSAGES['montant_conteste']['max-montant'], ['{max}' => number_format($montantFacture, 3, ',', ' ')]);
        }
        return null;
    }

    // ==============================================================
    // RÉPONSE DE L'AGENT (Back Office)
    // ==============================================================

    /**
     * L'agent passe la réclamation en cours, l'accepte ou la refuse. Réponse obligatoire pour
     * accepter ou refuser. Une réclamation acceptée ou refusée ne change plus.
     *
     * @return array<string, string>
     */
    public function repondre(int $id, array $post, UserModel $agent, array $scope): array
    {
        if (!AuthController::isBackOffice($agent)) {
            return ['form' => 'Action réservée aux agents STEG / SONEDE et à l\'administrateur.'];
        }
        $errors = $this->verifier($post, self::RULES_REPONSE);
        $statut = self::texte($post, 'statut') ?? '';
        $reponse = self::texte($post, 'reponse') ?? '';
        if (!isset($errors['reponse']) && in_array($statut, ['acceptee', 'refusee'], true)) {
            if ($reponse === '') {
                $errors['reponse'] = self::MESSAGES['reponse']['required'];
            } elseif (mb_strlen($reponse) < 10) {
                $errors['reponse'] = self::MESSAGES['reponse']['min'];
            }
        }
        if ($errors !== []) {
            return $errors;
        }

        // Jointure avec la facture : statut actuel ET citoyen titulaire (destinataire de la notification)
        $params = ['id' => $id];
        $stmt = $this->db->prepare(
            'SELECT r.statut, f.id_utilisateur, f.type_ressource, f.periode_debut, f.periode_fin
             FROM reclamation r INNER JOIN facture f ON f.id_facture = r.id_facture
             WHERE r.id_reclamation = :id' . $this->scopeSql($scope, $params)
        );
        $stmt->execute($params);
        $ligne = $stmt->fetch();
        if ($ligne === false) {
            return ['form' => 'Réclamation introuvable.'];
        }
        if (!in_array($ligne['statut'], ReclamationModel::STATUTS_OUVERTS, true)) {
            return ['form' => 'Cette réclamation a déjà reçu une réponse définitive.'];
        }

        $this->db->beginTransaction();
        try {
            // Condition sur le statut dans l'UPDATE : deux agents ne peuvent pas clôturer la même réclamation
            $stmt = $this->db->prepare(
                "UPDATE reclamation SET statut = :statut, reponse = :reponse, id_agent = :agent, date_traitement = NOW()
                 WHERE id_reclamation = :id AND statut IN ('en_attente', 'en_cours')"
            );
            $stmt->execute([
                'statut'  => $statut,
                'reponse' => $reponse === '' ? null : $reponse,
                'agent'   => $agent->getIdUtilisateur(),
                'id'      => $id,
            ]);
            if ($stmt->rowCount() !== 1) {
                $this->db->rollBack();
                return ['form' => 'Cette réclamation a déjà reçu une réponse définitive.'];
            }
            $this->notifierCitoyen($id, $statut, $ligne);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Réclamation (réponse) : ' . $e->getMessage());
            return ['form' => "La réponse n'a pas pu être enregistrée. Veuillez réessayer."];
        }
        return [];
    }

    /**
     * Notification au citoyen (table commune « notification », affichée dans la cloche du site).
     * Le lien mène à la page de la réponse : reclamation-voir&id=N.
     *
     * @param array{id_utilisateur: int|string, type_ressource: string, periode_debut: string, periode_fin: string} $facture
     */
    private function notifierCitoyen(int $idReclamation, string $statut, array $facture): void
    {
        $titres = [
            'en_cours' => 'Réclamation prise en charge',
            'acceptee' => 'Réclamation acceptée',
            'refusee'  => 'Réclamation refusée',
        ];
        $message = sprintf(
            "L'agent %s a répondu à votre réclamation sur la facture du %s au %s. Cliquez pour lire sa réponse.",
            FactureController::fournisseur((string) $facture['type_ressource']),
            dateFr((string) $facture['periode_debut']),
            dateFr((string) $facture['periode_fin'])
        );
        $stmt = $this->db->prepare(
            'INSERT INTO notification (id_utilisateur, titre, message, lien) VALUES (:user, :titre, :message, :lien)'
        );
        $stmt->execute([
            'user'    => (int) $facture['id_utilisateur'],
            'titre'   => $titres[$statut] ?? 'Réponse à votre réclamation',
            'message' => $message,
            'lien'    => url('reclamation-voir', ['id' => $idReclamation]),
        ]);
    }

    // ==============================================================
    // FORMULAIRES ET LIBELLÉS
    // ==============================================================

    /** @return array<string, string> formulaire vide (ajout), facture éventuellement déjà choisie */
    public static function emptyForm(int $idFacture = 0): array
    {
        return ['id_facture' => $idFacture > 0 ? (string) $idFacture : '', 'motif' => '', 'montant_conteste' => '', 'description' => ''];
    }

    /** @return array<string, string> formulaire pré-rempli (modification) */
    public static function toForm(ReclamationModel $r): array
    {
        $montant = $r->getMontantConteste();
        return [
            'id_facture'       => (string) $r->getIdFacture(),
            'motif'            => $r->getMotif(),
            'montant_conteste' => $montant === null ? '' : rtrim(rtrim(number_format($montant, 3, '.', ''), '0'), '.'),
            'description'      => $r->getDescription(),
        ];
    }

    /** @return array<string, string> valeurs envoyées, à réafficher après une erreur */
    public static function postedForm(array $post): array
    {
        $out = [];
        foreach (array_keys(self::emptyForm()) as $k) {
            $out[$k] = self::texte($post, $k) ?? '';
        }
        return $out;
    }

    /** Attributs data-message-* d'un champ (mêmes messages que PHP). */
    public static function messageAttrs(string $champ, array $vars = []): string
    {
        $out = '';
        foreach (self::MESSAGES[$champ] ?? [] as $rule => $message) {
            $out .= ' data-message-' . $rule . '="' . e(strtr($message, $vars)) . '"';
        }
        return $out;
    }

    public static function motifLabel(string $motif): string
    {
        return self::MOTIF_LABELS[$motif] ?? $motif;
    }

    public static function statutLabel(string $statut): string
    {
        return self::STATUT_LABELS[$statut] ?? $statut;
    }

    /** Classe de pastille Front Office (factures.css). */
    public static function statutChip(string $statut): string
    {
        return ['en_attente' => 'bill-chip--due', 'en_cours' => 'bill-chip--due', 'acceptee' => 'bill-chip--paid', 'refusee' => 'bill-chip--late'][$statut] ?? 'bill-chip--paid';
    }

    /** Classe de badge Back Office (admin.css). */
    public static function statutBadge(string $statut): string
    {
        return ['en_attente' => 'admin-badge--warn', 'en_cours' => 'admin-badge--info', 'acceptee' => 'admin-badge--ok', 'refusee' => 'admin-badge--danger'][$statut] ?? 'admin-badge--muted';
    }

    /** « Facture STEG du 01/09/2026 au 31/10/2026 » à partir des colonnes jointes. */
    public static function titreFacture(ReclamationModel $r): string
    {
        return sprintf('Facture %s du %s au %s', FactureController::fournisseur((string) $r->getFactureType()),
            dateFr($r->getFacturePeriodeDebut()), dateFr($r->getFacturePeriodeFin()));
    }
}
