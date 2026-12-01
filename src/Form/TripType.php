<?php

namespace App\Form;

use App\Domain\Trip\TripData;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Publication (US-08) et modification (US-11) d'un trajet. Le choix du véhicule est limité à ceux du conducteur.
 * Option locked (trajet réservé) : seuls les horaires restent modifiables ; les champs désactivés gardent
 * les valeurs du trajet.
 *
 * @extends AbstractType<TripData>
 */
final class TripType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $driver = $options['driver'];
        $locked = $options['locked'];

        $builder
            ->add('vehicle', EntityType::class, [
                'class' => Vehicle::class,
                'query_builder' => static fn (EntityRepository $vehicles): QueryBuilder => $vehicles->createQueryBuilder('v')
                    ->where('v.owner = :driver')
                    ->andWhere('v.archivedAt IS NULL')
                    ->setParameter('driver', $driver)
                    ->orderBy('v.brand', 'ASC')
                    ->addOrderBy('v.model', 'ASC'),
                'choice_label' => static fn (Vehicle $vehicle): string => \sprintf('%s (%d places)', $vehicle, $vehicle->getSeats()),
                'label' => 'Véhicule',
                'invalid_message' => 'Choisissez l\'un de vos véhicules.',
                'disabled' => $locked,
            ])
            ->add('seats', IntegerType::class, [
                'label' => 'Places proposées',
                'help' => 'Au plus le nombre de places passagers du véhicule.',
                'attr' => ['min' => 1, 'max' => 8],
                'disabled' => $locked,
            ])
            ->add('stops', CollectionType::class, [
                'entry_type' => StopType::class,
                'entry_options' => ['locked' => $locked],
                'allow_add' => !$locked,
                'allow_delete' => !$locked,
                'prototype' => !$locked,
                'label' => 'Étapes',
                'error_bubbling' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TripData::class,
            'locked' => false,
        ]);
        $resolver->setAllowedTypes('locked', 'bool');
        $resolver->setRequired('driver');
        $resolver->setAllowedTypes('driver', User::class);
    }
}
