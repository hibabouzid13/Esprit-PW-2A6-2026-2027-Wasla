<?php
/**
 * Vue « Connecter un nouvel appareil » — Front Office, appareil DÉJÀ connecté (tous les rôles).
 *
 * assets/js/qr-scan.js lit le QR Code avec la caméra (jsQR, bibliothèque locale) ou prend le code court,
 * l'envoie à qr-scan, affiche les informations du nouvel appareil puis envoie la décision explicite
 * (qr-confirmer / qr-refuser). Un simple scan ne connecte jamais personne.
 *
 * Variable reçue : $user (UserModel connecté).
 */
ob_start();
?>
  <main id="main">
    <section class="page-hero">
      <div class="container">
        <nav class="breadcrumbs" aria-label="Fil d'Ariane">
          <a href="<?= url('accueil') ?>">Accueil</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <a href="<?= url('mon-compte', [], 'appareils') ?>">Mon espace</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <span aria-current="page">Connecter un appareil</span>
        </nav>
        <div class="page-hero__row">
          <div>
            <p class="eyebrow">Appareils connectés</p>
            <h1>Connecter un nouvel appareil</h1>
            <p>Sur le nouvel appareil, ouvrez la page de connexion et choisissez « Se connecter avec QR Code », puis scannez le QR Code affiché.</p>
          </div>
        </div>
      </div>
    </section>

    <section class="page-section">
      <div class="container qr-scan" data-qr-scan
           data-scan-url="<?= e(url('qr-scan')) ?>"
           data-confirm-url="<?= e(url('qr-confirmer')) ?>"
           data-refuse-url="<?= e(url('qr-refuser')) ?>"
           data-csrf="<?= e(AuthController::getCsrfToken()) ?>">

        <!-- Étape 1 : lecture du QR Code -->
        <div class="card card__body qr-scan__step" data-step="scan">
          <h2 class="card__title">1. Scanner le QR Code</h2>
          <div class="qr-scan__camera" data-camera hidden>
            <video data-video playsinline muted aria-label="Image de la caméra"></video>
            <span class="qr-scan__target" aria-hidden="true"></span>
          </div>
          <p class="qr-state qr-state--waiting" data-scan-status role="status" aria-live="polite">Activez la caméra puis visez le QR Code affiché sur le nouvel appareil.</p>
          <div class="qr-actions">
            <button class="btn btn--primary" type="button" data-camera-start><span data-icon="eye"></span> Activer la caméra</button>
            <button class="btn btn--outline" type="button" data-camera-stop hidden>Arrêter la caméra</button>
          </div>

          <form class="qr-scan__manual form-grid" data-code-form novalidate>
            <div class="field">
              <label for="qr-code-input">Ou saisissez le code affiché sous le QR Code</label>
              <input class="input qr-scan__code-input" id="qr-code-input" name="code" type="text" autocomplete="off"
                     autocapitalize="characters" spellcheck="false" placeholder="ABCD-EFGH" data-no-i18n>
              <p class="field__error" data-code-error></p>
            </div>
            <div>
              <button class="btn btn--outline" type="submit">Valider le code</button>
            </div>
          </form>
        </div>

        <!-- Étape 2 : confirmation explicite -->
        <div class="card card__body qr-scan__step" data-step="confirm" hidden>
          <h2 class="card__title">2. Autoriser cet appareil ?</h2>
          <dl class="account-details qr-scan__device">
            <div><dt>Appareil</dt><dd data-device="type">—</dd></div>
            <div><dt>Navigateur</dt><dd data-device="navigateur" data-no-i18n>—</dd></div>
            <div><dt>Système</dt><dd data-device="systeme" data-no-i18n>—</dd></div>
            <div><dt>Adresse IP</dt><dd data-device="ip" data-no-i18n>—</dd></div>
            <div><dt>Demande créée à</dt><dd data-device="heure" data-no-i18n>—</dd></div>
          </dl>
          <div class="form-alert form-alert--warning" role="note">
            <strong>Ne confirmez que si cet appareil est le vôtre et se trouve devant vous.</strong>
            Il aura accès à votre compte WASLA (<span data-no-i18n><?= e($user->getEmail()) ?></span>) comme si vous aviez saisi votre mot de passe.
          </div>
          <p class="qr-login__timer" data-confirm-timer></p>
          <div class="qr-actions">
            <button class="btn btn--primary" type="button" data-decide="confirm"><span data-icon="check"></span> Confirmer la connexion</button>
            <button class="btn btn--outline" type="button" data-decide="refuse"><span data-icon="x"></span> Refuser</button>
          </div>
        </div>

        <!-- Étape 3 : résultat -->
        <div class="card card__body qr-scan__step" data-step="result" hidden>
          <h2 class="card__title" data-result-title>Terminé</h2>
          <p class="qr-state" data-result-text role="status" aria-live="polite"></p>
          <div class="qr-actions">
            <a class="btn btn--primary" href="<?= url('mon-compte', [], 'appareils') ?>">Voir mes appareils connectés</a>
            <button class="btn btn--outline" type="button" data-restart>Scanner un autre QR Code</button>
          </div>
        </div>
      </div>
    </section>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Connecter un nouvel appareil — WASLA';
$description = 'Autorisez un nouvel appareil à se connecter à votre compte WASLA en scannant son QR Code.';
$currentPage = 'mon-compte';
$pageCss     = ['pages', 'qr'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/pages.js', 'vendor/qr/jsQR.js', 'js/qr-scan.js'];
require __DIR__ . '/../../layout.php';
