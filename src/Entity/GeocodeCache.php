<?php

namespace App\Entity;

use App\Domain\Geography\GeoPoint;
use App\Repository\GeocodeCacheRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Résultat conservé d'une recherche Nominatim (US-27) : une même ville n'est jamais demandée deux fois.
 * Une ville introuvable est conservée aussi (latitude et longitude nulles) ; une panne du service ne l'est pas.
 */
#[ORM\Entity(repositoryClass: GeocodeCacheRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_geocode_cache_query_hash', columns: ['query_hash'])]
class GeocodeCache
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    /** SHA-256 de la requête normalisée. */
    #[ORM\Column(type: Types::STRING, length: 64, options: ['fixed' => true])]
    private string $queryHash;

    #[ORM\Column(length: 255)]
    private string $query;

    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6, nullable: true)]
    private ?string $lat;

    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6, nullable: true)]
    private ?string $lng;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $displayName;

    #[ORM\Column]
    private \DateTimeImmutable $fetchedAt;

    public function __construct(string $query, ?GeoPoint $point, \DateTimeImmutable $fetchedAt)
    {
        $this->query = $query;
        $this->queryHash = self::hash($query);
        $this->lat = $point?->latitude;
        $this->lng = $point?->longitude;
        $this->displayName = null === $point ? null : mb_substr($point->displayName, 0, 255);
        $this->fetchedAt = $fetchedAt;
    }

    public static function hash(string $query): string
    {
        return hash('sha256', $query);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuery(): string
    {
        return $this->query;
    }

    public function getFetchedAt(): \DateTimeImmutable
    {
        return $this->fetchedAt;
    }

    /** Le point conservé, ou null si la ville était introuvable. */
    public function toPoint(): ?GeoPoint
    {
        return null === $this->lat || null === $this->lng ? null : new GeoPoint($this->lat, $this->lng, (string) $this->displayName);
    }
}
