<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Services\HotelName;

/**
 * Eurosite marks a hotel's channel manager entry with "CM" after its name.
 * The names are Eurosite's own, from its Romanian hotel list.
 */
#[CoversClass(HotelName::class)]
final class HotelNameTest extends TestCase
{
    #[DataProvider('marked')]
    public function testTheMarkIsFoundAndLeftOut(string $name, string $shown): void
    {
        self::assertTrue(HotelName::isChannelManager($name));
        self::assertSame($shown, HotelName::clean($name));
        self::assertFalse(HotelName::isChannelManager($shown), 'nothing of it left');
    }

    /** @return iterable<string, array{string, string}> */
    public static function marked(): iterable
    {
        yield 'after the name' => ['CONDOR CM', 'CONDOR'];
        yield 'in small letters' => ['Condor Cm', 'Condor'];
        yield 'before a remark' => ['Ammos CM (fostul Miorita)', 'Ammos (fostul Miorita)'];
        yield 'before the parts of a complex' => ['Safir Blue Resort CM (Cleopatra, Narcis)', 'Safir Blue Resort (Cleopatra, Narcis)'];
        yield 'before the stars' => ['Phoenicia Boutique CM 5*', 'Phoenicia Boutique 5*'];
        yield 'before a dash' => ['DELFINU CM - NU', 'DELFINU - NU'];
        yield 'after a long name' => ['SPLENDID HOTEL SPA - ADULTS ONLY CM', 'SPLENDID HOTEL SPA - ADULTS ONLY'];
        yield 'after another short word' => ['IMPACT G PENTRU TINERET CM', 'IMPACT G PENTRU TINERET'];
        yield 'spaces around it' => ['  Vila  Ana   CM  ', 'Vila Ana'];
        yield 'in brackets' => ['Condor (CM)', 'Condor'];
        yield 'in square brackets' => ['Condor [CM]', 'Condor'];
        yield 'after a dash' => ['Condor - CM', 'Condor'];
        yield 'after a long dash' => ['Condor – CM', 'Condor'];
        yield 'saved HTML-escaped' => ['EAGLE&#039;S NEST CM', "EAGLE'S NEST"];
        yield 'after a letter with a diacritic' => ['Casa Ó CM', 'Casa Ó'];
    }

    #[DataProvider('unmarked')]
    public function testANameWithoutTheMarkStaysAsItIs(string $name, string $shown): void
    {
        self::assertFalse(HotelName::isChannelManager($name));
        self::assertSame($shown, HotelName::clean($name));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unmarked(): iterable
    {
        yield 'a plain name' => ['CONDOR', 'CONDOR'];
        yield 'inside a word' => ['test CMSTART', 'test CMSTART'];
        yield 'at the end of a word' => ['ACM', 'ACM'];
        yield 'with a number' => ['Vila CM2', 'Vila CM2'];
        yield 'a hotel chain\'s own name' => ['CM Castell de Mar', 'CM Castell de Mar'];
        yield 'its own punctuation is not touched' => ['VENUS 3* (fost ORLANDO) -', 'VENUS 3* (fost ORLANDO) -'];
        yield 'saved HTML-escaped' => ['Vila &amp; Spa', 'Vila & Spa'];
        yield 'none' => ['', ''];
    }

    /** What is left of a name must be a name. */
    public function testANameOfNothingElseIsKept(): void
    {
        self::assertSame('(CM)', HotelName::clean('(CM)'));
    }

    #[DataProvider('sameHotel')]
    public function testTheTwoEntriesOfOneHotelHaveOneKey(string $entry, string $cmEntry): void
    {
        self::assertSame(HotelName::key($entry), HotelName::key($cmEntry));
    }

    /** @return iterable<string, array{string, string}> */
    public static function sameHotel(): iterable
    {
        yield 'the mark' => ['CONDOR', 'CONDOR CM'];
        yield 'capitals' => ['CONDOR', 'Condor Cm'];
        yield 'a former name' => ['VOILA (fost Caraiman)', 'VOILA CM'];
        yield 'on both, different' => ['SOL (fost Oxford)', 'Sol CM [renovat]'];
        yield 'punctuation' => ['SPLENDID HOTEL & SPA - ADULTS ONLY', 'Splendid Hotel Spa Adults Only CM'];
        yield 'diacritics' => ['Miorița', 'MIORITA CM'];
    }

    public function testTheKeyIsTheNameAlone(): void
    {
        self::assertSame('carmen international', HotelName::key('Carmen International CM (fost Dana)'));
        self::assertSame('phoenicia boutique 5', HotelName::key('Phoenicia Boutique CM 5*'));
        self::assertSame('anexa', HotelName::key('(Anexa) CM'), 'a name all in brackets is still a name');
        self::assertSame('', HotelName::key(' - '));
    }

    /** Alike is not the same: these are different hotels. */
    public function testDifferentHotelsHaveDifferentKeys(): void
    {
        self::assertNotSame(HotelName::key('PRESIDENT'), HotelName::key('PRESIDENT SPA CM'));
        self::assertNotSame(HotelName::key('ELEXUS'), HotelName::key('ELEXUS BOUTIQUE CM'));
        self::assertNotSame(HotelName::key('VENUS 3* (fost ORLANDO)'), HotelName::key('Complex VENUS CM'));
    }
}
