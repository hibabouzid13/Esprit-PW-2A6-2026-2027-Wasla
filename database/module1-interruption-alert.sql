-- =====================================================================
-- Migration Module 1 (Houssem) — métiers simples « Mes lieux » et « Mes alertes »
-- À importer UNE fois sur une base WASLA existante (phpMyAdmin → Importer),
-- sans réimporter wasla.sql. Ne supprime et ne vide aucune donnée.
-- (Une nouvelle installation avec wasla.sql contient déjà ces colonnes.)
-- =====================================================================

-- Lieu suivi : possibilité de mettre ses alertes en pause sans supprimer le lieu
ALTER TABLE lieu_suivi
    ADD COLUMN IF NOT EXISTS actif TINYINT(1) NOT NULL DEFAULT 1 AFTER quartier;

-- Préférences : choisir l'eau, l'électricité et « uniquement mes lieux »
ALTER TABLE preference_alerte
    ADD COLUMN IF NOT EXISTS alerte_eau           TINYINT(1) NOT NULL DEFAULT 1 AFTER id_utilisateur,
    ADD COLUMN IF NOT EXISTS alerte_electricite   TINYINT(1) NOT NULL DEFAULT 1 AFTER alerte_eau,
    ADD COLUMN IF NOT EXISTS uniquement_mes_lieux TINYINT(1) NOT NULL DEFAULT 1 AFTER alerte_electricite;
