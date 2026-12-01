<?php

namespace App\Form;

use App\Domain\Trip\CancelTripData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * US-12 : confirmation de l'annulation d'un trajet, avec un motif facultatif.
 *
 * @extends AbstractType<CancelTripData>
 */
final class CancelTripType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reason', TextareaType::class, [
            'label' => 'Motif (facultatif)',
            'help' => 'Il sera transmis aux passagers.',
            'required' => false,
            'attr' => ['maxlength' => CancelTripData::MAX_REASON_LENGTH, 'rows' => 3],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CancelTripData::class,
        ]);
    }
}
