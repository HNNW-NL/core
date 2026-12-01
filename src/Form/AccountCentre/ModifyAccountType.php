<?php

namespace App\Form\AccountCentre;

use App\Module\AccountCentre\DTO\ModifyAccountDTO;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Url;

// formulier om je profiel en account gegevens te wijzigen
final class ModifyAccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class, [
                'constraints' => [new NotBlank(message: 'Vul een gebruikersnaam in.'), new Length(max: 255, maxMessage: 'Maximaal 255 tekens toegestaan.')],
            ])
            ->add('firstName', TextType::class, [
                'constraints' => [new NotBlank(message: 'Vul je voornaam in.'), new Length(max: 255, maxMessage: 'Maximaal 255 tekens toegestaan.')],
            ])
            ->add('lastName', TextType::class, [
                'constraints' => [new NotBlank(message: 'Vul je achternaam in.'), new Length(max: 255, maxMessage: 'Maximaal 255 tekens toegestaan.')],
            ])
            ->add('displayName', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 255, maxMessage: 'Maximaal 255 tekens toegestaan.')],
            ])
            ->add('avatarUrl', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 2048, maxMessage: 'Maximaal 2048 tekens toegestaan.'), new Url(protocols: ['http', 'https'], message: 'Vul een geldige HTTP- of HTTPS-URL in.')],
            ])
            ->add('location', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 255, maxMessage: 'Maximaal 255 tekens toegestaan.')],
            ])
            ->add('description', TextareaType::class, [
                'required' => false,
                'constraints' => [new Length(max: 5000, maxMessage: 'Maximaal 5000 tekens toegestaan.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ModifyAccountDTO::class,
            'csrf_message' => 'Het beveiligingstoken is ongeldig. Probeer het formulier opnieuw te verzenden.',
        ]);
    }
}
