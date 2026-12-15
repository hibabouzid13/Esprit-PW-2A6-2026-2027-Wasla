<?php
/**
 * controllers/StripeController.php — appels à l'API Stripe (Module 2, Hiba), sans bibliothèque PHP externe.
 *
 * API utilisée : Stripe PaymentIntents (https://api.stripe.com/v1/payment_intents), en mode TEST.
 *   - creerIntent() : crée une « intention de paiement » pour le montant de la facture ;
 *   - lireIntent()  : relit l'intention côté serveur pour savoir si elle est VRAIMENT payée.
 * Le formulaire de carte (Stripe Elements) est affiché DANS une page WASLA (facture-paiement) :
 * les données de la carte partent du navigateur directement chez Stripe, jamais vers notre serveur.
 *
 * Clés lues dans config/stripe.local.php (ignoré par Git) : la clé secrète reste côté serveur,
 * seule la clé publiable (pk_test_…) est donnée au navigateur.
 * Toute la logique métier (contrôles, base de données) est dans PaiementController.
 */

declare(strict_types=1);

class StripeController
{
    private const API = 'https://api.stripe.com/v1/payment_intents';

    /**
     * Devise TRAITÉE par Stripe : EUR par défaut (Stripe n'existe pas en Tunisie et refuse le dinar sur un
     * compte européen) ou TND si le compte l'accepte (3 décimales : multiple de 10 millimes).
     * Sur le site, le citoyen voit TOUJOURS le montant de sa facture en dinars.
     */
    public const DEVISES = ['eur', 'tnd'];
    /** Taux utilisé si la configuration n'en donne pas (1 TND ≈ 0,29 EUR). */
    private const TAUX_EUR_DEFAUT = 0.29;
    /** Montant minimal accepté par Stripe pour un paiement en euros (0,50 €). */
    public const MINIMUM_EUR_CENTIMES = 50;

    /** @return array{secret_key: string, publishable_key: string, devise: string, taux_eur: float} */
    public static function config(): array
    {
        $file = __DIR__ . '/../config/stripe.local.php';
        $conf = is_file($file) ? require $file : [];
        $conf = is_array($conf) ? $conf : [];
        $texte = fn (string $k): string => is_string($conf[$k] ?? null) ? trim($conf[$k]) : '';
        $devise = strtolower($texte('devise'));
        $taux = is_numeric($conf['taux_eur'] ?? null) ? (float) $conf['taux_eur'] : self::TAUX_EUR_DEFAUT;
        return [
            // Seules des clés de TEST sont acceptées : aucun vrai paiement ne peut partir de ce projet
            'secret_key'      => preg_match('/^sk_test_[A-Za-z0-9]{10,}$/', $texte('secret_key')) === 1 ? $texte('secret_key') : '',
            'publishable_key' => preg_match('/^pk_test_[A-Za-z0-9]{10,}$/', $texte('publishable_key')) === 1 ? $texte('publishable_key') : '',
            'devise'          => in_array($devise, self::DEVISES, true) ? $devise : 'eur',
            'taux_eur'        => $taux > 0 && $taux < 10 ? $taux : 0.0,
        ];
    }

    /** Le paiement en ligne est-il utilisable (2 clés de test présentes, taux connu si EUR) ? */
    public static function estConfigure(): bool
    {
        $c = self::config();
        return $c['secret_key'] !== '' && $c['publishable_key'] !== '' && ($c['devise'] === 'tnd' || $c['taux_eur'] > 0);
    }

    /** Clé publiable (pk_test_…), la seule donnée au navigateur. */
    public static function clePublique(): string
    {
        return self::config()['publishable_key'];
    }

    /**
     * Montant envoyé à Stripe, dans la plus petite unité de la devise traitée.
     * EUR : centimes (montant TND × taux) ; TND : millimes arrondis à la dizaine (règle Stripe).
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

    /**
     * Crée une intention de paiement (carte uniquement).
     * @param array<string, mixed> $champs paramètres Stripe (amount, currency, metadata…)
     * @return array{id: string, client_secret: string}|null null si Stripe refuse ou ne répond pas
     */
    public static function creerIntent(array $champs, string $cleIdempotence): ?array
    {
        $rep = HttpClient::postForm(self::API, self::entetes(['Idempotency-Key: ' . $cleIdempotence]), $champs);
        $data = self::decoder($rep, 'création');
        return $data === null ? null : self::intentValide($data);
    }

    /**
     * Relit une intention côté serveur (preuve du paiement : on ne croit jamais l'adresse de retour seule).
     * @return array<string, mixed>|null
     */
    public static function lireIntent(string $id): ?array
    {
        if (!self::idValide($id)) {
            return null;
        }
        $rep = HttpClient::get(self::API . '/' . rawurlencode($id), self::entetes());
        return self::decoder($rep, 'lecture');
    }

    /**
     * Garde seulement id et client_secret d'une intention lue chez Stripe, après vérification de leur forme.
     * @param array<string, mixed> $data
     * @return array{id: string, client_secret: string}|null
     */
    public static function intentValide(array $data): ?array
    {
        $id = $data['id'] ?? null;
        $secret = $data['client_secret'] ?? null;
        if (!is_string($id) || !self::idValide($id) || !is_string($secret) || !str_starts_with($secret, $id . '_secret_')) {
            error_log('Stripe : intention de paiement inattendue');
            return null;
        }
        return ['id' => $id, 'client_secret' => $secret];
    }

    /** Identifiant d'intention de paiement Stripe : pi_… */
    public static function idValide(string $id): bool
    {
        return preg_match('/^pi_[A-Za-z0-9]{10,250}$/', $id) === 1;
    }

    /**
     * CSP de la SEULE page de paiement : autorise le script et le formulaire de carte de Stripe.
     * Toutes les autres pages gardent la CSP stricte définie dans index.php.
     */
    public static function cspPaiement(): string
    {
        return "default-src 'self'; script-src 'self' https://js.stripe.com; style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: https://*.stripe.com; connect-src 'self' https://api.stripe.com; "
            . "frame-src https://js.stripe.com https://hooks.stripe.com; object-src 'none'; frame-ancestors 'none'; "
            . "form-action 'self'; base-uri 'self'";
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
            // Journal PHP uniquement, clé masquée ; le citoyen voit un message simple
            $msg = is_array($data) && is_string($data['error']['message'] ?? null) ? $data['error']['message'] : $rep['error'];
            $msg = (string) preg_replace('/\b[sr]k_(test|live)_[A-Za-z0-9*]+/', '[clé masquée]', (string) $msg);
            error_log('Stripe (' . $etape . ') : HTTP ' . $rep['status'] . ' — ' . mb_substr($msg, 0, 300));
            return null;
        }
        return $data;
    }
}
