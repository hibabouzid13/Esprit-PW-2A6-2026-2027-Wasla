<?php
/**
 * Vue « Nouveau mot de passe » — Front Office (étape 2 : lien reçu par e-mail).
 * Variables reçues : $errors (champ => message), $lienValide (bool), $jeton (string, vide si invalide).
 * Mêmes règles de mot de passe qu'à l'inscription (validation.js puis PHP).
 */
ob_start();
$brandTitle = 'Un nouveau départ, <span>en sécurité.</span>';
$brandText  = 'Choisissez un mot de passe que vous n\'utilisez sur aucun autre site.';
?>
  <main id="main" class="login-page">
    <div class="container">
      <div class="login-shell">
<?php require __DIR__ . '/../../partials/auth-brand.php'; ?>

        <section class="login-form-panel" aria-labelledby="reset-title">
          <div class="login-form-wrap">
            <p class="eyebrow">Espace WASLA</p>
            <h1 id="reset-title">Nouveau mot de passe</h1>

<?php if (!$lienValide): ?>
            <div class="form-alert form-alert--error" role="alert"><?= e($errors['form'] ?? 'Ce lien n\'est plus valable : il a expiré ou a déjà été utilisé.') ?></div>
            <p>Les liens de réinitialisation sont valables 30 minutes et ne servent qu'une seule fois.</p>
            <a class="btn btn--primary btn--block btn--lg" href="<?= url('mot-de-passe-oublie') ?>">Demander un nouveau lien</a>
<?php else: ?>
            <p>Choisissez votre nouveau mot de passe.</p>
<?php if (!empty($errors['form'])): ?>
            <div class="form-alert form-alert--error" role="alert"><?= e($errors['form']) ?></div>
<?php endif; ?>
            <form class="login-form" method="post" action="<?= url('reinitialiser-mot-de-passe') ?>" data-validate>
              <?= csrfField() ?>
              <input type="hidden" name="jeton" value="<?= e($jeton) ?>">
              <div class="field">
                <label for="reset-password">Nouveau mot de passe</label>
                <div class="password-wrap">
                  <input class="input<?= invalidClass($errors, 'password') ?>" id="reset-password" name="password" type="password"
                         autocomplete="new-password" data-rules="required|password">
                  <button class="icon-btn" type="button" data-toggle-password aria-label="Afficher le mot de passe">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
                  </button>
                </div>
                <p class="field__hint">8 caractères min., une lettre et un chiffre.</p>
                <?= fieldError($errors, 'password') ?>
              </div>
              <div class="field">
                <label for="reset-password-confirm">Confirmation</label>
                <input class="input<?= invalidClass($errors, 'password_confirm') ?>" id="reset-password-confirm" name="password_confirm" type="password"
                       autocomplete="new-password" data-rules="required|match:password" data-message-match="Les mots de passe ne correspondent pas.">
                <?= fieldError($errors, 'password_confirm') ?>
              </div>

              <button class="btn btn--primary btn--block btn--lg" type="submit" data-loading="Enregistrement…">Enregistrer le mot de passe</button>
            </form>
<?php endif; ?>

            <p class="login-alt"><a href="<?= url('connexion') ?>">Retour à la connexion</a></p>
          </div>
        </section>
      </div>
    </div>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Nouveau mot de passe — WASLA';
$description = 'Choisissez un nouveau mot de passe pour votre compte WASLA.';
$currentPage = 'connexion';
require __DIR__ . '/../../layout.php';
