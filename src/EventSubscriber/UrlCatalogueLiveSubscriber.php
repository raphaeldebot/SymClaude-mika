<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Garde l'URL du catalogue lisible : Live écrit toutes les propriétés `url: true` (y compris vides ou par défaut) dans
 * l'en-tête `X-Live-Url` ; on retire ici les paramètres vides, `tri=nouveautes` et `page=1`.
 * Seuls les paramètres du catalogue sont touchés (les autres paramètres de l'URL sont conservés tels quels).
 */
final class UrlCatalogueLiveSubscriber implements EventSubscriberInterface
{
    private const COMPOSANT = 'CatalogueProduits';
    private const EN_TETE = 'X-Live-Url';
    private const PARAMETRES = ['q', 'tri', 'enStock', 'prixMin', 'prixMax', 'page'];

    public static function getSubscribedEvents(): array
    {
        // Après LiveUrlSubscriber (priorité 0), qui produit l'en-tête.
        return [KernelEvents::RESPONSE => ['surReponse', -10]];
    }

    public function surReponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || self::COMPOSANT !== $event->getRequest()->attributes->get('_live_component')) {
            return;
        }

        $reponse = $event->getResponse();
        $url = $reponse->headers->get(self::EN_TETE);
        if (null !== $url && '' !== $url) {
            $reponse->headers->set(self::EN_TETE, self::nettoyer($url));
        }
    }

    public static function nettoyer(string $url): string
    {
        [$chemin, $requete] = array_pad(explode('?', $url, 2), 2, '');
        parse_str($requete, $parametres);

        foreach (self::PARAMETRES as $nom) {
            if (!\array_key_exists($nom, $parametres)) {
                continue;
            }
            $valeur = $parametres[$nom];
            if ('' === $valeur || ('tri' === $nom && 'nouveautes' === $valeur) || ('page' === $nom && '1' === $valeur)) {
                unset($parametres[$nom]);
            }
        }

        return [] === $parametres ? $chemin : $chemin.'?'.http_build_query($parametres);
    }
}
