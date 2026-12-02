<?php

namespace App\Controller\Admin;

use App\Domain\Invoicing\InvoiceType;
use App\Domain\Money\Dh;
use App\Entity\Invoice;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * US-32 : l'administrateur consulte les factures et avoirs émis. Consultation seule : une pièce émise ne se
 * modifie ni ne se supprime ; une erreur se corrige par un avoir.
 *
 * @extends AbstractCrudController<Invoice>
 */
final class InvoiceCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Invoice::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Facture')
            ->setEntityLabelInPlural('Factures')
            ->setPageTitle(Crud::PAGE_INDEX, 'Factures et avoirs')
            ->setPageTitle(Crud::PAGE_DETAIL, fn (Invoice $invoice): string => $invoice->getType()->label().' '.$invoice->getNumber())
            ->setSearchFields(['number', 'recipient.email', 'recipient.lastName'])
            ->setDefaultSort(['issuedAt' => 'DESC', 'id' => 'DESC'])
            ->setPaginatorPageSize(20);
    }

    public function configureActions(Actions $actions): Actions
    {
        $pdf = Action::new('pdf', 'PDF', 'fa fa-file-pdf')
            ->linkToUrl(fn (Invoice $invoice): string => $this->generateUrl('app_invoice_pdf', ['number' => $invoice->getNumber()]));

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $pdf)
            ->add(Crud::PAGE_DETAIL, $pdf);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('number', 'Numéro');
        yield ChoiceField::new('type', 'Type');
        yield AssociationField::new('recipient', 'Passager')
            ->formatValue(static fn ($value, Invoice $invoice): string => \sprintf('%s (%s)', $invoice->getRecipient()->getFullName(), $invoice->getRecipient()->getEmail()));
        yield TextField::new('booking', 'Réservation')
            ->formatValue(static fn ($value, Invoice $invoice): string => $invoice->getBooking()->getReference())
            ->setSortable(false);
        yield IntegerField::new('amountCents', 'Montant')
            ->formatValue(static fn (int $cents): string => Dh::format($cents));
        yield DateTimeField::new('issuedAt', 'Émise le')
            ->setTimezone('Africa/Casablanca')
            ->setFormat('dd/MM/yyyy HH:mm');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('type', 'Type')->setChoices(InvoiceType::cases()));
    }
}
