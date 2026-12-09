<?php

namespace App\Form;

use App\Entity\Ordonnance;
use App\Entity\Prescription;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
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
                'data' => $options['prescription'],
                'constraints' => [
                    new Valid(),
                ],
            ])
            ->add('enregistrer', SubmitType::class, [
                'label' => $options['bouton_label'],
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => Ordonnance::class,
            'prescription' => null,
            'bouton_label' => 'Créer l’ordonnance',
        ]);

        $resolver->setAllowedTypes(
            'prescription',
            [
                'null',
                Prescription::class,
            ]
        );

        $resolver->setAllowedTypes(
            'bouton_label',
            'string'
        );

        /*
         * En création, aucune prescription existante n’est fournie.
         * Le formulaire imbriqué reçoit alors une nouvelle entité.
         */
        $resolver->setNormalizer(
            'prescription',
            static function (
                Options $options,
                ?Prescription $prescription
            ): Prescription {
                return $prescription ?? new Prescription();
            }
        );
    }
}