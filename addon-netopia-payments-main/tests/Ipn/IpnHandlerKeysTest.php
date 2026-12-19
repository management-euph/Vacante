<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Ipn;

use Netopia\CsCart\Ipn\IpnHandler;
use Netopia\CsCart\Ipn\IpnVerifier;
use Netopia\CsCart\Key\KeyStorage;
use Netopia\CsCart\Status\StatusMapper;
use Netopia\CsCart\Status\StatusMessage;
use Netopia\CsCart\Tests\Log\SpyLogger;
use Netopia\CsCart\Tests\Support\RsaTestFixtures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which keys verify a notification: NETOPIA's published key (built in,
 * Ipn\NetopiaKey; injected here as $builtInKeys, since NETOPIA's private key
 * is not ours to sign with), then a key pasted or uploaded in the payment
 * method. No configured key is needed.
 */
#[CoversClass(IpnHandler::class)]
final class IpnHandlerKeysTest extends TestCase
{
    private const string POS_SIGNATURE = 'AB12-CD34-EF56-GH78-IJ90';

    /** @var list<array{type: int, code: int, message: string}> */
    private array $responses = [];

    /** @var list<array<string, mixed>> */
    private array $finalized = [];

    private SpyLogger $logger;

    public function testNetopiasKeyVerifiesWithNoKeyConfigured(): void
    {
        [$netopiaPublic, $netopiaPrivate] = RsaTestFixtures::generateKeyPair();

        $handler = $this->handler(builtIn: [$netopiaPublic], configured: '');
        [$body, $token] = $this->ipn($netopiaPrivate);
        $handler->handle($body, $token);

        self::assertSame(1, $this->responses[0]['type'] ?? null, 'acknowledged');
        self::assertSame('P', $this->finalized[0]['order_status'] ?? null);
    }

    public function testAConfiguredKeyStillWorksWhenNetopiasDoesNotVerify(): void
    {
        [$netopiaPublic] = RsaTestFixtures::generateKeyPair();
        [$otherPublic, $otherPrivate] = RsaTestFixtures::generateKeyPair();

        $handler = $this->handler(builtIn: [$netopiaPublic], configured: $otherPublic);
        [$body, $token] = $this->ipn($otherPrivate);
        $handler->handle($body, $token);

        self::assertSame('P', $this->finalized[0]['order_status'] ?? null);
    }

    public function testAWrongKeyIsRefusedAndTheReasonLogged(): void
    {
        // Your case: the per-POS mobilPay certificate is configured, and the
        // notification is signed with a key that is neither.
        [$netopiaPublic] = RsaTestFixtures::generateKeyPair();
        [$mobilpayCert] = RsaTestFixtures::generateKeyPair();
        [, $signer] = RsaTestFixtures::generateKeyPair();

        $handler = $this->handler(builtIn: [$netopiaPublic], configured: $mobilpayCert);
        [$body, $token] = $this->ipn($signer);
        $handler->handle($body, $token);

        self::assertSame([], $this->finalized);
        self::assertSame(2, $this->responses[0]['type'] ?? null);
        self::assertSame('IPN verification failed: JWT signature verification failed', $this->responses[0]['message'] ?? null);
        $warning = array_values(array_filter($this->logger->calls, static fn (array $c): bool => $c['level'] === 'warning'))[0] ?? [];
        self::assertSame('JWT signature verification failed', $warning['context']['error'] ?? null);
        self::assertSame(42, $warning['context']['order_id'] ?? null);
    }

    public function testNoConfiguredKeyIsNoLongerAnError(): void
    {
        [$netopiaPublic] = RsaTestFixtures::generateKeyPair();
        [, $signer] = RsaTestFixtures::generateKeyPair();

        $handler = $this->handler(builtIn: [$netopiaPublic], configured: '');
        [$body, $token] = $this->ipn($signer);
        $handler->handle($body, $token);

        // Refused for its signature, not for "Public key not configured".
        self::assertSame(6, $this->responses[0]['code'] ?? null);
        self::assertSame([], array_filter($this->logger->calls, static fn (array $c): bool => $c['level'] === 'error'));
    }

    /**
     * @param list<string> $builtIn
     */
    private function handler(array $builtIn, string $configured): IpnHandler
    {
        $this->responses = [];
        $this->finalized = [];
        $this->logger = new SpyLogger();
        $params = ['mode' => 'sandbox', 'pos_signature' => self::POS_SIGNATURE, 'sandbox_public_key' => $configured];

        return new IpnHandler(
            verifier:            new IpnVerifier(),
            keyStorage:          new KeyStorage(sys_get_temp_dir() . '/netopia_keys_' . bin2hex(random_bytes(6))),
            statusMapper:        new StatusMapper(),
            statusMessage:       new StatusMessage(translator: static fn (string $key): string => $key),
            orderLookup:         static fn (int $id): ?array => $id === 42 ? ['order_id' => 42, 'payment_id' => 7, 'status' => 'O', 'payment_info' => []] : null,
            processorDataLookup: static fn (int $id): ?array => $id === 7 ? ['processor_params' => $params] : null,
            paymentInfoUpdater:  static function (int $id, array $info): void {
            },
            paymentFinalizer:    function (int $id, array $response): void {
                $this->finalized[] = $response;
            },
            orderStatusChanger:  static function (int $id, string $status, string $reason, bool $notify): void {
            },
            responder:           function (int $type, int $code, string $message): void {
                $this->responses[] = ['type' => $type, 'code' => $code, 'message' => $message];
            },
            logger:              $this->logger,
            builtInKeys:         $builtIn,
        );
    }

    /**
     * A paid notification for order 42, signed RS512 with $privateKeyPem.
     *
     * @return array{string, string} body, token
     */
    private function ipn(string $privateKeyPem): array
    {
        $body = (string) json_encode([
            'order' => ['orderID' => '42-1797696507032977', 'currency' => 'RON'],
            'payment' => ['ntpID' => '3218500', 'status' => 3, 'amount' => 454.18, 'currency' => 'RON'],
        ]);
        $header = RsaTestFixtures::base64UrlEncode((string) json_encode(['alg' => 'RS512']));
        $payload = RsaTestFixtures::base64UrlEncode((string) json_encode([
            'iss' => 'NETOPIA Payments',
            'aud' => [self::POS_SIGNATURE],
            'sub' => base64_encode(hash('sha512', $body, true)),
        ]));
        $key = openssl_pkey_get_private($privateKeyPem);
        self::assertNotFalse($key);
        $signature = '';
        openssl_sign($header . '.' . $payload, $signature, $key, OPENSSL_ALGO_SHA512);

        return [$body, $header . '.' . $payload . '.' . RsaTestFixtures::base64UrlEncode($signature)];
    }
}
