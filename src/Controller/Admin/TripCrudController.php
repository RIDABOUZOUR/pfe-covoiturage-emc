<?php

namespace App\Controller\Admin;

use App\Domain\Trip\TripStatus;
use App\Entity\Trip;
use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

/**
 * US-06 / US-08 : l'administrateur consulte les trajets, leurs étapes et l'occupation de chaque tronçon.
 *
 * Consultation seule : les places (capacity, seats_booked) ne sont jamais modifiables, la modification
 * d'un trajet suivra les règles d'US-11 et l'annulation celles d'US-12.
 *
 * @extends AbstractCrudController<Trip>
 */
final class TripCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Trip::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Trajet')
            ->setEntityLabelInPlural('Trajets')
            ->setPageTitle(Crud::PAGE_INDEX, 'Trajets')
            ->setPageTitle(Crud::PAGE_DETAIL, fn (Trip $trip): string => (string) $trip)
            ->setSearchFields(['driver.email', 'driver.lastName', 'vehicle.plate'])
            ->setDefaultSort(['departureAt' => 'DESC'])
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
        yield IdField::new('id');
        yield TextField::new('itinerary', 'Itinéraire')->setSortable(false);
        yield DateTimeField::new('departureAt', 'Départ')
            ->setTimezone('Africa/Casablanca')
            ->setFormat('dd/MM/yyyy HH:mm');
        yield AssociationField::new('driver', 'Conducteur')
            ->formatValue(static fn ($value, Trip $trip): string => \sprintf('%s (%s)', $trip->getDriver()->getFullName(), $trip->getDriver()->getEmail()));
        yield AssociationField::new('vehicle', 'Véhicule')->hideOnIndex();
        yield IntegerField::new('totalSeats', 'Places proposées');
        yield MoneyField::new('fullPriceCents', 'Prix du trajet complet')
            ->setCurrency('MAD')
            ->setStoredAsCents()
            ->setSortable(false);
        yield ChoiceField::new('status', 'Statut');
        yield CollectionField::new('segments', 'Tronçons')
            ->onlyOnDetail()
            ->setTemplatePath('admin/trip/segments.html.twig');
        yield DateTimeField::new('createdAt', 'Publié le')
            ->setTimezone('Africa/Casablanca')
            ->setFormat('dd/MM/yyyy HH:mm')
            ->onlyOnDetail();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(TripStatus::cases()))
            ->add(DateTimeFilter::new('departureAt', 'Départ'))
            ->add(EntityFilter::new('driver', 'Conducteur')->setFormTypeOption(
                'value_type_options.choice_label',
                static fn (User $user): string => \sprintf('%s (%s)', $user->getFullName(), $user->getEmail()),
            ));
    }
}
