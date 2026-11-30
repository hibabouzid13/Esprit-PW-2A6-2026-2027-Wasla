<?php
/**
 * Vue : « Changer mon mot de passe » — Front Office (bénévole, propriétaire solaire) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : VUE. La route 'mot-de-passe-solidaire' a vérifié que l'utilisateur est connecté
 * avec le rôle bénévole ou propriétaire ; CompteSolidaireController::changePassword() fait la vérification
 * de l'ancien mot de passe (password_verify) et le hachage du nouveau (password_hash).
 *
 * Variables reçues : $user (UserModel connecté), $errors.
 * Les champs mot de passe ne sont JAMAIS réaffichés après une erreur (on ne renvoie pas un mot de passe dans la page).
 * type="password" masque la saisie : ce n'est pas une validation HTML5.
 */
$rules = CompteSolidaireController::passwordRules();
ob_start();
?>
  <main id="main">
    <section class="page-hero">
      <div class="container">
        <nav class="breadcrumbs" aria-label="Fil d'Ariane">
          <a href="<?= url('accueil') ?>">Accueil</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <a href="<?= url('mon-compte') ?>">Mon espace</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <span aria-current="page">Mot de passe</span>
        </nav>
        <div class="page-hero__row">
          <div>
            <p class="eyebrow"><?= e(roleLabel($user->getRole())) ?></p>
            <h1>Changer mon mot de passe</h1>
            <p data-no-i18n><?= e($user->getEmail()) ?></p>
          </div>
        </div>
      </div>
    </section>

    <section class="page-section page-section--soft">
      <div class="container" style="max-width:640px;">
        <form class="card card__body form-grid" method="post" action="<?= url('mot-de-passe-solidaire') ?>" data-validate>
          <?= csrfField() ?>
<?php if (isset($errors['form'])): ?>
          <p class="flash flash--error"><?= e($errors['form']) ?></p>
<?php endif; ?>
          <div class="field">
            <label for="p-current">Mot de passe actuel *</label>
            <input class="input<?= invalidClass($errors, 'current_password') ?>" id="p-current" name="current_password" type="password" autocomplete="current-password" data-rules="<?= e($rules['current_password']) ?>">
            <?= fieldError($errors, 'current_password') ?>
          </div>
          <div class="form-row">
            <div class="field">
              <label for="p-new">Nouveau mot de passe *</label>
              <input class="input<?= invalidClass($errors, 'password') ?>" id="p-new" name="password" type="password" autocomplete="new-password" data-rules="<?= e($rules['password']) ?>">
              <p class="field__hint">8 caractères min., une lettre et un chiffre.</p>
              <?= fieldError($errors, 'password') ?>
            </div>
            <div class="field">
              <label for="p-new2">Confirmation *</label>
              <input class="input<?= invalidClass($errors, 'password_confirm') ?>" id="p-new2" name="password_confirm" type="password" autocomplete="new-password" data-rules="<?= e($rules['password_confirm']) ?>">
              <?= fieldError($errors, 'password_confirm') ?>
            </div>
          </div>
          <div class="svc-actions" style="justify-content:flex-end;">
            <a class="btn btn--outline btn--sm" href="<?= url($user->getRole() === 'proprietaire' ? 'installations' : 'relais') ?>">Retour</a>
            <button class="btn btn--secondary btn--sm" type="submit" data-loading="Enregistrement…"><span data-icon="lock"></span>Changer le mot de passe</button>
          </div>
        </form>
      </div>
    </section>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Changer mon mot de passe — WASLA';
$currentPage = 'mon-compte';
$pageCss     = ['pages', 'services', 'assistance'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/services/core.js'];
require __DIR__ . '/../../layout.php';
