<?php
/**
 * models/InstallationSolaireModel.php — Module 4 (Bechir)
 *
 * RÔLE DANS LE MVC : le « M » (Model). Un objet = UNE ligne de la table « installation_solaire » :
 * les panneaux solaires d'un particulier (compte de rôle « proprietaire »), qui peut proposer
 * de recharger un appareil pendant une coupure, dans une réponse du Relais de voisinage.
 *
 * Règle de l'équipe : uniquement des attributs privés, des getters/setters et fromArray().
 * Aucune requête SQL ici : tout est dans controllers/InstallationSolaireController.php.
 */

declare(strict_types=1);

class InstallationSolaireModel
{
    /** Libellés de la colonne disponible (TINYINT 0/1). */
    public const DISPONIBILITES = ['1' => 'Disponible', '0' => 'Indisponible'];

    // ------------------------------------------------------------
    // ATTRIBUTS (une propriété par colonne de la table)
    // DECIMAL(5,2) est lu comme un float PHP ; ?float = nombre OU null (colonne facultative)
    // ------------------------------------------------------------
    private int $idInstallation = 0;
    private int $idUtilisateur = 0;              // le propriétaire (clé étrangère vers utilisateur)
    private int $idZone = 0;                     // gouvernorat (clé étrangère vers zone)
    private string $adresse = '';
    private float $puissanceKwc = 0.0;           // puissance crête des panneaux, en kWc
    private ?float $capaciteBatterieKwh = null;  // batterie de stockage, facultative
    private int $placesRecharge = 1;             // nombre d'appareils rechargeables en même temps
    private bool $disponible = true;
    private string $dateCreation = '';

    // Informations JOINTES (résultat d'un JOIN dans la requête du contrôleur, pas des colonnes)
    private ?string $nomZone = null;
    private ?string $proprietairePrenom = null;
    private ?string $proprietaireNom = null;
    private ?string $proprietaireEmail = null;
    private int $nbReponses = 0;                 // nombre de réponses qui proposent cette installation

    public function __construct()
    {
    }

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getIdInstallation(): int { return $this->idInstallation; }
    public function getIdUtilisateur(): int { return $this->idUtilisateur; }
    public function getIdZone(): int { return $this->idZone; }
    public function getAdresse(): string { return $this->adresse; }
    public function getPuissanceKwc(): float { return $this->puissanceKwc; }
    public function getCapaciteBatterieKwh(): ?float { return $this->capaciteBatterieKwh; }
    public function getPlacesRecharge(): int { return $this->placesRecharge; }
    public function isDisponible(): bool { return $this->disponible; }
    public function getDateCreation(): string { return $this->dateCreation; }
    public function getNomZone(): ?string { return $this->nomZone; }
    public function getProprietairePrenom(): ?string { return $this->proprietairePrenom; }
    public function getProprietaireNom(): ?string { return $this->proprietaireNom; }
    public function getProprietaireEmail(): ?string { return $this->proprietaireEmail; }
    public function getNbReponses(): int { return $this->nbReponses; }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setIdInstallation(int $id): void { $this->idInstallation = $id; }
    public function setIdUtilisateur(int $id): void { $this->idUtilisateur = $id; }
    public function setIdZone(int $idZone): void { $this->idZone = $idZone; }
    public function setAdresse(string $adresse): void { $this->adresse = $adresse; }
    public function setPuissanceKwc(float $kwc): void { $this->puissanceKwc = $kwc; }
    public function setCapaciteBatterieKwh(?float $kwh): void { $this->capaciteBatterieKwh = $kwh; }
    public function setPlacesRecharge(int $places): void { $this->placesRecharge = $places; }
    public function setDisponible(bool $disponible): void { $this->disponible = $disponible; }
    public function setDateCreation(string $date): void { $this->dateCreation = $date; }
    public function setNomZone(?string $nomZone): void { $this->nomZone = $nomZone; }
    public function setProprietairePrenom(?string $prenom): void { $this->proprietairePrenom = $prenom; }
    public function setProprietaireNom(?string $nom): void { $this->proprietaireNom = $nom; }
    public function setProprietaireEmail(?string $email): void { $this->proprietaireEmail = $email; }
    public function setNbReponses(int $n): void { $this->nbReponses = $n; }

    // ------------------------------------------------------------
    // CONVERSION ligne SQL → objet
    // ------------------------------------------------------------

    /**
     * Transforme une ligne PDO (tableau colonne => valeur) en objet.
     * MySQL renvoie les DECIMAL sous forme de texte ("6.50") : (float) les convertit en nombre.
     *
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $i = new self();
        $i->setIdInstallation((int) ($row['id_installation'] ?? 0));
        $i->setIdUtilisateur((int) ($row['id_utilisateur'] ?? 0));
        $i->setIdZone((int) ($row['id_zone'] ?? 0));
        $i->setAdresse((string) ($row['adresse'] ?? ''));
        $i->setPuissanceKwc((float) ($row['puissance_kwc'] ?? 0));
        $i->setCapaciteBatterieKwh(isset($row['capacite_batterie_kwh']) ? (float) $row['capacite_batterie_kwh'] : null);
        $i->setPlacesRecharge((int) ($row['places_recharge'] ?? 1));
        $i->setDisponible((int) ($row['disponible'] ?? 1) === 1);
        $i->setDateCreation((string) ($row['date_creation'] ?? ''));
        $i->setNomZone(isset($row['nom_zone']) ? (string) $row['nom_zone'] : null);
        $i->setProprietairePrenom(isset($row['proprietaire_prenom']) ? (string) $row['proprietaire_prenom'] : null);
        $i->setProprietaireNom(isset($row['proprietaire_nom']) ? (string) $row['proprietaire_nom'] : null);
        $i->setProprietaireEmail(isset($row['proprietaire_email']) ? (string) $row['proprietaire_email'] : null);
        $i->setNbReponses((int) ($row['nb_reponses'] ?? 0));
        return $i;
    }
}
