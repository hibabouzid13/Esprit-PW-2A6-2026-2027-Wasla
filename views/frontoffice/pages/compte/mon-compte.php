<?php
/**
 * Vue « Mon espace » — Front Office (tout utilisateur connecté).
 * Variables reçues : $user (UserModel), $visageDisponible (table visage_utilisateur présente),
 *                    $visageActif (reconnaissance faciale activée pour ce compte),
 *                    $appareilsDisponible (tables appareil_session / connexion_qr présentes),
 *                    $devices (AppareilSessionModel[] : appareils connectés, DeviceController::listActive()).
 * La modification du profil est ajoutée par chaque module pour ses propres rôles.
 */
ob_start();
$isAdmin = AuthController::isBackOffice($user);
$appareilsDisponible = $appareilsDisponible ?? false;
$devices = $devices ?? [];
$svgOpen = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">';
$deviceIcons = [
    'ordinateur' => $svgOpen . '<rect width="20" height="14" x="2" y="3" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/></svg>',
    'mobile'     => $svgOpen . '<rect width="14" height="20" x="5" y="2" rx="2"/><path d="M12 18h.01"/></svg>',
    'tablette'   => $svgOpen . '<rect width="16" height="20" x="4" y="2" rx="2"/><path d="M12 18h.01"/></svg>',
];
?>
  <main id="main">
    <section class="page-hero">
      <div class="container">
        <nav class="breadcrumbs" aria-label="Fil d'Ariane">
          <a href="<?= url('accueil') ?>">Accueil</a>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon-dir"><path d="m9 18 6-6-6-6"/></svg>
          <span aria-current="page">Mon espace</span>
        </nav>
        <div class="page-hero__row">
          <div>
            <p class="eyebrow">Mon espace</p>
            <h1>Bonjour, <?= e($user->getPrenom()) ?></h1>
            <p>Retrouvez ici l'état du réseau dans votre gouvernorat, vos analyses et les services WASLA.</p>
          </div>
          <div class="page-hero__actions">
<?php if ($profil = profilRoute($user)): ?>
            <a class="btn btn--secondary" href="<?= url($profil) ?>"><span data-icon="user"></span> Modifier mon profil</a>
<?php endif; ?>
<?php if ($isAdmin): ?>
            <a class="btn btn--primary" href="<?= url('dashboard') ?>"><span data-icon="settings"></span> Administration</a>
<?php endif; ?>
            <form method="post" action="<?= url('deconnexion') ?>">
              <?= csrfField() ?>
              <button class="btn btn--outline" type="submit"><span data-icon="log-out"></span> Se déconnecter</button>
            </form>
          </div>
        </div>
      </div>
    </section>

    <section class="page-section">
      <div class="container account-grid">
        <aside class="card account-profile">
          <div class="account-profile__head">
            <span class="account-avatar" aria-hidden="true" data-no-i18n><?= e(initials($user)) ?></span>
            <div>
              <h2 data-no-i18n><?= e($user->getPrenom() . ' ' . $user->getNom()) ?></h2>
              <span class="chip"><?= e(roleLabel($user->getRole())) ?></span>
            </div>
          </div>
          <dl class="account-details">
            <div><dt>Adresse e-mail</dt><dd data-no-i18n><?= e($user->getEmail()) ?></dd></div>
            <div><dt>Téléphone</dt><dd><?= e($user->getTelephone() ?: '—') ?></dd></div>
            <div><dt>Gouvernorat</dt><dd><?= e($user->getNomZone() ?? '—') ?></dd></div>
            <div><dt>Adresse</dt><dd data-no-i18n><?= e($user->getAdresse() ?: '—') ?></dd></div>
            <div><dt>Membre depuis</dt><dd><?= e(dateFr($user->getDateInscription())) ?></dd></div>
            <div><dt>Dernière connexion</dt><dd><?= e(dateFr($user->getDerniereConnexion(), true)) ?></dd></div>
<?php if ($user->getNomOrganisation() !== null): ?>
            <div><dt><?= $user->getRole() === 'fournisseur' ? 'Nom commercial' : 'Entreprise' ?></dt><dd data-no-i18n><?= e($user->getNomOrganisation()) ?></dd></div>
<?php endif; ?>
<?php if ($user->getMatriculeFiscal() !== null): ?>
            <div><dt>Matricule fiscal</dt><dd data-no-i18n><?= e($user->getMatriculeFiscal()) ?></dd></div>
<?php endif; ?>
<?php if ($user->getSecteurActivite() !== null): ?>
            <div><dt>Secteur</dt><dd data-no-i18n><?= e($user->getSecteurActivite()) ?></dd></div>
