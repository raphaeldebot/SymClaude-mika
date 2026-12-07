<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\Order;
use App\Entity\OrderItem;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Construit l'email de confirmation de commande. Le contexte du gabarit ne contient que des scalaires et des
 * tableaux : il est sérialisé dans la file Messenger et rendu plus tard par le worker (ADR 0004).
 */
class ConfirmationCommandeEmail
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%app.email_expediteur%')]
        private readonly string $expediteur,
        #[Autowire('%app.nom_boutique%')]
        private readonly string $nomBoutique,
    ) {
    }

    public function creer(Order $commande): TemplatedEmail
    {
        $adresse = $commande->getShippingAddress();

        return (new TemplatedEmail())
            ->from(new Address($this->expediteur, $this->nomBoutique))
            ->to($commande->getCustomerEmail())
            ->subject(\sprintf('%s : confirmation de votre commande', $this->nomBoutique))
            ->htmlTemplate('emails/confirmation_commande.html.twig')
            ->textTemplate('emails/confirmation_commande.txt.twig')
            ->context([
                'nomBoutique' => $this->nomBoutique,
                'prenom' => $commande->getUser()->getFirstName(),
                'reference' => $commande->getPaymentReference(),
                'datePaiement' => $commande->getPaidAt()?->format('d/m/Y à H:i'),
                'lignes' => array_map(static fn (OrderItem $ligne): array => [
                    'nom' => $ligne->getProductName(),
                    'quantite' => $ligne->getQuantity(),
                    'prixUnitaireEnCentimes' => $ligne->getUnitPriceInCents(),
                    'totalEnCentimes' => $ligne->getLineTotalInCents(),
                ], $commande->getItems()->toArray()),
                'totalEnCentimes' => $commande->getTotalInCents(),
                'adresse' => [
                    'destinataire' => $adresse->getRecipientName(),
                    'ligne1' => $adresse->getLine1(),
                    'ligne2' => $adresse->getLine2(),
                    'codePostal' => $adresse->getPostalCode(),
                    'ville' => $adresse->getCity(),
                    'pays' => $adresse->getCountryCode(),
                ],
                'urlCommande' => $this->urlGenerator->generate(
                    'app_compte_commande',
                    ['id' => $commande->getId()->toRfc4122()],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                ),
            ]);
    }
}
