<?php
/**
 * Vue : Mes réclamations (liste + recherche / filtres / tri) — Front Office — Module 2 (Hiba).
 * Variables reçues : $reclamations (ReclamationModel[], déjà jointes à leur facture),
 *                    $summary (ReclamationController::summary()), $filters (ReclamationController::cleanFilters()).
 * Chaque ligne montre la facture liée (jointure) et un lien vers elle.
 * Filtres : formulaire GET (lecture seule, pas de jeton CSRF).
 */
require_once __DIR__ . '/../factures/partials/ui.php';
ob_start();
$filtreActif = $filters['q'] !== '' || $filters['statut'] !== '' || $filters['motif'] !== '' || $filters['type'] !== '';
$ouvertes = $summary['en_attente'] + $summary['en_cours'];
?>
  <main id="main" class="bill-ui">
<?php require __DIR__ . '/../factures/partials/sprite.php'; ?>
    <div class="container">
      <nav class="breadcrumbs" aria-label="Fil d'Ariane">
        <a href="<?= url('mon-compte') ?>">Mon espace</a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <a href="<?= url('mes-factures') ?>">Mes factures</a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <span aria-current="page">Mes réclamations</span>
      </nav>

      <header class="bill-head">
        <div>
          <p class="bill-eyebrow">Module 02 · Factures &amp; réclamations</p>
          <h1>Mes réclamations</h1>
          <p>Contestez une facture STEG ou SONEDE et suivez la réponse de l'agent.</p>
        </div>
        <div class="bill-hero__ctas">
          <a class="bill-btn bill-btn--glass" href="<?= url('mes-factures') ?>"><span data-icon="file-text"></span>Mes factures</a>
          <a class="bill-btn bill-btn--glow" href="<?= url('reclamation-ajouter') ?>"><span data-icon="plus"></span>Contester une facture</a>
        </div>
      </header>

      <section class="bill-summary" aria-label="Synthèse de vos réclamations">
        <article class="bill-kpi bill-kpi--amber bill-glass">
          <p class="bill-kpi__top"><span class="bill-ico bill-ico--amber" data-icon="clock"></span>En cours de traitement</p>
          <p class="bill-kpi__value"><?= $ouvertes ?><small>sur <?= $summary['total'] ?></small></p>
          <p class="bill-kpi__foot"><?= $summary['en_attente'] ?> en attente · <?= $summary['en_cours'] ?> en cours</p>
        </article>
        <article class="bill-kpi bill-kpi--steg bill-glass">
          <p class="bill-kpi__top"><span class="bill-ico" data-icon="circle-check"></span>Acceptées</p>
          <p class="bill-kpi__value"><?= $summary['acceptee'] ?></p>
          <p class="bill-kpi__foot">Votre facture sera corrigée par le fournisseur</p>
        </article>
        <article class="bill-kpi bill-kpi--sonede bill-glass">
          <p class="bill-kpi__top"><span class="bill-ico" data-icon="x"></span>Refusées</p>
          <p class="bill-kpi__value"><?= $summary['refusee'] ?></p>
          <p class="bill-kpi__foot">La réponse de l'agent explique pourquoi</p>
        </article>
      </section>

      <!-- Recherche / filtres / tri : formulaire GET -->
      <form class="bill-filters bill-glass" method="get" action="index.php" role="search" data-bill-filters>
        <input type="hidden" name="action" value="mes-reclamations">
        <label class="bill-search">
          <span data-icon="search"></span>
          <span class="sr-only">Rechercher</span>
          <input name="q" type="text" autocomplete="off" placeholder="Mot de l'explication ou n° d'abonnement" value="<?= e($filters['q']) ?>">
        </label>
        <fieldset class="bill-chipset">
          <legend class="sr-only">Fournisseur</legend>
<?php foreach (['' => 'Toutes', 'electricite' => 'STEG', 'eau' => 'SONEDE'] as $val => $lib): ?>
          <label class="bill-fchip"><input type="radio" name="type" value="<?= e($val) ?>"<?= $filters['type'] === $val ? ' checked' : '' ?>><span><?= e($lib) ?></span></label>
<?php endforeach; ?>
        </fieldset>
        <label class="sr-only" for="rc-f-statut">Statut</label>
        <select class="select" id="rc-f-statut" name="statut">
          <option value="">Tous les statuts</option>
<?php foreach (ReclamationController::STATUT_LABELS as $val => $lib): ?>
          <option value="<?= e($val) ?>"<?= $filters['statut'] === $val ? ' selected' : '' ?>><?= e($lib) ?></option>
