<?php

declare(strict_types=1);

namespace App\Admin\Filter;

use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\NumericFilterType;
use EasyCorp\Bundle\EasyAdminBundle\Form\Type\ComparisonType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Filtre sur un prix saisi en euros (« 19,99 ») et comparé à une colonne en centimes entiers.
 *
 * Le champ numérique rend une chaîne (`input: string`) : la conversion en centimes se fait par lecture de la chaîne,
 * jamais par multiplication d'un flottant (le NumericFilter d'EasyAdmin multiplie par 100 et peut manquer d'un centime).
 */
final class PrixEnEurosFilter implements FilterInterface
{
    use FilterTrait;

    /**
     * @param TranslatableInterface|string|false|null $label
     */
    public static function new(string $propertyName, $label = null): self
    {
        return (new self())
            ->setFilterFqcn(__CLASS__)
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setFormType(NumericFilterType::class)
            ->setFormTypeOption('translation_domain', 'EasyAdminBundle')
            ->setFormTypeOption('value_type', NumberType::class)
            ->setFormTypeOption('value_type_options', ['input' => 'string', 'scale' => 2]);
    }

    /** « 19,99 », « 19.9 » ou « 20 » donnent 1999, 1990 et 2000 centimes ; une chaîne non numérique donne null. */
    public static function enCentimes(string $euros): ?int
    {
        if (1 !== preg_match('/^\s*(\d{1,9})(?:[.,](\d+))?\s*$/', $euros, $morceaux)) {
            return null;
        }

        $decimales = substr(str_pad($morceaux[2] ?? '', 2, '0'), 0, 2);

        return (int) $morceaux[1] * 100 + (int) $decimales;
    }

    public function apply(QueryBuilder $queryBuilder, FilterDataDto $filterDataDto, ?FieldDto $fieldDto, EntityDto $entityDto): void
    {
        $colonne = sprintf('%s.%s', $filterDataDto->getEntityAlias(), $filterDataDto->getProperty());
        $comparaison = $filterDataDto->getComparison();
        $valeur = $filterDataDto->getValue();

        if (null === $valeur) {
            $queryBuilder->andWhere(sprintf('%s %s', $colonne, $comparaison));

            return;
        }

        $centimes = self::enCentimes((string) $valeur);
        if (null === $centimes) {
            return;
        }

        if (ComparisonType::BETWEEN === $comparaison) {
            $centimes2 = self::enCentimes((string) $filterDataDto->getValue2());
            if (null === $centimes2) {
                return;
            }

            $queryBuilder->andWhere(sprintf('%s BETWEEN :%s AND :%s', $colonne, $filterDataDto->getParameterName(), $filterDataDto->getParameter2Name()))
                ->setParameter($filterDataDto->getParameterName(), $centimes)
                ->setParameter($filterDataDto->getParameter2Name(), $centimes2);

            return;
        }

        $queryBuilder->andWhere(sprintf('%s %s :%s', $colonne, $comparaison, $filterDataDto->getParameterName()))
            ->setParameter($filterDataDto->getParameterName(), $centimes);
    }
}
