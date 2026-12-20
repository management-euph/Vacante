<?php

declare(strict_types=1);

namespace Netopia\CsCart\Install;

use Closure;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Loads the addon's language variables (the `Languages::` entries of
 * var/langs/<lang>/addons/netopia_payments.po) into ?:language_values
 * when the .po files change.
 *
 * CS-Cart imports an addon's .po only at install, so texts added in a
 * `git pull` deploy show as raw `_netopia_*` keys until a reinstall. This
 * closes that gap: the files' fingerprint is compared with the one stored
 * at the last sync and, when it differs, every variable is written with
 * INSERT IGNORE: missing ones are added, and a text an admin edited under
 * Administration → Languages is never overwritten.
 *
 * A language the store has but the addon ships no .po for gets the English
 * texts, so it never shows raw keys either.
 *
 * A text whose shipped wording changed is listed in REPLACED with its old
 * wording: a store still holding exactly that old text gets the new one, and
 * one an admin edited keeps the admin's.
 */
final class LangPackSync
{
    public const string STAMP = 'netopia_payments_langs';

    public const string FALLBACK_LANG = 'en';

    /**
     * Earlier default texts, by variable and language. Each is replaced by
     * the .po's current text wherever the store still holds it unchanged.
     *
     * 2026-11: the customer emails name the order a booking ("rezervarea"),
     * like the storefront.
     *
     * @var array<string, array<string, string>>
     */
    public const array REPLACED = [
        'netopia_payment_retry_email_subject' => [
            'en' => 'Complete the payment for order #[order]',
            'ro' => 'Finalizați plata pentru comanda #[order]',
        ],
        'netopia_payment_retry_email_heading' => [
            'en' => 'Complete the payment for order #[order]',
            'ro' => 'Finalizați plata pentru comanda #[order]',
        ],
        'netopia_payment_retry_email_intro' => [
            'en' => 'The card payment for order #[order] did not go through. You can try again using the button below.',
            'ro' => 'Plata cu cardul pentru comanda #[order] nu a reușit. Puteți încerca din nou folosind butonul de mai jos.',
        ],
        'netopia_refund_email_subject' => [
            'en' => 'Refund for order #[order]',
            'ro' => 'Rambursare pentru comanda #[order]',
        ],
        'netopia_refund_email_heading' => [
            'en' => 'Refund for order #[order]',
            'ro' => 'Rambursare pentru comanda #[order]',
        ],
        'netopia_refund_email_intro_full' => [
            'en' => 'Hello [customer_name], we have fully refunded order #[order]: [amount].',
            'ro' => 'Bună ziua [customer_name], am rambursat integral comanda #[order]: [amount].',
        ],
        'netopia_refund_email_intro_partial' => [
            'en' => 'Hello [customer_name], we have refunded [amount] for order #[order].',
            'ro' => 'Bună ziua [customer_name], am rambursat [amount] pentru comanda #[order].',
        ],
        'netopia_email_order_id_label' => [
            'en' => 'Order',
            'ro' => 'Comanda',
        ],
        'netopia_email_order_total_label' => [
            'en' => 'Order total',
            'ro' => 'Total comandă',
        ],
        // 2026-12: the old-dates note on a key card, said in fewer words.
        // 2026-12: the refund form's whole-amount button says Total.
        'netopia_refund_all' => [
            'en' => 'All',
            'ro' => 'Tot',
        ],
        // 2026-12: the order page's Payment information, said in fewer words.
        'netopia_start_amount' => [
            'en' => 'Amount paid (sent to NETOPIA)',
            'ro' => 'Sumă plătită (trimisă la NETOPIA)',
        ],
        'netopia_amount' => [
            'en' => 'Amount charged by NETOPIA',
            'ro' => 'Sumă încasată de NETOPIA',
        ],
        // 2026-12: no key has to be downloaded: NETOPIA's notification key is built in.
        'netopia_keys_where' => [
            'en' => 'Download the keys from your NETOPIA account: Points of sale → Technical settings. Public key: .cer or .pem. Private key: .key.',
            'ro' => 'Descărcați cheile din contul NETOPIA: Puncte de vânzare → Setări tehnice. Cheia publică: .cer sau .pem. Cheia privată: .key.',
        ],
        'netopia_key_dates_passed' => [
            'en' => "Certificate dated until [date]. Only NETOPIA's signature is checked, not these dates, so the key works as long as it is the one in your NETOPIA account (NETOPIA's sandbox certificate carries old dates)",
            'ro' => 'Certificat datat până la [date]. Se verifică doar semnătura NETOPIA, nu aceste date, deci cheia funcționează cât timp este cea din contul tău NETOPIA (certificatul NETOPIA pentru sandbox are date vechi)',
        ],
    ];

