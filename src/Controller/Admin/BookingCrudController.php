<?php

namespace App\Controller\Admin;

use App\Domain\Booking\BookingStatus;
use App\Domain\Money\Dh;
use App\Entity\Booking;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

/**
 * US-15 : l'administrateur consulte les réservations ; US-17 : et leurs paiements simulés.
 *
 * Consultation seule : la portion, les places et le prix d'une réservation ne changent jamais à la main
 * (docs/DECISIONS.md) ; seuls les services de réservation et d'annulation les écrivent, sous verrou.
 *
 * @extends AbstractCrudController<Booking>
 */
final class BookingCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Booking::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Réservation')
            ->setEntityLabelInPlural('Réservations')
            ->setPageTitle(Crud::PAGE_INDEX, 'Réservations')
            ->setPageTitle(Crud::PAGE_DETAIL, fn (Booking $booking): string => 'Réservation '.$booking->getReference())
            ->setSearchFields(['reference', 'passenger.email', 'passenger.lastName'])
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setPaginatorPageSize(20);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('reference', 'Référence');
        yield AssociationField::new('trip', 'Trajet');
        yield TextField::new('portion', 'Portion')->setSortable(false);
        yield AssociationField::new('passenger', 'Passager')
            ->formatValue(static fn ($value, Booking $booking): string => \sprintf('%s (%s)', $booking->getPassenger()->getFullName(), $booking->getPassenger()->getEmail()));
        yield IntegerField::new('seats', 'Places');
        yield IntegerField::new('totalPriceCents', 'Prix payé')
            ->formatValue(static fn (int $cents): string => Dh::format($cents));
        yield ChoiceField::new('status', 'Statut');
        yield DateTimeField::new('createdAt', 'Réservée le')
            ->setTimezone('Africa/Casablanca')
            ->setFormat('dd/MM/yyyy HH:mm');
        yield DateTimeField::new('cancelledAt', 'Annulée le')
            ->setTimezone('Africa/Casablanca')
            ->setFormat('dd/MM/yyyy HH:mm')
            ->onlyOnDetail();
        yield IntegerField::new('refundCents', 'Remboursement')
            ->formatValue(static fn (?int $cents): string => null === $cents ? '' : Dh::format($cents))
            ->onlyOnDetail();
        yield CollectionField::new('payments', 'Paiements')
            ->onlyOnDetail()
            ->setTemplatePath('admin/booking/payments.html.twig');
        yield TextField::new('idempotencyKey', 'Clé d\'idempotence')->onlyOnDetail();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(BookingStatus::cases()))
            ->add(EntityFilter::new('trip', 'Trajet'));
    }
}
