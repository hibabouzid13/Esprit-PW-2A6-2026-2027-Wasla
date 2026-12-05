<?php
/**
 * Vue : « Réclamations de cette facture » — Front Office — Module 2 (Hiba).
 * LA JOINTURE VISIBLE SUR LE SITE : une facture (1re entité) et SEULEMENT ses réclamations (2e entité).
 * Variables reçues : $facture (FactureModel, déjà vérifiée : elle appartient au citoyen),
 *                    $reclamations (ReclamationModel[] de cette facture, requête avec jointure),
 *                    $nbReclamations (['total' => int, 'ouvertes' => int]).
 */
require_once __DIR__ . '/../factures/partials/ui.php';
ob_start();
$idFacture = $facture->getIdFacture();
$type = $facture->getTypeRessource();
$titre = FactureController::titre($facture);
$peutContester = $nbReclamations['ouvertes'] === 0;
?>
  <main id="main" class="bill-ui">
<?php require __DIR__ . '/../factures/partials/sprite.php'; ?>
    <div class="container">
      <nav class="breadcrumbs" aria-label="Fil d'Ariane">
        <a href="<?= url('mes-factures') ?>">Mes factures</a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <a href="<?= url('facture-voir', ['id' => $idFacture]) ?>" data-no-i18n>Facture <?= e(FactureController::fournisseur($type)) ?></a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <span aria-current="page">Réclamations</span>
      </nav>

      <header class="bill-head">
        <div>
          <p class="bill-eyebrow">Facture · Réclamations</p>
          <h1>Réclamations de cette facture</h1>
          <p><?= $nbReclamations['total'] ?> réclamation<?= $nbReclamations['total'] > 1 ? 's' : '' ?><?= $nbReclamations['ouvertes'] > 0 ? ', dont une en cours de traitement' : '' ?></p>
        </div>
        <div class="bill-hero__ctas">
          <a class="bill-btn bill-btn--glass" href="<?= url('facture-voir', ['id' => $idFacture]) ?>"><span data-icon="arrow-left"></span>Retour à la facture</a>
<?php if ($peutContester): ?>
          <a class="bill-btn bill-btn--glow" href="<?= url('reclamation-ajouter', ['facture' => $idFacture]) ?>"><span data-icon="plus"></span>Contester cette facture</a>
<?php endif; ?>
        </div>
      </header>

      <!-- La facture (1re entité) -->
      <article class="bill-row bill-glass">
        <?= billLogo($type, 'lg') ?>
        <div data-no-i18n>
          <p class="bill-row__title"><?= e($titre) ?></p>
          <p class="bill-row__sub">Abonnement <?= e(FactureController::formatReference($facture->getReferenceAbonnement())) ?></p>
        </div>
        <div class="bill-row__col"><span class="bill-row__label">Consommation</span><?= e(FactureController::formatQuantite($facture->getQuantite(), $type)) ?></div>
        <div class="bill-row__col"><span class="bill-row__label">Montant</span><span class="bill-row__amount"><?= e(FactureController::formatMontant($facture->getMontant())) ?></span></div>
        <div class="bill-row__col bill-row__col--status"><span class="bill-row__label">Statut</span>
          <span class="bill-chip <?= $facture->getStatut() === 'payee' ? 'bill-chip--paid' : 'bill-chip--due' ?>"><?= e(FactureController::statutLabel($facture->getStatut())) ?></span></div>
      </article>

<?php if (!$peutContester): ?>
      <p class="bill-muted">Une réclamation est déjà en cours pour cette facture : vous pourrez en déposer une nouvelle après la réponse de l'agent.</p>
<?php endif; ?>

      <!-- Ses réclamations (2e entité), et seulement les siennes -->
<?php if ($reclamations === []): ?>
      <article class="bill-empty bill-glass">
        <svg aria-hidden="true" focusable="false"><use href="#bill-wasel"/></svg>
        <h2>Aucune réclamation sur cette facture</h2>
        <p>Si un montant ou un relevé vous semble faux, contestez la facture : l'agent <?= e(FactureController::fournisseur($type)) ?> vous répondra.</p>
        <a class="bill-btn bill-btn--glow" href="<?= url('reclamation-ajouter', ['facture' => $idFacture]) ?>"><span data-icon="plus"></span>Contester cette facture</a>
      </article>
<?php else: ?>
      <ul class="bill-rows">
<?php foreach ($reclamations as $r): ?>
        <li class="bill-row bill-glass">
          <span class="bill-ico" data-icon="file-text" aria-hidden="true"></span>
          <div>
            <p class="bill-row__title"><?= e(ReclamationController::motifLabel($r->getMotif())) ?></p>
            <p class="bill-row__sub"><?= e(mb_strimwidth($r->getDescription(), 0, 90, '…')) ?></p>
          </div>
          <div class="bill-row__col bill-row__col--opt bill-row__col--hide-sm"><span class="bill-row__label">Déposée le</span><?= e(dateFr($r->getDateCreation())) ?></div>
          <div class="bill-row__col"><span class="bill-row__label">Montant contesté</span><span class="bill-row__amount"><?= $r->getMontantConteste() !== null ? e(FactureController::formatMontant($r->getMontantConteste())) : '—' ?></span></div>
          <div class="bill-row__col bill-row__col--status">
            <span class="bill-row__label"><?= $r->getDateTraitement() ? 'Réponse le ' . e(dateFr($r->getDateTraitement())) : 'Sans réponse' ?></span>
            <span class="bill-chip <?= ReclamationController::statutChip($r->getStatut()) ?>"><?= e(ReclamationController::statutLabel($r->getStatut())) ?></span>
          </div>
          <div class="bill-row__actions">
<?php if ($r->isModifiable()): ?>
            <form method="post" action="<?= url('reclamation-supprimer') ?>" data-confirm="Supprimer cette réclamation ? Cette action est définitive.">
              <?= csrfField() ?>
              <input type="hidden" name="id_reclamation" value="<?= $r->getIdReclamation() ?>">
              <input type="hidden" name="retour" value="facture">
              <button class="bill-icon-btn bill-icon-btn--danger" type="submit" aria-label="Supprimer la réclamation" title="Supprimer"><span data-icon="trash"></span></button>
            </form>
            <a class="bill-icon-btn" href="<?= url('reclamation-modifier', ['id' => $r->getIdReclamation()]) ?>" aria-label="Modifier la réclamation" title="Modifier"><span data-icon="pencil"></span></a>
<?php endif; ?>
            <a class="bill-icon-btn" href="<?= url('reclamation-voir', ['id' => $r->getIdReclamation()]) ?>" aria-label="Voir la réclamation" title="Voir"><span data-icon="arrow-right"></span></a>
          </div>
        </li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </div>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Réclamations de la ' . lcfirst($titre) . ' — WASLA';
$description = 'Les réclamations d\'une facture STEG / SONEDE.';
$currentPage = 'mes-factures';
$pageCss     = ['pages', 'services', 'factures'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/pages.js', 'js/factures-crud.js'];
require __DIR__ . '/../../layout.php';
