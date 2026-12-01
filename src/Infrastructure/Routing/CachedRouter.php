<?php

namespace App\Infrastructure\Routing;

use App\Domain\Geography\GeoPoint;
use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\Router;
use App\Repository\RouteCacheRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Le calcul d'itinéraire de l'application (US-28), devant le serveur OSRM public :
 * - un même tronçon n'est jamais demandé deux fois : le résultat, itinéraire ou non, est conservé en base,
 *   par paire de points dans l'ordre (Agadir → Essaouira sert à tous les trajets qui y passent) ;
 * - au plus une demande par seconde pour toute l'application (limiteur « osrm ») : une demande trop
 *   rapprochée attend son tour ;
 * - une panne n'est pas conservée : la demande suivante réessaie.
 */
#[AsAlias(Router::class)]
final readonly class CachedRouter implements Router
{
    public function __construct(
        #[Autowire(service: OsrmRouter::class)]
        private Router $inner,
        private RouteCacheRepository $cache,
        private RateLimiterFactoryInterface $osrmLimiter,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function route(GeoPoint $from, GeoPoint $to): ?RouteLeg
    {
        $key = self::key($from, $to);
        $cached = $this->cache->findOneByKey($key);
        if (null !== $cached) {
            return $cached->toLeg();
        }

        $this->osrmLimiter->create('osrm')->reserve(1)->wait();
        $leg = $this->inner->route($from, $to);
        $this->logger->info('OSRM interrogé pour {key} : {result}.', ['key' => $key, 'result' => null === $leg ? 'pas d\'itinéraire' : $leg->distanceM.' m']);
        $this->cache->store($key, $leg, $this->clock->now());

        return $leg;
    }

    /** « lat,lng;lat,lng » à 6 décimales : déplacer une ville change la clé. */
    public static function key(GeoPoint $from, GeoPoint $to): string
    {
        return \sprintf('%s,%s;%s,%s', $from->latitude, $from->longitude, $to->latitude, $to->longitude);
    }
}
