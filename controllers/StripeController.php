<?php
/**
 * controllers/StripeController.php — appels à l'API Stripe (Module 2, Hiba), sans bibliothèque externe.
 *
 * API utilisée : Stripe Checkout (https://api.stripe.com/v1/checkout/sessions), en mode TEST.
 *   - creerSession() : crée la page de paiement hébergée par Stripe et renvoie son adresse ;
 *   - lireSession()  : relit la session côté serveur pour savoir si elle est VRAIMENT payée.
 * La clé secrète est lue dans config/stripe.local.php (ignoré par Git) et n'est jamais envoyée au navigateur.
 * Toute la logique métier (contrôles, base de données) est dans PaiementController.
 */

declare(strict_types=1);

class StripeController
{
    private const API = 'https://api.stripe.com/v1/checkout/sessions';

    /** Devises acceptées : TND (3 décimales, Stripe exige un multiple de 10 millimes) ou EUR (2 décimales). */
    public const DEVISES = ['tnd', 'eur'];

    /** @return array{secret_key: string, devise: string, taux_eur: float} */
    public static function config(): array
    {
        $file = __DIR__ . '/../config/stripe.local.php';
        $conf = is_file($file) ? require $file : [];
        $conf = is_array($conf) ? $conf : [];
        $cle = is_string($conf['secret_key'] ?? null) ? trim($conf['secret_key']) : '';
        $devise = is_string($conf['devise'] ?? null) ? strtolower(trim($conf['devise'])) : 'tnd';
        $taux = is_numeric($conf['taux_eur'] ?? null) ? (float) $conf['taux_eur'] : 0.0;
        return [
            // Seule une clé de TEST est acceptée : aucun vrai paiement ne peut partir de ce projet
            'secret_key' => preg_match('/^sk_test_[A-Za-z0-9]{10,}$/', $cle) === 1 ? $cle : '',
            'devise'     => in_array($devise, self::DEVISES, true) ? $devise : 'tnd',
            'taux_eur'   => $taux > 0 && $taux < 10 ? $taux : 0.0,
        ];
    }

    /** Le paiement en ligne est-il utilisable (clé de test présente, taux connu si EUR) ? */
    public static function estConfigure(): bool
    {
        $c = self::config();
        return $c['secret_key'] !== '' && ($c['devise'] === 'tnd' || $c['taux_eur'] > 0);
    }

    /**
     * Montant envoyé à Stripe, dans la plus petite unité de la devise.
     * TND : millimes arrondis à la dizaine (règle Stripe des devises à 3 décimales) ; EUR : centimes.
     * @return array{montant: int, devise: string}
     */
    public static function montantStripe(float $montantTnd): array
    {
        $c = self::config();
        if ($c['devise'] === 'eur') {
            return ['montant' => (int) round($montantTnd * $c['taux_eur'] * 100), 'devise' => 'eur'];
        }
        return ['montant' => (int) (round($montantTnd * 100) * 10), 'devise' => 'tnd'];
    }

    /** Montant lisible (ex. « 6 743,000 TND » ou « 1 955,47 EUR »). */
    public static function formatMontant(int $montant, string $devise): string
    {
        return $devise === 'eur'
            ? number_format($montant / 100, 2, ',', ' ') . ' EUR'
            : number_format($montant / 1000, 3, ',', ' ') . ' TND';
    }

    /**
     * Crée une session Stripe Checkout.
     * @param array<string, mixed> $champs paramètres Stripe (line_items, success_url…)
     * @return array{id: string, url: string}|null null si Stripe refuse ou ne répond pas
     */
    public static function creerSession(array $champs, string $cleIdempotence): ?array
    {
        $rep = HttpClient::postForm(self::API, self::entetes(['Idempotency-Key: ' . $cleIdempotence]), $champs);
        $data = self::decoder($rep, 'création');
        if ($data === null) {
            return null;
        }
        $id = $data['id'] ?? null;
        $url = $data['url'] ?? null;
        // On ne redirige que vers la page de paiement de Stripe, jamais vers une autre adresse
        if (!is_string($id) || !self::idValide($id) || !is_string($url) || !str_starts_with($url, 'https://checkout.stripe.com/')) {
            error_log('Stripe : réponse de création inattendue');
            return null;
        }
        return ['id' => $id, 'url' => $url];
    }

    /**
     * Relit une session côté serveur (preuve du paiement : on ne croit jamais l'adresse de retour seule).
     * @return array<string, mixed>|null
     */
    public static function lireSession(string $id): ?array
    {
        if (!self::idValide($id)) {
            return null;
        }
        $rep = HttpClient::get(self::API . '/' . rawurlencode($id), self::entetes());
        return self::decoder($rep, 'lecture');
    }

    /** Identifiant de session Stripe Checkout de TEST : cs_test_… */
    public static function idValide(string $id): bool
    {
        return preg_match('/^cs_test_[A-Za-z0-9]{10,250}$/', $id) === 1;
    }

    /** @return list<string> */
    private static function entetes(array $autres = []): array
    {
        return array_merge(['Authorization: Bearer ' . self::config()['secret_key'], 'Stripe-Version: 2024-06-20'], $autres);
    }

    /**
     * @param array{status: int, body: ?string, timeout: bool, error: string} $rep
     * @return array<string, mixed>|null
     */
    private static function decoder(array $rep, string $etape): ?array
    {
        $data = $rep['body'] !== null ? json_decode($rep['body'], true) : null;
        if ($rep['status'] !== 200 || !is_array($data)) {
            // Journal PHP uniquement (jamais la clé) ; le citoyen voit un message simple
            $msg = is_array($data) && is_string($data['error']['message'] ?? null) ? $data['error']['message'] : $rep['error'];
            $msg = (string) preg_replace('/\b[sr]k_(test|live)_[A-Za-z0-9*]+/', '[clé masquée]', (string) $msg);
            error_log('Stripe (' . $etape . ') : HTTP ' . $rep['status'] . ' — ' . mb_substr($msg, 0, 300));
            return null;
        }
        return $data;
    }
}
