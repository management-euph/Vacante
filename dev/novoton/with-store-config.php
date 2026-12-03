<?php

declare(strict_types=1);

/**
 * with-store-config.php — run any dev/novoton probe with THIS STORE's Novoton
 * settings (API URL, key, id, user and password from the add-on's settings),
 * so no credential has to be typed or committed. They are passed in the
 * environment and never printed: only whether each one is set.
 *
 * USE (fullstore sandbox, CLI only):
 *   docker compose exec app php /var/www/html/dev/novoton/with-store-config.php check
 *   docker compose exec app php /var/www/html/dev/novoton/with-store-config.php check --resort=ALBENA --check_in=2027-06-20
 *   docker compose exec app php /var/www/html/dev/novoton/with-store-config.php room_price.php --hotel_id=476 --room_id="DBL 2+1" --check_in=2027-06-07 --check_out=2027-06-14
 *
 * "check" answers "can this store get prices from Novoton?":
 *   1. priceinfo for one hotel: Novoton checks the login there and says
 *      "Invalid username or password!" when it is wrong. (hotel_list and
 *      hotelinfo answer without a valid login, so a working hotel sync does
 *      not prove the login.)
 *   2. room_price for one resort and week, the request the weekly
 *      availability check (cron mode room_price) sends: how many bytes came
 *      back and how many hotels have a price. Novoton answers a price
 *      request it will not serve with an empty body (HTTP 200, 0 bytes).
 *   Options: --hotel_id=476  --resort="SUNNY BEACH"  --check_in=YYYY-MM-DD
 *            --nights=7  --adults=2
 *
 * Any other first argument is a probe file in this folder; the rest are its
 * own arguments.
 */

use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("with-store-config is CLI only\n");
}

$probe = basename((string) ($argv[1] ?? ''));
$isCheck = $probe === 'check';
if (!$isCheck && ($probe === '' || $probe[0] === '_' || !is_file(__DIR__ . '/' . $probe) || $probe === basename(__FILE__))) {
    exit("Usage: php with-store-config.php check [--resort=… --hotel_id=… --check_in=YYYY-MM-DD]\n"
        . "       php with-store-config.php <probe.php> [probe args]  (e.g. hotel_info.php 476)\n");
}

$docroot = dirname(__DIR__, 2);
if (!is_file($docroot . '/init.php') && is_file('/var/www/html/init.php')) {
    $docroot = '/var/www/html';
}
if (!is_file($docroot . '/init.php')) {
    exit("No CS-Cart init.php at {$docroot} — run this from the fullstore container.\n");
}

const AREA = 'A';
const ACCOUNT_TYPE = 'admin';
$_SERVER['HTTP_HOST'] ??= 'localhost';
$_SERVER['REQUEST_URI'] ??= '/';
$_SERVER['REQUEST_METHOD'] ??= 'GET';
chdir($docroot);
require $docroot . '/init.php';

if (!class_exists(ConfigProvider::class)) {
    exit("The novoton_holidays add-on is not installed/active in this store.\n");
}

$settings = ConfigProvider::settings();
$store = [];
foreach (['api_url', 'api_key', 'api_id', 'api_user', 'api_password'] as $name) {
    $value = $settings[$name] ?? '';
    $store[$name] = is_scalar($value) ? trim((string) $value) : '';
}

echo "Store's Novoton settings (Add-ons → Novoton Holidays → Settings), values hidden:\n";
printf("  API URL      : %s\n", $store['api_url'] !== '' ? (string) parse_url((str_contains($store['api_url'], '://') ? '' : 'http://') . $store['api_url'], PHP_URL_HOST) : 'NOT SET');
printf("  API key      : %s\n", $store['api_key'] === '' ? 'NOT SET' : (str_starts_with(strtoupper($store['api_key']), 'TEST') ? 'set, but it is the TEST key the add-on ships with' : 'set'));
printf("  API ID       : %s\n", $store['api_id'] === '' ? 'NOT SET' : 'set');
printf("  API user     : %s\n", $store['api_user'] === '' ? 'NOT SET' : 'set');
printf("  API password : %s\n", $store['api_password'] === '' ? 'NOT SET' : 'set');

if ($store['api_url'] === '') {
    exit("\nThe store has no Novoton API URL: it cannot call Novoton at all. Set it in the add-on's settings.\n");
}

$envNames = [
    'api_url' => 'NOVOTON_API_URL',
    'api_key' => 'NOVOTON_API_KEY',
    'api_id' => 'NOVOTON_API_ID',
    'api_user' => 'NOVOTON_API_USER',
    'api_password' => 'NOVOTON_API_PASSWORD',
];
foreach ($envNames as $name => $env) {
    // Unset ones stay unset: the probe client would otherwise fall back to
    // its own defaults, and the test would not be the store's.
    putenv($env . '=' . ($store[$name] !== '' ? $store[$name] : ' '));
}

// The probe sees its own arguments only.
$argv = array_merge([$probe], array_slice($argv, 2));
$_SERVER['argv'] = $argv;
$argc = count($argv);

if (!$isCheck) {
    require __DIR__ . '/' . $probe;
    exit;
}

require __DIR__ . '/_novoton_client.php';

$cfg = nvt_config();
foreach (['user', 'password', 'key', 'id'] as $field) {
    $cfg[$field] = trim($cfg[$field]);
}

