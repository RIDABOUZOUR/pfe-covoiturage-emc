<?php

namespace App\Domain\Trip;

use App\Entity\City;
use App\Entity\Trip;
use App\Repository\TripRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * US-29 : calcule l'itinéraire des trajets publiés qui n'en ont pas (de démonstration), pour que leur carte montre
 * le tracé routier. US-30 : remplace aussi une distance estimée pendant une panne, dès qu'OSRM répond de nouveau.
 *
 * Les demandes passent par le cache et le limiteur (CachedRouter), avant tout verrou. Le trajet est ensuite
 * verrouillé et relu : rien n'est écrit si ses étapes ont changé, s'il a été annulé ou s'il a reçu un itinéraire
 * entre-temps.
 */
final readonly class ComputeMissingRoutes
{
    public function __construct(
        private TripRepository $trips,
        private TripRouteCalculator $routes,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(int $limit = 100, bool $dryRun = false): MissingRoutesReport
    {
        $report = new MissingRoutesReport();
        foreach ($this->trips->findIdsWithoutRoute($limit) as $id) {
            $trip = $this->trips->find($id);
            if (null === $trip) {
                continue;
            }
            $cities = self::cities($trip);
            $report->itineraries[$id] = implode(' → ', array_map(static fn (City $c): string => $c->getName(), $cities));
            if ($dryRun) {
                continue;
            }

            $legs = $this->routes->legsForCities($cities);
            $estimate = null !== $legs && \in_array(true, array_map(static fn ($leg): bool => $leg->estimated, $legs), true);
            // Une ville sans position, ou OSRM toujours en panne pour un trajet déjà estimé : rien de mieux à écrire.
            if (null === $legs || ($estimate && $trip->isDistanceEstimated())) {
                $report->failed[] = $id;
                continue;
            }
            $saved = $this->entityManager->wrapInTransaction(function () use ($trip, $cities, $legs): bool {
                $this->entityManager->lock($trip, LockMode::PESSIMISTIC_WRITE);
                $this->entityManager->refresh($trip);
                foreach ($trip->getSegments() as $segment) {
                    $this->entityManager->refresh($segment);
                }
                $known = null !== $trip->getDistanceM() && !$trip->isDistanceEstimated();
                if (TripStatus::Published !== $trip->getStatus() || $known || self::cities($trip) !== $cities) {
                    return false;
                }
                $this->routes->apply($trip, $legs);
                $this->entityManager->flush();

                return true;
            });
            if ($saved && $estimate) {
                $report->estimated[] = $id;
            } elseif ($saved) {
                $report->computed[] = $id;
            } else {
                $report->skipped[] = $id;
            }
        }
        $this->entityManager->clear();

        return $report;
    }

    /**
     * @return list<City>
     */
    private static function cities(Trip $trip): array
    {
        return array_map(static fn ($stop): City => $stop->getCity(), $trip->getStops());
    }
}
