<?php

namespace App\Form;

use App\Entity\Prescription;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PrescriptionType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('nomMedicament', TextType::class, [
                'label' => 'Nom du médicament',
            ])
            ->add('dosage', TextType::class, [
                'label' => 'Dosage',
            ])
            ->add('posologie', TextType::class, [
                'label' => 'Posologie',
            ])
            ->add('dureeTraitement', TextType::class, [
                'label' => 'Durée du traitement',
            ])
            ->add('quantite', IntegerType::class, [
                'label' => 'Quantité',
                'attr' => [
                    'min' => 1,
                ],
            ])
            ->add('instruction', TextType::class, [
                'label' => 'Instructions',
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => Prescription::class,
        ]);
    }
}
