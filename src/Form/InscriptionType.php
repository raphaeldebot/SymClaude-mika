<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\Inscription;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<mixed> */
final class InscriptionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // DTO immuable : le formulaire le construit via empty_data, l'écriture par propriété est neutralisée.
        $builder
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'setter' => self::ignorer(...),
                'attr' => ['autocomplete' => 'email', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'maxlength' => 180],
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'setter' => self::ignorer(...),
                'attr' => ['autocomplete' => 'given-name', 'autocapitalize' => 'words', 'spellcheck' => 'false', 'maxlength' => 100],
            ])
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'setter' => self::ignorer(...),
                'attr' => ['autocomplete' => 'family-name', 'autocapitalize' => 'words', 'spellcheck' => 'false', 'maxlength' => 100],
            ])
            ->add('motDePasse', PasswordType::class, [
                'label' => 'Mot de passe',
                'setter' => self::ignorer(...),
                'attr' => ['autocomplete' => 'new-password', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'minlength' => Inscription::MOT_DE_PASSE_MIN, 'maxlength' => Inscription::MOT_DE_PASSE_MAX],
            ])
            ->add('confirmation', PasswordType::class, [
                'label' => 'Confirmation du mot de passe',
                'setter' => self::ignorer(...),
                'attr' => ['autocomplete' => 'new-password', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'maxlength' => Inscription::MOT_DE_PASSE_MAX],
            ]);
    }

    private static function ignorer(): void
    {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Le DTO est readonly : on le construit via le constructeur (empty_data).
        $resolver->setDefaults([
            'data_class' => Inscription::class,
            'empty_data' => static fn ($form): Inscription => new Inscription(
                (string) $form->get('email')->getData(),
                (string) $form->get('prenom')->getData(),
                (string) $form->get('nom')->getData(),
                (string) $form->get('motDePasse')->getData(),
                (string) $form->get('confirmation')->getData(),
            ),
        ]);
    }
}
