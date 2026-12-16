<?php
/**
 * models/LieuSuiviModel.php — Module 1 (Houssem)
 * Représente UNE ligne de la table « lieu_suivi » : un lieu que le citoyen surveille
 * (domicile, travail, proche…). Attributs + getters/setters uniquement, aucun SQL.
 * nomZone n'est pas une colonne : il vient de la jointure avec « zone » (affichage).
 */

declare(strict_types=1);

class LieuSuiviModel
{
    private int $idLieu = 0;
    private int $idUtilisateur = 0;
    private string $typeLieu = 'domicile';
    private string $libelle = '';
    private int $idZone = 0;
    private string $nomZone = '';
    private ?string $quartier = null;
    private bool $actif = true;
    private string $dateAjout = '';

    public function __construct()
    {
    }

    public function getIdLieu(): int { return $this->idLieu; }
    public function getIdUtilisateur(): int { return $this->idUtilisateur; }
    public function getTypeLieu(): string { return $this->typeLieu; }
    public function getLibelle(): string { return $this->libelle; }
    public function getIdZone(): int { return $this->idZone; }
    public function getNomZone(): string { return $this->nomZone; }
    public function getQuartier(): ?string { return $this->quartier; }
    public function isActif(): bool { return $this->actif; }
    public function getDateAjout(): string { return $this->dateAjout; }

    public function setIdLieu(int $id): void { $this->idLieu = $id; }
    public function setIdUtilisateur(int $id): void { $this->idUtilisateur = $id; }
    public function setTypeLieu(string $type): void { $this->typeLieu = $type; }
    public function setLibelle(string $libelle): void { $this->libelle = $libelle; }
    public function setIdZone(int $id): void { $this->idZone = $id; }
    public function setNomZone(string $nom): void { $this->nomZone = $nom; }
    public function setQuartier(?string $quartier): void { $this->quartier = $quartier; }
    public function setActif(bool $actif): void { $this->actif = $actif; }
    public function setDateAjout(string $date): void { $this->dateAjout = $date; }

    public static function fromArray(array $row): self
    {
        $l = new self();
        $l->setIdLieu((int) ($row['id_lieu'] ?? 0));
        $l->setIdUtilisateur((int) ($row['id_utilisateur'] ?? 0));
        $l->setTypeLieu((string) ($row['type_lieu'] ?? 'domicile'));
        $l->setLibelle((string) ($row['libelle'] ?? ''));
        $l->setIdZone((int) ($row['id_zone'] ?? 0));
        $l->setNomZone((string) ($row['nom_zone'] ?? ''));
        $l->setQuartier(isset($row['quartier']) && $row['quartier'] !== '' ? (string) $row['quartier'] : null);
        $l->setActif((int) ($row['actif'] ?? 1) === 1);
        $l->setDateAjout((string) ($row['date_ajout'] ?? ''));
        return $l;
    }
}
