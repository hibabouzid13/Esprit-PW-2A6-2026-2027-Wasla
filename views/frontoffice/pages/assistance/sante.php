<?php
/**
 * Vue : Service « Priorité santé » — Front Office — Module 4 (Bechir).
 *
 * RÔLE DANS LE MVC : le « V » (View). Ce fichier ne fait QU'AFFICHER des données préparées
 * par la route 'sante' (routes/module4.php) et le contrôleur PersonnePrioritaireController :
 * aucune requête SQL, aucune décision de droits ici (sauf choisir quels boutons montrer,
 * en demandant au contrôleur : $ctrl->canEdit(...)).
 *
 * Avant : démonstration JavaScript (sante.js) qui gardait les saisies dans le localStorage du navigateur.
 * Maintenant : vrai formulaire POST enregistré en base (table personne_prioritaire).
 *
 * Variables reçues de la route :
 *   $ctrl            PersonnePrioritaireController (pour canEdit / canDelete)
 *   $user            ?UserModel  — null si visiteur
 *   $canDeclare      bool        — connecté avec un rôle du Front Office
 *   $mesDeclarations PersonnePrioritaireModel[] — SES déclarations uniquement
 *   $counts          array statut => nombre (chiffres seulement, aucune donnée personnelle)
 *   $errors, $old    erreurs et valeurs du formulaire
 *   $gouvernorats    ZoneModel[]
 *
 * ob_start() commence à « capturer » le HTML au lieu de l'envoyer ; ob_get_clean() (en bas) le
 * récupère dans $content, que layout.php place entre l'en-tête et le pied de page.
 */
$rules = PersonnePrioritaireController::rules(true);
$statutBadge = ['en_attente' => 'watch', 'verifiee' => 'normal', 'en_cours' => 'outage', 'resolue' => 'nodata'];
ob_start();
?>
  <main id="main">
    <section class="page-hero">
      <div class="container">
        <nav class="breadcrumbs" aria-label="Fil d'Ariane">
          <a href="<?= url('accueil') ?>">Accueil</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <a href="<?= url('services') ?>">Services</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <span aria-current="page">Priorité santé</span>
        </nav>
        <div class="page-hero__row">
          <div>
            <p class="eyebrow">Service 06 · Besoins vitaux</p>
            <h1>Priorité santé</h1>
            <p>Signalez une personne dont la santé dépend de l'eau ou de l'électricité : elle sera identifiée en priorité lors des coupures.</p>
          </div>
          <div class="page-hero__actions">
<?php if ($canDeclare): ?>
            <button class="btn btn--outline" type="button" data-scroll-to="mes-declarations"><span data-icon="clock"></span> Mes déclarations</button>
            <button class="btn btn--primary" type="button" data-scroll-to="declarer"><span data-icon="user-plus"></span> Enregistrer une personne</button>
<?php elseif ($user === null): ?>
            <a class="btn btn--primary" href="<?= url('connexion') ?>"><span data-icon="user"></span> Se connecter pour déclarer une personne</a>
