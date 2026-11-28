<?php
/**
 * controllers/WaselController.php — Wasel, le chatbot du service « Factures & IA » (Module 2, Hiba).
 *
 * Fonctionnement :
 *   1. factures.js envoie la question (et les derniers messages) en POST + jeton CSRF à ?action=wasel-chat
 *   2. ce contrôleur ajoute les factures du citoyen connecté (lues en base, jamais envoyées par le navigateur)
 *   3. il appelle l'API Google Gemini côté serveur : la clé reste secrète (config/wasel.local.php)
 *   4. il renvoie la réponse en texte brut ; factures.js l'échappe avant de l'afficher (pas de HTML venant de l'IA)
 *
 * Wasel répond dans la langue du citoyen : derja tunisienne, français ou anglais.
 */

declare(strict_types=1);

class WaselController extends Controller
{
    private const API_URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /** Longueur maximale d'une question et d'un message de l'historique. */
    public const MAX_QUESTION = 500;
    private const MAX_HISTORY_TEXT = 2000;
    /** Nombre maximal de messages précédents envoyés à l'IA (contexte de la conversation). */
    private const MAX_HISTORY = 12;
    /** Nombre maximal de factures décrites à l'IA (les plus récentes). */
    private const MAX_BILLS = 24;

    /** Anti-abus : au plus 15 questions par tranche de 5 minutes et par session. */
    private const RATE_MAX = 15;
    private const RATE_WINDOW = 300;

    /** Modèles gratuits essayés dans l'ordre si config/wasel.local.php n'en donne pas. */
    private const DEFAULT_MODELS = ['gemini-flash-lite-latest', 'gemini-3.1-flash-lite', 'gemini-3.5-flash'];

    /** @return array{api_key: string, models: list<string>} */
    private static function config(): array
    {
        $file = __DIR__ . '/../config/wasel.local.php';
        $conf = is_file($file) ? require $file : [];
        $conf = is_array($conf) ? $conf : [];
        $key = is_string($conf['api_key'] ?? null) ? trim($conf['api_key']) : '';
        // 'models' : liste de modèles (le 1er, puis les suivants si Google est surchargé)
        $raw = $conf['models'] ?? ($conf['model'] ?? self::DEFAULT_MODELS);
        $models = array_values(array_filter(
            is_array($raw) ? $raw : [$raw],
            fn ($m) => is_string($m) && preg_match('/^[a-z0-9.\-]+$/', $m) === 1
        ));
        return ['api_key' => $key, 'models' => $models !== [] ? $models : self::DEFAULT_MODELS];
    }

    /**
     * Répond à une question du citoyen.
     *
     * @param mixed $question  $_POST['message']
     * @param mixed $history   $_POST['history'] : JSON [{role: "user"|"model", text: "..."}]
     * @return array{ok: bool, reply?: string, error?: string, offline?: bool}
     */
    public function repondre(UserModel $user, mixed $question, mixed $history): array
    {
        $question = is_string($question) ? trim($question) : '';
        if ($question === '') {
            return ['ok' => false, 'error' => 'Écrivez une question pour Wasel.'];
        }
        if (mb_strlen($question) > self::MAX_QUESTION) {
            return ['ok' => false, 'error' => 'Votre question est trop longue (' . self::MAX_QUESTION . ' caractères au maximum).'];
        }
        if (!self::autoriserQuestion()) {
            return ['ok' => false, 'error' => 'Vous avez posé beaucoup de questions. Patientez quelques minutes avant de recommencer.'];
        }

        $conf = self::config();
        if ($conf['api_key'] === '') {
            return ['ok' => false, 'offline' => true, 'error' => 'Wasel n\'est pas encore relié à l\'IA (clé Gemini absente).'];
        }

        $contents = self::historique($history);
        $contents[] = ['role' => 'user', 'parts' => [['text' => $question]]];

        $body = [
            'system_instruction' => ['parts' => [['text' => $this->consignes($user)]]],
            'contents' => $contents,
            'generationConfig' => ['temperature' => 0.6, 'maxOutputTokens' => 2048],
        ];

        // Modèle surchargé (503), quota atteint (429), retiré (404) ou trop lent : on essaie le suivant
        $result = ['ok' => false, 'offline' => true, 'error' => 'L\'IA est momentanément indisponible. Réessayez plus tard.'];
        foreach ($conf['models'] as $model) {
            $result = self::appelerGemini($conf['api_key'], $model, $body);
            if ($result['ok'] || empty($result['retry'])) {
                break;
            }
        }
        unset($result['retry']);
        return $result;
    }

