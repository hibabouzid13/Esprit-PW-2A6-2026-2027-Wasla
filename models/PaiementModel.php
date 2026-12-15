<?php
/**
 * models/PaiementModel.php — Module 2 (Hiba)
 * Représente UNE ligne de la table « paiement » (paiement en ligne d'une facture via Stripe).
 * Relation 1-N : une facture peut avoir plusieurs tentatives de paiement, une seule « payée ».
 *
 * Règle du workshop : uniquement des attributs privés, des getters/setters et fromArray().
 * Aucune requête SQL, aucune logique métier (tout est dans PaiementController).
 */

declare(strict_types=1);

class PaiementModel
{
    /** Valeurs possibles de la colonne ENUM statut. */
    public const STATUTS = ['en_attente', 'payee', 'annulee'];

    // ------------------------------------------------------------
    // ATTRIBUTS (colonnes de la table paiement)
    // ------------------------------------------------------------
    private int $idPaiement = 0;
    private int $idFacture = 0;
    private string $stripeSession = '';
    private ?string $stripePaiement = null;
    private float $montant = 0.0;
    private int $montantStripe = 0;
    private string $devise = 'tnd';
    private string $statut = 'en_attente';
    private string $dateCreation = '';
    private ?string $datePaiement = null;

    public function __construct()
    {
    }

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getIdPaiement(): int { return $this->idPaiement; }
    public function getIdFacture(): int { return $this->idFacture; }
    public function getStripeSession(): string { return $this->stripeSession; }
    public function getStripePaiement(): ?string { return $this->stripePaiement; }
    public function getMontant(): float { return $this->montant; }
    public function getMontantStripe(): int { return $this->montantStripe; }
    public function getDevise(): string { return $this->devise; }
    public function getStatut(): string { return $this->statut; }
    public function getDateCreation(): string { return $this->dateCreation; }
    public function getDatePaiement(): ?string { return $this->datePaiement; }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setIdPaiement(int $v): void { $this->idPaiement = $v; }
    public function setIdFacture(int $v): void { $this->idFacture = $v; }
    public function setStripeSession(string $v): void { $this->stripeSession = $v; }
    public function setStripePaiement(?string $v): void { $this->stripePaiement = $v; }
    public function setMontant(float $v): void { $this->montant = $v; }
    public function setMontantStripe(int $v): void { $this->montantStripe = $v; }
    public function setDevise(string $v): void { $this->devise = $v; }
    public function setStatut(string $v): void { $this->statut = in_array($v, self::STATUTS, true) ? $v : 'en_attente'; }
    public function setDateCreation(string $v): void { $this->dateCreation = $v; }
    public function setDatePaiement(?string $v): void { $this->datePaiement = $v; }

    /** Construit l'objet à partir d'une ligne lue en base (PDO::FETCH_ASSOC). */
    public static function fromArray(array $row): self
    {
        $p = new self();
        $p->setIdPaiement((int) ($row['id_paiement'] ?? 0));
        $p->setIdFacture((int) ($row['id_facture'] ?? 0));
        $p->setStripeSession((string) ($row['stripe_session'] ?? ''));
        $p->setStripePaiement(isset($row['stripe_paiement']) && $row['stripe_paiement'] !== '' ? (string) $row['stripe_paiement'] : null);
        $p->setMontant((float) ($row['montant'] ?? 0));
        $p->setMontantStripe((int) ($row['montant_stripe'] ?? 0));
        $p->setDevise((string) ($row['devise'] ?? 'tnd'));
        $p->setStatut((string) ($row['statut'] ?? 'en_attente'));
        $p->setDateCreation((string) ($row['date_creation'] ?? ''));
        $p->setDatePaiement(isset($row['date_paiement']) && $row['date_paiement'] !== '' ? (string) $row['date_paiement'] : null);
        return $p;
    }
}
