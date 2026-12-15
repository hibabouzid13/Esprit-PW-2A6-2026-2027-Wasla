-- =====================================================================
-- WASLA — module2-paiement.sql (Module 2, Hiba)
-- Ajoute UNIQUEMENT la table « paiement » (paiement en ligne des factures via Stripe, mode test)
-- à une base « wasla » existante, sans toucher aux données (CREATE TABLE IF NOT EXISTS).
-- La même table est aussi dans database/wasla.sql (installation complète).
--
-- Import : phpMyAdmin → base « wasla » → onglet SQL → coller ce fichier → Exécuter.
-- Sans cette table, la page d'une facture s'affiche normalement, sans le paiement en ligne.
-- =====================================================================

SET NAMES utf8mb4;
USE wasla;

CREATE TABLE IF NOT EXISTS paiement (
    id_paiement     INT           NOT NULL AUTO_INCREMENT,
    id_facture      INT           NOT NULL,
    stripe_session  VARCHAR(255)  NOT NULL,              -- identifiant de la session Stripe Checkout (cs_test_…)
    stripe_paiement VARCHAR(255)  NULL,                  -- identifiant du paiement Stripe (pi_…), une fois payé
    montant         DECIMAL(10,3) NOT NULL,              -- montant de la facture en dinars
    montant_stripe  INT           NOT NULL,              -- montant envoyé à Stripe (millimes ou centimes)
    devise          ENUM('tnd','eur') NOT NULL DEFAULT 'tnd',
    statut          ENUM('en_attente','payee','annulee') NOT NULL DEFAULT 'en_attente',
    date_creation   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_paiement   DATETIME      NULL,
    PRIMARY KEY (id_paiement),
    UNIQUE KEY uq_paiement_session (stripe_session),     -- un paiement Stripe n'est jamais compté deux fois
    KEY idx_paiement_facture_statut (id_facture, statut),
    CONSTRAINT chk_paiement_montant CHECK (montant > 0 AND montant_stripe > 0),
    CONSTRAINT chk_paiement_date CHECK (statut <> 'payee' OR date_paiement IS NOT NULL),
    CONSTRAINT fk_paiement_facture FOREIGN KEY (id_facture)
        REFERENCES facture (id_facture) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
