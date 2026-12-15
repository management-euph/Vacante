<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\ViewModels\CodeLines;

/**
 * The technical details' code viewer: a booking's data, request and answer
 * as numbered lines of coloured pieces.
 */
#[CoversClass(CodeLines::class)]
final class CodeLinesTest extends TestCase
{
    public function testJsonKeysStringsNumbersAndPunctuationReadApart(): void
    {
        $lines = CodeLines::of("{\n    \"hotel_id\": \"1992\",\n    \"adults\": 2,\n    \"ok\": true\n}", CodeLines::JSON);

        self::assertCount(5, $lines);
        self::assertSame([['t' => '{', 'c' => 'punct']], $lines[0]);
        self::assertSame(
            [['t' => '    ', 'c' => ''], ['t' => '"hotel_id"', 'c' => 'key'], ['t' => ':', 'c' => 'punct'], ['t' => ' ', 'c' => ''], ['t' => '"1992"', 'c' => 'str'], ['t' => ',', 'c' => 'punct']],
            $lines[1],
        );
        self::assertSame('num', $lines[2][4]['c']);
        self::assertSame('num', $lines[3][4]['c'], 'true, false and null read as values');
    }

    public function testANumberInsideAStringStaysPartOfTheString(): void
    {
        $line = CodeLines::of('"room": "STUDIO 2+1 (STUDIO)"', CodeLines::JSON)[0];

        self::assertSame(['t' => '"STUDIO 2+1 (STUDIO)"', 'c' => 'str'], $line[3]);
    }

    public function testXmlIsLaidOutOneElementPerLineIndentedByDepth(): void
    {
        $xml = '<?xml version="1.0" encoding="windows-1251"?>'
            . "\n        <hotel_res_RQ>\n            <usr>*****</usr>\n    <hotel_acc>\n        <IdRoom>DBL</IdRoom><Empty/>\n    </hotel_acc>\n</hotel_res_RQ>";

        self::assertSame(
            [
                '<?xml version="1.0" encoding="windows-1251"?>',
                '<hotel_res_RQ>',
                '  <usr>*****</usr>',
                '  <hotel_acc>',
                '    <IdRoom>DBL</IdRoom><Empty/>',
                '  </hotel_acc>',
                '</hotel_res_RQ>',
            ],
            CodeLines::lines($xml, CodeLines::XML),
        );
    }

    public function testXmlTagsValuesAndTheMaskedLoginReadApart(): void
    {
        $lines = CodeLines::of("<?xml version=\"1.0\"?>\n<a>\n<usr>*****</usr>\n<IdHotel>1992</IdHotel>\n</a>", CodeLines::XML);

        self::assertSame([['t' => '<?xml version="1.0"?>', 'c' => 'muted']], $lines[0]);
        self::assertSame([['t' => '  ', 'c' => ''], ['t' => '<usr>', 'c' => 'tag'], ['t' => '*****', 'c' => 'mask'], ['t' => '</usr>', 'c' => 'tag']], $lines[2]);
        self::assertSame(['t' => '1992', 'c' => 'str'], $lines[3][2]);
    }

    public function testPlainTextIsOnePiecePerLineAndAnEmptyTextHasNoLines(): void
    {
        self::assertSame(
            [[['t' => 'The request could not be built', 'c' => '']], [], [['t' => '<usr>*****</usr>', 'c' => 'mask']]],
            CodeLines::of("The request could not be built\n\n<usr>*****</usr>\n", CodeLines::TEXT),
        );
        self::assertSame([], CodeLines::of("  \n ", CodeLines::JSON));
        self::assertSame(['a', '', 'b'], CodeLines::lines("a\r\n\r\nb\n", CodeLines::TEXT), 'blank lines keep their number');
    }
}
