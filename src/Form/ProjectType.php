<?php

namespace App\Form;

use App\Entity\Project;
use App\Entity\User;
use Bnine\MdEditorBundle\Form\Type\MarkdownType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
        ->add('submit', SubmitType::class, [
            'label' => 'Valider',
            'attr' => ['class' => 'btn btn-success no-print'],
        ])

        ->add('title', TextType::class, [
            'label' => 'Titre',
        ])

        ->add('summary', TextareaType::class, [
            'label' => 'Résumé',
        ])

        ->add('status', ChoiceType::class, [
            'label' => 'Statut',
            'choices' => [
                Project::DRAFT => Project::DRAFT,
                Project::TOVOTE => Project::TOVOTE,
                Project::VOTED => Project::VOTED,
                Project::ARCHIVED => Project::ARCHIVED,
            ],
        ])

        ->add('nature', ChoiceType::class, [
            'label' => 'Nature',
            'choices' => [
                Project::NATURE_COLLECTIVE => Project::NATURE_COLLECTIVE,
                Project::NATURE_STRATEGIC => Project::NATURE_STRATEGIC,
                Project::NATURE_TACTICAL => Project::NATURE_TACTICAL,
            ],
        ])

        ->add('description', MarkdownType::class, [
            'label' => 'Description du Projet',
            'markdown_height' => 900,
        ])

        ->add('users', EntityType::class, [
            'label' => 'Propriétaires',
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
            'data_class' => Project::class,
            'mode' => 'submit',
        ]);
    }
}
