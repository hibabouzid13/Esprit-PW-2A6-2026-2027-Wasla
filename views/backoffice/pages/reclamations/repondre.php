<?php
/**
 * Vue : répondre à une réclamation — Back Office — Module 2 (Hiba).
 * Variables reçues : $reclamation (ReclamationModel, dans le périmètre du rôle, jointe à sa facture et à son citoyen),
 *                    $old (statut, reponse), $errors.
 * Une réclamation acceptée ou refusée est définitive : la page l'affiche sans formulaire.
 * Validation : validation.js (navigateur) puis ReclamationController::repondre() (PHP).
 */
ob_start();
$r = $reclamation;
$ouverte = in_array($r->getStatut(), ReclamationModel::STATUTS_OUVERTS, true);
$err = fn (string $k): string => isset($errors[$k]) ? ' has-error' : '';
$msg = fn (string $k): string => '<p class="admin-field__error" data-error-for="' . $k . '">' . e($errors[$k] ?? '') . '</p>';
$choix = ['en_cours' => 'En cours (prise en charge)', 'acceptee' => 'Acceptée', 'refusee' => 'Refusée'];
?>
        <link rel="stylesheet" href="<?= e(asset('css/factures-admin.css', 'backoffice')) ?>">
        <div class="admin-page-head bill-admin-head">
          <div>
            <nav class="admin-breadcrumb" aria-label="Fil d'Ariane">
              <a href="<?= url('dashboard') ?>">Tableau de bord</a><span>/</span><a href="<?= url('admin-reclamations') ?>">Réclamations</a><span>/</span><span>N° <?= $r->getIdReclamation() ?></span>
            </nav>
            <div class="admin-page-head__title">
              <span class="admin-page-head__icon" data-icon="file-text"></span>
              <div>
                <h1>Réclamation n° <?= $r->getIdReclamation() ?> — <?= e(ReclamationController::motifLabel($r->getMotif())) ?></h1>
                <p><?= e((string) $r->getNomCitoyen()) ?> (<?= e((string) $r->getEmailCitoyen()) ?>) · déposée le <?= e(dateFr($r->getDateCreation(), true)) ?></p>
              </div>
            </div>
          </div>
        </div>

        <div class="admin-form-layout">
          <section class="admin-card">
            <div class="admin-card__head">
              <h2 class="admin-card__title"><span data-icon="file-text"></span> Explication du citoyen</h2>
              <span class="admin-badge <?= ReclamationController::statutBadge($r->getStatut()) ?>"><?= e(ReclamationController::statutLabel($r->getStatut())) ?></span>
            </div>
            <div class="admin-card__body">
              <p><?= nl2br(e($r->getDescription())) ?></p>
              <p><strong>Montant contesté :</strong> <?= $r->getMontantConteste() !== null ? e(FactureController::formatMontant($r->getMontantConteste())) : 'non précisé' ?></p>

<?php if (!$ouverte): ?>
              <hr>
              <h3>Réponse envoyée<?= $r->getNomAgent() !== null ? ' par ' . e($r->getNomAgent()) : '' ?> le <?= e(dateFr($r->getDateTraitement(), true)) ?></h3>
              <p><?= nl2br(e((string) $r->getReponse())) ?></p>
              <p class="admin-field__hint">Cette réponse est définitive.</p>
              <div class="admin-form__actions">
                <a class="admin-btn admin-btn--outline" href="<?= url('admin-reclamations') ?>">Retour à la liste</a>
              </div>
<?php else: ?>
<?php if (!empty($errors['form'])): ?>
              <p class="admin-flash admin-flash--error" role="alert"><?= e($errors['form']) ?></p>
<?php endif; ?>
              <form class="admin-form" method="post" action="<?= url('admin-reclamation-repondre', ['id' => $r->getIdReclamation()]) ?>" data-validate>
                <?= csrfField() ?>
                <fieldset class="admin-field admin-field--full<?= $err('statut') ?>">
                  <legend>Suite donnée <span class="req" aria-hidden="true">*</span></legend>
                  <div class="admin-choices">
<?php foreach ($choix as $valeur => $libelle): ?>
                    <label class="admin-choice">
                      <input type="radio" name="statut" value="<?= $valeur ?>"<?= $old['statut'] === $valeur ? ' checked' : '' ?>
                             data-rules="required|in:en_cours,acceptee,refusee"<?= ReclamationController::messageAttrs('statut') ?>>
                      <span><?= e($libelle) ?></span>
                    </label>
<?php endforeach; ?>
                  </div>
                  <?= $msg('statut') ?>
                </fieldset>

                <div class="admin-field admin-field--full<?= $err('reponse') ?>">
                  <label for="reponse">Réponse au citoyen <span class="admin-field__optional">(obligatoire pour accepter ou refuser, 10 caractères minimum)</span></label>
                  <textarea class="admin-textarea" id="reponse" name="reponse" rows="6" data-rules="max:1000"<?= ReclamationController::messageAttrs('reponse') ?>
                            placeholder="Ex. : après vérification de l'index, votre facture sera corrigée de 60,500 TND."><?= e($old['reponse']) ?></textarea>
                  <?= $msg('reponse') ?>
                </div>

                <div class="admin-form__actions">
                  <a class="admin-btn admin-btn--outline" href="<?= url('admin-reclamations') ?>">Annuler</a>
                  <button class="admin-btn admin-btn--primary" type="submit"><span data-icon="check"></span> Enregistrer la réponse</button>
                </div>
              </form>
<?php endif; ?>
            </div>
          </section>

          <!-- La facture contestée : informations obtenues par la jointure reclamation → facture → citoyen -->
          <aside class="admin-card">
            <div class="admin-card__head">
              <h2 class="admin-card__title"><span data-icon="info"></span> Facture contestée</h2>
            </div>
            <div class="admin-card__body admin-aside-note">
              <dl>
                <div><dt>Facture</dt><dd><?= e(ReclamationController::titreFacture($r)) ?></dd></div>
                <div><dt>Abonnement</dt><dd><?= e(FactureController::formatReference($r->getFactureReference())) ?></dd></div>
                <div><dt>Montant facturé</dt><dd><?= e(FactureController::formatMontant((float) $r->getFactureMontant())) ?></dd></div>
                <div><dt>Titulaire</dt><dd><?= e((string) $r->getNomCitoyen()) ?></dd></div>
              </dl>
              <a class="admin-btn admin-btn--outline" href="<?= url('admin-facture-form', ['id' => $r->getIdFacture()]) ?>"><span data-icon="file-text"></span> Ouvrir la facture</a>
            </div>
          </aside>
        </div>
<?php
$content     = ob_get_clean();
$title       = 'Réclamation n° ' . $r->getIdReclamation() . ' — WASLA Admin';
$currentPage = 'admin-reclamations';
$pageScripts = ['js/factures-crud.js'];
require __DIR__ . '/../../layout.php';
