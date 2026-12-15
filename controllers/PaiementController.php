<?php
/**
 * controllers/PaiementController.php — métier avancé du Module 2 (Hiba) : payer sa facture en ligne (Stripe).
 *
 * Parcours :
 *   1. demarrer()  : le citoyen clique « Payer en ligne » (POST + CSRF). On vérifie que la facture est à lui et
 *                    « à payer », on calcule le montant DEPUIS LA BASE, on crée la session Stripe Checkout et on
 *                    enregistre une ligne « en_attente » dans la table paiement. Le citoyen part sur Stripe.
 *   2. confirmer() : Stripe le renvoie sur paiement-retour&session_id=… On NE CROIT PAS cette adresse :
 *                    on relit la session chez Stripe (payée ? bon montant ? bonne facture ?), puis, dans une
 *                    transaction, paiement → « payee », facture → « payee » et notification au citoyen.
 *   3. annuler()   : le citoyen a quitté la page Stripe : ses paiements en attente passent à « annulee ».
 *
 * Jointure : paiement INNER JOIN facture (id_facture) pour vérifier le titulaire et l'historique.
 */

declare(strict_types=1);

class PaiementController extends Controller
{
    /**
     * Étape 1 : prépare le paiement d'une facture du citoyen.
     * @return array{url?: string, error?: string} url = page de paiement Stripe
     */
    public function demarrer(int $idFacture, UserModel $user): array
    {
        if (!StripeController::estConfigure()) {
            return ['error' => 'Le paiement en ligne n\'est pas encore configuré sur ce site.'];
        }
        $facture = $idFacture > 0 ? (new FactureController())->find($idFacture, FactureController::scopeFor($user)) : null;
        if ($facture === null) {
            return ['error' => 'Facture introuvable.'];
        }
        if ($facture->getStatut() === 'payee') {
            return ['error' => 'Cette facture est déjà payée.'];
        }
        $site = Mailer::urlDuSite();
        if ($site === null) {
            return ['error' => 'Adresse du site inconnue : renseignez base_url dans config/mail.local.php.'];
        }

        // Montant calculé côté serveur à partir de la base : le navigateur n'envoie que l'id de la facture
        $m = StripeController::montantStripe($facture->getMontant());
        if ($m['montant'] <= 0) {
            return ['error' => 'Montant de la facture invalide.'];
        }
        $champs = [
            'mode'                 => 'payment',
            'locale'               => 'fr',
            'payment_method_types' => ['card'],
            'client_reference_id'  => (string) $idFacture,
            'metadata'             => ['id_facture' => (string) $idFacture, 'id_utilisateur' => (string) $user->getIdUtilisateur()],
            'line_items'           => [[
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => $m['devise'],
                    'unit_amount'  => $m['montant'],
                    'product_data' => [
                        'name'        => FactureController::titre($facture),
                        'description' => 'Abonnement ' . $facture->getReferenceAbonnement() . ' — paiement de test WASLA',
                    ],
                ],
            ]],
            // {CHECKOUT_SESSION_ID} est remplacé par Stripe ; le retour sera vérifié par confirmer()
            'success_url' => $site . url('paiement-retour') . '&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'  => $site . url('paiement-annule', ['facture' => $idFacture]),
        ];
        $session = StripeController::creerSession($champs, 'wasla-facture-' . $idFacture . '-' . bin2hex(random_bytes(8)));
        if ($session === null) {
            return ['error' => 'Stripe n\'a pas pu préparer le paiement. Réessayez dans un instant.'];
        }

