<?php

declare(strict_types=1);

namespace Netopia\CsCart\Key;

use Netopia\CsCart\Support\Arr;

/**
 * Which stored key file belongs to which key slot, across saves.
 *
 * An uploaded key is kept twice: the file in the payment's key directory,
 * named in `<slot>_file`, and its text in `<slot>` (the "paste the key" box).
 * The settings form posts the text but not the file name, and CS-Cart's
 * fn_update_payment() replaces processor_params with what was posted. So
 * every Save after an upload dropped `<slot>_file`: the "Remove" box no
 * longer found a file to delete, the key card showed the key as pasted, the
 * POS signature read from the file's name was lost, and the file stayed on
 * disk with nothing pointing at it.
 *
 * carry() runs before CS-Cart saves (hook update_payment_pre) and puts each
 * slot's file name back, but only while the file still holds the text the
 * form sent: a key replaced or cleared in the paste box must not be
 * overruled by an older file (KeyStorage::load() reads the file first). The
 * file is found by its name, as posted or as saved, or else by its content,
 * which re-links a file whose name an earlier Save already dropped.
 *
 * A key is the same key whatever its line endings and spaces (sameKey()):
 * a browser posts the paste box with Windows line endings (CRLF), NETOPIA's
 * files have plain ones (LF). Compared as they were, every Save after an
 * upload took the posted text for a new key, dropped the file's name (the
 * card read "Pasted key") and deleted the file as an orphan.
 *
 * Pure: works on params and on the directory's files, passed in as
 * name => content.
 */
final class KeyFileRecords
{
    public const array SLOTS = ['sandbox_public_key', 'sandbox_private_key', 'live_public_key', 'live_private_key'];

    /**
     * @param array<string, mixed>  $posted the processor_params the form sent
     * @param array<string, mixed>  $saved  the processor_params saved before this Save
     * @param array<string, string> $files  the key directory's files: name => content
     * @return array<string, mixed> $posted with every `<slot>_file` set or cleared
     */
    public static function carry(array $posted, array $saved, array $files): array
    {
        $taken = [];
        foreach (self::SLOTS as $slot) {
            $text = trim(Arr::string($posted, $slot));
            $match = '';
            if ($text !== '') {
                $candidates = array_values(array_unique(array_filter([
                    basename(trim(Arr::string($posted, $slot . '_file'))),
                    basename(trim(Arr::string($saved, $slot . '_file'))),
                    ...array_map('strval', array_keys($files)),
                ], static fn (string $name): bool => $name !== '' && $name !== '.')));
                foreach ($candidates as $name) {
                    if (!isset($taken[$name]) && isset($files[$name]) && self::sameKey($files[$name], $text)) {
                        $match = $name;
                        break;
                    }
                }
            }

            if ($match !== '') {
                $taken[$match] = true;
            }
            $posted[$slot . '_file'] = $match;
        }

        return $posted;
    }

    /**
     * The directory's files no slot uses: left over from keys replaced or
     * removed. A file a slot names, or one holding a key a slot still has
     * (its name lost), is never one of them.
     *
     * @param array<string, mixed>  $params
     * @param array<string, string> $files name => content
     * @return list<string>
     */
    public static function orphans(array $params, array $files): array
    {
        $usedNames = [];
        $usedTexts = [];
        // The legacy un-prefixed slots too: KeyStorage::load() still reads them.
        foreach ([...self::SLOTS, 'public_key', 'private_key'] as $slot) {
            $name = basename(trim(Arr::string($params, $slot . '_file')));
            if ($name !== '') {
                $usedNames[$name] = true;
            }
            $text = self::normalized(Arr::string($params, $slot));
            if ($text !== '') {
                $usedTexts[$text] = true;
            }
        }

        $orphans = [];
        foreach ($files as $name => $content) {
            $name = (string) $name;
            if (!isset($usedNames[$name]) && !isset($usedTexts[self::normalized($content)])) {
                $orphans[] = $name;
            }
        }

        return $orphans;
    }

    /**
     * Whether two texts hold the same key: equal once line endings and other
     * spaces are left out (a key's base64 lines mean the same however they
     * are broken). Two empty texts are not a key.
     */
    public static function sameKey(string $a, string $b): bool
    {
        $a = self::normalized($a);

        return $a !== '' && $a === self::normalized($b);
    }

    private static function normalized(string $text): string
    {
        return (string) preg_replace('/\s+/', '', $text);
    }
}
