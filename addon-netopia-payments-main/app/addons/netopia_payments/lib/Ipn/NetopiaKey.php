<?php

declare(strict_types=1);

namespace Netopia\CsCart\Ipn;

/**
 * The RSA public key NETOPIA signs its payment notifications (IPN, API v2)
 * with: the JWT in each notification is RS512-signed with its private half.
 *
 * Published in NETOPIA's integration guide, section 3.4 "Securitatea IPN:
 * Verificarea JWT" (https://doc.netopia-payments.com/): "Cheia publică RSA
 * pentru validarea semnăturii RS512 a token-ului JWT este aceeași atât în
 * mediul Live/Producție, cât și în Sandbox" — one key, the same for live
 * and sandbox.
 *
 * It is NOT the certificate a NETOPIA account offers per point of sale
 * (sandbox.<POS>.public.cer, a 1024-bit mobilPay certificate): that one
 * never verifies an API v2 notification. A key pasted or uploaded in the
 * payment method is still tried as well, should NETOPIA ever hand a
 * merchant another one (IpnHandler).
 */
final class NetopiaKey
{
    public const string PUBLIC_KEY = <<<'PEM'
        -----BEGIN PUBLIC KEY-----
        MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAy6pUDAFLVul4y499gz1P
        gGSvTSc82U3/ih3e5FDUs/F0Jvfzc4cew8TrBDrw7Y+AYZS37D2i+Xi5nYpzQpu7
        ryS4W+qvgAA1SEjiU1Sk2a4+A1HeH+vfZo0gDrIYTh2NSAQnDSDxk5T475ukSSwX
        L9tYwO6CpdAv3BtpMT5YhyS3ipgPEnGIQKXjh8GMgLSmRFbgoCTRWlCvu7XOg94N
        fS8l4it2qrEldU8VEdfPDfFLlxl3lUoLEmCncCjmF1wRVtk4cNu+WtWQ4mBgxpt0
        tX2aJkqp4PV3o5kI4bqHq/MS7HVJ7yxtj/p8kawlVYipGsQj3ypgltQ3bnYV/LRq
        8QIDAQAB
        -----END PUBLIC KEY-----
        PEM;
}
