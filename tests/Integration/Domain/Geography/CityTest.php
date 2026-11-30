<?php

namespace App\Tests\Integration\Domain\Geography;

use App\Domain\Geography\DeleteCity;
use App\Domain\Geography\Region;
use App\Domain\Geography\SaveCity;
use App\Entity\City;
use App\Repository\CityRepository;
use App\Tests\Factory\CityFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-05 : règles de gestion des villes (validation, enregistrement, suppression).
 */
final class CityTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testSaveCityNormaliseLeNomEtCalculeLeSlug(): void
    {
        $city = $this->newCity('  Béni   Mellal ');

        self::getContainer()->get(SaveCity::class)($city);

        self::assertSame('Béni Mellal', $city->getName());
        self::assertSame('beni-mellal', $city->getSlug());
    }

    public function testUnNomDejaPrisEstRefuseMemeEcritAutrement(): void
    {
        CityFactory::createOne(['name' => 'Fès']);

        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($this->newCity('FES'));

        self::assertCount(1, $violations);
        self::assertSame('name', $violations[0]->getPropertyPath());
        self::assertSame('Une ville porte déjà ce nom.', $violations[0]->getMessage());
    }

    public function testUneVilleNEstPasSonPropreDoublonQuandOnLaModifie(): void
    {
        $city = CityFactory::createOne(['name' => 'Fes']);
        $city->setName('Fès');

        self::assertCount(0, self::getContainer()->get(ValidatorInterface::class)->validate($city));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function outOfZone(): iterable
    {
        yield 'latitude et longitude inversées' => ['-9.598100', '30.427800', 'latitude'];
        yield 'latitude trop au nord' => ['48.856600', '-5.000000', 'latitude'];
        yield 'longitude trop à l\'est' => ['33.000000', '2.350000', 'longitude'];
    }

    #[DataProvider('outOfZone')]
    public function testLesCoordonneesDoiventEtreDansLaZoneDeLaPlateforme(string $latitude, string $longitude, string $field): void
    {
        $city = $this->newCity('Ailleurs', $latitude, $longitude);

        $paths = array_map(
            static fn ($violation): string => $violation->getPropertyPath(),
            iterator_to_array(self::getContainer()->get(ValidatorInterface::class)->validate($city)),
        );

        self::assertContains($field, $paths);
    }

    public function testUneVilleInutiliseePeutEtreSupprimee(): void
    {
        $city = CityFactory::createOne(['name' => 'Tiznit']);

        self::getContainer()->get(DeleteCity::class)($city);

        self::assertNull(self::getContainer()->get(CityRepository::class)->findOneBySlug('tiznit'));
    }

    private function newCity(string $name, string $latitude = '30.427800', string $longitude = '-9.598100'): City
    {
        $city = new City();
        $city->setName($name);
        $city->setRegion(Region::SoussMassa);
        $city->setLatitude($latitude);
        $city->setLongitude($longitude);

        return $city;
    }
}
