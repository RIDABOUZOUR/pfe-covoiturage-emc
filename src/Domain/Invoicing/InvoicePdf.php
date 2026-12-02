<?php

namespace App\Domain\Invoicing;

use App\Entity\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

/**
 * US-32 : le PDF d'une facture ou d'un avoir, recalculé à la demande depuis l'instantané figé (rien n'est
 * stocké sur disque). dompdf, sans aucune ressource distante ; police DejaVu Sans pour les accents et « → ».
 */
final readonly class InvoicePdf
{
    public function __construct(
        private Environment $twig,
        #[Autowire('%kernel.cache_dir%/dompdf')]
        private string $cacheDir,
    ) {
    }

    public function render(Invoice $invoice): string
    {
        new Filesystem()->mkdir($this->cacheDir);

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setTempDir($this->cacheDir);
        $options->setFontCache($this->cacheDir);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($invoice), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function html(Invoice $invoice): string
    {
        return $this->twig->render('invoice/pdf.html.twig', ['invoice' => $invoice, 's' => $invoice->getSnapshot()]);
    }
}
