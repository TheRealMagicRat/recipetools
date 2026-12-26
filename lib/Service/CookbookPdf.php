<?php
declare(strict_types=1);

namespace OCA\RecipeTools\Service;

if (!class_exists('TCPDF', false)) {
    require_once __DIR__ . '/../../3rdparty/tcpdf/tcpdf.php';
}

/** The PDF page itself: no header, a small footer with the book title and page number. */
class CookbookPdf extends \TCPDF {
    public string $bookTitle = '';
    /** True while the current page should have no footer (the cover). */
    public bool $plainPage = false;

    public function Header(): void {
    }

    public function Footer(): void {
        if ($this->plainPage) {
            return;
        }
        $this->SetY(-14);
        $this->SetFont('dejavusans', '', 8);
        $this->SetTextColor(120, 120, 120);
        $this->Cell(0, 5, $this->bookTitle . '   ·   ' . $this->getAliasNumPage(), 0, 0, 'C');
    }
}
