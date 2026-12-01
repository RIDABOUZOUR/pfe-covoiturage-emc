<?php

namespace App\Form;

use App\Domain\Trip\StopData;
use App\Entity\City;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Une étape : ville, horaire saisi à l'heure de Casablanca (enregistré en UTC),
 * et prix en DH du tronçon depuis l'étape précédente (enregistré en centimes).
 * Option locked (US-11, trajet réservé) : seul l'horaire reste modifiable.
 *
 * @extends AbstractType<StopData>
 */
final class StopType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('city', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'query_builder' => static fn (EntityRepository $cities): QueryBuilder => $cities->createQueryBuilder('c')->orderBy('c.name', 'ASC'),
                'placeholder' => 'Choisir une ville',
                'label' => 'Ville',
                'disabled' => $options['locked'],
            ])
            ->add('at', DateTimeType::class, [
                'label' => 'Horaire',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'model_timezone' => 'UTC',
                'view_timezone' => 'Africa/Casablanca',
            ])
            ->add('priceCents', MoneyType::class, [
                'label' => 'Prix par place depuis l\'étape précédente',
                'currency' => 'MAD',
                'divisor' => 100,
                'input' => 'integer',
                'required' => false,
                'disabled' => $options['locked'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => StopData::class,
            'locked' => false,
        ]);
        $resolver->setAllowedTypes('locked', 'bool');
    }
}
