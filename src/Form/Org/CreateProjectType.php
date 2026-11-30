<?php

namespace App\Form\Org;

use App\Entity\Org\Organisation;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Positive;
use App\Module\Org\DTO\CreateProjectDTO;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

// formulier om een nieuw project aan te maken
// het gebruikt de CreateProjectDTO die al in het project stond, daar heet de titel name
final class CreateProjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('ownerOrganisation', EntityType::class, [
                'class' => Organisation::class,
                'choices' => $options['organisations'],
                'choice_label' => 'name',
                'placeholder' => 'Select organisation',
                'constraints' => [new NotBlank()],
            ])
            ->add('name', TextType::class, [
                'constraints' => [new NotBlank(message: 'Vul een projectnaam in.'), new Length(max: 120)],
            ])
            ->add('summary', TextareaType::class, [
                'constraints' => [new NotBlank(message: 'Vul een samenvatting in.'), new Length(max: 280)],
            ])
            ->add('description', TextareaType::class, [
                'constraints' => [new NotBlank(message: 'Vul een omschrijving in.'), new Length(max: 500)],
            ])
            ->add('capacity', IntegerType::class, [
                'required' => false,
                'constraints' => [new Positive()],
            ])
            ->add('visibility', ChoiceType::class, [
                'choices' => [
                    'Public' => 'public',
                    'Private' => 'private',
                ],
                'placeholder' => 'Choose visibility',
                'constraints' => [new NotBlank()],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CreateProjectDTO::class,
            'organisations' => [],
            'csrf_message' => 'Het beveiligingstoken is ongeldig. Probeer het formulier opnieuw te verzenden.',
        ]);
    }
}
