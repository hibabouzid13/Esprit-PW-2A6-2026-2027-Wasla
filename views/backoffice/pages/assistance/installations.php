<?php
/**
 * Vue « Installations solaires » — Back Office (super admin) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : VUE. La route 'admin-installations' a vérifié le rôle admin et chargé
 * les données avec InstallationSolaireController::getAll($filters).
 *
 * Variables reçues : $installations (InstallationSolaireModel[]), $countDispo ([1 => n, 0 => n]), $filters, $gouvernorats.
 */
$nb = InstallationSolaireController::class;
ob_start();
?>
        <div class="admin-page-head">
          <div class="admin-page-head__title">
            <span class="admin-page-head__icon" data-icon="solar-panel"></span>
            <div>
              <h1>Installations solaires</h1>
              <p>Panneaux déclarés par les propriétaires pour proposer des recharges pendant les coupures</p>
            </div>
          </div>
        </div>

        <section class="admin-kpis" aria-label="Installations par disponibilité">
          <a class="admin-card admin-kpi" href="<?= url('admin-installations') ?>" style="text-decoration:none;color:inherit;">
            <span class="admin-kpi__icon" data-icon="solar-panel"></span>
            <div><p class="admin-kpi__label">Total</p><div class="admin-kpi__row"><p class="admin-kpi__value"><?= $countDispo[1] + $countDispo[0] ?></p></div></div>
          </a>
          <a class="admin-card admin-kpi" href="<?= url('admin-installations', ['disponible' => '1']) ?>" style="text-decoration:none;color:inherit;">
            <span class="admin-kpi__icon" data-icon="circle-check"></span>
            <div><p class="admin-kpi__label">Disponibles</p><div class="admin-kpi__row"><p class="admin-kpi__value"><?= $countDispo[1] ?></p></div></div>
          </a>
          <a class="admin-card admin-kpi" href="<?= url('admin-installations', ['disponible' => '0']) ?>" style="text-decoration:none;color:inherit;">
            <span class="admin-kpi__icon" data-icon="eye-off"></span>
            <div><p class="admin-kpi__label">Indisponibles</p><div class="admin-kpi__row"><p class="admin-kpi__value"><?= $countDispo[0] ?></p></div></div>
          </a>
        </section>

        <section class="admin-card">
          <!-- Filtres en GET : lecture seule, pas de jeton CSRF nécessaire -->
          <form class="admin-toolbar" method="get" action="index.php">
            <input type="hidden" name="action" value="admin-installations">
            <label class="sr-only" for="f-q">Rechercher</label>
            <input class="admin-input" id="f-q" name="q" value="<?= e($filters['q']) ?>" placeholder="Adresse, propriétaire, e-mail…" style="max-width:260px;">
            <label class="sr-only" for="f-dispo">Disponibilité</label>
            <select class="admin-select" id="f-dispo" name="disponible">
              <option value="">Toutes</option>
<?php foreach (InstallationSolaireModel::DISPONIBILITES as $key => $label): ?>
              <option value="<?= e((string) $key) ?>"<?= $filters['disponible'] === (string) $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
            </select>
            <label class="sr-only" for="f-zone">Gouvernorat</label>
            <select class="admin-select" id="f-zone" name="id_zone">
              <option value="">Tous les gouvernorats</option>
<?php foreach ($gouvernorats as $g): ?>
              <option value="<?= $g->getIdZone() ?>"<?= (string) $g->getIdZone() === $filters['id_zone'] ? ' selected' : '' ?>><?= e($g->getNomZone()) ?></option>
<?php endforeach; ?>
            </select>
            <button class="admin-btn admin-btn--primary" type="submit"><span data-icon="search"></span> Filtrer</button>
            <a class="admin-btn admin-btn--outline" href="<?= url('admin-installations') ?>">Réinitialiser</a>
          </form>

          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr><th>ID</th><th>Adresse</th><th>Propriétaire</th><th>Zone</th><th>Puissance</th><th>Batterie</th><th>Places</th><th>Réponses</th><th>État</th><th>Actions</th></tr>
              </thead>
              <tbody>
<?php if ($installations === []): ?>
                <tr><td colspan="10" class="admin-empty">Aucune installation ne correspond à ces filtres.</td></tr>
<?php endif; ?>
<?php foreach ($installations as $inst): ?>
                <tr>
                  <td class="admin-table__id">#<?= $inst->getIdInstallation() ?></td>
                  <td><a class="admin-table__main" href="<?= url('admin-installation', ['id' => $inst->getIdInstallation()]) ?>"><?= e($inst->getAdresse()) ?></a></td>
                  <td><?= e($inst->getProprietairePrenom() . ' ' . $inst->getProprietaireNom()) ?><br><small><?= e((string) $inst->getProprietaireEmail()) ?></small></td>
                  <td><?= e((string) $inst->getNomZone()) ?></td>
                  <td><?= e($nb::formatNombre($inst->getPuissanceKwc())) ?> kWc</td>
                  <td><?= $inst->getCapaciteBatterieKwh() === null ? '—' : e($nb::formatNombre($inst->getCapaciteBatterieKwh())) . ' kWh' ?></td>
                  <td><?= $inst->getPlacesRecharge() ?></td>
                  <td><?= $inst->getNbReponses() ?></td>
                  <td><span class="admin-badge admin-badge--<?= $inst->isDisponible() ? 'ok' : 'muted' ?>"><?= $inst->isDisponible() ? 'Disponible' : 'Indisponible' ?></span></td>
                  <td>
                    <div class="admin-actions">
                      <a class="admin-action" href="<?= url('admin-installation', ['id' => $inst->getIdInstallation()]) ?>" title="Voir" aria-label="Voir l'installation #<?= $inst->getIdInstallation() ?>"><span data-icon="eye"></span></a>
                      <form method="post" action="<?= url('installation-supprimer') ?>" data-confirm="Supprimer l'installation #<?= $inst->getIdInstallation() ?> ?">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= $inst->getIdInstallation() ?>">
                        <input type="hidden" name="retour" value="admin-installations">
                        <button class="admin-action admin-action--danger" type="submit" title="Supprimer" aria-label="Supprimer l'installation #<?= $inst->getIdInstallation() ?>"><span data-icon="trash"></span></button>
                      </form>
                    </div>
                  </td>
                </tr>
<?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="admin-table-foot"><span><?= count($installations) ?> installation(s)</span></div>
        </section>
<?php
$content     = ob_get_clean();
$title       = 'Installations solaires — WASLA Admin';
$currentPage = 'admin-installations';
require __DIR__ . '/../../layout.php';