    /** Fenêtre glissante simple stockée en session. */
    private static function autoriserQuestion(): bool
    {
        $now = time();
        $hits = array_filter(
            is_array($_SESSION['wasel_hits'] ?? null) ? $_SESSION['wasel_hits'] : [],
            fn ($t) => is_int($t) && $t > $now - self::RATE_WINDOW
        );
        if (count($hits) >= self::RATE_MAX) {
            $_SESSION['wasel_hits'] = array_values($hits);
            return false;
        }
        $hits[] = $now;
        $_SESSION['wasel_hits'] = array_values($hits);
        return true;
    }

    /**
     * Historique envoyé par le navigateur : uniquement des rôles connus et du texte borné.
     * Gemini exige que la conversation commence par un message « user ».
     *
     * @return list<array{role: string, parts: list<array{text: string}>}>
     */
    private static function historique(mixed $raw): array
    {
        $list = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($list)) {
            return [];
        }
        $out = [];
        foreach (array_slice(array_values($list), -self::MAX_HISTORY) as $msg) {
            if (!is_array($msg) || !in_array($msg['role'] ?? null, ['user', 'model'], true) || !is_string($msg['text'] ?? null)) {
                continue;
            }
            $text = trim(mb_substr($msg['text'], 0, self::MAX_HISTORY_TEXT));
            if ($text !== '') {
                $out[] = ['role' => $msg['role'], 'parts' => [['text' => $text]]];
            }
        }
        while ($out !== [] && $out[0]['role'] !== 'user') {
            array_shift($out);
        }
        return $out;
    }

    /** Consignes de Wasel + factures du citoyen connecté (lues en base). */
    private function consignes(UserModel $user): string
    {
        $factures = (new FactureController())->search(FactureController::scopeFor($user), FactureController::cleanFilters([]));
        // Ordre chronologique pour calculer, en PHP, la variation par rapport à la facture précédente
        // du même fournisseur : l'IA reçoit des comparaisons exactes au lieu de les deviner.
        usort($factures, fn (FactureModel $a, FactureModel $b) => strcmp($a->getPeriodeDebut(), $b->getPeriodeDebut()));
        $nombre = fn (float $n, int $dec) => rtrim(rtrim(number_format($n, $dec, '.', ''), '0'), '.');
        $precedente = [];
        $lignes = [];
        foreach ($factures as $f) {
            $type = $f->getTypeRessource();
            $eau = $type === 'eau';
            $unite = $eau ? 'm³' : 'kWh';
            $jours = max(1, (int) round((strtotime($f->getPeriodeFin()) - strtotime($f->getPeriodeDebut())) / 86400));
            $parJour = $f->getQuantite() / $jours;
            $comparaison = 'première facture de ce fournisseur';
            if (isset($precedente[$type])) {
                [$prevParJour, $prevMontant] = $precedente[$type];
                $varConso = $prevParJour > 0 ? ($parJour - $prevParJour) / $prevParJour * 100 : 0.0;
                $varMontant = $prevMontant > 0 ? ($f->getMontant() - $prevMontant) / $prevMontant * 100 : 0.0;
                $comparaison = sprintf(
                    'par rapport à la précédente : consommation par jour %s (%+.0f %%), montant %s (%+.0f %%)',
                    $varConso > 0.5 ? 'EN HAUSSE' : ($varConso < -0.5 ? 'EN BAISSE' : 'stable'), $varConso,
                    $varMontant > 0.5 ? 'en hausse' : ($varMontant < -0.5 ? 'en baisse' : 'stable'), $varMontant
                );
            }
            $precedente[$type] = [$parJour, $f->getMontant()];
            $lignes[] = sprintf(
                '- %s (%s) du %s au %s (%d jours) : %s %s, soit %s %s/jour ; %s DT ; %s%s ; %s',
                $eau ? 'SONEDE' : 'STEG', $eau ? 'eau' : 'électricité',
                $f->getPeriodeDebut(), $f->getPeriodeFin(), $jours,
                $nombre($f->getQuantite(), 2), $unite, $nombre($parJour, 2), $unite,
                number_format($f->getMontant(), 3, '.', ''),
                $f->getStatut() === 'payee' ? 'payée' : 'à payer',
                $f->getDateEcheance() !== null ? ', échéance ' . $f->getDateEcheance() : '',
                $comparaison
            );
        }
        // Les plus récentes d'abord, dans la limite de MAX_BILLS
        $lignes = array_slice(array_reverse($lignes), 0, self::MAX_BILLS);
        $factureTexte = $lignes === [] ? 'Aucune facture enregistrée pour le moment.' : implode("\n", $lignes);

        return <<<TXT
Tu es Wasel, l'assistant de WASLA, une plateforme tunisienne qui aide les citoyens à suivre leurs factures
d'électricité (STEG, en kWh) et d'eau (SONEDE, en m³) et à réduire leur consommation.

Langue (règle la plus importante) :
- Regarde UNIQUEMENT le DERNIER message du citoyen et réponds dans SA langue, même si la conversation
  avant était dans une autre langue :
  - message en français → réponse entièrement en français ;
  - message en anglais → réponse entièrement en anglais ;
  - message en derja tunisienne → réponse en derja, avec la même écriture (lettres latines « 3arbizi »
    avec chiffres 3, 7, 9, 5 si le citoyen écrit ainsi, sinon lettres arabes). Ne mélange pas les écritures.
- En derja, parle simplement et naturellement comme un Tunisien (ex. « barcha », « chnowa », « 9adech »,
  « bech », « ya3tik saha ») ; les mots techniques peuvent rester en français (facture, kWh, clim).
- Salue le citoyen par son prénom seulement dans ta première réponse, pas à chaque message.

Règles :
- Base-toi sur les factures ci-dessous ; n'invente jamais de facture, de montant ou de date.
- Pour dire si une facture a augmenté ou baissé, utilise UNIQUEMENT les comparaisons déjà calculées
  (« EN HAUSSE » / « EN BAISSE ») : ne recalcule pas et ne suppose pas une hausse.
- Les prix et tarifs que tu cites sont des estimations : dis-le.
- Reste sur les sujets factures, consommation, économies d'énergie et d'eau, fuites, échéances.
  Pour une autre demande, explique gentiment que tu ne peux aider que sur ces sujets.
- WASLA ne gère pas les paiements : le paiement se fait auprès de la STEG ou de la SONEDE.
- Ne demande jamais de mot de passe, de numéro de carte ou de données personnelles.
- Réponses courtes et claires (6 lignes au plus en général), texte simple :
  tu peux utiliser **gras** et des listes avec « - », pas de tableau ni de HTML.

Citoyen : {$user->getPrenom()}
Date du jour : {$this->aujourdhui()}
Factures enregistrées (les plus récentes d'abord) :
{$factureTexte}
TXT;
    }

    private function aujourdhui(): string
    {
        return date('Y-m-d');
    }

    /**
     * Un appel à un modèle. 'retry' => true : l'erreur vient du modèle (surcharge, quota, retiré,
     * trop lent), un autre modèle peut réussir ; false : inutile d'essayer (clé invalide…).
     *
     * @param array<string, mixed> $body
     * @return array{ok: bool, reply?: string, error?: string, offline?: bool, retry?: bool}
     */
    private static function appelerGemini(string $apiKey, string $model, array $body): array
    {
        [$status, $raw, $timeout, $netError] = self::postJson(
            sprintf(self::API_URL, $model),
            ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
            (string) json_encode($body, JSON_UNESCAPED_UNICODE)
        );
        if ($raw === null) {
            error_log('Wasel / Gemini (' . $model . ') : erreur réseau — ' . $netError);
            return ['ok' => false, 'offline' => true, 'retry' => $timeout,
                    'error' => 'Impossible de joindre l\'IA (connexion Internet ?).'];
        }
        $data = json_decode((string) $raw, true);
        if ($status !== 200) {
            // Détail technique dans le journal PHP uniquement, jamais affiché au citoyen
            error_log('Wasel / Gemini (' . $model . ') : HTTP ' . $status . ' — ' . mb_substr((string) $raw, 0, 500));
            $message = match (true) {
                $status === 429 => 'Wasel a atteint sa limite gratuite pour le moment. Réessayez dans une minute.',
                $status === 404 => 'Le modèle Gemini configuré est introuvable (config/wasel.local.php).',
                $status === 400 || $status === 403 => 'La clé Gemini est invalide ou non autorisée (config/wasel.local.php).',
                default => 'L\'IA est momentanément indisponible. Réessayez plus tard.',
            };
            return ['ok' => false, 'offline' => true, 'retry' => in_array($status, [404, 429, 500, 503, 504], true), 'error' => $message];
        }

        $parts = $data['candidates'][0]['content']['parts'] ?? [];
        $reply = '';
        foreach (is_array($parts) ? $parts : [] as $part) {
            if (is_array($part) && is_string($part['text'] ?? null) && empty($part['thought'])) {
                $reply .= $part['text'];
            }
        }
        $reply = trim($reply);
        if ($reply === '') {
            return ['ok' => false, 'error' => 'Wasel n\'a pas pu répondre à cette question. Essayez de la reformuler.'];
        }
        return ['ok' => true, 'reply' => $reply];
    }

    /**
     * POST HTTPS. Utilise cURL s'il est chargé, sinon les flux HTTPS de PHP (extension openssl) :
     * sous XAMPP, Apache ne charge souvent pas php_curl.dll (conflit de DLL), alors que la ligne
     * de commande y arrive. Le certificat du serveur est vérifié dans les deux cas.
     *
     * @param list<string> $headers
     * @return array{0: int, 1: ?string, 2: bool, 3: string} [code HTTP, corps (null = échec réseau), délai dépassé ?, erreur]
     */
    private static function postJson(string $url, array $headers, string $payload): array
    {
        $timeout = 15;   // au-delà, on passe au modèle suivant

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,   // jamais désactivé : on vérifie le certificat de Google
            ]);
            $raw = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            curl_close($ch);
            return [$status, $raw === false ? null : (string) $raw, $errno === CURLE_OPERATION_TIMEDOUT, $error];
        }

        $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
        $cafile = (string) ini_get('openssl.cafile');
        if ($cafile !== '' && is_file($cafile)) {
            $ssl['cafile'] = $cafile;
        }
        $context = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => implode("\r\n", $headers),
                'content'       => $payload,
                'timeout'       => $timeout,
                'ignore_errors' => true,   // lire aussi le corps des réponses 4xx/5xx
            ],
            'ssl' => $ssl,
        ]);
        $start = microtime(true);
        $raw = @file_get_contents($url, false, $context);
        $headersRecus = $http_response_header ?? [];
        if ($raw === false) {
            $error = error_get_last()['message'] ?? 'échec de la connexion';
            return [0, null, microtime(true) - $start >= $timeout - 1, $error];
        }
        $status = 0;
        foreach ($headersRecus as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];   // dernière ligne de statut (après d'éventuelles redirections)
            }
        }
        return [$status, $raw, false, ''];
    }
}
