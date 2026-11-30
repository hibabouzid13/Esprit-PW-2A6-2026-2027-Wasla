<?php
/**
 * Vue « Créer / modifier un compte bénévole ou propriétaire » — Back Office (super admin) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : VUE. Variables reçues de la route 'admin-solidaire-form' :
 *   $compte (?UserModel, null = création), $old, $errors, $gouvernorats.
 *
 * Le rôle est une liste fermée (bénévole / propriétaire) : le contrôleur revérifie la valeur reçue
 * (règle in:benevole,proprietaire), donc modifier le HTML pour envoyer « admin » ne sert à rien.
 * Le mot de passe n'est demandé qu'à la création ; il est haché par password_hash() dans le contrôleur.
 */
$isNew = $compte === null;
$rules = CompteSolidaireController::rules($isNew);

// Petites fonctions d'affichage (pas de logique métier) pour éviter de répéter le même HTML
$adminError = fn (string $name): string => '<p class="admin-field__error" data-error-for="' . e($name) . '">' . e($errors[$name] ?? '') . '</p>';
$hasError = fn (string $name): string => isset($errors[$name]) ? ' has-error' : '';
$input = function (string $name, string $label, bool $required, string $extra = '') use ($old, $rules, $adminError, $hasError): string {
    return '<div class="admin-field' . $hasError($name) . '">'
        . '<label for="c-' . e($name) . '">' . e($label) . ($required ? ' <span class="req">*</span>' : '') . '</label>'
        . '<input class="admin-input" id="c-' . e($name) . '" name="' . e($name) . '" value="' . e($old[$name]) . '" data-rules="' . e($rules[$name]) . '"' . $extra . '>'
        . $adminError($name) . '</div>';
};
ob_start();
?>
        <div class="admin-page-head">
          <div class="admin-page-head__title">
            <span class="admin-page-head__icon" data-icon="<?= $isNew ? 'plus' : 'pencil' ?>"></span>
            <div>
              <h1><?= $isNew ? 'Créer un compte bénévole ou propriétaire' : 'Modifier le compte #' . $compte->getIdUtilisateur() ?></h1>
              <p><a href="<?= url('admin-solidaires') ?>">Bénévoles et propriétaires</a> › <?= $isNew ? 'Nouveau compte' : e($compte->getEmail()) ?></p>
            </div>
          </div>
        </div>

        <div class="admin-form-layout">
          <section class="admin-card">
            <div class="admin-card__body">
<?php if (isset($errors['form'])): ?>
              <p class="admin-flash admin-flash--error"><?= e($errors['form']) ?></p>
<?php endif; ?>
              <form class="admin-form" method="post" action="<?= url('admin-solidaire-form', $isNew ? [] : ['id' => $compte->getIdUtilisateur()]) ?>" data-validate>
                <?= csrfField() ?>
                <div class="admin-field<?= $hasError('role') ?>">
                  <label for="c-role">Rôle <span class="req">*</span></label>
                  <select class="admin-select" id="c-role" name="role" data-rules="<?= e($rules['role']) ?>">
                    <option value="">Choisir…</option>
<?php foreach (CompteSolidaireController::ROLES as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= $old['role'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                  </select>
                  <?= $adminError('role') ?>
                </div>
                <?= $input('prenom', 'Prénom', true) ?>
                <?= $input('nom', 'Nom', true) ?>
                <?= $input('email', 'Adresse e-mail', true, ' autocomplete="off"') ?>
                <?= $input('telephone', 'Téléphone', false, ' inputmode="tel" placeholder="22 123 456"') ?>
                <div class="admin-field<?= $hasError('id_zone') ?>">
                  <label for="c-id_zone">Gouvernorat <span class="req">*</span></label>
                  <select class="admin-select" id="c-id_zone" name="id_zone" data-rules="<?= e($rules['id_zone']) ?>">
                    <option value="">Choisir…</option>
<?php foreach ($gouvernorats as $g): ?>
                    <option value="<?= $g->getIdZone() ?>"<?= (string) $g->getIdZone() === $old['id_zone'] ? ' selected' : '' ?>><?= e($g->getNomZone()) ?></option>
<?php endforeach; ?>
                  </select>
                  <?= $adminError('id_zone') ?>
                </div>
                <?= $input('adresse', 'Adresse', false) ?>
<?php if ($isNew): ?>
                <div class="admin-field<?= $hasError('password') ?>">
                  <label for="c-pass">Mot de passe <span class="req">*</span></label>
                  <input class="admin-input" id="c-pass" name="password" type="password" autocomplete="new-password" data-rules="<?= e($rules['password']) ?>">
                  <span class="admin-field__hint">Au moins 8 caractères, dont une lettre et un chiffre.</span>
                  <?= $adminError('password') ?>
                </div>
                <div class="admin-field<?= $hasError('password_confirm') ?>">
                  <label for="c-pass2">Confirmer le mot de passe <span class="req">*</span></label>
                  <input class="admin-input" id="c-pass2" name="password_confirm" type="password" autocomplete="new-password" data-rules="<?= e($rules['password_confirm']) ?>">
                  <?= $adminError('password_confirm') ?>
                </div>
<?php endif; ?>
                <div class="admin-form__actions">
                  <a class="admin-btn admin-btn--outline" href="<?= url($isNew ? 'admin-solidaires' : 'admin-solidaire-voir', $isNew ? [] : ['id' => $compte->getIdUtilisateur()]) ?>">Annuler</a>
                  <button class="admin-btn admin-btn--primary" type="submit" data-loading="Enregistrement…"><span data-icon="check"></span> <?= $isNew ? 'Créer le compte' : 'Enregistrer' ?></button>
                </div>
              </form>
            </div>
          </section>

          <aside class="admin-card">
            <div class="admin-card__body admin-aside-note">
              <dl>
                <div><dt>Rôle</dt><dd>Bénévole ou propriétaire solaire uniquement. Un propriétaire qui a des installations garde son rôle.</dd></div>
                <div><dt>Mot de passe</dt><dd>Choisi à la création, enregistré haché (password_hash). Il n'est jamais réaffiché.</dd></div>
                <div><dt>Citoyen existant</dt><dd>Pour donner un rôle à un compte déjà inscrit, utilisez « Attribuer un rôle » dans la liste.</dd></div>
                <div><dt>Suppression</dt><dd>Impossible si le compte a des données : suspendez-le.</dd></div>
              </dl>
            </div>
          </aside>
        </div>
<?php
$content     = ob_get_clean();
$title       = ($isNew ? 'Nouveau compte' : 'Modifier un compte') . ' — WASLA Admin';
$currentPage = 'admin-solidaire-form';
require __DIR__ . '/../../layout.php';
