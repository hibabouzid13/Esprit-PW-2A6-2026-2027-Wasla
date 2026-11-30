<?php
/**
 * Vue : « Mes installations solaires » — Front Office (propriétaire) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : VUE. La route 'installations' a vérifié le rôle « proprietaire » et chargé
 * UNIQUEMENT les installations de l'utilisateur connecté (InstallationSolaireController::getMine()).
 *
 * Variables reçues : $ctrl, $user, $installations (InstallationSolaireModel[]), $errors, $old, $gouvernorats.
 */
$rules = InstallationSolaireController::rules();
$nb = InstallationSolaireController::class;   // raccourci pour appeler formatNombre()
ob_start();
?>
  <main id="main">
    <section class="page-hero">
      <div class="container">
        <nav class="breadcrumbs" aria-label="Fil d'Ariane">
          <a href="<?= url('accueil') ?>">Accueil</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <a href="<?= url('relais') ?>">Relais de voisinage</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <span aria-current="page">Mes installations</span>
        </nav>
        <div class="page-hero__row">
          <div>
            <p class="eyebrow">Propriétaire solaire</p>
            <h1>Mes installations solaires</h1>
            <p>Déclarez vos panneaux pour proposer une recharge aux voisins pendant une coupure, depuis vos réponses du Relais.</p>
          </div>
          <div class="page-hero__actions">
            <a class="btn btn--outline" href="<?= url('mot-de-passe-solidaire') ?>"><span data-icon="lock"></span> Mot de passe</a>
            <a class="btn btn--outline" href="<?= url('relais', ['tab' => 'demande']) ?>"><span data-icon="message-circle"></span> Voir les demandes d'aide</a>
            <button class="btn btn--primary" type="button" data-scroll-to="ajouter"><span data-icon="plus"></span> Ajouter une installation</button>
          </div>
        </div>
      </div>
    </section>

    <section class="page-section page-section--soft">
      <div class="container">
        <article class="card" style="margin-bottom:24px;">
          <div class="card__header">
            <div>
              <h2 class="card__title">Mes installations</h2>
              <p class="svc-card-sub">Seules les installations disponibles peuvent être proposées dans une réponse.</p>
            </div>
            <span class="status-badge status-badge--normal"><?= count($installations) ?></span>
          </div>
          <div class="svc-list">
<?php if ($installations === []): ?>
            <p class="asst-muted" style="padding:16px;">Vous n'avez encore déclaré aucune installation.</p>
<?php endif; ?>
<?php foreach ($installations as $inst): ?>
            <div class="svc-item asst-item" id="installation-<?= $inst->getIdInstallation() ?>">
              <span class="svc-item__body">
                <span class="svc-item__top">
                  <span class="svc-item__title" data-no-i18n><?= e($inst->getAdresse()) ?></span>
                  <span class="status-badge status-badge--<?= $inst->isDisponible() ? 'normal' : 'nodata' ?>"><?= $inst->isDisponible() ? 'Disponible' : 'Indisponible' ?></span>
                </span>
                <span class="svc-meta" style="margin-top:4px;">
                  <span data-no-i18n><?= e((string) $inst->getNomZone()) ?></span>
                  <span><span data-icon="zap"></span><?= e($nb::formatNombre($inst->getPuissanceKwc())) ?> kWc</span>
                  <span>Batterie : <?= $inst->getCapaciteBatterieKwh() === null ? 'aucune' : e($nb::formatNombre($inst->getCapaciteBatterieKwh())) . ' kWh' ?></span>
                  <span><?= $inst->getPlacesRecharge() ?> place(s)</span>
                  <span>Proposée dans <?= $inst->getNbReponses() ?> réponse(s)</span>
                </span>
                <span class="svc-actions">
                  <a class="svc-icon-btn" href="<?= url('installation-modifier', ['id' => $inst->getIdInstallation()]) ?>"><span data-icon="pencil"></span>Modifier</a>
                  <!-- Changer la disponibilité : petit formulaire POST (avec jeton CSRF) qui envoie la valeur inverse -->
                  <form method="post" action="<?= url('installation-disponibilite') ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="id" value="<?= $inst->getIdInstallation() ?>">
                    <input type="hidden" name="disponible" value="<?= $inst->isDisponible() ? '0' : '1' ?>">
                    <button class="svc-icon-btn" type="submit"><span data-icon="<?= $inst->isDisponible() ? 'eye-off' : 'circle-check' ?>"></span><?= $inst->isDisponible() ? 'Rendre indisponible' : 'Rendre disponible' ?></button>
                  </form>
                  <form method="post" action="<?= url('installation-supprimer') ?>" data-confirm="Supprimer l'installation « <?= e($inst->getAdresse()) ?> » ?">
                    <?= csrfField() ?>
                    <input type="hidden" name="id" value="<?= $inst->getIdInstallation() ?>">
                    <button class="svc-icon-btn svc-icon-btn--danger" type="submit"><span data-icon="trash"></span>Supprimer</button>
                  </form>
                </span>
              </span>
            </div>
<?php endforeach; ?>
          </div>
        </article>

        <article class="card" id="ajouter">
          <div class="card__header">
            <div>
              <h2 class="card__title">Ajouter une installation</h2>
              <p class="svc-card-sub">Les champs marqués * sont obligatoires.</p>
            </div>
          </div>
          <form class="card__body form-grid" method="post" action="<?= url('installations', [], 'ajouter') ?>" data-validate>
            <?= csrfField() ?>
<?php if (isset($errors['form'])): ?>
            <p class="flash flash--error"><?= e($errors['form']) ?></p>
<?php endif; ?>
<?php require __DIR__ . '/_champs-installation.php'; ?>
            <div class="svc-actions" style="justify-content:flex-end;">
              <button class="btn btn--primary" type="submit" data-loading="Enregistrement…"><span data-icon="check"></span>Ajouter l'installation</button>
            </div>
          </form>
        </article>
      </div>
    </section>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Mes installations solaires — WASLA';
$currentPage = 'relais';
$pageCss     = ['pages', 'services', 'assistance'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/services/core.js', 'js/services/assistance.js'];
require __DIR__ . '/../../layout.php';
