<?php
/** Réservations d'un refuge appartenant à l'entreprise connectée. */
$labels = ['en_attente' => ['En attente', 'watch'], 'confirmee' => ['Confirmée', 'normal'], 'annulee' => ['Refusée / annulée', 'nodata'], 'terminee' => ['Terminée', 'nodata']];
$besoinsLabels = ['pmr' => 'Fauteuil roulant', 'medical' => 'Appareil médical', 'bebe' => 'Nourrisson', 'senior' => 'Personne âgée'];
ob_start();
?>
<main id="main">
  <section class="page-hero"><div class="container">
    <nav class="breadcrumbs" aria-label="Fil d'Ariane"><a href="<?= url('mon-compte') ?>">Mon espace</a> / <a href="<?= url('mes-refuges') ?>">Mes refuges</a> / <span>Réservations</span></nav>
    <div class="page-hero__row"><div><p class="eyebrow">Gestion des réservations</p><h1><?= e($refuge->getNom()) ?></h1><p><?= e($refuge->getAdresse()) ?> · <?= e($refuge->getNomZone()) ?> · <?= $refuge->getPlacesDisponibles() ?> / <?= $refuge->getCapacite() ?> places · Statut : <?= e($refuge->getStatut()) ?></p></div>
    <div class="page-hero__actions"><a class="btn btn--outline" href="<?= url('mes-refuges') ?>">Retour à mes refuges</a></div></div>
  </div></section>
  <section class="page-section page-section--soft"><div class="container">
    <article class="card"><div class="card__header"><h2 class="card__title">Réservations (<?= count($reservations) ?>)</h2><p>Personnes prévues : <?= $totalPersonnes ?></p></div>
      <div class="table-wrap"><table class="data-table"><thead><tr><th>Contact</th><th>Téléphone</th><th>Personnes</th><th>Besoins</th><th>Date</th><th>Statut</th><th>Actions</th></tr></thead><tbody>
<?php if ($reservations === []): ?><tr class="data-table__empty"><td colspan="7">Aucune réservation pour cette zone de refuge.</td></tr><?php endif; ?>
<?php foreach ($reservations as $x): [$label, $badge] = $labels[$x->getStatut()] ?? [$x->getStatut(), 'nodata']; ?>
<tr><td><?= e($x->getNomContact()) ?></td><td><?= e($x->getTelephone()) ?></td><td><?= $x->getNombrePersonnes() ?></td><td><?= e(implode(', ', array_map(fn ($b) => $besoinsLabels[$b] ?? $b, $x->getBesoins())) ?: '—') ?></td><td><?= e(dateFr($x->getDateReservation(), true)) ?></td><td><span class="status-badge status-badge--<?= $badge ?>"><?= e($label) ?></span></td><td>
<?php if ($x->getStatut() === 'en_attente'): ?>
<div class="svc-actions"><form method="post" action="<?= url('reservation-statut') ?>"><?= csrfField() ?><input type="hidden" name="id" value="<?= $x->getIdReservation() ?>"><input type="hidden" name="statut" value="confirmee"><button class="btn btn--primary btn--sm" type="submit">Confirmer</button></form>
<form method="post" action="<?= url('reservation-statut') ?>" data-confirm="Refuser cette réservation ?"><?= csrfField() ?><input type="hidden" name="id" value="<?= $x->getIdReservation() ?>"><input type="hidden" name="statut" value="annulee"><button class="btn btn--ghost btn--sm" type="submit">Refuser</button></form></div>
<?php elseif ($x->getStatut() === 'confirmee'): ?>
<form method="post" action="<?= url('reservation-statut') ?>" data-confirm="Terminer cette réservation ?"><?= csrfField() ?><input type="hidden" name="id" value="<?= $x->getIdReservation() ?>"><input type="hidden" name="statut" value="terminee"><button class="btn btn--outline btn--sm" type="submit">Terminer</button></form>
<?php else: ?>—<?php endif; ?></td></tr>
<?php endforeach; ?>
      </tbody></table></div>
    </article>
  </div></section>
</main>
<?php $content = ob_get_clean(); $title = 'Réservations du refuge — WASLA'; $description = 'Consultez et traitez les réservations de cette zone refuge.'; $currentPage = 'refuges'; $pageCss = ['pages', 'services']; require __DIR__ . '/../../layout.php';