<?php endforeach; ?>
        </select>
        <label class="sr-only" for="rc-f-motif">Motif</label>
        <select class="select" id="rc-f-motif" name="motif">
          <option value="">Tous les motifs</option>
<?php foreach (ReclamationController::MOTIF_LABELS as $val => $lib): ?>
          <option value="<?= e($val) ?>"<?= $filters['motif'] === $val ? ' selected' : '' ?>><?= e($lib) ?></option>
<?php endforeach; ?>
        </select>
        <label class="sr-only" for="rc-f-tri">Trier par</label>
        <select class="select" id="rc-f-tri" name="tri">
<?php foreach (['recentes' => 'Plus récentes', 'anciennes' => 'Plus anciennes', 'statut' => 'Par statut'] as $val => $lib): ?>
          <option value="<?= e($val) ?>"<?= $filters['tri'] === $val ? ' selected' : '' ?>><?= e($lib) ?></option>
<?php endforeach; ?>
        </select>
        <button class="bill-btn bill-btn--glass bill-btn--sm" type="submit"><span data-icon="search"></span>Filtrer</button>
<?php if ($filtreActif): ?>
        <a class="bill-text-btn" href="<?= url('mes-reclamations') ?>">Réinitialiser</a>
<?php endif; ?>
      </form>

      <p class="bill-muted"><?= count($reclamations) ?> réclamation<?= count($reclamations) > 1 ? 's' : '' ?><?= $filtreActif ? ' (filtrées)' : '' ?></p>

<?php if ($reclamations === []): ?>
      <article class="bill-empty bill-glass">
        <svg aria-hidden="true" focusable="false"><use href="#bill-wasel"/></svg>
        <h2><?= $filtreActif ? 'Aucune réclamation ne correspond à ces critères' : 'Aucune réclamation pour le moment' ?></h2>
        <p><?= $filtreActif ? 'Modifiez la recherche ou réinitialisez les filtres.' : 'Une facture vous semble fausse ? Contestez-la : l\'agent STEG ou SONEDE vous répondra ici.' ?></p>
<?php if (!$filtreActif): ?>
        <a class="bill-btn bill-btn--glow" href="<?= url('reclamation-ajouter') ?>"><span data-icon="plus"></span>Contester une facture</a>
<?php endif; ?>
      </article>
<?php else: ?>
      <ul class="bill-rows">
<?php foreach ($reclamations as $r): $titreFacture = ReclamationController::titreFacture($r); ?>
        <li class="bill-row bill-glass">
          <?= billLogo((string) $r->getFactureType(), 'lg') ?>
          <div>
            <p class="bill-row__title"><?= e(ReclamationController::motifLabel($r->getMotif())) ?></p>
            <p class="bill-row__sub" data-no-i18n><a href="<?= url('facture-voir', ['id' => $r->getIdFacture()]) ?>"><?= e($titreFacture) ?></a></p>
          </div>
          <div class="bill-row__col bill-row__col--opt bill-row__col--hide-sm"><span class="bill-row__label">Déposée le</span><?= e(dateFr($r->getDateCreation())) ?></div>
          <div class="bill-row__col"><span class="bill-row__label">Contesté / facture</span><span class="bill-row__amount"><?= $r->getMontantConteste() !== null ? e(FactureController::formatMontant($r->getMontantConteste())) : '—' ?></span>
            <span class="bill-row__qty">sur <?= e(FactureController::formatMontant((float) $r->getFactureMontant())) ?></span></div>
          <div class="bill-row__col bill-row__col--status">
            <span class="bill-row__label"><?= $r->getDateTraitement() ? 'Réponse le ' . e(dateFr($r->getDateTraitement())) : 'Sans réponse' ?></span>
            <span class="bill-chip <?= ReclamationController::statutChip($r->getStatut()) ?>"><?= e(ReclamationController::statutLabel($r->getStatut())) ?></span>
          </div>
          <div class="bill-row__actions">
<?php if ($r->isModifiable()): ?>
            <form method="post" action="<?= url('reclamation-supprimer') ?>" data-confirm="Supprimer cette réclamation sur la <?= e(lcfirst($titreFacture)) ?> ? Cette action est définitive.">
              <?= csrfField() ?>
              <input type="hidden" name="id_reclamation" value="<?= $r->getIdReclamation() ?>">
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
$title       = 'Mes réclamations — WASLA';
$description = 'Vos réclamations sur les factures STEG et SONEDE : dépôt, suivi, modification et suppression.';
$currentPage = 'mes-factures';
$pageCss     = ['pages', 'services', 'factures'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/pages.js', 'js/factures-crud.js'];
require __DIR__ . '/../../layout.php';
