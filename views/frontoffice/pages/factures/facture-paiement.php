<?php
/**
 * Vue : payer une facture en ligne — Front Office — Module 2 (Hiba), métier avancé (API Stripe).
 * Variables reçues : $facture (FactureModel, à payer, appartient au citoyen connecté),
 *                    $clientSecret (secret client de l'intention de paiement Stripe, relu chez Stripe).
 *
 * Le citoyen voit uniquement le montant de sa facture en dinars. Le formulaire de carte est fourni par
 * Stripe (Stripe Elements, dans un cadre sécurisé) : la carte part directement chez Stripe, jamais vers
 * notre serveur. Le paiement est ensuite VÉRIFIÉ côté serveur (route paiement-retour).
 * Script : assets/js/paiement.js (aucun script en ligne, CSP de la page élargie à js.stripe.com seulement).
 */
require_once __DIR__ . '/partials/ui.php';
ob_start();
$id = $facture->getIdFacture();
$type = $facture->getTypeRessource();
$retour = (string) Mailer::urlDuSite() . url('paiement-retour');
?>
  <main id="main" class="bill-ui">
<?php require __DIR__ . '/partials/sprite.php'; ?>
    <div class="container">
      <nav class="breadcrumbs" aria-label="Fil d'Ariane">
        <a href="<?= url('mes-factures') ?>">Mes factures</a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <a href="<?= url('facture-voir', ['id' => $id]) ?>" data-no-i18n>Facture <?= e(FactureController::fournisseur($type)) ?></a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <span aria-current="page">Paiement</span>
      </nav>

      <header class="bill-head">
        <div>
          <p class="bill-eyebrow">Mes factures · Paiement en ligne</p>
          <h1>Payer ma facture</h1>
          <p>Paiement sécurisé par carte bancaire.</p>
        </div>
      </header>

      <div class="bill-checkout">
        <article class="bill-ticket bill-glass<?= $type === 'eau' ? ' bill-ticket--sonede' : '' ?>">
          <div class="bill-ticket__top">
            <?= billLogo($type, 'lg', true) ?>
            <div>
              <p class="bill-row__title"><?= e(FactureController::typeLabel($type)) ?></p>
              <p class="bill-row__sub" data-no-i18n>Abonnement <?= e(FactureController::formatReference($facture->getReferenceAbonnement())) ?></p>
            </div>
          </div>
          <p class="bill-ticket__amount"><?= e(number_format($facture->getMontant(), 3, ',', ' ')) ?> <small>TND</small></p>
          <p class="bill-muted">Montant à payer · du <?= e(dateFr($facture->getPeriodeDebut())) ?> au <?= e(dateFr($facture->getPeriodeFin())) ?></p>
          <dl class="bill-facts">
            <div class="bill-fact"><dt>Consommation</dt><dd><?= e(FactureController::formatQuantite($facture->getQuantite(), $type)) ?></dd></div>
            <div class="bill-fact"><dt>Date limite</dt><dd><?= e(dateFr($facture->getDateEcheance())) ?></dd></div>
            <div class="bill-fact"><dt>Talon</dt><dd data-no-i18n><?= $facture->getReferencePaiement() !== null ? e(FactureController::formatReference($facture->getReferencePaiement(), 4)) : '—' ?></dd></div>
          </dl>
        </article>

        <article class="bill-panel bill-glass bill-pay-card">
          <h2><span data-icon="lock"></span>Carte bancaire</h2>
          <!-- Le formulaire de carte est inséré ici par Stripe (paiement.js). Aucun champ de carte n'est envoyé à WASLA. -->
          <form id="pay-form" class="bill-pay-form"
                data-pk="<?= e(StripeController::clePublique()) ?>"
                data-secret="<?= e($clientSecret) ?>"
                data-retour="<?= e($retour) ?>">
            <div id="payment-element" class="bill-pay-element" aria-live="polite"><p class="bill-muted">Chargement du formulaire de paiement…</p></div>
            <p id="pay-erreur" class="bill-pay-error" role="alert" hidden></p>
            <button id="pay-bouton" class="bill-btn bill-btn--pay" type="submit" disabled><span data-icon="lock"></span>Payer <?= e(FactureController::formatMontant($facture->getMontant())) ?></button>
          </form>
          <p class="bill-muted bill-pay-note">Mode test : carte 4242 4242 4242 4242, date future quelconque, CVC quelconque.</p>
          <a class="bill-btn bill-btn--glass bill-pay-cancel" href="<?= url('paiement-annule', ['facture' => $id]) ?>"><span data-icon="arrow-left"></span>Annuler et revenir à la facture</a>
        </article>
      </div>
    </div>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Payer ma facture — WASLA';
$description = 'Paiement en ligne d\'une facture STEG / SONEDE.';
$currentPage = 'mes-factures';
$pageCss     = ['pages', 'services', 'factures'];
// Stripe.js doit être chargé depuis js.stripe.com (exigence de Stripe pour la sécurité des cartes)
$extraHead   = '<script src="https://js.stripe.com/v3/"></script>';
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/pages.js', 'js/paiement.js'];
require __DIR__ . '/../../layout.php';
