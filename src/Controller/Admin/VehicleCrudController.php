<?php

namespace App\Controller\Admin;

use App\Domain\Fleet\CorrectVehicle;
use App\Domain\Fleet\DeleteVehicle;
use App\Domain\Fleet\PlateAlreadyRegistered;
use App\Domain\Fleet\SeatsBelowUpcomingOffer;
use App\Domain\Fleet\VehicleInUse;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;

/**
 * US-06 : l'administrateur consulte et corrige les véhicules.
 *
 * Les véhicules sont créés par les conducteurs. Le propriétaire n'est jamais modifiable.
 * Corrections et suppressions passent par CorrectVehicle et DeleteVehicle : l'administrateur respecte
 * les mêmes règles que le propriétaire (US-07), d'où l'absence de suppression groupée.
 *
 * @extends AbstractCrudController<Vehicle>
 */
final class VehicleCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly CorrectVehicle $correctVehicle,
        private readonly DeleteVehicle $deleteVehicle,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Vehicle::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Véhicule')
            ->setEntityLabelInPlural('Véhicules')
            ->setPageTitle(Crud::PAGE_INDEX, 'Véhicules')
            ->setPageTitle(Crud::PAGE_EDIT, fn (Vehicle $vehicle): string => \sprintf('Corriger %s', $vehicle))
            ->setSearchFields(['plate', 'brand', 'model', 'owner.email', 'owner.lastName'])
            ->setDefaultSort(['id' => 'DESC'])
            ->setPaginatorPageSize(20);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('owner', 'Propriétaire')
            ->setFormTypeOption('disabled', true)
            ->setFormTypeOption('choice_label', static fn (User $user): string => \sprintf('%s (%s)', $user->getFullName(), $user->getEmail()))
            ->formatValue(static fn ($value, Vehicle $vehicle): string => \sprintf('%s (%s)', $vehicle->getOwner()->getFullName(), $vehicle->getOwner()->getEmail()));
        yield TextField::new('brand', 'Marque');
        yield TextField::new('model', 'Modèle');
        yield TextField::new('color', 'Couleur');
        yield TextField::new('plate', 'Immatriculation')->setHelp('Par exemple 12345-A-6.');
        yield IntegerField::new('seats', 'Places passagers')->setHelp('De 1 à 8, sans compter le conducteur.');
        yield DateTimeField::new('archivedAt', 'Archivé le')->hideOnForm()->setTimezone('Africa/Casablanca');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('owner', 'Propriétaire')->setFormTypeOption(
                'value_type_options.choice_label',
                static fn (User $user): string => \sprintf('%s (%s)', $user->getFullName(), $user->getEmail()),
            ))
            ->add(NumericFilter::new('seats', 'Places passagers'));
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        try {
            ($this->correctVehicle)($entityInstance);
        } catch (PlateAlreadyRegistered|SeatsBelowUpcomingOffer $e) {
            $this->addFlash('danger', $e->getMessage());
        }
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        try {
            $archived = ($this->deleteVehicle)($entityInstance);
            $this->addFlash('success', \sprintf(
                $archived ? 'Le véhicule %s a servi à des trajets : il a été archivé.' : 'Le véhicule %s a été supprimé.',
                $entityInstance->getPlate(),
            ));
        } catch (VehicleInUse $e) {
            $this->addFlash('danger', $e->getMessage());
        }
    }
}
