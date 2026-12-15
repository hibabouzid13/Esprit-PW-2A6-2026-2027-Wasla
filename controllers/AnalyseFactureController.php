<?php
/**
 * controllers/AnalyseFactureController.php — métier avancé du Module 2 (Hiba) :
 * « la météo explique-t-elle ma facture ? »
 *
 * Pour une facture :
 *   1. écart de consommation PAR JOUR avec la facture précédente du même fournisseur ;
 *   2. météo de SA période dans le gouvernorat du citoyen (API Open-Meteo, MeteoController),
 *      et écart de température avec la période de la facture précédente ;
 *   3. décision : niveau normal / élevé / anormal + recommandation (evaluer()) ;
 *   4. enregistrement dans la table analyse_facture (1 analyse par facture, INSERT … ON DUPLICATE KEY UPDATE).
 *
 * L'analyse est calculée à la première consultation de la facture puis relue en base ; elle est
 * supprimée (donc recalculée) quand une facture du citoyen est ajoutée, modifiée ou supprimée,
 * puisque la « facture précédente » peut alors changer.
 */

declare(strict_types=1);

class AnalyseFactureController extends Controller
{
    /** Au-delà de ces écarts (en % par jour), la consommation est jugée élevée puis anormale. */
    public const SEUIL_ELEVE = 15.0;
    public const SEUIL_ANORMAL = 40.0;
    /** Écart de température (°C) avec la période précédente jugé significatif. */
    public const ECART_TEMP = 2.0;
    /** Moyenne du gouvernorat publiée seulement si au moins 3 autres citoyens ont une facture (vie privée). */
    private const MIN_CITOYENS_ZONE = 3;
    /** Délai avant de réessayer l'API si la météo n'a pas pu être obtenue. */
    private const REESSAI_MINUTES = 60;

    /**
     * Analyse d'une facture : relue en base, ou calculée puis enregistrée.
     * $facture et $precedente viennent de FactureController (déjà limitées au périmètre du citoyen).
     */
    public function pourFacture(FactureModel $facture, ?FactureModel $precedente): AnalyseFactureModel
    {
        $existante = $this->lire($facture->getIdFacture());
        if ($existante !== null && !$this->aRecalculer($existante, $facture)) {
            return $existante;
        }
        return $this->calculer($facture, $precedente);
    }

    /**
     * Supprime les analyses de toutes les factures d'un citoyen (appelé après un ajout, une
     * modification ou une suppression) : elles seront recalculées à la prochaine consultation.
     */
    public function invalider(int $idUtilisateur): void
    {
        $stmt = $this->db->prepare(
            'DELETE a FROM analyse_facture a
             INNER JOIN facture f ON f.id_facture = a.id_facture
             WHERE f.id_utilisateur = :u'
        );
        $stmt->execute(['u' => $idUtilisateur]);
    }

    private function lire(int $idFacture): ?AnalyseFactureModel
    {
        $stmt = $this->db->prepare('SELECT * FROM analyse_facture WHERE id_facture = :id LIMIT 1');
        $stmt->execute(['id' => $idFacture]);
        $row = $stmt->fetch();
        return $row ? AnalyseFactureModel::fromArray($row) : null;
    }

    /**
     * Une analyse enregistrée est refaite :
     *  - si elle date d'avant la fin de l'archive météo de la période (météo partielle) et que l'archive est complète ;
     *  - si la météo n'a pas pu être obtenue (API indisponible), au plus une fois par heure.
     */
    private function aRecalculer(AnalyseFactureModel $a, FactureModel $f): bool
    {
        $archiveComplete = new DateTimeImmutable($f->getPeriodeFin()) <= MeteoController::dernierJourDisponible();
        if (!$archiveComplete) {
            return false;
        }
        $dateAnalyse = new DateTimeImmutable($a->getDateAnalyse() ?: 'now');
        $archiveDuJour = MeteoController::dernierJourDisponible($dateAnalyse->setTime(0, 0));
        if ($a->hasMeteo()) {
            return $archiveDuJour < new DateTimeImmutable($f->getPeriodeFin());
        }
        return $dateAnalyse < new DateTimeImmutable('-' . self::REESSAI_MINUTES . ' minutes');
    }

