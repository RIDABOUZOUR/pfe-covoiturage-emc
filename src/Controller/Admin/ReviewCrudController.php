<?php

namespace App\Controller\Admin;

use App\Domain\Review\ReviewDirection;
use App\Entity\Review;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * US-24, US-25 : l'administrateur consulte les avis (UC12). Consultation seule : un avis est définitif.
 *
 * @extends AbstractCrudController<Review>
 */
final class ReviewCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Review::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Avis')
            ->setEntityLabelInPlural('Avis')
            ->setPageTitle(Crud::PAGE_INDEX, 'Avis')
            ->setSearchFields(['comment', 'author.lastName', 'target.lastName', 'booking.reference'])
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
        yield ChoiceField::new('direction', 'Sens');
        yield AssociationField::new('author', 'Auteur');
        yield AssociationField::new('target', 'Personne notée');
        yield IntegerField::new('rating', 'Note')
            ->formatValue(static fn (int $rating): string => \sprintf('%d/5', $rating));
        yield TextareaField::new('comment', 'Commentaire')->setMaxLength(80);
        yield AssociationField::new('booking', 'Réservation');
        yield DateTimeField::new('createdAt', 'Publié le')
            ->setTimezone('Africa/Casablanca')
            ->setFormat('dd/MM/yyyy HH:mm');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('direction', 'Sens')->setChoices(ReviewDirection::cases()))
            ->add('rating');
    }
}
