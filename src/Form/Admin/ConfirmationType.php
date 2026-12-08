<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Formulaire de confirmation sans champ (jeton CSRF « submit » automatique) : un seul bouton.
 *
 * @extends AbstractType<mixed>
 */
final class ConfirmationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('confirmer', SubmitType::class, [
            'label' => 'Confirmer',
            'attr' => ['class' => 'btn btn-primary'],
        ]);
    }
}
