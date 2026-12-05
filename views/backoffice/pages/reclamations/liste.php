<?php
/**
 * Vue : réclamations reçues — Back Office — Module 2 (Hiba).
 * Variables reçues : $user (UserModel), $scope (périmètre du rôle), $reclamations (ReclamationModel[],
 *                    jointes à leur facture et à leur citoyen), $summary, $filters.
 * Admin : toutes ; STEG : factures d'électricité ; SONEDE : factures d'eau.
 */
ob_start();
$typeImpose = $scope['type'] ?? '';
$filtreActif = $filters['q'] !== '' || $filters['statut'] !== '' || $filters['motif'] !== '' || $filters['type'] !== '';
?>
        <link rel="stylesheet" href="<?= e(asset('css/factures-admin.css', 'backoffice')) ?>">
        <div class="admin-page-head bill-admin-head">
          <div>
            <nav class="admin-breadcrumb" aria-label="Fil d'Ariane">
              <a href="<?= url('dashboard') ?>">Tableau de bord</a><span>/</span><span>Factures &amp; consommation</span>
            </nav>
            <div class="admin-page-head__title">
              <span class="admin-page-head__icon" data-icon="file-text"></span>
              <div>
                <h1>Réclamations</h1>
                <p><?= $typeImpose !== ''
                    ? 'Réclamations des citoyens sur les factures ' . e(FactureController::typeLabel($typeImpose))
                    : 'Réclamations des citoyens sur leurs factures STEG et SONEDE' ?></p>
              </div>
            </div>
          </div>
        </div>

        <section class="admin-kpis bill-admin-kpis" aria-label="Synthèse des réclamations">
          <article class="admin-card admin-kpi">
            <span class="admin-kpi__icon admin-kpi__icon--outage" data-icon="clock"></span>
            <div><p class="admin-kpi__label">À traiter</p><p class="admin-kpi__value"><?= $summary['en_attente'] ?></p></div>
          </article>
          <article class="admin-card admin-kpi">
            <span class="admin-kpi__icon" data-icon="file-text"></span>
            <div><p class="admin-kpi__label">En cours</p><p class="admin-kpi__value"><?= $summary['en_cours'] ?></p></div>
          </article>
          <article class="admin-card admin-kpi">
            <span class="admin-kpi__icon admin-kpi__icon--ok" data-icon="circle-check"></span>
            <div><p class="admin-kpi__label">Acceptées</p><p class="admin-kpi__value"><?= $summary['acceptee'] ?></p></div>
          </article>
          <article class="admin-card admin-kpi">
            <span class="admin-kpi__icon admin-kpi__icon--water" data-icon="x"></span>
            <div><p class="admin-kpi__label">Refusées</p><p class="admin-kpi__value"><?= $summary['refusee'] ?></p></div>
          </article>
        </section>

        <section class="admin-card">
          <!-- Recherche / filtres / tri côté serveur (formulaire GET) -->
          <form class="admin-toolbar bill-admin-toolbar" method="get" action="index.php" role="search">
            <input type="hidden" name="action" value="admin-reclamations">
            <div class="admin-search">
              <span class="admin-search__icon" data-icon="search"></span>
              <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Citoyen, e-mail, n° d'abonnement, mot de l'explication" aria-label="Rechercher une réclamation">
            </div>
<?php if ($typeImpose === ''): ?>
            <select class="admin-select" name="type" aria-label="Filtrer par fournisseur">
              <option value="">Tous les fournisseurs</option>
<?php foreach (FactureModel::TYPES as $t): ?>
              <option value="<?= $t ?>"<?= $filters['type'] === $t ? ' selected' : '' ?>><?= e(FactureController::typeLabel($t)) ?></option>
<?php endforeach; ?>
            </select>
<?php endif; ?>
            <select class="admin-select" name="statut" aria-label="Filtrer par statut">
              <option value="">Tous les statuts</option>
<?php foreach (ReclamationController::STATUT_LABELS as $s => $lib): ?>
              <option value="<?= $s ?>"<?= $filters['statut'] === $s ? ' selected' : '' ?>><?= e($lib) ?></option>
<?php endforeach; ?>
            </select>
            <select class="admin-select" name="motif" aria-label="Filtrer par motif">
              <option value="">Tous les motifs</option>
