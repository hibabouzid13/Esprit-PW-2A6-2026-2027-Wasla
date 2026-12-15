<?php
/**
 * controllers/LectureFactureController.php — métier avancé du Module 2 (Hiba) :
 * lire la PHOTO d'une facture STEG / SONEDE avec Google Gemini Vision pour pré-remplir le formulaire d'ajout.
 *
 * Parcours (route facture-lire-photo, POST + CSRF, réponse JSON) :
 *   1. verifierImage() : vraie image JPG / PNG / WebP (type réel du contenu, dimensions), 5 Mo au plus ;
 *   2. appel à Gemini (generateContent) avec l'image et un FORMAT DE RÉPONSE JSON imposé (responseSchema) ;
 *   3. nettoyer() : chaque valeur lue est revérifiée avec les MÊMES règles que le formulaire
 *      (FactureController::referencesErrors, quantiteError, montantError, dateErrors). Une valeur douteuse
 *      est laissée vide : le citoyen la saisit lui-même. RIEN n'est enregistré ici : le citoyen vérifie,
 *      corrige puis valide le formulaire normal (FactureController::create()).
 *
 * Confidentialité : la photo n'est jamais enregistrée (ni fichier, ni base) ; PHP efface le fichier
 * temporaire à la fin de la requête. Clé Gemini : celle de Wasel (config/wasel.local.php, ignoré par Git).
 */

declare(strict_types=1);

class LectureFactureController
{
    private const API_URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /** Photo : 5 Mo au plus, formats acceptés par Gemini et par les téléphones. */
    public const TAILLE_MAX = 5 * 1024 * 1024;
    public const TYPES_IMAGE = ['image/jpeg', 'image/png', 'image/webp'];
    private const COTE_MIN = 200;
    private const COTE_MAX = 10000;

    /** Anti-abus (quota gratuit de Gemini) : au plus 20 lectures par heure et par session. */
    private const RATE_MAX = 20;
    private const RATE_WINDOW = 3600;

    /** Champs du formulaire que Gemini peut remplir (le statut reste au choix du citoyen). */
    public const CHAMPS = ['type_ressource', 'reference_abonnement', 'reference_paiement', 'periode_debut',
                           'periode_fin', 'quantite', 'montant', 'date_echeance'];

    /** La lecture par photo est-elle disponible (clé Gemini présente) ? */
    public static function estConfigure(): bool
    {
        return WaselController::config()['api_key'] !== '';
    }

    /**
     * Lit la photo envoyée ($_FILES['photo']).
     * @param mixed $fichier entrée de $_FILES
     * @return array{ok: bool, champs?: array<string, string>, remplis?: int, error?: string}
     */
    public function lire(mixed $fichier): array
    {
        if (!self::estConfigure()) {
            return ['ok' => false, 'error' => 'La lecture de photo n\'est pas configurée sur ce site.'];
        }
        $image = self::verifierImage($fichier);
        if (isset($image['error'])) {
            return ['ok' => false, 'error' => $image['error']];
        }
        if (!self::autoriserLecture()) {
            return ['ok' => false, 'error' => 'Trop de photos lues pour le moment. Réessayez dans une heure ou remplissez le formulaire à la main.'];
        }

        $conf = WaselController::config();
        $corps = self::requete($image['mime'], $image['data']);
        $resultat = ['ok' => false, 'error' => 'La lecture de la photo est momentanément indisponible. Remplissez le formulaire à la main.'];
        foreach ($conf['models'] as $modele) {   // modèle suivant si Google est surchargé
            $resultat = self::appelerGemini($conf['api_key'], $modele, $corps);
            if ($resultat['ok'] || empty($resultat['retry'])) {
                break;
            }
        }
        if (!$resultat['ok']) {
            return ['ok' => false, 'error' => $resultat['error']];
        }
        $lu = $resultat['data'];
        if (($lu['est_facture'] ?? false) !== true) {
            return ['ok' => false, 'error' => 'Cette photo ne ressemble pas à une facture STEG ou SONEDE. Essayez une photo plus nette de la facture entière.'];
        }
        $champs = self::nettoyer($lu, date('Y-m-d'));
        $remplis = count(array_filter($champs, fn ($v) => $v !== ''));
        if ($remplis === 0) {
            return ['ok' => false, 'error' => 'Aucune information lisible sur cette photo. Essayez une photo plus nette, bien éclairée et droite.'];
        }
        return ['ok' => true, 'champs' => $champs, 'remplis' => $remplis];
    }

