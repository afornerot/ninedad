<?php

namespace App\Form;

use App\Entity\Electorate;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ElectorateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
        ->add('submit', SubmitType::class, [
            'label' => 'Valider',
            'attr' => ['class' => 'btn btn-success no-print me-1'],
        ])

        ->add('trusteeCount', IntegerType::class, [
            'label' => 'Nombre minimum de trustees (N)',
            'help' => 'Minimum de volontaires avant que l’admin puisse valider la liste (> quorum).',
            'attr' => ['min' => 2],
        ])

        ->add('quorum', IntegerType::class, [
            'label' => 'Quorum de trustees (k)',
            'help' => 'Trustees requis pour déchiffrer (doit être strictement inférieur à N).',
            'attr' => ['min' => 1],
        ])

        ->add('users', EntityType::class, [
            'label' => 'Électeurs',
            'class' => User::class,
            'choice_label' => 'username',
            'multiple' => true,
            'attr' => ['class' => 'select2'],
            'required' => false,
            'by_reference' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Electorate::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => static::class,
        ]);
    }
}
