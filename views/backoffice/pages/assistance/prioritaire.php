<?php
/**
 * Vue « Fiche d'une personne prioritaire » — Back Office (super admin) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : VUE. La route 'admin-prioritaire' a vérifié le rôle admin et chargé $personne
 * (PersonnePrioritaireController::findById). C'est la SEULE page où les données sont affichées en entier.
 *
 * Deux formulaires POST (avec jeton CSRF) :
 *   - admin-prioritaire-statut    : vérifier / suivre la déclaration et confirmer la priorité ;
 *   - admin-prioritaire-supprimer : supprimer la déclaration.
 *
 * Variable reçue : $personne (PersonnePrioritaireModel).
 */
$statutBadge = ['en_attente' => 'warn', 'verifiee' => 'info', 'en_cours' => 'info', 'resolue' => 'ok'];
$prioBadge = ['critique' => 'danger', 'elevee' => 'warn', 'moderee' => 'muted'];
$id = $personne->getIdPersonne();
ob_start();
?>
        <div class="admin-page-head">
          <div class="admin-page-head__title">
            <span class="admin-page-head__icon" data-icon="heart-pulse"></span>
            <div>
              <h1>Déclaration #<?= $id ?></h1>
              <p><a href="<?= url('admin-prioritaires') ?>">Personnes prioritaires</a> › <?= e($personne->getPrenom() . ' ' . $personne->getNom()) ?></p>
            </div>
          </div>
          <div class="admin-page-head__actions">
            <form method="post" action="<?= url('admin-prioritaire-supprimer') ?>" data-confirm="Supprimer définitivement cette déclaration et ses informations de santé ?">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= $id ?>">
              <button class="admin-btn admin-btn--danger" type="submit"><span data-icon="trash"></span> Supprimer</button>
            </form>
          </div>
        </div>

        <div class="admin-form-layout">
          <section class="admin-card">
            <div class="admin-card__head">
              <h2 class="admin-card__title"><span data-icon="user"></span> <?= e($personne->getPrenom() . ' ' . $personne->getNom()) ?></h2>
              <span class="admin-badge admin-badge--<?= $statutBadge[$personne->getStatut()] ?? 'muted' ?>"><?= e(PersonnePrioritaireModel::STATUTS[$personne->getStatut()] ?? '') ?></span>
            </div>
            <div class="admin-card__body admin-aside-note">
              <dl>
                <div><dt>Déclarée</dt><dd><?= e(PersonnePrioritaireModel::POUR_QUI[$personne->getPourQui()] ?? '') ?><?= $personne->getLien() ? ' — ' . e($personne->getLien()) : '' ?></dd></div>
                <div><dt>Naissance</dt><dd><?= $personne->getAnneeNaissance() ?> (<?= (int) date('Y') - $personne->getAnneeNaissance() ?> ans)</dd></div>
                <div><dt>Téléphone</dt><dd><?= e($personne->getTelephone()) ?></dd></div>
                <div><dt>Adresse</dt><dd><?= e($personne->getAdresse()) ?><br><?= e(($personne->getQuartier() ? $personne->getQuartier() . ', ' : '') . $personne->getNomZone()) ?></dd></div>
                <div><dt>Besoin</dt><dd><?= e(PersonnePrioritaireModel::BESOINS[$personne->getBesoin()] ?? '') ?></dd></div>
                <div><dt>Ressource</dt><dd><?= e(PersonnePrioritaireModel::RESSOURCES[$personne->getRessource()] ?? '') ?></dd></div>
                <div><dt>Autonomie</dt><dd><?= $personne->getAutonomieHeures() === null ? 'Non précisée' : $personne->getAutonomieHeures() . ' h' ?></dd></div>
                <div><dt>Priorité</dt><dd><span class="admin-badge admin-badge--<?= $prioBadge[$personne->getPriorite()] ?? 'muted' ?>"><?= e(PersonnePrioritaireModel::PRIORITES[$personne->getPriorite()] ?? '') ?></span></dd></div>
                <div><dt>Contact d'urgence</dt><dd><?= $personne->getContactUrgenceNom() ? e($personne->getContactUrgenceNom() . ' · ' . $personne->getContactUrgenceTel()) : '—' ?></dd></div>
                <div><dt>Consentement</dt><dd><?= $personne->isConsentement() ? 'Donné' : 'Absent' ?></dd></div>
              </dl>
<?php if ($personne->getDescription()): ?>
              <h3 style="margin:20px 0 8px;font-size:1rem;">Situation</h3>
              <!-- e() échappe le texte saisi : une balise <script> s'affiche comme du texte, sans s'exécuter -->
              <p style="white-space:pre-line;margin:0;"><?= e($personne->getDescription()) ?></p>
<?php endif; ?>
            </div>
          </section>

          <aside class="admin-card">
            <div class="admin-card__body admin-aside-note">
              <dl>
                <div><dt>Déclarant</dt><dd><?= e($personne->getDeclarantPrenom() . ' ' . $personne->getDeclarantNom()) ?><br><?= e((string) $personne->getDeclarantEmail()) ?></dd></div>
                <div><dt>Créée le</dt><dd><?= e(dateFr($personne->getDateCreation(), true)) ?></dd></div>
              </dl>

              <!-- Vérification : statut + priorité confirmée. Le contrôleur revérifie les deux valeurs (liste blanche). -->
              <form method="post" action="<?= url('admin-prioritaire-statut') ?>" style="margin-top:20px;display:grid;gap:12px;">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <div class="admin-field">
                  <label for="pp-statut">Statut</label>
                  <select class="admin-select" id="pp-statut" name="statut">
<?php foreach (PersonnePrioritaireModel::STATUTS as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= $personne->getStatut() === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                  </select>
                </div>
                <div class="admin-field">
                  <label for="pp-priorite">Priorité confirmée</label>
                  <select class="admin-select" id="pp-priorite" name="priorite">
<?php foreach (PersonnePrioritaireModel::PRIORITES as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= $personne->getPriorite() === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                  </select>
                </div>
                <button class="admin-btn admin-btn--primary" type="submit"><span data-icon="check"></span> Enregistrer</button>
                <p style="margin:0;font-size:12px;opacity:.75;">Un changement de statut envoie une notification au déclarant (sans aucune donnée de santé).</p>
              </form>
            </div>
          </aside>
        </div>
<?php
$content     = ob_get_clean();
$title       = 'Déclaration #' . $id . ' — WASLA Admin';
$currentPage = 'admin-prioritaire';
require __DIR__ . '/../../layout.php';
