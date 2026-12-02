<?php

namespace App\Controller;

use App\Domain\Invoicing\InvoicePdf;
use App\Entity\Invoice;
use App\Security\Voter\InvoiceVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * US-32 : télécharger sa facture ou son avoir en PDF.
 */
final class InvoiceController extends AbstractController
{
    #[Route('/factures/{number}.pdf', name: 'app_invoice_pdf', requirements: ['number' => '(FA|AV)-\d{4}-\d{6}'], methods: ['GET'])]
    #[IsGranted(InvoiceVoter::VIEW, 'invoice')]
    public function pdf(#[MapEntity(mapping: ['number' => 'number'])] Invoice $invoice, InvoicePdf $pdf): Response
    {
        return new Response($pdf->render($invoice), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $invoice->getFilename()),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
