<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * US-32 : dernier numéro attribué, par série (FA, AV) et par année. Verrouillée (PESSIMISTIC_WRITE) le temps
 * d'attribuer un numéro : la numérotation est continue et sans trou.
 */
#[ORM\Entity]
class InvoiceSequence
{
    #[ORM\Id]
    #[ORM\Column(length: 2)]
    private string $series;

    #[ORM\Id]
    #[ORM\Column]
    private int $year;

    #[ORM\Column]
    private int $lastNumber = 0;

    public function __construct(string $series, int $year)
    {
        $this->series = $series;
        $this->year = $year;
    }

    public function next(): int
    {
        return ++$this->lastNumber;
    }

    public function getSeries(): string
    {
        return $this->series;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getLastNumber(): int
    {
        return $this->lastNumber;
    }
}
