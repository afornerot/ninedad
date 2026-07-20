<?php

namespace App\Form;

use App\Entity\Project;
use App\Entity\User;
use Bnine\MdEditorBundle\Form\Type\MarkdownType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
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
            'attr' => ['class' => 'btn btn-success no-print me-1'],
        ])

        ->add('title', TextType::class, [
            'label' => 'Titre',
        ])

        ->add('dueDate', DateType::class, [
            'label' => 'Début du vote le',
            'required' => false,
            'html5' => true,
            'widget' => 'single_text',
        ])

        ->add('voteDuration', IntegerType::class, [
            'label' => 'Durée du vote (jours)',
            'required' => false,
            'attr' => ['min' => 1],
        ])

        ->add('summary', TextareaType::class, [
            'label' => 'Résumé',
        ])

        ->add('open', CheckboxType::class, [
            'label' => 'Projet Ouvert',
            'required' => false,
        ])

        ->add('nature', ChoiceType::class, [
            'label' => 'Nature',
            'choices' => [
                Project::NATURE_COLLECTIVE => Project::NATURE_COLLECTIVE,
                Project::NATURE_STRATEGIC => Project::NATURE_STRATEGIC,
                Project::NATURE_TACTICAL => Project::NATURE_TACTICAL,
            ],
        ])

        ->add('users', EntityType::class, [
            'label' => 'Paticipants',
            'class' => User::class,
            'choice_label' => 'username',
            'multiple' => true,
            'attr' => ['class' => 'select2'],
            'required' => false,
            'by_reference' => false,
        ]);

        if ('update' == $options['mode']) {
            $builder
            ->add('description', MarkdownType::class, [
                'label' => 'Description du Projet',
                'markdown_height' => 900,
            ]);
        }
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
