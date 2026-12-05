<?php
/**
 * Vue : contester une facture (ajout) / modifier une réclamation — Front Office — Module 2 (Hiba).
 * Variables reçues :
 *   $reclamation (ReclamationModel|null : null = ajout)
 *   $factures    (ajout) id_facture => ['facture' => FactureModel, 'ouvertes' => int] : factures du citoyen
 *   $old         valeurs du formulaire, $errors (champ => message)
 * Aucune validation HTML5 : data-rules (validation.js) + reclamations.js (montant ≤ montant de la facture),
 * puis les mêmes contrôles en PHP (ReclamationController::create / update).
 */
require_once __DIR__ . '/../factures/partials/ui.php';
ob_start();
$edition = $reclamation !== null;
$action = $edition ? url('reclamation-modifier', ['id' => $reclamation->getIdReclamation()]) : url('reclamation-ajouter');
$retour = $edition
    ? url('reclamation-voir', ['id' => $reclamation->getIdReclamation()])
    : ($old['id_facture'] !== '' ? url('facture-voir', ['id' => $old['id_facture']]) : url('mes-reclamations'));
$err = fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : '';
// Montant de la facture choisie (limite du montant contesté, affichée sous le champ)
$montantMax = $edition ? $reclamation->getFactureMontant() : null;
if (!$edition && $old['id_facture'] !== '' && isset($factures[(int) $old['id_facture']])) {
    $montantMax = $factures[(int) $old['id_facture']]['facture']->getMontant();
}
$fmt = fn (?float $m): string => $m === null ? '' : number_format($m, 3, ',', ' ');
?>
  <main id="main" class="bill-ui">
<?php require __DIR__ . '/../factures/partials/sprite.php'; ?>
    <div class="container">
      <nav class="breadcrumbs" aria-label="Fil d'Ariane">
        <a href="<?= url('mon-compte') ?>">Mon espace</a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <a href="<?= url('mes-reclamations') ?>">Mes réclamations</a>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
        <span aria-current="page"><?= $edition ? 'Modifier' : 'Contester une facture' ?></span>
      </nav>

      <header class="bill-head">
        <div>
          <p class="bill-eyebrow">Mes réclamations · <?= $edition ? 'Modifier' : 'Nouvelle réclamation' ?></p>
          <h1><?= $edition ? 'Modifier ma réclamation' : 'Contester une facture' ?></h1>
          <p><?= $edition
              ? 'Vous pouvez la modifier tant que l\'agent ne l\'a pas prise en charge.'
              : 'Expliquez ce qui ne va pas : l\'agent STEG ou SONEDE étudie votre réclamation et vous répond ici.' ?></p>
        </div>
      </header>

<?php if (!$edition && $factures === []): ?>
      <article class="bill-empty bill-glass">
        <svg aria-hidden="true" focusable="false"><use href="#bill-wasel"/></svg>
        <h2>Aucune facture à contester</h2>
        <p>Une réclamation porte toujours sur une facture : ajoutez d'abord votre facture STEG ou SONEDE.</p>
        <a class="bill-btn bill-btn--glow" href="<?= url('facture-ajouter') ?>"><span data-icon="plus"></span>Ajouter une facture</a>
      </article>
<?php else: ?>
      <form class="bill-wizard bill-wizard--full bill-glass" method="post" action="<?= $action ?>" data-validate data-reclamation-form>
        <?= csrfField() ?>
<?php if ($errors !== []): ?>
        <div class="form-alert form-alert--error" role="alert"><?= e($errors['form'] ?? 'Veuillez corriger les champs indiqués.') ?></div>
<?php endif; ?>

        <fieldset class="bill-step">
          <legend>Facture concernée</legend>
<?php if ($edition): ?>
          <!-- La facture contestée ne change pas en modification (lien de la jointure) -->
          <div class="bill-row bill-glass">
            <?= billLogo((string) $reclamation->getFactureType(), 'md') ?>
            <div data-no-i18n>
              <p class="bill-row__title"><?= e(ReclamationController::titreFacture($reclamation)) ?></p>
              <p class="bill-row__sub">Abonnement <?= e(FactureController::formatReference($reclamation->getFactureReference())) ?> · <?= e(FactureController::formatMontant((float) $reclamation->getFactureMontant())) ?></p>
            </div>
          </div>
<?php else: ?>
          <div class="field">
            <label for="rc-facture">Facture que vous contestez</label>
            <select class="select<?= $err('id_facture') ?>" id="rc-facture" name="id_facture"
                    data-rules="required|int"<?= ReclamationController::messageAttrs('id_facture') ?>>
              <option value="">— Choisir une facture —</option>
