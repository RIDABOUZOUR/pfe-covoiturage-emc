<?php

namespace App\Domain\Geography;

use App\Entity\City;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistre une ville déjà validée (création ou modification) : normalise le nom et calcule le slug (US-05).
 */
final readonly class SaveCity
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @throws CityNameAlreadyUsed si une autre ville a été enregistrée avec le même nom entre-temps
     */
    public function __invoke(City $city): void
    {
        $city->setName(CityName::normalize($city->getName()));
        $city->setSlug(CityName::slug($city->getName()));

        $this->entityManager->persist($city);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new CityNameAlreadyUsed($city->getName(), $e);
        }
    }
}
