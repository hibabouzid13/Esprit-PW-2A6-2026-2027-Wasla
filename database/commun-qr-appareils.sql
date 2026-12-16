-- =====================================================================
-- WASLA — commun-qr-appareils.sql
-- Ajoute UNIQUEMENT les 2 tables de la connexion par QR Code et des appareils connectés
-- à une base « wasla » existante, sans toucher aux données (CREATE TABLE IF NOT EXISTS).
-- Les mêmes tables sont aussi dans database/wasla.sql (installation complète).
--
-- Import : phpMyAdmin → base « wasla » → onglet SQL → coller ce fichier → Exécuter.
-- Sans ces tables, le site fonctionne normalement : DeviceController::disponible() renvoie false,
-- le bouton QR et la section « Appareils connectés » sont masqués, personne n'est déconnecté.
-- =====================================================================

SET NAMES utf8mb4;
USE wasla;

-- ---------------------------------------------------------------------
-- appareil_session : « Appareils connectés » de Mon espace (une ligne par session connectée).
--   La session PHP garde un jeton d'appareil aléatoire ; seul son hachage SHA-256 est ici.
--   À chaque requête, AuthController::currentUser() vérifie que la ligne existe et n'est pas
--   révoquée : « Déconnecter cet appareil » prend donc effet à la requête suivante de l'appareil.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS appareil_session (
    id_appareil        INT          NOT NULL AUTO_INCREMENT,
    id_utilisateur     INT          NOT NULL,
    jeton_hash         CHAR(64)     NOT NULL,             -- hash('sha256', jeton gardé dans $_SESSION)
    type_appareil      ENUM('ordinateur','mobile','tablette') NOT NULL DEFAULT 'ordinateur',
    navigateur         VARCHAR(40)  NOT NULL DEFAULT 'Navigateur inconnu',
    systeme            VARCHAR(40)  NOT NULL DEFAULT 'Système inconnu',
    ip                 VARCHAR(45)  NULL,
    methode            ENUM('mot_de_passe','visage','qr_code') NOT NULL DEFAULT 'mot_de_passe',
    date_connexion     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    derniere_activite  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_revocation    DATETIME     NULL,                 -- NULL = session encore autorisée
    PRIMARY KEY (id_appareil),
    UNIQUE KEY uq_appareil_jeton (jeton_hash),
    KEY idx_appareil_user (id_utilisateur, date_revocation, derniere_activite),
    CONSTRAINT fk_appareil_utilisateur FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateur (id_utilisateur) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- connexion_qr : « Se connecter avec QR Code » (principe de WhatsApp Web).
--   Le QR contient un jeton aléatoire (jamais de mot de passe ni d'identifiant de session) ;
--   seuls les hachages du jeton, du code court de secours et du secret du demandeur sont stockés.
--   Cycle : en_attente → scanne → confirme → utilise   (ou refuse / expire). Une seule utilisation.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS connexion_qr (
    id_connexion_qr    INT          NOT NULL AUTO_INCREMENT,
    token_hash         CHAR(64)     NOT NULL,             -- hash('sha256', jeton du QR)
    code_hash          CHAR(64)     NOT NULL,             -- hash('sha256', code court à 8 caractères)
    demandeur_hash     CHAR(64)     NOT NULL,             -- hash du secret gardé dans la session du nouvel appareil
    statut             ENUM('en_attente','scanne','confirme','refuse','utilise','expire') NOT NULL DEFAULT 'en_attente',
    id_utilisateur     INT          NULL,                 -- compte qui a scanné (renseigné au scan)
    type_appareil      ENUM('ordinateur','mobile','tablette') NOT NULL DEFAULT 'ordinateur',
    navigateur         VARCHAR(40)  NOT NULL DEFAULT 'Navigateur inconnu',
    systeme            VARCHAR(40)  NOT NULL DEFAULT 'Système inconnu',
    ip                 VARCHAR(45)  NULL,
    date_creation      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_expiration    DATETIME     NOT NULL,             -- création + 60 s, puis scan + 2 min
    date_scan          DATETIME     NULL,
    date_confirmation  DATETIME     NULL,
    date_utilisation   DATETIME     NULL,
    PRIMARY KEY (id_connexion_qr),
    UNIQUE KEY uq_qr_token (token_hash),
    UNIQUE KEY uq_qr_code (code_hash),
    KEY idx_qr_demandeur (demandeur_hash),
    KEY idx_qr_creation (date_creation),
    CONSTRAINT fk_qr_utilisateur FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateur (id_utilisateur) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
