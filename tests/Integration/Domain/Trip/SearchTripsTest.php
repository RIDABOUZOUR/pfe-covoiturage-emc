<?php

namespace App\Tests\Integration\Domain\Trip;

use App\Domain\Trip\SearchCriteria;
use App\Domain\Trip\SearchResult;
use App\Domain\Trip\SearchTrips;
use App\Domain\Trip\TripStatus;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-13 : rechercher un trajet. Un test par règle.
 *
 * En décembre 2026, Casablanca est à UTC+00:00 : les heures UTC des données sont aussi les heures locales.
 */
final class SearchTripsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';
    private const DAY = '2026-12-02';

    private City $agadir;
    private City $essaouira;
    private City $safi;
    private City $casablanca;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);
        $this->agadir = CityFactory::createOne(['name' => 'Agadir']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira']);
        $this->safi = CityFactory::createOne(['name' => 'Safi']);
        $this->casablanca = CityFactory::createOne(['name' => 'Casablanca']);
    }

    public function testLesVillesPeuventEtreDesEtapesIntermediaires(): void
    {
        // Agadir 08:00 → Essaouira 10:00 → Safi 12:00 → Casablanca 14:00.
        $trip = $this->briefTrip('08:00');

        $matches = $this->search($this->essaouira, $this->safi)->matches;

        self::assertCount(1, $matches);
        self::assertSame($trip->getId(), $matches[0]->trip->getId());
        self::assertSame('Essaouira', $matches[0]->quote->boarding->getCity()->getName());
        self::assertSame('10:00', $matches[0]->quote->boarding->getDepartureAt()->format('H:i'));
        self::assertSame('Safi', $matches[0]->quote->alighting->getCity()->getName());
        self::assertSame('12:00', $matches[0]->quote->alighting->getArrivalAt()->format('H:i'));
        self::assertCount(4, $matches[0]->trip->getStops(), 'Le trajet garde toutes ses étapes.');
    }

    public function testLeSensInverseNEstPasTrouve(): void
    {
        $this->briefTrip('08:00');

        self::assertSame([], $this->search($this->safi, $this->essaouira)->matches);
    }

    public function testUnTrajetAnnuleEstExclu(): void
    {
        $this->briefTrip('08:00', status: TripStatus::Cancelled);

        self::assertSame([], $this->search($this->agadir, $this->casablanca)->matches);
    }

    public function testUneMonteePasseeEstExcluMaisPasLaSuiteDuTrajet(): void
    {
        static::mockTime(self::DAY.' 11:00:00+00:00');
        $this->briefTrip('08:00');

        self::assertSame([], $this->search($this->essaouira, $this->casablanca)->matches, 'Essaouira est passée à 10:00.');
        self::assertCount(1, $this->search($this->safi, $this->casablanca)->matches, 'Safi n\'est atteinte qu\'à 12:00.');
    }

    public function testSeulsLesTrajetsDuJourDemandeSontTrouves(): void
    {
        $this->briefTrip('08:00', day: '2026-12-03');

        self::assertSame([], $this->search($this->agadir, $this->casablanca)->matches);
    }

    public function testLeJourEstCeluiDeCasablanca(): void
    {
        // Le 2 juillet, Casablanca est à UTC+01:00 : 22:30 UTC = 23:30 le 2 juillet à Casablanca,
        // et 23:30 UTC = 00:30 le 3 juillet.
        static::mockTime('2026-06-01 10:00:00+00:00');
        $this->trip([[$this->agadir, '2026-07-02 22:30'], [$this->essaouira, '2026-07-02 23:30']]);
        $this->trip([[$this->agadir, '2026-07-02 23:30'], [$this->essaouira, '2026-07-03 01:30']]);

        $onJuly2 = $this->search($this->agadir, $this->essaouira, '2026-07-02')->matches;
        $onJuly3 = $this->search($this->agadir, $this->essaouira, '2026-07-03')->matches;

        self::assertSame(['2026-07-02 22:30'], array_map(static fn ($m): string => $m->quote->boarding->getDepartureAt()->format('Y-m-d H:i'), $onJuly2));
        self::assertSame(['2026-07-02 23:30'], array_map(static fn ($m): string => $m->quote->boarding->getDepartureAt()->format('Y-m-d H:i'), $onJuly3));
    }

    public function testLesResultatsSontTriesParHeureDeMontee(): void
    {
        // Montée à Essaouira : 15:00, 10:00, puis 12:00.
        $this->briefTrip('13:00');
        $this->trip([[$this->essaouira, self::DAY.' 10:00'], [$this->casablanca, self::DAY.' 14:00']]);
        $this->trip([[$this->agadir, self::DAY.' 09:00'], [$this->essaouira, self::DAY.' 12:00'], [$this->casablanca, self::DAY.' 16:00']]);

        $times = array_map(
            static fn ($match): string => $match->quote->boarding->getDepartureAt()->format('H:i'),
            $this->search($this->essaouira, $this->casablanca)->matches,
        );

        self::assertSame(['10:00', '12:00', '15:00'], $times);
    }

    public function testLesPlacesSeComptentSurMaPortionSeulement(): void
    {
        $trip = $this->briefTrip('08:00'); // 3 places sur chaque tronçon
        $this->bookSeats($trip, 0, 3); // Agadir → Essaouira complet
        $this->bookSeats($trip, 1, 1); // Essaouira → Safi : 2 places libres

        self::assertCount(1, $this->search($this->essaouira, $this->casablanca)->matches, 'Le tronçon complet est hors de ma portion.');
        self::assertSame([], $this->search($this->agadir, $this->safi)->matches, 'Le tronçon complet est sur ma portion.');
        self::assertCount(1, $this->search($this->essaouira, $this->casablanca, seats: 2)->matches);
        self::assertSame([], $this->search($this->essaouira, $this->casablanca, seats: 3)->matches, 'Il ne reste que 2 places sur Essaouira → Safi.');
    }

    public function testLePrixEtLesPlacesRestantesSontCeuxDeMaPortion(): void
    {
        $trip = $this->briefTrip('08:00');
        $this->bookSeats($trip, 2, 1);

        $match = $this->search($this->essaouira, $this->casablanca, seats: 2)->matches[0];

        self::assertSame(20_000, $match->quote->priceCents, 'Deux tronçons à 100 DH.');
        self::assertSame(40_000, $match->quote->totalCents);
        self::assertSame(2, $match->quote->freeSeats, 'Minimum des places libres sur Essaouira → Safi (3) et Safi → Casablanca (2).');
    }

    public function testLesTrajetsDuConducteurConnecteSontExclus(): void
    {
        $driver = UserFactory::createOne();
        $this->briefTrip('08:00', driver: $driver);

        self::assertSame([], $this->search($this->agadir, $this->casablanca, viewer: $driver)->matches);
        self::assertCount(1, $this->search($this->agadir, $this->casablanca, viewer: UserFactory::createOne())->matches);
    }

    public function testSansResultatLeProchainJourDisponibleEstIndique(): void
    {
        $this->briefTrip('08:00', day: '2026-12-05');
        $this->briefTrip('08:00', day: '2026-12-09');

        $result = $this->search($this->essaouira, $this->casablanca);

        self::assertSame([], $result->matches);
        self::assertSame('2026-12-05 10:00', $result->nextBoardingAt?->format('Y-m-d H:i'));
    }

    public function testSansAucunTrajetAVenirPasDeSuggestion(): void
    {
        $this->briefTrip('08:00', day: '2026-12-05', status: TripStatus::Cancelled);

        self::assertNull($this->search($this->essaouira, $this->casablanca)->nextBoardingAt);
    }

    public function testDeuxVillesIdentiquesOuUneDatePasseeSontRefusees(): void
    {
        $validator = self::getContainer()->get(ValidatorInterface::class);

        $sameCity = $validator->validate(SearchCriteria::of($this->agadir, $this->agadir, new \DateTimeImmutable(self::DAY)));
        $past = $validator->validate(SearchCriteria::of($this->agadir, $this->safi, new \DateTimeImmutable('2026-11-30')));
        $today = $validator->validate(SearchCriteria::of($this->agadir, $this->safi, new \DateTimeImmutable('2026-12-01')));
        $tooManySeats = $validator->validate(SearchCriteria::of($this->agadir, $this->safi, new \DateTimeImmutable(self::DAY), 5));

        self::assertSame('Choisissez deux villes différentes.', $sameCity[0]?->getMessage());
        self::assertSame('Choisissez aujourd\'hui ou un jour à venir.', $past[0]?->getMessage());
        self::assertCount(0, $today);
        self::assertSame('Cherchez de 1 à 4 places.', $tooManySeats[0]?->getMessage());
    }

    private function search(City $from, City $to, string $day = self::DAY, int $seats = 1, ?User $viewer = null): SearchResult
    {
        return self::getContainer()->get(SearchTrips::class)(
            SearchCriteria::of($from, $to, new \DateTimeImmutable($day, new \DateTimeZone('Africa/Casablanca')), $seats),
            $viewer,
        );
    }

    /** Agadir → Essaouira → Safi → Casablanca, une étape toutes les 2 heures, 100 DH le tronçon, 3 places. */
    private function briefTrip(string $time, string $day = self::DAY, TripStatus $status = TripStatus::Published, ?User $driver = null): Trip
    {
        return TripFactory::new()
            ->through([$this->agadir, $this->essaouira, $this->safi, $this->casablanca], new \DateTimeImmutable($day.' '.$time.':00+00:00'))
            ->create([
                'vehicle' => null === $driver ? VehicleFactory::new() : VehicleFactory::createOne(['owner' => $driver]),
                'status' => $status,
            ]);
    }

    /**
     * @param list<array{City, string}> $stops ville et horaire UTC
     */
    private function trip(array $stops): Trip
    {
        return TripFactory::createOne(['stops' => array_map(
            static fn (array $stop, int $i): array => [$stop[0], new \DateTimeImmutable($stop[1].':00+00:00'), 0 === $i ? null : 10_000],
            $stops,
            array_keys($stops),
        )]);
    }

    private function bookSeats(Trip $trip, int $segment, int $seats): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE App\Entity\TripSegment s SET s.seatsBooked = :seats WHERE s.trip = :trip AND s.position = :position')
            ->setParameters(['seats' => $seats, 'trip' => $trip->getId(), 'position' => $segment])
            ->execute();
        $em->clear();
    }
}
