<?php

namespace App\Infrastructure\Geocoding;

use App\Domain\Geography\CityName;
use App\Domain\Geography\Geocoder;
use App\Domain\Geography\GeoPoint;
use App\Entity\GeocodeCache;
use App\Repository\GeocodeCacheRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Le géocodeur de l'application (US-27), devant Nominatim :
 * - une même ville n'est jamais demandée deux fois : le résultat, trouvé ou non, est conservé en base ;
 * - au plus une demande par seconde, pour toute l'application (limiteur « nominatim », état partagé) : une
 *   demande trop rapprochée attend son tour au lieu d'être refusée ;
 * - une panne n'est pas conservée : la demande suivante réessaie.
 */
#[AsAlias(Geocoder::class)]
final readonly class CachedGeocoder implements Geocoder
{
    public function __construct(
        #[Autowire(service: NominatimGeocoder::class)]
        private Geocoder $inner,
        private GeocodeCacheRepository $cache,
        private EntityManagerInterface $entityManager,
        private RateLimiterFactoryInterface $nominatimLimiter,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function geocode(string $cityName): ?GeoPoint
    {
        $query = self::query($cityName);
        $cached = $this->cache->findOneByQuery($query);
        if (null !== $cached) {
            return $cached->toPoint();
        }

        $this->nominatimLimiter->create('nominatim')->reserve(1)->wait();
        $point = $this->inner->geocode($query);
        $this->logger->info('Nominatim interrogé pour « {query} » : {result}.', ['query' => $query, 'result' => null === $point ? 'introuvable' : 'trouvé']);

        try {
            $this->entityManager->persist(new GeocodeCache($query, $point, $this->clock->now()));
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Une demande simultanée a déjà conservé la même ville : son résultat vaut le nôtre.
        }

        return $point;
    }

    /** Requête normalisée : « Tiznit » et «  tiznit  » sont la même ville. */
    public static function query(string $cityName): string
    {
        return mb_strtolower(CityName::normalize($cityName)).', maroc';
    }
}
