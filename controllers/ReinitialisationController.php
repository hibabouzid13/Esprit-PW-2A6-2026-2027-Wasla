<?php
/**
 * controllers/ReinitialisationController.php — « Mot de passe oublié » (commun).
 *
 * Parcours :
 *   1. mot-de-passe-oublie : l'utilisateur saisit son e-mail. Réponse TOUJOURS identique
 *      (« si un compte existe… ») : on ne révèle jamais si l'adresse est inscrite.
 *   2. Si le compte existe et est actif : jeton aléatoire de 64 caractères (random_bytes), envoyé
 *      dans un lien par e-mail (Mailer). La base ne garde que son empreinte SHA-256.
 *   3. reinitialiser-mot-de-passe&jeton=… : lien valable 30 minutes et une seule fois ;
 *      nouveau mot de passe avec les mêmes règles qu'à l'inscription, haché par password_hash().
 *   4. Après le changement : liens restants annulés, blocage anti force brute levé, et les autres
 *      sessions ouvertes sont déconnectées (AuthController compare l'empreinte du mot de passe).
 *
 * Anti-abus : au plus 3 demandes par compte et par heure, et 30 secondes entre deux demandes d'une session.
 */

declare(strict_types=1);

class ReinitialisationController extends Controller
{
    private const DUREE_MINUTES = 30;
    private const MAX_PAR_HEURE = 3;
    private const DELAI_SESSION = 30;

    public const MESSAGE_ENVOYE = 'Si un compte correspond à cette adresse, un e-mail contenant un lien de réinitialisation vient d\'être envoyé. Pensez à vérifier vos courriers indésirables.';

    /**
     * Étape 1 : demande de lien.
     * @param array<string, mixed> $post
     * @return array<string, string> erreurs de saisie (vide = message générique à afficher)
     */
    public function demander(array $post): array
    {
        $email = is_string($post['email'] ?? null) ? trim((string) $post['email']) : '';
        if ($email === '') {
            return ['email' => 'Veuillez saisir votre adresse e-mail.'];
        }
        $errors = $this->validate(['email' => $email], ['email' => 'required|email']);
        if ($errors !== []) {
            return $errors;
        }

        // Clics répétés : même réponse, mais aucun nouvel e-mail
        $derniere = (int) ($_SESSION['mdp_oublie_derniere'] ?? 0);
        if ($derniere > time() - self::DELAI_SESSION) {
            return [];
        }
        $_SESSION['mdp_oublie_derniere'] = time();

        $user = (new AuthController())->findByEmail($email);
        if ($user === null || $user->getStatutCompte() !== 'actif') {
            return [];   // réponse identique : rien n'indique que le compte n'existe pas
        }

        $stmt = $this->db->prepare('SELECT COUNT(*) FROM reinitialisation_mdp WHERE id_utilisateur = :id AND date_creation > NOW() - INTERVAL 1 HOUR');
        $stmt->execute(['id' => $user->getIdUtilisateur()]);
        if ((int) $stmt->fetchColumn() >= self::MAX_PAR_HEURE) {
            return [];
        }

        $site = Mailer::urlDuSite();
        if ($site === null) {
            error_log('WASLA mot de passe oublié : base_url absente de config/mail.local.php (site hors localhost).');
            return [];
        }

        $jeton = bin2hex(random_bytes(32));
        // Un seul lien valable à la fois : les anciens liens non utilisés sont supprimés
        $this->db->prepare('DELETE FROM reinitialisation_mdp WHERE id_utilisateur = :id AND date_utilisation IS NULL')
                 ->execute(['id' => $user->getIdUtilisateur()]);
        $this->db->prepare(
            'INSERT INTO reinitialisation_mdp (id_utilisateur, jeton_hash, date_expiration)
             VALUES (:id, :hash, NOW() + INTERVAL ' . self::DUREE_MINUTES . ' MINUTE)'
        )->execute(['id' => $user->getIdUtilisateur(), 'hash' => hash('sha256', $jeton)]);

        $lien = $site . url('reinitialiser-mot-de-passe', ['jeton' => $jeton]);
        $prenom = $user->getPrenom();
        $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#102a43">'
              . '<h2 style="color:#003b5c">Réinitialisation de votre mot de passe WASLA</h2>'
              . '<p>Bonjour ' . e($prenom) . ',</p>'
              . '<p>Vous avez demandé à changer le mot de passe de votre compte WASLA. Cliquez sur le bouton ci-dessous :</p>'
              . '<p style="margin:28px 0"><a href="' . e($lien) . '" style="background:#73d13d;color:#00293f;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold">Choisir un nouveau mot de passe</a></p>'
              . '<p>Ce lien est valable <strong>' . self::DUREE_MINUTES . ' minutes</strong> et ne peut servir qu\'une seule fois.</p>'
              . '<p>Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet e-mail : votre mot de passe reste inchangé.</p>'
              . '<p style="color:#526579;font-size:12px">Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>' . e($lien) . '</p>'
              . '<p>L\'équipe WASLA</p></div>';
        $texte = "Bonjour $prenom,\n\nPour choisir un nouveau mot de passe WASLA, ouvrez ce lien (valable " . self::DUREE_MINUTES
               . " minutes, une seule fois) :\n$lien\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez cet e-mail.\n\nL'équipe WASLA";

        if (!Mailer::envoyer($user->getEmail(), $prenom . ' ' . $user->getNom(), 'WASLA — Réinitialisation de votre mot de passe', $html, $texte)) {
            error_log('WASLA mot de passe oublié : envoi de l\'e-mail impossible pour le compte ' . $user->getIdUtilisateur());
        }
        return [];
    }

