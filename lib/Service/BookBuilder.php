<?php
declare(strict_types=1);

namespace OCA\RecipeTools\Service;

/**
 * Builds the printable cookbook: cover, contents, one section per category
 * (each recipe on a new page), and an A–Z index at the back.
 *
 * Each recipe passed in is ['name' => string, 'category' => string, 'data' => array (recipe.json),
 * 'photo' => callable(string $size): ?string]  — $size is 'full' or 'small', returns JPEG bytes.
 */
class BookBuilder {
    private const FONT = 'dejavusans';
    private const MARGIN = 19;       // mm (3/4 inch)
    private const BOTTOM = 22;       // mm, room for the footer

    /** @return array{pdf: string, pages: int} */
    public function build(array $recipes, string $title, string $photos, string $dateText): array {
        $sections = $this->group($recipes);

        $pdf = $this->newPdf($title);

        // Cover (no footer, no page number).
        $pdf->plainPage = true;
        $pdf->AddPage();
        $this->cover($pdf, $title, count($recipes), $dateText);

        // Body: a divider page per category, then its recipes.
        $marks = [];   // [text, level, page] in document order, for working out the contents length
        $index = [];   // [name, page]
        $first = true;
        foreach ($sections as $category => $list) {
            $pdf->AddPage();
            if ($first) {
                $pdf->plainPage = false;   // the cover's footer has been drawn; footers from here on
                $first = false;
            }
            $pdf->Bookmark($category, 0);
            $marks[] = [$category, 0, $pdf->getPage()];
            $this->divider($pdf, $category, count($list));
            foreach ($list as $r) {
                $pdf->AddPage();
                $pdf->Bookmark($r['name'], 1);
                $marks[] = [$r['name'], 1, $pdf->getPage()];
                $index[] = [$r['name'], $pdf->getPage()];
                $this->recipe($pdf, $r, $photos);
            }
        }
        $bodyEnd = $pdf->getPage();

        // The contents pages get slotted in after the cover, which pushes every later page back.
        // Work out how many contents pages there will be (with a quick blank copy) so the index
        // can show the final page numbers.
        $marks[] = ['Index', 0, $bodyEnd + 1];
        $tocPages = $this->contentsLength($title, $marks, $bodyEnd + 1);

        $pdf->AddPage();
        $pdf->Bookmark('Index', 0);
        $this->index($pdf, $index, $tocPages);

        $pdf->addTOCPage();
        $this->contentsHeading($pdf);
        $pdf->addTOC(2, self::FONT, '.', 'Contents', 'B', [0, 0, 0]);
        $pdf->endTOCPage();

        $pages = $pdf->getNumPages();
        return ['pdf' => $pdf->Output('', 'S'), 'pages' => $pages];
    }

