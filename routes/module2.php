<?php
/**
 * routes/module2.php — Module 2 : Analyse des factures & consommation (Hiba)
 *
 * Seul Hiba modifie ce fichier (dans la branche module2-factures).
 * Ajoutez une entrée par action. Exemple :
 *
 *   'factures' => function (): void {
 *       AuthController::requireRole(['citoyen']);  // contrôle d'accès côté serveur
 *       $items = (new FactureController())->getByUser();  // le contrôleur fait le SQL
 *       require __DIR__ . '/../views/frontoffice/pages/factures/liste.php';  // la vue affiche
 *   },
 *
 * Règles :
 *   - pages Back Office : clé qui commence par « admin- » + requireRole(...)
 *   - formulaire POST : la vue contient <?= csrfField() ?> (index.php vérifie le jeton)
 *   - clés uniques dans tout le projet (index.php signale les doublons)
 */

declare(strict_types=1);

return [
    // Page « Analyses & tendances » de la consommation
    'analyses' => function (): void {
        require __DIR__ . '/../views/frontoffice/pages/factures/analyses.php';
    },
    // Service « Factures & IA » : graphiques, analyse et assistant calculés sur les
    // factures du citoyen connecté (base de données uniquement, aucune donnée de démonstration)
    'factures' => function (): void {
        AuthController::requireRole(['citoyen']);
        $user = AuthController::currentUser();
        $factures = (new FactureController())->search(FactureController::scopeFor($user), FactureController::cleanFilters([]));
        // Chaque facture porte aussi le lien vers SES réclamations et leur nombre (bouton « Mes réclamations (N) »)
        $nbReclamations = (new ReclamationController())->compterParFactures(FactureController::scopeFor($user));
        $bills = array_map(fn (FactureModel $f) => FactureController::pourJs($f) + [
            'nbReclamations'  => $nbReclamations[$f->getIdFacture()] ?? 0,
            'urlReclamations' => url('facture-reclamations', ['id' => $f->getIdFacture()]),
        ], $factures);
        $old = FactureController::emptyForm();
        $toast = FactureController::prendreToast();
        require __DIR__ . '/../views/frontoffice/pages/factures/factures-ia.php';
    },

    // Ajout depuis la fenêtre « Ajouter une facture » de Factures & IA (fetch, réponse JSON).
    // Même contrôle que facture-ajouter : FactureController::create() ; jeton CSRF vérifié par index.php.
    'facture-ajouter-json' => function (): void {
        AuthController::requireRole(['citoyen']);
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['ok' => false, 'errors' => ['form' => 'Méthode non autorisée.']], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $user = AuthController::currentUser();
        $errors = (new FactureController())->create($_POST, $user->getIdUtilisateur(), FactureController::scopeFor($user));
        if ($errors === []) {
            FactureController::annoncer(FactureController::TOAST_AJOUT);   // bulle affichée sur la page suivante
            echo json_encode(['ok' => true, 'redirect' => url('factures', ['onglet' => 'bills'])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            // 200 + ok:false : erreurs de saisie normales (affichées sous les champs par factures.js)
            echo json_encode(['ok' => false, 'errors' => $errors], JSON_UNESCAPED_UNICODE);
        }
        exit;
    },

    // Wasel, le chatbot de Factures & IA (fetch, réponse JSON) : WaselController appelle Google Gemini
    // côté serveur avec les factures du citoyen connecté. Jeton CSRF vérifié par index.php.
    'wasel-chat' => function (): void {
        AuthController::requireRole(['citoyen']);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['ok' => false, 'error' => 'Méthode non autorisée.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $reponse = (new WaselController())->repondre(AuthController::currentUser(), $_POST['message'] ?? '', $_POST['history'] ?? '[]');
        echo json_encode($reponse, JSON_UNESCAPED_UNICODE);
        exit;
    },

    // =================================================================
    // CRUD FACTURE — Front Office (le citoyen gère SES factures)
    // =================================================================

    // Liste + recherche / filtres / tri
    'mes-factures' => function (): void {
        AuthController::requireRole(['citoyen']);
        $user = AuthController::currentUser();
        $scope = FactureController::scopeFor($user);
        $ctrl = new FactureController();
        $filters = FactureController::cleanFilters($_GET);
        $factures = $ctrl->search($scope, $filters);
        $summary = $ctrl->summary($scope);
        $toast = FactureController::prendreToast();
        // 2e entité : nombre de réclamations de chaque facture (bouton « Mes réclamations (N) » de chaque ligne)
        $nbReclamations = (new ReclamationController())->compterParFactures($scope);
        require __DIR__ . '/../views/frontoffice/pages/factures/mes-factures.php';
    },

    // Lecture de la PHOTO d'une facture (Gemini Vision) pour pré-remplir le formulaire d'ajout (fetch, JSON).
    // Rien n'est enregistré : le citoyen vérifie puis valide le formulaire. Jeton CSRF vérifié par index.php.
    'facture-lire-photo' => function (): void {
        AuthController::requireRole(['citoyen']);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['ok' => false, 'error' => 'Méthode non autorisée.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode((new LectureFactureController())->lire($_FILES['photo'] ?? null), JSON_UNESCAPED_UNICODE);
        exit;
    },

    // Ajout
    'facture-ajouter' => function (): void {
        AuthController::requireRole(['citoyen']);
        $user = AuthController::currentUser();
        $errors = [];
        $old = FactureController::emptyForm();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = (new FactureController())->create($_POST, $user->getIdUtilisateur(), FactureController::scopeFor($user));
            if ($errors === []) {
                FactureController::annoncer(FactureController::TOAST_AJOUT);   // bulle affichée sur la page suivante
                header('Location: ' . url('mes-factures'));
                exit;
            }
            $old = FactureController::postedForm($_POST);
        }
        $mode = 'ajout';
        $facture = null;
        require __DIR__ . '/../views/frontoffice/pages/factures/facture-form.php';
    },

    // Consultation (?id=…) : seulement une facture du citoyen connecté
    'facture-voir' => function (): void {
        AuthController::requireRole(['citoyen']);
        $scope = FactureController::scopeFor(AuthController::currentUser());
        $id = FactureController::idRecu($_GET['id'] ?? '');
        $ctrl = new FactureController();
        $facture = $id > 0 ? $ctrl->find($id, $scope) : null;
        if ($facture === null) {
            AuthController::flash('error', 'Facture introuvable.');
            header('Location: ' . url('mes-factures'));
            exit;
        }
        // Facture précédente du même fournisseur (comparaison) : même périmètre $scope
        $precedente = $ctrl->precedente($facture, $scope);
        // 2e entité : nombre de réclamations de cette facture (boutons « Contester » et « Réclamations (N) »)
        $nbReclamations = (new ReclamationController())->compterParFacture($id, $scope);
        // Métier avancé : analyse de la facture avec la météo de sa période (API Open-Meteo), table analyse_facture
        // (base pas encore migrée avec database/module2-meteo.sql : la page s'affiche sans la carte)
        try {
            $analyse = (new AnalyseFactureController())->pourFacture($facture, $precedente);
        } catch (PDOException $e) {
            error_log('Analyse météo de la facture ' . $id . ' : ' . $e->getMessage());
            $analyse = null;
        }
        // Métier avancé : paiement en ligne (Stripe) et historique des paiements (table paiement)
        try {
            $paiements = (new PaiementController())->historique($id, $facture->getIdUtilisateur());
            $paiementEnLigne = StripeController::estConfigure();
        } catch (PDOException $e) {   // base pas encore migrée avec database/module2-paiement.sql
            error_log('Paiements de la facture ' . $id . ' : ' . $e->getMessage());
            $paiements = [];
            $paiementEnLigne = false;
        }
        require __DIR__ . '/../views/frontoffice/pages/factures/facture-voir.php';
    },

    // Modification (?id=…) : seulement une facture du citoyen connecté
    'facture-modifier' => function (): void {
        AuthController::requireRole(['citoyen']);
        $user = AuthController::currentUser();
        $scope = FactureController::scopeFor($user);
        $ctrl = new FactureController();
        $id = FactureController::idRecu($_GET['id'] ?? '');
        $facture = $id > 0 ? $ctrl->find($id, $scope) : null;
        if ($facture === null) {
            AuthController::flash('error', 'Facture introuvable.');
            header('Location: ' . url('mes-factures'));
            exit;
        }
        $errors = [];
        $old = FactureController::toForm($facture);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $ctrl->update($id, $_POST, $scope);
            if ($errors === []) {
                AuthController::flash('success', 'Facture modifiée.');
                header('Location: ' . url('facture-voir', ['id' => $id]));
                exit;
            }
            $old = FactureController::postedForm($_POST);
        }
        $mode = 'modification';
        require __DIR__ . '/../views/frontoffice/pages/factures/facture-form.php';
    },

    // Suppression : POST uniquement (jeton CSRF vérifié par index.php)
    'facture-supprimer' => function (): void {
        AuthController::requireRole(['citoyen']);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $scope = FactureController::scopeFor(AuthController::currentUser());
            $ok = (new FactureController())->delete(FactureController::idRecu($_POST['id_facture'] ?? ''), $scope);
            AuthController::flash($ok ? 'success' : 'error', $ok ? 'Facture supprimée.' : 'Facture introuvable.');
        }
        // Retour vers la page d'origine (liste blanche : jamais une adresse fournie telle quelle)
        $retour = ($_POST['retour'] ?? '') === 'factures' ? url('factures', ['onglet' => 'bills']) : url('mes-factures');
        header('Location: ' . $retour);
        exit;
    },

    // =================================================================
    // PAIEMENT EN LIGNE (Stripe, mode test) — métier avancé du Module 2
    // Le formulaire de carte est affiché sur une page WASLA : le citoyen ne voit que des dinars.
    // =================================================================

    // 1. « Payer en ligne » (POST + CSRF) : seulement l'id de la facture, le montant est lu en base
    'facture-payer' => function (): void {
        AuthController::requireRole(['citoyen']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('mes-factures'));
            exit;
        }
        $id = FactureController::idRecu($_POST['id_facture'] ?? '');
        $res = (new PaiementController())->demarrer($id, AuthController::currentUser());
        if (isset($res['error'])) {
            AuthController::flash('error', $res['error']);
            header('Location: ' . ($id > 0 ? url('facture-voir', ['id' => $id]) : url('mes-factures')));
            exit;
        }
        header('Location: ' . url('facture-paiement', ['id' => $id]), true, 303);
        exit;
    },

    // 2. Page WASLA de paiement : montant en dinars + formulaire de carte Stripe (Stripe Elements)
    'facture-paiement' => function (): void {
        AuthController::requireRole(['citoyen']);
        $id = FactureController::idRecu($_GET['id'] ?? '');
        $res = (new PaiementController())->pagePaiement($id, AuthController::currentUser());
        if (isset($res['dejaPayee'])) {
            header('Location: ' . url('paiement-retour', ['payment_intent' => $res['dejaPayee']]));
            exit;
        }
        if (isset($res['error'])) {
            AuthController::flash('error', $res['error']);
            header('Location: ' . ($id > 0 ? url('facture-voir', ['id' => $id]) : url('mes-factures')));
            exit;
        }
        $facture = $res['facture'];
        $clientSecret = $res['clientSecret'];
        // CSP élargie à Stripe pour CETTE page seulement (script et cadre du formulaire de carte)
        header('Content-Security-Policy: ' . StripeController::cspPaiement());
        require __DIR__ . '/../views/frontoffice/pages/factures/facture-paiement.php';
    },

    // 3. Retour après la carte : le paiement est VÉRIFIÉ auprès de Stripe avant d'être enregistré
    'paiement-retour' => function (): void {
        AuthController::requireRole(['citoyen']);
        $intentId = is_string($_GET['payment_intent'] ?? null) ? $_GET['payment_intent'] : '';
        $res = (new PaiementController())->confirmer($intentId, AuthController::currentUser());
        AuthController::flash($res['type'], $res['message']);
        header('Location: ' . ($res['idFacture'] > 0 ? url('facture-voir', ['id' => $res['idFacture']]) : url('mes-factures')));
        exit;
    },

    // 4. Le citoyen renonce au paiement
    'paiement-annule' => function (): void {
        AuthController::requireRole(['citoyen']);
        $id = FactureController::idRecu($_GET['facture'] ?? '');
        if ($id > 0) {
            (new PaiementController())->annuler($id, AuthController::currentUser());
        }
        AuthController::flash('info', 'Paiement annulé : votre facture reste à payer.');
        header('Location: ' . ($id > 0 ? url('facture-voir', ['id' => $id]) : url('mes-factures')));
        exit;
    },

    // =================================================================
    // CRUD RÉCLAMATION — Front Office (2e entité, liée à la facture par id_facture)
    // Le citoyen gère SES réclamations ; modification et suppression tant qu'elles sont « en attente ».
    // =================================================================

    // Lire : liste + recherche / filtres / tri
    'mes-reclamations' => function (): void {
        AuthController::requireRole(['citoyen']);
        $scope = FactureController::scopeFor(AuthController::currentUser());
        $ctrl = new ReclamationController();
        $filters = ReclamationController::cleanFilters($_GET);
        $reclamations = $ctrl->search($scope, $filters);
        $summary = $ctrl->summary($scope);
        require __DIR__ . '/../views/frontoffice/pages/reclamations/mes-reclamations.php';
    },

    // La jointure côté site : UNE facture et SEULEMENT ses réclamations (?id=facture)
    'facture-reclamations' => function (): void {
        AuthController::requireRole(['citoyen']);
        $scope = FactureController::scopeFor(AuthController::currentUser());
        $facture = (new FactureController())->find(FactureController::idRecu($_GET['id'] ?? ''), $scope);
        if ($facture === null) {
            AuthController::flash('error', 'Facture introuvable.');
            header('Location: ' . url('mes-factures'));
            exit;
        }
        $ctrl = new ReclamationController();
        $reclamations = $ctrl->search($scope, ReclamationController::cleanFilters([]), $facture->getIdFacture());
        $nbReclamations = $ctrl->compterParFacture($facture->getIdFacture(), $scope);
        require __DIR__ . '/../views/frontoffice/pages/reclamations/facture-reclamations.php';
    },

    // Créer (?facture=N : facture déjà choisie depuis la page d'une facture)
    'reclamation-ajouter' => function (): void {
        AuthController::requireRole(['citoyen']);
        $user = AuthController::currentUser();
        $ctrl = new ReclamationController();
        $factures = $ctrl->facturesDuCitoyen($user->getIdUtilisateur());
        $preselection = FactureController::idRecu($_GET['facture'] ?? '');
        $errors = [];
        $old = ReclamationController::emptyForm(isset($factures[$preselection]) ? $preselection : 0);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $ctrl->create($_POST, $user);
            if ($errors === []) {
                AuthController::flash('success', 'Votre réclamation a été envoyée. Vous serez informé de la réponse dans « Mes réclamations ».');
                $idFacture = FactureController::idRecu($_POST['id_facture'] ?? '');
                header('Location: ' . url('facture-reclamations', ['id' => $idFacture]));
                exit;
            }
            $old = ReclamationController::postedForm($_POST);
        }
        $reclamation = null;
        require __DIR__ . '/../views/frontoffice/pages/reclamations/reclamation-form.php';
    },

    // Lire : détail (?id=N), seulement une réclamation sur une facture du citoyen
    'reclamation-voir' => function (): void {
        AuthController::requireRole(['citoyen']);
        $scope = FactureController::scopeFor(AuthController::currentUser());
        $reclamation = (new ReclamationController())->find(FactureController::idRecu($_GET['id'] ?? ''), $scope);
        if ($reclamation === null) {
            AuthController::flash('error', 'Réclamation introuvable.');
            header('Location: ' . url('mes-reclamations'));
            exit;
        }
        require __DIR__ . '/../views/frontoffice/pages/reclamations/reclamation-voir.php';
    },

    // Modifier (?id=N) : seulement si elle est encore « en attente »
    'reclamation-modifier' => function (): void {
        AuthController::requireRole(['citoyen']);
        $user = AuthController::currentUser();
        $ctrl = new ReclamationController();
        $id = FactureController::idRecu($_GET['id'] ?? '');
        $reclamation = $id > 0 ? $ctrl->find($id, FactureController::scopeFor($user)) : null;
        if ($reclamation === null) {
            AuthController::flash('error', 'Réclamation introuvable.');
            header('Location: ' . url('mes-reclamations'));
            exit;
        }
        if (!$reclamation->isModifiable()) {
            AuthController::flash('info', 'Cette réclamation a déjà été prise en charge : elle ne peut plus être modifiée.');
            header('Location: ' . url('reclamation-voir', ['id' => $id]));
            exit;
        }
        $errors = [];
        $old = ReclamationController::toForm($reclamation);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $ctrl->update($id, $_POST, $user);
            if ($errors === []) {
                AuthController::flash('success', 'Réclamation modifiée.');
                header('Location: ' . url('reclamation-voir', ['id' => $id]));
                exit;
            }
            $old = ['id_facture' => (string) $reclamation->getIdFacture()] + ReclamationController::postedForm($_POST);
        }
        $factures = [];
        require __DIR__ . '/../views/frontoffice/pages/reclamations/reclamation-form.php';
    },

    // Supprimer : POST uniquement (jeton CSRF vérifié par index.php), seulement « en attente »
    'reclamation-supprimer' => function (): void {
        AuthController::requireRole(['citoyen']);
        $user = AuthController::currentUser();
        $idFacture = 0;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $ctrl = new ReclamationController();
            $id = FactureController::idRecu($_POST['id_reclamation'] ?? '');
            $reclamation = $ctrl->find($id, FactureController::scopeFor($user));
            $ok = $reclamation !== null && $ctrl->delete($id, $user);
            $idFacture = $reclamation?->getIdFacture() ?? 0;
            AuthController::flash($ok ? 'success' : 'error', $ok
                ? 'Réclamation supprimée.'
                : 'Cette réclamation ne peut pas être supprimée : elle a déjà été prise en charge.');
        }
        // Retour : liste blanche, et identifiant de facture lu dans la base (jamais une adresse reçue)
        $retour = ($_POST['retour'] ?? '') === 'facture' && $idFacture > 0
            ? url('facture-reclamations', ['id' => $idFacture])
            : url('mes-reclamations');
        header('Location: ' . $retour);
        exit;
    },

    // =================================================================
    // RÉCLAMATIONS — Back Office (admin : toutes ; STEG : électricité ; SONEDE : eau)
    // =================================================================

    'admin-reclamations' => function (): void {
        AuthController::requireRole(AuthController::BACKOFFICE_ROLES);
        $user = AuthController::currentUser();
        $scope = FactureController::scopeFor($user);
        $ctrl = new ReclamationController();
        $filters = ReclamationController::cleanFilters($_GET);
        $reclamations = $ctrl->search($scope, $filters);
        $summary = $ctrl->summary($scope);
        require __DIR__ . '/../views/backoffice/pages/reclamations/liste.php';
    },

    // Répondre (?id=N) : en cours, acceptée ou refusée
    'admin-reclamation-repondre' => function (): void {
        AuthController::requireRole(AuthController::BACKOFFICE_ROLES);
        $user = AuthController::currentUser();
        $scope = FactureController::scopeFor($user);
        $ctrl = new ReclamationController();
        $id = FactureController::idRecu($_GET['id'] ?? '');
        $reclamation = $id > 0 ? $ctrl->find($id, $scope) : null;
        if ($reclamation === null) {
            AuthController::flash('error', 'Réclamation introuvable.');
            header('Location: ' . url('admin-reclamations'));
            exit;
        }
        $errors = [];
        $old = ['statut' => $reclamation->getStatut() === 'en_attente' ? '' : $reclamation->getStatut(), 'reponse' => (string) $reclamation->getReponse()];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $ctrl->repondre($id, $_POST, $user, $scope);
            if ($errors === []) {
                AuthController::flash('success', 'Réponse enregistrée : le citoyen la verra dans « Mes réclamations ».');
                header('Location: ' . url('admin-reclamations'));
                exit;
            }
            $old = [
                'statut'  => is_string($_POST['statut'] ?? null) ? trim($_POST['statut']) : '',
                'reponse' => is_string($_POST['reponse'] ?? null) ? trim($_POST['reponse']) : '',
            ];
        }
        require __DIR__ . '/../views/backoffice/pages/reclamations/repondre.php';
    },

    // =================================================================
    // CRUD FACTURE — Back Office (admin : toutes ; STEG : électricité ; SONEDE : eau)
    // =================================================================

    'admin-factures' => function (): void {
        AuthController::requireRole(AuthController::BACKOFFICE_ROLES);
        $user = AuthController::currentUser();
        $scope = FactureController::scopeFor($user);
        $ctrl = new FactureController();
        $filters = FactureController::cleanFilters($_GET);
        $factures = $ctrl->search($scope, $filters);
        $summary = $ctrl->summary($scope);
        require __DIR__ . '/../views/backoffice/pages/factures/liste.php';
    },

    // Ajout (sans ?id) ou modification (?id=…)
    'admin-facture-form' => function (): void {
        AuthController::requireRole(AuthController::BACKOFFICE_ROLES);
        $user = AuthController::currentUser();
        $scope = FactureController::scopeFor($user);
        $ctrl = new FactureController();
        $id = FactureController::idRecu($_GET['id'] ?? '');
        $facture = null;
        if (isset($_GET['id'])) {   // ?id illisible : introuvable, surtout pas un ajout
            $facture = $id > 0 ? $ctrl->find($id, $scope) : null;
            if ($facture === null) {
                AuthController::flash('error', 'Facture introuvable.');
                header('Location: ' . url('admin-factures'));
                exit;
            }
        }
        $typeImpose = $scope['type'] ?? '';
        $errors = [];
        $old = $facture !== null ? FactureController::toForm($facture) : FactureController::emptyForm($typeImpose);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($facture !== null) {
                $errors = $ctrl->update($id, $_POST, $scope);
            } else {
                // Le titulaire doit être un compte citoyen actif
                $idCitoyen = FactureController::idRecu($_POST['id_utilisateur'] ?? '');
                $ids = array_map(fn ($c) => $c->getIdUtilisateur(), $ctrl->getCitoyens());
                $errors = in_array($idCitoyen, $ids, true)
                    ? $ctrl->create($_POST, $idCitoyen, $scope)
                    : ['id_utilisateur' => FactureController::MESSAGES['id_utilisateur']['required']];
            }
            if ($errors === []) {
                AuthController::flash('success', $facture !== null ? 'Facture modifiée.' : 'Facture ajoutée.');
                header('Location: ' . url('admin-factures'));
                exit;
            }
            $old = FactureController::postedForm($_POST) + $old;
            if ($facture !== null) {
                $old['id_utilisateur'] = (string) $facture->getIdUtilisateur();
            }
        }
        $citoyens = $facture === null ? $ctrl->getCitoyens() : [];
        require __DIR__ . '/../views/backoffice/pages/factures/form.php';
    },

    'admin-facture-supprimer' => function (): void {
        AuthController::requireRole(AuthController::BACKOFFICE_ROLES);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $scope = FactureController::scopeFor(AuthController::currentUser());
            $ok = (new FactureController())->delete(FactureController::idRecu($_POST['id_facture'] ?? ''), $scope);
            AuthController::flash($ok ? 'success' : 'error', $ok ? 'Facture supprimée.' : 'Facture introuvable.');
        }
        header('Location: ' . url('admin-factures'));
        exit;
    },

    // =================================================================
    // GESTION DES UTILISATEURS : profil du citoyen — Front Office (SON compte uniquement)
    // =================================================================

    // L'identifiant vient toujours de la session, jamais de l'adresse ni du formulaire
    'mon-profil' => function (): void {
        AuthController::requireRole(['citoyen']);
        $user = AuthController::currentUser();
        $errors = [];
        $errorsMdp = [];
        $errorsSuppression = [];
        $old = CitoyenController::toForm($user);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = (new CitoyenController())->updateProfil($user->getIdUtilisateur(), $_POST);
            if ($errors === []) {
                AuthController::flash('success', 'Profil modifié.');
                header('Location: ' . url('mon-profil'));
                exit;
            }
            $old = CitoyenController::postedForm($_POST);
        }
        $gouvernorats = (new ZoneController())->getGouvernorats();
        $aDesDonnees = (new CitoyenController())->donneesLiees($user->getIdUtilisateur()) !== [];
        require __DIR__ . '/../views/frontoffice/pages/citoyens/mon-profil.php';
    },

    // Changement de mot de passe : POST uniquement, mot de passe actuel obligatoire
    'mon-mot-de-passe' => function (): void {
        AuthController::requireRole(['citoyen']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('mon-profil'));
            exit;
        }
        $user = AuthController::currentUser();
        $errors = [];
        $errorsSuppression = [];
        $errorsMdp = (new CitoyenController())->changerMotDePasse($user->getIdUtilisateur(), $_POST);
        if ($errorsMdp === []) {
            AuthController::flash('success', 'Mot de passe modifié.');
            header('Location: ' . url('mon-profil'));
            exit;
        }
        $old = CitoyenController::toForm($user);
        $gouvernorats = (new ZoneController())->getGouvernorats();
        $aDesDonnees = (new CitoyenController())->donneesLiees($user->getIdUtilisateur()) !== [];
        require __DIR__ . '/../views/frontoffice/pages/citoyens/mon-profil.php';
    },

    // Suppression de SON compte : POST uniquement, mot de passe obligatoire
    'supprimer-mon-compte' => function (): void {
        AuthController::requireRole(['citoyen']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('mon-profil'));
            exit;
        }
        $user = AuthController::currentUser();
        $ctrl = new CitoyenController();
        ['errors' => $errorsSuppression, 'supprime' => $supprime] = $ctrl->supprimerSonCompte($user->getIdUtilisateur(), $_POST);
        if ($errorsSuppression === []) {
            (new AuthController())->logout();
            session_start();   // nouvelle session vide, pour le message
            AuthController::flash('success', $supprime
                ? 'Votre compte a été supprimé.'
                : 'Votre compte a été désactivé. Vos données sont conservées : seul un administrateur peut le réactiver.');
            header('Location: ' . url('connexion'));
            exit;
        }
        $errors = [];
        $errorsMdp = [];
        $old = CitoyenController::toForm($user);
        $gouvernorats = (new ZoneController())->getGouvernorats();
        $aDesDonnees = $ctrl->donneesLiees($user->getIdUtilisateur()) !== [];
        require __DIR__ . '/../views/frontoffice/pages/citoyens/mon-profil.php';
    },

    // =================================================================
    // GESTION DES UTILISATEURS : comptes citoyens — Back Office (super admin uniquement)
    // =================================================================

    // Liste + recherche / filtres / tri
    // Export de la liste des citoyens (CSV ou PDF), avec les MÊMES filtres que la liste affichée
    'admin-citoyens-export' => function (): void {
        AuthController::requireRole(['admin']);
        $ctrl = new CitoyenController();
        $filters = CitoyenController::cleanFilters($_GET);
        [$entetes, $lignes, $largeurs] = Export::tableauUtilisateurs($ctrl->search($filters), $ctrl->facturesParCitoyen());
        if (($_GET['format'] ?? '') === 'pdf') {
            $details = array_filter([
                $filters['q'] !== '' ? 'recherche « ' . $filters['q'] . ' »' : '',
                $filters['statut'] !== '' ? 'statut ' . $filters['statut'] : '',
                $filters['zone'] > 0 ? 'gouvernorat filtré' : '',
            ]);
            Export::pdf('citoyens', 'Comptes citoyens', 'Exporté le ' . date('d/m/Y à H:i') . ($details ? ' — ' . implode(', ', $details) : ' — tous les citoyens'), $entetes, $lignes, $largeurs);
        }
        Export::csv('citoyens', $entetes, $lignes);
    },

    'admin-citoyens' => function (): void {
        AuthController::requireRole(['admin']);
        $ctrl = new CitoyenController();
        $filters = CitoyenController::cleanFilters($_GET);
        $citoyens = $ctrl->search($filters);
        $summary = $ctrl->summary();
        $nbFactures = $ctrl->facturesParCitoyen();
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/backoffice/pages/citoyens/liste.php';
    },

    // Fiche (?id=…) : uniquement un compte de rôle « citoyen »
    'admin-citoyen-voir' => function (): void {
        AuthController::requireRole(['admin']);
        $ctrl = new CitoyenController();
        $id = FactureController::idRecu($_GET['id'] ?? '');
        $citoyen = $id > 0 ? $ctrl->find($id) : null;
        if ($citoyen === null) {
            AuthController::flash('error', 'Citoyen introuvable.');
            header('Location: ' . url('admin-citoyens'));
            exit;
        }
        $donnees = $ctrl->donneesLiees($id);
        require __DIR__ . '/../views/backoffice/pages/citoyens/voir.php';
    },

    // Ajout (sans ?id) ou modification (?id=…)
    'admin-citoyen-form' => function (): void {
        AuthController::requireRole(['admin']);
        $ctrl = new CitoyenController();
        $id = FactureController::idRecu($_GET['id'] ?? '');
        $citoyen = null;
        if (isset($_GET['id'])) {   // ?id illisible : introuvable, surtout pas un ajout
            $citoyen = $id > 0 ? $ctrl->find($id) : null;
            if ($citoyen === null) {
                AuthController::flash('error', 'Citoyen introuvable.');
                header('Location: ' . url('admin-citoyens'));
                exit;
            }
        }
        $errors = [];
        $old = $citoyen !== null ? CitoyenController::toForm($citoyen) : CitoyenController::emptyForm();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $citoyen !== null ? $ctrl->update($id, $_POST) : $ctrl->create($_POST);
            if ($errors === []) {
                AuthController::flash('success', $citoyen !== null ? 'Compte modifié.' : 'Compte citoyen créé.');
                header('Location: ' . ($citoyen !== null ? url('admin-citoyen-voir', ['id' => $id]) : url('admin-citoyens')));
                exit;
            }
            $old = CitoyenController::postedForm($_POST);
        }
        $gouvernorats = (new ZoneController())->getGouvernorats();
        require __DIR__ . '/../views/backoffice/pages/citoyens/form.php';
    },

    // Suspension / réactivation : POST uniquement
    'admin-citoyen-statut' => function (): void {
        AuthController::requireRole(['admin']);
        $retour = url('admin-citoyens');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = FactureController::idRecu($_POST['id_utilisateur'] ?? '');
            $statut = is_string($_POST['statut'] ?? null) ? $_POST['statut'] : '';
            if ((new CitoyenController())->changerStatut($id, $statut)) {
                AuthController::flash('success', $statut === 'actif' ? 'Compte réactivé.' : 'Compte suspendu.');
                $retour = url('admin-citoyen-voir', ['id' => $id]);
            } else {
                AuthController::flash('error', 'Action impossible sur ce compte.');
            }
        }
        header('Location: ' . $retour);
        exit;
    },

    // Suppression : POST uniquement, et seulement un compte sans donnée
    'admin-citoyen-supprimer' => function (): void {
        AuthController::requireRole(['admin']);
        $retour = url('admin-citoyens');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = FactureController::idRecu($_POST['id_utilisateur'] ?? '');
            $ctrl = new CitoyenController();
            $erreur = $ctrl->delete($id);
            AuthController::flash($erreur === null ? 'success' : 'error', $erreur ?? 'Compte supprimé.');
            if ($erreur !== null && $ctrl->find($id) !== null) {
                $retour = url('admin-citoyen-voir', ['id' => $id]);
            }
        }
        header('Location: ' . $retour);
        exit;
    },
];
