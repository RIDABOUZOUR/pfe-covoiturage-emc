<?php

namespace App\Demo;

use App\Domain\Account\RegisterUser;
use App\Domain\Account\RegistrationData;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookTrip;
use App\Domain\Fleet\RegisterVehicle;
use App\Domain\Fleet\VehicleData;
use App\Domain\Geography\CityName;
use App\Domain\Geography\SaveCity;
use App\Domain\Payment\CardDetails;
use App\Domain\Trip\PublishTrip;
use App\Domain\Trip\StopData;
use App\Domain\Trip\TripData;
use App\Entity\City;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\BookingRepository;
use App\Repository\CityRepository;
use App\Repository\TripRepository;
use App\Repository\UserRepository;
use App\Repository\VehicleRepository;
use Psr\Clock\ClockInterface;

/**
 * Charge les données de démonstration. Idempotent : ne crée que ce qui manque, on peut le relancer sans risque.
 *
 * N'utilise pas Foundry (installé en dev et en test seulement) : il doit fonctionner dans l'image Docker du niveau 5.
 */
final readonly class DemoLoader
{
    public function __construct(
        private CityRepository $cities,
        private SaveCity $saveCity,
        private UserRepository $users,
        private VehicleRepository $vehicles,
        private TripRepository $trips,
        private RegisterUser $registerUser,
        private RegisterVehicle $registerVehicle,
        private PublishTrip $publishTrip,
        private BookTrip $bookTrip,
        private BookingRepository $bookings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return int nombre de villes créées
     */
    public function loadCities(): int
    {
        $created = 0;

        foreach (DemoCities::all() as $data) {
            if (null !== $this->cities->findOneBySlug(CityName::slug($data['name']))) {
                continue;
            }

            $city = new City();
            $city->setName($data['name']);
            $city->setRegion($data['region']);
            $city->setLatitude($data['latitude']);
            $city->setLongitude($data['longitude']);
            ($this->saveCity)($city);
            ++$created;
        }

        return $created;
    }

    /**
     * Conducteurs, leur véhicule et leurs trajets (DemoTrips). Les villes doivent être chargées avant.
     * Un conducteur qui a déjà des trajets n'en reçoit pas de nouveaux.
     *
     * @return array{drivers: int, trips: int} nombres créés
     */
    public function loadDriversAndTrips(): array
    {
        $created = ['drivers' => 0, 'trips' => 0];
        $today = $this->clock->now()->setTimezone(new \DateTimeZone('Africa/Casablanca'));

        foreach (DemoTrips::drivers() as $data) {
            $driver = $this->users->findOneByEmail($data['email']);
            if (null === $driver) {
                $driver = $this->registerAccount($data);
                ++$created['drivers'];
            }

            $vehicle = $this->vehicles->findOneByPlate($data['vehicle']['plate'])
                ?? $this->registerVehicle($driver, $data['vehicle']);

            if ($this->trips->count(['driver' => $driver]) > 0) {
                continue;
            }

            foreach ($data['trips'] as $trip) {
                ($this->publishTrip)($driver, $this->tripData($vehicle, $trip, $today));
                ++$created['trips'];
            }
        }

        return $created;
    }

    /**
     * Passagers de démo sans véhicule (DemoTrips::passengers, US-03).
     *
     * @return int nombre de comptes créés
     */
    public function loadPassengers(): int
    {
        $created = 0;

        foreach (DemoTrips::passengers() as $data) {
            if (null !== $this->users->findOneByEmail($data['email'])) {
                continue;
            }
            $this->registerAccount($data);
            ++$created;
        }

        return $created;
    }

    /**
     * Réservations entre comptes de démo (DemoTrips::bookings), par le vrai service de réservation.
     * Les conducteurs, leurs trajets et les passagers doivent être chargés avant.
     *
     * @return int nombre de réservations créées
     */
    public function loadBookings(): int
    {
        $created = 0;

        foreach (DemoTrips::bookings() as $data) {
            if (null !== $this->bookings->findOneByIdempotencyKey($data['key'])) {
                continue;
            }
            $passenger = $this->users->findOneByEmail($data['passenger']);
            $driver = $this->users->findOneByEmail($data['driver']);
            $trip = null === $driver ? null : ($this->trips->findBy(['driver' => $driver], ['departureAt' => 'ASC'])[$data['trip']] ?? null);
            if (null === $passenger || null === $trip) {
                continue;
            }

            $positions = [];
            foreach ($trip->getStops() as $stop) {
                $positions[$stop->getCity()->getName()] = $stop->getPosition();
            }
            $card = CardDetails::fromInput(DemoTrips::TEST_CARD, $this->clock->now()->modify('+2 years')->format('m/y'), '123', $this->clock->now());
            ($this->bookTrip)($passenger, new BookingRequest($trip, $positions[$data['from']], $positions[$data['to']], $data['seats'], $data['key'], $card));
            ++$created;
        }

        return $created;
    }

    /**
     * @param array{email: string, firstName: string, lastName: string, phone: string} $data
     */
    private function registerAccount(array $data): User
    {
        $registration = new RegistrationData();
        $registration->email = $data['email'];
        $registration->plainPassword = DemoTrips::PASSWORD;
        $registration->firstName = $data['firstName'];
        $registration->lastName = $data['lastName'];
        $registration->phone = $data['phone'];

        return ($this->registerUser)($registration);
    }

    /**
     * @param array{brand: string, model: string, color: string, plate: string, seats: int} $data
     */
    private function registerVehicle(User $driver, array $data): Vehicle
    {
        $vehicle = new VehicleData();
        $vehicle->brand = $data['brand'];
        $vehicle->model = $data['model'];
        $vehicle->color = $data['color'];
        $vehicle->plate = $data['plate'];
        $vehicle->seats = $data['seats'];

        return ($this->registerVehicle)($driver, $vehicle);
    }

    /**
     * @param array{day: int, seats: int, stops: list<array{0: string, 1: string, 2?: int}>} $trip
     */
    private function tripData(Vehicle $vehicle, array $trip, \DateTimeImmutable $today): TripData
    {
        $data = new TripData();
        $data->vehicle = $vehicle;
        $data->seats = $trip['seats'];
        $day = $today->modify(\sprintf('+%d days', $trip['day']));

        foreach ($trip['stops'] as $stop) {
            [$hour, $minute] = array_map(intval(...), explode(':', $stop[1]));
            $data->stops[] = StopData::of($this->city($stop[0]), $day->setTime($hour, $minute), $stop[2] ?? null);
        }

        return $data;
    }

    private function city(string $name): City
    {
        $city = $this->cities->findOneBySlug(CityName::slug($name));
        if (null === $city) {
            throw new \LogicException(\sprintf('Ville de démonstration inconnue : %s. Chargez les villes avant les trajets.', $name));
        }

        return $city;
    }
}
