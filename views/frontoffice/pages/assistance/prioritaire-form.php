<?php
/**
 * Vue : modifier une déclaration « Priorité santé » — Front Office — Module 4 (Bechir).
 *
 * Affichée par la route 'sante-modifier' (routes/module4.php), qui a déjà vérifié :
 *   - que l'utilisateur est connecté avec un rôle autorisé (requireRole) ;
 *   - que la déclaration lui appartient (isOwner) ;
 *   - qu'elle est encore modifiable (statut en_attente ou verifiee).
 *
 * Variables reçues : $personne (PersonnePrioritaireModel), $errors, $old, $gouvernorats.
 * Les champs sont dans _champs-prioritaire.php (les mêmes que pour une nouvelle déclaration).
 */
$rules = PersonnePrioritaireController::rules(false);   // false : pas de case de consentement (déjà donné)
ob_start();
?>
  <main id="main">
    <section class="page-hero">
      <div class="container">
        <nav class="breadcrumbs" aria-label="Fil d'Ariane">
          <a href="<?= url('accueil') ?>">Accueil</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <a href="<?= url('sante') ?>">Priorité santé</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <span aria-current="page">Modifier</span>
        </nav>
        <div class="page-hero__row">
          <div>
            <p class="eyebrow">Priorité santé · <?= e(PersonnePrioritaireModel::STATUTS[$personne->getStatut()] ?? '') ?></p>
            <h1>Modifier la déclaration</h1>
            <p data-no-i18n><?= e($personne->getPrenom() . ' ' . $personne->getNom()) ?></p>
          </div>
        </div>
      </div>
    </section>

    <section class="page-section page-section--soft">
      <div class="container" style="max-width:860px;">
<?php if ($personne->getStatut() === 'verifiee'): ?>
        <p class="svc-notice svc-notice--warning"><span data-icon="info"></span><span>Cette déclaration est déjà vérifiée. Si vous la modifiez, elle repassera <strong>en attente</strong> jusqu'à ce que l'administrateur vérifie les changements.</span></p>
<?php endif; ?>
        <!-- L'id est dans l'URL de l'action ; la route le relit et revérifie que la déclaration vous appartient -->
        <form class="card card__body" method="post" action="<?= url('sante-modifier', ['id' => $personne->getIdPersonne()]) ?>" data-validate data-pour-qui-form>
          <?= csrfField() ?>
<?php if (isset($errors['form'])): ?>
          <p class="flash flash--error"><?= e($errors['form']) ?></p>
<?php endif; ?>
<?php require __DIR__ . '/_champs-prioritaire.php'; ?>
          <div class="svc-actions" style="justify-content:flex-end;">
            <a class="btn btn--outline btn--sm" href="<?= url('sante', [], 'mes-declarations') ?>">Annuler</a>
            <button class="btn btn--primary btn--sm" type="submit" data-loading="Enregistrement…"><span data-icon="check"></span>Enregistrer</button>
          </div>
        </form>
      </div>
    </section>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Modifier une déclaration — WASLA';
$currentPage = 'sante';
$pageCss     = ['pages', 'services', 'assistance'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/services/core.js', 'js/services/assistance.js'];
require __DIR__ . '/../../layout.php';
