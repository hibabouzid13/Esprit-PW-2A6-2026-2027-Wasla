<?php
/**
 * controllers/Export.php — export de listes en CSV (Excel) ou en PDF (commun).
 * Rangé dans controllers/ pour le chargement automatique ; ce n'est pas un contrôleur de page.
 *
 *   Export::csv('citoyens', $entetes, $lignes);                      → citoyens-2026-11-30.csv
 *   Export::pdf('citoyens', 'Titre', 'Sous-titre', $entetes, $lignes, $largeurs);
 *
 * - CSV : séparateur « ; » et UTF-8 avec BOM, pour qu'Excel (réglages français) ouvre le fichier
 *   directement avec les accents. Protection contre l'injection de formules : une cellule qui
 *   commence par = + - @ est préfixée d'une apostrophe (sinon Excel l'exécuterait).
 * - PDF : bibliothèque FPDF 1.86 (lib/fpdf, licence libre), A4 paysage, en-tête WASLA,
 *   numéros de page. Aucune donnée n'est envoyée à un service extérieur.
 */

declare(strict_types=1);

final class Export
{
    /** Nom de fichier sûr : lettres, chiffres et tirets, suivi de la date du jour. */
    private static function nomFichier(string $base, string $extension): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($base)), '-') ?: 'export';
        return $base . '-' . date('Y-m-d') . '.' . $extension;
    }

    /** Une cellule ne doit jamais être interprétée comme une formule par Excel. */
    private static function cellule(mixed $value): string
    {
        $text = (string) $value;
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'" . $text : $text;
    }

    /**
     * Comptes utilisateurs → en-têtes, lignes et largeurs PDF (même tableau pour CSV et PDF).
     * Le mot de passe (haché) n'est JAMAIS exporté.
     *
     * @param UserModel[]          $users
     * @param array<int, int>|null $nbFactures  id_utilisateur => nombre de factures (colonne ajoutée si fourni)
     * @return array{0: list<string>, 1: list<list<string>>, 2: list<int>}
     */
    public static function tableauUtilisateurs(array $users, ?array $nbFactures = null): array
    {
        $entetes = ['Nom', 'Prénom', 'E-mail', 'Téléphone', 'Gouvernorat', 'Rôle', 'Statut', 'Inscription', 'Dernière connexion'];
        $largeurs = [30, 28, 58, 24, 26, 30, 18, 22, 32];
        if ($nbFactures !== null) {
            $entetes[] = 'Factures';
            $largeurs = [28, 26, 54, 23, 25, 22, 18, 22, 30, 15];
        }
        $lignes = [];
        foreach ($users as $u) {
            $ligne = [
                $u->getNom(),
                $u->getPrenom(),
                $u->getEmail(),
                $u->getTelephone() ?: '—',
                $u->getNomZone() ?? '—',
                roleLabel($u->getRole()),
                $u->getStatutCompte() === 'actif' ? 'Actif' : 'Suspendu',
                dateFr($u->getDateInscription()),
                $u->getDerniereConnexion() ? dateFr($u->getDerniereConnexion(), true) : 'Jamais',
            ];
            if ($nbFactures !== null) {
                $ligne[] = (string) ($nbFactures[$u->getIdUtilisateur()] ?? 0);
            }
            $lignes[] = $ligne;
        }
        return [$entetes, $lignes, $largeurs];
    }

    /**
     * @param list<string>       $entetes
     * @param list<list<mixed>>  $lignes
     */
    public static function csv(string $base, array $entetes, array $lignes): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . self::nomFichier($base, 'csv') . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");   // BOM : Excel reconnaît l'UTF-8 (accents corrects)
        fputcsv($out, array_map([self::class, 'cellule'], $entetes), ';', '"', '');
        foreach ($lignes as $ligne) {
            fputcsv($out, array_map([self::class, 'cellule'], $ligne), ';', '"', '');
        }
        fclose($out);
        exit;
    }

    /**
     * @param list<string>       $entetes
     * @param list<list<mixed>>  $lignes
     * @param list<int>          $largeurs  largeur de chaque colonne en mm (total ≈ 277 en paysage)
     */
    public static function pdf(string $base, string $titre, string $sousTitre, array $entetes, array $lignes, array $largeurs): never
    {
        require_once __DIR__ . '/../lib/fpdf/fpdf.php';
        $pdf = new WaslaPdf('L', 'mm', 'A4');
        $pdf->titre = $titre;
        $pdf->sousTitre = $sousTitre;
        $pdf->SetTitle(WaslaPdf::texte($titre));
        $pdf->SetAuthor('WASLA');
        $pdf->AliasNbPages();
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();

        $enteteTableau = function () use ($pdf, $entetes, $largeurs): void {
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->SetFillColor(0, 59, 92);          // bleu marine WASLA
            $pdf->SetTextColor(255, 255, 255);
            foreach ($entetes as $i => $entete) {
                $pdf->Cell($largeurs[$i], 8, WaslaPdf::texte($entete), 0, 0, 'L', true);
            }
            $pdf->Ln();
            $pdf->SetFont('Helvetica', '', 8);
            $pdf->SetTextColor(16, 42, 67);
        };
        $enteteTableau();

        foreach ($lignes as $n => $ligne) {
            if ($pdf->GetY() > 190) {                // nouvelle page : on répète l'en-tête du tableau
                $pdf->AddPage();
                $enteteTableau();
            }
            $pdf->SetFillColor(...($n % 2 === 0 ? [255, 255, 255] : [234, 244, 251]));
            foreach ($ligne as $i => $value) {
                $pdf->Cell($largeurs[$i], 7, WaslaPdf::couper((string) $value, $largeurs[$i], $pdf), 0, 0, 'L', true);
            }
            $pdf->Ln();
        }
        if ($lignes === []) {
            $pdf->Cell(0, 10, WaslaPdf::texte('Aucun compte ne correspond aux filtres.'), 0, 1);
        }
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', 'I', 8);
        $pdf->SetTextColor(82, 101, 121);
        $pdf->Cell(0, 6, WaslaPdf::texte(count($lignes) . ' compte' . (count($lignes) > 1 ? 's' : '') . ' exporté' . (count($lignes) > 1 ? 's' : '') . '.'), 0, 1);

        header('Cache-Control: no-store');
        $pdf->Output('D', self::nomFichier($base, 'pdf'));
        exit;
    }
}

