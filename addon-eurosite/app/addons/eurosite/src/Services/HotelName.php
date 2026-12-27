<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

/**
 * Eurosite's hotel names. A hotel sold through its channel manager has "CM"
 * after its name ("CONDOR CM"), often beside the same hotel's own entry
 * ("CONDOR"). Guests never see the mark; the admin's hotel list keeps it, so
 * the two entries can be told apart.
 *
 * Pure text; which of the two entries is sold is HotelEntries' question.
 */
final class HotelName
{
    /**
     * "CM" as a word after the name, in any case: "Condor Cm", "Ammos CM
     * (fostul Miorita)", "Phoenicia Boutique CM 5*". Not inside a word, and
     * not first: "CM Castell de Mar" is a hotel chain's own name.
     */
    private const string MARK = '/(?<=[^\p{L}\p{N}])CM(?![\p{L}\p{N}])/iu';

    /** Whether this is the hotel's channel manager entry. */
    public static function isChannelManager(string $name): bool
    {
        return preg_match(self::MARK, EurositeProductFactory::displayName($name)) === 1;
    }

    /** The name a guest sees: Eurosite's, without the mark. */
    public static function clean(string $name): string
    {
        $shown = EurositeProductFactory::displayName($name);
        if (preg_match(self::MARK, $shown) !== 1) {
            return $shown;
        }
        $clean = (string) preg_replace(
            [self::MARK, '/\(\s*\)|\[\s*\]/u', '/\s+/u', '/^[\s\-–,\/]+|[\s\-–,\/]+$/u'],
            [' ', ' ', ' ', ''],
            $shown,
        );

        return $clean !== '' ? $clean : $shown;
    }

    /**
     * What two entries of one hotel have in common: the name without the
     * mark, capitals, diacritics, punctuation and remarks in brackets
     * ("(fost Savoy)"). "Carmen International CM (fost Dana)" and "CARMEN
     * INTERNATIONAL" are both "carmen international".
     */
    public static function key(string $name): string
    {
        $clean = self::clean($name);
        $key = self::plain((string) preg_replace('/\([^()]*\)|\[[^\[\]]*\]/u', ' ', $clean));

        return $key !== '' ? $key : self::plain($clean);
    }

    private static function plain(string $name): string
    {
        $folded = strtr(mb_strtolower($name), ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't']);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $folded));
    }
}
