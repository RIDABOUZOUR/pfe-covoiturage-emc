<?php

/*
 * US-18 : script lancé en parallèle par BookingConcurrencyTest, une fois par passager.
 *
 * Usage : php tests/Support/book_concurrently.php <trip id> <passager id> <instant de départ (microtime)>
 * Démarre le kernel de test, attend l'instant commun pour que toutes les demandes arrivent ensemble,
 * réserve 1 place du trajet complet et écrit « confirmed », « refused » ou « error: … ».
 */

use App\Domain\Booking\BookingRefused;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookTrip;
use App\Domain\Payment\CardDetails;
use App\Entity\Trip;
use App\Entity\User;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 2).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');

[, $tripId, $passengerId, $startAt] = $_SERVER['argv'];

$kernel = new Kernel('test', (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();
// Conteneur de test (framework.test) : il expose les services privés comme BookTrip.
$container = $kernel->getContainer()->get('test.service_container'); // @phpstan-ignore symfonyContainer.serviceNotFound
$entityManager = $container->get(EntityManagerInterface::class);
$trip = $entityManager->find(Trip::class, (int) $tripId);
$passenger = $entityManager->find(User::class, (int) $passengerId);
\assert($trip instanceof Trip && $passenger instanceof User);
$last = count($trip->getStops()) - 1;

while (microtime(true) < (float) $startAt) {
    usleep(1_000);
}

try {
    $card = CardDetails::fromInput('4242 4242 4242 4242', '12/40', '123', new DateTimeImmutable());
    $container->get(BookTrip::class)($passenger, new BookingRequest($trip, 0, $last, 1, Uuid::v4()->toRfc4122(), $card));
    echo 'confirmed';
} catch (BookingRefused) {
    echo 'refused';
} catch (Throwable $e) {
    echo 'error: '.$e::class.' '.$e->getMessage();
}
