<?php
/**
 * config/mail.example.php — modèle de configuration des e-mails (controllers/Mailer.php).
 *
 * 1. Copier ce fichier sous le nom config/mail.local.php (ignoré par Git : le mot de passe ne part jamais sur GitHub).
 * 2. Gmail : activer la validation en deux étapes sur le compte Google, puis créer un
 *    « mot de passe d'application » sur https://myaccount.google.com/apppasswords (16 lettres).
 * 3. Remplir username (l'adresse Gmail) et password (le mot de passe d'application, PAS celui du compte).
 *
 * Sans ce fichier, les e-mails ne partent pas : ils sont enregistrés dans storage/mails/ (développement).
 */

declare(strict_types=1);

return [
    'host'       => 'smtp.gmail.com',
    'port'       => 465,              // 465 = SSL ; 587 = STARTTLS (mettre 'secure' => 'tls')
    'secure'     => 'ssl',
    'username'   => '',               // ex. wasla.projet@gmail.com
    'password'   => '',               // mot de passe d'application Gmail (16 lettres, sans espaces)
    'from_email' => '',               // vide = username
    'from_name'  => 'WASLA',
    'base_url'   => '',               // vide = http://localhost/… automatiquement ; sur un vrai serveur : https://mon-site.tn/
];
