<?php
/**
 * models/AppareilSessionModel.php
 * Représente UNE ligne de la table « appareil_session » (un appareil connecté à un compte).
 *
 * Règle du workshop : attributs privés, getters/setters et fromArray() uniquement.
 * Le SQL et la logique sont dans controllers/DeviceController.php.
 */

declare(strict_types=1);

class AppareilSessionModel
{
    private int $idAppareil = 0;
    private int $idUtilisateur = 0;
    private string $typeAppareil = 'ordinateur';
    private string $navigateur = '';
    private string $systeme = '';
    private ?string $ip = null;
    private string $methode = 'mot_de_passe';
    private string $dateConnexion = '';
    private string $derniereActivite = '';
    private ?string $dateRevocation = null;

    /** true si c'est l'appareil qui affiche la page (calculé par DeviceController, pas une colonne). */
    private bool $courant = false;

    public function __construct()
    {
    }

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getIdAppareil(): int { return $this->idAppareil; }
    public function getIdUtilisateur(): int { return $this->idUtilisateur; }
    public function getTypeAppareil(): string { return $this->typeAppareil; }
    public function getNavigateur(): string { return $this->navigateur; }
    public function getSysteme(): string { return $this->systeme; }
    public function getIp(): ?string { return $this->ip; }
    public function getMethode(): string { return $this->methode; }
    public function getDateConnexion(): string { return $this->dateConnexion; }
    public function getDerniereActivite(): string { return $this->derniereActivite; }
    public function getDateRevocation(): ?string { return $this->dateRevocation; }
    public function isCourant(): bool { return $this->courant; }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setIdAppareil(int $id): void { $this->idAppareil = $id; }
    public function setIdUtilisateur(int $id): void { $this->idUtilisateur = $id; }
    public function setTypeAppareil(string $type): void { $this->typeAppareil = $type; }
    public function setNavigateur(string $navigateur): void { $this->navigateur = $navigateur; }
    public function setSysteme(string $systeme): void { $this->systeme = $systeme; }
    public function setIp(?string $ip): void { $this->ip = $ip; }
    public function setMethode(string $methode): void { $this->methode = $methode; }
    public function setDateConnexion(string $date): void { $this->dateConnexion = $date; }
    public function setDerniereActivite(string $date): void { $this->derniereActivite = $date; }
    public function setDateRevocation(?string $date): void { $this->dateRevocation = $date; }
    public function setCourant(bool $courant): void { $this->courant = $courant; }

    /** @param array<string, mixed> $row */
    public static function fromArray(array $row): self
    {
        $a = new self();
        $a->setIdAppareil((int) ($row['id_appareil'] ?? 0));
        $a->setIdUtilisateur((int) ($row['id_utilisateur'] ?? 0));
        $a->setTypeAppareil((string) ($row['type_appareil'] ?? 'ordinateur'));
        $a->setNavigateur((string) ($row['navigateur'] ?? ''));
        $a->setSysteme((string) ($row['systeme'] ?? ''));
        $a->setIp(isset($row['ip']) ? (string) $row['ip'] : null);
        $a->setMethode((string) ($row['methode'] ?? 'mot_de_passe'));
        $a->setDateConnexion((string) ($row['date_connexion'] ?? ''));
        $a->setDerniereActivite((string) ($row['derniere_activite'] ?? ''));
        $a->setDateRevocation(isset($row['date_revocation']) ? (string) $row['date_revocation'] : null);
        return $a;
    }
}
