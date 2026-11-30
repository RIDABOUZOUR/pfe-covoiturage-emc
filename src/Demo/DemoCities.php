<?php

namespace App\Demo;

use App\Domain\Geography\Region;

/**
 * Villes de démonstration : coordonnées approximatives du centre-ville (degrés décimaux).
 */
final class DemoCities
{
    /**
     * @return list<array{name: string, region: Region, latitude: string, longitude: string}>
     */
    public static function all(): array
    {
        return [
            ['name' => 'Agadir', 'region' => Region::SoussMassa, 'latitude' => '30.427800', 'longitude' => '-9.598100'],
            ['name' => 'Taroudant', 'region' => Region::SoussMassa, 'latitude' => '30.470300', 'longitude' => '-8.877000'],
            ['name' => 'Tiznit', 'region' => Region::SoussMassa, 'latitude' => '29.697400', 'longitude' => '-9.731600'],
            ['name' => 'Essaouira', 'region' => Region::MarrakechSafi, 'latitude' => '31.508500', 'longitude' => '-9.759500'],
            ['name' => 'Safi', 'region' => Region::MarrakechSafi, 'latitude' => '32.299400', 'longitude' => '-9.237200'],
            ['name' => 'Marrakech', 'region' => Region::MarrakechSafi, 'latitude' => '31.629500', 'longitude' => '-7.981100'],
            ['name' => 'El Jadida', 'region' => Region::CasablancaSettat, 'latitude' => '33.231600', 'longitude' => '-8.500700'],
            ['name' => 'Casablanca', 'region' => Region::CasablancaSettat, 'latitude' => '33.573100', 'longitude' => '-7.589800'],
            ['name' => 'Mohammedia', 'region' => Region::CasablancaSettat, 'latitude' => '33.686600', 'longitude' => '-7.383000'],
            ['name' => 'Rabat', 'region' => Region::RabatSaleKenitra, 'latitude' => '34.020900', 'longitude' => '-6.841600'],
            ['name' => 'Kénitra', 'region' => Region::RabatSaleKenitra, 'latitude' => '34.261000', 'longitude' => '-6.580200'],
            ['name' => 'Meknès', 'region' => Region::FesMeknes, 'latitude' => '33.893500', 'longitude' => '-5.547300'],
            ['name' => 'Fès', 'region' => Region::FesMeknes, 'latitude' => '34.018100', 'longitude' => '-5.007800'],
            ['name' => 'Tanger', 'region' => Region::TangerTetouanAlHoceima, 'latitude' => '35.759500', 'longitude' => '-5.834000'],
            ['name' => 'Tétouan', 'region' => Region::TangerTetouanAlHoceima, 'latitude' => '35.588900', 'longitude' => '-5.362600'],
            ['name' => 'Oujda', 'region' => Region::Oriental, 'latitude' => '34.681400', 'longitude' => '-1.908600'],
            ['name' => 'Béni Mellal', 'region' => Region::BeniMellalKhenifra, 'latitude' => '32.337300', 'longitude' => '-6.349800'],
            ['name' => 'Ouarzazate', 'region' => Region::DraaTafilalet, 'latitude' => '30.918900', 'longitude' => '-6.893400'],
        ];
    }
}
