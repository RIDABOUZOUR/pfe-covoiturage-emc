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
}
