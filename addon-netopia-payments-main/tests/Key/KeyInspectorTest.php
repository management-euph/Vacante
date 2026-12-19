<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Key;

use Netopia\CsCart\Key\KeyInspector;
use Netopia\CsCart\Key\KeyStorage;
use Netopia\CsCart\Tests\Support\RsaTestFixtures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyInspector::class)]
final class KeyInspectorTest extends TestCase
{
    public function testMissingAndUnreadablePublicKeys(): void
    {
        self::assertSame(KeyInspector::MISSING, KeyInspector::inspectPublic('  ', time())['state']);
        self::assertSame(KeyInspector::INVALID, KeyInspector::inspectPublic("-----BEGIN PUBLIC KEY-----\nnope\n-----END PUBLIC KEY-----", time())['state']);
    }

    public function testBarePublicKeyIsOkWithoutAnExpiry(): void
    {
        [$public] = RsaTestFixtures::generateKeyPair();

        $result = KeyInspector::inspectPublic($public, time());

        self::assertSame(KeyInspector::OK, $result['state']);
        self::assertSame(0, $result['expires_at']);
        self::assertFalse($result['expires_soon']);
    }

    public function testCertificateExpiryIsReadAndFlagged(): void
    {
        $cert = self::certificate(365);
        $valid = KeyInspector::inspectPublic($cert, time());
        self::assertSame(KeyInspector::OK, $valid['state']);
        self::assertGreaterThan(time(), $valid['expires_at']);
        self::assertFalse($valid['expires_soon']);

        // Seen from 20 days before expiry: still OK, but flagged.
        $soon = KeyInspector::inspectPublic($cert, $valid['expires_at'] - 20 * 86400);
        self::assertSame(KeyInspector::OK, $soon['state']);
        self::assertTrue($soon['expires_soon']);

        $expired = KeyInspector::inspectPublic($cert, $valid['expires_at'] + 60);
        self::assertSame(KeyInspector::EXPIRED, $expired['state']);
    }

    public function testPrivateKeyStates(): void
    {
        [, $private] = RsaTestFixtures::generateKeyPair();

        self::assertSame(KeyInspector::OK, KeyInspector::inspectPrivate($private));
        self::assertSame(KeyInspector::MISSING, KeyInspector::inspectPrivate(''));
        self::assertSame(KeyInspector::INVALID, KeyInspector::inspectPrivate('garbage'));
    }

    public function testOverviewAndNoKeyBlocksAMode(): void
    {
        [$public] = RsaTestFixtures::generateKeyPair();
        $dir = sys_get_temp_dir() . '/netopia_inspect_' . bin2hex(random_bytes(6)) . '/';
        $inspector = new KeyInspector(new KeyStorage($dir));

        $overview = $inspector->overview(['sandbox_public_key' => $public], 5, time());

        self::assertSame('ok', $overview['sandbox']['public_key']['state']);
        self::assertSame('pasted', $overview['sandbox']['public_key']['source']);
        self::assertSame('missing', $overview['sandbox']['private_key']['state']);
        self::assertSame('missing', $overview['live']['public_key']['state']);

        // NETOPIA's notification key is built in (Ipn\NetopiaKey): no key here is required.
        self::assertFalse($overview['sandbox']['public_key']['required']);
        self::assertFalse($overview['live']['public_key']['required']);
        self::assertFalse(KeyInspector::modeBlocked($overview, 'sandbox'));
        self::assertFalse(KeyInspector::modeBlocked($overview, 'live'));
    }

    public function testACertificateWithOldDatesIsUsableAndDoesNotBlock(): void
    {
        // NETOPIA's sandbox certificate is dated 2021-2022. The IPN check
        // uses the key's signature, never the dates, so it still works.
        $cert = self::certificate(30);
        $dir = sys_get_temp_dir() . '/netopia_inspect_' . bin2hex(random_bytes(6)) . '/';
        $inspector = new KeyInspector(new KeyStorage($dir));

        $overview = $inspector->overview(['sandbox_public_key' => $cert], 5, time() + 400 * 86400);

        self::assertSame(KeyInspector::EXPIRED, $overview['sandbox']['public_key']['state']);
        self::assertTrue(KeyInspector::usable(KeyInspector::EXPIRED));
        self::assertFalse(KeyInspector::modeBlocked($overview, 'sandbox'));
        self::assertFalse(KeyInspector::usable(KeyInspector::MISSING));
        self::assertFalse(KeyInspector::usable(KeyInspector::INVALID));
    }

    public function testTheCardSaysWhenItsFileWasSaved(): void
    {
        [$public] = RsaTestFixtures::generateKeyPair();
        $root = sys_get_temp_dir() . '/netopia_inspect_' . bin2hex(random_bytes(6)) . '/';
        mkdir($root . '5', 0o750, true);
        $name = 'live.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer';
        file_put_contents($root . '5/' . $name, $public);
        touch($root . '5/' . $name, 1797714000);
        $inspector = new KeyInspector(new KeyStorage($root));

        $overview = $inspector->overview(['live_public_key' => $public, 'live_public_key_file' => $name, 'sandbox_public_key' => $public], 5, time());

        self::assertSame($name, $overview['live']['public_key']['file']);
        self::assertSame(1797714000, $overview['live']['public_key']['saved_at']);
        self::assertSame(0, $overview['sandbox']['public_key']['saved_at'], 'a pasted key has no file');
        self::assertSame(0, $overview['live']['private_key']['saved_at']);

        unlink($root . '5/' . $name);
        rmdir($root . '5');
        rmdir($root);
    }

    public function testSourcePrefersTheUploadedFile(): void
    {
        self::assertSame('file', KeyInspector::source(['live_public_key_file' => 'a.cer', 'live_public_key' => 'x'], 'live_public_key'));
        self::assertSame('pasted', KeyInspector::source(['live_public_key' => 'x'], 'live_public_key'));
        self::assertSame('', KeyInspector::source([], 'live_public_key'));
    }

    private static function certificate(int $days): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $csr = openssl_csr_new(['commonName' => 'netopia-test'], $key);
        self::assertNotFalse($csr);
        $x509 = openssl_csr_sign($csr, null, $key, $days);
        self::assertNotFalse($x509);
        openssl_x509_export($x509, $pem);

        return $pem;
    }
}
