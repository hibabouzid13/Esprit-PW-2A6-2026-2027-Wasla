<?php
/**
 * controllers/MeteoController.php — météo d'une période, via l'API Open-Meteo (Module 2, Hiba).
 *
 * API utilisée : Open-Meteo « Historical Weather » (archive), gratuite et SANS clé.
 *   https://archive-api.open-meteo.com/v1/archive?latitude=…&longitude=…&start_date=…&end_date=…
 *       &daily=temperature_2m_max,temperature_2m_min,temperature_2m_mean&timezone=Africa/Tunis
 * Elle renvoie une température par jour ; on en tire la moyenne, le maximum, le minimum,
 * le nombre de jours chauds (max ≥ 30 °C) et de jours froids (min < 10 °C).
 *
 * L'appel part du serveur PHP (HttpClient), jamais du navigateur : la CSP du site ne change pas.
 * Si l'API ne répond pas, on renvoie null et la page s'affiche quand même (« météo indisponible »).
 */

declare(strict_types=1);

class MeteoController
{
    private const API_URL = 'https://archive-api.open-meteo.com/v1/archive';

    /** Les archives ne sont complètes qu'après quelques jours : on s'arrête 6 jours avant aujourd'hui. */
    public const DELAI_ARCHIVE_JOURS = 6;

    public const SEUIL_CHAUD = 30.0;   // °C, température maximale de la journée
    public const SEUIL_FROID = 10.0;   // °C, température minimale de la journée

    /** Chef-lieu de chacun des 24 gouvernorats (latitude, longitude), mêmes noms que la table zone. */
    private const GOUVERNORATS = [
        'Ariana'      => [36.8625, 10.1956], 'Béja'        => [36.7256, 9.1817],
        'Ben Arous'   => [36.7531, 10.2189], 'Bizerte'     => [37.2744, 9.8739],
        'Gabès'       => [33.8815, 10.0982], 'Gafsa'       => [34.4250, 8.7842],
        'Jendouba'    => [36.5011, 8.7802],  'Kairouan'    => [35.6781, 10.0963],
        'Kasserine'   => [35.1676, 8.8365],  'Kébili'      => [33.7044, 8.9690],
        'Le Kef'      => [36.1822, 8.7148],  'Mahdia'      => [35.5047, 11.0622],
        'La Manouba'  => [36.8101, 10.0956], 'Médenine'    => [33.3549, 10.5055],
        'Monastir'    => [35.7643, 10.8113], 'Nabeul'      => [36.4561, 10.7376],
        'Sfax'        => [34.7406, 10.7603], 'Sidi Bouzid' => [35.0382, 9.4849],
        'Siliana'     => [36.0849, 9.3708],  'Sousse'      => [35.8256, 10.6084],
        'Tataouine'   => [32.9297, 10.4518], 'Tozeur'      => [33.9197, 8.1335],
        'Tunis'       => [36.8065, 10.1815], 'Zaghouan'    => [36.4029, 10.1429],
    ];

    /** Résultats déjà calculés pendant cette requête (évite d'appeler deux fois l'API pour la même période). */
    private static array $cache = [];

    public static function gouvernoratConnu(?string $gouvernorat): bool
    {
        return $gouvernorat !== null && isset(self::GOUVERNORATS[$gouvernorat]);
    }

    /**
     * Dernier jour dont la météo est disponible dans les archives.
     */
    public static function dernierJourDisponible(?DateTimeImmutable $aujourdhui = null): DateTimeImmutable
    {
        return ($aujourdhui ?? new DateTimeImmutable('today'))->modify('-' . self::DELAI_ARCHIVE_JOURS . ' days');
    }

    /**
     * Météo d'une période dans un gouvernorat.
     *
     * @return array{moyenne: float, max: float, min: float, jours_chauds: int, jours_froids: int, jours: int, complete: bool}|null
     *         null si le gouvernorat est inconnu, si la période n'est pas encore dans les archives
     *         ou si l'API ne répond pas correctement.
     */
    public static function periode(string $gouvernorat, string $debut, string $fin): ?array
    {
        if (!self::gouvernoratConnu($gouvernorat)) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $debut);
        $f = DateTimeImmutable::createFromFormat('!Y-m-d', $fin);
        if ($d === false || $f === false || $f < $d) {
            return null;
        }
        // On ne demande que les jours déjà archivés : une période récente est tronquée, une période future refusée
        $limite = self::dernierJourDisponible();
        $complete = $f <= $limite;
        if (!$complete) {
            $f = $limite;
        }
        if ($f < $d) {
            return null;
        }

        [$lat, $lon] = self::GOUVERNORATS[$gouvernorat];
        $url = self::API_URL . '?' . http_build_query([
            'latitude'   => $lat,
            'longitude'  => $lon,
            'start_date' => $d->format('Y-m-d'),
            'end_date'   => $f->format('Y-m-d'),
            'daily'      => 'temperature_2m_max,temperature_2m_min,temperature_2m_mean',
            'timezone'   => 'Africa/Tunis',
        ]);
        if (array_key_exists($url, self::$cache)) {
            return self::$cache[$url];
        }

        $data = HttpClient::getJson($url, [], 8);
        $resultat = $data === null ? null : self::resumer($data);
        if ($resultat !== null) {
            $resultat['complete'] = $complete;
        }
        return self::$cache[$url] = $resultat;
    }

    /**
     * Vérifie la réponse de l'API puis calcule le résumé. Toute valeur absente, non numérique ou
     * hors des bornes physiques (−30 à 60 °C) est ignorée ; sans aucune journée valide → null.
     *
     * @param array<string, mixed> $data
     * @return array{moyenne: float, max: float, min: float, jours_chauds: int, jours_froids: int, jours: int}|null
     */
    public static function resumer(array $data): ?array
    {
        $daily = $data['daily'] ?? null;
        if (!is_array($daily)) {
            return null;
        }
        $maxs = $daily['temperature_2m_max'] ?? null;
        $mins = $daily['temperature_2m_min'] ?? null;
        $moys = $daily['temperature_2m_mean'] ?? null;
        if (!is_array($maxs) || !is_array($mins) || !is_array($moys)) {
            return null;
        }
        $valide = fn (mixed $t): bool => (is_int($t) || is_float($t)) && $t >= -30 && $t <= 60;

        $somme = 0.0;
        $jours = 0;
        $max = null;
        $min = null;
        $chauds = 0;
        $froids = 0;
        $n = min(count($maxs), count($mins), count($moys));
        for ($i = 0; $i < $n; $i++) {
            [$tMax, $tMin, $tMoy] = [$maxs[$i] ?? null, $mins[$i] ?? null, $moys[$i] ?? null];
            if (!$valide($tMax) || !$valide($tMin) || !$valide($tMoy)) {
                continue;
            }
            $somme += (float) $tMoy;
            $jours++;
            $max = $max === null ? (float) $tMax : max($max, (float) $tMax);
            $min = $min === null ? (float) $tMin : min($min, (float) $tMin);
            $chauds += $tMax >= self::SEUIL_CHAUD ? 1 : 0;
            $froids += $tMin < self::SEUIL_FROID ? 1 : 0;
        }
        if ($jours === 0) {
            return null;
        }
        return [
            'moyenne'      => round($somme / $jours, 1),
            'max'          => round((float) $max, 1),
            'min'          => round((float) $min, 1),
            'jours_chauds' => $chauds,
            'jours_froids' => $froids,
            'jours'        => $jours,
        ];
    }
}