/** Page PDF aux couleurs de WASLA (en-tête, pied de page numéroté). */
if (!class_exists('WaslaPdf', false)) {
    require_once __DIR__ . '/../lib/fpdf/fpdf.php';

    class WaslaPdf extends FPDF
    {
        public string $titre = '';
        public string $sousTitre = '';

        /** FPDF utilise l'encodage Windows-1252 : conversion depuis l'UTF-8 (accents français). */
        public static function texte(string $text): string
        {
            $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT', $text);
            return $converted === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;
        }

        /** Texte raccourci avec « … » s'il dépasse la largeur de la colonne. */
        public static function couper(string $text, float $largeur, FPDF $pdf): string
        {
            $text = self::texte($text);
            $max = $largeur - 2;
            if ($pdf->GetStringWidth($text) <= $max) {
                return $text;
            }
            while ($text !== '' && $pdf->GetStringWidth($text . '...') > $max) {
                $text = substr($text, 0, -1);
            }
            return $text . '...';
        }

        public function Header(): void
        {
            $this->SetFont('Helvetica', 'B', 18);
            $this->SetTextColor(0, 59, 92);
            $this->Cell(30, 10, 'WASLA', 0, 0);
            $this->SetFont('Helvetica', 'B', 13);
            $this->Cell(0, 10, self::texte($this->titre), 0, 1, 'R');
            $this->SetFont('Helvetica', '', 8.5);
            $this->SetTextColor(82, 101, 121);
            $this->Cell(0, 5, self::texte($this->sousTitre), 0, 1, 'R');
            $this->SetDrawColor(115, 209, 61);       // vert WASLA
            $this->SetLineWidth(0.8);
            $this->Line(10, $this->GetY() + 2, 287, $this->GetY() + 2);
            $this->Ln(6);
        }

        public function Footer(): void
        {
            $this->SetY(-12);
            $this->SetFont('Helvetica', 'I', 7.5);
            $this->SetTextColor(82, 101, 121);
            $this->Cell(0, 6, self::texte('WASLA — document confidentiel (données personnelles), généré le ' . date('d/m/Y à H:i')), 0, 0, 'L');
            $this->Cell(0, 6, 'Page ' . $this->PageNo() . ' / {nb}', 0, 0, 'R');
        }
    }
}
