<?php

namespace App\Form;

use App\Entity\Ordonnance;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Valid;

final class OrdonnanceType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('diagnostic', TextareaType::class, [
                'label' => 'Diagnostic',
                'attr' => [
                    'rows' => 4,
                ],
            ])
            ->add('dateExpiration', DateType::class, [
                'label' => 'Date d’expiration',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('prescription', PrescriptionType::class, [
                'label' => 'Prescription',
                'mapped' => false,
                'constraints' => [
                    new Valid(),
                ],
            ])
            ->add('enregistrer', SubmitType::class, [
                'label' => 'Créer l’ordonnance',
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => Ordonnance::class,
        ]);
    }
}
