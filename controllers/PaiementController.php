<?php
/**
 * controllers/PaiementController.php — métier avancé du Module 2 (Hiba) : payer sa facture en ligne (Stripe).
 *
 * Parcours (tout se passe sur WASLA, le citoyen voit uniquement des dinars) :
 *   1. demarrer()      : « Payer en ligne » (POST + CSRF). On vérifie que la facture est à lui et « à payer »,
 *                        on calcule le montant DEPUIS LA BASE, on crée l'intention de paiement chez Stripe
 *                        et on enregistre une ligne « en_attente » dans la table paiement.
 *   2. pagePaiement()  : page WASLA facture-paiement avec le formulaire de carte Stripe (Stripe Elements).
 *                        La carte part du navigateur directement chez Stripe, jamais vers notre serveur.
 *   3. confirmer()     : Stripe renvoie le citoyen sur paiement-retour&payment_intent=pi_… On NE CROIT PAS
 *                        cette adresse : on relit l'intention chez Stripe (payée ? bon montant ? bonne facture ?),
 *                        puis, dans une transaction, paiement → « payee », facture → « payee » et notification.
 *   4. annuler()       : le citoyen renonce : ses paiements en attente passent à « annulee ».
 *
 * Jointure : paiement INNER JOIN facture (id_facture) pour vérifier le titulaire et l'historique.
 */

declare(strict_types=1);

class PaiementController extends Controller
{
    /** Une intention de paiement en attente est réutilisée pendant ce délai (pas de doublon si on recharge). */
    private const VALIDITE_HEURES = 12;

