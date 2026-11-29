<?php
/**
 * Vue « Mot de passe oublié » — Front Office (étape 1 : saisir son e-mail).
 * Variables reçues : $errors (champ => message), $old (valeurs saisies).
 * Le message de confirmation est un « flash » identique que le compte existe ou non.
 */
ob_start();
$brandTitle = 'Un oubli, <span>ça arrive.</span>';
$brandText  = 'Indiquez l\'adresse e-mail de votre compte : nous vous envoyons un lien pour choisir un nouveau mot de passe.';
?>
  <main id="main" class="login-page">
    <div class="container">
      <div class="login-shell">
<?php require __DIR__ . '/../../partials/auth-brand.php'; ?>

        <section class="login-form-panel" aria-labelledby="forgot-title">
          <div class="login-form-wrap">
            <p class="eyebrow">Espace WASLA</p>
            <h1 id="forgot-title">Mot de passe oublié</h1>
            <p>Saisissez votre adresse e-mail. Le lien reçu est valable 30 minutes.</p>

<?php if (!empty($errors['form'])): ?>
            <div class="form-alert form-alert--error" role="alert"><?= e($errors['form']) ?></div>
<?php endif; ?>

            <form class="login-form" method="post" action="<?= url('mot-de-passe-oublie') ?>" data-validate>
              <?= csrfField() ?>
              <div class="field">
                <label for="forgot-email">Adresse e-mail</label>
                <input class="input<?= invalidClass($errors, 'email') ?>" id="forgot-email" name="email" type="text" inputmode="email"
                       autocomplete="email" placeholder="vous@exemple.tn" value="<?= e($old['email'] ?? '') ?>"
                       data-rules="required|email" data-message-required="Veuillez saisir votre adresse e-mail.">
                <?= fieldError($errors, 'email') ?>
              </div>

              <button class="btn btn--primary btn--block btn--lg" type="submit" data-loading="Envoi…">Recevoir le lien</button>
            </form>

            <p class="login-alt"><a href="<?= url('connexion') ?>">Retour à la connexion</a></p>
          </div>
        </section>
      </div>
    </div>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Mot de passe oublié — WASLA';
$description = 'Réinitialisez le mot de passe de votre compte WASLA.';
$currentPage = 'connexion';
require __DIR__ . '/../../layout.php';
