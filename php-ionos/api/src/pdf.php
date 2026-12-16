<?php
/**
 * Impression PDF des documents (FPDF) : en-tête société, bloc tiers, lignes, récapitulatif TVA, totaux,
 * montant en lettres et pied de page légal — même mise en page que la version Java.
 */

require_once __DIR__ . '/../lib/fpdf/fpdf.php';

function pdf_txt(?string $s): string
{
    if ($s === null) {
        return '';
    }
    $out = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
    return $out === false ? utf8_decode_safe($s) : $out;
}

function utf8_decode_safe(string $s): string
{
    return mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8');
}

class GestcomPdf extends FPDF
{
    const PRIMARY = [30, 64, 120];
    const HEADER_BG = [232, 238, 247];
    const BORDER = [200, 206, 216];
    const MUTED = [110, 117, 130];
    const PT = 0.3528; // 1 pt en mm

    public string $mentions = '';
    public string $piedDePage = '';

    public function font(float $size, string $style = '', array $color = [0, 0, 0]): void
    {
        $this->SetFont('Helvetica', $style, $size);
        $this->SetTextColor($color[0], $color[1], $color[2]);
    }

    public function Footer(): void
    {
        $center = $this->w / 2;
        $y = $this->h - 25.4 + 20 * self::PT;
        $this->font(8, '', self::MUTED);
        if ($this->piedDePage !== '') {
            $this->centered($this->piedDePage, $center, $y);
            $y += 11 * self::PT;
        }
        $this->centered($this->mentions, $center, $y);
        $page = pdf_txt('Page ' . $this->PageNo());
        $this->Text($this->w - $this->rMargin - $this->GetStringWidth($page), $y + 11 * self::PT, $page);
    }

    private function centered(string $text, float $center, float $y): void
    {
        $t = pdf_txt($text);
        // Réduit la taille si le texte dépasse la largeur utile
        $max = $this->w - $this->lMargin - $this->rMargin;
        $size = $this->FontSizePt;
        while ($this->GetStringWidth($t) > $max && $size > 5) {
            $size -= 0.5;
            $this->SetFontSize($size);
        }
        $this->Text($center - $this->GetStringWidth($t) / 2, $y, $t);
        $this->SetFontSize(8);
    }

    /** Paragraphe multi-lignes dans une colonne ; renvoie la hauteur utilisée. */
    public function para(float $x, float $y, float $w, string $text, float $size, string $style = '', array $color = [0, 0, 0], string $align = 'L'): float
    {
        $this->font($size, $style, $color);
        $lh = $size * self::PT * 1.5;
        $this->SetXY($x, $y);
        $this->MultiCell($w, $lh, pdf_txt($text), 0, $align);
        return $this->GetY() - $y;
    }

    /** Nombre de lignes qu'occupe un texte dans une largeur donnée (police courante). */
    public function nbLines(float $w, string $txt): int
    {
        $cw = $this->CurrentFont['cw'];
        $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s = str_replace("\r", '', $txt);
        $nb = strlen($s);
        if ($nb > 0 && $s[$nb - 1] === "\n") {
            $nb--;
        }
        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $nl = 1;
        while ($i < $nb) {
            $c = $s[$i];
            if ($c === "\n") {
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
                continue;
            }
            if ($c === ' ') {
                $sep = $i;
            }
            $l += $cw[$c] ?? 500;
            if ($l > $wmax) {
                if ($sep === -1) {
                    if ($i === $j) {
                        $i++;
                    }
                } else {
                    $i = $sep + 1;
                }
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
            } else {
                $i++;
            }
        }
        return $nl;
    }

