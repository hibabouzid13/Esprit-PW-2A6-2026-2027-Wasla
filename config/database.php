<?php
/**
 * config/database.php
 * Connexion PDO sécurisée — patron Singleton (workshop « Sessions et Sécurité », partie 2).
 *
 * Une seule connexion est créée par requête puis partagée par tous les contrôleurs :
 *     $this->db = Database::getConnexion();
 *
 * Par défaut : root sans mot de passe (Laragon / XAMPP / WAMP), pour que tout le monde démarre sans rien configurer.
 *
 * Moindre privilège (recommandé) : créer l'utilisateur MySQL « wasla_app » avec database/utilisateur-mysql.sql
 * (droits SELECT/INSERT/UPDATE/DELETE sur la base wasla uniquement), puis créer config/database.local.php :
 *     <?php return ['user' => 'wasla_app', 'pass' => 'le mot de passe choisi'];
 * Ce fichier est ignoré par Git : le mot de passe ne part jamais sur GitHub.
 */

declare(strict_types=1);

class Database
{
    private const DB_HOST = 'localhost';
    private const DB_NAME = 'wasla';
    private const DB_USER = 'root';
    private const DB_PASS = '';

    private static ?PDO $pdo = null;

    /** @return array{host: string, name: string, user: string, pass: string} */
    private static function parametres(): array
    {
        $local = __DIR__ . '/database.local.php';
        $conf = is_file($local) ? require $local : [];
        $conf = is_array($conf) ? $conf : [];
        $texte = fn (string $cle, string $defaut) => is_string($conf[$cle] ?? null) ? $conf[$cle] : $defaut;
        return [
            'host' => $texte('host', self::DB_HOST),
            'name' => $texte('name', self::DB_NAME),
            'user' => $texte('user', self::DB_USER),
            'pass' => $texte('pass', self::DB_PASS),
        ];
    }

    public static function getConnexion(): PDO
    {
        if (self::$pdo === null) {
            $p = self::parametres();
            try {
                self::$pdo = new PDO(
                    'mysql:host=' . $p['host'] . ';dbname=' . $p['name'] . ';charset=utf8mb4',
                    $p['user'],
                    $p['pass'],
                    [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // erreur SQL = exception
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false,                  // vraies requêtes préparées (anti injection SQL)
                    ]
                );
            } catch (PDOException $e) {
                // On n'affiche jamais le détail technique au visiteur
                error_log('Connexion MySQL impossible : ' . $e->getMessage());
                http_response_code(500);
                die('Erreur : connexion à la base de données impossible. Vérifiez que MySQL est démarré '
                  . 'et que la base « wasla » a été importée (database/wasla.sql).');
            }
        }
        return self::$pdo;
    }
}