    /**
     * RÈGLE DE SÉCURITÉ : le fichier reçu est-il une vraie image acceptable ?
     * Le type est lu dans le CONTENU du fichier (pas dans son nom ni dans ce que dit le navigateur).
     * @param mixed $fichier entrée de $_FILES
     * @return array{mime?: string, data?: string, error?: string}
     */
    public static function verifierImage(mixed $fichier, bool $televerse = true): array
    {
        if (!is_array($fichier) || !isset($fichier['error'], $fichier['tmp_name']) || is_array($fichier['error'])) {
            return ['error' => 'Choisissez une photo de votre facture.'];
        }
        if ($fichier['error'] === UPLOAD_ERR_INI_SIZE || $fichier['error'] === UPLOAD_ERR_FORM_SIZE) {
            return ['error' => 'Photo trop lourde (5 Mo au maximum).'];
        }
        if ($fichier['error'] !== UPLOAD_ERR_OK) {
            return ['error' => $fichier['error'] === UPLOAD_ERR_NO_FILE ? 'Choisissez une photo de votre facture.' : 'La photo n\'a pas pu être envoyée. Réessayez.'];
        }
        $chemin = (string) $fichier['tmp_name'];
        if (($televerse && !is_uploaded_file($chemin)) || !is_file($chemin)) {
            return ['error' => 'La photo n\'a pas pu être envoyée. Réessayez.'];
        }
        $taille = (int) filesize($chemin);
        if ($taille <= 0 || $taille > self::TAILLE_MAX) {
            return ['error' => 'Photo trop lourde (5 Mo au maximum).'];
        }
        $infos = @getimagesize($chemin);
        $mime = function_exists('finfo_open') ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($chemin) : (string) ($infos['mime'] ?? '');
        if ($infos === false || !in_array($mime, self::TYPES_IMAGE, true) || ($infos['mime'] ?? '') !== $mime) {
            return ['error' => 'Ce fichier n\'est pas une photo valide (JPG, PNG ou WebP).'];
        }
        [$largeur, $hauteur] = $infos;
        if ($largeur < self::COTE_MIN || $hauteur < self::COTE_MIN) {
            return ['error' => 'Photo trop petite pour être lue (200 × 200 pixels au minimum).'];
        }
        if ($largeur > self::COTE_MAX || $hauteur > self::COTE_MAX) {
            return ['error' => 'Photo trop grande (10 000 pixels de côté au maximum).'];
        }
        $data = file_get_contents($chemin);
        if ($data === false) {
            return ['error' => 'La photo n\'a pas pu être lue. Réessayez.'];
        }
        return ['mime' => $mime, 'data' => $data];
    }

    /**
     * RÈGLE MÉTIER : ne garde que les valeurs lues qui respectent les règles du formulaire.
     * @param array<string, mixed> $lu réponse JSON de Gemini
     * @return array<string, string> les 8 champs du formulaire ('' = non lu ou douteux)
     */
    public static function nettoyer(array $lu, string $aujourdhui): array
    {
        $texte = fn (string $k): string => is_string($lu[$k] ?? null) ? trim($lu[$k]) : '';
        $champs = array_fill_keys(self::CHAMPS, '');

        $type = $texte('type_ressource');
        $champs['type_ressource'] = in_array($type, FactureModel::TYPES, true) ? $type : '';
        $type = $champs['type_ressource'];

        // Références : chiffres seulement, longueur selon le fournisseur
        $abo = (string) preg_replace('/[\s.\-\/]+/', '', $texte('reference_abonnement'));
        $paie = (string) preg_replace('/[\s.\-\/]+/', '', $texte('reference_paiement'));
        $erreurs = FactureController::referencesErrors($abo, $paie, $type);
        $champs['reference_abonnement'] = $abo !== '' && !isset($erreurs['reference_abonnement']) ? $abo : '';
        $champs['reference_paiement'] = $paie !== '' && !isset($erreurs['reference_paiement']) ? $paie : '';

        // Nombres : Gemini renvoie un nombre JSON ; on le remet au format du formulaire
        $nombre = fn (string $k, int $dec): string => is_int($lu[$k] ?? null) || is_float($lu[$k] ?? null)
            ? rtrim(rtrim(number_format((float) $lu[$k], $dec, '.', ''), '0'), '.') : '';
        $qte = $nombre('quantite', 2);
        $champs['quantite'] = $qte !== '' && $type !== '' && FactureController::quantiteError($qte, $type) === null ? $qte : '';
        $montant = $nombre('montant', 3);
        $champs['montant'] = $montant !== '' && FactureController::montantError($montant) === null ? $montant : '';

        // Dates AAAA-MM-JJ réelles, puis règles de période et d'échéance du formulaire
        $date = function (string $k) use ($texte): string {
            $v = $texte($k);
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            return $d !== false && $d->format('Y-m-d') === $v ? $v : '';
        };
        [$debut, $fin, $echeance] = [$date('periode_debut'), $date('periode_fin'), $date('date_echeance')];
        $erreurs = FactureController::dateErrors($debut, $fin, $echeance, $type, $aujourdhui);
        if (isset($erreurs['periode_fin']) && $debut !== '' && $fin !== '' && $debut >= $fin) {
            [$debut, $fin] = ['', ''];   // période incohérente : on ne garde ni l'un ni l'autre
        }
        $champs['periode_debut'] = isset($erreurs['periode_debut']) ? '' : $debut;
        $champs['periode_fin'] = isset($erreurs['periode_fin']) ? '' : $fin;
        $champs['date_echeance'] = isset($erreurs['date_echeance']) || $champs['periode_fin'] === '' ? '' : $echeance;
        return $champs;
    }

