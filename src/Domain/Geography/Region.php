<?php

namespace App\Domain\Geography;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Les 12 régions administratives du Maroc (découpage de 2015), pour classer les villes desservies (US-05).
 *
 * TranslatableInterface : les formulaires et EasyAdmin affichent le libellé français, pas la valeur technique.
 */
enum Region: string implements TranslatableInterface
{
    case TangerTetouanAlHoceima = 'tanger-tetouan-al-hoceima';
    case Oriental = 'oriental';
    case FesMeknes = 'fes-meknes';
    case RabatSaleKenitra = 'rabat-sale-kenitra';
    case BeniMellalKhenifra = 'beni-mellal-khenifra';
    case CasablancaSettat = 'casablanca-settat';
    case MarrakechSafi = 'marrakech-safi';
    case DraaTafilalet = 'draa-tafilalet';
    case SoussMassa = 'souss-massa';
    case GuelmimOuedNoun = 'guelmim-oued-noun';
    case LaayouneSakiaElHamra = 'laayoune-sakia-el-hamra';
    case DakhlaOuedEdDahab = 'dakhla-oued-ed-dahab';

    public function label(): string
    {
        return match ($this) {
            self::TangerTetouanAlHoceima => 'Tanger-Tétouan-Al Hoceïma',
            self::Oriental => 'L\'Oriental',
            self::FesMeknes => 'Fès-Meknès',
            self::RabatSaleKenitra => 'Rabat-Salé-Kénitra',
            self::BeniMellalKhenifra => 'Béni Mellal-Khénifra',
            self::CasablancaSettat => 'Casablanca-Settat',
            self::MarrakechSafi => 'Marrakech-Safi',
            self::DraaTafilalet => 'Drâa-Tafilalet',
            self::SoussMassa => 'Souss-Massa',
            self::GuelmimOuedNoun => 'Guelmim-Oued Noun',
            self::LaayouneSakiaElHamra => 'Laâyoune-Sakia El Hamra',
            self::DakhlaOuedEdDahab => 'Dakhla-Oued Ed-Dahab',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
