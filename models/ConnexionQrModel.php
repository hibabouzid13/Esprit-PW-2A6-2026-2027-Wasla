<?php
/**
 * models/ConnexionQrModel.php
 * Représente UNE ligne de la table « connexion_qr » (demande « Se connecter avec QR Code »).
 *
 * Règle du workshop : attributs privés, getters/setters et fromArray() uniquement.
 * Le SQL et la logique sont dans controllers/QrLoginController.php.
 */

declare(strict_types=1);

class ConnexionQrModel
{
    private int $idConnexionQr = 0;
    private string $statut = 'en_attente';
    private ?int $idUtilisateur = null;
    private string $typeAppareil = 'ordinateur';
    private string $navigateur = '';
    private string $systeme = '';
    private ?string $ip = null;
    private string $dateCreation = '';
    private string $dateExpiration = '';
    private ?string $dateScan = null;
    private ?string $dateConfirmation = null;
    private ?string $dateUtilisation = null;

    public function __construct()
    {
    }

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getIdConnexionQr(): int { return $this->idConnexionQr; }
    public function getStatut(): string { return $this->statut; }
    public function getIdUtilisateur(): ?int { return $this->idUtilisateur; }
    public function getTypeAppareil(): string { return $this->typeAppareil; }
    public function getNavigateur(): string { return $this->navigateur; }
    public function getSysteme(): string { return $this->systeme; }
    public function getIp(): ?string { return $this->ip; }
    public function getDateCreation(): string { return $this->dateCreation; }
    public function getDateExpiration(): string { return $this->dateExpiration; }
    public function getDateScan(): ?string { return $this->dateScan; }
    public function getDateConfirmation(): ?string { return $this->dateConfirmation; }
    public function getDateUtilisation(): ?string { return $this->dateUtilisation; }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setIdConnexionQr(int $id): void { $this->idConnexionQr = $id; }
    public function setStatut(string $statut): void { $this->statut = $statut; }
    public function setIdUtilisateur(?int $id): void { $this->idUtilisateur = $id; }
    public function setTypeAppareil(string $type): void { $this->typeAppareil = $type; }
    public function setNavigateur(string $navigateur): void { $this->navigateur = $navigateur; }
    public function setSysteme(string $systeme): void { $this->systeme = $systeme; }
    public function setIp(?string $ip): void { $this->ip = $ip; }
    public function setDateCreation(string $date): void { $this->dateCreation = $date; }
    public function setDateExpiration(string $date): void { $this->dateExpiration = $date; }
    public function setDateScan(?string $date): void { $this->dateScan = $date; }
    public function setDateConfirmation(?string $date): void { $this->dateConfirmation = $date; }
    public function setDateUtilisation(?string $date): void { $this->dateUtilisation = $date; }

    /** @param array<string, mixed> $row */
    public static function fromArray(array $row): self
    {
        $q = new self();
        $q->setIdConnexionQr((int) ($row['id_connexion_qr'] ?? 0));
        $q->setStatut((string) ($row['statut'] ?? 'en_attente'));
        $q->setIdUtilisateur(isset($row['id_utilisateur']) ? (int) $row['id_utilisateur'] : null);
        $q->setTypeAppareil((string) ($row['type_appareil'] ?? 'ordinateur'));
        $q->setNavigateur((string) ($row['navigateur'] ?? ''));
        $q->setSysteme((string) ($row['systeme'] ?? ''));
        $q->setIp(isset($row['ip']) ? (string) $row['ip'] : null);
        $q->setDateCreation((string) ($row['date_creation'] ?? ''));
        $q->setDateExpiration((string) ($row['date_expiration'] ?? ''));
        $q->setDateScan(isset($row['date_scan']) ? (string) $row['date_scan'] : null);
        $q->setDateConfirmation(isset($row['date_confirmation']) ? (string) $row['date_confirmation'] : null);
        $q->setDateUtilisation(isset($row['date_utilisation']) ? (string) $row['date_utilisation'] : null);
        return $q;
    }
}