    private function calculer(FactureModel $f, ?FactureModel $precedente): AnalyseFactureModel
    {
        $variation = null;
        if ($precedente !== null) {
            $prevParJour = self::parJour($precedente);
            $variation = $prevParJour > 0 ? round((self::parJour($f) - $prevParJour) / $prevParJour * 100, 2) : null;
        }

        $gouvernorat = $this->gouvernorat($f->getIdUtilisateur());
        $meteo = $gouvernorat !== null ? MeteoController::periode($gouvernorat, $f->getPeriodeDebut(), $f->getPeriodeFin()) : null;
        $ecart = null;
        if ($meteo !== null && $precedente !== null) {
            $meteoPrec = MeteoController::periode($gouvernorat, $precedente->getPeriodeDebut(), $precedente->getPeriodeFin());
            $ecart = $meteoPrec !== null ? round($meteo['moyenne'] - $meteoPrec['moyenne'], 1) : null;
        }

        [$niveau, $recommandation] = self::evaluer($f->getTypeRessource(), $variation, $meteo, $ecart);

        $a = new AnalyseFactureModel();
        $a->setIdFacture($f->getIdFacture());
        $a->setVariationPct($variation);
        $a->setMoyenneZone($gouvernorat !== null ? $this->moyenneZone($f, $gouvernorat) : null);
        $a->setNiveau($niveau);
        $a->setRecommandation($recommandation);
        $a->setGouvernorat($gouvernorat);
        $a->setTempMoyenne($meteo['moyenne'] ?? null);
        $a->setTempMax($meteo['max'] ?? null);
        $a->setTempMin($meteo['min'] ?? null);
        $a->setJoursChauds($meteo['jours_chauds'] ?? null);
        $a->setJoursFroids($meteo['jours_froids'] ?? null);
        $a->setEcartTemp($ecart);
        $a->setDateAnalyse(date('Y-m-d H:i:s'));
        $this->enregistrer($a);
        return $a;
    }