<?php foreach (ReclamationController::MOTIF_LABELS as $m => $lib): ?>
              <option value="<?= $m ?>"<?= $filters['motif'] === $m ? ' selected' : '' ?>><?= e($lib) ?></option>
<?php endforeach; ?>
            </select>
            <select class="admin-select" name="tri" aria-label="Trier">
              <option value="recentes"<?= $filters['tri'] === 'recentes' ? ' selected' : '' ?>>Plus récentes</option>
              <option value="anciennes"<?= $filters['tri'] === 'anciennes' ? ' selected' : '' ?>>Plus anciennes</option>
              <option value="statut"<?= $filters['tri'] === 'statut' ? ' selected' : '' ?>>À traiter d'abord</option>
            </select>
            <button class="admin-btn admin-btn--primary" type="submit"><span data-icon="filter"></span> Filtrer</button>
<?php if ($filtreActif): ?>
            <a class="admin-btn admin-btn--outline" href="<?= url('admin-reclamations') ?>">Réinitialiser</a>
<?php endif; ?>
          </form>

<?php if ($reclamations === []): ?>
          <p class="admin-empty"><?= $filtreActif ? 'Aucune réclamation ne correspond à ces critères.' : 'Aucune réclamation pour le moment.' ?></p>
<?php else: ?>
          <div class="admin-table-wrap">
            <table class="admin-table bill-admin-table">
              <thead>
                <tr>
                  <th scope="col">#</th>
                  <th scope="col">Citoyen</th>
                  <th scope="col">Facture contestée</th>
                  <th scope="col">Motif</th>
                  <th scope="col">Montant contesté</th>
                  <th scope="col">Déposée le</th>
                  <th scope="col">Statut</th>
                  <th scope="col">Actions</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($reclamations as $r): ?>
                <tr>
                  <td class="admin-table__id" data-label="N°"><?= $r->getIdReclamation() ?></td>
                  <td class="bill-client" data-label="Citoyen"><?= e((string) $r->getNomCitoyen()) ?><small><?= e((string) $r->getEmailCitoyen()) ?></small></td>
                  <td class="bill-client" data-label="Facture"><?= e(ReclamationController::titreFacture($r)) ?><small><?= e(FactureController::formatReference($r->getFactureReference())) ?> · <?= e(FactureController::formatMontant((float) $r->getFactureMontant())) ?></small></td>
                  <td data-label="Motif"><?= e(ReclamationController::motifLabel($r->getMotif())) ?></td>
                  <td class="bill-amount" data-label="Montant contesté"><?= $r->getMontantConteste() !== null ? e(FactureController::formatMontant($r->getMontantConteste())) : '—' ?></td>
                  <td class="bill-nowrap" data-label="Déposée le"><?= e(dateFr($r->getDateCreation())) ?></td>
                  <td class="bill-nowrap" data-label="Statut"><span class="admin-badge <?= ReclamationController::statutBadge($r->getStatut()) ?>"><?= e(ReclamationController::statutLabel($r->getStatut())) ?></span></td>
                  <td class="bill-admin-actions"><div class="admin-actions">
                    <a class="admin-action" href="<?= url('admin-reclamation-repondre', ['id' => $r->getIdReclamation()]) ?>"
                       aria-label="<?= in_array($r->getStatut(), ReclamationModel::STATUTS_OUVERTS, true) ? 'Répondre à' : 'Voir' ?> la réclamation n° <?= $r->getIdReclamation() ?>"
                       title="<?= in_array($r->getStatut(), ReclamationModel::STATUTS_OUVERTS, true) ? 'Répondre' : 'Voir' ?>"><span data-icon="<?= in_array($r->getStatut(), ReclamationModel::STATUTS_OUVERTS, true) ? 'pencil' : 'eye' ?>"></span></a>
                  </div></td>
                </tr>
<?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <p class="admin-table-count"><?= count($reclamations) ?> réclamation<?= count($reclamations) > 1 ? 's' : '' ?><?= $filtreActif ? ' (filtrées)' : '' ?></p>
<?php endif; ?>
        </section>
<?php
$content     = ob_get_clean();
$title       = 'Réclamations — WASLA Admin';
$currentPage = 'admin-reclamations';
$pageScripts = ['js/factures-crud.js'];
require __DIR__ . '/../../layout.php';