    /** Category A–Z ("Uncategorized" last), recipes A–Z inside each. */
    private function group(array $recipes): array {
        $sections = [];
        foreach ($recipes as $r) {
            $sections[$r['category']][] = $r;
        }
        uksort($sections, function ($a, $b) {
            if ($a === 'Uncategorized' || $b === 'Uncategorized') {
                return ($a === 'Uncategorized') <=> ($b === 'Uncategorized');
            }
            return strnatcasecmp($a, $b);
        });
        foreach ($sections as &$list) {
            usort($list, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
        }
        return $sections;
    }

    private function newPdf(string $title): CookbookPdf {
        $pdf = new CookbookPdf('P', 'mm', 'LETTER', true, 'UTF-8', false);
        $pdf->bookTitle = $title;
        $pdf->SetCreator('Recipe Tools for Nextcloud Cookbook');
        $pdf->SetTitle($title);
        $pdf->SetMargins(self::MARGIN, self::MARGIN, self::MARGIN);
        $pdf->SetAutoPageBreak(true, self::BOTTOM);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetFont(self::FONT, '', 11);
        $pdf->setImageScale(1.25);
        $pdf->setHtmlVSpace([
            'h3' => [0 => ['h' => 1, 'n' => 1], 1 => ['h' => 0.5, 'n' => 1]],
            'ul' => [0 => ['h' => 0, 'n' => 0], 1 => ['h' => 0, 'n' => 0]],
            'ol' => [0 => ['h' => 0, 'n' => 0], 1 => ['h' => 0, 'n' => 0]],
            'p' => [0 => ['h' => 0, 'n' => 0], 1 => ['h' => 0.5, 'n' => 1]],
        ]);
        return $pdf;
    }

    private function cover(CookbookPdf $pdf, string $title, int $count, string $dateText): void {
        $w = $pdf->getPageWidth() - 2 * self::MARGIN;
        $pdf->SetY(95);
        $pdf->SetFont(self::FONT, 'B', 34);
        $pdf->SetTextColor(30, 30, 30);
        $pdf->MultiCell($w, 0, $title, 0, 'C');
        $pdf->Ln(6);
        $y = $pdf->GetY();
        $pdf->SetDrawColor(160, 160, 160);
        $pdf->Line(self::MARGIN + $w / 2 - 30, $y, self::MARGIN + $w / 2 + 30, $y);
        $pdf->Ln(8);
        $pdf->SetFont(self::FONT, '', 14);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->MultiCell($w, 0, $count . ' ' . ($count === 1 ? 'recipe' : 'recipes'), 0, 'C');
        $pdf->Ln(2);
        $pdf->MultiCell($w, 0, 'Printed ' . $dateText, 0, 'C');
    }

    private function divider(CookbookPdf $pdf, string $category, int $count): void {
        $w = $pdf->getPageWidth() - 2 * self::MARGIN;
        $pdf->SetY(105);
        $pdf->SetFont(self::FONT, 'B', 30);
        $pdf->SetTextColor(30, 30, 30);
        $pdf->MultiCell($w, 0, $category, 0, 'C');
        $pdf->Ln(4);
        $pdf->SetFont(self::FONT, '', 13);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->MultiCell($w, 0, $count . ' ' . ($count === 1 ? 'recipe' : 'recipes'), 0, 'C');
    }

    private function recipe(CookbookPdf $pdf, array $r, string $photos): void {
        $d = $r['data'];
        $w = $pdf->getPageWidth() - 2 * self::MARGIN;

        $pdf->SetFont(self::FONT, '', 9);
        $pdf->SetTextColor(130, 130, 130);
        $pdf->Cell($w, 5, mb_strtoupper($r['category']), 0, 1, 'L');
        $pdf->SetFont(self::FONT, 'B', 20);
        $pdf->SetTextColor(25, 25, 25);
        $pdf->MultiCell($w, 0, $r['name'], 0, 'L');
        $pdf->Ln(3);

        if ($photos !== 'none' && isset($r['photo'])) {
            $jpeg = ($r['photo'])($photos);
            if ($jpeg !== null) {
                $this->photo($pdf, $jpeg, $photos === 'full' ? [130, 75] : [60, 40], $w);
            }
        }

        $html = '';
        $desc = trim(strip_tags((string)($d['description'] ?? '')));
        if ($desc !== '') {
            $html .= '<p style="color:#333333">' . nl2br(htmlspecialchars($desc)) . '</p>';
        }
        $facts = RecipeText::facts($d);
        if ($facts !== '') {
            $html .= '<p style="color:#444444"><b>' . htmlspecialchars($facts) . '</b></p>';
        }
        $ings = RecipeText::ingredients($d);
        if ($ings) {
            $html .= '<h3>Ingredients</h3><ul nobr="true">';
            foreach ($ings as $i) {
                $html .= '<li>' . htmlspecialchars($i) . '</li>';
            }
            $html .= '</ul>';
        }
        $steps = RecipeText::steps($d['recipeInstructions'] ?? []);
        if ($steps) {
            $html .= '<h3>Directions</h3><ol>';
            foreach ($steps as $s) {
                $html .= '<li>' . htmlspecialchars($s) . '<br /></li>';
            }
            $html .= '</ol>';
        }
        if ($html !== '') {
            $pdf->SetFont(self::FONT, '', 10.5);
            $pdf->SetTextColor(30, 30, 30);
            $pdf->writeHTML($html, true, false, true, false, '');
        }

        $url = (string)($d['url'] ?? '');
        if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL)) {
            $pdf->Ln(2);
            $pdf->SetFont(self::FONT, '', 8);
            $pdf->SetTextColor(120, 120, 120);
            $shown = mb_strlen($url) > 95 ? mb_substr($url, 0, 92) . '…' : $url;
            $pdf->Cell($w, 5, 'Source: ' . $shown, 0, 1, 'L', false, $url);
        }
    }

    private function photo(CookbookPdf $pdf, string $jpeg, array $box, float $w): void {
        $size = @getimagesizefromstring($jpeg);
        if (!$size || $size[0] < 1 || $size[1] < 1) {
            return;
        }
        [$maxW, $maxH] = $box;
        $scale = min($maxW / $size[0], $maxH / $size[1]);
        $iw = $size[0] * $scale;
        $ih = $size[1] * $scale;
        $x = self::MARGIN + ($w - $iw) / 2;
        $y = $pdf->GetY();
        $type = ($size[2] ?? 0) === IMAGETYPE_PNG ? 'PNG' : 'JPG';
        try {
            $pdf->Image('@' . $jpeg, $x, $y, $iw, $ih, $type, '', '', false, 300, '', false, false, 0, false, false, false);
            $pdf->SetY($y + $ih + 5);
        } catch (\Throwable) {
            // A damaged photo shouldn't stop the whole book.
        }
    }

    private function index(CookbookPdf $pdf, array $index, int $shift): void {
        // Sort and group by the first letter or number, ignoring leading quotes and symbols.
        $key = fn (string $n) => preg_replace('/^[^\p{L}\p{N}]+/u', '', $n);
        usort($index, function ($a, $b) use ($key) {
            $ka = $key($a[0]);
            $kb = $key($b[0]);
            $la = preg_match('/^\p{L}/u', $ka);
            $lb = preg_match('/^\p{L}/u', $kb);
            return $la === $lb ? strnatcasecmp($ka, $kb) : $la <=> $lb;
        });
        $pdf->SetFont(self::FONT, 'B', 22);
        $pdf->SetTextColor(25, 25, 25);
        $pdf->Cell(0, 12, 'Index', 0, 1, 'L');
        $pdf->Ln(2);

        $gap = 8;
        $colW = ($pdf->getPageWidth() - 2 * self::MARGIN - $gap) / 2;
        $pdf->setEqualColumns(2, $colW);
        $pdf->selectColumn(0);
        $letter = '';
        foreach ($index as [$name, $page]) {
            $first = mb_strtoupper(mb_substr($key($name), 0, 1));
            if (!preg_match('/\p{L}/u', $first)) {
                $first = '#';
            }
            if ($first !== $letter) {
                $letter = $first;
                $pdf->Ln(1.5);
                $pdf->SetFont(self::FONT, 'B', 11);
                $pdf->SetTextColor(25, 25, 25);
                $pdf->Cell($colW, 6, $letter, 0, 1, 'L');
            }
            $pdf->SetFont(self::FONT, '', 9);
            $pdf->SetTextColor(40, 40, 40);
            $num = (string)($page + $shift);
            $numW = 12;
            $text = $name;
            $base = $name;
            while ($pdf->GetStringWidth($text) > $colW - $numW - 2 && mb_strlen($base) > 4) {
                $base = rtrim(mb_substr($base, 0, -1));
                $text = $base . '…';
            }
            $pdf->Cell($colW - $numW, 5, $text, 0, 0, 'L');
            $pdf->Cell($numW, 5, $num, 0, 1, 'R');
        }
        $pdf->resetColumns();
    }

    private function contentsHeading(CookbookPdf $pdf): void {
        $pdf->SetFont(self::FONT, 'B', 22);
        $pdf->SetTextColor(25, 25, 25);
        $pdf->Cell(0, 12, 'Contents', 0, 1, 'L');
        $pdf->Ln(2);
        $pdf->SetFont(self::FONT, '', 10);
    }

    /** Builds the contents on a blank copy of the book and counts its pages. */
    private function contentsLength(string $title, array $marks, int $lastPage): int {
        $probe = $this->newPdf($title);
        $probe->plainPage = true;
        for ($p = 1; $p <= $lastPage; $p++) {
            $probe->AddPage();
        }
        foreach ($marks as [$text, $level, $page]) {
            $probe->Bookmark($text, $level, 0, $page);
        }
        $probe->addTOCPage();
        $this->contentsHeading($probe);
        $probe->addTOC(2, self::FONT, '.', 'Contents', 'B', [0, 0, 0]);
        $probe->endTOCPage();
        return $probe->getNumPages() - $lastPage;
    }
}
