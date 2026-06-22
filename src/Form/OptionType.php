<?php

namespace App\Form;

use App\Entity\ProjectOption;
use Bnine\MdEditorBundle\Form\Type\MarkdownType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class OptionType extends AbstractType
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

        ->add('Description', MarkdownType::class, [
            'label' => 'Description',
            'markdown_height' => 200,
        ])

        ->add('whyYes', MarkdownType::class, [
            'label' => 'Pourquoi Voter Pour',
            'markdown_height' => 200,
        ])

        ->add('whyNot', MarkdownType::class, [
            'label' => 'Pourquoi Voter Contre',
            'markdown_height' => 200,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProjectOption::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => static::class,
            'mode' => 'submit',
        ]);
    }
}
