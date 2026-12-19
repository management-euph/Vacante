<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Controller;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * fn_netopia_extract_verification_token(): the IPN's JWT comes in the
 * Verification-Token header or, as NETOPIA's integration guide (section
 * 3.4) says, in the Authorization header.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class IpnTokenHeaderTest extends TestCase
{
    private const string JWT = 'aaa.bbb.ccc';

    protected function setUp(): void
    {
        require_once __DIR__ . '/payment_save_stubs.php';
        unset($_SERVER['HTTP_VERIFICATION_TOKEN'], $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    }

    public function testTheVerificationTokenHeader(): void
    {
        $_SERVER['HTTP_VERIFICATION_TOKEN'] = ' ' . self::JWT . ' ';

        self::assertSame(self::JWT, fn_netopia_extract_verification_token());
    }

    public function testTheAuthorizationHeaderWithOrWithoutAWordBeforeTheToken(): void
    {
        foreach ([self::JWT, 'Bearer ' . self::JWT, 'Token ' . self::JWT, 'token  ' . self::JWT] as $value) {
            $_SERVER['HTTP_AUTHORIZATION'] = $value;
            self::assertSame(self::JWT, fn_netopia_extract_verification_token(), $value);
        }
    }

    public function testTheAuthorizationHeaderApacheMovedAfterARewrite(): void
    {
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = self::JWT;

        self::assertSame(self::JWT, fn_netopia_extract_verification_token());
    }

    public function testVerificationTokenComesFirst(): void
    {
        $_SERVER['HTTP_VERIFICATION_TOKEN'] = self::JWT;
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer other.token.here';

        self::assertSame(self::JWT, fn_netopia_extract_verification_token());
    }

    public function testNoHeaderIsNull(): void
    {
        self::assertNull(fn_netopia_extract_verification_token());
    }
}
