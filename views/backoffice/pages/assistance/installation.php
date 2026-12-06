<?php
/**
 * Vue « Fiche d'une installation solaire » — Back Office (super admin) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : VUE. La route 'admin-installation' a vérifié le rôle admin et chargé :
 *   $installation (InstallationSolaireModel) et $reponses (ReponseModel[] : réponses qui la proposent).
 *
 * L'administrateur ne modifie pas les caractéristiques (elles appartiennent au propriétaire) :
 * il peut changer la disponibilité et supprimer (POST + jeton CSRF), le propriétaire est alors notifié.
 */
$nb = InstallationSolaireController::class;
$repBadge = ['proposee' => 'warn', 'acceptee' => 'ok', 'refusee' => 'muted'];
$id = $installation->getIdInstallation();
ob_start();
?>
        <div class="admin-page-head">
          <div class="admin-page-head__title">
            <span class="admin-page-head__icon" data-icon="solar-panel"></span>
            <div>
              <h1>Installation #<?= $id ?></h1>
              <p><a href="<?= url('admin-installations') ?>">Installations solaires</a> › <?= e($installation->getAdresse()) ?></p>
            </div>
          </div>
          <div class="admin-page-head__actions">
            <form method="post" action="<?= url('installation-disponibilite') ?>">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= $id ?>">
              <input type="hidden" name="disponible" value="<?= $installation->isDisponible() ? '0' : '1' ?>">
              <input type="hidden" name="retour" value="admin-installation">
              <button class="admin-btn admin-btn--outline" type="submit"><span data-icon="<?= $installation->isDisponible() ? 'eye-off' : 'circle-check' ?>"></span> <?= $installation->isDisponible() ? 'Rendre indisponible' : 'Rendre disponible' ?></button>
            </form>
            <form method="post" action="<?= url('installation-supprimer') ?>" data-confirm="Supprimer cette installation ? Le propriétaire sera prévenu.">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= $id ?>">
              <input type="hidden" name="retour" value="admin-installation">
              <button class="admin-btn admin-btn--danger" type="submit"><span data-icon="trash"></span> Supprimer</button>
            </form>
          </div>
        </div>

        <div class="admin-form-layout">
          <section class="admin-card">
            <div class="admin-card__head">
              <h2 class="admin-card__title"><span data-icon="message-circle"></span> Réponses qui proposent cette installation (<?= count($reponses) ?>)</h2>
            </div>
            <div class="admin-card__body">
<?php if ($reponses === []): ?>
              <p class="admin-empty" style="text-align:start;padding:0;">Cette installation n'a encore été proposée dans aucune réponse.</p>
<?php else: ?>
              <div class="admin-table-wrap">
                <table class="admin-table">
                  <thead><tr><th>Demande</th><th>Message</th><th>Statut</th><th>Date</th></tr></thead>
                  <tbody>
<?php foreach ($reponses as $r): ?>
                    <tr>
                      <td><a class="admin-table__main" href="<?= url('admin-demande', ['id' => $r->getIdDemande()]) ?>"><?= e((string) $r->getDemandeTitre()) ?></a></td>
                      <td style="white-space:pre-line;"><?= e($r->getMessage()) ?></td>
                      <td><span class="admin-badge admin-badge--<?= $repBadge[$r->getStatut()] ?? 'muted' ?>"><?= e(ReponseModel::STATUTS[$r->getStatut()] ?? '') ?></span></td>
                      <td><?= e(dateFr($r->getDateReponse(), true)) ?></td>
                    </tr>
<?php endforeach; ?>
                  </tbody>
                </table>
              </div>
<?php endif; ?>
            </div>
          </section>

          <aside class="admin-card">
            <div class="admin-card__body admin-aside-note">
              <dl>
                <div><dt>État</dt><dd><span class="admin-badge admin-badge--<?= $installation->isDisponible() ? 'ok' : 'muted' ?>"><?= $installation->isDisponible() ? 'Disponible' : 'Indisponible' ?></span></dd></div>
                <div><dt>Propriétaire</dt><dd><?= e($installation->getProprietairePrenom() . ' ' . $installation->getProprietaireNom()) ?><br><?= e((string) $installation->getProprietaireEmail()) ?></dd></div>
                <div><dt>Adresse</dt><dd><?= e($installation->getAdresse()) ?><br><?= e((string) $installation->getNomZone()) ?></dd></div>
                <div><dt>Puissance</dt><dd><?= e($nb::formatNombre($installation->getPuissanceKwc())) ?> kWc</dd></div>
                <div><dt>Batterie</dt><dd><?= $installation->getCapaciteBatterieKwh() === null ? 'Aucune' : e($nb::formatNombre($installation->getCapaciteBatterieKwh())) . ' kWh' ?></dd></div>
                <div><dt>Places de recharge</dt><dd><?= $installation->getPlacesRecharge() ?></dd></div>
                <div><dt>Déclarée le</dt><dd><?= e(dateFr($installation->getDateCreation(), true)) ?></dd></div>
              </dl>
            </div>
          </aside>
        </div>
<?php
$content     = ob_get_clean();
$title       = 'Installation #' . $id . ' — WASLA Admin';
$currentPage = 'admin-installation';
require __DIR__ . '/../../layout.php';