<?php endif; ?>
          </div>
        </div>
      </div>
    </section>

    <section class="page-section page-section--soft">
      <div class="container">
        <p class="svc-notice svc-notice--danger"><span data-icon="circle-alert"></span><span><strong>WASLA ne remplace pas les services d'urgence.</strong> En cas d'urgence vitale, appelez immédiatement le <a href="tel:190"><strong>190</strong></a> (SAMU) ou le <a href="tel:198"><strong>198</strong></a> (Protection civile).</span></p>

        <div class="svc-intro">
          <article class="card">
            <div class="card__body">
              <h2 class="svc-section-title">Qui peut être enregistré ?</h2>
              <p class="text-muted" style="font-size:13px;line-height:1.6;margin-bottom:16px;">Toute personne pour qui une coupure prolongée représente un danger. Vous pouvez faire la démarche pour vous-même ou pour un proche.</p>
              <div class="svc-situations">
                <div class="svc-situation"><span class="svc-icon svc-icon--sm" data-icon="activity"></span><span><strong>Dialyse à domicile</strong>Besoin d'eau et d'électricité pendant les séances.</span></div>
                <div class="svc-situation"><span class="svc-icon svc-icon--sm" data-icon="wind"></span><span><strong>Oxygénothérapie</strong>Concentrateur d'oxygène électrique.</span></div>
                <div class="svc-situation"><span class="svc-icon svc-icon--sm" data-icon="heart-pulse"></span><span><strong>Appareil vital</strong>Respirateur, pompe, aspirateur de mucosités.</span></div>
                <div class="svc-situation"><span class="svc-icon svc-icon--sm" data-icon="pill"></span><span><strong>Médicaments au froid</strong>Insuline, vaccins, traitements thermosensibles.</span></div>
                <div class="svc-situation"><span class="svc-icon svc-icon--sm" data-icon="accessibility"></span><span><strong>Mobilité réduite</strong>Étage élevé, ascenseur indispensable.</span></div>
                <div class="svc-situation"><span class="svc-icon svc-icon--sm" data-icon="heart"></span><span><strong>Autre besoin vital</strong>Nourrisson, personne âgée isolée…</span></div>
              </div>
            </div>
          </article>
          <article class="card">
            <div class="card__body">
              <h2 class="svc-section-title">Vos données sont protégées</h2>
              <ul class="svc-bullets">
                <li><span data-icon="lock"></span>Les informations de santé ne sont jamais affichées publiquement : seuls vous et l'administration y avez accès.</li>
                <li><span data-icon="shield-check"></span>Chaque déclaration est vérifiée par l'administrateur avant d'être prise en compte.</li>
                <li><span data-icon="eye-off"></span>Dans les listes de l'administration, le nom et le téléphone sont partiellement masqués.</li>
                <li><span data-icon="trash"></span>Vous pouvez modifier ou supprimer une déclaration à tout moment.</li>
              </ul>
            </div>
          </article>
        </div>

        <!-- Compteurs : uniquement des chiffres lus en base, aucune donnée personnelle -->
        <div class="summary-grid">
          <div class="summary-card"><span class="summary-card__icon" data-icon="users"></span><div><p class="summary-card__value"><?= array_sum($counts) ?></p><p class="summary-card__label">Personnes enregistrées</p></div></div>
          <div class="summary-card"><span class="summary-card__icon summary-card__icon--gray" data-icon="clock"></span><div><p class="summary-card__value"><?= (int) $counts['en_attente'] ?></p><p class="summary-card__label">En attente de vérification</p></div></div>
          <div class="summary-card"><span class="summary-card__icon summary-card__icon--amber" data-icon="activity"></span><div><p class="summary-card__value"><?= (int) $counts['en_cours'] ?></p><p class="summary-card__label">En cours de traitement</p></div></div>
          <div class="summary-card"><span class="summary-card__icon summary-card__icon--green" data-icon="circle-check"></span><div><p class="summary-card__value"><?= (int) $counts['resolue'] ?></p><p class="summary-card__label">Résolues</p></div></div>
        </div>

<?php if ($canDeclare): ?>
        <!-- MES DÉCLARATIONS : la route n'a chargé QUE celles de l'utilisateur connecté (getMine) -->
        <article class="card" id="mes-declarations" style="margin-bottom:24px;">
          <div class="card__header">
            <div>
              <h2 class="card__title">Mes déclarations</h2>
              <p class="svc-card-sub">Suivi des personnes que vous avez enregistrées</p>
            </div>
            <span class="status-badge status-badge--normal"><?= count($mesDeclarations) ?></span>
          </div>
          <div class="svc-list">
<?php if ($mesDeclarations === []): ?>
            <p class="asst-muted" style="padding:16px;">Vous n'avez encore enregistré aucune personne.</p>
<?php endif; ?>
<?php foreach ($mesDeclarations as $p): ?>
            <div class="svc-item asst-item" id="personne-<?= $p->getIdPersonne() ?>">
              <span class="svc-item__body">
                <span class="svc-item__top">
                  <span class="svc-item__title" data-no-i18n><?= e($p->getPrenom() . ' ' . $p->getNom()) ?></span>
                  <span class="status-badge status-badge--<?= $statutBadge[$p->getStatut()] ?? 'nodata' ?>"><?= e(PersonnePrioritaireModel::STATUTS[$p->getStatut()] ?? '') ?></span>
                </span>
                <span class="svc-meta" style="margin-top:4px;">
                  <span><?= e(PersonnePrioritaireModel::BESOINS[$p->getBesoin()] ?? '') ?></span>
                  <span>Priorité : <?= e(PersonnePrioritaireModel::PRIORITES[$p->getPriorite()] ?? '') ?></span>
                  <span data-no-i18n><?= e(($p->getQuartier() ? $p->getQuartier() . ', ' : '') . $p->getNomZone()) ?></span>
                  <span><span data-icon="calendar"></span><?= e(dateFr($p->getDateCreation())) ?></span>
                </span>
                <span class="svc-actions">
