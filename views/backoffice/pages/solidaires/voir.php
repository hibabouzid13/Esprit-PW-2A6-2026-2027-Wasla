<?php
/**
 * Vue « Fiche d'un bénévole / propriétaire solaire » — Back Office (super admin) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : VUE. La route 'admin-solidaire-voir' a vérifié le rôle admin et chargé :
 *   $compte (UserModel), $donnees (libellé => nombre de lignes liées), $installations (InstallationSolaireModel[]).
 * Toutes les actions sont des formulaires POST avec jeton CSRF.
 */
$id = $compte->getIdUtilisateur();
$actif = $compte->getStatutCompte() === 'actif';
$nb = InstallationSolaireController::class;
ob_start();
?>
        <div class="admin-page-head">
          <div class="admin-page-head__title">
            <span class="admin-page-head__icon" data-icon="<?= $compte->getRole() === 'proprietaire' ? 'solar-panel' : 'heart' ?>"></span>
            <div>
              <h1><?= e($compte->getPrenom() . ' ' . $compte->getNom()) ?></h1>
              <p><a href="<?= url('admin-solidaires') ?>">Bénévoles et propriétaires</a> › Fiche #<?= $id ?></p>
            </div>
          </div>
          <div class="admin-page-head__actions">
            <a class="admin-btn admin-btn--outline" href="<?= url('admin-solidaire-form', ['id' => $id]) ?>"><span data-icon="pencil"></span> Modifier</a>
            <form method="post" action="<?= url('admin-solidaire-statut') ?>">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= $id ?>">
              <input type="hidden" name="statut" value="<?= $actif ? 'suspendu' : 'actif' ?>">
              <button class="admin-btn admin-btn--outline" type="submit"><span data-icon="lock"></span> <?= $actif ? 'Suspendre' : 'Réactiver' ?></button>
            </form>
            <form method="post" action="<?= url('admin-solidaire-retirer') ?>" data-confirm="Retirer le rôle « <?= e(roleLabel($compte->getRole())) ?> » ? Le compte redeviendra citoyen.">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= $id ?>">
              <button class="admin-btn admin-btn--outline" type="submit"><span data-icon="user"></span> Retirer le rôle</button>
            </form>
<?php if ($donnees === []): ?>
            <form method="post" action="<?= url('admin-solidaire-supprimer') ?>" data-confirm="Supprimer définitivement ce compte ?">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= $id ?>">
              <button class="admin-btn admin-btn--danger" type="submit"><span data-icon="trash"></span> Supprimer</button>
            </form>
<?php endif; ?>
          </div>
        </div>

        <div class="admin-form-layout">
          <section class="admin-card">
<?php if ($compte->getRole() === 'proprietaire'): ?>
            <div class="admin-card__head">
              <h2 class="admin-card__title"><span data-icon="solar-panel"></span> Installations solaires (<?= count($installations) ?>)</h2>
            </div>
            <div class="admin-table-wrap">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Adresse</th><th>Puissance</th><th>Places</th><th>État</th></tr></thead>
                <tbody>
<?php if ($installations === []): ?>
                  <tr><td colspan="5" class="admin-empty">Aucune installation déclarée.</td></tr>
<?php endif; ?>
<?php foreach ($installations as $inst): ?>
                  <tr>
                    <td class="admin-table__id">#<?= $inst->getIdInstallation() ?></td>
                    <td><a class="admin-table__main" href="<?= url('admin-installation', ['id' => $inst->getIdInstallation()]) ?>"><?= e($inst->getAdresse()) ?></a></td>
                    <td><?= e($nb::formatNombre($inst->getPuissanceKwc())) ?> kWc</td>
                    <td><?= $inst->getPlacesRecharge() ?></td>
                    <td><span class="admin-badge admin-badge--<?= $inst->isDisponible() ? 'ok' : 'muted' ?>"><?= $inst->isDisponible() ? 'Disponible' : 'Indisponible' ?></span></td>
                  </tr>
<?php endforeach; ?>
                </tbody>
              </table>
            </div>
<?php else: ?>
            <div class="admin-card__body">
              <p style="margin:0;">Un bénévole répond aux demandes d'aide du Relais de voisinage. Ses réponses sont comptées dans les données liées ci-contre.</p>
            </div>
<?php endif; ?>
          </section>

          <aside class="admin-card">
            <div class="admin-card__body admin-aside-note">
              <dl>
                <div><dt>Rôle</dt><dd><?= e(roleLabel($compte->getRole())) ?></dd></div>
                <div><dt>Contact</dt><dd><?= e($compte->getEmail()) ?><br><?= e($compte->getTelephone() ?? '—') ?></dd></div>
                <div><dt>Adresse</dt><dd><?= e(($compte->getAdresse() ? $compte->getAdresse() . ', ' : '') . ($compte->getNomZone() ?? '—')) ?></dd></div>
                <div><dt>Statut</dt><dd><span class="admin-badge admin-badge--<?= $actif ? 'ok' : 'danger' ?>"><?= $actif ? 'Actif' : 'Suspendu' ?></span></dd></div>
                <div><dt>Inscrit le</dt><dd><?= e(dateFr($compte->getDateInscription(), true)) ?></dd></div>
                <div><dt>Dernière connexion</dt><dd><?= e(dateFr($compte->getDerniereConnexion(), true)) ?></dd></div>
                <div>
                  <dt>Données liées</dt>
                  <dd>
<?php if ($donnees === []): ?>
                    Aucune : le compte peut être supprimé.
<?php else: ?>
<?php foreach ($donnees as $label => $n): ?>
                    <?= (int) $n ?> <?= e($label) ?><br>
<?php endforeach; ?>
                    <small>Suppression impossible : suspendez le compte.</small>
<?php endif; ?>
                  </dd>
                </div>
              </dl>
            </div>
          </aside>
        </div>
<?php
$content     = ob_get_clean();
$title       = 'Fiche compte — WASLA Admin';
$currentPage = 'admin-solidaire-voir';
require __DIR__ . '/../../layout.php';
