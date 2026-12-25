<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\PlaceNames;
use Tygh\Addons\TravelCore\Services\PlaceTexts;

final class PlaceTextsTest extends TestCase
{
    public function testThePlacesReadInThePagesLanguage(): void
    {
        // As Sphinx sends them: a departure city, towns, a country, cities abroad, a region
        $names = ['Bucuresti', 'Ramnicu Valcea', 'Tunisia', 'Rome', 'Nuernberg', 'Lazio'];

        self::assertSame(['București', 'Râmnicu Vâlcea', 'Tunisia', 'Roma', 'Nürnberg', 'Lazio'], PlaceTexts::inLanguage($names, 'ro'));
        self::assertSame(['Bucharest', 'Râmnicu Vâlcea', 'Tunisia', 'Rome', 'Nuremberg', 'Lazio'], PlaceTexts::inLanguage($names, 'en'));
        self::assertSame(['Maroc'], PlaceTexts::inLanguage(['Morocco', 'Maroc'], 'ro'), 'two names of one place read once');
        self::assertSame(['Grecia'], PlaceTexts::inLanguage(['Greece', ' ', ''], 'ro'), 'an empty name is no place');
    }

    public function testACodeAndAnUnknownPlaceStay(): void
    {
        self::assertSame('SBZ', PlaceTexts::one('SBZ', 'ro'), 'an airport sent without a name');
        self::assertSame('Creta - Heraklion', PlaceTexts::one('Creta - Heraklion', 'ro'));
        self::assertSame('', PlaceTexts::one('  ', 'ro'));
    }

    /** A hotel in Naples, Florida keeps its city: the names here are for text only. */
    public function testTheHotelsCityIsNotRenamed(): void
    {
        self::assertSame('Naples', PlaceNames::identify('Naples')['ro'] ?? '');
        self::assertSame('Napoli', PlaceTexts::one('Naples', 'ro'));
    }
}
