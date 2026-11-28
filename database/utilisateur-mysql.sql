-- =====================================================================
-- WASLA — utilisateur MySQL dédié à l'application (principe du MOINDRE PRIVILÈGE)
-- ---------------------------------------------------------------------
-- Pourquoi : avec « root », une faille (injection SQL, bug) donnerait TOUS les droits sur
-- TOUT le serveur MySQL (supprimer des bases, créer des comptes…). « wasla_app » ne peut que
-- lire et modifier les DONNÉES de la base wasla : ni DROP, ni ALTER, ni accès aux autres bases.
--
-- Utilisation (facultative en développement) :
--   1. Remplacer CHANGER_CE_MOT_DE_PASSE par un mot de passe long et unique.
--   2. phpMyAdmin → onglet SQL → coller ce fichier → Exécuter (en tant que root).
--   3. Créer config/database.local.php (ignoré par Git) :
--        <?php return ['user' => 'wasla_app', 'pass' => 'le même mot de passe'];
--
-- Les changements de structure (wasla.sql) se font toujours avec root dans phpMyAdmin.
-- =====================================================================

CREATE USER IF NOT EXISTS 'wasla_app'@'localhost' IDENTIFIED BY 'CHANGER_CE_MOT_DE_PASSE';

-- Uniquement les données de la base wasla
GRANT SELECT, INSERT, UPDATE, DELETE ON wasla.* TO 'wasla_app'@'localhost';

FLUSH PRIVILEGES;
