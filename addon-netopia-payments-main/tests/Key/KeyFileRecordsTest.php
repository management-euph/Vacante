<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Key;

use Netopia\CsCart\Key\KeyFileRecords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The settings form posts each key's text but not its file's name, and
 * CS-Cart replaces processor_params with what was posted: carry() puts the
 * names back before the save, for the files that still hold the posted text.
 */
#[CoversClass(KeyFileRecords::class)]
final class KeyFileRecordsTest extends TestCase
{
    private const string PUB = "-----BEGIN CERTIFICATE-----\nSANDBOX-PUBLIC\n-----END CERTIFICATE-----";

    private const string PRIV = "-----BEGIN PRIVATE KEY-----\nSANDBOX-PRIVATE\n-----END PRIVATE KEY-----";

    private const array FILES = [
        'sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer' => self::PUB,
        'sandbox.AAAA-BBBB-CCCC-DDDD-EEEEprivate.key' => self::PRIV,
    ];

    private const array SAVED = [
        'sandbox_public_key' => self::PUB,
        'sandbox_public_key_file' => 'sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer',
        'sandbox_private_key' => self::PRIV,
        'sandbox_private_key_file' => 'sandbox.AAAA-BBBB-CCCC-DDDD-EEEEprivate.key',
    ];

    public function testASaveKeepsTheFileNamesTheFormDoesNotPost(): void
    {
        // What the form posts: the texts, no file names.
        $posted = ['mode' => 'sandbox', 'sandbox_public_key' => self::PUB . "\n", 'sandbox_private_key' => self::PRIV];

        $carried = KeyFileRecords::carry($posted, self::SAVED, self::FILES);

        self::assertSame('sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer', $carried['sandbox_public_key_file']);
        self::assertSame('sandbox.AAAA-BBBB-CCCC-DDDD-EEEEprivate.key', $carried['sandbox_private_key_file']);
        self::assertSame('', $carried['live_public_key_file']);
        self::assertSame('sandbox', $carried['mode'], 'other params are left alone');
    }

    public function testAFileWhoseNameAnEarlierSaveDroppedIsFoundByItsContent(): void
    {
        $posted = ['sandbox_public_key' => self::PUB, 'sandbox_private_key' => self::PRIV];

        $carried = KeyFileRecords::carry($posted, ['sandbox_public_key' => self::PUB], self::FILES);

        self::assertSame('sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer', $carried['sandbox_public_key_file']);
        self::assertSame('sandbox.AAAA-BBBB-CCCC-DDDD-EEEEprivate.key', $carried['sandbox_private_key_file']);
    }

    public function testAKeyReplacedInThePasteBoxIsNotOverruledByTheOldFile(): void
    {
        $posted = ['sandbox_public_key' => "-----BEGIN PUBLIC KEY-----\nNEW\n-----END PUBLIC KEY-----", 'sandbox_private_key' => self::PRIV];

        $carried = KeyFileRecords::carry($posted, self::SAVED, self::FILES);

        self::assertSame('', $carried['sandbox_public_key_file']);
        self::assertSame('sandbox.AAAA-BBBB-CCCC-DDDD-EEEEprivate.key', $carried['sandbox_private_key_file']);
    }

    public function testAClearedPasteBoxLetsTheFileGo(): void
    {
        $carried = KeyFileRecords::carry(['sandbox_public_key' => '  ', 'sandbox_private_key' => ''], self::SAVED, self::FILES);

        self::assertSame('', $carried['sandbox_public_key_file']);
        self::assertSame('', $carried['sandbox_private_key_file']);
    }

    public function testAFileThatIsGoneIsNotNamed(): void
    {
        $carried = KeyFileRecords::carry(['sandbox_public_key' => self::PUB], self::SAVED, []);

        self::assertSame('', $carried['sandbox_public_key_file']);
    }

    public function testAPostedNameIsReadAsABareFileName(): void
    {
        $posted = ['sandbox_public_key' => self::PUB, 'sandbox_public_key_file' => '../../sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer'];

        $carried = KeyFileRecords::carry($posted, [], self::FILES);

        self::assertSame('sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer', $carried['sandbox_public_key_file']);
    }

    public function testOneFileBelongsToOneSlotOnly(): void
    {
        // The same text pasted in both modes: the file goes to the first slot that holds it.
        $posted = ['sandbox_public_key' => self::PUB, 'live_public_key' => self::PUB];

        $carried = KeyFileRecords::carry($posted, [], self::FILES);

        self::assertSame('sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer', $carried['sandbox_public_key_file']);
        self::assertSame('', $carried['live_public_key_file']);
    }

    public function testOrphansAreTheFilesNoSlotUses(): void
    {
        $params = [
            'sandbox_public_key_file' => 'sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer',
            'public_key_file' => 'legacy.cer',
        ];
        $files = self::FILES + ['legacy.cer' => 'LEGACY', 'old.cer' => 'OLD'];

        self::assertSame(['sandbox.AAAA-BBBB-CCCC-DDDD-EEEEprivate.key', 'old.cer'], KeyFileRecords::orphans($params, $files));
        self::assertSame([], KeyFileRecords::orphans(self::SAVED, self::FILES));
    }

    public function testAFileHoldingAKeyStillInUseIsNeverAnOrphan(): void
    {
        // Its name was lost, but the slot still has its text: keep it.
        $params = ['sandbox_public_key' => self::PUB . "\n", 'sandbox_private_key' => ''];

        self::assertSame(['sandbox.AAAA-BBBB-CCCC-DDDD-EEEEprivate.key'], KeyFileRecords::orphans($params, self::FILES));
    }

    public function testABrowsersLineEndingsDoNotDropTheFile(): void
    {
        // A browser posts the paste box with Windows line endings; NETOPIA's
        // files have plain ones. Both are the same key.
        $posted = [
            'sandbox_public_key' => str_replace("\n", "\r\n", self::PUB),
            'sandbox_private_key' => str_replace("\n", "\r\n", self::PRIV),
        ];

        $carried = KeyFileRecords::carry($posted, self::SAVED, self::FILES);

        self::assertSame('sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer', $carried['sandbox_public_key_file']);
        self::assertSame('sandbox.AAAA-BBBB-CCCC-DDDD-EEEEprivate.key', $carried['sandbox_private_key_file']);
        self::assertSame([], KeyFileRecords::orphans($carried, self::FILES));
    }

    public function testAFileWhoseNameWasLostIsKeptWhateverItsLineEndings(): void
    {
        $params = ['sandbox_public_key' => str_replace("\n", "\r\n", self::PUB), 'sandbox_private_key' => self::PRIV];

        self::assertSame([], KeyFileRecords::orphans($params, self::FILES));
    }

    public function testTheSameKeyIsTheSameWhateverItsSpacing(): void
    {
        self::assertTrue(KeyFileRecords::sameKey(self::PUB, str_replace("\n", "\r\n", self::PUB) . "\r\n"));
        self::assertTrue(KeyFileRecords::sameKey(self::PUB, "  " . str_replace("\n", "\n\n", self::PUB)));
        self::assertFalse(KeyFileRecords::sameKey(self::PUB, self::PRIV));
        self::assertFalse(KeyFileRecords::sameKey('', ''), 'two empty texts are not a key');
        self::assertFalse(KeyFileRecords::sameKey(" \r\n", ''));
    }
}