    /**
     * Ligne de tableau : $cells = [[texte, align]], $widths en mm. Options : fill (rgb), font [size, style, color].
     */
    public function row(float $x, array $widths, array $cells, array $opt = []): void
    {
        $size = $opt['size'] ?? 9;
        $style = $opt['style'] ?? '';
        $color = $opt['color'] ?? [0, 0, 0];
        $pad = ($opt['padding'] ?? 4) * self::PT;
        $this->font($size, $style, $color);
        $lh = $size * self::PT * 1.35;
        $this->cMargin = $pad;
        $nb = 1;
        foreach ($cells as $k => $c) {
            $nb = max($nb, $this->nbLines($widths[$k], pdf_txt($c[0])));
        }
        $h = $nb * $lh + 2 * $pad;
        if (!empty($opt['checkBreak']) && $this->GetY() + $h > $this->PageBreakTrigger) {
            $this->AddPage();
            if (isset($opt['onNewPage'])) {
                ($opt['onNewPage'])();
            }
            $this->font($size, $style, $color);
            $this->cMargin = $pad;
        }
        $y = $this->GetY();
        $cx = $x;
        $this->SetDrawColor(self::BORDER[0], self::BORDER[1], self::BORDER[2]);
        $this->SetLineWidth(0.2);
        foreach ($cells as $k => $c) {
            $w = $widths[$k];
            $fill = $opt['fill'] ?? null;
            if ($fill) {
                $this->SetFillColor($fill[0], $fill[1], $fill[2]);
                $this->Rect($cx, $y, $w, $h, 'DF');
            } else {
                $this->Rect($cx, $y, $w, $h);
            }
            $this->SetXY($cx, $y + $pad);
            $this->MultiCell($w, $lh, pdf_txt($c[0]), 0, $c[1] ?? 'L');
            $cx += $w;
        }
        $this->SetXY($x, $y + $h);
        $this->cMargin = 1;
    }
}

function pdf_logo(GestcomPdf $pdf, ?string $dataUrl, float $x, float $y): float
{
    if ($dataUrl === null || strpos($dataUrl, 'data:image') !== 0) {
        return 0;
    }
    if (!preg_match('#^data:image/(png|jpe?g|gif);base64,#i', $dataUrl, $m)) {
        return 0;
    }
    $type = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
    $bytes = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1));
    if (!$bytes) {
        return 0;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'logo');
    file_put_contents($tmp, $bytes);
    try {
        $size = @getimagesize($tmp);
        if (!$size) {
            return 0;
        }
        // Ajusté dans 120 x 60 pt
        $maxW = 120 * GestcomPdf::PT;
        $maxH = 60 * GestcomPdf::PT;
        $ratio = min($maxW / $size[0], $maxH / $size[1]);
        $w = $size[0] * $ratio;
        $h = $size[1] * $ratio;
        $pdf->Image($tmp, $x, $y, $w, $h, $type);
        return $h + 1.5;
    } catch (Throwable $e) {
        return 0;
    } finally {
        @unlink($tmp);
    }
}