<?php foreach ($factures as $idF => ['facture' => $f, 'ouvertes' => $ouvertes]): ?>
              <option value="<?= $idF ?>" data-montant="<?= e(number_format($f->getMontant(), 3, '.', '')) ?>"<?= $old['id_facture'] === (string) $idF ? ' selected' : '' ?>>
                <?= e(FactureController::titre($f) . ' · ' . FactureController::formatMontant($f->getMontant()) . ($ouvertes > 0 ? ' · réclamation déjà en cours' : '')) ?>
              </option>
<?php endforeach; ?>
            </select>
            <p class="field__hint">Seules vos factures sont proposées. Une seule réclamation peut être en cours par facture.</p>
            <?= fieldError($errors, 'id_facture') ?>
          </div>
<?php endif; ?>
        </fieldset>

        <fieldset class="bill-step">
          <legend>Motif</legend>
          <div class="bill-pills">
<?php foreach (ReclamationController::MOTIF_LABELS as $valeur => $libelle): ?>
            <label class="bill-pill"><input type="radio" name="motif" value="<?= e($valeur) ?>"<?= $old['motif'] === $valeur ? ' checked' : '' ?><?= $err('motif') !== '' ? ' class="is-invalid"' : '' ?>
                   data-rules="required|in:<?= e(implode(',', ReclamationModel::MOTIFS)) ?>"<?= ReclamationController::messageAttrs('motif') ?>><span><?= e($libelle) ?></span></label>
<?php endforeach; ?>
          </div>
          <?= fieldError($errors, 'motif') ?>
        </fieldset>

        <fieldset class="bill-step">
          <legend>Détails</legend>
          <div class="field">
            <label for="rc-montant">Montant contesté (TND) <span class="bill-optional">— facultatif</span></label>
            <input class="input<?= $err('montant_conteste') ?>" id="rc-montant" name="montant_conteste" type="text" inputmode="decimal" autocomplete="off"
                   placeholder="ex. 60,500" value="<?= e($old['montant_conteste']) ?>"
                   data-rules="decimal|positive" data-montant-max="<?= $montantMax !== null ? e(number_format($montantMax, 3, '.', '')) : '' ?>"
                   data-max-template="<?= e(ReclamationController::MESSAGES['montant_conteste']['max-montant']) ?>"
                   <?= ReclamationController::messageAttrs('montant_conteste', ['{max}' => $fmt($montantMax)]) ?>
                   aria-describedby="rc-montant-hint">
            <p class="field__hint" id="rc-montant-hint" data-montant-hint>La partie de la facture que vous jugez incorrecte<?= $montantMax !== null ? ' (au plus ' . e($fmt($montantMax)) . ' TND).' : '.' ?></p>
            <?= fieldError($errors, 'montant_conteste') ?>
          </div>
          <div class="field">
            <label for="rc-description">Expliquez votre réclamation</label>
            <textarea class="textarea<?= $err('description') ?>" id="rc-description" name="description" rows="6"
                      placeholder="Ex. : ma consommation a doublé alors que j'étais absent en août. L'index relevé ne correspond pas à mon compteur."
                      data-rules="required|min:20|max:1000" data-count-max="1000"<?= ReclamationController::messageAttrs('description') ?>
                      aria-describedby="rc-description-hint"><?= e($old['description']) ?></textarea>
            <p class="field__hint" id="rc-description-hint">20 à 1000 caractères · <span data-count-for="rc-description"><?= mb_strlen($old['description']) ?></span> / 1000</p>
            <?= fieldError($errors, 'description') ?>
          </div>
        </fieldset>

        <div class="bill-wizard__foot">
          <a class="bill-btn bill-btn--glass" href="<?= $retour ?>">Annuler</a>
          <span class="bill-wizard__end">
            <button class="bill-btn bill-btn--glow" type="submit" data-loading="Envoi…"><span data-icon="check"></span><?= $edition ? 'Enregistrer les modifications' : 'Envoyer la réclamation' ?></button>
          </span>
        </div>
      </form>
<?php endif; ?>
    </div>
  </main>
<?php
$content     = ob_get_clean();
$title       = ($edition ? 'Modifier une réclamation' : 'Contester une facture') . ' — WASLA';
$description = 'Réclamation sur une facture STEG / SONEDE.';
$currentPage = 'mes-factures';
$pageCss     = ['pages', 'services', 'factures'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/pages.js', 'js/services/reclamations.js'];
require __DIR__ . '/../../layout.php';