    /**
     * Lien valable ? (jeton bien formé, connu, non utilisé, non expiré, compte actif)
     * @return array{id_reinitialisation: int, id_utilisateur: int}|null
     */
    public function lienValide(mixed $jeton): ?array
    {
        if (!is_string($jeton) || !preg_match('/^[a-f0-9]{64}$/', $jeton)) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT r.id_reinitialisation, r.id_utilisateur
             FROM reinitialisation_mdp r JOIN utilisateur u ON u.id_utilisateur = r.id_utilisateur
             WHERE r.jeton_hash = :hash AND r.date_utilisation IS NULL AND r.date_expiration > NOW()
               AND u.statut_compte = 'actif'"
        );
        $stmt->execute(['hash' => hash('sha256', $jeton)]);
        $row = $stmt->fetch();
        return $row === false ? null : ['id_reinitialisation' => (int) $row['id_reinitialisation'], 'id_utilisateur' => (int) $row['id_utilisateur']];
    }

    /**
     * Étape 3 : nouveau mot de passe.
     * @param array<string, mixed> $post  password, password_confirm
     * @return array<string, string> erreurs (vide = mot de passe changé)
     */
    public function reinitialiser(mixed $jeton, array $post): array
    {
        $lien = $this->lienValide($jeton);
        if ($lien === null) {
            return ['form' => 'Ce lien n\'est plus valable. Demandez-en un nouveau.'];
        }
        $data = [
            'password'         => is_string($post['password'] ?? null) ? (string) $post['password'] : '',
            'password_confirm' => is_string($post['password_confirm'] ?? null) ? (string) $post['password_confirm'] : '',
        ];
        $errors = $this->validate($data, [
            'password'         => 'required|password',
            'password_confirm' => 'required|match:password',
        ]);
        if (isset($errors['password_confirm']) && $errors['password_confirm'] === 'Les deux valeurs ne correspondent pas.') {
            $errors['password_confirm'] = 'Les mots de passe ne correspondent pas.';
        }
        if ($errors !== []) {
            return $errors;
        }

        $user = (new AuthController())->findById($lien['id_utilisateur']);
        if ($user === null) {
            return ['form' => 'Ce lien n\'est plus valable. Demandez-en un nouveau.'];
        }
        if (password_verify($data['password'], $user->getMotDePasse())) {
            return ['password' => 'Choisissez un mot de passe différent de l\'ancien.'];
        }

        $this->db->beginTransaction();
        try {
            // Le lien est « consommé » en premier : deux envois simultanés ne peuvent pas l'utiliser deux fois
            $stmt = $this->db->prepare('UPDATE reinitialisation_mdp SET date_utilisation = NOW() WHERE id_reinitialisation = :id AND date_utilisation IS NULL');
            $stmt->execute(['id' => $lien['id_reinitialisation']]);
            if ($stmt->rowCount() !== 1) {
                $this->db->rollBack();
                return ['form' => 'Ce lien n\'est plus valable. Demandez-en un nouveau.'];
            }
            $this->db->prepare('UPDATE utilisateur SET mot_de_passe = :mdp WHERE id_utilisateur = :id')
                     ->execute(['mdp' => password_hash($data['password'], PASSWORD_DEFAULT), 'id' => $user->getIdUtilisateur()]);
            $this->db->prepare('DELETE FROM reinitialisation_mdp WHERE id_utilisateur = :id AND date_utilisation IS NULL')
                     ->execute(['id' => $user->getIdUtilisateur()]);
            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            throw $e;
        }

        // Le titulaire a prouvé qu'il reçoit les e-mails : on lève le blocage de connexion de son adresse
        try {
            $this->db->prepare('DELETE FROM tentative_connexion WHERE email_hash = :h')
                     ->execute(['h' => hash('sha256', mb_strtolower(trim($user->getEmail())))]);
        } catch (PDOException $e) {
            // table absente (base pas encore réimportée) : rien à lever
        }
        return [];
    }
}
