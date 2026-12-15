<?php
/**
 * controllers/HttpClient.php — petit client HTTPS commun pour appeler une API externe (Module 2, Hiba).
 *
 * Utilisé par WaselController (Google Gemini), MeteoController (Open-Meteo) et StripeController ; réutilisable par tous
 * les modules. Il passe par cURL s'il est chargé, sinon par les flux HTTPS de PHP (extension openssl) :
 * sous XAMPP, Apache ne charge souvent pas php_curl.dll alors que la ligne de commande y arrive.
 * Le certificat du serveur est TOUJOURS vérifié (jamais de verify_peer à false).
 *
 * Chaque appel renvoie un tableau :
 *   ['status' => code HTTP (0 = échec réseau), 'body' => corps (null = échec réseau),
 *    'timeout' => délai dépassé ?, 'error' => message technique (pour le journal, jamais pour l'utilisateur)]
 */

declare(strict_types=1);

class HttpClient
{
    /**
     * GET : lit une ressource (ex. API météo).
     * @param list<string> $headers
     * @return array{status: int, body: ?string, timeout: bool, error: string}
     */
    public static function get(string $url, array $headers = [], int $timeout = 8): array
    {
        return self::envoyer('GET', $url, $headers, null, $timeout);
    }

    /**
     * POST d'un corps JSON déjà encodé (ex. API Gemini).
     * @param list<string> $headers
     * @return array{status: int, body: ?string, timeout: bool, error: string}
     */
    public static function postJson(string $url, array $headers, string $payload, int $timeout = 15): array
    {
        return self::envoyer('POST', $url, $headers, $payload, $timeout);
    }

    /**
     * POST d'un formulaire (application/x-www-form-urlencoded), format attendu par l'API Stripe.
     * @param list<string> $headers
     * @param array<string, mixed> $champs  tableaux imbriqués acceptés (line_items[0][quantity]…)
     * @return array{status: int, body: ?string, timeout: bool, error: string}
     */
    public static function postForm(string $url, array $headers, array $champs, int $timeout = 15): array
    {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        return self::envoyer('POST', $url, $headers, http_build_query($champs, '', '&', PHP_QUERY_RFC1738), $timeout);
    }

    /**
     * GET puis décodage JSON. Renvoie null si le réseau échoue, si le code n'est pas 200 ou si la
     * réponse n'est pas un objet JSON : l'appelant affiche alors un message « service indisponible ».
     * @param list<string> $headers
     * @return array<string, mixed>|null
     */
    public static function getJson(string $url, array $headers = [], int $timeout = 8): ?array
    {
        $rep = self::get($url, array_merge(['Accept: application/json'], $headers), $timeout);
        if ($rep['body'] === null || $rep['status'] !== 200) {
            error_log('HttpClient GET ' . parse_url($url, PHP_URL_HOST) . ' : HTTP ' . $rep['status']
                . ($rep['error'] !== '' ? ' — ' . $rep['error'] : ''));
            return null;
        }
        $data = json_decode($rep['body'], true);
        return is_array($data) ? $data : null;
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, body: ?string, timeout: bool, error: string}
     */
    private static function envoyer(string $methode, string $url, array $headers, ?string $payload, int $timeout): array
    {
        // Seulement des appels HTTPS vers une adresse fixée dans le code (jamais une URL venant de l'utilisateur)
        if (!str_starts_with($url, 'https://')) {
            return ['status' => 0, 'body' => null, 'timeout' => false, 'error' => 'URL non HTTPS refusée'];
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_CONNECTTIMEOUT => min(6, $timeout),
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,   // jamais désactivé
                CURLOPT_FOLLOWLOCATION => false,
            ];
            if ($methode === 'POST') {
                $options[CURLOPT_POST] = true;
                $options[CURLOPT_POSTFIELDS] = (string) $payload;
            }
            curl_setopt_array($ch, $options);
            $raw = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            curl_close($ch);
            return ['status' => $raw === false ? 0 : $status, 'body' => $raw === false ? null : (string) $raw,
                    'timeout' => $errno === CURLE_OPERATION_TIMEDOUT, 'error' => $error];
        }

        if (!ini_get('allow_url_fopen')) {
            return ['status' => 0, 'body' => null, 'timeout' => false, 'error' => 'allow_url_fopen désactivé'];
        }
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
        $cafile = (string) ini_get('openssl.cafile');
        if ($cafile !== '' && is_file($cafile)) {
            $ssl['cafile'] = $cafile;
        }
        $http = [
            'method'          => $methode,
            'header'          => implode("\r\n", $headers),
            'timeout'         => $timeout,
            'follow_location' => 0,
            'ignore_errors'   => true,   // lire aussi le corps des réponses 4xx/5xx
        ];
        if ($methode === 'POST') {
            $http['content'] = (string) $payload;
        }
        $context = stream_context_create(['http' => $http, 'ssl' => $ssl]);
        $start = microtime(true);
        $raw = @file_get_contents($url, false, $context);   // @ : l'échec réseau est géré juste après
        $recus = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);
        if ($raw === false) {
            $error = error_get_last()['message'] ?? 'échec de la connexion';
            return ['status' => 0, 'body' => null, 'timeout' => microtime(true) - $start >= $timeout - 1, 'error' => $error];
        }
        $status = 0;
        foreach ($recus as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $m)) {
                $status = (int) $m[1];
            }
        }
        return ['status' => $status, 'body' => (string) $raw, 'timeout' => false, 'error' => ''];
    }
}