<?php endif; ?>
<?php if ($user->getSpecialite() !== null): ?>
            <div><dt>Spécialité</dt><dd><?= e(specialiteLabel($user->getSpecialite())) ?></dd></div>
<?php endif; ?>
<?php if (in_array($user->getRole(), ['entreprise', 'fournisseur'], true)): ?>
            <div><dt>Compte vérifié</dt><dd><?= $user->isCompteVerifie() ? 'Oui' : "En attente de validation par l'administrateur" ?></dd></div>
<?php endif; ?>
          </dl>
        </aside>

        <div class="account-main">
          <h2 class="account-title">Accès rapides</h2>
          <div class="account-actions">
            <a class="service-card account-action" href="<?= url('carte') ?>">
              <span class="service-card__icon" data-icon="map"></span>
              <h3>Carte des réseaux</h3>
              <p>Consultez l'état de l'électricité et de l'eau<?= $user->getNomZone() ? ' à ' . e($user->getNomZone()) : '' ?> et signalez une coupure.</p>
            </a>
            <a class="service-card account-action" href="<?= url('analyses') ?>">
              <span class="service-card__icon service-card__icon--green" data-icon="chart-line"></span>
              <h3>Analyses &amp; consommation</h3>
              <p>Suivez les tendances de consommation et comparez-les à la moyenne de votre zone.</p>
            </a>
            <a class="service-card account-action" href="<?= url('alertes') ?>">
              <span class="service-card__icon service-card__icon--amber" data-icon="bell"></span>
              <h3>Alertes personnalisées</h3>
              <p>Soyez prévenu des interruptions planifiées et des incidents dans votre zone.</p>
            </a>
<?php if (serviceVisible('factures')): ?>
            <a class="service-card account-action" href="<?= url('factures') ?>">
              <span class="service-card__icon service-card__icon--navy" data-icon="file-text"></span>
              <h3>Factures</h3>
              <p>Analysez vos factures STEG et SONEDE et recevez des recommandations.</p>
            </a>
<?php endif; ?>
            <a class="service-card account-action" href="<?= url('refuges') ?>">
              <span class="service-card__icon" data-icon="home"></span>
              <h3>Zones refuge</h3>
              <p>Trouvez un lieu pour accéder à l'eau ou à l'électricité pendant une coupure.</p>
            </a>
<?php /* Module 3 (Louay) : raccourcis selon le rôle, affichés seulement si la route existe */ ?>
<?php if ($user->getRole() === 'entreprise' && routeExists('mes-refuges')): ?>
            <a class="service-card account-action" href="<?= url('mes-refuges') ?>">
              <span class="service-card__icon service-card__icon--navy" data-icon="building-2"></span>
              <h3>Mes refuge zones</h3>
              <p>Gérez vos lieux d'accueil et les réservations des citoyens.</p>
            </a>
<?php if ($user->isCompteVerifie() && routeExists('refuge-ajouter')): ?>
            <a class="service-card account-action" href="<?= url('refuge-ajouter') ?>">
              <span class="service-card__icon service-card__icon--green" data-icon="plus"></span>
              <h3>Créer une refuge zone</h3>
              <p>Proposez vos locaux comme lieu d'accueil pendant les coupures.</p>
            </a>
<?php endif; ?>
<?php endif; ?>
<?php if ($user->getRole() === 'citoyen' && routeExists('mes-reservations')): ?>
            <a class="service-card account-action" href="<?= url('mes-reservations') ?>">
              <span class="service-card__icon service-card__icon--amber" data-icon="calendar"></span>
              <h3>Mes réservations de refuge</h3>
              <p>Suivez, modifiez ou annulez vos réservations dans les refuge zones.</p>
            </a>
<?php endif; ?>
            <a class="service-card account-action" href="<?= url('sante') ?>">
              <span class="service-card__icon service-card__icon--red" data-icon="heart-pulse"></span>
              <h3>Assistance d'urgence</h3>
              <p>Demandez de l'aide à un bénévole, un fournisseur ou un propriétaire solaire.</p>
            </a>
          </div>

<?php if ($visageDisponible): ?>
          <!-- Reconnaissance faciale : assets/js/visage.js (face-api.js), VisageController -->
          <section class="card face-card" aria-labelledby="face-title" data-face="enroll"
                   data-faceapi="<?= e(asset('vendor/face-api/face-api.js')) ?>"
                   data-models="views/frontoffice/assets/vendor/face-api/model"
                   data-action="<?= e(url('visage-enregistrer')) ?>">
            <div class="face-card__head">
              <div>
                <h2 id="face-title">Connexion par reconnaissance faciale</h2>
                <p><?= $visageActif
                    ? 'Activée : vous pouvez vous connecter en regardant la caméra.'
                    : 'Connectez-vous en regardant la caméra, sans taper votre mot de passe.' ?></p>
              </div>
              <span class="chip"><?= $visageActif ? 'Activée' : 'Désactivée' ?></span>
            </div>
            <div class="face-actions">
              <button class="btn btn--primary" type="button" data-face-start><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg> <?= $visageActif ? 'Mettre à jour mon visage' : 'Activer' ?></button>
