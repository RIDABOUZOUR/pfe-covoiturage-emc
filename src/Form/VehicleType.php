<?php

namespace App\Form;

use App\Domain\Fleet\VehicleData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<VehicleData>
 */
final class VehicleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('brand', TextType::class, ['label' => 'Marque', 'attr' => ['placeholder' => 'Dacia']])
            ->add('model', TextType::class, ['label' => 'Modèle', 'attr' => ['placeholder' => 'Logan']])
            ->add('color', TextType::class, ['label' => 'Couleur', 'attr' => ['placeholder' => 'Gris']])
            ->add('plate', TextType::class, [
                'label' => 'Immatriculation',
                'help' => 'Par exemple 12345-A-6.',
                'attr' => ['placeholder' => '12345-A-6'],
            ])
            ->add('seats', IntegerType::class, [
                'label' => 'Places passagers',
                'help' => 'De 1 à 8, sans compter le conducteur.',
                'attr' => ['min' => 1, 'max' => 8],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => VehicleData::class,
        ]);
    }
}
