<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Helpers;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Helpers\NoteText;

final class NoteTextTest extends TestCase
{
    private const string EB = 'Changes of names and period are not accepted. This is valid only for reservations with EB';

    public function testAParagraphRepeatedOnTheNextLineIsShownOnce(): void
    {
        self::assertSame(self::EB, NoteText::withoutRepeats(self::EB . "\n" . self::EB));
        self::assertSame(self::EB, NoteText::withoutRepeats(self::EB . "\r\n\r\n" . self::EB));
    }

    public function testHtmlBreaksAsNovotonSendsThemCountAsLineBreaks(): void
    {
        self::assertSame(self::EB . '<br />', NoteText::withoutRepeats(self::EB . '<br />' . self::EB . '<br />'));
        self::assertSame('&lt;p&gt;' . self::EB . '&lt;/p&gt;', NoteText::withoutRepeats('&lt;p&gt;' . self::EB . '&lt;/p&gt;&lt;p&gt;' . self::EB . '&lt;/p&gt;'));
        self::assertSame('<p>' . self::EB . '</p>', NoteText::withoutRepeats('<p>' . self::EB . '</p><p>' . self::EB . '</p>'));
    }

    public function testCaseSpacesAndTagsDoNotMakeACopyNew(): void
    {
        self::assertSame(self::EB, NoteText::withoutRepeats(self::EB . "\n  " . strtoupper(self::EB) . '  '));
        self::assertSame(self::EB, NoteText::withoutRepeats(self::EB . "\n<b>" . str_replace(' ', '  ', self::EB) . '</b>'));
    }

    public function testTheSameSentenceTwiceOnOneLineKeepsOne(): void
    {
        self::assertSame(self::EB, NoteText::withoutRepeats(self::EB . ' ' . self::EB));
        self::assertSame('Note: ' . self::EB, NoteText::withoutRepeats('Note: ' . self::EB . "\nNote: " . self::EB));
    }

    public function testDifferentParagraphsStayInTheirOrder(): void
    {
        $note = "No pets.\n" . self::EB . "\nNo pets.\nCheck-in from 14:00";

        self::assertSame("No pets.\n" . self::EB . "\nCheck-in from 14:00", NoteText::withoutRepeats($note));
    }

    public function testANoteWithoutARepeatComesBackUnchanged(): void
    {
        foreach (['', "  \n ", self::EB, "A\n\nB\n", "Late check-out\nLate check-out on request", 'Yes Yes'] as $note) {
            self::assertSame($note, NoteText::withoutRepeats($note), var_export($note, true));
        }
    }
}
