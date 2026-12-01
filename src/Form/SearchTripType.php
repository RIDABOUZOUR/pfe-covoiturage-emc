<?php

namespace App\Form;

use App\Domain\Trip\SearchCriteria;
use App\Entity\City;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Recherche de trajets (US-13), envoyée en GET avec des paramètres courts :
 * /recherche?depart=…&arrivee=…&date=AAAA-MM-JJ&places=…, pour pouvoir partager ou garder l'adresse.
 *
 * @extends AbstractType<SearchCriteria>
 */
final class SearchTripType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $cities = static fn (EntityRepository $cities): QueryBuilder => $cities->createQueryBuilder('c')->orderBy('c.name', 'ASC');

        $builder
            ->add('depart', EntityType::class, [
                'property_path' => 'from',
                'class' => City::class,
                'choice_label' => 'name',
                'query_builder' => $cities,
                'placeholder' => 'Ville de départ',
                'label' => 'Départ',
            ])
            ->add('arrivee', EntityType::class, [
                'property_path' => 'to',
                'class' => City::class,
                'choice_label' => 'name',
                'query_builder' => $cities,
                'placeholder' => 'Ville d\'arrivée',
                'label' => 'Arrivée',
            ])
            ->add('date', DateType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'model_timezone' => SearchCriteria::TIMEZONE,
                'view_timezone' => SearchCriteria::TIMEZONE,
                'label' => 'Date',
            ])
            ->add('places', IntegerType::class, [
                'property_path' => 'seats',
                'label' => 'Places',
                'attr' => ['min' => 1, 'max' => SearchCriteria::MAX_SEATS],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SearchCriteria::class,
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