    /** INSERT ou mise à jour (clé unique uq_analyse_facture : une seule analyse par facture). */
    private function enregistrer(AnalyseFactureModel $a): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO analyse_facture (id_facture, variation_pct, moyenne_zone, niveau, recommandation, gouvernorat,
                                          temp_moyenne, temp_max, temp_min, jours_chauds, jours_froids, ecart_temp, date_analyse)
             VALUES (:f, :v, :mz, :n, :r, :g, :tmoy, :tmax, :tmin, :jc, :jf, :et, :d)
             ON DUPLICATE KEY UPDATE variation_pct = VALUES(variation_pct), moyenne_zone = VALUES(moyenne_zone),
                 niveau = VALUES(niveau), recommandation = VALUES(recommandation), gouvernorat = VALUES(gouvernorat),
                 temp_moyenne = VALUES(temp_moyenne), temp_max = VALUES(temp_max), temp_min = VALUES(temp_min),
                 jours_chauds = VALUES(jours_chauds), jours_froids = VALUES(jours_froids),
                 ecart_temp = VALUES(ecart_temp), date_analyse = VALUES(date_analyse)'
        );
        $stmt->execute([
            'f' => $a->getIdFacture(), 'v' => $a->getVariationPct(), 'mz' => $a->getMoyenneZone(),
            'n' => $a->getNiveau(), 'r' => $a->getRecommandation(), 'g' => $a->getGouvernorat(),
            'tmoy' => $a->getTempMoyenne(), 'tmax' => $a->getTempMax(), 'tmin' => $a->getTempMin(),
            'jc' => $a->getJoursChauds(), 'jf' => $a->getJoursFroids(), 'et' => $a->getEcartTemp(),
            'd' => $a->getDateAnalyse(),
        ]);
    }

    /**
     * Gouvernorat du citoyen (sa zone, ou la zone parente si c'est une délégation).
     * null si le citoyen n'a pas renseigné de zone ou si elle n'a pas de coordonnées connues.
     */
    private function gouvernorat(int $idUtilisateur): ?string
    {
        $stmt = $this->db->prepare(
            "SELECT CASE WHEN z.type_zone = 'delegation' THEN p.nom_zone ELSE z.nom_zone END AS gouvernorat
             FROM utilisateur u
             INNER JOIN zone z ON z.id_zone = u.id_zone
             LEFT JOIN zone p ON p.id_zone = z.id_zone_parent
             WHERE u.id_utilisateur = :u LIMIT 1"
        );
        $stmt->execute(['u' => $idUtilisateur]);
        $nom = $stmt->fetchColumn();
        return is_string($nom) && MeteoController::gouvernoratConnu($nom) ? $nom : null;
    }

    /**
     * Consommation moyenne par jour des AUTRES citoyens du même gouvernorat, même fournisseur,
     * sur une période qui chevauche celle de la facture. null s'il y a moins de 3 citoyens (vie privée).
     */
    private function moyenneZone(FactureModel $f, string $gouvernorat): ?float
    {
        $stmt = $this->db->prepare(
            "SELECT AVG(fz.quantite / GREATEST(DATEDIFF(fz.periode_fin, fz.periode_debut), 1)) AS moyenne,
                    COUNT(DISTINCT fz.id_utilisateur) AS citoyens
             FROM facture fz
             INNER JOIN utilisateur u ON u.id_utilisateur = fz.id_utilisateur
             INNER JOIN zone z ON z.id_zone = u.id_zone
             LEFT JOIN zone p ON p.id_zone = z.id_zone_parent
             WHERE fz.type_ressource = :t AND fz.id_utilisateur <> :u
               AND fz.periode_debut <= :fin AND fz.periode_fin >= :debut
               AND (CASE WHEN z.type_zone = 'delegation' THEN p.nom_zone ELSE z.nom_zone END) = :g"
        );
        $stmt->execute([
            't' => $f->getTypeRessource(), 'u' => $f->getIdUtilisateur(),
            'debut' => $f->getPeriodeDebut(), 'fin' => $f->getPeriodeFin(), 'g' => $gouvernorat,
        ]);
        $row = $stmt->fetch();
        if (!$row || (int) $row['citoyens'] < self::MIN_CITOYENS_ZONE || $row['moyenne'] === null) {
            return null;
        }
        return round((float) $row['moyenne'], 2);
    }

    /** Consommation moyenne par jour (même calcul que la page « Voir » et Factures & IA). */
    public static function parJour(FactureModel $f): float
    {
        $jours = (int) (new DateTimeImmutable($f->getPeriodeDebut()))->diff(new DateTimeImmutable($f->getPeriodeFin()))->days;
        return $f->getQuantite() / max(1, $jours);
    }

    /**
     * RÈGLE MÉTIER : niveau et recommandation à partir de l'écart de consommation et de la météo.
     *
     *  - écart ≤ +15 %                                  → normal
     *  - écart > +15 % ET la météo l'explique           → élevé (climatisation, chauffage, arrosage…)
     *  - écart entre +15 % et +40 % sans explication    → élevé
     *  - écart > +40 % sans explication météo           → anormal (vérifier le compteur, contester)
     *
     * La météo « explique » une hausse quand la période est nettement plus chaude (≥ 2 °C de plus)
     * et chaude (électricité : climatisation ; eau : arrosage, douches), ou nettement plus froide
     * et froide (électricité : chauffage). Sans facture précédente comparable, on regarde la température seule.
     *
     * @param array{moyenne: float, max: float, min: float, jours_chauds: int, jours_froids: int, jours: int}|null $meteo
     * @return array{0: string, 1: string} [niveau, recommandation]
     */
    public static function evaluer(string $type, ?float $variation, ?array $meteo, ?float $ecartTemp): array
    {
        $eau = $type === 'eau';
        $cause = self::causeMeteo($eau, $meteo, $ecartTemp);
        $conseil = match ($cause) {
            'chaleur' => $eau
                ? 'Arrosez tôt le matin ou le soir, préférez les douches courtes et vérifiez qu\'aucun robinet ne fuit.'
                : 'Réglez la climatisation sur 26 °C, fermez volets et rideaux aux heures chaudes et éteignez-la dans les pièces vides.',
            'froid'   => 'Chauffez à 19-20 °C, fermez portes et fenêtres et limitez les radiateurs électriques d\'appoint.',
            default   => $eau
                ? 'Vérifiez régulièrement la chasse d\'eau et les robinets : une petite fuite peut coûter cher.'
                : 'Éteignez les appareils en veille et privilégiez les heures creuses pour les gros appareils.',
        };

        if ($variation === null) {
            $intro = $meteo === null
                ? 'Pas encore de facture précédente à comparer.'
                : 'Pas encore de facture précédente à comparer. ' . self::resumeMeteo($meteo) . '.';
            return ['normal', $intro . ' ' . $conseil];
        }

        $pct = self::pct($variation);
        if ($variation <= self::SEUIL_ELEVE) {
            $debut = $variation < 0
                ? 'Consommation en baisse (' . $pct . ' par jour) : bonne nouvelle.'
                : 'Consommation stable (' . $pct . ' par jour).';
            return ['normal', $debut . ' ' . $conseil];
        }

        if ($cause !== null) {
            $raison = $cause === 'chaleur'
                ? ($eau ? 'la chaleur augmente l\'usage de l\'eau' : 'la climatisation en est probablement la cause')
                : 'le chauffage en est probablement la cause';
            return ['eleve', 'Hausse de ' . $pct . ' par jour, avec ' . self::resumeMeteo($meteo, $ecartTemp)
                . ' : ' . $raison . '. ' . $conseil];
        }

        $meteoTexte = $meteo !== null ? ' alors que la météo était proche de la période précédente (' . self::resumeMeteo($meteo) . ')' : '';
        if ($variation <= self::SEUIL_ANORMAL) {
            return ['eleve', 'Hausse de ' . $pct . ' par jour' . $meteoTexte . '. ' . $conseil];
        }
        return ['anormal', 'Hausse de ' . $pct . ' par jour' . $meteoTexte
            . ' : consommation anormale. Relevez l\'index de votre compteur et comparez-le à la facture, '
            . 'cherchez une fuite ou un appareil défectueux. Si le relevé est faux, contestez la facture.'];
    }

    /** 'chaleur', 'froid' ou null : la météo explique-t-elle une hausse de consommation ? */
    private static function causeMeteo(bool $eau, ?array $meteo, ?float $ecartTemp): ?string
    {
        if ($meteo === null) {
            return null;
        }
        $moy = $meteo['moyenne'];
        if ($ecartTemp !== null) {
            if ($ecartTemp >= self::ECART_TEMP && $moy >= ($eau ? 22 : 24)) {
                return 'chaleur';
            }
            if (!$eau && $ecartTemp <= -self::ECART_TEMP && $moy <= 16) {
                return 'froid';
            }
            return null;
        }
        // Pas de météo de la période précédente : la température seule
        if ($moy >= 27) {
            return 'chaleur';
        }
        return !$eau && $moy <= 12 ? 'froid' : null;
    }

    private static function resumeMeteo(array $meteo, ?float $ecartTemp = null): string
    {
        $texte = self::degres($meteo['moyenne']) . ' de moyenne';
        if ($ecartTemp !== null && abs($ecartTemp) >= self::ECART_TEMP) {
            $texte .= ' (' . ($ecartTemp > 0 ? '+' : '−') . self::degres(abs($ecartTemp)) . ' par rapport à la période précédente)';
        }
        if ($meteo['jours_chauds'] > 0) {
            $texte .= ', ' . $meteo['jours_chauds'] . ' jour' . ($meteo['jours_chauds'] > 1 ? 's' : '') . ' à 30 °C ou plus';
        }
        return $texte;
    }

    public static function degres(float $t): string
    {
        return number_format($t, 1, ',', ' ') . ' °C';
    }

    private static function pct(float $v): string
    {
        return ($v > 0 ? '+' : ($v < 0 ? '−' : '')) . number_format(abs($v), 0, ',', ' ') . ' %';
    }

    public static function niveauLabel(string $niveau): string
    {
        return ['normal' => 'Consommation normale', 'eleve' => 'Consommation élevée', 'anormal' => 'Consommation anormale'][$niveau] ?? 'Analyse';
    }
}
