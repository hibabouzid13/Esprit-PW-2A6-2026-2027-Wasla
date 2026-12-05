<?php
/**
 * Vue : détail d'une réclamation — Front Office — Module 2 (Hiba).
 * Variable reçue : $reclamation (ReclamationModel, déjà vérifiée : sa facture appartient au citoyen ;
 *                  les informations de la facture et de l'agent viennent de la jointure).
 * Modifier / supprimer : seulement tant qu'elle est « en attente ».
 */
require_once __DIR__ . '/../factures/partials/ui.php';
ob_start();
$r = $reclamation;
$id = $r->getIdReclamation();
$type = (string) $r->getFactureType();
$titreFacture = ReclamationController::titreFacture($r);
$etapes = [
    'en_attente' => 'Réclamation envoyée',
    'en_cours'   => 'Prise en charge par l\'agent',
    'fin'        => 'Réponse définitive',
];
$atteint = match ($r->getStatut()) {
    'en_attente' => 1,
    'en_cours'   => 2,
    default      => 3,
};
?>
  <main id="main" class="bill-ui">
<?php require __DIR__ . '/../factures/partials/sprite.php'; ?>
    <div class="container">
      <nav class="breadcrumbs" aria-label="Fil d'Ariane">
        <a href="<?= url('mon-compte') ?>">Mon espace</a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <a href="<?= url('mes-reclamations') ?>">Mes réclamations</a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <span aria-current="page">Réclamation n° <?= $id ?></span>
      </nav>

      <header class="bill-head">
        <div>
          <p class="bill-eyebrow">Mes réclamations · Détail</p>
          <h1><?= e(ReclamationController::motifLabel($r->getMotif())) ?></h1>
          <p>Déposée le <?= e(dateFr($r->getDateCreation(), true)) ?></p>
        </div>
      </header>

      <div class="bill-detail">
        <article class="bill-ticket bill-glass<?= $type === 'eau' ? ' bill-ticket--sonede' : '' ?>">
          <div class="bill-ticket__top">
            <?= billLogo($type, 'lg', true) ?>
            <div>
              <p class="bill-row__title">Réclamation n° <?= $id ?></p>
              <p class="bill-row__sub"><?= e(ReclamationController::motifLabel($r->getMotif())) ?></p>
            </div>
            <span class="bill-chip <?= ReclamationController::statutChip($r->getStatut()) ?>"><?= e(ReclamationController::statutLabel($r->getStatut())) ?></span>
          </div>

          <p class="bill-ticket__amount"><?= $r->getMontantConteste() !== null ? e(number_format($r->getMontantConteste(), 3, ',', ' ')) . ' <small>TND</small>' : '—' ?></p>
          <p class="bill-muted"><?= $r->getMontantConteste() !== null ? 'Montant contesté' : 'Aucun montant précisé' ?></p>

          <h2 class="bill-subtitle">Votre explication</h2>
          <p class="bill-text"><?= nl2br(e($r->getDescription())) ?></p>

          <h2 class="bill-subtitle">Suivi</h2>
          <ol class="bill-timeline">
<?php $n = 0; foreach ($etapes as $cle => $libelle): $n++; ?>
            <li class="<?= $n <= $atteint ? 'is-done' : '' ?>"><?= e($cle === 'fin' && $atteint === 3 ? ReclamationController::statutLabel($r->getStatut()) : $libelle) ?></li>
<?php endforeach; ?>
          </ol>

<?php if ($r->getReponse() !== null): ?>
          <div class="bill-answer">
            <h2 class="bill-subtitle">Réponse de l'agent<?= $r->getNomAgent() !== null ? ' — ' . e($r->getNomAgent()) : '' ?></h2>
            <p class="bill-text"><?= nl2br(e($r->getReponse())) ?></p>
            <p class="bill-muted">Le <?= e(dateFr($r->getDateTraitement(), true)) ?></p>
          </div>
<?php endif; ?>

          <div class="bill-ticket__actions">
<?php if ($r->isModifiable()): ?>
            <a class="bill-btn bill-btn--white" href="<?= url('reclamation-modifier', ['id' => $id]) ?>"><span data-icon="pencil"></span>Modifier</a>
            <form method="post" action="<?= url('reclamation-supprimer') ?>" data-confirm="Supprimer cette réclamation ? Cette action est définitive.">
              <?= csrfField() ?>
              <input type="hidden" name="id_reclamation" value="<?= $id ?>">
              <input type="hidden" name="retour" value="facture">
              <button class="bill-btn bill-btn--danger" type="submit"><span data-icon="trash"></span>Supprimer</button>
            </form>
<?php else: ?>
            <p class="bill-muted">L'agent a pris en charge cette réclamation : elle ne peut plus être modifiée.</p>
<?php endif; ?>
            <a class="bill-btn bill-btn--glass" href="<?= url('mes-reclamations') ?>"><span data-icon="arrow-left"></span>Retour</a>
          </div>
        </article>

        <aside class="bill-aside">
          <!-- La facture contestée : informations obtenues par la jointure reclamation → facture -->
          <article class="bill-panel bill-glass">
            <h2>Facture contestée</h2>
            <p data-no-i18n><b><?= e($titreFacture) ?></b></p>
            <dl class="bill-facts">
              <div class="bill-fact"><dt>Abonnement</dt><dd data-no-i18n><?= e(FactureController::formatReference($r->getFactureReference())) ?></dd></div>
              <div class="bill-fact"><dt>Montant</dt><dd><?= e(FactureController::formatMontant((float) $r->getFactureMontant())) ?></dd></div>
            </dl>
            <div class="bill-ticket__actions">
              <a class="bill-btn bill-btn--glass" href="<?= url('facture-voir', ['id' => $r->getIdFacture()]) ?>"><span data-icon="file-text"></span>Voir la facture</a>
              <a class="bill-btn bill-btn--glass" href="<?= url('facture-reclamations', ['id' => $r->getIdFacture()]) ?>"><span data-icon="list"></span>Toutes ses réclamations</a>
            </div>
          </article>
        </aside>
      </div>
    </div>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Réclamation n° ' . $id . ' — WASLA';
$description = 'Détail d\'une réclamation sur une facture STEG / SONEDE.';
$currentPage = 'mes-factures';
$pageCss     = ['pages', 'services', 'factures'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/pages.js', 'js/factures-crud.js'];
require __DIR__ . '/../../layout.php';
