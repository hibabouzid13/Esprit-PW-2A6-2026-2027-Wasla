<?php
/**
 * Vue « Bénévoles et propriétaires solaires » — Back Office (super admin) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : VUE. Les routes 'admin-solidaires' et 'admin-solidaire-attribuer' ont vérifié le rôle admin
 * et préparé les données avec CompteSolidaireController::search().
 *
 * Variables reçues : $comptes (UserModel[]), $countByRole, $filters (role, statut, q),
 *                    $attrErrors / $attrOld (formulaire « attribuer un rôle à un citoyen »).
 */
$attrRules = CompteSolidaireController::attribuerRules();
ob_start();
?>
        <div class="admin-page-head">
          <div class="admin-page-head__title">
            <span class="admin-page-head__icon" data-icon="users"></span>
            <div>
              <h1>Bénévoles et propriétaires solaires</h1>
              <p>Ces rôles n'ont pas d'inscription publique : créez le compte ou attribuez le rôle à un citoyen existant.</p>
            </div>
          </div>
          <div class="admin-page-head__actions">
            <a class="admin-btn admin-btn--primary" href="<?= url('admin-solidaire-form') ?>"><span data-icon="plus"></span> Créer un compte</a>
          </div>
        </div>

        <section class="admin-kpis" aria-label="Comptes par rôle">
<?php foreach (CompteSolidaireController::ROLES as $key => $label): ?>
          <a class="admin-card admin-kpi" href="<?= url('admin-solidaires', ['role' => $key]) ?>" style="text-decoration:none;color:inherit;">
            <span class="admin-kpi__icon" data-icon="<?= $key === 'proprietaire' ? 'solar-panel' : 'heart' ?>"></span>
            <div><p class="admin-kpi__label"><?= e($label) ?>s</p><div class="admin-kpi__row"><p class="admin-kpi__value"><?= (int) $countByRole[$key] ?></p></div></div>
          </a>
<?php endforeach; ?>
        </section>

        <!-- Attribuer un rôle : formulaire POST (jeton CSRF) avec validation JS (data-validate) et PHP -->
        <section class="admin-card" style="margin-bottom:24px;">
          <div class="admin-card__head"><h2 class="admin-card__title"><span data-icon="user-plus"></span> Attribuer un rôle à un citoyen existant</h2></div>
          <div class="admin-card__body">
            <form class="admin-toolbar" method="post" action="<?= url('admin-solidaire-attribuer') ?>" data-validate style="align-items:flex-start;">
              <?= csrfField() ?>
              <div class="admin-field<?= isset($attrErrors['email_citoyen']) ? ' has-error' : '' ?>" style="min-width:260px;">
                <label for="a-email">E-mail du compte citoyen</label>
                <input class="admin-input" id="a-email" name="email_citoyen" autocomplete="off" value="<?= e($attrOld['email_citoyen']) ?>" data-rules="<?= e($attrRules['email_citoyen']) ?>">
                <p class="admin-field__error" data-error-for="email_citoyen"><?= e($attrErrors['email_citoyen'] ?? '') ?></p>
              </div>
              <div class="admin-field<?= isset($attrErrors['role_attribue']) ? ' has-error' : '' ?>">
                <label for="a-role">Rôle</label>
                <select class="admin-select" id="a-role" name="role_attribue" data-rules="<?= e($attrRules['role_attribue']) ?>">
                  <option value="">Choisir…</option>
