<?php
/**
 * models/AnalyseFactureModel.php — Module 2 (Hiba)
 * Représente UNE ligne de la table « analyse_facture » (relation 1-1 avec facture).
 *
 * Règle du workshop : uniquement des attributs privés, des getters/setters et fromArray().
 * Aucune requête SQL, aucune logique métier (tout est dans AnalyseFactureController).
 */

declare(strict_types=1);

class AnalyseFactureModel
{
    /** Valeurs possibles de la colonne ENUM niveau. */
    public const NIVEAUX = ['normal', 'eleve', 'anormal'];

    // ------------------------------------------------------------
    // ATTRIBUTS (colonnes de la table analyse_facture)
    // ------------------------------------------------------------
    private int $idAnalyse = 0;
    private int $idFacture = 0;
    private ?float $variationPct = null;
    private ?float $moyenneZone = null;
    private string $niveau = 'normal';
    private ?string $recommandation = null;
    private ?string $gouvernorat = null;
    private ?float $tempMoyenne = null;
    private ?float $tempMax = null;
    private ?float $tempMin = null;
    private ?int $joursChauds = null;
    private ?int $joursFroids = null;
    private ?float $ecartTemp = null;
    private string $dateAnalyse = '';

    public function __construct()
    {
    }

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getIdAnalyse(): int { return $this->idAnalyse; }
    public function getIdFacture(): int { return $this->idFacture; }
    public function getVariationPct(): ?float { return $this->variationPct; }
    public function getMoyenneZone(): ?float { return $this->moyenneZone; }
    public function getNiveau(): string { return $this->niveau; }
    public function getRecommandation(): ?string { return $this->recommandation; }
    public function getGouvernorat(): ?string { return $this->gouvernorat; }
    public function getTempMoyenne(): ?float { return $this->tempMoyenne; }
    public function getTempMax(): ?float { return $this->tempMax; }
    public function getTempMin(): ?float { return $this->tempMin; }
    public function getJoursChauds(): ?int { return $this->joursChauds; }
    public function getJoursFroids(): ?int { return $this->joursFroids; }
    public function getEcartTemp(): ?float { return $this->ecartTemp; }
    public function getDateAnalyse(): string { return $this->dateAnalyse; }

    /** La météo de la période a-t-elle été obtenue ? (sinon : API indisponible ou période trop récente) */
    public function hasMeteo(): bool { return $this->tempMoyenne !== null; }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setIdAnalyse(int $v): void { $this->idAnalyse = $v; }
    public function setIdFacture(int $v): void { $this->idFacture = $v; }
    public function setVariationPct(?float $v): void { $this->variationPct = $v; }
    public function setMoyenneZone(?float $v): void { $this->moyenneZone = $v; }
    public function setNiveau(string $v): void { $this->niveau = in_array($v, self::NIVEAUX, true) ? $v : 'normal'; }
    public function setRecommandation(?string $v): void { $this->recommandation = $v; }
    public function setGouvernorat(?string $v): void { $this->gouvernorat = $v; }
    public function setTempMoyenne(?float $v): void { $this->tempMoyenne = $v; }
    public function setTempMax(?float $v): void { $this->tempMax = $v; }
    public function setTempMin(?float $v): void { $this->tempMin = $v; }
    public function setJoursChauds(?int $v): void { $this->joursChauds = $v; }
    public function setJoursFroids(?int $v): void { $this->joursFroids = $v; }
    public function setEcartTemp(?float $v): void { $this->ecartTemp = $v; }
    public function setDateAnalyse(string $v): void { $this->dateAnalyse = $v; }

    /** Construit l'objet à partir d'une ligne lue en base (PDO::FETCH_ASSOC). */
    public static function fromArray(array $row): self
    {
        $f = fn (string $col): ?float => isset($row[$col]) && $row[$col] !== '' ? (float) $row[$col] : null;
        $i = fn (string $col): ?int => isset($row[$col]) && $row[$col] !== '' ? (int) $row[$col] : null;

        $a = new self();
        $a->setIdAnalyse((int) ($row['id_analyse'] ?? 0));
        $a->setIdFacture((int) ($row['id_facture'] ?? 0));
        $a->setVariationPct($f('variation_pct'));
        $a->setMoyenneZone($f('moyenne_zone'));
        $a->setNiveau((string) ($row['niveau'] ?? 'normal'));
        $a->setRecommandation(isset($row['recommandation']) ? (string) $row['recommandation'] : null);
        $a->setGouvernorat(isset($row['gouvernorat']) ? (string) $row['gouvernorat'] : null);
        $a->setTempMoyenne($f('temp_moyenne'));
        $a->setTempMax($f('temp_max'));
        $a->setTempMin($f('temp_min'));
        $a->setJoursChauds($i('jours_chauds'));
        $a->setJoursFroids($i('jours_froids'));
        $a->setEcartTemp($f('ecart_temp'));
        $a->setDateAnalyse((string) ($row['date_analyse'] ?? ''));
        return $a;
    }
}
