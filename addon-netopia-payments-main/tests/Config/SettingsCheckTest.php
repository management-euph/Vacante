<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Config;

use Netopia\CsCart\Config\SettingsCheck;
use Netopia\CsCart\Tests\Support\RsaTestFixtures;
use Netopia\Payment2\Enum\PaymentMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SettingsCheck::class)]
final class SettingsCheckTest extends TestCase
{
    public function testCompleteSettingsAreReady(): void
    {
        [$public] = RsaTestFixtures::generateKeyPair();

        $result = SettingsCheck::run('ApiKey_live', 'ApiKey_sandbox', 'AB12-CD34-EF56-GH78-IJ90', PaymentMode::Live, $public, time());

        self::assertTrue($result['ready']);
        self::assertSame(['ok', 'ok', 'ok'], array_column($result['checks'], 'state'));
        // Filled in, not "accepted": NETOPIA is not asked.
        self::assertSame('netopia_test_api_key_set', $result['checks'][0]['lang_key']);
        self::assertSame(['[mode]' => 'live'], $result['checks'][0]['params']);
    }

    public function testAnOldDatedCertificateChangesNothing(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $csr = openssl_csr_new(['commonName' => 'netopia-sandbox'], $key);
        self::assertNotFalse($csr);
        $x509 = openssl_csr_sign($csr, null, $key, 30);
        self::assertNotFalse($x509);
        openssl_x509_export($x509, $cert);

        // Seen a year after its dates ended, like NETOPIA's 2021-2022 sandbox certificate today.
        $result = SettingsCheck::run('ApiKey_sb', 'ApiKey_live', 'AB12-CD34-EF56-GH78-IJ90', PaymentMode::Sandbox, $cert, time() + 400 * 86400);

        // NETOPIA's published key is what verifies notifications.
        self::assertTrue($result['ready']);
        self::assertSame('ok', $result['checks'][2]['state']);
        self::assertSame('netopia_test_public_key_builtin', $result['checks'][2]['lang_key']);
    }

    public function testTheSameKeyInBothModesIsFlagged(): void
    {
        [$public] = RsaTestFixtures::generateKeyPair();

        $result = SettingsCheck::run('ApiKey_1', 'ApiKey_1', 'AB12-CD34-EF56-GH78-IJ90', PaymentMode::Live, $public, time());

        self::assertSame('warn', $result['checks'][0]['state']);
        self::assertSame('netopia_test_api_key_same_as_other', $result['checks'][0]['lang_key']);
        self::assertTrue($result['ready'], 'a warning does not block');
    }

    public function testMissingValuesBlock(): void
    {
        $result = SettingsCheck::run('', '', '', PaymentMode::Sandbox, '', time());

        self::assertFalse($result['ready']);
        self::assertSame(
            ['netopia_test_api_key_missing', 'netopia_test_pos_missing', 'netopia_test_public_key_builtin'],
            array_column($result['checks'], 'lang_key'),
        );
        self::assertSame(['bad', 'bad', 'ok'], array_column($result['checks'], 'state'), 'no public key is needed');
    }

    public function testNoPublicKeyIsNeeded(): void
    {
        $result = SettingsCheck::run('ApiKey_sb', 'ApiKey_live', 'AB12-CD34-EF56-GH78-IJ90', PaymentMode::Sandbox, '', time());

        self::assertTrue($result['ready']);
        self::assertSame(['ok', 'ok', 'ok'], array_column($result['checks'], 'state'));
    }

    public function testPosSignatureFormatIsAWarning(): void
    {
        [$public] = RsaTestFixtures::generateKeyPair();

        $result = SettingsCheck::run('k', '', 'not-a-signature', PaymentMode::Sandbox, $public, time());

        self::assertSame('warn', $result['checks'][1]['state']);
        self::assertSame('netopia_test_pos_format', $result['checks'][1]['lang_key']);
    }

    public function testAnUnreadableExtraKeyIsAWarning(): void
    {
        $result = SettingsCheck::run('k', '', 'AB12-CD34-EF56-GH78-IJ90', PaymentMode::Sandbox, 'garbage', time());

        self::assertTrue($result['ready'], 'it is ignored: the built-in key is used');
        self::assertSame('warn', $result['checks'][2]['state']);
        self::assertSame('netopia_test_public_key_invalid_ignored', $result['checks'][2]['lang_key']);
    }
}