<?php foreach (CompteSolidaireController::ROLES as $key => $label): ?>
                  <option value="<?= e($key) ?>"<?= $attrOld['role_attribue'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                </select>
                <p class="admin-field__error" data-error-for="role_attribue"><?= e($attrErrors['role_attribue'] ?? '') ?></p>
              </div>
              <button class="admin-btn admin-btn--primary" type="submit" style="margin-top:22px;"><span data-icon="check"></span> Attribuer</button>
            </form>
          </div>
        </section>

        <section class="admin-card">
          <form class="admin-toolbar" method="get" action="index.php">
            <input type="hidden" name="action" value="admin-solidaires">
            <label class="sr-only" for="f-q">Rechercher</label>
            <input class="admin-input" id="f-q" name="q" value="<?= e($filters['q']) ?>" placeholder="Nom, prénom, e-mail…" style="max-width:260px;">
            <label class="sr-only" for="f-role">Rôle</label>
            <select class="admin-select" id="f-role" name="role">
              <option value="">Tous les rôles</option>
<?php foreach (CompteSolidaireController::ROLES as $key => $label): ?>
              <option value="<?= e($key) ?>"<?= $filters['role'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
            </select>
            <label class="sr-only" for="f-statut">Statut</label>
            <select class="admin-select" id="f-statut" name="statut">
              <option value="">Tous les statuts</option>
              <option value="actif"<?= $filters['statut'] === 'actif' ? ' selected' : '' ?>>Actifs</option>
              <option value="suspendu"<?= $filters['statut'] === 'suspendu' ? ' selected' : '' ?>>Suspendus</option>
            </select>
            <button class="admin-btn admin-btn--primary" type="submit"><span data-icon="search"></span> Filtrer</button>
            <a class="admin-btn admin-btn--outline" href="<?= url('admin-solidaires') ?>">Réinitialiser</a>
          </form>

          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr><th>ID</th><th>Nom</th><th>Contact</th><th>Rôle</th><th>Gouvernorat</th><th>Statut</th><th>Inscrit le</th><th>Actions</th></tr>
              </thead>
              <tbody>
<?php if ($comptes === []): ?>
                <tr><td colspan="8" class="admin-empty">Aucun compte ne correspond à ces filtres.</td></tr>
<?php endif; ?>
<?php foreach ($comptes as $c): $id = $c->getIdUtilisateur(); $actif = $c->getStatutCompte() === 'actif'; ?>
                <tr>
                  <td class="admin-table__id">#<?= $id ?></td>
                  <td><a class="admin-table__main" href="<?= url('admin-solidaire-voir', ['id' => $id]) ?>"><?= e($c->getPrenom() . ' ' . $c->getNom()) ?></a></td>
                  <td><?= e($c->getEmail()) ?><br><small><?= e($c->getTelephone() ?? '—') ?></small></td>
                  <td><?= e(roleLabel($c->getRole())) ?></td>
                  <td><?= e($c->getNomZone() ?? '—') ?></td>
                  <td><span class="admin-badge admin-badge--<?= $actif ? 'ok' : 'danger' ?>"><?= $actif ? 'Actif' : 'Suspendu' ?></span></td>
                  <td><?= e(dateFr($c->getDateInscription())) ?></td>
                  <td>
                    <div class="admin-actions">
                      <a class="admin-action" href="<?= url('admin-solidaire-voir', ['id' => $id]) ?>" title="Fiche" aria-label="Fiche du compte #<?= $id ?>"><span data-icon="eye"></span></a>
                      <a class="admin-action" href="<?= url('admin-solidaire-form', ['id' => $id]) ?>" title="Modifier" aria-label="Modifier le compte #<?= $id ?>"><span data-icon="pencil"></span></a>
                      <form method="post" action="<?= url('admin-solidaire-statut') ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="statut" value="<?= $actif ? 'suspendu' : 'actif' ?>">
                        <button class="admin-action" type="submit" title="<?= $actif ? 'Suspendre' : 'Réactiver' ?>" aria-label="<?= $actif ? 'Suspendre' : 'Réactiver' ?> #<?= $id ?>"><span data-icon="<?= $actif ? 'lock' : 'check' ?>"></span></button>
                      </form>
                    </div>
                  </td>
                </tr>
<?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="admin-table-foot"><span><?= count($comptes) ?> compte(s)</span></div>
        </section>
<?php
$content     = ob_get_clean();
$title       = 'Bénévoles et propriétaires — WASLA Admin';
$currentPage = 'admin-solidaires';
require __DIR__ . '/../../layout.php';
