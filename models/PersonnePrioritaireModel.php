<?php
/**
 * models/PersonnePrioritaireModel.php — Module 4 (Bechir)
 *
 * RÔLE DANS LE MVC : c'est le « M » (Model). Un objet de cette classe représente UNE ligne
 * de la table « personne_prioritaire » : une personne dont la santé dépend de l'eau ou de
 * l'électricité (dialyse, oxygène…), déclarée par un utilisateur sur la page « Priorité santé ».
 *
 * Règle de l'équipe (README, GUIDE-EQUIPE.md) : un Model contient UNIQUEMENT
 *   - des attributs privés (une par colonne),
 *   - des getters / setters,
 *   - fromArray() qui transforme une ligne SQL en objet.
 * Aucune requête SQL, aucun HTML, aucune règle métier : tout cela est dans
 * controllers/PersonnePrioritaireController.php.
 *
 * Pourquoi des attributs « private » ? Personne ne peut écrire $p->statut = 'n importe quoi'
 * depuis l'extérieur : on passe obligatoirement par un setter, qui impose un TYPE (string, int…).
 * C'est le principe d'encapsulation.
 */

declare(strict_types=1);   // PHP refuse de convertir un type en silence (ex. "12" passé à un int → erreur)

class PersonnePrioritaireModel
{
    /*
     * Valeurs possibles des colonnes ENUM de la table (clé = valeur SQL, valeur = libellé affiché).
     * Une seule source pour tout le module :
     *   - les vues s'en servent pour fabriquer les listes déroulantes et les boutons radio ;
     *   - le contrôleur s'en sert pour fabriquer la règle de validation « in:a,b,c ».
     * « public const » : accessible partout avec PersonnePrioritaireModel::BESOINS, sans créer d'objet.
     */
    public const POUR_QUI = ['moi' => 'Pour moi', 'proche' => 'Pour un proche'];

    public const BESOINS = [
        'dialyse'     => 'Dialyse à domicile',
        'oxygene'     => 'Oxygénothérapie',
        'respirateur' => 'Respirateur / appareil vital',
        'froid'       => 'Médicaments au froid',
        'mobilite'    => 'Mobilité réduite',
        'autre'       => 'Autre besoin vital',
    ];

    public const RESSOURCES = ['electricite' => 'Électricité', 'eau' => 'Eau', 'les_deux' => 'Eau et électricité'];

    public const PRIORITES = ['critique' => 'Critique', 'elevee' => 'Élevée', 'moderee' => 'Modérée'];

    public const STATUTS = [
        'en_attente' => 'En attente de vérification',
        'verifiee'   => 'Vérifiée',
        'en_cours'   => 'En cours de traitement',
        'resolue'    => 'Résolue',
    ];

    // ------------------------------------------------------------
    // ATTRIBUTS : une propriété par colonne de la table
    // « ?string » = une chaîne OU null (colonne NULL autorisée en base)
    // ------------------------------------------------------------
    private int $idPersonne = 0;
    private int $idUtilisateur = 0;          // le déclarant (clé étrangère vers utilisateur)
    private string $pourQui = 'moi';
    private string $nom = '';
    private string $prenom = '';
    private int $anneeNaissance = 0;
    private ?string $lien = null;            // lien avec le déclarant si « proche »
    private string $telephone = '';
    private int $idZone = 0;                 // clé étrangère vers zone (gouvernorat)
    private ?string $quartier = null;
    private string $adresse = '';
    private string $besoin = 'autre';
    private string $ressource = 'electricite';
    private ?int $autonomieHeures = null;
    private string $priorite = 'moderee';
    private ?string $description = null;
    private ?string $contactUrgenceNom = null;
    private ?string $contactUrgenceTel = null;
    private bool $consentement = false;
    private string $statut = 'en_attente';
    private string $dateCreation = '';

    // Informations JOINTES : elles ne sont pas des colonnes de la table, mais le résultat
    // d'un JOIN dans la requête du contrôleur (nom du gouvernorat, nom du déclarant).
    private ?string $nomZone = null;
    private ?string $declarantPrenom = null;
    private ?string $declarantNom = null;
    private ?string $declarantEmail = null;

    /** Constructeur vide : l'objet est rempli ensuite par les setters ou par fromArray(). */
    public function __construct()
    {
    }

    // ------------------------------------------------------------
    // GETTERS : lire une valeur ($p->getNom()). « $this » désigne l'objet courant.
    // ------------------------------------------------------------
    public function getIdPersonne(): int { return $this->idPersonne; }
    public function getIdUtilisateur(): int { return $this->idUtilisateur; }
    public function getPourQui(): string { return $this->pourQui; }
    public function getNom(): string { return $this->nom; }
    public function getPrenom(): string { return $this->prenom; }
    public function getAnneeNaissance(): int { return $this->anneeNaissance; }
    public function getLien(): ?string { return $this->lien; }
    public function getTelephone(): string { return $this->telephone; }
    public function getIdZone(): int { return $this->idZone; }
    public function getQuartier(): ?string { return $this->quartier; }
    public function getAdresse(): string { return $this->adresse; }
    public function getBesoin(): string { return $this->besoin; }
    public function getRessource(): string { return $this->ressource; }
    public function getAutonomieHeures(): ?int { return $this->autonomieHeures; }
    public function getPriorite(): string { return $this->priorite; }
    public function getDescription(): ?string { return $this->description; }
    public function getContactUrgenceNom(): ?string { return $this->contactUrgenceNom; }
    public function getContactUrgenceTel(): ?string { return $this->contactUrgenceTel; }
    public function isConsentement(): bool { return $this->consentement; }
    public function getStatut(): string { return $this->statut; }
    public function getDateCreation(): string { return $this->dateCreation; }
    public function getNomZone(): ?string { return $this->nomZone; }
    public function getDeclarantPrenom(): ?string { return $this->declarantPrenom; }
    public function getDeclarantNom(): ?string { return $this->declarantNom; }
    public function getDeclarantEmail(): ?string { return $this->declarantEmail; }

