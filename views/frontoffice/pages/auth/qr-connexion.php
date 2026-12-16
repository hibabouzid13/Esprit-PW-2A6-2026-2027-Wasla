<?php
/**
 * Vue « Se connecter avec QR Code » — Front Office, NOUVEL appareil (visiteur non connecté).
 *
 * Le QR Code est créé et suivi par assets/js/qr-login.js (fetch vers qr-init et qr-statut) :
 * il ne contient qu'un jeton aléatoire temporaire, jamais de mot de passe ni d'identifiant de session.
 * La connexion n'a lieu qu'après une confirmation explicite sur un appareil déjà connecté.
 */
ob_start();
$brandTitle = 'Sans mot de passe, <span>en toute sécurité.</span>';
$brandText  = 'Scannez ce QR Code avec un appareil sur lequel vous êtes déjà connecté à WASLA, puis confirmez la connexion.';
?>
  <main id="main" class="login-page">
    <div class="container">
      <div class="login-shell">
<?php require __DIR__ . '/../../partials/auth-brand.php'; ?>

        <section class="login-form-panel" aria-labelledby="qr-title">
          <div class="login-form-wrap">
            <p class="eyebrow">Espace WASLA</p>
            <h1 id="qr-title">Connexion par QR Code</h1>

            <div class="qr-login" data-qr-login
                 data-init-url="<?= e(url('qr-init')) ?>"
                 data-status-url="<?= e(url('qr-statut')) ?>"
                 data-csrf="<?= e(AuthController::getCsrfToken()) ?>"
                 data-ttl="<?= QrLoginController::QR_TTL ?>">
              <div class="qr-login__frame">
                <div class="qr-login__code" data-qr-image role="img" aria-label="QR Code de connexion en cours de génération"></div>
                <div class="qr-login__overlay" data-qr-overlay hidden>
                  <button class="btn btn--primary btn--sm" type="button" data-qr-renew>
                    <span data-icon="refresh"></span> Générer un nouveau QR Code
                  </button>
                </div>
              </div>

              <p class="qr-state qr-state--waiting" data-qr-status role="status" aria-live="polite">Génération du QR Code…</p>
              <p class="qr-login__timer" data-qr-timer aria-hidden="true"></p>

              <p class="qr-login__manual">Caméra indisponible ? Saisissez ce code sur l'appareil connecté :
                <strong class="qr-login__short" data-qr-code data-no-i18n>—</strong></p>
            </div>

            <ol class="qr-steps">
              <li>Sur votre appareil déjà connecté, ouvrez <strong>Mon espace</strong> → <strong>Appareils connectés</strong>.</li>
              <li>Choisissez <strong>Connecter un nouvel appareil</strong> et scannez ce QR Code.</li>
              <li>Vérifiez les informations affichées, puis <strong>confirmez</strong> : cet écran se connecte tout seul.</li>
            </ol>

            <noscript><div class="form-alert form-alert--error">La connexion par QR Code nécessite JavaScript. Utilisez votre e-mail et votre mot de passe.</div></noscript>

            <p class="login-alt"><a href="<?= url('connexion') ?>">Se connecter avec e-mail et mot de passe</a></p>
          </div>
        </section>
      </div>
    </div>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Connexion par QR Code — WASLA';
$description = 'Connectez-vous à WASLA en scannant un QR Code depuis un appareil déjà connecté.';
$currentPage = 'connexion';
$pageCss     = ['pages', 'qr'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/pages.js', 'vendor/qr/qrcode.js', 'js/qr-login.js'];
require __DIR__ . '/../../layout.php';
