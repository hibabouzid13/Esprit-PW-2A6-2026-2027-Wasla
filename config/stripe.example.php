<?php
/**
 * config/stripe.example.php — modèle de configuration du paiement en ligne (Module 2, Stripe).
 *
 * 1. Copier ce fichier sous le nom config/stripe.local.php
 * 2. Tableau de bord Stripe → mode TEST → Développeurs → Clés API :
 *    - « Clé secrète » sk_test_… (icône copier) → 'secret_key'   (reste sur le serveur)
 *    - « Clé publiable » pk_test_… (icône copier) → 'publishable_key' (donnée au navigateur pour le formulaire de carte)
 *
 * config/stripe.local.php est ignoré par Git (.gitignore) : la clé ne part JAMAIS sur GitHub.
 * Seules les clés de TEST (sk_test_…) sont acceptées : aucun vrai paiement n'est possible.
 * Sans ces 2 clés, le bouton « Payer en ligne » est masqué et le reste du site fonctionne normalement.
 * Carte de test Stripe : 4242 4242 4242 4242, date future quelconque, CVC quelconque.
 */

declare(strict_types=1);

return [
    'secret_key'      => '',      // sk_test_… (secrète)
    'publishable_key' => '',      // pk_test_… (publique)
    // Devise TRAITÉE par Stripe. Sur WASLA, le citoyen voit toujours le montant en dinars.
    // Stripe ne propose pas la Tunisie et refuse le dinar sur un compte européen (« Invalid currency: tnd ») :
    // Stripe encaisse donc en euros ('eur'), au taux ci-dessous (1 TND = 'taux_eur' EUR).
    // 'tnd' seulement si votre compte Stripe accepte le dinar.
    'devise'     => 'eur',
    'taux_eur'   => 0.29,
];
