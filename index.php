<?php
/**
 * index.php — point d'entrée UNIQUE de WASLA : index.php?action=<clé>
 *
 * Ordre imposé par le workshop « Sessions et Sécurité » (7.5) :
 *   1. configuration sécurisée de la session + session_start()
 *   2. expiration de la session après inactivité
 *   3. en-têtes HTTP de sécurité
 *   4. chargement des classes
 *   5. routage
 *
 * Le routage est réparti en un fichier par module (routes/common.php, routes/module1.php…) :
 * chaque membre ajoute ses actions dans SON fichier, et personne ne modifie index.php,
 * ce qui évite les conflits Git lors des fusions.
 */

declare(strict_types=1);

date_default_timezone_set('Africa/Tunis');

/** Durée maximale d'inactivité d'une session (secondes) : 30 minutes. */
const SESSION_LIFETIME = 1800;

/**
 * Mode développement : true affiche le détail des erreurs PHP à l'écran.
 * Toujours false sur un site public : un message d'erreur révèle chemins, requêtes SQL, versions.
 * Les erreurs restent écrites dans le journal PHP (C:\xampp\php\logs\php_error_log).
 */
const WASLA_DEBUG = false;

/** Le site est-il servi en HTTPS ? (cookie « Secure » et HSTS seulement dans ce cas) */
$estHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;

// ---------------------------------------------------------------------
// 0. Erreurs : jamais affichées aux visiteurs, toujours journalisées
// ---------------------------------------------------------------------
ini_set('display_errors', WASLA_DEBUG ? '1' : '0');
ini_set('display_startup_errors', WASLA_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
if (!WASLA_DEBUG) {
    // Exception non rattrapée (base arrêtée, bug…) : page 500 neutre, détail dans le journal seulement.
    // Page volontairement autonome (pas de layout) : elle ne doit pas dépendre de la base qui a peut-être échoué.
    set_exception_handler(function (Throwable $e): void {
        error_log('WASLA — exception non rattrapée : ' . $e);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
           . '<title>Erreur — WASLA</title></head><body style="font-family:system-ui,sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem">'
           . '<h1>Une erreur est survenue</h1><p>Le service est momentanément indisponible. Veuillez réessayer dans quelques instants.</p>'
           . '<p><a href="index.php">Retour à l\'accueil</a></p></body></html>';
    });
}

// ---------------------------------------------------------------------
// 1. Session sécurisée (les ini_set doivent précéder session_start)
// ---------------------------------------------------------------------
ini_set('session.use_strict_mode', '1');   // refuse les identifiants de session inventés
ini_set('session.use_only_cookies', '1');  // jamais d'identifiant de session dans l'URL
ini_set('session.cookie_httponly', '1');   // cookie invisible pour JavaScript (vol via XSS)
ini_set('session.cookie_samesite', 'Lax'); // limite le CSRF
ini_set('session.cookie_secure', $estHttps ? '1' : '0');  // cookie envoyé seulement en HTTPS quand le site l'utilise
session_start();

// ---------------------------------------------------------------------
// 2. Expiration après 30 minutes d'inactivité
// ---------------------------------------------------------------------
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_LIFETIME)) {
    $wasLoggedIn = !empty($_SESSION['user_id']);
    $_SESSION = [];
    session_destroy();
    session_start();
    if ($wasLoggedIn) {
        $_SESSION['flash'][] = ['type' => 'info', 'message' => 'Votre session a expiré après 30 minutes d\'inactivité. Veuillez vous reconnecter.'];
    }
}
$_SESSION['last_activity'] = time();

// ---------------------------------------------------------------------
// 3. En-têtes HTTP de sécurité
// ---------------------------------------------------------------------
header('X-Frame-Options: DENY');                                // anti clickjacking
header('X-Content-Type-Options: nosniff');                      // pas de « devinette » du type MIME
header('Referrer-Policy: strict-origin-when-cross-origin');
// CSP : scripts uniquement depuis nos fichiers .js (aucun <script> en ligne, aucun onclick="…"),
// aucun plugin (<object>, <embed>), connexions fetch() vers notre serveur seulement.
// form-action : nos formulaires, plus la page de paiement Stripe (« Payer en ligne » redirige vers elle, Module 2)
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self' https://checkout.stripe.com; base-uri 'self'");
// Fonctions du navigateur : caméra (reconnaissance faciale) et géolocalisation (carte des refuges) pour notre site seulement
header('Permissions-Policy: camera=(self), microphone=(), geolocation=(self), payment=(), usb=()');
header('Cross-Origin-Opener-Policy: same-origin');            // une autre fenêtre ne peut pas manipuler la nôtre
header('X-Permitted-Cross-Domain-Policies: none');
header_remove('X-Powered-By');                                // ne pas annoncer la version de PHP
if ($estHttps) {
    header('Strict-Transport-Security: max-age=31536000');    // HSTS : toujours HTTPS ensuite
}

// ---------------------------------------------------------------------
// 4. Chargement des classes
// ---------------------------------------------------------------------
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/helpers.php';

// Chargement automatique : new FactureController() charge controllers/FactureController.php,
// FactureModel charge models/FactureModel.php. Aucun require à ajouter ici par les modules.
spl_autoload_register(function (string $class): void {
    foreach (['controllers', 'models'] as $dir) {
        $file = __DIR__ . '/' . $dir . '/' . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

// ---------------------------------------------------------------------
// 5. Routage
// ---------------------------------------------------------------------
// Chaque fichier routes/*.php retourne un tableau 'action' => function () { … }
$routes = [];
foreach (glob(__DIR__ . '/routes/*.php') ?: [] as $routeFile) {
    foreach (require $routeFile as $key => $handler) {
        if (isset($routes[$key])) {
            // Deux modules ont choisi la même clé : on le signale au lieu d'écraser en silence
            http_response_code(500);
            die('Erreur de routage : l\'action « ' . htmlspecialchars((string) $key) . ' » est déclarée deux fois (' . basename($routeFile) . ').');
        }
        $routes[$key] = $handler;
    }
}
$GLOBALS['WASLA_ROUTES'] = $routes;

$action = $_GET['action'] ?? 'accueil';
if (!is_string($action) || !isset($routes[$action])) {
    http_response_code(404);
    $errorCode = 404;
    $errorTitle = 'Page introuvable';
    $errorMessage = "La page demandée n'existe pas ou n'est pas encore disponible.";
    require __DIR__ . '/views/frontoffice/pages/erreurs/erreur.php';
    exit;
}

// Protection CSRF centralisée : AUCUN formulaire POST n'est traité sans jeton valide.
// (Chaque formulaire doit contenir le champ caché produit par csrfField().)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !AuthController::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    AuthController::flash('error', 'Jeton de sécurité invalide ou expiré. Veuillez réessayer.');
    header('Location: ' . url($action));
    exit;
}

$routes[$action]();
