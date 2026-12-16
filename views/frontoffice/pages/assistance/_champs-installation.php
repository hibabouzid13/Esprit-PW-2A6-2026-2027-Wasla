<?php
/**
 * Partiel : champs d'une installation solaire (ajout et modification) — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : morceau de VUE, inclus par installations.php (ajout) et installation-form.php (modification).
 * Variables attendues : $errors, $old, $gouvernorats, $rules (InstallationSolaireController::rules()).
 *
 * Les nombres sont saisis dans des champs TEXTE (pas de type="number", règle du projet) ;
 * la règle « decimal » accepte la virgule (6,5) et le contrôleur la convertit en point.
 * Le propriétaire n'est PAS un champ : le contrôleur le prend dans la session.
 */
?>
            <div class="form-row">
              <div class="field">
                <label for="is-zone">Gouvernorat *</label>
                <select class="select<?= invalidClass($errors, 'id_zone') ?>" id="is-zone" name="id_zone" data-rules="<?= e($rules['id_zone']) ?>">
                  <option value="">Choisir…</option>
<?php foreach ($gouvernorats as $g): ?>
                  <option value="<?= $g->getIdZone() ?>"<?= (string) $g->getIdZone() === $old['id_zone'] ? ' selected' : '' ?>><?= e($g->getNomZone()) ?></option>
<?php endforeach; ?>
                </select>
                <?= fieldError($errors, 'id_zone') ?>
              </div>
              <div class="field">
                <label for="is-adresse">Adresse *</label>
                <input class="input<?= invalidClass($errors, 'adresse') ?>" id="is-adresse" name="adresse" placeholder="ex. Cité Ennasr 2, Ariana" value="<?= e($old['adresse']) ?>" data-rules="<?= e($rules['adresse']) ?>">
                <p class="field__hint"><span class="svc-inline-icon" data-icon="lock"></span> Montrée seulement à la personne à qui vous proposez une recharge.</p>
                <?= fieldError($errors, 'adresse') ?>
              </div>
            </div>
            <div class="form-row">
              <div class="field">
                <label for="is-kwc">Puissance des panneaux (kWc) *</label>
                <input class="input<?= invalidClass($errors, 'puissance_kwc') ?>" id="is-kwc" name="puissance_kwc" inputmode="decimal" placeholder="ex. 6,5" value="<?= e($old['puissance_kwc']) ?>" data-rules="<?= e($rules['puissance_kwc']) ?>">
                <?= fieldError($errors, 'puissance_kwc') ?>
              </div>
              <div class="field">
                <label for="is-kwh">Batterie (kWh) <span class="field__optional">(facultatif)</span></label>
                <input class="input<?= invalidClass($errors, 'capacite_batterie_kwh') ?>" id="is-kwh" name="capacite_batterie_kwh" inputmode="decimal" placeholder="ex. 10" value="<?= e($old['capacite_batterie_kwh']) ?>" data-rules="<?= e($rules['capacite_batterie_kwh']) ?>">
                <?= fieldError($errors, 'capacite_batterie_kwh') ?>
              </div>
            </div>
            <div class="form-row">
              <div class="field">
                <label for="is-places">Places de recharge simultanées *</label>
                <input class="input<?= invalidClass($errors, 'places_recharge') ?>" id="is-places" name="places_recharge" inputmode="numeric" placeholder="1 à 20" value="<?= e($old['places_recharge']) ?>" data-rules="<?= e($rules['places_recharge']) ?>">
                <?= fieldError($errors, 'places_recharge') ?>
              </div>
              <div class="field" style="align-self:end;">
                <label class="checkbox"><input type="checkbox" name="disponible" value="1"<?= $old['disponible'] === '1' ? ' checked' : '' ?>> Disponible pour proposer des recharges</label>
              </div>
            </div>