<?php if ($ctrl->canEdit($p, $user)): ?>
                  <a class="svc-icon-btn" href="<?= url('sante-modifier', ['id' => $p->getIdPersonne()]) ?>"><span data-icon="pencil"></span>Modifier</a>
<?php endif; ?>
<?php if ($ctrl->canDelete($p, $user)): ?>
                  <!-- Suppression = formulaire POST + jeton CSRF + confirmation (jamais un simple lien) -->
                  <form method="post" action="<?= url('sante-supprimer') ?>" data-confirm="Supprimer la déclaration de <?= e($p->getPrenom()) ?> et ses informations de santé ?">
                    <?= csrfField() ?>
                    <input type="hidden" name="id" value="<?= $p->getIdPersonne() ?>">
                    <button class="svc-icon-btn svc-icon-btn--danger" type="submit"><span data-icon="trash"></span>Supprimer</button>
                  </form>
<?php endif; ?>
                </span>
              </span>
            </div>
<?php endforeach; ?>
          </div>
        </article>

        <!-- NOUVELLE DÉCLARATION : formulaire POST vers index.php?action=sante -->
        <article class="card" id="declarer">
          <div class="card__header">
            <div>
              <h2 class="card__title">Enregistrer une personne prioritaire</h2>
              <p class="svc-card-sub">Les champs marqués * sont obligatoires. Comptez environ 3 minutes.</p>
            </div>
          </div>
          <!-- data-validate : validation.js contrôle les data-rules avant l'envoi ; le PHP revérifie tout -->
          <form class="card__body" method="post" action="<?= url('sante', [], 'declarer') ?>" data-validate data-pour-qui-form>
            <?= csrfField() ?>
<?php if (isset($errors['form'])): ?>
            <p class="flash flash--error"><?= e($errors['form']) ?></p>
<?php endif; ?>
<?php require __DIR__ . '/_champs-prioritaire.php'; ?>
            <div class="field">
              <label class="checkbox"><input type="checkbox" name="consentement" value="1" data-rules="<?= e($rules['consentement']) ?>"<?= $old['consentement'] !== '' ? ' checked' : '' ?>> J'accepte que ces informations, y compris de santé, soient enregistrées et consultées par l'administration de WASLA pour organiser l'aide pendant les coupures. *</label>
              <?= fieldError($errors, 'consentement') ?>
            </div>
            <div class="svc-actions" style="justify-content:flex-end;">
              <button class="btn btn--primary" type="submit" data-loading="Enregistrement…"><span data-icon="check"></span>Enregistrer la déclaration</button>
            </div>
          </form>
        </article>
<?php elseif ($user === null): ?>
        <article class="card">
          <div class="card__body">
            <p class="asst-muted" style="margin:0;"><a class="text-link" href="<?= url('connexion') ?>">Connectez-vous</a> ou <a class="text-link" href="<?= url('inscription') ?>">créez un compte</a> pour enregistrer une personne et suivre vos déclarations.</p>
          </div>
        </article>
<?php else: ?>
        <!-- Admin, STEG, SONEDE : pas de déclaration personnelle ; l'admin gère les déclarations dans le Back Office -->
        <article class="card">
          <div class="card__body">
            <p class="asst-muted" style="margin:0;">Les comptes d'administration ne déclarent pas de personne prioritaire.<?php if ($user->getRole() === 'admin'): ?> Gérez les déclarations dans le <a class="text-link" href="<?= url('admin-prioritaires') ?>">Back Office</a>.<?php endif; ?></p>
          </div>
        </article>
<?php endif; ?>
      </div>
    </section>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Priorité santé — WASLA';
$description = 'Signalez une personne dont la santé dépend de l\'eau ou de l\'électricité pour qu\'elle soit prise en compte en priorité lors des coupures.';
$currentPage = 'sante';
$pageCss     = ['pages', 'services', 'assistance'];
// sante.js et demo-data.js (démonstration localStorage) ne sont plus chargés : tout passe par PHP/MySQL
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/services/core.js', 'js/services/assistance.js'];
require __DIR__ . '/../../layout.php';