    // ------------------------------------------------------------
    // SETTERS : modifier une valeur ($p->setNom('Ben Salah')). Le type du paramètre est imposé.
    // ------------------------------------------------------------
    public function setIdPersonne(int $id): void { $this->idPersonne = $id; }
    public function setIdUtilisateur(int $id): void { $this->idUtilisateur = $id; }
    public function setPourQui(string $pourQui): void { $this->pourQui = $pourQui; }
    public function setNom(string $nom): void { $this->nom = $nom; }
    public function setPrenom(string $prenom): void { $this->prenom = $prenom; }
    public function setAnneeNaissance(int $annee): void { $this->anneeNaissance = $annee; }
    public function setLien(?string $lien): void { $this->lien = $lien; }
    public function setTelephone(string $telephone): void { $this->telephone = $telephone; }
    public function setIdZone(int $idZone): void { $this->idZone = $idZone; }
    public function setQuartier(?string $quartier): void { $this->quartier = $quartier; }
    public function setAdresse(string $adresse): void { $this->adresse = $adresse; }
    public function setBesoin(string $besoin): void { $this->besoin = $besoin; }
    public function setRessource(string $ressource): void { $this->ressource = $ressource; }
    public function setAutonomieHeures(?int $heures): void { $this->autonomieHeures = $heures; }
    public function setPriorite(string $priorite): void { $this->priorite = $priorite; }
    public function setDescription(?string $description): void { $this->description = $description; }
    public function setContactUrgenceNom(?string $nom): void { $this->contactUrgenceNom = $nom; }
    public function setContactUrgenceTel(?string $tel): void { $this->contactUrgenceTel = $tel; }
    public function setConsentement(bool $consentement): void { $this->consentement = $consentement; }
    public function setStatut(string $statut): void { $this->statut = $statut; }
    public function setDateCreation(string $date): void { $this->dateCreation = $date; }
    public function setNomZone(?string $nomZone): void { $this->nomZone = $nomZone; }
    public function setDeclarantPrenom(?string $prenom): void { $this->declarantPrenom = $prenom; }
    public function setDeclarantNom(?string $nom): void { $this->declarantNom = $nom; }
    public function setDeclarantEmail(?string $email): void { $this->declarantEmail = $email; }

    // ------------------------------------------------------------
    // CONVERSION ligne SQL → objet
    // ------------------------------------------------------------

    /**
     * Transforme une ligne renvoyée par PDO (tableau associatif colonne => valeur) en objet.
     *
     * « static » : on l'appelle sur la classe, sans objet : PersonnePrioritaireModel::fromArray($row).
     * « self »   : le type de retour est la classe elle-même.
     * « ?? »     : valeur par défaut si la clé est absente (colonne non sélectionnée par la requête).
     * Les (int) / (string) convertissent explicitement, car MySQL renvoie souvent des chaînes.
     *
     * @param array<string, mixed> $row une ligne de $stmt->fetch()
     */
    public static function fromArray(array $row): self
    {
        $p = new self();
        $p->setIdPersonne((int) ($row['id_personne'] ?? 0));
        $p->setIdUtilisateur((int) ($row['id_utilisateur'] ?? 0));
        $p->setPourQui((string) ($row['pour_qui'] ?? 'moi'));
        $p->setNom((string) ($row['nom'] ?? ''));
        $p->setPrenom((string) ($row['prenom'] ?? ''));
        $p->setAnneeNaissance((int) ($row['annee_naissance'] ?? 0));
        $p->setLien(isset($row['lien']) ? (string) $row['lien'] : null);
        $p->setTelephone((string) ($row['telephone'] ?? ''));
        $p->setIdZone((int) ($row['id_zone'] ?? 0));
        $p->setQuartier(isset($row['quartier']) ? (string) $row['quartier'] : null);
        $p->setAdresse((string) ($row['adresse'] ?? ''));
        $p->setBesoin((string) ($row['besoin'] ?? 'autre'));
        $p->setRessource((string) ($row['ressource'] ?? 'electricite'));
        $p->setAutonomieHeures(isset($row['autonomie_heures']) ? (int) $row['autonomie_heures'] : null);
        $p->setPriorite((string) ($row['priorite'] ?? 'moderee'));
        $p->setDescription(isset($row['description']) ? (string) $row['description'] : null);
        $p->setContactUrgenceNom(isset($row['contact_urgence_nom']) ? (string) $row['contact_urgence_nom'] : null);
        $p->setContactUrgenceTel(isset($row['contact_urgence_tel']) ? (string) $row['contact_urgence_tel'] : null);
        $p->setConsentement((int) ($row['consentement'] ?? 0) === 1);
        $p->setStatut((string) ($row['statut'] ?? 'en_attente'));
        $p->setDateCreation((string) ($row['date_creation'] ?? ''));
        $p->setNomZone(isset($row['nom_zone']) ? (string) $row['nom_zone'] : null);
        $p->setDeclarantPrenom(isset($row['declarant_prenom']) ? (string) $row['declarant_prenom'] : null);
        $p->setDeclarantNom(isset($row['declarant_nom']) ? (string) $row['declarant_nom'] : null);
        $p->setDeclarantEmail(isset($row['declarant_email']) ? (string) $row['declarant_email'] : null);
        return $p;
    }
}
