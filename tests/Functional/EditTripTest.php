<?php

namespace App\Tests\Functional;

use App\Entity\Trip;
use App\Entity\User;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-11 : modifier un trajet depuis l'espace conducteur.
 */
final class EditTripTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private KernelBrowser $client;
    private User $driver;
    private Trip $trip;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime(self::NOW);
        $this->driver = UserFactory::createOne();
        CityFactory::createOne(['name' => 'Safi']);
        // Agadir 08:00 → Essaouira 10:00 → Casablanca 12:00, le 2 décembre (Casablanca = UTC en décembre 2026).
        $this->trip = TripFactory::new()
            ->through([
                CityFactory::createOne(['name' => 'Agadir']),
                CityFactory::createOne(['name' => 'Essaouira']),
                CityFactory::createOne(['name' => 'Casablanca']),
            ], new \DateTimeImmutable('2026-12-02 08:00:00+00:00'))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4])]);
        $this->client->loginUser($this->driver);
    }

    public function testLaFicheProposeDeModifierLeTrajet(): void
    {
        $this->client->request('GET', $this->showUrl());

        self::assertSelectorExists(\sprintf('a[href="%s"]', $this->editUrl()));
    }

    public function testLeFormulaireEstPreRempliEtLaModificationRameneALaFiche(): void
    {
        $crawler = $this->client->request('GET', $this->editUrl());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.trip-locked');

        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        self::assertSame('2026-12-02T08:00', $form['trip[stops][0][at]']->getValue());
        self::assertSame('100.00', str_replace(',', '.', (string) $form['trip[stops][1][priceCents]']->getValue()));

        // Ajout de Safi avant l'arrivée, comme le ferait le bouton « Ajouter une étape ».
        $values = $form->getPhpValues();
        $values['trip']['stops'][3] = $values['trip']['stops'][2];
        $values['trip']['stops'][2] = ['city' => (string) CityFactory::find(['name' => 'Safi'])->getId(), 'at' => '2026-12-02T11:00', 'priceCents' => '50'];
        $this->client->request('POST', $this->editUrl(), $values);

        self::assertResponseRedirects($this->showUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Trajet modifié.');
        self::assertSelectorTextContains('h1', 'Agadir → Essaouira → Safi → Casablanca');
    }

    public function testUnTrajetReserveNeLaisseModifierQueLesHoraires(): void
    {
        $this->book();

        $crawler = $this->client->request('GET', $this->editUrl());

        self::assertSelectorTextContains('.trip-locked', 'seuls les horaires peuvent être décalés, de 30 minutes au plus');
        self::assertSelectorTextContains('.planned-at', 'Horaire annoncé : 02/12/2026 08:00');
        self::assertCount(0, $crawler->filter('button[data-action="trip-stops#remove"], button[data-action="trip-stops#add"]'));
        foreach (['trip[vehicle]', 'trip[seats]', 'trip[stops][1][city]', 'trip[stops][1][priceCents]'] as $name) {
            self::assertSame('disabled', $crawler->filter(\sprintf('[name="%s"]', $name))->attr('disabled'), $name);
        }
        self::assertNull($crawler->filter('[name="trip[stops][1][at]"]')->attr('disabled'));
    }

    public function testUnDecalageDe20MinutesEstEnregistreEtAnnonceLeMessageAuxPassagers(): void
    {
        $this->book();
        $crawler = $this->client->request('GET', $this->editUrl());

        $this->client->submit($crawler->selectButton('Enregistrer les modifications')->form([
            'trip[stops][0][at]' => '2026-12-02T08:20',
            'trip[stops][1][at]' => '2026-12-02T10:20',
            'trip[stops][2][at]' => '2026-12-02T12:20',
        ]));

        self::assertResponseRedirects($this->showUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Horaires décalés : les passagers seront prévenus par email.');
        self::assertSelectorTextContains('tr[data-segment="0"]', '08:20 → 10:20');
    }

    public function testUnDecalageDe45MinutesEstRefuseAvecUnMessageClair(): void
    {
        $this->book();
        $crawler = $this->client->request('GET', $this->editUrl());

        $this->client->submit($crawler->selectButton('Enregistrer les modifications')->form([
            'trip[stops][2][at]' => '2026-12-02T12:45',
        ]));

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('form[name=trip]', 'Casablanca : on ne peut décaler l\'horaire que de 30 minutes au plus par rapport à l\'horaire annoncé (12:00). Pour un changement plus important, annulez le trajet.');
    }

    public function testOnNeModifiePasLeTrajetDUnAutre(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $this->editUrl());

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnTrajetPartiNeSeModifiePlus(): void
    {
        static::mockTime('2026-12-02 09:00:00+00:00');

        $this->client->request('GET', $this->showUrl());
        self::assertSelectorNotExists(\sprintf('a[href="%s"]', $this->editUrl()));

        $this->client->request('GET', $this->editUrl());
        self::assertResponseStatusCodeSame(403);
    }

    /** En attendant les réservations (US-15) : une place vendue sur le premier tronçon. */
    private function book(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE App\Entity\TripSegment s SET s.seatsBooked = 1 WHERE s.trip = :trip AND s.position = 0')
            ->setParameter('trip', $this->trip->getId())
            ->execute();
        // La première requête du client partage cet EntityManager : il ne doit pas garder les tronçons d'avant.
        $em->clear();
    }

    private function showUrl(): string
    {
        return '/mes-trajets/'.$this->trip->getId();
    }

    private function editUrl(): string
    {
        return $this->showUrl().'/modifier';
    }
}
