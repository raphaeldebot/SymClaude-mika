<?php

declare(strict_types=1);

namespace App\Tests\Mail;

use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Mail\ConfirmationCommandeEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ConfirmationCommandeEmailTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLEmailPorteLaMarqueSylpheaLExpediteurEtLeSujet(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['name' => 'Ocarina alto en do', 'priceInCents' => 5900, 'stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]], OrderStatus::Paid)->create();

        $email = self::getContainer()->get(ConfirmationCommandeEmail::class)->creer($commande);

        $expediteur = $email->getFrom()[0];
        self::assertSame('Sylphéa', $expediteur->getName());
        self::assertSame('Sylphéa : confirmation de votre commande', $email->getSubject());

        $twig = self::getContainer()->get(Environment::class);
        $html = $twig->render($email->getHtmlTemplate(), $email->getContext());
        $texte = $twig->render($email->getTextTemplate(), $email->getContext());

        foreach ([$html, $texte] as $corps) {
            self::assertStringContainsString('Sylphéa', $corps);
            self::assertStringContainsString("L'art du souffle", html_entity_decode($corps));
            self::assertStringContainsString('Ocarina alto en do', $corps);
        }
        self::assertStringContainsString('#EDE5D5', $html, 'Fond ivoire en CSS en ligne.');
        self::assertStringNotContainsString('<link', $html, 'Aucune feuille de style externe.');
        self::assertStringNotContainsString('@import', $html);
    }
}