    /**
     * Corps de la requête Gemini : l'image, la consigne et le format JSON attendu.
     * @return array<string, mixed>
     */
    private static function requete(string $mime, string $data): array
    {
        $texte = ['type' => 'STRING'];
        $consigne = <<<TXT
Tu lis la photo d'une facture tunisienne d'électricité (STEG) ou d'eau (SONEDE) et tu recopies ses informations.
Règles :
- est_facture : true seulement si l'image est bien une facture STEG ou SONEDE.
- type_ressource : "electricite" pour la STEG (consommation en kWh), "eau" pour la SONEDE (consommation en m³), sinon "inconnu".
- reference_abonnement : la référence (ou numéro) d'abonnement / de contrat / de police, en chiffres seulement.
- reference_paiement : la référence de paiement du talon détachable en bas de la facture, en chiffres seulement.
- periode_debut et periode_fin : la période de consommation facturée, au format AAAA-MM-JJ.
- quantite : la consommation totale de la période (kWh ou m³), en nombre.
- montant : le montant TOTAL à payer en dinars (TND), en nombre (ex. 87.456).
- date_echeance : la date limite de paiement, au format AAAA-MM-JJ.
Recopie exactement ce qui est imprimé. Si une information est absente, illisible ou incertaine, mets "" (ou 0 pour un nombre). N'invente jamais.
TXT;
        return [
            'contents' => [[
                'role'  => 'user',
                'parts' => [
                    ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($data)]],
                    ['text' => $consigne],
                ],
            ]],
            'generationConfig' => [
                'temperature'      => 0,
                'responseMimeType' => 'application/json',
                'responseSchema'   => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'est_facture'          => ['type' => 'BOOLEAN'],
                        'type_ressource'       => ['type' => 'STRING', 'enum' => ['electricite', 'eau', 'inconnu']],
                        'reference_abonnement' => $texte,
                        'reference_paiement'   => $texte,
                        'periode_debut'        => $texte,
                        'periode_fin'          => $texte,
                        'quantite'             => ['type' => 'NUMBER'],
                        'montant'              => ['type' => 'NUMBER'],
                        'date_echeance'        => $texte,
                    ],
                    'required' => ['est_facture', 'type_ressource', 'reference_abonnement', 'reference_paiement',
                                   'periode_debut', 'periode_fin', 'quantite', 'montant', 'date_echeance'],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $corps
     * @return array{ok: bool, data?: array<string, mixed>, error?: string, retry?: bool}
     */
    private static function appelerGemini(string $cle, string $modele, array $corps): array
    {
        // Délai plus long que pour Wasel : l'analyse d'une image prend quelques secondes
        $rep = HttpClient::postJson(
            sprintf(self::API_URL, $modele),
            ['Content-Type: application/json', 'x-goog-api-key: ' . $cle],
            (string) json_encode($corps, JSON_UNESCAPED_UNICODE),
            40
        );
        if ($rep['body'] === null) {
            error_log('Lecture facture / Gemini (' . $modele . ') : erreur réseau — ' . $rep['error']);
            return ['ok' => false, 'retry' => $rep['timeout'], 'error' => 'Impossible de joindre le service de lecture (connexion Internet ?).'];
        }
        if ($rep['status'] !== 200) {
            // Détail technique dans le journal PHP uniquement (sans l'image)
            error_log('Lecture facture / Gemini (' . $modele . ') : HTTP ' . $rep['status'] . ' — ' . mb_substr($rep['body'], 0, 300));
            return [
                'ok'    => false,
                'retry' => in_array($rep['status'], [404, 429, 500, 503, 504], true),
                'error' => $rep['status'] === 429
                    ? 'Le service de lecture a atteint sa limite gratuite. Réessayez dans une minute.'
                    : 'La lecture de la photo est momentanément indisponible. Remplissez le formulaire à la main.',
            ];
        }
        $reponse = json_decode($rep['body'], true);
        $texte = '';
        foreach ((array) ($reponse['candidates'][0]['content']['parts'] ?? []) as $part) {
            if (is_array($part) && is_string($part['text'] ?? null) && empty($part['thought'])) {
                $texte .= $part['text'];
            }
        }
        $data = json_decode(trim($texte), true);
        if (!is_array($data)) {
            error_log('Lecture facture / Gemini (' . $modele . ') : réponse non JSON');
            return ['ok' => false, 'retry' => true, 'error' => 'La photo n\'a pas pu être lue. Essayez une photo plus nette.'];
        }
        return ['ok' => true, 'data' => $data];
    }

    /** Fenêtre glissante simple stockée en session (comme Wasel). */
    private static function autoriserLecture(): bool
    {
        $now = time();
        $hits = array_values(array_filter(
            is_array($_SESSION['lecture_facture_hits'] ?? null) ? $_SESSION['lecture_facture_hits'] : [],
            fn ($t) => is_int($t) && $t > $now - self::RATE_WINDOW
        ));
        if (count($hits) >= self::RATE_MAX) {
            $_SESSION['lecture_facture_hits'] = $hits;
            return false;
        }
        $hits[] = $now;
        $_SESSION['lecture_facture_hits'] = $hits;
        return true;
    }
}
