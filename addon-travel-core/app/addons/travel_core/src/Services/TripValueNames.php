<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

/**
 * What a CS-Cart feature value may be called when it stands for a transport
 * or a month: a sync looks for a value with one of these names, and makes
 * one when the feature has none (FeatureValueWriter::knownVariants()). The
 * first two of each are the names of a value it makes, English and Romanian.
 */
final class TripValueNames
{
    /** @var array<string, list<string>> transport code => names */
    public const array TRANSPORTS = [
        'flight' => ['Flight', 'Avion', 'Plane', 'Zbor', 'By plane', 'Cu avionul'],
        'bus' => ['Coach', 'Autocar', 'Bus', 'Autobuz', 'By coach', 'Cu autocarul'],
    ];

    /** @var array<int, list<string>> month (1–12) => names */
    public const array MONTHS = [
        1 => ['January', 'Ianuarie'],
        2 => ['February', 'Februarie'],
        3 => ['March', 'Martie'],
        4 => ['April', 'Aprilie'],
        5 => ['May', 'Mai'],
        6 => ['June', 'Iunie'],
        7 => ['July', 'Iulie'],
        8 => ['August', 'August'],
        9 => ['September', 'Septembrie'],
        10 => ['October', 'Octombrie'],
        11 => ['November', 'Noiembrie'],
        12 => ['December', 'Decembrie'],
    ];
}
