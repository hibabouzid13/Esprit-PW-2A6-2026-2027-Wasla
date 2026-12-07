<?php
/**
 * controllers/GeoController.php — Module 1 (Houssem)
 * Géolocalisation inverse : position GPS (lat, lon) → adresse lisible, pour pré-remplir
 * le champ « Adresse ou zone » du formulaire « Signaler une coupure ».
 *
 * API utilisée : OpenStreetMap Nominatim (gratuite, sans clé), appelée par le SERVEUR :
 * la CSP du site (connect-src 'self') interdit au navigateur d'appeler un autre site.
 * Règles d'usage de Nominatim respectées :
 *   - au plus 1 requête par seconde (ici : par session) ;
 *   - client identifié par un User-Agent générique (aucune donnée personnelle) ;
 *   - réponses mises en cache (1 h, coordonnées arrondies à ~10 m) ;
 *   - attribution « © OpenStreetMap » affichée sous le champ adresse.
 * Seules les coordonnées sont envoyées à OpenStreetMap ; rien n'est enregistré en base.
 */

declare(strict_types=1);

class GeoController
{
    private const URL        = 'https://nominatim.openstreetmap.org/reverse';
    private const USER_AGENT = 'WASLA-PW-Esprit/1.0 (projet etudiant)';
    private const CACHE_TTL  = 3600;   // secondes
    private const MIN_DELAY  = 1.0;    // secondes entre deux appels d'une même session

    /** Cadre de la Tunisie (mêmes bornes que le contrôle fait dans le navigateur). */
    public const BOUNDS = ['latMin' => 30.0, 'latMax' => 37.7, 'lonMin' => 7.4, 'lonMax' => 11.8];

    /**
     * Lit et vérifie une coordonnée envoyée en POST (nombre décimal, dans le cadre donné).
     * Une liste, du texte ou une valeur hors cadre → null.
     */
    public static function coordinate(mixed $raw, float $min, float $max): ?float
    {
        if (!is_string($raw) || !preg_match('/^-?\d{1,3}(\.\d{1,8})?$/', trim($raw))) {
            return null;
        }
        $value = (float) $raw;
        return $value >= $min && $value <= $max ? $value : null;
    }

    /**
     * @return array{ok: bool, address?: string, gouvernorat?: string, error?: string, status: int}
     */
    public function reverse(float $lat, float $lon): array
    {
        // Cache : même endroit (≈ 10 m) → même réponse, sans rappeler Nominatim
        $key = sprintf('%.4f,%.4f', $lat, $lon);
        $_SESSION['geo_cache'] = array_filter(
            $_SESSION['geo_cache'] ?? [],
            static fn (array $hit) => ($hit['t'] ?? 0) > time() - self::CACHE_TTL
        );
        if (isset($_SESSION['geo_cache'][$key])) {
            return ['ok' => true, 'status' => 200] + $_SESSION['geo_cache'][$key]['data'];
        }

        // Au plus 1 appel par seconde
        $now = microtime(true);
        if ($now - (float) ($_SESSION['geo_last_call'] ?? 0) < self::MIN_DELAY) {
            return ['ok' => false, 'status' => 429, 'error' => 'Trop de demandes : réessayez dans un instant.'];
        }
        $_SESSION['geo_last_call'] = $now;

        $url = self::URL . '?' . http_build_query([
            'format'          => 'jsonv2',
            'lat'             => sprintf('%.6f', $lat),
            'lon'             => sprintf('%.6f', $lon),
            'zoom'            => 18,
            'addressdetails'  => 1,
            'accept-language' => 'fr',
        ]);
        $raw = $this->get($url);
        $json = $raw !== null ? json_decode($raw, true) : null;
        if (!is_array($json) || isset($json['error']) || !isset($json['address']) || !is_array($json['address'])) {
            return ['ok' => false, 'status' => 502, 'error' => 'Adresse introuvable pour cette position : saisissez-la à la main.'];
        }

        $data = self::clean($json['address']);
        if ($data['address'] === '') {
            return ['ok' => false, 'status' => 502, 'error' => 'Adresse introuvable pour cette position : saisissez-la à la main.'];
        }
        $_SESSION['geo_cache'][$key] = ['t' => time(), 'data' => $data];
        return ['ok' => true, 'status' => 200] + $data;
    }

    /**
     * Ne garde que quelques champs texte de la réponse Nominatim (jamais la réponse brute).
     *
     * @param array<string, mixed> $a
     * @return array{address: string, gouvernorat: string}
     */
    private static function clean(array $a): array
    {
        $txt = static function (mixed $v): string {
            $v = is_string($v) ? trim(strip_tags($v)) : '';
            return mb_substr(preg_replace('/\s+/u', ' ', $v) ?? '', 0, 100);
        };
        $rue   = trim($txt($a['house_number'] ?? '') . ' ' . $txt($a['road'] ?? $a['pedestrian'] ?? $a['footway'] ?? ''));
        $lieu  = $txt($a['suburb'] ?? $a['neighbourhood'] ?? $a['quarter'] ?? $a['village'] ?? '');
        $ville = $txt($a['city'] ?? $a['town'] ?? $a['municipality'] ?? $a['county'] ?? '');

        $parts   = array_values(array_unique(array_filter([$rue, $lieu, $ville])));
        $address = mb_substr(implode(', ', $parts), 0, 255);

        // « Gouvernorat de Sfax » → « Sfax » (indication seulement : le navigateur choisit le gouvernorat
        // à partir des contours de la carte)
        $gouv = preg_replace('/^(Gouvernorat|Governorate)\s+(de\s+|d\'|of\s+)?/iu', '', $txt($a['state'] ?? '')) ?? '';
        return ['address' => $address, 'gouvernorat' => $gouv];
    }

    /**
     * GET HTTPS vers Nominatim (timeout court, certificat vérifié). null = échec réseau ou code ≠ 200.
     * cURL si l'extension est chargée, sinon file_get_contents() (le PHP d'Apache de XAMPP n'a pas toujours cURL).
     */
    private function get(string $url): ?string
    {
        if (!function_exists('curl_init')) {
            return $this->getWithoutCurl($url);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Accept-Language: fr'],
            CURLOPT_USERAGENT      => self::USER_AGENT,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_SSL_VERIFYPEER => true,   // jamais désactivé
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $raw !== false && $status === 200 ? (string) $raw : null;
    }

    /** Solution de secours sans cURL : mêmes en-têtes, même délai, certificat toujours vérifié. */
    private function getWithoutCurl(string $url): ?string
    {
        if (!ini_get('allow_url_fopen')) {
            return null;
        }
        $context = stream_context_create([
            'http' => [
                'method'          => 'GET',
                'header'          => "Accept: application/json\r\nAccept-Language: fr\r\n",
                'user_agent'      => self::USER_AGENT,
                'timeout'         => 5,
                'follow_location' => 0,
                'ignore_errors'   => true,   // lire aussi la réponse d'erreur pour connaître le code HTTP
            ],
            'ssl' => [
                'verify_peer'      => true,  // jamais désactivé
                'verify_peer_name' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $context);   // @ : l'échec réseau est géré juste après
        if ($raw === false) {
            return null;
        }
        // Première ligne des en-têtes de réponse : « HTTP/1.1 200 OK »
        $headers = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);
        $status = preg_match('#^HTTP/\S+\s+(\d{3})#', (string) ($headers[0] ?? ''), $m) ? (int) $m[1] : 0;
        return $status === 200 ? (string) $raw : null;
    }
}
