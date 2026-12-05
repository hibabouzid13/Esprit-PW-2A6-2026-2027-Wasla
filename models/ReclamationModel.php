<?php
/**
 * models/ReclamationModel.php — Module 2 (Hiba)
 * Représente UNE ligne de la table « reclamation » (contestation d'une facture par le citoyen).
 *
 * Règle du workshop : uniquement des attributs privés, des getters/setters et fromArray().
 * Aucune requête SQL, aucune logique métier (tout est dans ReclamationController).
 *
 * Les attributs « facture… » et « citoyen… » ne sont pas des colonnes de reclamation :
 * ils sont remplis par la JOINTURE reclamation → facture → utilisateur.
 */

declare(strict_types=1);

class ReclamationModel
{
    /** Valeurs possibles des colonnes ENUM de la table reclamation. */
    public const MOTIFS = ['montant_eleve', 'erreur_releve', 'deja_payee', 'compteur_defectueux', 'autre'];
    public const STATUTS = ['en_attente', 'en_cours', 'acceptee', 'refusee'];

    /** Réclamation encore ouverte (une seule par facture). */
    public const STATUTS_OUVERTS = ['en_attente', 'en_cours'];

    // ------------------------------------------------------------
    // ATTRIBUTS (colonnes de la table reclamation)
    // ------------------------------------------------------------
    private int $idReclamation = 0;
    private int $idFacture = 0;
    private string $motif = 'autre';
    private string $description = '';
    private ?float $montantConteste = null;
    private string $statut = 'en_attente';
    private ?string $reponse = null;
    private ?int $idAgent = null;
    private string $dateCreation = '';
    private ?string $dateTraitement = null;

    // ------------------------------------------------------------
    // REMPLIS PAR LA JOINTURE (facture, citoyen titulaire, agent)
    // ------------------------------------------------------------
    private ?string $factureType = null;
    private ?string $factureReference = null;
    private ?string $facturePeriodeDebut = null;
    private ?string $facturePeriodeFin = null;
    private ?float $factureMontant = null;
    private ?int $idCitoyen = null;
    private ?string $nomCitoyen = null;
    private ?string $emailCitoyen = null;
    private ?string $nomAgent = null;

    public function __construct()
    {
    }

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getIdReclamation(): int { return $this->idReclamation; }
    public function getIdFacture(): int { return $this->idFacture; }
    public function getMotif(): string { return $this->motif; }
    public function getDescription(): string { return $this->description; }
    public function getMontantConteste(): ?float { return $this->montantConteste; }
    public function getStatut(): string { return $this->statut; }
    public function getReponse(): ?string { return $this->reponse; }
    public function getIdAgent(): ?int { return $this->idAgent; }
    public function getDateCreation(): string { return $this->dateCreation; }
    public function getDateTraitement(): ?string { return $this->dateTraitement; }

    public function getFactureType(): ?string { return $this->factureType; }
    public function getFactureReference(): ?string { return $this->factureReference; }
    public function getFacturePeriodeDebut(): ?string { return $this->facturePeriodeDebut; }
    public function getFacturePeriodeFin(): ?string { return $this->facturePeriodeFin; }
    public function getFactureMontant(): ?float { return $this->factureMontant; }
    public function getIdCitoyen(): ?int { return $this->idCitoyen; }
    public function getNomCitoyen(): ?string { return $this->nomCitoyen; }
    public function getEmailCitoyen(): ?string { return $this->emailCitoyen; }
    public function getNomAgent(): ?string { return $this->nomAgent; }

    /** Le citoyen peut encore modifier ou supprimer sa réclamation. */
    public function isModifiable(): bool { return $this->statut === 'en_attente'; }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setIdReclamation(int $id): void { $this->idReclamation = $id; }
    public function setIdFacture(int $id): void { $this->idFacture = $id; }
    public function setMotif(string $motif): void { $this->motif = $motif; }
    public function setDescription(string $description): void { $this->description = $description; }
    public function setMontantConteste(?float $montant): void { $this->montantConteste = $montant; }
    public function setStatut(string $statut): void { $this->statut = $statut; }
    public function setReponse(?string $reponse): void { $this->reponse = $reponse; }
    public function setIdAgent(?int $id): void { $this->idAgent = $id; }
    public function setDateCreation(string $date): void { $this->dateCreation = $date; }
    public function setDateTraitement(?string $date): void { $this->dateTraitement = $date; }

    public function setFactureType(?string $type): void { $this->factureType = $type; }
    public function setFactureReference(?string $reference): void { $this->factureReference = $reference; }
    public function setFacturePeriodeDebut(?string $date): void { $this->facturePeriodeDebut = $date; }
    public function setFacturePeriodeFin(?string $date): void { $this->facturePeriodeFin = $date; }
    public function setFactureMontant(?float $montant): void { $this->factureMontant = $montant; }
    public function setIdCitoyen(?int $id): void { $this->idCitoyen = $id; }
    public function setNomCitoyen(?string $nom): void { $this->nomCitoyen = $nom; }
    public function setEmailCitoyen(?string $email): void { $this->emailCitoyen = $email; }
    public function setNomAgent(?string $nom): void { $this->nomAgent = $nom; }

    // ------------------------------------------------------------
    // CONVERSION ligne SQL → objet
    // ------------------------------------------------------------
    public static function fromArray(array $row): self
    {
        $r = new self();
        $r->setIdReclamation((int) ($row['id_reclamation'] ?? 0));
        $r->setIdFacture((int) ($row['id_facture'] ?? 0));
        $r->setMotif((string) ($row['motif'] ?? 'autre'));
        $r->setDescription((string) ($row['description'] ?? ''));
        $r->setMontantConteste(isset($row['montant_conteste']) ? (float) $row['montant_conteste'] : null);
        $r->setStatut((string) ($row['statut'] ?? 'en_attente'));
        $r->setReponse(isset($row['reponse']) ? (string) $row['reponse'] : null);
        $r->setIdAgent(isset($row['id_agent']) ? (int) $row['id_agent'] : null);
        $r->setDateCreation((string) ($row['date_creation'] ?? ''));
        $r->setDateTraitement(isset($row['date_traitement']) ? (string) $row['date_traitement'] : null);

        $r->setFactureType(isset($row['facture_type']) ? (string) $row['facture_type'] : null);
        $r->setFactureReference(isset($row['facture_reference']) ? (string) $row['facture_reference'] : null);
        $r->setFacturePeriodeDebut(isset($row['facture_debut']) ? (string) $row['facture_debut'] : null);
        $r->setFacturePeriodeFin(isset($row['facture_fin']) ? (string) $row['facture_fin'] : null);
        $r->setFactureMontant(isset($row['facture_montant']) ? (float) $row['facture_montant'] : null);
        $r->setIdCitoyen(isset($row['id_citoyen']) ? (int) $row['id_citoyen'] : null);
        $r->setNomCitoyen(isset($row['nom_citoyen']) ? (string) $row['nom_citoyen'] : null);
        $r->setEmailCitoyen(isset($row['email_citoyen']) ? (string) $row['email_citoyen'] : null);
        $r->setNomAgent(isset($row['nom_agent']) ? (string) $row['nom_agent'] : null);
        return $r;
    }
}
