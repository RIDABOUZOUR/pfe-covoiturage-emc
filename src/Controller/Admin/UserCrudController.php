<?php

namespace App\Controller\Admin;

use App\Domain\Account\CannotRevokeOwnAdminRole;
use App\Domain\Account\CorrectUser;
use App\Domain\Account\EmailAlreadyUsed;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TelephoneField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ArrayFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;

/**
 * US-06 : l'administrateur consulte et corrige les comptes.
 *
 * Ni création ni suppression (historique des trajets et réservations) ; le mot de passe et la date
 * d'inscription ne sont jamais modifiables. Les corrections passent par CorrectUser.
 *
 * @extends AbstractCrudController<User>
 */
final class UserCrudController extends AbstractCrudController
{
    public function __construct(private readonly CorrectUser $correctUser)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setPageTitle(Crud::PAGE_INDEX, 'Utilisateurs')
            ->setPageTitle(Crud::PAGE_EDIT, fn (User $user): string => \sprintf('Corriger le compte de %s', $user->getFullName()))
            ->setPageTitle(Crud::PAGE_DETAIL, fn (User $user): string => $user->getFullName())
            ->setSearchFields(['email', 'firstName', 'lastName', 'phone'])
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setPaginatorPageSize(20);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield EmailField::new('email', 'Email');
        yield TextField::new('firstName', 'Prénom');
        yield TextField::new('lastName', 'Nom');
        yield TelephoneField::new('phone', 'Téléphone')->setHelp('Mobile marocain, par exemple 06 12 34 56 78.');
        yield BooleanField::new('admin', 'Administrateur')->renderAsSwitch(false)->setSortable(false);
        yield DateTimeField::new('createdAt', 'Inscrit le')
            ->setTimezone('Africa/Casablanca')
            ->setFormat('dd/MM/yyyy HH:mm')
            ->hideOnForm();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(DateTimeFilter::new('createdAt', 'Inscrit le'))
            ->add(ArrayFilter::new('roles', 'Rôles')->setChoices(['Administrateur' => 'ROLE_ADMIN']));
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $admin = $this->getUser();
        if (!$admin instanceof User) {
            throw $this->createAccessDeniedException();
        }

        try {
            ($this->correctUser)($entityInstance, $admin);
        } catch (CannotRevokeOwnAdminRole|EmailAlreadyUsed $e) {
            $this->addFlash('danger', $e->getMessage());
        }
    }
}
