<?php
/**
 * views/backoffice/pages/refuges/admin-reservations.php — Module 3 (Louay)
 * Toutes les réservations des refuges (super admin) : recherche, filtre par statut, Confirmer / Annuler.
 * Variables fournies par la route admin-reservations :
 *   $reservations  ReservationRefugeModel[]  (jointure refuge, gouvernorat, entreprise, citoyen)
 *   $statut        string                    filtre de statut ('' = tous)
 *   $recherche     string                    texte recherché
 */
$labels = ['en_attente' => 'En attente', 'confirmee' => 'Confirmée', 'annulee' => 'Annulée / refusée', 'terminee' => 'Terminée'];
$badges = ['en_attente' => 'warn', 'confirmee' => 'ok', 'annulee' => 'muted', 'terminee' => 'info'];
// Actions possibles selon le statut (mêmes transitions que ReservationRefugeController::changeStatut())
$actions = [
    'en_attente' => ['confirmee' => 'Confirmer', 'annulee' => 'Annuler'],
    'confirmee'  => ['annulee' => 'Annuler'],
];
ob_start();
?>
<div class="admin-page-head">
  <div class="admin-page-head__title">
    <span class="admin-page-head__icon" data-icon="calendar"></span>
    <div>
      <h1>Réservations des refuges</h1>
      <p>Consultation des réservations, citoyens, entreprises et gouvernorats.</p>
    </div>
  </div>
</div>

<section class="admin-card">
  <div class="admin-card__body">
    <form method="get" action="<?= e(url('admin-reservations')) ?>" class="admin-toolbar">
      <input type="hidden" name="action" value="admin-reservations">
      <input class="input" name="q" value="<?= e($recherche) ?>" placeholder="Refuge, entreprise, citoyen, gouvernorat" aria-label="Rechercher">
      <select name="statut" class="input" aria-label="Statut">
        <option value="">Tous les statuts</option>
<?php foreach ($labels as $key => $label): ?>
        <option value="<?= e($key) ?>"<?= $statut === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
      </select>
      <button class="admin-btn admin-btn--primary" type="submit">Filtrer</button>
    </form>
  </div>
</section>

<section class="admin-card">
  <div class="admin-card__body"><h2>Réservations (<?= count($reservations) ?>)</h2></div>
  <div class="admin-card__body admin-table-wrap">
    <table class="admin-table">
      <thead>
        <tr><th>Refuge</th><th>Gouvernorat</th><th>Entreprise</th><th>Citoyen</th><th>Date</th><th>Personnes</th><th>Statut</th><th>Actions</th></tr>
      </thead>
      <tbody>
<?php if ($reservations === []): ?>
        <tr><td colspan="8">Aucune réservation.</td></tr>
<?php endif; ?>
<?php foreach ($reservations as $r): ?>
        <tr>
          <td><strong><?= e((string) $r->getNomRefuge()) ?></strong><br><?= e((string) $r->getAdresseRefuge()) ?></td>
          <td><?= e((string) $r->getNomZone()) ?></td>
          <td><?= e((string) ($r->getNomEntreprise() ?? '—')) ?></td>
          <td><?= e((string) $r->getNomCitoyen()) ?><br><small><?= e($r->getNomContact()) ?> · <?= e($r->getTelephone()) ?></small></td>
          <td><?= e(dateFr($r->getDateReservation(), true)) ?></td>
          <td><?= $r->getNombrePersonnes() ?></td>
          <td><span class="admin-badge admin-badge--<?= e($badges[$r->getStatut()] ?? 'muted') ?>"><?= e($labels[$r->getStatut()] ?? $r->getStatut()) ?></span></td>
          <td>
            <div class="admin-actions">
<?php foreach ($actions[$r->getStatut()] ?? [] as $cible => $label): ?>
              <form method="post" action="<?= url('admin-reservation-action') ?>" data-confirm="<?= e($label) ?> cette réservation ?">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= $r->getIdReservation() ?>">
                <input type="hidden" name="statut" value="<?= e($cible) ?>">
                <button class="admin-btn admin-btn--<?= $cible === 'confirmee' ? 'primary' : 'outline' ?>" type="submit"><?= e($label) ?></button>
              </form>
<?php endforeach; ?>
            </div>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php
$content     = ob_get_clean();
$title       = 'Réservations — WASLA Admin';
$currentPage = 'admin-reservations';
require __DIR__ . '/../../layout.php';
