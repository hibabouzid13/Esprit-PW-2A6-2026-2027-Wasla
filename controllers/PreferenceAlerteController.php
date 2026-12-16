<?php
/**
 * controllers/PreferenceAlerteController.php — Module 1 (Houssem)
 * Métier simple « Mes alertes » :
 *   1. le citoyen enregistre ses préférences (table « preference_alerte », 1 ligne par citoyen) ;
 *   2. le SERVEUR filtre les alertes (interruptions publiées par STEG / SONEDE) selon ces
 *      préférences et selon les zones de ses lieux suivis.
 *
 * Règles métier vérifiées ici (côté serveur) :
 *   - gravité minimale : on ne garde que les alertes de gravité >= au choix du citoyen ;
 *   - eau / électricité : une ressource désactivée n'apparaît plus ;
 *   - « uniquement mes lieux » : seules les alertes des gouvernorats de ses lieux ACTIFS restent ;
 *   - au moins un canal de notification doit être choisi.
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/FormMessages.php';
require_once __DIR__ . '/../models/PreferenceAlerteModel.php';
require_once __DIR__ . '/../models/LieuSuiviModel.php';

class PreferenceAlerteController extends Controller
{
    use FormMessages;

    /** Rang de chaque gravité : plus le nombre est grand, plus l'alerte est grave. */
    public const GRAVITES   = ['info' => 1, 'moderee' => 2, 'elevee' => 3, 'critique' => 4];
    public const FREQUENCES = ['immediate', 'quotidienne'];

    public const MESSAGES = [
        'gravite_min' => ['required' => 'Choisissez une gravité minimale.'],
        'frequence'   => ['required' => 'Choisissez une fréquence.'],
    ];

    /** Préférences du citoyen ; valeurs par défaut s'il n'a encore rien enregistré. */
    public function get(int $idUtilisateur): PreferenceAlerteModel
    {
        $stmt = $this->db->prepare('SELECT * FROM preference_alerte WHERE id_utilisateur = :moi');
        $stmt->execute(['moi' => $idUtilisateur]);
        $row = $stmt->fetch();
        if ($row) {
            return PreferenceAlerteModel::fromArray($row);
        }
        $defaut = new PreferenceAlerteModel();
        $defaut->setIdUtilisateur($idUtilisateur);
        return $defaut;
    }

    /**
     * Valide puis enregistre les préférences (création ou mise à jour de l'unique ligne du citoyen).
     *
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs (vide = enregistré)
     */
    public function save(array $post, int $idUtilisateur): array
    {
        $errors = $this->withMessages($this->validate($post, [
            'gravite_min' => 'required|in:' . implode(',', array_keys(self::GRAVITES)),
            'frequence'   => 'required|in:' . implode(',', self::FREQUENCES),
        ]));

        // Case cochée = « 1 » envoyé ; case décochée = rien envoyé
        $coche = static fn (string $k): int => ($post[$k] ?? '') === '1' ? 1 : 0;
        if ($coche('canal_site') + $coche('canal_email') + $coche('canal_sms') === 0) {
            $errors['canaux'] = 'Choisissez au moins un canal.';
        }
        if ($errors) {
            return $errors;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO preference_alerte
                    (id_utilisateur, alerte_eau, alerte_electricite, uniquement_mes_lieux,
                     gravite_min, canal_site, canal_email, canal_sms, frequence)
             VALUES (:moi, :eau, :elec, :mes_lieux, :gravite, :site, :email, :sms, :frequence)
             ON DUPLICATE KEY UPDATE
                    alerte_eau = VALUES(alerte_eau), alerte_electricite = VALUES(alerte_electricite),
                    uniquement_mes_lieux = VALUES(uniquement_mes_lieux), gravite_min = VALUES(gravite_min),
                    canal_site = VALUES(canal_site), canal_email = VALUES(canal_email),
                    canal_sms = VALUES(canal_sms), frequence = VALUES(frequence)'
        );
        $stmt->execute([
            'moi'       => $idUtilisateur,
            'eau'       => $coche('alerte_eau'),
            'elec'      => $coche('alerte_electricite'),
            'mes_lieux' => $coche('uniquement_mes_lieux'),
            'gravite'   => trim((string) $post['gravite_min']),
            'site'      => $coche('canal_site'),
            'email'     => $coche('canal_email'),
            'sms'       => $coche('canal_sms'),
            'frequence' => trim((string) $post['frequence']),
        ]);
        return [];
    }

    /**
     * Filtre le fil d'alertes (InterruptionController::getAlertFeed) pour CE citoyen.
     * Chaque alerte gardée reçoit 'mine' = true si elle touche un de ses lieux actifs.
     *
     * @param array<int, array<string, mixed>> $feed
     * @param LieuSuiviModel[] $lieux
     * @return array<int, array<string, mixed>>
     */
    public static function filterFeed(array $feed, PreferenceAlerteModel $pref, array $lieux): array
    {
        $mesZones = [];
        foreach ($lieux as $lieu) {
            if ($lieu->isActif()) {
                $mesZones[$lieu->getIdZone()] = true;
            }
        }
        $rangMin = self::GRAVITES[$pref->getGraviteMin()] ?? 1;

        $result = [];
        foreach ($feed as $alerte) {
            $mine = isset($mesZones[(int) $alerte['id_zone']]);
            if ($alerte['service'] === 'eau' && !$pref->isAlerteEau()) {
                continue;
            }
            if ($alerte['service'] === 'electricite' && !$pref->isAlerteElectricite()) {
                continue;
            }
            if ((self::GRAVITES[$alerte['severity']] ?? 1) < $rangMin) {
                continue;
            }
            if ($pref->isUniquementMesLieux() && !$mine) {
                continue;
            }
            $result[] = $alerte + ['mine' => $mine];
        }
        return $result;
    }

    /**
     * Préférences sous forme de tableau simple, pour le bloc JSON lu par js/services/alertes.js.
     *
     * @return array<string, mixed>
     */
    public static function toJs(PreferenceAlerteModel $p): array
    {
        return [
            'water'        => $p->isAlerteEau(),
            'electricity'  => $p->isAlerteElectricite(),
            'onlyMyPlaces' => $p->isUniquementMesLieux(),
            'minSeverity'  => $p->getGraviteMin(),
            'channels'     => ['site' => $p->isCanalSite(), 'email' => $p->isCanalEmail(), 'sms' => $p->isCanalSms()],
            'frequency'    => $p->getFrequence(),
        ];
    }
}
