<?php

namespace App\Tests\Unit\Domain\Trip;

use App\Domain\Trip\InvalidPortion;
use App\Domain\Trip\SegmentPricer;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-09 : le prix d'une portion est la somme des prix des tronçons qu'elle couvre.
 */
final class SegmentPricerTest extends TestCase
{
    private SegmentPricer $pricer;

    protected function setUp(): void
    {
        $this->pricer = new SegmentPricer();
    }

    public function testLExempleDuSujetEssaouiraCasablancaCoute265Dh(): void
    {
        $trip = self::exampleFromTheBrief();

        self::assertSame(26_500, $this->pricer->priceFor($trip, 1, 3), '95 + 170 = 265 DH');
        self::assertSame(39_000, $this->pricer->fullPrice($trip), '125 + 95 + 170 = 390 DH');
    }

    public function testUnTronconSeulCouteSonProprePrix(): void
    {
        $trip = self::exampleFromTheBrief();

        self::assertSame(12_500, $this->pricer->priceFor($trip, 0, 1));
        self::assertSame(9_500, $this->pricer->priceFor($trip, 1, 2));
        self::assertSame(17_000, $this->pricer->priceFor($trip, 2, 3));
    }

    public function testReserverEnDeuxMorceauxNeCouteJamaisMoinsCherQuEnUneFois(): void
    {
        $trip = self::trip([4_000, 12_550, 1, 9_999, 200_000]);
        $last = 5;

        for ($a = 0; $a < $last; ++$a) {
            for ($b = $a + 1; $b < $last; ++$b) {
                for ($c = $b + 1; $c <= $last; ++$c) {
                    self::assertSame(
                        $this->pricer->priceFor($trip, $a, $c),
                        $this->pricer->priceFor($trip, $a, $b) + $this->pricer->priceFor($trip, $b, $c),
                        "Portion $a → $c contre $a → $b puis $b → $c",
                    );
                }
            }
        }
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function invalidPortions(): iterable
    {
        yield 'descente avant la montée' => [2, 1];
        yield 'montée et descente à la même étape' => [1, 1];
        yield 'montée avant le départ' => [-1, 2];
        yield 'descente après l\'arrivée' => [1, 4];
    }

    #[DataProvider('invalidPortions')]
    public function testUnePortionInvalideEstRefusee(int $from, int $to): void
    {
        $this->expectException(InvalidPortion::class);
        $this->pricer->priceFor(self::exampleFromTheBrief(), $from, $to);
    }

    public function testLaGrilleContientToutesLesPortionsMonteeAvantDescente(): void
    {
        $grid = $this->pricer->priceGrid(self::exampleFromTheBrief());

        self::assertSame([
            0 => [1 => 12_500, 2 => 22_000, 3 => 39_000],
            1 => [2 => 9_500, 3 => 26_500],
            2 => [3 => 17_000],
        ], $grid);
    }

    /** Agadir → Essaouira 125 DH, Essaouira → Safi 95 DH, Safi → Casablanca 170 DH. */
    private static function exampleFromTheBrief(): Trip
    {
        return self::trip([12_500, 9_500, 17_000]);
    }

    /**
     * Trajet en mémoire, sans base de données : une étape par heure, un tronçon par prix.
     *
     * @param list<int> $segmentPrices
     */
    private static function trip(array $segmentPrices): Trip
    {
        $now = new \DateTimeImmutable('2026-12-01 10:00:00+00:00');
        $driver = new User('conducteur@example.ma', 'hash', 'Youssef', 'Alaoui', '+212600000001', $now);
        $trip = new Trip($driver, new Vehicle($driver, 'Dacia', 'Logan', 'Gris', '12345-A-6', 4), 3, $now);

        foreach ([null, ...$segmentPrices] as $i => $price) {
            $city = new City();
            $city->setName("Ville $i");
            $trip->addStop($city, $now->modify(\sprintf('+%d hours', 24 + $i)), $price);
        }

        return $trip;
    }
}
