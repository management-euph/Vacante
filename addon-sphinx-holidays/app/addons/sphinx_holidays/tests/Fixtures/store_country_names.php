<?php

declare(strict_types=1);

// The store's country list, as CS-Cart's fn_get_country_name() reads it, for
// a test that runs in a process of its own: code, language => the name, ''
// for none.
function fn_get_country_name(string $code, string $lang_code = 'en'): string
{
    return ['TR' => ['ro' => 'Turcia', 'en' => 'Turkey']][$code][$lang_code] ?? '';
}
