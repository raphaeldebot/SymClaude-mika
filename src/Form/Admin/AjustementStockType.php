<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Form\Admin\Model\AjustementStock;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<mixed> */
final class AjustementStockType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('delta', IntegerType::class, [
                'label' => 'Quantité à ajouter (positive) ou à retirer (négative)',
                'help' => 'Entre -10 000 et 10 000, différent de 0.',
            ])
            ->add('motif', TextType::class, [
                'label' => 'Motif (facultatif)',
                'required' => false,
            ])
            ->add('ajuster', SubmitType::class, [
                'label' => 'Ajuster le stock',
                'attr' => ['class' => 'btn btn-primary'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => AjustementStock::class]);
    }
}
