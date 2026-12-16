<?php
/**
 * Vue : modifier une installation solaire — Front Office (propriétaire) — Module 4 (Bechir).
 *
 * Affichée par la route 'installation-modifier', qui a déjà vérifié le rôle et que l'installation
 * appartient à l'utilisateur connecté (isOwner). Variables : $installation, $errors, $old, $gouvernorats.
 */
$rules = InstallationSolaireController::rules();
ob_start();
?>
  <main id="main">
    <section class="page-hero">
      <div class="container">
        <nav class="breadcrumbs" aria-label="Fil d'Ariane">
          <a href="<?= url('accueil') ?>">Accueil</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <a href="<?= url('installations') ?>">Mes installations</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <span aria-current="page">Modifier</span>
        </nav>
        <div class="page-hero__row">
          <div>
            <p class="eyebrow">Propriétaire solaire</p>
            <h1>Modifier l'installation</h1>
            <p data-no-i18n><?= e($installation->getAdresse()) ?></p>
          </div>
        </div>
      </div>
    </section>

    <section class="page-section page-section--soft">
      <div class="container" style="max-width:760px;">
        <form class="card card__body form-grid" method="post" action="<?= url('installation-modifier', ['id' => $installation->getIdInstallation()]) ?>" data-validate>
          <?= csrfField() ?>
<?php if (isset($errors['form'])): ?>
          <p class="flash flash--error"><?= e($errors['form']) ?></p>
<?php endif; ?>
<?php require __DIR__ . '/_champs-installation.php'; ?>
          <div class="svc-actions" style="justify-content:flex-end;">
            <a class="btn btn--outline btn--sm" href="<?= url('installations') ?>">Annuler</a>
            <button class="btn btn--primary btn--sm" type="submit" data-loading="Enregistrement…"><span data-icon="check"></span>Enregistrer</button>
          </div>
        </form>
      </div>
    </section>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Modifier une installation — WASLA';
$currentPage = 'relais';
$pageCss     = ['pages', 'services', 'assistance'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/services/core.js', 'js/services/assistance.js'];
require __DIR__ . '/../../layout.php';
