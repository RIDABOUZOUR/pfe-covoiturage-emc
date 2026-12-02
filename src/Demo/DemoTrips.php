<?php

namespace App\Demo;

/**
 * Conducteurs, véhicules et trajets de démonstration (niveau 1).
 *
 * Adresses en example.test (domaine réservé, jamais distribué) et numéros fictifs : aucune donnée réelle.
 * Les trajets sont datés par rapport au jour du chargement : « day » = nombre de jours après aujourd'hui,
 * horaires à l'heure du Maroc, prix en centimes du tronçon qui mène à l'étape.
 */
final class DemoTrips
{
    /** Mot de passe commun des comptes de démonstration, à utiliser pour se connecter pendant la soutenance. */
    public const PASSWORD = 'demo-covoiturage';

    /** US-17 : carte de test acceptée par la banque simulée ; une carte se terminant par 0002 est refusée. */
    public const TEST_CARD = '4242 4242 4242 4242';

    /**
     * @return list<array{
     *     email: string, firstName: string, lastName: string, phone: string,
     *     vehicle: array{brand: string, model: string, color: string, plate: string, seats: int},
     *     trips: list<array{day: int, seats: int, stops: list<array{0: string, 1: string, 2?: int}>}>
     * }>
     */
    public static function drivers(): array
    {
        return [
            [
                'email' => 'youssef.alaoui@example.test',
                'firstName' => 'Youssef',
                'lastName' => 'Alaoui',
                'phone' => '+212600000001',
                'vehicle' => ['brand' => 'Dacia', 'model' => 'Logan', 'color' => 'Gris', 'plate' => '10001-A-1', 'seats' => 4],
                'trips' => [
                    // L'exemple du sujet (US-09) : Essaouira → Casablanca coûte 95 + 170 = 265 DH.
                    ['day' => 2, 'seats' => 3, 'stops' => [['Agadir', '07:00'], ['Essaouira', '09:45', 12_500], ['Safi', '11:45', 9_500], ['Casablanca', '14:30', 17_000]]],
                    ['day' => 4, 'seats' => 3, 'stops' => [['Casablanca', '15:00'], ['Marrakech', '17:45', 11_000], ['Agadir', '21:00', 15_000]]],
                ],
            ],
            [
                'email' => 'salma.bennani@example.test',
                'firstName' => 'Salma',
                'lastName' => 'Bennani',
                'phone' => '+212600000002',
                'vehicle' => ['brand' => 'Peugeot', 'model' => '308', 'color' => 'Blanc', 'plate' => '10002-B-6', 'seats' => 3],
                'trips' => [
                    ['day' => 1, 'seats' => 3, 'stops' => [['Marrakech', '08:00'], ['El Jadida', '10:45', 9_000], ['Casablanca', '11:45', 4_000]]],
                    ['day' => 3, 'seats' => 2, 'stops' => [['Rabat', '18:00'], ['Kénitra', '18:45', 3_000], ['Meknès', '20:15', 6_000], ['Fès', '21:15', 3_500]]],
                ],
            ],
            [
                'email' => 'karim.idrissi@example.test',
                'firstName' => 'Karim',
                'lastName' => 'Idrissi',
                'phone' => '+212700000003',
                'vehicle' => ['brand' => 'Renault', 'model' => 'Kangoo', 'color' => 'Bleu', 'plate' => '10003-D-8', 'seats' => 6],
                'trips' => [
                    ['day' => 1, 'seats' => 5, 'stops' => [['Tiznit', '06:30'], ['Agadir', '07:45', 3_500], ['Taroudant', '09:00', 3_000], ['Ouarzazate', '12:30', 9_000]]],
                    ['day' => 5, 'seats' => 6, 'stops' => [['Tanger', '09:00'], ['Rabat', '11:45', 12_000], ['Casablanca', '13:00', 4_500]]],
                ],
            ],
        ];
    }

    /**
     * Comptes de démonstration sans véhicule : passagers seulement (US-03), pour montrer qu'on n'est conducteur
     * qu'à partir de son premier véhicule.
     *
     * @return list<array{email: string, firstName: string, lastName: string, phone: string}>
     */
    public static function passengers(): array
    {
        return [
            ['email' => 'nadia.chraibi@example.test', 'firstName' => 'Nadia', 'lastName' => 'Chraibi', 'phone' => '+212600000004'],
        ];
    }

    /**
     * Réservations de démonstration (US-15). La clé d'idempotence est fixe : relancer la commande retrouve la
     * réservation au lieu d'en créer une autre. « trip » est le rang du trajet du conducteur, par date de départ.
     *
     * @return list<array{passenger: string, driver: string, trip: int, from: string, to: string, seats: int, key: string}>
     */
    public static function bookings(): array
    {
        return [
            ['passenger' => 'salma.bennani@example.test', 'driver' => 'youssef.alaoui@example.test', 'trip' => 0, 'from' => 'Agadir', 'to' => 'Essaouira', 'seats' => 1, 'key' => '6f0c1e52-6c1b-4c39-9a51-3c3f0f9b1a01'],
            ['passenger' => 'karim.idrissi@example.test', 'driver' => 'youssef.alaoui@example.test', 'trip' => 0, 'from' => 'Safi', 'to' => 'Casablanca', 'seats' => 2, 'key' => '6f0c1e52-6c1b-4c39-9a51-3c3f0f9b1a02'],
            ['passenger' => 'youssef.alaoui@example.test', 'driver' => 'salma.bennani@example.test', 'trip' => 0, 'from' => 'Marrakech', 'to' => 'Casablanca', 'seats' => 1, 'key' => '6f0c1e52-6c1b-4c39-9a51-3c3f0f9b1a03'],
            ['passenger' => 'nadia.chraibi@example.test', 'driver' => 'karim.idrissi@example.test', 'trip' => 0, 'from' => 'Tiznit', 'to' => 'Taroudant', 'seats' => 1, 'key' => '6f0c1e52-6c1b-4c39-9a51-3c3f0f9b1a04'],
            ['passenger' => 'nadia.chraibi@example.test', 'driver' => 'salma.bennani@example.test', 'trip' => 1, 'from' => 'Rabat', 'to' => 'Fès', 'seats' => 1, 'key' => '6f0c1e52-6c1b-4c39-9a51-3c3f0f9b1a05'],
        ];
    }
}
