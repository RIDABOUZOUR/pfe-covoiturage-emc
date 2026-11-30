<?php

namespace App\Controller\Admin;

use App\Domain\Geography\CityInUse;
use App\Domain\Geography\CityNameAlreadyUsed;
use App\Domain\Geography\DeleteCity;
use App\Domain\Geography\Region;
use App\Domain\Geography\SaveCity;
use App\Entity\City;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * US-05 : l'administrateur gère les villes desservies.
 *
 * Les écritures passent par les services du domaine (SaveCity, DeleteCity), pas directement par Doctrine.
 *
 * @extends AbstractCrudController<City>
 */
final class CityCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly SaveCity $saveCity,
        private readonly DeleteCity $deleteCity,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return City::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Ville')
            ->setEntityLabelInPlural('Villes')
            ->setPageTitle(Crud::PAGE_INDEX, 'Villes desservies')
            ->setPageTitle(Crud::PAGE_NEW, 'Ajouter une ville')
            ->setPageTitle(Crud::PAGE_EDIT, fn (City $city): string => \sprintf('Modifier %s', $city->getName()))
            ->setSearchFields(['name', 'slug'])
            ->setDefaultSort(['name' => 'ASC'])
            ->setPaginatorPageSize(20);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('name', 'Nom');
        yield TextField::new('slug', 'Slug')->onlyOnIndex();
        yield ChoiceField::new('region', 'Région');
        yield NumberField::new('latitude', 'Latitude')
            ->setStoredAsString()
            ->setNumDecimals(6)
            ->setHelp(\sprintf('Degrés décimaux, entre %s et %s (par exemple 30.427800 pour Agadir).', City::MIN_LATITUDE, City::MAX_LATITUDE));
        yield NumberField::new('longitude', 'Longitude')
            ->setStoredAsString()
            ->setNumDecimals(6)
            ->setHelp(\sprintf('Degrés décimaux, entre %s et %s (par exemple -9.598100 pour Agadir).', City::MIN_LONGITUDE, City::MAX_LONGITUDE));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('region', 'Région')->setChoices(Region::cases()));
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->save($entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->save($entityInstance);
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        try {
            ($this->deleteCity)($entityInstance);
            $this->addFlash('success', \sprintf('La ville « %s » a été supprimée.', $entityInstance->getName()));
        } catch (CityInUse $e) {
            $this->addFlash('danger', $e->getMessage());
        }
    }

    private function save(City $city): void
    {
        try {
            ($this->saveCity)($city);
        } catch (CityNameAlreadyUsed $e) {
            // Cas rare : deux enregistrements simultanés du même nom ; le formulaire, lui, l'aurait signalé.
            $this->addFlash('danger', $e->getMessage());
        }
    }
}
