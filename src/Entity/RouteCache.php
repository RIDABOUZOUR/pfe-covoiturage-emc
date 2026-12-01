<?php

namespace App\Entity;

use App\Domain\Routing\RouteLeg;
use App\Repository\RouteCacheRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Itinéraire OSRM conservé (US-28, diagramme 04) : un même tronçon n'est jamais demandé deux fois.
 *
 * La clé est l'empreinte des coordonnées des deux villes, dans l'ordre : si une ville est déplacée, la clé change.
 * « Pas d'itinéraire » est conservé (distance nulle) ; une panne du service ne l'est pas.
 */
#[ORM\Entity(repositoryClass: RouteCacheRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_route_cache_key_hash', columns: ['key_hash'])]
class RouteCache
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    /** SHA-256 de « lat,lng;lat,lng ». */
    #[ORM\Column(type: Types::STRING, length: 64, options: ['fixed' => true])]
    private string $keyHash;

    #[ORM\Column(nullable: true)]
    private ?int $distanceM;

    #[ORM\Column(nullable: true)]
    private ?int $durationS;

    /** Tracé en JSON : [[longitude, latitude], …]. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $geometry;

    #[ORM\Column]
    private \DateTimeImmutable $fetchedAt;

    public function __construct(string $key, ?RouteLeg $leg, \DateTimeImmutable $fetchedAt)
    {
        $this->keyHash = self::hash($key);
        $this->distanceM = $leg?->distanceM;
        $this->durationS = $leg?->durationS;
        $this->geometry = null === $leg ? null : json_encode($leg->geometry, \JSON_THROW_ON_ERROR);
        $this->fetchedAt = $fetchedAt;
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFetchedAt(): \DateTimeImmutable
    {
        return $this->fetchedAt;
    }

    /** L'itinéraire conservé, ou null s'il n'en existait pas. */
    public function toLeg(): ?RouteLeg
    {
        if (null === $this->distanceM || null === $this->durationS) {
            return null;
        }
        /** @var list<array{float, float}> $geometry */
        $geometry = null === $this->geometry ? [] : json_decode($this->geometry, true, flags: \JSON_THROW_ON_ERROR);

        return new RouteLeg($this->distanceM, $this->durationS, $geometry);
    }
}
