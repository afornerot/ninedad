<?php

namespace App\Form;

use App\Entity\Project;
use App\Form\Type\ProjectOptionType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProjectVotedType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
        ->add('submit', SubmitType::class, [
            'label' => 'Valider',
            'attr' => ['class' => 'btn btn-success no-print me-1'],
        ])

        ->add('voteDate', DateType::class, [
            'label' => 'Voté le',
            'required' => false,
            'html5' => true,
        ])

        ->add('resultVote', TextareaType::class, [
            'label' => 'Résultats',
            'required' => true,
            'attr' => [
                'rows' => 7,
            ],
        ])

        ->add('nbVoteWhite', IntegerType::class, [
            'label' => 'Votes blancs',
            'required' => false,
        ])

        ->add('nbVoteNull', IntegerType::class, [
            'label' => 'Votes nuls',
            'required' => false,
        ])

        ->add('options', CollectionType::class, [
            'entry_type' => ProjectOptionType::class,
            'entry_options' => ['label' => false],
            'label' => false,
            'allow_add' => false,
            'allow_delete' => false,
            'by_reference' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Project::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => static::class,
            'mode' => 'submit',
        ]);
    }
}