    /**
     * Étape 1 : prépare le paiement d'une facture du citoyen.
     * @return array{ok?: true, error?: string}
     */
    public function demarrer(int $idFacture, UserModel $user): array
    {
        $controle = $this->factureAPayer($idFacture, $user);
        if (isset($controle['error'])) {
            return $controle;
        }
        $facture = $controle['facture'];

        // Une tentative récente encore en attente pour le même montant : on la réutilise
        $existante = $this->enAttente($idFacture);
        $m = StripeController::montantStripe($facture->getMontant());
        if ($existante !== null && $existante->getMontantStripe() === $m['montant'] && $existante->getDevise() === $m['devise']) {
            return ['ok' => true];
        }

        // Montant calculé côté serveur à partir de la base : le navigateur n'envoie que l'id de la facture
        if ($m['montant'] <= 0 || ($m['devise'] === 'eur' && $m['montant'] < StripeController::MINIMUM_EUR_CENTIMES)) {
            return ['error' => 'Montant trop faible pour un paiement en ligne.'];
        }
        $intent = StripeController::creerIntent([
            'amount'               => $m['montant'],
            'currency'             => $m['devise'],
            'payment_method_types' => ['card'],
            'description'          => FactureController::titre($facture) . ' — ' . FactureController::formatMontant($facture->getMontant()),
            'metadata'             => [
                'id_facture'     => (string) $idFacture,
                'id_utilisateur' => (string) $user->getIdUtilisateur(),
                'montant_tnd'    => number_format($facture->getMontant(), 3, '.', ''),
            ],
        ], 'wasla-facture-' . $idFacture . '-' . bin2hex(random_bytes(8)));
        if ($intent === null) {
            return ['error' => 'Stripe n\'a pas pu préparer le paiement. Réessayez dans un instant.'];
        }

        $this->db->beginTransaction();
        try {
            // Une seule tentative « en attente » par facture : les précédentes sont abandonnées
            $this->db->prepare("UPDATE paiement SET statut = 'annulee' WHERE id_facture = :f AND statut = 'en_attente'")
                ->execute(['f' => $idFacture]);
            $this->db->prepare(
                "INSERT INTO paiement (id_facture, stripe_intent, montant, montant_stripe, devise, statut)
                 VALUES (:f, :pi, :m, :ms, :d, 'en_attente')"
            )->execute([
                'f' => $idFacture, 'pi' => $intent['id'], 'm' => $facture->getMontant(),
                'ms' => $m['montant'], 'd' => $m['devise'],
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /**
     * Étape 2 : données de la page de paiement WASLA (facture + secret client de l'intention).
     * Le secret client n'est pas stocké en base : il est relu chez Stripe à chaque affichage.
     * @return array{facture?: FactureModel, clientSecret?: string, error?: string, dejaPayee?: string}
     */
    public function pagePaiement(int $idFacture, UserModel $user): array
    {
        $controle = $this->factureAPayer($idFacture, $user);
        if (isset($controle['error'])) {
            return $controle;
        }
        $paiement = $this->enAttente($idFacture);
        if ($paiement === null) {
            return ['error' => 'Aucun paiement en cours pour cette facture : cliquez sur « Payer en ligne ».'];
        }
        $stripe = StripeController::lireIntent($paiement->getStripeIntent());
        if ($stripe === null) {
            return ['error' => 'Impossible de joindre Stripe. Réessayez dans un instant.'];
        }
        if (self::verifierIntent($stripe, $paiement) === 'payee') {
            return ['dejaPayee' => $paiement->getStripeIntent()];   // déjà payé (retour manqué) : on confirme
        }
        $intent = StripeController::intentValide($stripe);
        if ($intent === null || self::verifierIntent($stripe, $paiement) === 'incoherente') {
            return ['error' => 'Ce paiement ne peut plus être utilisé. Cliquez de nouveau sur « Payer en ligne ».'];
        }
        return ['facture' => $controle['facture'], 'clientSecret' => $intent['client_secret']];
    }

    /**
     * Étape 3 : retour de Stripe. Vérifie l'intention chez Stripe puis enregistre le paiement.
     * @return array{type: string, message: string, idFacture: int} type = success | info | error
     */
    public function confirmer(string $intentId, UserModel $user): array
    {
        if (!StripeController::idValide($intentId)) {
            return ['type' => 'error', 'message' => 'Paiement introuvable.', 'idFacture' => 0];
        }
        // Jointure : le paiement doit concerner une facture DU citoyen connecté
        $stmt = $this->db->prepare(
            'SELECT p.*, f.type_ressource, f.periode_debut, f.periode_fin
             FROM paiement p
             INNER JOIN facture f ON f.id_facture = p.id_facture
             WHERE p.stripe_intent = :pi AND f.id_utilisateur = :u
             LIMIT 1'
        );
        $stmt->execute(['pi' => $intentId, 'u' => $user->getIdUtilisateur()]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['type' => 'error', 'message' => 'Paiement introuvable.', 'idFacture' => 0];
        }
        $paiement = PaiementModel::fromArray($row);
        $idFacture = $paiement->getIdFacture();
        if ($paiement->getStatut() === 'payee') {
            return ['type' => 'success', 'message' => 'Ce paiement est déjà enregistré : votre facture est payée.', 'idFacture' => $idFacture];
        }

        $stripe = StripeController::lireIntent($intentId);
        if ($stripe === null) {
            return ['type' => 'error', 'message' => 'Impossible de vérifier le paiement auprès de Stripe. Rechargez la page dans un instant.', 'idFacture' => $idFacture];
        }
        $verdict = self::verifierIntent($stripe, $paiement);
        if ($verdict === 'incoherente') {
            error_log('Stripe : intention ' . $intentId . ' incohérente avec le paiement ' . $paiement->getIdPaiement());
            return ['type' => 'error', 'message' => 'Le paiement reçu ne correspond pas à cette facture. Aucune modification n\'a été faite.', 'idFacture' => $idFacture];
        }
        if ($verdict !== 'payee') {
            return ['type' => 'info', 'message' => 'Le paiement n\'a pas abouti : votre facture reste à payer.', 'idFacture' => $idFacture];
        }

        $this->db->beginTransaction();
        try {
            // Verrou sur la ligne : deux retours simultanés (double clic, 2 onglets) n'enregistrent qu'UN paiement
            $lock = $this->db->prepare('SELECT statut FROM paiement WHERE id_paiement = :id FOR UPDATE');
            $lock->execute(['id' => $paiement->getIdPaiement()]);
            if ($lock->fetchColumn() !== 'payee') {
                $this->db->prepare("UPDATE paiement SET statut = 'payee', date_paiement = NOW() WHERE id_paiement = :id")
                    ->execute(['id' => $paiement->getIdPaiement()]);
                $this->db->prepare("UPDATE facture SET statut = 'payee' WHERE id_facture = :f")->execute(['f' => $idFacture]);
                $this->notifier($user->getIdUtilisateur(), $paiement, $row);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['type' => 'success', 'message' => 'Paiement confirmé : ' . FactureController::formatMontant($paiement->getMontant()) . '. Votre facture est payée.', 'idFacture' => $idFacture];
    }

    /**
     * RÈGLE DE SÉCURITÉ : l'intention lue chez Stripe prouve-t-elle le paiement de CE paiement ?
     * @param array<string, mixed> $stripe
     * @return string 'payee' | 'non_payee' | 'incoherente'
     */
    public static function verifierIntent(array $stripe, PaiementModel $paiement): string
    {
        $coherente = ($stripe['id'] ?? null) === $paiement->getStripeIntent()
            && (int) ($stripe['amount'] ?? -1) === $paiement->getMontantStripe()
            && strtolower((string) ($stripe['currency'] ?? '')) === $paiement->getDevise()
            && (string) ($stripe['metadata']['id_facture'] ?? '') === (string) $paiement->getIdFacture();
        if (!$coherente) {
            return 'incoherente';
        }
        return ($stripe['status'] ?? '') === 'succeeded' ? 'payee' : 'non_payee';
    }

    /** Étape 4 : le citoyen renonce au paiement. */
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

    /**
     * Contrôles communs : paiement configuré, facture du citoyen, encore à payer.
     * @return array{facture?: FactureModel, error?: string}
     */
    private function factureAPayer(int $idFacture, UserModel $user): array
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
        return ['facture' => $facture];
    }

    /** Dernière tentative « en attente » récente d'une facture (déjà limitée au citoyen par factureAPayer()). */
    private function enAttente(int $idFacture): ?PaiementModel
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM paiement
             WHERE id_facture = :f AND statut = 'en_attente'
               AND date_creation > NOW() - INTERVAL " . self::VALIDITE_HEURES . " HOUR
             ORDER BY id_paiement DESC LIMIT 1"
        );
        $stmt->execute(['f' => $idFacture]);
        $row = $stmt->fetch();
        return $row ? PaiementModel::fromArray($row) : null;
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
                FactureController::formatMontant($paiement->getMontant()),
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
