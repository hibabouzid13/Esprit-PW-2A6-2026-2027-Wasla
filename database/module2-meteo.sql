-- =====================================================================
-- WASLA — module2-meteo.sql (Module 2, Hiba)
-- Ajoute UNIQUEMENT les colonnes météo de la table « analyse_facture » à une base « wasla »
-- existante, sans toucher aux données (ADD COLUMN IF NOT EXISTS : on peut l'exécuter 2 fois).
-- Les mêmes colonnes sont aussi dans database/wasla.sql (installation complète).
--
-- Import : phpMyAdmin → base « wasla » → onglet SQL → coller ce fichier → Exécuter.
-- Métier : l'analyse d'une facture croise l'écart avec la facture précédente et la météo
-- de la période (API Open-Meteo), voir AnalyseFactureController et MeteoController.
-- =====================================================================

SET NAMES utf8mb4;
USE wasla;

ALTER TABLE analyse_facture
    ADD COLUMN IF NOT EXISTS gouvernorat  VARCHAR(100) NULL AFTER recommandation,
    ADD COLUMN IF NOT EXISTS temp_moyenne DECIMAL(4,1) NULL AFTER gouvernorat,
    ADD COLUMN IF NOT EXISTS temp_max     DECIMAL(4,1) NULL AFTER temp_moyenne,
    ADD COLUMN IF NOT EXISTS temp_min     DECIMAL(4,1) NULL AFTER temp_max,
    ADD COLUMN IF NOT EXISTS jours_chauds SMALLINT     NULL AFTER temp_min,
    ADD COLUMN IF NOT EXISTS jours_froids SMALLINT     NULL AFTER jours_chauds,
    ADD COLUMN IF NOT EXISTS ecart_temp   DECIMAL(4,1) NULL AFTER jours_froids;

-- Contrainte ajoutée seulement si elle n'existe pas encore (MariaDB / XAMPP)
ALTER TABLE analyse_facture
    ADD CONSTRAINT IF NOT EXISTS chk_analyse_jours
        CHECK ((jours_chauds IS NULL OR jours_chauds >= 0) AND (jours_froids IS NULL OR jours_froids >= 0));