        $this->db->beginTransaction();
        try {
            // Une seule tentative « en attente » par facture : les précédentes sont abandonnées
            $this->db->prepare("UPDATE paiement SET statut = 'annulee' WHERE id_facture = :f AND statut = 'en_attente'")
                ->execute(['f' => $idFacture]);
            $this->db->prepare(
                "INSERT INTO paiement (id_facture, stripe_session, montant, montant_stripe, devise, statut)
                 VALUES (:f, :s, :m, :ms, :d, 'en_attente')"
            )->execute([
                'f' => $idFacture, 's' => $session['id'], 'm' => $facture->getMontant(),
                'ms' => $m['montant'], 'd' => $m['devise'],
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['url' => $session['url']];
    }

    /**
     * Étape 2 : retour de Stripe. Vérifie la session chez Stripe puis enregistre le paiement.
     * @return array{type: string, message: string, idFacture: int} type = success | info | error
     */
    public function confirmer(string $sessionId, UserModel $user): array
    {
        if (!StripeController::idValide($sessionId)) {
            return ['type' => 'error', 'message' => 'Paiement introuvable.', 'idFacture' => 0];
        }
        // Jointure : le paiement doit concerner une facture DU citoyen connecté
        $stmt = $this->db->prepare(
            'SELECT p.*, f.type_ressource, f.periode_debut, f.periode_fin
             FROM paiement p
             INNER JOIN facture f ON f.id_facture = p.id_facture
             WHERE p.stripe_session = :s AND f.id_utilisateur = :u
             LIMIT 1'
        );
        $stmt->execute(['s' => $sessionId, 'u' => $user->getIdUtilisateur()]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['type' => 'error', 'message' => 'Paiement introuvable.', 'idFacture' => 0];
        }
        $paiement = PaiementModel::fromArray($row);
        $idFacture = $paiement->getIdFacture();
        if ($paiement->getStatut() === 'payee') {
            return ['type' => 'success', 'message' => 'Ce paiement est déjà enregistré : votre facture est payée.', 'idFacture' => $idFacture];
        }

        $stripe = StripeController::lireSession($sessionId);
        if ($stripe === null) {
            return ['type' => 'error', 'message' => 'Impossible de vérifier le paiement auprès de Stripe. Rechargez la page dans un instant.', 'idFacture' => $idFacture];
        }
        $verdict = self::verifierSession($stripe, $paiement);
        if ($verdict !== 'payee') {
            if ($verdict === 'incoherente') {
                error_log('Stripe : session ' . $sessionId . ' incohérente avec le paiement ' . $paiement->getIdPaiement());
                return ['type' => 'error', 'message' => 'Le paiement reçu ne correspond pas à cette facture. Aucune modification n\'a été faite.', 'idFacture' => $idFacture];
            }
            return ['type' => 'info', 'message' => 'Le paiement n\'est pas terminé : votre facture reste à payer.', 'idFacture' => $idFacture];
        }

        $intent = is_string($stripe['payment_intent'] ?? null) && preg_match('/^pi_[A-Za-z0-9_]{6,250}$/', $stripe['payment_intent']) === 1
            ? $stripe['payment_intent'] : null;
        $this->db->beginTransaction();
        try {
            // Verrou sur la ligne : deux retours simultanés (double clic, 2 onglets) n'enregistrent qu'UN paiement
            $lock = $this->db->prepare('SELECT statut FROM paiement WHERE id_paiement = :id FOR UPDATE');
            $lock->execute(['id' => $paiement->getIdPaiement()]);
            if ($lock->fetchColumn() !== 'payee') {
                $this->db->prepare(
                    "UPDATE paiement SET statut = 'payee', stripe_paiement = :pi, date_paiement = NOW() WHERE id_paiement = :id"
                )->execute(['pi' => $intent, 'id' => $paiement->getIdPaiement()]);
                $this->db->prepare("UPDATE facture SET statut = 'payee' WHERE id_facture = :f")->execute(['f' => $idFacture]);
                $this->notifier($user->getIdUtilisateur(), $paiement, $row);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['type' => 'success', 'message' => 'Paiement confirmé : ' . StripeController::formatMontant($paiement->getMontantStripe(), $paiement->getDevise()) . '. Votre facture est payée.', 'idFacture' => $idFacture];
    }

    /**
     * RÈGLE DE SÉCURITÉ : la session lue chez Stripe prouve-t-elle le paiement de CE paiement ?
     * @param array<string, mixed> $stripe
     * @return string 'payee' | 'non_payee' | 'incoherente'
     */
    public static function verifierSession(array $stripe, PaiementModel $paiement): string
    {
        $coherente = ($stripe['id'] ?? null) === $paiement->getStripeSession()
            && (int) ($stripe['amount_total'] ?? -1) === $paiement->getMontantStripe()
            && strtolower((string) ($stripe['currency'] ?? '')) === $paiement->getDevise()
            && (string) ($stripe['metadata']['id_facture'] ?? '') === (string) $paiement->getIdFacture();
        if (!$coherente) {
            return 'incoherente';
        }
        return ($stripe['payment_status'] ?? '') === 'paid' ? 'payee' : 'non_payee';
    }

    /** Étape 3 : le citoyen a quitté Stripe sans payer. */
    public function annuler(int $idFacture, UserModel $user): void
    {
        $this->db->prepare(
            "UPDATE paiement p INNER JOIN facture f ON f.id_facture = p.id_facture
             SET p.statut = 'annulee'
             WHERE p.id_facture = :f AND f.id_utilisateur = :u AND p.statut = 'en_attente'"
        )->execute(['f' => $idFacture, 'u' => $user->getIdUtilisateur()]);
    }

    /**
     * Historique des paiements d'une facture (page « Voir »), dans le périmètre du citoyen.
     * @return list<PaiementModel>
     */
    public function historique(int $idFacture, int $idUtilisateur): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.* FROM paiement p
             INNER JOIN facture f ON f.id_facture = p.id_facture
             WHERE p.id_facture = :f AND f.id_utilisateur = :u
             ORDER BY p.date_creation DESC, p.id_paiement DESC'
        );
        $stmt->execute(['f' => $idFacture, 'u' => $idUtilisateur]);
        return array_map([PaiementModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Notification dans la cloche (table commune « notification »). */
    private function notifier(int $idUtilisateur, PaiementModel $paiement, array $facture): void
    {
        $this->db->prepare(
            'INSERT INTO notification (id_utilisateur, titre, message, lien) VALUES (:u, :t, :m, :l)'
        )->execute([
            'u' => $idUtilisateur,
            't' => 'Paiement reçu',
            'm' => sprintf(
                'Votre paiement de %s pour la facture %s du %s au %s a bien été reçu.',
                StripeController::formatMontant($paiement->getMontantStripe(), $paiement->getDevise()),
                FactureController::fournisseur((string) $facture['type_ressource']),
                dateFr((string) $facture['periode_debut']),
                dateFr((string) $facture['periode_fin'])
            ),
            'l' => url('facture-voir', ['id' => $paiement->getIdFacture()]),
        ]);
    }

    public static function statutLabel(string $statut): string
    {
        return ['en_attente' => 'En attente', 'payee' => 'Payé', 'annulee' => 'Annulé'][$statut] ?? $statut;
    }
}
