<?php
/**
 * config/stripe.example.php — modèle de configuration du paiement en ligne (Module 2, Stripe).
 *
 * 1. Copier ce fichier sous le nom config/stripe.local.php
 * 2. Tableau de bord Stripe → mode TEST → Développeurs → Clés API → copier la « clé secrète » sk_test_…
 *    et la coller dans 'secret_key'.
 *
 * config/stripe.local.php est ignoré par Git (.gitignore) : la clé ne part JAMAIS sur GitHub.
 * Seules les clés de TEST (sk_test_…) sont acceptées : aucun vrai paiement n'est possible.
 * Sans clé, le bouton « Payer en ligne » est masqué et le reste du site fonctionne normalement.
 * Carte de test Stripe : 4242 4242 4242 4242, date future quelconque, CVC quelconque.
 */

declare(strict_types=1);

return [
    'secret_key' => '',      // sk_test_… (secrète)
    // Devise du paiement : 'tnd' (dinar, 3 décimales) ; si votre compte Stripe la refuse, mettre 'eur'
    // et indiquer le taux de conversion (1 TND = 'taux_eur' EUR).
    'devise'     => 'tnd',
    'taux_eur'   => 0.29,
];