    /**
     * @param Closure(string, mixed...): mixed $dbQuery
     * @param Closure(): list<string> $installedLanguages
     * @param Closure(string): string $readStamp
     * @param Closure(string, string): void $writeStamp
     */
    public function __construct(
        private readonly string $langsDir,
        private readonly Closure $dbQuery,
        private readonly Closure $installedLanguages,
        private readonly Closure $readStamp,
        private readonly Closure $writeStamp,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * The language variables of a .po file: name => text.
     *
     * @return array<string, string>
     */
    public static function parse(string $po): array
    {
        /** @var list<array{ctx: string, str: string}> $entries */
        $entries = [];
        $entry = ['ctx' => '', 'str' => ''];
        $field = '';

        foreach (preg_split('/\R/', $po) ?: [] as $line) {
            $line = trim($line);
            if (preg_match('/^(msgctxt|msgid|msgstr)\s+"(.*)"$/', $line, $m) === 1) {
                if ($m[1] === 'msgctxt') {
                    $entries[] = $entry;
                    $entry = ['ctx' => '', 'str' => ''];
                }
                $field = $m[1];
                $line = '"' . $m[2] . '"';
            }
            // The keyword's own string and any continuation lines after it.
            if ($field !== '' && preg_match('/^"(.*)"$/', $line, $m) === 1) {
                if ($field === 'msgctxt') {
                    $entry['ctx'] .= stripcslashes($m[1]);
                } elseif ($field === 'msgstr') {
                    $entry['str'] .= stripcslashes($m[1]);
                }
            }
        }
        $entries[] = $entry;

        $vars = [];
        foreach ($entries as $e) {
            if (str_starts_with($e['ctx'], 'Languages::') && strlen($e['ctx']) > strlen('Languages::')) {
                $vars[substr($e['ctx'], strlen('Languages::'))] = $e['str'];
            }
        }

        return $vars;
    }

    /**
     * Runs the sync when the .po files changed since the last one. Never
     * throws: a failed sync is logged and retried on the next request.
     */
    public function syncIfChanged(): bool
    {
        try {
            $files = $this->files();
            if ($files === []) {
                return false;
            }
            $fingerprint = $this->fingerprint($files);
            if (($this->readStamp)(self::STAMP) === $fingerprint) {
                return false;
            }

            $this->apply($files);
            ($this->writeStamp)(self::STAMP, $fingerprint);

            return true;
        } catch (Throwable $e) {
            $this->logger->warning('NETOPIA language sync skipped after error: ' . $e->getMessage(), [
                'exception_class' => $e::class,
            ]);

            return false;
        }
    }

    /**
     * @param array<string, string> $files lang_code => path
     */
    private function apply(array $files): void
    {
        $packs = [];
        foreach ($files as $lang => $path) {
            $content = file_get_contents($path);
            $packs[$lang] = is_string($content) ? self::parse($content) : [];
        }
        $fallback = $packs[self::FALLBACK_LANG] ?? [];

        foreach (($this->installedLanguages)() as $lang) {
            $source = isset($packs[$lang]) ? $lang : self::FALLBACK_LANG;
            $vars = $packs[$lang] ?? $fallback;
            if ($vars === []) {
                continue;
            }
            $rows = [];
            $params = [];
            foreach ($vars as $name => $value) {
                $rows[] = '(?s, ?s, ?s)';
                array_push($params, $lang, $name, $value);
            }
            ($this->dbQuery)(
                'INSERT IGNORE INTO ?:language_values (lang_code, name, value) VALUES ' . implode(', ', $rows),
                ...$params,
            );
            foreach (self::REPLACED as $name => $earlier) {
                $old = $earlier[$source] ?? null;
                $new = $vars[$name] ?? null;
                if ($old === null || $new === null || $old === $new) {
                    continue;
                }
                ($this->dbQuery)(
                    'UPDATE ?:language_values SET value = ?s WHERE lang_code = ?s AND name = ?s AND value = ?s',
                    $new,
                    $lang,
                    $name,
                    $old,
                );
            }
        }
    }

    /**
     * @return array<string, string> lang_code => path, by lang_code
     */
    private function files(): array
    {
        $files = [];
        foreach (glob(rtrim($this->langsDir, '/') . '/*/addons/netopia_payments.po') ?: [] as $path) {
            $lang = basename(dirname($path, 2));
            if (preg_match('/^[a-z]{2}$/', $lang) === 1 && is_readable($path)) {
                $files[$lang] = $path;
            }
        }
        ksort($files);

        return $files;
    }

    /**
     * @param array<string, string> $files
     */
    private function fingerprint(array $files): string
    {
        $parts = [];
        foreach ($files as $lang => $path) {
            $parts[] = $lang . ':' . (string) @md5_file($path);
        }
        // A newly installed store language needs its rows too.
        $parts[] = 'langs:' . implode(',', ($this->installedLanguages)());

        return md5(implode('|', $parts));
    }
}
