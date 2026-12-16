<?php
/**
 * models/PreferenceAlerteModel.php — Module 1 (Houssem)
 * Représente UNE ligne de la table « preference_alerte » (relation 1-1 avec utilisateur) :
 * ce que le citoyen veut recevoir. Attributs + getters/setters uniquement, aucun SQL.
 * Les valeurs par défaut sont celles d'un citoyen qui n'a encore rien enregistré.
 */

declare(strict_types=1);

class PreferenceAlerteModel
{
    private int $idUtilisateur = 0;
    private bool $alerteEau = true;
    private bool $alerteElectricite = true;
    private bool $uniquementMesLieux = true;
    private string $graviteMin = 'info';
    private bool $canalSite = true;
    private bool $canalEmail = false;
    private bool $canalSms = false;
    private string $frequence = 'immediate';

    public function __construct()
    {
    }

    public function getIdUtilisateur(): int { return $this->idUtilisateur; }
    public function isAlerteEau(): bool { return $this->alerteEau; }
    public function isAlerteElectricite(): bool { return $this->alerteElectricite; }
    public function isUniquementMesLieux(): bool { return $this->uniquementMesLieux; }
    public function getGraviteMin(): string { return $this->graviteMin; }
    public function isCanalSite(): bool { return $this->canalSite; }
    public function isCanalEmail(): bool { return $this->canalEmail; }
    public function isCanalSms(): bool { return $this->canalSms; }
    public function getFrequence(): string { return $this->frequence; }

    public function setIdUtilisateur(int $id): void { $this->idUtilisateur = $id; }
    public function setAlerteEau(bool $v): void { $this->alerteEau = $v; }
    public function setAlerteElectricite(bool $v): void { $this->alerteElectricite = $v; }
    public function setUniquementMesLieux(bool $v): void { $this->uniquementMesLieux = $v; }
    public function setGraviteMin(string $gravite): void { $this->graviteMin = $gravite; }
    public function setCanalSite(bool $v): void { $this->canalSite = $v; }
    public function setCanalEmail(bool $v): void { $this->canalEmail = $v; }
    public function setCanalSms(bool $v): void { $this->canalSms = $v; }
    public function setFrequence(string $frequence): void { $this->frequence = $frequence; }

    public static function fromArray(array $row): self
    {
        $p = new self();
        $p->setIdUtilisateur((int) ($row['id_utilisateur'] ?? 0));
        $p->setAlerteEau((int) ($row['alerte_eau'] ?? 1) === 1);
        $p->setAlerteElectricite((int) ($row['alerte_electricite'] ?? 1) === 1);
        $p->setUniquementMesLieux((int) ($row['uniquement_mes_lieux'] ?? 1) === 1);
        $p->setGraviteMin((string) ($row['gravite_min'] ?? 'info'));
        $p->setCanalSite((int) ($row['canal_site'] ?? 1) === 1);
        $p->setCanalEmail((int) ($row['canal_email'] ?? 0) === 1);
        $p->setCanalSms((int) ($row['canal_sms'] ?? 0) === 1);
        $p->setFrequence((string) ($row['frequence'] ?? 'immediate'));
        return $p;
    }
}
