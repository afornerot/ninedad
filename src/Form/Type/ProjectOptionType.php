<?php

namespace App\Form\Type;

use App\Entity\ProjectOption;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProjectOptionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', null, [
                'disabled' => true,
                'label' => 'Titre',
            ])
            ->add('nbVote', IntegerType::class, [
                'label' => 'Nombre de votes',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProjectOption::class,
        ]);
    }
}