function pdf_generer(array $doc, string $tiersLabel): string
{
    $s = societe_row();
    $pdf = new GestcomPdf('P', 'mm', 'A4');
    $margin = 36 * GestcomPdf::PT;
    $pdf->SetMargins($margin, $margin, $margin);
    $pdf->SetAutoPageBreak(true, 72 * GestcomPdf::PT);
    $pdf->SetTitle(pdf_txt(type_libelle($doc['type']) . ' ' . ($doc['numero'] ?? '')));
    $parts = [];
    foreach (['RC' => 'rc', 'IF' => 'identifiant_fiscal', 'ICE' => 'ice', 'Patente' => 'patente', 'CNSS' => 'cnss', 'RIB' => 'rib'] as $label => $col) {
        if (!blank($s[$col] ?? null)) {
            $parts[] = $label . ' : ' . $s[$col];
        }
    }
    $pdf->mentions = $s['raison_sociale'] . ($parts ? ' – ' . implode(' | ', $parts) : '');
    $pdf->piedDePage = blank($s['pied_de_page']) ? '' : (string) $s['pied_de_page'];
    $pdf->AddPage();

    $left = $margin;
    $width = $pdf->GetPageWidth() - 2 * $margin;
    $top = $pdf->GetY();

    // En-tête : société à gauche (60 %), type / numéro / dates à droite (40 %)
    $wl = $width * 0.6;
    $wr = $width * 0.4;
    $y = $top + pdf_logo($pdf, $s['logo'] ?? null, $left, $top);
    $y += $pdf->para($left, $y, $wl, $s['raison_sociale'], 13, 'B', GestcomPdf::PRIMARY);
    foreach ([$s['entete'], $s['adresse'], $s['ville']] as $t) {
        if (!blank($t)) {
            $y += $pdf->para($left, $y, $wl, $t, 9);
        }
    }
    $tel = blank($s['telephone']) ? '' : 'Tél : ' . $s['telephone'];
    $mail = blank($s['email']) ? '' : 'Email : ' . $s['email'];
    $contact = $tel . ($tel !== '' && $mail !== '' ? '  ' : '') . $mail;
    if ($contact !== '') {
        $y += $pdf->para($left, $y, $wl, $contact, 9);
    }
    $yl = $y;

    $xr = $left + $wl;
    $y = $top;
    $y += $pdf->para($xr, $y, $wr, mb_strtoupper(type_libelle($doc['type'])), 16, 'B', GestcomPdf::PRIMARY, 'R');
    $infos = ['N° : ' . ($doc['numero'] ?? 'BROUILLON'), 'Date : ' . fmt_date($doc['dateDocument'])];
    if ($doc['dateEcheance']) {
        $infos[] = 'Échéance : ' . fmt_date($doc['dateEcheance']);
    }
    if ($doc['dateValidite']) {
        $infos[] = "Valable jusqu'au : " . fmt_date($doc['dateValidite']);
    }
    if (!blank($doc['referenceFournisseur'])) {
        $infos[] = 'Réf. fournisseur : ' . $doc['referenceFournisseur'];
    }
    if ($doc['sources'] !== null) {
        $infos[] = 'Origine : ' . $doc['sources'];
    }
    foreach ($infos as $t) {
        $y += $pdf->para($xr, $y, $wr, $t, 9, '', [0, 0, 0], 'R');
    }
    $y = max($yl, $y) + 14 * GestcomPdf::PT;

    // Bloc tiers (moitié droite, encadré)
    $bx = $left + $width / 2;
    $bw = $width / 2;
    $pad = 8 * GestcomPdf::PT;
    $by = $y;
    $y += $pad;
    $y += $pdf->para($bx + $pad, $y, $bw - 2 * $pad, $tiersLabel, 8, '', GestcomPdf::MUTED);
    $y += $pdf->para($bx + $pad, $y, $bw - 2 * $pad, $doc['tiersNom'], 9, 'B');
    if (!blank($doc['tiersAdresse'])) {
        $y += $pdf->para($bx + $pad, $y, $bw - 2 * $pad, $doc['tiersAdresse'], 9);
    }
    if ($doc['tiersIce'] !== null && $doc['tiersIce'] !== '') {
        $y += $pdf->para($bx + $pad, $y, $bw - 2 * $pad, 'ICE : ' . $doc['tiersIce'], 9);
    }
    $y += $pad;
    $pdf->SetDrawColor(GestcomPdf::BORDER[0], GestcomPdf::BORDER[1], GestcomPdf::BORDER[2]);
    $pdf->SetLineWidth(0.2);
    $pdf->Rect($bx, $by, $bw, $y - $by);
    $y += 14 * GestcomPdf::PT;

    // Lignes
    $ratios = [12, 38, 9, 12, 8, 8, 13];
    $widths = array_map(function ($r) use ($width) {
        return $width * $r / 100;
    }, $ratios);
    $header = function () use ($pdf, $left, $widths) {
        $cells = array_map(function ($h) {
            return [$h, 'C'];
        }, ['Code', 'Désignation', 'Qté', 'PU HT', 'Rem. %', 'TVA %', 'Montant HT']);
        $pdf->row($left, $widths, $cells, ['size' => 8, 'style' => 'B', 'color' => GestcomPdf::PRIMARY, 'fill' => GestcomPdf::HEADER_BG, 'padding' => 5]);
    };
    $pdf->SetY($y);
    $header();
    foreach ($doc['lignes'] as $l) {
        $pdf->row($left, $widths, [
            [$l['articleCode'] ?? '', 'L'],
            [$l['designation'], 'L'],
            [fmt_quantite($l['quantite']), 'R'],
            [fmt_montant($l['prixUnitaireHt']), 'R'],
            [fmt_quantite($l['remisePct']), 'R'],
            [fmt_quantite($l['tauxTva']), 'R'],
            [fmt_montant($l['montantHt']), 'R'],
        ], ['checkBreak' => true, 'onNewPage' => $header]);
    }
    $y = $pdf->GetY() + 12 * GestcomPdf::PT;

    // Récapitulatif TVA (gauche) et totaux (droite)
    $hauteurTotaux = 4 * (9 * GestcomPdf::PT * 1.35 + 8 * GestcomPdf::PT) + 10;
    if ($y + max($hauteurTotaux, (count($doc['recapTva']) + 1) * 7) > $pdf->GetPageHeight() - 72 * GestcomPdf::PT) {
        $pdf->AddPage();
        $y = $pdf->GetY();
    }
    $wt = $width * 0.55;
    $pdf->SetY($y);
    $tw = [$wt * 0.30, $wt * 0.35, $wt * 0.35];
    $pdf->row($left, $tw, [['Taux TVA', 'C'], ['Base HT', 'C'], ['Montant TVA', 'C']],
        ['size' => 8, 'style' => 'B', 'color' => GestcomPdf::PRIMARY, 'fill' => GestcomPdf::HEADER_BG, 'padding' => 5]);
    foreach ($doc['recapTva'] as $r) {
        $pdf->row($left, $tw, [[fmt_quantite($r['taux']) . ' %', 'R'], [fmt_montant($r['baseHt']), 'R'], [fmt_montant($r['montantTva']), 'R']]);
    }
    $yTva = $pdf->GetY();

    $xt = $left + $width * 0.60;
    $wtot = $width * 0.40;
    $cw = [$wtot * 0.55, $wtot * 0.45];
    $pdf->SetY($y);
    $devise = $s['devise'] ?: 'MAD';
    $pdf->row($xt, $cw, [['Total remise', 'L'], [fmt_montant($doc['totalRemise']), 'R']]);
    $pdf->row($xt, $cw, [['Total HT', 'L'], [fmt_montant($doc['totalHt']), 'R']]);
    $pdf->row($xt, $cw, [['Total TVA', 'L'], [fmt_montant($doc['totalTva']), 'R']]);
    $pdf->row($xt, $cw, [['Total TTC (' . $devise . ')', 'L'], [fmt_montant($doc['totalTtc']), 'R']],
        ['size' => 10, 'style' => 'B', 'color' => [255, 255, 255], 'fill' => GestcomPdf::PRIMARY]);
    $y = max($yTva, $pdf->GetY()) + 12 * GestcomPdf::PT;

    $y += $pdf->para($left, $y, $width, 'Arrêté le présent document à la somme de : ' . $doc['montantEnLettres'], 9, 'B');
    if (!blank($doc['notes'])) {
        $y += 8 * GestcomPdf::PT;
        $pdf->para($left, $y, $width, 'Notes : ' . $doc['notes'], 8);
    }
    return $pdf->Output('S');
}

function docs_pdf(string $domain, string $path, int $id): void
{
    $doc = docs_get($domain, $path, $id);
    $achat = $domain === 'achats';
    $bytes = pdf_generer($doc, $achat ? 'Fournisseur' : 'Client');
    $filename = $path . ($achat ? '-fournisseur-' : '-') . $id . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
}
