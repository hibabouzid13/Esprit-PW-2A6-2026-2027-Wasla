<?php
/**
 * Partiel : champs du formulaire « Priorité santé » — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : morceau de VUE (affichage uniquement), inclus par :
 *   - sante.php             (nouvelle déclaration)
 *   - prioritaire-form.php  (modification)
 * Écrire les champs une seule fois évite que les deux formulaires divergent.
 *
 * Variables attendues (créées par la route, puis la vue parente) :
 *   $errors       erreurs renvoyées par le contrôleur (champ => message)
 *   $old          valeurs à réafficher (champ => texte)
 *   $gouvernorats ZoneModel[]
 *   $rules        PersonnePrioritaireController::rules(...) : copiées dans data-rules
 *
 * Règles du projet appliquées à chaque champ :
 *   - aucune validation HTML5 (pas de required, type="number", maxlength…) : les nombres sont des champs texte ;
 *   - data-rules = les mêmes règles que le PHP (validation.js les applique dans le navigateur) ;
 *   - fieldError() = zone d'erreur, remplie par PHP après l'envoi ou par validation.js ;
 *   - e() = htmlspecialchars() sur toute valeur réaffichée (protection XSS).
 */
?>
              <fieldset class="svc-fieldset">
                <legend><span>1</span>Personne concernée</legend>
                <div class="form-grid">
                  <div class="field">
                    <label>Pour qui faites-vous cette déclaration ? *</label>
                    <div class="svc-radio-row">
<?php foreach (PersonnePrioritaireModel::POUR_QUI as $key => $label): ?>
                      <label class="svc-radio"><input type="radio" name="pour_qui" value="<?= e($key) ?>" data-rules="<?= e($rules['pour_qui']) ?>"<?= $old['pour_qui'] === $key ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
<?php endforeach; ?>
                    </div>
                    <?= fieldError($errors, 'pour_qui') ?>
                  </div>
                  <div class="form-row">
                    <div class="field">
                      <label for="pp-prenom">Prénom *</label>
                      <input class="input<?= invalidClass($errors, 'prenom') ?>" id="pp-prenom" name="prenom" autocomplete="off" value="<?= e($old['prenom']) ?>" data-rules="<?= e($rules['prenom']) ?>">
                      <?= fieldError($errors, 'prenom') ?>
                    </div>
                    <div class="field">
                      <label for="pp-nom">Nom *</label>
                      <input class="input<?= invalidClass($errors, 'nom') ?>" id="pp-nom" name="nom" autocomplete="off" value="<?= e($old['nom']) ?>" data-rules="<?= e($rules['nom']) ?>">
                      <?= fieldError($errors, 'nom') ?>
                    </div>
                  </div>
                  <div class="form-row">
                    <div class="field">
                      <label for="pp-annee">Année de naissance *</label>
                      <input class="input<?= invalidClass($errors, 'annee_naissance') ?>" id="pp-annee" name="annee_naissance" inputmode="numeric" placeholder="ex. 1952" value="<?= e($old['annee_naissance']) ?>" data-rules="<?= e($rules['annee_naissance']) ?>">
                      <?= fieldError($errors, 'annee_naissance') ?>
                    </div>
                    <!-- Affiché seulement « pour un proche » (assistance.js) ; le PHP l'exige dans ce cas -->
                    <div class="field" data-when-pour-qui="proche"<?= $old['pour_qui'] === 'proche' ? '' : ' hidden' ?>>
                      <label for="pp-lien">Votre lien avec cette personne *</label>
                      <input class="input<?= invalidClass($errors, 'lien') ?>" id="pp-lien" name="lien" placeholder="ex. Mère, voisin, aidant…" value="<?= e($old['lien']) ?>" data-rules="<?= e($rules['lien']) ?>">
                      <?= fieldError($errors, 'lien') ?>
                    </div>
                  </div>
                </div>
              </fieldset>

              <fieldset class="svc-fieldset">
                <legend><span>2</span>Coordonnées et localisation</legend>
                <div class="form-grid">
                  <div class="form-row">
                    <div class="field">
                      <label for="pp-tel">Téléphone de la personne *</label>
                      <input class="input<?= invalidClass($errors, 'telephone') ?>" id="pp-tel" name="telephone" inputmode="tel" placeholder="ex. 22 123 456" value="<?= e($old['telephone']) ?>" data-rules="<?= e($rules['telephone']) ?>">
                      <?= fieldError($errors, 'telephone') ?>
                    </div>
                    <div class="field">
                      <label for="pp-zone">Gouvernorat *</label>
                      <select class="select<?= invalidClass($errors, 'id_zone') ?>" id="pp-zone" name="id_zone" data-rules="<?= e($rules['id_zone']) ?>">
                        <option value="">Choisir…</option>
<?php foreach ($gouvernorats as $g): ?>
                        <option value="<?= $g->getIdZone() ?>"<?= (string) $g->getIdZone() === $old['id_zone'] ? ' selected' : '' ?>><?= e($g->getNomZone()) ?></option>
