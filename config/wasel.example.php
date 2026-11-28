<?php
/**
 * config/wasel.example.php — modèle de configuration de Wasel (Module 2, chatbot Gemini).
 *
 * 1. Copier ce fichier sous le nom config/wasel.local.php
 * 2. Coller la clé créée sur https://aistudio.google.com/apikey dans 'api_key'
 *
 * config/wasel.local.php est ignoré par Git (.gitignore) : la clé ne part JAMAIS sur GitHub.
 * Sans clé, Wasel répond avec ses règles automatiques (mode hors ligne).
 */

declare(strict_types=1);

return [
    'api_key' => '',                  // clé Google Gemini (secrète)
    // Modèles gratuits essayés dans l'ordre : si Google est surchargé, Wasel passe au suivant
    'models'  => ['gemini-flash-lite-latest', 'gemini-3.1-flash-lite', 'gemini-3.5-flash'],
];