$hotelId = (string) (nvt_param('hotel_id', '476') ?? '476');
$resort = strtoupper((string) (nvt_param('resort', 'SUNNY BEACH') ?? 'SUNNY BEACH'));
$nights = max(1, (int) (nvt_param('nights', '7') ?? '7'));
$adults = max(1, (int) (nvt_param('adults', '2') ?? '2'));
$checkIn = (string) (nvt_param('check_in', '') ?? '');
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkIn) !== 1) {
    // The next 7 June at least two weeks away: mid-season, offers are likely.
    $year = (int) date('Y');
    $checkIn = sprintf('%d-06-07', strtotime(sprintf('%d-06-07', $year)) > strtotime('+14 days') ? $year : $year + 1);
}
$checkOut = date('Y-m-d', (int) strtotime($checkIn . ' +' . $nights . ' days'));

$verdicts = [];

nvt_section("1. Login: priceinfo for hotel {$hotelId}");
$res = nvt_call($cfg, 'priceinfo', nvt_xml_header() . '
<priceinfo>
    ' . nvt_credentials($cfg) . '
    <IdHotel>' . htmlspecialchars($hotelId) . '</IdHotel>
    <PackageName></PackageName>
</priceinfo>');
$body = nvt_decode_body($res['body']);
printf("HTTP %d, %d bytes, %.0f ms%s\n", $res['code'], strlen($res['body']), $res['ms'], $res['error'] !== '' ? ', cURL error: ' . $res['error'] : '');
if ($res['error'] !== '' || $res['code'] !== 200) {
    echo "→ Novoton could not be reached: nothing below says anything about the login.\n";
    $verdicts[] = 'Novoton could not be reached from this container.';
} elseif (stripos($body, 'Invalid username or password') !== false) {
    echo "→ Novoton REJECTED the login (\"Invalid username or password!\").\n";
    $verdicts[] = 'The store\'s Novoton login is wrong or missing: enter the API key, ID, user and password from your live store.';
} else {
    echo "→ Novoton accepted the login. Start of the answer:\n";
    echo '  ' . substr((string) preg_replace('/\s+/', ' ', $body), 0, 240) . "\n";
}

nvt_section("2. Prices: room_price for {$resort}, {$checkIn} → {$checkOut}, {$adults} adults");
$res = nvt_call($cfg, 'room_price', nvt_xml_header() . '
<room_price>
    ' . nvt_credentials($cfg) . '
    <IdHotel></IdHotel>
    <Resort>' . $resort . '</Resort>
    <IdBoard></IdBoard>
    <IdExtBoard></IdExtBoard>
    <IdStar></IdStar>
    <CheckIn>' . $checkIn . '</CheckIn>
    <CheckOut>' . $checkOut . '</CheckOut>
    <Currency>EUR</Currency>
    <Adt>' . $adults . '</Adt>
    <Chd></Chd>
    <Remark>Yes</Remark>
    <Important>Yes</Important>
</room_price>');
printf("HTTP %d, %d bytes, %.0f ms%s\n", $res['code'], strlen($res['body']), $res['ms'], $res['error'] !== '' ? ', cURL error: ' . $res['error'] : '');
if ($res['error'] !== '' || $res['code'] !== 200) {
    echo "→ Novoton could not be reached.\n";
} elseif ($res['body'] === '') {
    echo "→ EMPTY body: Novoton did not serve the price request. This is the \"empty reply\" of the cron log.\n";
    $verdicts[] = 'Novoton answers price requests from this store with an empty body.';
} else {
    $xml = @simplexml_load_string(nvt_escape_amp(nvt_decode_body($res['body'])));
    if ($xml === false) {
        echo "→ An answer that is not XML. Start of it:\n  " . substr((string) preg_replace('/\s+/', ' ', nvt_decode_body($res['body'])), 0, 240) . "\n";
    } else {
        $priced = [];
        foreach ($xml->xpath('//*[IdHotel]') ?: [] as $row) {
            foreach ($row->xpath('.//Price') ?: [] as $price) {
                if ((float) trim((string) $price) > 0) {
                    $name = '';
                    foreach (['HotelName', 'Hotel', 'Name'] as $field) {
                        $name = $name !== '' ? $name : trim((string) $row->{$field});
                    }
                    $priced[trim((string) $row->IdHotel)] = $name;
                    break;
                }
            }
        }
        $error = trim((string) ($xml->xpath('//err | //Error | //error')[0] ?? ''));
        if ($priced !== []) {
            printf("→ Prices for %d hotels, e.g. %s\n", count($priced), implode(', ', array_slice(array_map(
                static fn (string $id, string $name): string => $name !== '' ? "{$name} ({$id})" : $id,
                array_keys($priced),
                array_values($priced),
            ), 0, 5)));
            $verdicts[] = "Novoton serves prices to this store ({$resort}: " . count($priced) . ' hotels priced).';
        } elseif ($error !== '') {
            echo "→ Novoton refused: {$error}\n";
            $verdicts[] = "Novoton refused the price request: {$error}";
        } else {
            echo "→ A valid answer with no prices: no offer for these dates (try --check_in / --resort).\n";
            $verdicts[] = 'Novoton answers price requests, but had no offer for this resort and week.';
        }
    }
}

nvt_section('Verdict');
foreach ($verdicts as $line) {
    echo "- {$line}\n";
}
if ($verdicts === []) {
    echo "- No conclusion: see the two answers above.\n";
}
