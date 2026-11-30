<?php
/**
 * Vue « Personnes prioritaires » — Back Office (super admin) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : VUE (affichage). La route 'admin-prioritaires' a déjà vérifié le rôle admin
 * (requireRole) et chargé les données avec PersonnePrioritaireController::getAll($filters).
 *
 * CONFIDENTIALITÉ : dans cette LISTE, le nom et le téléphone sont masqués (masquerNom / masquerTelephone) ;
 * ils ne sont affichés en entier que sur la fiche d'une déclaration.
 *
 * Variables reçues : $personnes (PersonnePrioritaireModel[]), $countByStatut, $filters, $gouvernorats.
 */
$statutBadge = ['en_attente' => 'warn', 'verifiee' => 'info', 'en_cours' => 'info', 'resolue' => 'ok'];
$prioBadge = ['critique' => 'danger', 'elevee' => 'warn', 'moderee' => 'muted'];
$statutIcon = ['en_attente' => 'clock', 'verifiee' => 'shield-check', 'en_cours' => 'activity', 'resolue' => 'circle-check'];
ob_start();
?>
        <div class="admin-page-head">
          <div class="admin-page-head__title">
            <span class="admin-page-head__icon" data-icon="heart-pulse"></span>
            <div>
              <h1>Personnes prioritaires</h1>
              <p>Déclarations « Priorité santé » à vérifier et à suivre pendant les coupures</p>
            </div>
          </div>
        </div>

        <!-- Compteurs par statut : un clic filtre la liste (lien GET) -->
        <section class="admin-kpis" aria-label="Déclarations par statut">
<?php foreach (PersonnePrioritaireModel::STATUTS as $key => $label): ?>
          <a class="admin-card admin-kpi" href="<?= url('admin-prioritaires', ['statut' => $key]) ?>" style="text-decoration:none;color:inherit;">
            <span class="admin-kpi__icon" data-icon="<?= $statutIcon[$key] ?>"></span>
            <div>
              <p class="admin-kpi__label"><?= e($label) ?></p>
              <div class="admin-kpi__row"><p class="admin-kpi__value"><?= (int) $countByStatut[$key] ?></p></div>
            </div>
          </a>
<?php endforeach; ?>
        </section>

        <section class="admin-card">
          <!-- Formulaire de FILTRES en GET : il ne modifie rien, donc ni POST ni jeton CSRF -->
          <form class="admin-toolbar" method="get" action="index.php">
            <input type="hidden" name="action" value="admin-prioritaires">
            <label class="sr-only" for="f-q">Rechercher</label>
            <input class="admin-input" id="f-q" name="q" value="<?= e($filters['q']) ?>" placeholder="Nom, prénom, quartier…" style="max-width:240px;">
            <label class="sr-only" for="f-statut">Statut</label>
            <select class="admin-select" id="f-statut" name="statut">
              <option value="">Tous les statuts</option>
<?php foreach (PersonnePrioritaireModel::STATUTS as $key => $label): ?>
              <option value="<?= e($key) ?>"<?= $filters['statut'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
            </select>
            <label class="sr-only" for="f-prio">Priorité</label>
            <select class="admin-select" id="f-prio" name="priorite">
              <option value="">Toutes les priorités</option>
<?php foreach (PersonnePrioritaireModel::PRIORITES as $key => $label): ?>
              <option value="<?= e($key) ?>"<?= $filters['priorite'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
            </select>
            <label class="sr-only" for="f-besoin">Besoin</label>
            <select class="admin-select" id="f-besoin" name="besoin">
              <option value="">Tous les besoins</option>
<?php foreach (PersonnePrioritaireModel::BESOINS as $key => $label): ?>
              <option value="<?= e($key) ?>"<?= $filters['besoin'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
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
            <a class="admin-btn admin-btn--outline" href="<?= url('admin-prioritaires') ?>">Réinitialiser</a>
          </form>

          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr><th>ID</th><th>Personne</th><th>Besoin</th><th>Ressource</th><th>Priorité</th><th>Zone</th><th>Téléphone</th><th>Statut</th><th>Date</th><th>Actions</th></tr>
              </thead>
              <tbody>
<?php if ($personnes === []): ?>
                <tr><td colspan="10" class="admin-empty">Aucune déclaration ne correspond à ces filtres.</td></tr>
<?php endif; ?>
<?php foreach ($personnes as $p): ?>
                <tr>
                  <td class="admin-table__id">#<?= $p->getIdPersonne() ?></td>
                  <td>
                    <a class="admin-table__main" href="<?= url('admin-prioritaire', ['id' => $p->getIdPersonne()]) ?>"><?= e(PersonnePrioritaireController::masquerNom($p->getPrenom(), $p->getNom())) ?></a><br>
                    <small><?= (int) date('Y') - $p->getAnneeNaissance() ?> ans · <?= e(PersonnePrioritaireModel::POUR_QUI[$p->getPourQui()] ?? '') ?></small>
                  </td>
                  <td><?= e(PersonnePrioritaireModel::BESOINS[$p->getBesoin()] ?? '') ?></td>
                  <td><?= e(PersonnePrioritaireModel::RESSOURCES[$p->getRessource()] ?? '') ?></td>
                  <td><span class="admin-badge admin-badge--<?= $prioBadge[$p->getPriorite()] ?? 'muted' ?>"><?= e(PersonnePrioritaireModel::PRIORITES[$p->getPriorite()] ?? '') ?></span></td>
                  <td><?= e(($p->getQuartier() ? $p->getQuartier() . ', ' : '') . $p->getNomZone()) ?></td>
                  <td><?= e(PersonnePrioritaireController::masquerTelephone($p->getTelephone())) ?></td>
                  <td><span class="admin-badge admin-badge--<?= $statutBadge[$p->getStatut()] ?? 'muted' ?>"><?= e(PersonnePrioritaireModel::STATUTS[$p->getStatut()] ?? '') ?></span></td>
                  <td><?= e(dateFr($p->getDateCreation())) ?></td>
                  <td>
                    <div class="admin-actions">
                      <a class="admin-action" href="<?= url('admin-prioritaire', ['id' => $p->getIdPersonne()]) ?>" title="Voir et vérifier" aria-label="Voir la déclaration #<?= $p->getIdPersonne() ?>"><span data-icon="eye"></span></a>
                      <form method="post" action="<?= url('admin-prioritaire-supprimer') ?>" data-confirm="Supprimer définitivement la déclaration #<?= $p->getIdPersonne() ?> ?">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= $p->getIdPersonne() ?>">
                        <button class="admin-action admin-action--danger" type="submit" title="Supprimer" aria-label="Supprimer la déclaration #<?= $p->getIdPersonne() ?>"><span data-icon="trash"></span></button>
                      </form>
                    </div>
                  </td>
                </tr>
<?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="admin-table-foot"><span><?= count($personnes) ?> déclaration(s)</span></div>
        </section>
<?php
$content     = ob_get_clean();
$title       = 'Personnes prioritaires — WASLA Admin';
$currentPage = 'admin-prioritaires';
require __DIR__ . '/../../layout.php';
