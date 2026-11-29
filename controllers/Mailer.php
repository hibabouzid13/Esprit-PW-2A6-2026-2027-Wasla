<?php
/**
 * controllers/Mailer.php — envoi d'e-mails (commun). Rangé dans controllers/ pour profiter du
 * chargement automatique de index.php ; ce n'est pas un contrôleur de page.
 *
 * Deux modes :
 *   - SMTP configuré (config/mail.local.php, ignoré par Git) : envoi réel, par exemple par Gmail
 *     avec un « mot de passe d'application ». Client SMTP minimal écrit ici (SSL 465 ou STARTTLS 587),
 *     sans bibliothèque externe ; le certificat du serveur est toujours vérifié.
 *   - Pas de configuration : l'e-mail est ENREGISTRÉ dans storage/mails/ (fichier .html, dossier
 *     interdit au navigateur et ignoré par Git). Pratique pour développer sans compte e-mail.
 *
 * Exemple : Mailer::envoyer('ali@exemple.tn', 'Ali', 'Sujet', '<p>HTML</p>', 'Texte');
 */

declare(strict_types=1);

final class Mailer
{
    private const TIMEOUT = 15;

    /** @return array<string, string|int> */
    private static function config(): array
    {
        $file = __DIR__ . '/../config/mail.local.php';
        $conf = is_file($file) ? require $file : [];
        return is_array($conf) ? $conf : [];
    }

    /** SMTP configuré ? (sinon les e-mails sont enregistrés dans storage/mails/) */
    public static function smtpConfigure(): bool
    {
        $c = self::config();
        return trim((string) ($c['host'] ?? '')) !== '' && trim((string) ($c['username'] ?? '')) !== '' && (string) ($c['password'] ?? '') !== '';
    }

    /**
     * Adresse publique du site, pour les liens des e-mails (ex. http://localhost/Esprit-PW-2A6-2026-2027-Wasla/).
     * On ne fait PAS confiance à l'en-tête Host envoyé par le visiteur (il pourrait mettre un lien vers SON
     * site dans l'e-mail) : base_url de la configuration, sinon seulement localhost / 127.0.0.1.
     */
    public static function urlDuSite(): ?string
    {
        $base = trim((string) (self::config()['base_url'] ?? ''));
        if ($base !== '') {
            return rtrim($base, '/') . '/';
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if (!preg_match('/^(localhost|127\.0\.0\.1)(:\d{1,5})?$/', $host)) {
            return null;
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
        return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
    }

    /** Supprime retours à la ligne et caractères de contrôle (anti injection d'en-têtes). */
    private static function propre(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
    }

    private static function encoder(string $text): string
    {
        return '=?UTF-8?B?' . base64_encode($text) . '?=';
    }

    /** Envoie (ou enregistre) un e-mail. true = envoyé / enregistré. */
    public static function envoyer(string $to, string $toName, string $subject, string $html, string $text): bool
    {
        $to = self::propre($to);
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $c = self::config();
        $fromEmail = self::propre((string) ($c['from_email'] ?? $c['username'] ?? 'no-reply@wasla.tn'));
        $fromName = self::propre((string) ($c['from_name'] ?? 'WASLA'));
        $boundary = 'wasla_' . bin2hex(random_bytes(12));
        $domain = substr((string) strrchr($fromEmail, '@'), 1) ?: 'wasla.tn';

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . self::encoder($fromName) . ' <' . $fromEmail . '>',
            'To: ' . self::encoder(self::propre($toName)) . ' <' . $to . '>',
            'Subject: ' . self::encoder(self::propre($subject)),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($text))
              . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($html))
              . "--$boundary--\r\n";
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;

        if (!self::smtpConfigure()) {
            return self::enregistrer($to, $subject, $html);
        }
        try {
            self::smtp($c, $fromEmail, $to, $message);
            return true;
        } catch (RuntimeException $e) {
            error_log('WASLA Mailer : ' . $e->getMessage());   // jamais affiché au visiteur
            return false;
        }
    }

    /** Mode développement : e-mail écrit dans storage/mails/ pour pouvoir l'ouvrir. */
    private static function enregistrer(string $to, string $subject, string $html): bool
    {
        $dir = __DIR__ . '/../storage/mails';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        if (!is_file(__DIR__ . '/../storage/.htaccess')) {
            file_put_contents(__DIR__ . '/../storage/.htaccess', "Require all denied\n");   // jamais lisible par le navigateur
        }
        $name = date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.html';
        $page = '<!doctype html><meta charset="utf-8"><title>' . htmlspecialchars($subject) . '</title>'
              . '<p style="font:13px monospace;color:#555">À : ' . htmlspecialchars($to) . ' — Sujet : ' . htmlspecialchars($subject) . '</p><hr>' . $html;
        return file_put_contents($dir . '/' . $name, $page) !== false;
    }

    /**
     * @param array<string, string|int> $c
     */
    private static function smtp(array $c, string $from, string $to, string $message): void
    {
        $host = (string) $c['host'];
        $port = (int) ($c['port'] ?? 465);
        $secure = strtolower((string) ($c['secure'] ?? ($port === 465 ? 'ssl' : 'tls')));
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
        $cafile = (string) ini_get('openssl.cafile');
        if ($cafile !== '' && is_file($cafile)) {
            $ssl['cafile'] = $cafile;
        }
        $context = stream_context_create(['ssl' => $ssl]);
        $address = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($address, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new RuntimeException("connexion à $address impossible ($errstr)");
        }
        stream_set_timeout($socket, self::TIMEOUT);

        try {
            self::attendre($socket, [220]);
            $ehlo = 'EHLO ' . (gethostname() ?: 'localhost');
            self::commande($socket, $ehlo, [250]);
            if ($secure === 'tls') {
                self::commande($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('STARTTLS refusé');
                }
                self::commande($socket, $ehlo, [250]);
            }
            self::commande($socket, 'AUTH LOGIN', [334]);
            self::commande($socket, base64_encode((string) $c['username']), [334]);
            self::commande($socket, base64_encode((string) $c['password']), [235], true);
            self::commande($socket, 'MAIL FROM:<' . $from . '>', [250]);
            self::commande($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            self::commande($socket, 'DATA', [354]);
            // Lignes commençant par « . » doublées (règle SMTP) ; le corps est en base64, donc par sécurité
            $data = preg_replace('/^\./m', '..', $message);
            self::commande($socket, rtrim((string) $data, "\r\n") . "\r\n.", [250]);
            self::commande($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    /**
     * @param resource $socket
     * @param list<int> $codes
     */
    private static function commande($socket, string $line, array $codes, bool $secret = false): void
    {
        if (fwrite($socket, $line . "\r\n") === false) {
            throw new RuntimeException('écriture SMTP impossible');
        }
        self::attendre($socket, $codes, $secret ? '(identifiants)' : strtok($line, ' '));
    }

    /**
     * @param resource $socket
     * @param list<int> $codes
     */
    private static function attendre($socket, array $codes, string $etape = 'connexion'): void
    {
        $reponse = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $reponse .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;   // dernière ligne d'une réponse SMTP : « 250 ok » (et non « 250-… »)
            }
        }
        $code = (int) substr($reponse, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new RuntimeException("réponse SMTP inattendue à l'étape $etape : " . trim(substr($reponse, 0, 200)));
        }
    }
}