<?php endforeach; ?>
                      </select>
                      <?= fieldError($errors, 'id_zone') ?>
                    </div>
                  </div>
                  <div class="form-row">
                    <div class="field">
                      <label for="pp-quartier">Quartier *</label>
                      <input class="input<?= invalidClass($errors, 'quartier') ?>" id="pp-quartier" name="quartier" value="<?= e($old['quartier']) ?>" data-rules="<?= e($rules['quartier']) ?>">
                      <?= fieldError($errors, 'quartier') ?>
                    </div>
                    <div class="field">
                      <label for="pp-adresse">Adresse précise *</label>
                      <input class="input<?= invalidClass($errors, 'adresse') ?>" id="pp-adresse" name="adresse" placeholder="Rue, numéro, étage" value="<?= e($old['adresse']) ?>" data-rules="<?= e($rules['adresse']) ?>">
                      <p class="field__hint"><span class="svc-inline-icon" data-icon="lock"></span> Visible uniquement par l'administration.</p>
                      <?= fieldError($errors, 'adresse') ?>
                    </div>
                  </div>
                </div>
              </fieldset>

              <fieldset class="svc-fieldset">
                <legend><span>3</span>Besoin et priorité</legend>
                <div class="form-grid">
                  <div class="form-row">
                    <div class="field">
                      <label for="pp-besoin">Type de besoin *</label>
                      <select class="select<?= invalidClass($errors, 'besoin') ?>" id="pp-besoin" name="besoin" data-rules="<?= e($rules['besoin']) ?>">
                        <option value="">Choisir…</option>
<?php foreach (PersonnePrioritaireModel::BESOINS as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= $old['besoin'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                      </select>
                      <?= fieldError($errors, 'besoin') ?>
                    </div>
                    <div class="field">
                      <label for="pp-autonomie">Autonomie sans courant (heures) <span class="field__optional">(facultatif)</span></label>
                      <input class="input<?= invalidClass($errors, 'autonomie_heures') ?>" id="pp-autonomie" name="autonomie_heures" inputmode="numeric" placeholder="ex. 4 (0 s'il n'y a pas de batterie)" value="<?= e($old['autonomie_heures']) ?>" data-rules="<?= e($rules['autonomie_heures']) ?>">
                      <?= fieldError($errors, 'autonomie_heures') ?>
                    </div>
                  </div>
                  <div class="field">
                    <label>Ressource indispensable *</label>
                    <div class="svc-radio-row">
<?php foreach (PersonnePrioritaireModel::RESSOURCES as $key => $label): ?>
                      <label class="svc-radio"><input type="radio" name="ressource" value="<?= e($key) ?>" data-rules="<?= e($rules['ressource']) ?>"<?= $old['ressource'] === $key ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
<?php endforeach; ?>
                    </div>
                    <?= fieldError($errors, 'ressource') ?>
                  </div>
                  <div class="field">
                    <label>Degré de priorité estimé *</label>
                    <div class="svc-radio-row">
<?php foreach (PersonnePrioritaireModel::PRIORITES as $key => $label): ?>
                      <label class="svc-radio"><input type="radio" name="priorite" value="<?= e($key) ?>" data-rules="<?= e($rules['priorite']) ?>"<?= $old['priorite'] === $key ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
<?php endforeach; ?>
                    </div>
                    <p class="field__hint">La priorité sera confirmée ou ajustée par l'administrateur.</p>
                    <?= fieldError($errors, 'priorite') ?>
                  </div>
                  <div class="field">
                    <label for="pp-desc">Situation <span class="field__optional">(facultatif, 1000 caractères max.)</span></label>
                    <textarea class="textarea<?= invalidClass($errors, 'description') ?>" id="pp-desc" name="description" placeholder="Appareil utilisé, traitement, étage, que se passe-t-il en cas de coupure ?" data-rules="<?= e($rules['description']) ?>"><?= e($old['description']) ?></textarea>
                    <?= fieldError($errors, 'description') ?>
                  </div>
                </div>
              </fieldset>

              <fieldset class="svc-fieldset">
                <legend><span>4</span>Proche ou aidant à prévenir <span class="field__optional">(facultatif)</span></legend>
                <div class="form-row">
                  <div class="field">
                    <label for="pp-cu-nom">Nom du contact</label>
                    <input class="input<?= invalidClass($errors, 'contact_urgence_nom') ?>" id="pp-cu-nom" name="contact_urgence_nom" value="<?= e($old['contact_urgence_nom']) ?>" data-rules="<?= e($rules['contact_urgence_nom']) ?>">
                    <?= fieldError($errors, 'contact_urgence_nom') ?>
                  </div>
                  <div class="field">
                    <label for="pp-cu-tel">Téléphone du contact</label>
                    <input class="input<?= invalidClass($errors, 'contact_urgence_tel') ?>" id="pp-cu-tel" name="contact_urgence_tel" inputmode="tel" placeholder="ex. 98 765 432" value="<?= e($old['contact_urgence_tel']) ?>" data-rules="<?= e($rules['contact_urgence_tel']) ?>">
                    <?= fieldError($errors, 'contact_urgence_tel') ?>
                  </div>
                </div>
              </fieldset>
