<?php

declare(strict_types=1);

namespace App\Admin\Filter;

use App\Service\Admin\TableauDeBordService;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\ChoiceFilterType;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Filtre « niveau de stock » de la liste des produits : rupture, stock faible, en stock.
 *
 * Les seuils sont ceux du tableau de bord (TableauDeBordService::SEUIL_STOCK_FAIBLE), jamais dupliqués.
 */
final class NiveauStockFilter implements FilterInterface
{
    use FilterTrait;

    public const RUPTURE = 'rupture';
    public const FAIBLE = 'faible';
    public const DISPONIBLE = 'disponible';

    /**
     * @param TranslatableInterface|string|false|null $label
     */
    public static function new(string $propertyName, $label = null): self
    {
        $seuil = TableauDeBordService::SEUIL_STOCK_FAIBLE;

        return (new self())
            ->setFilterFqcn(__CLASS__)
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setFormType(ChoiceFilterType::class)
            ->setFormTypeOption('translation_domain', 'EasyAdminBundle')
            ->setFormTypeOption('value_type_options.choices', [
                'Rupture (0)' => self::RUPTURE,
                sprintf('Stock faible (1 à %d)', $seuil) => self::FAIBLE,
                sprintf('En stock (plus de %d)', $seuil) => self::DISPONIBLE,
            ])
            ->setFormTypeOption('value_type_options.choice_translation_domain', false);
    }

    public function apply(QueryBuilder $queryBuilder, FilterDataDto $filterDataDto, ?FieldDto $fieldDto, EntityDto $entityDto): void
    {
        $colonne = sprintf('%s.%s', $filterDataDto->getEntityAlias(), $filterDataDto->getProperty());
        $seuil = TableauDeBordService::SEUIL_STOCK_FAIBLE;

        $condition = match ($filterDataDto->getValue()) {
            self::RUPTURE => sprintf('%s = 0', $colonne),
            self::FAIBLE => sprintf('%s BETWEEN 1 AND %d', $colonne, $seuil),
            self::DISPONIBLE => sprintf('%s > %d', $colonne, $seuil),
            default => null,
        };

        if (null === $condition) {
            return; // aucune valeur choisie : pas de filtre
        }

        $queryBuilder->andWhere('!=' === $filterDataDto->getComparison() ? sprintf('NOT (%s)', $condition) : $condition);
    }
}
