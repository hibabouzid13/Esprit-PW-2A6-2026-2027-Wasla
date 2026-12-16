<?php
/**
 * Vue « Connexion » — Front Office.
 * Variables reçues : $errors (champ => message), $old (valeurs saisies).
 * Aucune validation HTML5 : les contrôles sont faits par validation.js puis par PHP.
 */
ob_start();
$brandTitle = 'Votre réseau, <span>en confiance.</span>';
$brandText  = 'Connectez-vous pour suivre vos factures, recevoir des alertes personnalisées et accéder aux services prioritaires.';
?>
  <main id="main" class="login-page">
    <div class="container">
      <div class="login-shell">
<?php require __DIR__ . '/../../partials/auth-brand.php'; ?>

        <section class="login-form-panel" aria-labelledby="login-title">
          <div class="login-form-wrap">
            <p class="eyebrow">Espace WASLA</p>
            <h1 id="login-title">Connexion</h1>
            <p>Accédez à votre espace personnel et à vos alertes.</p>

<?php if (!empty($errors['form'])): ?>
            <div class="form-alert form-alert--error" role="alert"><?= e($errors['form']) ?></div>
<?php endif; ?>

            <form class="login-form" method="post" action="<?= url('connexion') ?>" data-validate>
              <?= csrfField() ?>
              <div class="field">
                <label for="login-email">Adresse e-mail</label>
                <input class="input<?= invalidClass($errors, 'email') ?>" id="login-email" name="email" type="text" inputmode="email"
                       autocomplete="email" placeholder="vous@exemple.tn" value="<?= e($old['email'] ?? '') ?>"
                       data-rules="required|email" data-message-required="Veuillez saisir votre adresse e-mail.">
                <?= fieldError($errors, 'email') ?>
              </div>

              <div class="field">
                <label for="login-password">Mot de passe</label>
                <div class="password-wrap">
                  <input class="input<?= invalidClass($errors, 'password') ?>" id="login-password" name="password" type="password"
                         autocomplete="current-password" placeholder="Votre mot de passe"
                         data-rules="required" data-message-required="Veuillez saisir votre mot de passe.">
                  <button class="icon-btn" type="button" data-toggle-password aria-label="Afficher le mot de passe">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
                  </button>
                </div>
                <?= fieldError($errors, 'password') ?>
                <p class="login-forgot"><a href="<?= url('mot-de-passe-oublie') ?>">Mot de passe oublié ?</a></p>
              </div>

              <button class="btn btn--primary btn--block btn--lg" type="submit" data-loading="Connexion…">Se connecter</button>
            </form>

            <!-- Reconnaissance faciale : assets/js/visage.js (face-api.js) → ?action=connexion-visage -->
            <div data-face="login"
                 data-faceapi="<?= e(asset('vendor/face-api/face-api.js')) ?>"
                 data-models="views/frontoffice/assets/vendor/face-api/model"
                 data-action="<?= e(url('connexion-visage')) ?>">
              <p class="face-or">ou</p>
              <button class="btn btn--outline btn--block" type="button" data-face-start><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg> Se connecter avec mon visage</button>
              <div class="face-panel" data-face-panel hidden>
                <div class="face-video" data-face-frame><video data-face-video autoplay muted playsinline></video></div>
                <div class="face-progress" aria-hidden="true"><span data-face-progress></span></div>
                <p class="face-status" data-face-status role="status" aria-live="polite"></p>
                <div class="face-actions">
                  <button class="btn btn--ghost btn--sm" type="button" data-face-cancel>Annuler</button>
                </div>
                <p class="face-note">Saisissez votre adresse e-mail ci-dessus, puis regardez la caméra. À activer d'abord dans « Mon espace ».</p>
              </div>
            </div>

<?php if ($qrDisponible ?? false): ?>
            <!-- Connexion par QR Code depuis un appareil déjà connecté : QrLoginController, assets/js/qr-login.js -->
            <a class="btn btn--outline btn--block login-qr-link" href="<?= url('qr-connexion') ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="5" height="5" x="3" y="3" rx="1"/><rect width="5" height="5" x="16" y="3" rx="1"/><rect width="5" height="5" x="3" y="16" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/></svg> Se connecter avec QR Code</a>
<?php endif; ?>

            <p class="login-alt">Pas encore de compte ? <a href="<?= url('inscription') ?>">Créer un compte</a></p>
          </div>
        </section>
      </div>
    </div>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Connexion — WASLA';
$description = 'Connectez-vous à votre espace WASLA.';
$currentPage = 'connexion';
$pageCss     = ['pages', 'visage', 'qr'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/pages.js', 'js/visage.js'];
require __DIR__ . '/../../layout.php';