<?php if ($visageActif): ?>
              <form method="post" action="<?= url('visage-supprimer') ?>">
                <?= csrfField() ?>
                <button class="btn btn--outline" type="submit">Désactiver et effacer mon visage</button>
              </form>
<?php endif; ?>
            </div>

            <div class="face-panel" data-face-panel hidden>
              <?= csrfField() ?>
              <div class="face-video" data-face-frame><video data-face-video autoplay muted playsinline></video></div>
              <div class="face-progress" aria-hidden="true"><span data-face-progress></span></div>
              <p class="face-status" data-face-status role="status" aria-live="polite"></p>
              <div class="field">
                <label for="face-password">Confirmez avec votre mot de passe</label>
                <input class="input" id="face-password" type="password" autocomplete="current-password" data-face-password>
                <p class="field__error" data-face-error-password></p>
              </div>
              <div class="face-actions">
                <button class="btn btn--primary" type="button" data-face-save disabled>Enregistrer mon visage</button>
                <button class="btn btn--ghost" type="button" data-face-cancel>Annuler</button>
              </div>
              <p class="face-note">Aucune photo n'est enregistrée : seuls 128 nombres qui résument votre visage sont gardés. Votre mot de passe reste toujours utilisable.</p>
            </div>
          </section>
<?php endif; ?>

<?php if ($appareilsDisponible): ?>
          <!-- Appareils connectés : DeviceController ; « Connecter un nouvel appareil » = connexion par QR Code -->
          <div class="account-section-head" id="appareils">
            <h2 class="account-title">Appareils connectés</h2>
            <a class="btn btn--primary btn--sm" href="<?= url('appareils') ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" width="16" height="16"><rect width="5" height="5" x="3" y="3" rx="1"/><rect width="5" height="5" x="16" y="3" rx="1"/><rect width="5" height="5" x="3" y="16" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/></svg> Connecter un nouvel appareil</a>
          </div>
          <div class="card device-list">
<?php foreach ($devices as $device): ?>
            <div class="device-item<?= $device->isCourant() ? ' is-current' : '' ?>">
              <span class="device-item__icon" aria-hidden="true"><?= $deviceIcons[$device->getTypeAppareil()] ?? $deviceIcons['ordinateur'] ?></span>
              <div class="device-item__body">
                <p class="device-item__name">
                  <span data-no-i18n><?= e($device->getNavigateur()) ?> · <?= e($device->getSysteme()) ?></span>
<?php if ($device->isCourant()): ?>
                  <span class="device-badge">Cet appareil</span>
<?php endif; ?>
                </p>
                <p class="device-item__meta">
                  <?= e(DeviceController::typeLabel($device->getTypeAppareil())) ?> · connecté le <?= e(dateFr($device->getDateConnexion(), true)) ?>
                  <?= e(DeviceController::METHODES[$device->getMethode()] ?? '') ?>
                  · actif à <?= e(date('H:i', strtotime($device->getDerniereActivite()) ?: time())) ?>
                </p>
              </div>
<?php if (!$device->isCourant()): ?>
              <form method="post" action="<?= url('appareil-deconnecter') ?>" data-confirm="Déconnecter cet appareil ? Il devra se reconnecter.">
                <?= csrfField() ?>
                <input type="hidden" name="id_appareil" value="<?= $device->getIdAppareil() ?>">
                <button class="btn btn--outline btn--sm" type="submit">Déconnecter</button>
              </form>
<?php endif; ?>
            </div>
<?php endforeach; ?>
<?php if (count($devices) > 1): ?>
            <form class="device-list__footer" method="post" action="<?= url('appareils-deconnecter-autres') ?>" data-confirm="Déconnecter tous vos autres appareils ?">
              <?= csrfField() ?>
              <button class="btn btn--ghost btn--sm" type="submit"><span data-icon="log-out"></span> Déconnecter tous les autres appareils</button>
            </form>
<?php endif; ?>
          </div>
<?php endif; ?>
        </div>
      </div>
    </section>
  </main>
<?php
$content     = ob_get_clean();
$title       = 'Mon espace — WASLA';
$description = 'Votre espace personnel WASLA.';
$currentPage = 'mon-compte';
$pageCss     = ['pages', 'visage', 'qr'];
$pageScripts = ['js/data.js', 'js/icons.js', 'js/layout.js', 'js/pages.js', 'js/visage.js'];
require __DIR__ . '/../../layout.php';
