<?php

declare(strict_types=1);

/**
 * Runtime-seeded language keys for travel_core.
 *
 * Read by fn_travel_core_seed_language_keys() (func.php), which UPSERTs every
 * entry into ?:language_values whenever this file or addon.xml changes (hash
 * probe in init.php). That is what lets NEW or CHANGED labels reach stores that
 * are already installed — CS-Cart only imports addon.xml/.po at install time.
 *
 * addon.xml entries are merged on top of this file, so a key declared in both
 * takes its value from addon.xml. Keep the two in sync when a key exists in
 * both; use this file alone for runtime-only keys.
 *
 * Shape: 'lang.key' => ['en' => '...', 'ro' => '...']
 */

return [
    // Guest picker (React booking engine). The JS keys childrenAges / childNAge
    // resolve to these via the booking_config controller and functions/hotels.php.
    'travel_core.childrens_ages' => [
        'en' => "Children's ages at check-in",
        'ro' => 'Vârsta copilului la check-in',
    ],
    'travel_core.child_n_age' => [
        'en' => 'Select child [n] age',
        'ro' => 'Selectează vârsta copilului [n]',
    ],

    // Admin labels seeded here (not just addon.xml/.po) so the init.php hash
    // probe reseeds them on every store's next admin load — CS-Cart imports
    // addon.xml/.po only at install, so a label added later renders raw
    // ("_travel_core.hotel_name") on already-installed/upgraded stores until a
    // lang_keys.php change bumps the seed hash. Enforced by
    // Schema/AdminLangKeysSeededTest (every {__("travel_core.X")} in a backend
    // template must live in addon.xml or here).
    'travel_core.hotel_name' => [
        'en' => 'Hotel name',
        'ro' => 'Nume hotel',
    ],
    'travel_core.back' => [
        'en' => 'Back',
        'ro' => 'Înapoi',
    ],
    'travel_core.theme_default' => [
        'en' => '(theme default)',
        'ro' => '(implicit temă)',
    ],
    'travel_core.reset_to_default' => [
        'en' => 'Reset to default',
        'ro' => 'Resetare la implicit',
    ],
    'travel_core.default' => [
        'en' => 'Default',
        'ro' => 'Implicit',
    ],
    'travel_core.inherited_from_theme' => [
        'en' => 'Inherited from theme',
        'ro' => 'Moștenit din temă',
    ],
    'travel_core.appearance_preview' => [
        'en' => 'Live Preview',
        'ro' => 'Previzualizare',
    ],
    'travel_core.color_danger' => [
        'en' => 'Error / validation',
        'ro' => 'Eroare / validare',
    ],
    'travel_core.appearance_page_title' => [
        'en' => 'Booking Form Colors',
        'ro' => 'Culori formular rezervare',
    ],

    // Per-language SEO Templates admin (components/seo_lang_fields.tpl —
    // shared by both providers' SEO Templates pages).
    'travel_core.seo_fields_applied' => [
        'en' => 'Fields applied on import',
        'ro' => 'Câmpuri aplicate la import',
    ],
    'travel_core.seo_fields_applied_hint' => [
        'en' => 'Unchecked fields are skipped for every language.',
        'ro' => 'Câmpurile debifate sunt omise pentru toate limbile.',
    ],
    'travel_core.seo_per_language_hint' => [
        'en' => 'Each storefront language has its own template set. A language whose template was never saved uses the built-in default.',
        'ro' => 'Fiecare limbă a magazinului are propriul set de șabloane. O limbă fără șablon salvat folosește valoarea implicită.',
    ],
    // SEO Templates page (components/seo_templates_page.tpl + seo-templates.js).
    'travel_core.seo_templates_hint' => [
        'en' => 'Build each product\'s name, page title, description and URL from the hotel\'s data. Click in a field, then click a placeholder on the right to insert it.',
        'ro' => 'Construiți numele, titlul paginii, descrierea și URL-ul fiecărui produs din datele hotelului. Dați clic într-un câmp, apoi pe un placeholder din dreapta pentru a-l insera.',
    ],
    'travel_core.seo_bulk_apply_desc' => [
        'en' => 'Saves this page, then re-applies the templates to every linked product, in every language. Only the ticked fields change.',
        'ro' => 'Salvează pagina, apoi re-aplică șabloanele pe toate produsele legate, în toate limbile. Se schimbă doar câmpurile bifate.',
    ],
    'travel_core.seo_bulk_apply_confirm' => [
        'en' => 'Save this page and re-apply the templates to every linked product, in all languages?',
        'ro' => 'Salvați pagina și re-aplicați șabloanele pe toate produsele legate, în toate limbile?',
    ],
    'travel_core.seo_click_to_insert' => [
        'en' => 'Insert at the cursor',
        'ro' => 'Inserează la poziția cursorului',
    ],
    'travel_core.seo_click_to_insert_modifier' => [
        'en' => 'Add to the placeholder at the cursor',
        'ro' => 'Adaugă la placeholder-ul de la cursor',
    ],
    'travel_core.seo_tip_1' => [
        'en' => 'Lists (facilities, meal plans, rooms) show their first 3 items, separated by commas.',
        'ro' => 'Listele (facilități, tipuri de masă, camere) arată primele 3 elemente, separate prin virgulă.',
    ],
    'travel_core.seo_tip_2' => [
        'en' => 'A placeholder without a value is removed, and so is a separator left dangling.',
        'ro' => 'Un placeholder fără valoare este eliminat, la fel și separatorul rămas în plus.',
    ],
    'travel_core.seo_tip_3' => [
        'en' => 'New products get these templates when they are created. "Apply templates now" updates the existing ones.',
        'ro' => 'Produsele noi primesc aceste șabloane la creare. „Aplică șabloanele acum” actualizează produsele existente.',
    ],
    'travel_core.seo_tip_4' => [
        'en' => 'A placeholder takes one modifier. The title modifier turns "GRAND HOTEL VARNA" into "Grand Hotel Varna".',
        'ro' => 'Un placeholder primește un singur modificator. Modificatorul title transformă „GRAND HOTEL VARNA” în „Grand Hotel Varna”.',
    ],
    'travel_core.seo_modifiers_hint' => [
        'en' => 'Put the cursor on a placeholder in a field, then click a modifier.',
        'ro' => 'Puneți cursorul pe un placeholder dintr-un câmp, apoi dați clic pe un modificator.',
    ],
    'travel_core.seo_group_hotel' => [
        'en' => 'Hotel',
        'ro' => 'Hotel',
    ],
    'travel_core.seo_group_location' => [
        'en' => 'Location',
        'ro' => 'Locație',
    ],
    'travel_core.seo_group_contact' => [
        'en' => 'Contact',
        'ro' => 'Contact',
    ],
    'travel_core.seo_group_price' => [
        'en' => 'Price',
        'ro' => 'Preț',
    ],
    'travel_core.seo_group_other' => [
        'en' => 'Other',
        'ro' => 'Altele',
    ],
    'travel_core.seo_target_none' => [
        'en' => 'Click in a field, then click a placeholder to insert it at the cursor.',
        'ro' => 'Dați clic într-un câmp, apoi pe un placeholder pentru a-l insera la cursor.',
    ],
    'travel_core.seo_target_into' => [
        'en' => 'Inserting into [value]',
        'ro' => 'Se inserează în [value]',
    ],
    'travel_core.seo_target_fallback' => [
        'en' => 'No field was selected, so it went into [value]. Click in a field first to choose.',
        'ro' => 'Niciun câmp nu era selectat, așa că a fost inserat în [value]. Dați clic mai întâi în câmpul dorit.',
    ],
    'travel_core.seo_modifier_needs_field' => [
        'en' => 'Click inside a placeholder in a field first, then choose a modifier.',
        'ro' => 'Dați clic mai întâi într-un placeholder dintr-un câmp, apoi alegeți modificatorul.',
    ],
    'travel_core.seo_modifier_needs_token' => [
        'en' => 'Put the cursor inside or right after a placeholder, e.g. {{name}}, then click the modifier.',
        'ro' => 'Puneți cursorul în interiorul sau imediat după un placeholder, de ex. {{name}}, apoi dați clic pe modificator.',
    ],
    'travel_core.seo_modifier_replaced' => [
        'en' => 'Replaced [value]: a placeholder takes one modifier.',
        'ro' => 'A fost înlocuit [value]: un placeholder primește un singur modificator.',
    ],
    'travel_core.seo_restored' => [
        'en' => '[value]: the built-in default is back. Save to keep it.',
        'ro' => '[value]: s-a revenit la valoarea implicită. Salvați pentru a o păstra.',
    ],
    'travel_core.seo_counter_title' => [
        'en' => 'Length for the sample hotel. Aim for [value] characters or fewer.',
        'ro' => 'Lungimea pentru hotelul exemplu. Țintiți [value] caractere sau mai puțin.',
    ],
    'travel_core.seo_preview_kept' => [
        'en' => '(left as it is)',
        'ro' => '(rămâne neschimbat)',
    ],
    'travel_core.seo_problem_unknown_placeholder' => [
        'en' => 'Unknown placeholder [value]',
        'ro' => 'Placeholder necunoscut [value]',
    ],
    'travel_core.seo_problem_unknown_modifier' => [
        'en' => 'Unknown modifier [value]',
        'ro' => 'Modificator necunoscut [value]',
    ],
    'travel_core.seo_problem_one_modifier' => [
        'en' => 'A placeholder takes one modifier only',
        'ro' => 'Un placeholder primește un singur modificator',
    ],
    'travel_core.seo_problem_unbalanced' => [
        'en' => 'A placeholder is missing {{ or }}',
        'ro' => 'Unui placeholder îi lipsește {{ sau }}',
    ],
    'travel_core.seo_apply_field' => [
        'en' => 'Apply this field',
        'ro' => 'Aplică acest câmp',
    ],
    'travel_core.seo_apply_field_hint' => [
        'en' => 'Unticked fields are left as they are, in every language.',
        'ro' => 'Câmpurile debifate rămân neschimbate, în toate limbile.',
    ],
    'travel_core.seo_restore_default' => [
        'en' => 'Restore default',
        'ro' => 'Revino la implicit',
    ],
    'travel_core.seo_preview_sample' => [
        'en' => 'Sample hotel: [name]',
        'ro' => 'Hotel exemplu: [name]',
    ],
    'travel_core.seo_preview_none' => [
        'en' => 'The preview appears once there is a hotel to show.',
        'ro' => 'Previzualizarea apare când există un hotel de afișat.',
    ],
    // Placeholder descriptions on the SEO Templates page (fn_<addon>_seo_placeholders()).
    'travel_core.seo_ph_name' => [
        'en' => 'Hotel name',
        'ro' => 'Numele hotelului',
    ],
    'travel_core.seo_ph_raw_name' => [
        'en' => 'Name as sent by the API',
        'ro' => 'Numele din API',
    ],
    'travel_core.seo_ph_classification' => [
        'en' => 'Star rating',
        'ro' => 'Număr de stele',
    ],
    'travel_core.seo_ph_star_rating' => [
        'en' => 'Star rating',
        'ro' => 'Număr de stele',
    ],
    'travel_core.seo_ph_stars_emoji' => [
        'en' => 'Stars, e.g. ★★★★',
        'ro' => 'Stele, ex. ★★★★',
    ],
    'travel_core.seo_ph_hotel_type' => [
        'en' => 'Hotel type',
        'ro' => 'Tip hotel',
    ],
    'travel_core.seo_ph_property_type' => [
        'en' => 'Hotel / villa / apartment',
        'ro' => 'Hotel / vilă / apartament',
    ],
    'travel_core.seo_ph_rating' => [
        'en' => 'Guest rating',
        'ro' => 'Nota turiștilor',
    ],
    'travel_core.seo_ph_facilities' => [
        'en' => 'Top 3 facilities',
        'ro' => 'Primele 3 facilități',
    ],
    'travel_core.seo_ph_boards' => [
        'en' => 'Meal plans',
        'ro' => 'Tipuri de masă',
    ],
    'travel_core.seo_ph_rooms' => [
        'en' => 'Room types (first 3)',
        'ro' => 'Tipuri de cameră (primele 3)',
    ],
    'travel_core.seo_ph_code' => [
        'en' => 'Hotel code',
        'ro' => 'Codul hotelului',
    ],
    'travel_core.seo_ph_description' => [
        'en' => 'Description from the API',
        'ro' => 'Descrierea din API',
    ],
    'travel_core.seo_ph_image_url' => [
        'en' => 'Main image URL',
        'ro' => 'URL imagine principală',
    ],
    'travel_core.seo_ph_city' => [
        'en' => 'City / resort',
        'ro' => 'Oraș / stațiune',
    ],
    'travel_core.seo_ph_country' => [
        'en' => 'Country, as the supplier names it',
        'ro' => 'Țara, cum o numește furnizorul',
    ],
    'travel_core.seo_ph_country_translated' => [
        'en' => 'Country in the page\'s language, from the store\'s country list',
        'ro' => 'Țara în limba paginii, din lista de țări a magazinului',
    ],
    'travel_core.seo_ph_region' => [
        'en' => 'Region',
        'ro' => 'Regiune',
    ],
    'travel_core.seo_ph_city_code' => [
        'en' => 'Destination code',
        'ro' => 'Codul destinației',
    ],
    'travel_core.seo_ph_country_code' => [
        'en' => 'Country code',
        'ro' => 'Codul țării',
    ],
    'travel_core.seo_ph_address' => [
        'en' => 'Street address',
        'ro' => 'Adresa',
    ],
    'travel_core.seo_ph_latitude' => [
        'en' => 'Latitude',
        'ro' => 'Latitudine',
    ],
    'travel_core.seo_ph_longitude' => [
        'en' => 'Longitude',
        'ro' => 'Longitudine',
    ],
    'travel_core.seo_ph_phone' => [
        'en' => 'Phone number',
        'ro' => 'Număr de telefon',
    ],
    'travel_core.seo_ph_email' => [
        'en' => 'Email address',
        'ro' => 'Adresă de email',
    ],
    'travel_core.seo_ph_website' => [
        'en' => 'Website',
        'ro' => 'Site web',
    ],
    'travel_core.seo_ph_min_price' => [
        'en' => 'Lowest price found',
        'ro' => 'Cel mai mic preț găsit',
    ],
    'travel_core.seo_ph_currency' => [
        'en' => 'Price currency',
        'ro' => 'Moneda prețului',
    ],
    'travel_core.seo_ph_year' => [
        'en' => 'Current year',
        'ro' => 'Anul curent',
    ],
    'travel_core.seo_type_hotels' => [
        'en' => 'Hotels',
        'ro' => 'Hoteluri',
    ],
    'travel_core.seo_type_circuits' => [
        'en' => 'Circuits',
        'ro' => 'Circuite',
    ],
    'travel_core.seo_templates_hint_circuits' => [
        'en' => 'Build each circuit product\'s name, page title, description and URL from the circuit\'s data. Click in a field, then click a placeholder on the right to insert it.',
        'ro' => 'Construiți numele, titlul paginii, descrierea și URL-ul fiecărui produs de circuit din datele circuitului. Dați clic într-un câmp, apoi pe un placeholder din dreapta pentru a-l insera.',
    ],
    'travel_core.seo_counter_title_circuits' => [
        'en' => 'Length for the sample circuit. Aim for [value] characters or fewer.',
        'ro' => 'Lungimea pentru circuitul exemplu. Țintiți [value] caractere sau mai puțin.',
    ],
    'travel_core.seo_preview_sample_circuits' => [
        'en' => 'Sample circuit: [name]',
        'ro' => 'Circuit exemplu: [name]',
    ],
    'travel_core.seo_preview_none_circuits' => [
        'en' => 'The preview appears once a circuit has a product.',
        'ro' => 'Previzualizarea apare când un circuit are produs.',
    ],
    'travel_core.seo_tip_1_circuits' => [
        'en' => 'Lists (route, countries, departure cities, months, tags) show their first 3 items, separated by commas.',
        'ro' => 'Listele (traseu, țări, orașe de plecare, luni, etichete) arată primele 3 elemente, separate prin virgulă.',
    ],
    'travel_core.seo_group_circuit' => [
        'en' => 'Circuit',
        'ro' => 'Circuit',
    ],
    'travel_core.seo_group_route' => [
        'en' => 'Route',
        'ro' => 'Traseu',
    ],
    'travel_core.seo_group_departures' => [
        'en' => 'Departures',
        'ro' => 'Plecări',
    ],
    'travel_core.seo_ph_circuit_name' => [
        'en' => 'Circuit name',
        'ro' => 'Numele circuitului',
    ],
    'travel_core.seo_ph_duration' => [
        'en' => 'Days and nights, e.g. 8 days, 7 nights',
        'ro' => 'Zile și nopți, ex. 8 zile, 7 nopți',
    ],
    'travel_core.seo_ph_days' => [
        'en' => 'Days',
        'ro' => 'Zile',
    ],
    'travel_core.seo_ph_nights' => [
        'en' => 'Nights',
        'ro' => 'Nopți',
    ],
    'travel_core.seo_ph_transport' => [
        'en' => 'By plane / by coach',
        'ro' => 'Cu avionul / cu autocarul',
    ],
    'travel_core.seo_ph_difficulty_label' => [
        'en' => 'Difficulty: easy … challenging',
        'ro' => 'Dificultate: ușor … dificil',
    ],
    'travel_core.seo_ph_group_size' => [
        'en' => 'Most travellers in the group',
        'ro' => 'Numărul maxim de turiști din grup',
    ],
    'travel_core.seo_ph_stars' => [
        'en' => 'Hotel stars, e.g. 3-4',
        'ro' => 'Stelele hotelurilor, ex. 3-4',
    ],
    'travel_core.seo_ph_tags' => [
        'en' => 'The supplier\'s tags',
        'ro' => 'Etichetele furnizorului',
    ],
    'travel_core.seo_ph_circuit_id' => [
        'en' => 'The supplier\'s circuit ID',
        'ro' => 'ID-ul circuitului la furnizor',
    ],
    'travel_core.seo_ph_circuit_description' => [
        'en' => 'The supplier\'s summary and description',
        'ro' => 'Rezumatul și descrierea furnizorului',
    ],
    'travel_core.seo_ph_route' => [
        'en' => 'Places on the route, in order',
        'ro' => 'Locurile de pe traseu, în ordine',
    ],
    'travel_core.seo_ph_countries' => [
        'en' => 'Countries visited',
        'ro' => 'Țările vizitate',
    ],
    'travel_core.seo_ph_departure_cities' => [
        'en' => 'Cities it leaves from',
        'ro' => 'Orașele de plecare',
    ],
    'travel_core.seo_ph_next_departure' => [
        'en' => 'Next departure date',
        'ro' => 'Data următoarei plecări',
    ],
    'travel_core.seo_ph_months' => [
        'en' => 'Months with a departure, a year ahead',
        'ro' => 'Lunile cu plecări, pe un an',
    ],
    'travel_core.seo_ph_circuit_min_price' => [
        'en' => 'Lowest price, total for 2 adults',
        'ro' => 'Cel mai mic preț, total pentru 2 adulți',
    ],
    'travel_core.seo_transport_flight' => [
        'en' => 'by plane',
        'ro' => 'cu avionul',
    ],
    'travel_core.seo_transport_bus' => [
        'en' => 'by coach',
        'ro' => 'cu autocarul',
    ],
    // Both transports of a package, in the hotel page's order ({{transport}}).
    'travel_core.seo_transport_or' => [
        'en' => '[a] or [b]',
        'ro' => '[a] sau [b]',
    ],
    // "Apply templates now" on the Circuits tab: the Hotels tab's words.
    'travel_core.seo_bulk_apply_desc_circuits' => [
        'en' => 'Saves this page, then re-applies the templates to every linked product, in every language. Only the ticked fields change.',
        'ro' => 'Salvează pagina, apoi re-aplică șabloanele pe toate produsele legate, în toate limbile. Se schimbă doar câmpurile bifate.',
    ],
    'travel_core.seo_bulk_apply_confirm_circuits' => [
        'en' => 'Save this page and re-apply the templates to every linked product, in all languages?',
        'ro' => 'Salvați pagina și re-aplicați șabloanele pe toate produsele legate, în toate limbile?',
    ],
    // SEO Templates › Packages: a hotel's page title, meta description and
    // keywords while it has upcoming departures (PackageSeo).
    'travel_core.seo_type_packages' => [
        'en' => 'Packages',
        'ro' => 'Pachete',
    ],
    'travel_core.seo_templates_hint_packages' => [
        'en' => 'While a hotel has upcoming departures (it is sold with transport too), these templates write its page title, meta description and keywords, in every language; its name, URL and description stay the Hotels templates\'. When its departures end, the Hotels templates write those three fields again. A field unticked here keeps its Hotels text.',
        'ro' => 'Cât timp un hotel are plecări viitoare (se vinde și cu transport), aceste șabloane îi scriu titlul paginii, meta descrierea și cuvintele cheie, în toate limbile; numele, URL-ul și descrierea rămân cele din șabloanele Hoteluri. Când plecările se termină, șabloanele Hoteluri scriu din nou cele trei câmpuri. Un câmp debifat aici își păstrează textul din Hoteluri.',
    ],
    'travel_core.seo_counter_title_packages' => [
        'en' => 'Length for the sample hotel with packages. Aim for [value] characters or fewer.',
        'ro' => 'Lungimea pentru hotelul exemplu cu pachete. Țintiți [value] caractere sau mai puțin.',
    ],
    'travel_core.seo_preview_sample_packages' => [
        'en' => 'Sample hotel with packages: [name]',
        'ro' => 'Hotel exemplu cu pachete: [name]',
    ],
    'travel_core.seo_preview_none_packages' => [
        'en' => 'The preview appears once a hotel product has upcoming departures.',
        'ro' => 'Previzualizarea apare când un produs hotel are plecări viitoare.',
    ],
    'travel_core.seo_tip_1_packages' => [
        'en' => 'Lists (departure cities, months) show their first 3 items, separated by commas.',
        'ro' => 'Listele (orașe de plecare, luni) arată primele 3 elemente, separate prin virgulă.',
    ],
    'travel_core.seo_bulk_apply_desc_packages' => [
        'en' => 'Saves this page, then writes these templates to every hotel product with upcoming departures, in every language, and gives the others their Hotels texts back. Each package routes sync does the same.',
        'ro' => 'Salvează pagina, apoi scrie aceste șabloane pe toate produsele hotel cu plecări viitoare, în toate limbile, iar celorlalte le redă textele din Hoteluri. Fiecare sincronizare a rutelor de pachete face la fel.',
    ],
    'travel_core.seo_bulk_apply_confirm_packages' => [
        'en' => 'Save this page and write these templates to every hotel product with upcoming departures, in all languages?',
        'ro' => 'Salvați pagina și scrieți aceste șabloane pe toate produsele hotel cu plecări viitoare, în toate limbile?',
    ],
    'travel_core.seo_package_apply_done' => [
        'en' => 'Package templates applied: [held] hotel products with upcoming departures ([written] changed), [reverted] given their Hotels texts back.',
        'ro' => 'Șabloane de pachete aplicate: [held] produse hotel cu plecări viitoare ([written] modificate), [reverted] au primit înapoi textele din Hoteluri.',
    ],
    'travel_core.seo_group_package' => [
        'en' => 'Package',
        'ro' => 'Pachet',
    ],
    'travel_core.seo_ph_package_transport' => [
        'en' => 'By coach / by plane, or both: by coach or by plane',
        'ro' => 'Cu autocarul / cu avionul, sau ambele: cu autocarul sau cu avionul',
    ],
    'travel_core.seo_ph_package_cities' => [
        'en' => 'Cities it leaves from, the one with the most departures first',
        'ro' => 'Orașele de plecare, cel cu cele mai multe plecări întâi',
    ],
    'travel_core.seo_ph_package_nights' => [
        'en' => 'Nights offered, e.g. 7 or 3-7',
        'ro' => 'Nopțile oferite, ex. 7 sau 3-7',
    ],
    'travel_core.seo_ph_season' => [
        'en' => 'Months with a departure, months in a row as a range, e.g. December, April – October',
        'ro' => 'Lunile cu plecări, cele consecutive ca interval, ex. decembrie, aprilie – octombrie',
    ],
    'travel_core.seo_ph_package_year' => [
        'en' => 'Year most departures fall in, e.g. 2027',
        'ro' => 'Anul cu cele mai multe plecări, ex. 2027',
    ],

    // The hotel's map link and star rating, shared by every page that shows
    // them (booking sidebar, hotel page, cart, lists) instead of per-provider
    // copies.
    'travel_core.location_show_map' => [
        'en' => 'Location - show map',
        'ro' => 'Locație - arată pe hartă',
    ],
    'travel_core.stars_rating' => [
        'en' => '[rating]-star rating',
        'ro' => 'Clasificare [rating] stele',
    ],

    // Shared cart booking-details card (components/cart_booking_details.tpl)
    // — one key set for both providers' cart/checkout cards.
    'travel_core.your_booking_details' => [
        'en' => 'Your booking details',
        'ro' => 'Detaliile rezervării',
    ],
    'travel_core.price_updated_badge' => [
        'en' => 'Price Updated',
        'ro' => 'Preț actualizat',
    ],
    'travel_core.price_dropped_badge' => [
        'en' => 'Price Dropped!',
        'ro' => 'Preț redus!',
    ],
    'travel_core.total_stay' => [
        'en' => 'Total stay',
        'ro' => 'Durata totală a sejurului',
    ],
    'travel_core.for' => [
        'en' => 'for',
        'ro' => 'pentru',
    ],
    'travel_core.occupancy' => [
        'en' => 'Occupancy',
        'ro' => 'Turiști',
    ],
    'travel_core.guest_names' => [
        'en' => 'Guest names',
        'ro' => 'Nume turiști',
    ],
    'travel_core.holder' => [
        'en' => 'Holder',
        'ro' => 'Lider rezervare',
    ],
    'travel_core.meal_plan' => [
        'en' => 'Meal plan',
        'ro' => 'Masă',
    ],
    'travel_core.save_changes' => [
        'en' => 'Save changes',
        'ro' => 'Salvează modificările',
    ],
    'travel_core.guest_details_invalid' => [
        'en' => 'Please fill in all guest names.',
        'ro' => 'Vă rugăm completați numele tuturor turiștilor.',
    ],

    // Booking-form summary sidebar (components/booking_sidebar.tpl) — the
    // shared left column of both providers' booking pages.
    'travel_core.available' => [
        'en' => 'Available',
        'ro' => 'Disponibil',
    ],
    'travel_core.on_request' => [
        'en' => 'On request',
        'ro' => 'La cerere',
    ],
    'travel_core.package' => [
        'en' => 'Package',
        'ro' => 'Pachet',
    ],
    'travel_core.you_selected' => [
        'en' => 'You selected',
        'ro' => 'Ați selectat',
    ],
    // CS-Cart plural forms ("[n] singular|[n] plural"): the count picks the
    // form, so Romanian keeps its own singular/plural nouns.
    'travel_core.n_nights' => [
        'en' => '[n] night|[n] nights',
        'ro' => '[n] noapte|[n] nopți|[n] de nopți',
    ],
    'travel_core.n_rooms' => [
        'en' => '[n] room|[n] rooms',
        'ro' => '[n] cameră|[n] camere|[n] de camere',
    ],
    'travel_core.n_adults' => [
        'en' => '[n] adult|[n] adults',
        'ro' => '[n] adult|[n] adulți|[n] de adulți',
    ],
    'travel_core.n_children' => [
        'en' => '[n] child|[n] children',
        'ro' => '[n] copil|[n] copii|[n] de copii',
    ],
    // The sentence that joins them, so word order and the connector ("and" /
    // "și") stay translatable instead of being concatenated in code.
    'travel_core.selected_line' => [
        'en' => '[nights], [rooms] for [adults]',
        'ro' => '[nights], [rooms] pentru [adults]',
    ],
    'travel_core.selected_line_with_children' => [
        'en' => '[nights], [rooms] for [adults] and [children]',
        'ro' => '[nights], [rooms] pentru [adults] și [children]',
    ],
    'travel_core.change_selection' => [
        'en' => 'Change your selection',
        'ro' => 'Schimbați-vă opțiunea',
    ],
    'travel_core.original_price' => [
        'en' => 'Original price',
        'ro' => 'Preț inițial',
    ],
    'travel_core.cancel_cost_title' => [
        'en' => 'How much will it cost to cancel?',
        'ro' => 'Cât costă să anulez?',
    ],
    'travel_core.cancel_today_costs' => [
        'en' => 'If you cancel today, you pay',
        'ro' => 'Dacă anulați azi, plătiți',
    ],
    'travel_core.cancel_you_will_pay' => [
        'en' => "If you cancel, you'll pay",
        'ro' => 'Dacă anulați, veți plăti',
    ],
    // "What are my booking conditions?" — the link under Add-to-Cart and its
    // modal (components/booking_conditions_modal.tpl).
    'travel_core.booking_conditions_link' => [
        'en' => 'What are my booking conditions?',
        'ro' => 'Care sunt condițiile rezervării mele?',
    ],
    'travel_core.booking_conditions_loading' => [
        'en' => 'The booking conditions are being confirmed with the provider…',
        'ro' => 'Condițiile rezervării se confirmă cu operatorul…',
    ],
    'travel_core.close' => [
        'en' => 'Close',
        'ro' => 'Închide',
    ],
    // The green line at the top of the cancellation card — same wording the
    // search-results card uses, so the promise reads identically end to end.
    'travel_core.free_cancellation_until' => [
        'en' => 'Free cancellation until',
        'ro' => 'Anulare gratuită până la',
    ],
    // Shared booking page: progress bar, availability, facilities, price,
    // cancellation & payment timeline, guest form and CTA.
    'travel_core.status_instant' => [
        'en' => 'Instant confirmation',
        'ro' => 'Confirmare instantă',
    ],
    'travel_core.status_stop_sale' => [
        'en' => 'Not bookable (stop sale)',
        'ro' => 'Nu se poate rezerva (stop vânzare)',
    ],
    'travel_core.show_less' => [
        'en' => 'Show less',
        'ro' => 'Mai puțin',
    ],
    'travel_core.n_more' => [
        'en' => '+[n] more',
        'ro' => '+[n] în plus',
    ],
    'travel_core.per_night_line' => [
        'en' => '[nights] · ≈ [price] / night',
        'ro' => '[nights] · ≈ [price] / noapte',
    ],
    'travel_core.cancel_payment_title' => [
        'en' => 'Cancellation & payment',
        'ro' => 'Anulare și plată',
    ],
    'travel_core.no_show' => [
        'en' => 'No-show',
        'ro' => 'Neprezentare',
    ],
    'travel_core.until_date' => [
        'en' => 'Until [date]',
        'ro' => 'Până la [date]',
    ],
    'travel_core.from_date' => [
        'en' => 'From [date]',
        'ro' => 'De la [date]',
    ],
    'travel_core.until_check_in' => [
        'en' => 'Until check-in',
        'ro' => 'Până la check-in',
    ],
    'travel_core.today' => [
        'en' => 'Today',
        'ro' => 'Azi',
    ],
    'travel_core.timeline_free' => [
        'en' => 'Free cancellation',
        'ro' => 'Anulare gratuită',
    ],
    'travel_core.you_pay' => [
        'en' => 'You pay',
        'ro' => 'Plătiți',
    ],
    'travel_core.due_now' => [
        'en' => 'now',
        'ro' => 'acum',
    ],
    'travel_core.due_by' => [
        'en' => 'by [date]',
        'ro' => 'până la [date]',
    ],
    'travel_core.booking_progress' => [
        'en' => 'Booking progress',
        'ro' => 'Etapele rezervării',
    ],
    'travel_core.step_guest_details' => [
        'en' => 'Guest details',
        'ro' => 'Datele turiștilor',
    ],
    'travel_core.step_checkout' => [
        'en' => 'Checkout',
        'ro' => 'Finalizare rezervare',
    ],
    'travel_core.guest_names_airline' => [
        'en' => 'Names, gender and date of birth go to the airline; a mistake can only be corrected for a fee.',
        'ro' => 'Numele, genul și data nașterii ajung la compania aeriană; o greșeală se corectează doar cu taxă.',
    ],
    'travel_core.trip_included' => [
        'en' => 'Included',
        'ro' => 'Inclus',
    ],
    'travel_core.trip_not_included' => [
        'en' => 'Not included',
        'ro' => 'Neinclus',
    ],
    'travel_core.guest_names_hint' => [
        'en' => 'Enter each name exactly as it appears on the guest\'s ID card or passport.',
        'ro' => 'Introduceți fiecare nume exact ca în actul de identitate sau pașaportul turistului.',
    ],
    'travel_core.guest_adult' => [
        'en' => 'Adult',
        'ro' => 'Adult',
    ],
    'travel_core.guest_child' => [
        'en' => 'Child',
        'ro' => 'Copil',
    ],
    'travel_core.dob_placeholder' => [
        'en' => 'DD/MM/YYYY',
        'ro' => 'ZZ/LL/AAAA',
    ],
    // A child's card (booking_guest_room_body.tpl): its label gives the
    // age searched, at check-in ("Copil 1 (13 ani la check-in)", [age] =
    // "13 ani"). Under the row, what another age from the date of birth
    // means: "_reprice" where the room is priced again (Novoton), the
    // plain one where the offer must be searched again (Sphinx, Eurosite:
    // fixed prices).
    'travel_core.child_age_at_check_in' => [
        'en' => '[age] at check-in',
        'ro' => '[age] la check-in',
    ],
    'travel_core.child_dob_age_hint' => [
        'en' => 'If the date of birth gives another age at check-in, you will need to search for the offer again.',
        'ro' => 'Dacă din data nașterii rezultă altă vârstă la check-in, va trebui să cauți din nou oferta.',
    ],
    'travel_core.child_dob_age_hint_reprice' => [
        'en' => 'If the date of birth gives another age at check-in, the price is recalculated.',
        'ro' => 'Dacă din data nașterii rezultă altă vârstă la check-in, tariful se recalculează.',
    ],
    // The amber notice under the row once the date of birth gives another
    // age ([age] = "14 ani", [searched] = "13 ani"), with the link that
    // searches the offer again for the ages the dates of birth give.
    'travel_core.child_age_notice_reprice' => [
        'en' => 'According to the date of birth, the child will be [age] at check-in. The price will be updated.',
        'ro' => 'Conform datei nașterii, copilul va avea [age] la check-in. Tariful va fi actualizat.',
    ],
    'travel_core.child_age_notice_search' => [
        'en' => 'According to the date of birth, the child will be [age] at check-in, but the offer was priced for [searched].',
        'ro' => 'Conform datei nașterii, copilul va avea [age] la check-in, dar oferta a fost calculată pentru [searched].',
    ],
    'travel_core.child_age_search_again' => [
        'en' => 'Search again with the right age',
        'ro' => 'Caută din nou cu vârsta corectă',
    ],
    // The title select that opens each guest row (booking_guest_room_body.tpl,
    // Services\GuestTitle): an adult's Apelativ, a child's Sex copil. Romanian
    // says "Dna." for Mrs, Ms and Miss alike; the select offers it once.
    'travel_core.guest_title' => [
        'en' => 'Title',
        'ro' => 'Apelativ',
    ],
    'travel_core.guest_title_child' => [
        'en' => 'Title',
        'ro' => 'Sex copil',
    ],
    'travel_core.guest_title_choose' => [
        'en' => 'Choose',
        'ro' => 'Alegeți',
    ],
    'travel_core.guest_title_required' => [
        'en' => 'Please choose a title.',
        'ro' => 'Alegeți apelativul.',
    ],
    'travel_core.guest_title_child_required' => [
        'en' => 'Please choose the child\'s title.',
        'ro' => 'Alegeți sexul copilului.',
    ],
    // The server's word when a submission skipped the browser's check
    // (Services\GuestFieldGaps::messageKey).
    'travel_core.guest_title_missing' => [
        'en' => 'Please choose a title for every guest (for a child: boy or girl).',
        'ro' => 'Alegeți apelativul fiecărui turist (la copii: Băiat sau Fată).',
    ],
    'travel_core.guest_birth_date_missing' => [
        'en' => 'Please fill in the date of birth of every guest.',
        'ro' => 'Completați data nașterii fiecărui turist.',
    ],
    'travel_core.guest_title_mr' => [
        'en' => 'Mr',
        'ro' => 'Dl.',
    ],
    'travel_core.guest_title_mrs' => [
        'en' => 'Mrs',
        'ro' => 'Dna.',
    ],
    'travel_core.guest_title_ms' => [
        'en' => 'Ms',
        'ro' => 'Dna.',
    ],
    'travel_core.guest_title_miss' => [
        'en' => 'Miss',
        'ro' => 'Dna.',
    ],
    'travel_core.guest_title_boy' => [
        'en' => 'Master',
        'ro' => 'Băiat',
    ],
    'travel_core.guest_title_girl' => [
        'en' => 'Miss',
        'ro' => 'Fată',
    ],
    'travel_core.continue_to_checkout' => [
        'en' => 'Continue to checkout',
        'ro' => 'Continuă spre finalizare',
    ],
    // Booking button (default): the next step on the progress bar is Payment.
    'travel_core.continue_to_payment' => [
        'en' => 'Continue to payment',
        'ro' => 'Continuă spre plată',
    ],
    // Booking button when Settings -> "Skip the cart page for" ticks the add-on.
    'travel_core.continue_booking' => [
        'en' => 'Continue booking',
        'ro' => 'Continuă rezervarea',
    ],
    'travel_core.field_required' => [
        'en' => 'Please fill in this field.',
        'ro' => 'Vă rugăm să completați acest câmp.',
    ],
    'travel_core.choose_option' => [
        'en' => 'Please choose one option.',
        'ro' => 'Vă rugăm să alegeți o opțiune.',
    ],
    'travel_core.cta_note' => [
        'en' => 'You won\'t be charged yet — you\'ll review everything at checkout.',
        'ro' => 'Nu plătiți încă — veți verifica totul la finalizarea rezervării.',
    ],
    'travel_core.field_required_named' => [
        'en' => 'Please fill in the [field] field.',
        'ro' => 'Vă rugăm să completați câmpul [field].',
    ],
    'travel_core.choose_between' => [
        'en' => 'Please choose [a] or [b].',
        'ro' => 'Vă rugăm să alegeți [a] sau [b].',
    ],
    'travel_core.facility_unnamed' => [
        'en' => 'Facility #[code]',
        'ro' => 'Facilitate #[code]',
    ],
    'travel_core.who_is_staying' => [
        'en' => 'Who is staying?',
        'ro' => 'Cine se cazează?',
    ],
    // The phone's line above the progress bar (booking_steps.tpl).
    'travel_core.step_counter' => [
        'en' => 'Step [current] of [total]',
        'ro' => 'Pasul [current] din [total]',
    ],
    'travel_core.step_offer' => [
        'en' => 'Offer',
        'ro' => 'Ofertă',
    ],
    'travel_core.step_offer_back' => [
        'en' => 'Back to the offer, to change the room or the dates',
        'ro' => 'Înapoi la ofertă, pentru a schimba camera sau datele',
    ],
    'travel_core.step_details' => [
        'en' => 'Booking details',
        'ro' => 'Detalii rezervare',
    ],
    'travel_core.back_to_offer' => [
        'en' => 'Back to the offer',
        'ro' => 'Înapoi la ofertă',
    ],
    'travel_core.step_payment' => [
        'en' => 'Payment',
        'ro' => 'Plată',
    ],
    'travel_core.step_locked_hint' => [
        'en' => 'Enter the guest details first',
        'ro' => 'Completați mai întâi datele turiștilor',
    ],
    'travel_core.step_current' => [
        'en' => 'current step',
        'ro' => 'pasul curent',
    ],
    'travel_core.fm_alias_gaps_title' => [
        'en' => 'Provider values that are never mapped',
        'ro' => 'Valori ale furnizorilor care nu sunt mapate niciodată',
    ],
    'travel_core.fm_alias_gap' => [
        'en' => '[provider] has no aliases for [feature]: its hotels get no value for this feature.',
        'ro' => '[provider] nu are aliasuri pentru [feature]: hotelurile sale nu primesc nicio valoare pentru această caracteristică.',
    ],
    'travel_core.fm_alias_gap_open' => [
        'en' => 'Open',
        'ro' => 'Deschide',
    ],
    'travel_core.fm_alias_gaps_hint' => [
        'en' => 'Each provider re-seeds its aliases on the first admin page load after an update, and on its hotel syncs; then run its "reassign features" job so existing hotels get the values.',
        'ro' => 'Fiecare furnizor își recreează aliasurile la prima încărcare a unei pagini de administrare după o actualizare și la sincronizarea hotelurilor; apoi rulați jobul „reassign features” ca hotelurile existente să primească valorile.',
    ],
    'travel_core.fm_intro' => [
        'en' => 'How each provider\'s values (stars, meals, facilities…) become CS-Cart product features. A value with no alias for its provider is never assigned.',
        'ro' => 'Cum devin valorile fiecărui furnizor (stele, masă, facilități…) caracteristici de produs în CS-Cart. O valoare fără alias pentru furnizorul ei nu este atribuită niciodată.',
    ],
    'travel_core.fm_tile_aliases_hint' => [
        'en' => 'across [count] providers',
        'ro' => 'la [count] furnizori',
    ],
    'travel_core.fm_tile_raw' => [
        'en' => 'Unmapped raw values',
        'ro' => 'Valori brute nemapate',
    ],
    'travel_core.fm_needs_attention' => [
        'en' => 'Needs attention',
        'ro' => 'Necesită atenție',
    ],
    'travel_core.fm_attention_choose_feature' => [
        'en' => 'Choose feature',
        'ro' => 'Alegeți caracteristica',
    ],
    'travel_core.fm_batch_size' => [
        'en' => 'Hotels per batch',
        'ro' => 'Hoteluri pe lot',
    ],
    'travel_core.fm_col_feature' => [
        'en' => 'Feature',
        'ro' => 'Caracteristică',
    ],
    'travel_core.fm_col_values' => [
        'en' => 'Values each provider sends',
        'ro' => 'Valorile trimise de fiecare furnizor',
    ],
    'travel_core.fm_chip_count' => [
        'en' => '[count] aliases',
        'ro' => '[count] aliasuri',
    ],
    'travel_core.fm_chip_none' => [
        'en' => '[provider]: none',
        'ro' => '[provider]: niciunul',
    ],
    'travel_core.fm_raw_title' => [
        'en' => 'Raw values not mapped yet',
        'ro' => 'Valori brute încă nemapate',
    ],
    'travel_core.fm_raw_text' => [
        'en' => '[count] values sent by providers match no alias.',
        'ro' => '[count] valori trimise de furnizori nu corespund niciunui alias.',
    ],
    'travel_core.fm_raw_none' => [
        'en' => 'Every scanned value is mapped.',
        'ro' => 'Toate valorile scanate sunt mapate.',
    ],
    'travel_core.fm_review' => [
        'en' => 'Review [count]',
        'ro' => 'Verificați [count]',
    ],
    'travel_core.fm_scan' => [
        'en' => 'Scan',
        'ro' => 'Scanează',
    ],
    'travel_core.fm_list_missing_title' => [
        'en' => '[provider] has no aliases here.',
        'ro' => '[provider] nu are aliasuri aici.',
    ],
    'travel_core.fm_list_missing_text' => [
        'en' => 'Its values never become [feature], so its hotels get none.',
        'ro' => 'Valorile sale nu devin niciodată [feature], așa că hotelurile sale nu primesc nimic.',
    ],
    'travel_core.fm_list_missing_manual' => [
        'en' => 'Add them on each mapping\'s page.',
        'ro' => 'Adăugați-le pe pagina fiecărei mapări.',
    ],
    'travel_core.fm_reseed_provider' => [
        'en' => 'Re-seed [provider] aliases',
        'ro' => 'Recreează aliasurile [provider]',
    ],
    'travel_core.fm_aliases_reseeded' => [
        'en' => '[provider]\'s aliases were re-seeded. If a value is still missing, add it on the mapping\'s page, then run the provider\'s "reassign features" job.',
        'ro' => 'Aliasurile [provider] au fost recreate. Dacă o valoare încă lipsește, adăugați-o pe pagina mapării, apoi rulați jobul „reassign features” al furnizorului.',
    ],
    'travel_core.fm_search_placeholder' => [
        'en' => 'Search code, name or provider value',
        'ro' => 'Căutați cod, nume sau valoare furnizor',
    ],
    'travel_core.fm_filter_provider' => [
        'en' => 'Provider',
        'ro' => 'Furnizor',
    ],
    'travel_core.fm_filter_all_providers' => [
        'en' => 'All providers',
        'ro' => 'Toți furnizorii',
    ],
    'travel_core.fm_filter_has' => [
        'en' => '[provider]: has a value',
        'ro' => '[provider]: are valoare',
    ],
    'travel_core.fm_filter_missing' => [
        'en' => '[provider]: missing a value',
        'ro' => '[provider]: fără valoare',
    ],
    'travel_core.fm_filter_any_status' => [
        'en' => 'Any status',
        'ro' => 'Orice stare',
    ],
    'travel_core.fm_created_by' => [
        'en' => 'Created by',
        'ro' => 'Creat de',
    ],
    'travel_core.fm_created_by_seed' => [
        'en' => 'Travel Core defaults',
        'ro' => 'Valori implicite Travel Core',
    ],
    'travel_core.fm_created_by_auto' => [
        'en' => 'Discovered from provider data',
        'ro' => 'Descoperit din datele furnizorului',
    ],
    'travel_core.fm_created_by_manual' => [
        'en' => 'An admin',
        'ro' => 'Un administrator',
    ],
    'travel_core.fm_select_all' => [
        'en' => 'Select all',
        'ro' => 'Selectează tot',
    ],
    'travel_core.fm_variant_kept' => [
        'en' => 'Kept: automatic matching never changes it',
        'ro' => 'Păstrată: potrivirea automată nu o schimbă niciodată',
    ],
    'travel_core.fm_no_alias' => [
        'en' => 'no alias',
        'ro' => 'fără alias',
    ],
    'travel_core.fm_edit_shop_title' => [
        'en' => 'What the shop shows',
        'ro' => 'Ce afișează magazinul',
    ],
    'travel_core.fm_keep_variant' => [
        'en' => 'Keep this variant: automatic matching never changes it',
        'ro' => 'Păstrează această variantă: potrivirea automată nu o schimbă niciodată',
    ],
    'travel_core.fm_advanced' => [
        'en' => 'Advanced',
        'ro' => 'Avansat',
    ],
    'travel_core.fm_last_used' => [
        'en' => 'Last used by a sync: [date]',
        'ro' => 'Ultima folosire la o sincronizare: [date]',
    ],
    'travel_core.fm_edit_providers_title' => [
        'en' => 'What each provider sends for “[name]”',
        'ro' => 'Ce trimite fiecare furnizor pentru „[name]”',
    ],
    'travel_core.fm_edit_providers_hint' => [
        'en' => 'A hotel gets this feature only when its provider\'s value matches one of these aliases.',
        'ro' => 'Un hotel primește această caracteristică doar când valoarea furnizorului său corespunde unuia dintre aceste aliasuri.',
    ],
    'travel_core.fm_card_count' => [
        'en' => '[count] aliases',
        'ro' => '[count] aliasuri',
    ],
    'travel_core.fm_card_missing' => [
        'en' => 'No alias: [provider] hotels never get this value',
        'ro' => 'Fără alias: hotelurile [provider] nu primesc niciodată această valoare',
    ],
    'travel_core.fm_card_unused' => [
        'en' => 'Not used for [feature]',
        'ro' => 'Nefolosit pentru [feature]',
    ],
    'travel_core.fm_match_exact' => [
        'en' => 'matches exactly',
        'ro' => 'corespunde exact',
    ],
    'travel_core.fm_match_prefix' => [
        'en' => 'starts with',
        'ro' => 'începe cu',
    ],
    'travel_core.fm_match_contains' => [
        'en' => 'contains',
        'ro' => 'conține',
    ],
    'travel_core.fm_alias_delete_confirm' => [
        'en' => 'Remove this alias?',
        'ro' => 'Eliminați acest alias?',
    ],
    'travel_core.fm_remove' => [
        'en' => 'Remove',
        'ro' => 'Elimină',
    ],
    'travel_core.fm_remove_alias' => [
        'en' => 'Remove alias [value]',
        'ro' => 'Elimină aliasul [value]',
    ],
    'travel_core.fm_add_anyway' => [
        'en' => 'Add an alias anyway',
        'ro' => 'Adaugă totuși un alias',
    ],
    'travel_core.fm_provider_value' => [
        'en' => '[provider] value',
        'ro' => 'Valoare [provider]',
    ],
    'travel_core.fm_add_provider_alias' => [
        'en' => 'Add [provider] alias',
        'ro' => 'Adaugă alias [provider]',
    ],
    'travel_core.fm_other_source' => [
        'en' => 'Another source',
        'ro' => 'Altă sursă',
    ],
    'travel_core.fm_unmapped_intro' => [
        'en' => 'Values providers sent that match no alias of theirs: their hotels get nothing for these. Link each one to the mapping it means, create a new mapping, or dismiss it.',
        'ro' => 'Valori trimise de furnizori care nu corespund niciunui alias al lor: hotelurile lor nu primesc nimic pentru acestea. Legați fiecare valoare de maparea pe care o reprezintă, creați o mapare nouă sau ignorați-o.',
    ],
    'travel_core.fm_unmapped_search' => [
        'en' => 'Search value or name',
        'ro' => 'Căutați valoare sau nume',
    ],
    'travel_core.fm_unmapped_any_type' => [
        'en' => 'Any feature',
        'ro' => 'Orice caracteristică',
    ],
    'travel_core.fm_unmapped_any_facility' => [
        'en' => 'Any facility',
        'ro' => 'Orice facilitate',
    ],
    'travel_core.fm_unmapped_col_value' => [
        'en' => 'Value sent',
        'ro' => 'Valoare trimisă',
    ],
    'travel_core.fm_unmapped_col_hotels' => [
        'en' => 'Hotels',
        'ro' => 'Hoteluri',
    ],
    'travel_core.fm_unmapped_col_last_seen' => [
        'en' => 'Last seen',
        'ro' => 'Văzută ultima dată',
    ],
    'travel_core.fm_unmapped_col_link' => [
        'en' => 'Link to an existing mapping',
        'ro' => 'Legați de o mapare existentă',
    ],
    'travel_core.fm_unmapped_first_seen' => [
        'en' => 'First seen [date]',
        'ro' => 'Văzută prima dată [date]',
    ],
    'travel_core.fm_unmapped_choose' => [
        'en' => 'Choose a mapping…',
        'ro' => 'Alegeți o mapare…',
    ],
    'travel_core.fm_unmapped_link_to' => [
        'en' => 'Mapping for [value]',
        'ro' => 'Maparea pentru [value]',
    ],
    'travel_core.fm_unmapped_link' => [
        'en' => 'Link',
        'ro' => 'Leagă',
    ],
    'travel_core.fm_unmapped_create' => [
        'en' => 'Create new',
        'ro' => 'Creează nouă',
    ],
    'travel_core.fm_unmapped_create_hint' => [
        'en' => 'Create a new mapping named after this value',
        'ro' => 'Creează o mapare nouă cu numele acestei valori',
    ],
    'travel_core.fm_unmapped_create_confirm' => [
        'en' => 'Create a new mapping for [value]?',
        'ro' => 'Creați o mapare nouă pentru [value]?',
    ],
    'travel_core.fm_unmapped_dismiss' => [
        'en' => 'Dismiss',
        'ro' => 'Ignoră',
    ],
    'travel_core.fm_unmapped_dismiss_hint' => [
        'en' => 'Removed from this list; it comes back if the provider sends it again.',
        'ro' => 'Eliminată din listă; revine dacă furnizorul o trimite din nou.',
    ],
    'travel_core.fm_unmapped_dismiss_confirm' => [
        'en' => 'Dismiss the selected values?',
        'ro' => 'Ignorați valorile selectate?',
    ],
    'travel_core.fm_unmapped_none' => [
        'en' => 'No unmapped values: everything the providers sent is mapped.',
        'ro' => 'Nicio valoare nemapată: tot ce au trimis furnizorii este mapat.',
    ],
    'travel_core.fm_unmapped_none_filtered' => [
        'en' => 'No values match these filters.',
        'ro' => 'Nicio valoare nu corespunde acestor filtre.',
    ],
    'travel_core.fm_unmapped_linked' => [
        'en' => '[value] is now an alias of [mapping] for [provider]. Run the provider\'s "reassign features" job so existing hotels get it.',
        'ro' => '[value] este acum un alias al [mapping] pentru [provider]. Rulați jobul „reassign features” al furnizorului ca hotelurile existente să îl primească.',
    ],
    'travel_core.fm_unmapped_link_failed' => [
        'en' => 'That value or mapping no longer exists, or they are different kinds of feature.',
        'ro' => 'Valoarea sau maparea nu mai există, ori sunt tipuri diferite de caracteristici.',
    ],
    'travel_core.fm_unmapped_dismissed' => [
        'en' => 'Dismissed [count] values.',
        'ro' => '[count] valori ignorate.',
    ],
    // Booking page H1, beside the progress bar (short so both fit one row).
    'travel_core.complete_booking_title' => [
        'en' => 'Complete Booking',
        'ro' => 'Finalizează rezervarea',
    ],
    // Price card: the supplier's deposit / balance split (information only).
    'travel_core.split_deposit' => [
        'en' => 'Deposit',
        'ro' => 'Avans',
    ],
    'travel_core.split_balance' => [
        'en' => 'Balance',
        'ro' => 'Rest de plată',
    ],
    // Booking page: "Pay in full / Pay a deposit" choice (DepositPolicy).
    'travel_core.option_selected' => [
        'en' => 'Selected',
        'ro' => 'Selectat',
    ],
    'travel_core.pay_mode_legend' => [
        'en' => 'How would you like to pay?',
        'ro' => 'Cum doriți să plătiți?',
    ],
    'travel_core.pay_in_full' => [
        'en' => 'Pay in full',
        'ro' => 'Plătiți integral',
    ],
    'travel_core.pay_in_full_hint' => [
        'en' => 'Nothing more to pay',
        'ro' => 'Nu mai aveți nimic de plată',
    ],
    'travel_core.pay_deposit' => [
        'en' => 'Pay a deposit',
        'ro' => 'Plătiți un avans',
    ],
    'travel_core.pay_deposit_hint' => [
        'en' => 'Balance [balance] by [date], with any of our payment methods. We email you the payment link.',
        'ro' => 'Restul de [balance] până la [date], prin oricare dintre metodele noastre de plată. Vă trimitem linkul de plată pe email.',
    ],
    'travel_core.deposit_unavailable' => [
        'en' => 'A deposit is no longer possible for this booking (the supplier\'s payment terms changed), so the full price applies.',
        'ro' => 'Pentru această rezervare nu mai este posibilă plata unui avans (termenii de plată ai furnizorului s-au schimbat), așa că se aplică prețul integral.',
    ],
    // Deposit bookings: cart, order, emails, pay-balance page (BalanceService).
    'travel_core.deposit_cart_note' => [
        'en' => 'Paid now: the deposit. You pay the balance later from the link in your booking and in our reminder emails.',
        'ro' => 'Acum plătiți avansul. Restul îl plătiți mai târziu, din linkul din rezervare și din emailurile de reamintire.',
    ],
    'travel_core.paid_with_deposit' => [
        'en' => 'Paid with a deposit',
        'ro' => 'Plătit cu avans',
    ],
    'travel_core.pay_balance_btn' => [
        'en' => 'Pay balance',
        'ro' => 'Plătiți restul',
    ],
    'travel_core.pay_balance_note' => [
        'en' => 'You choose how to pay at checkout.',
        'ro' => 'Alegeți modul de plată la finalizarea rezervării.',
    ],
    'travel_core.balance_paid' => [
        'en' => 'Balance paid (booking #[order_id])',
        'ro' => 'Rest achitat (rezervarea #[order_id])',
    ],
    'travel_core.balance_cancelled' => [
        'en' => 'Balance cancelled',
        'ro' => 'Rest anulat',
    ],
    'travel_core.balance_open' => [
        'en' => 'Balance not paid yet',
        'ro' => 'Restul nu a fost încă plătit',
    ],
    'travel_core.balance_overdue' => [
        'en' => 'Overdue',
        'ro' => 'Termen depășit',
    ],
    'travel_core.balance_pay_link' => [
        'en' => 'Customer pay link',
        'ro' => 'Link de plată pentru client',
    ],
    'travel_core.balance_payment_for' => [
        'en' => 'Balance payment for booking #[order_id]',
        'ro' => 'Plata restului pentru rezervarea #[order_id]',
    ],
    'travel_core.balance_added_to_cart' => [
        'en' => 'The balance of booking #[order_id] is ready to pay. Choose how you want to pay.',
        'ro' => 'Restul de plată pentru rezervarea #[order_id] este pregătit. Alegeți modul de plată.',
    ],
    'travel_core.balance_link_invalid' => [
        'en' => 'This payment link is not valid.',
        'ro' => 'Acest link de plată nu este valid.',
    ],
    'travel_core.balance_already_settled' => [
        'en' => 'This balance has already been paid or is no longer due.',
        'ro' => 'Acest rest a fost deja plătit sau nu mai este datorat.',
    ],
    'travel_core.balance_order_inactive' => [
        'en' => 'The booking of this balance is no longer active. Please contact us.',
        'ro' => 'Rezervarea pentru acest rest nu mai este activă. Vă rugăm să ne contactați.',
    ],
    'travel_core.balance_reminder_subject' => [
        'en' => 'Reminder: balance of [amount] for [hotel] due by [date]',
        'ro' => 'Reamintire: restul de [amount] pentru [hotel] până la [date]',
    ],
    'travel_core.balance_reminder_body' => [
        'en' => 'Hello [name],

Thank you for your booking #[order_id] at [hotel].

Total: [total]
Deposit paid: [deposit]
Balance: [amount], due by [date]

Pay it here, with any of our payment methods:
[link]

If you have already paid, please ignore this email.',
        'ro' => 'Bună ziua, [name],

Vă mulțumim pentru rezervarea #[order_id] la [hotel].

Total: [total]
Avans plătit: [deposit]
Rest de plată: [amount], până la [date]

Îl puteți plăti aici, prin oricare dintre metodele noastre de plată:
[link]

Dacă ați plătit deja, vă rugăm să ignorați acest email.',
    ],
    // Deposit bookings: the full price beside Deposit / Balance.
    'travel_core.split_total' => [
        'en' => 'Total',
        'ro' => 'Total',
    ],
    // Order summary with a deposit (components/deposit_totals.tpl).
    'travel_core.deposit_order_total' => [
        'en' => 'Booking total',
        'ro' => 'Total rezervare',
    ],
    'travel_core.deposit_paid_now' => [
        'en' => 'Deposit — paid now',
        'ro' => 'Avans — plătit acum',
    ],
    'travel_core.deposit_balance_by' => [
        'en' => 'Balance — by [date]',
        'ro' => 'Rest de plată — până la [date]',
    ],
    'travel_core.deposit_pay_now_btn' => [
        'en' => 'pay [amount] now',
        'ro' => 'plătiți acum [amount]',
    ],
    // Destination picker (components/destination_picker.tpl + destination-picker.js) and the dashboard Destinations card.
    'travel_core.dest_only_sold' => [
        'en' => 'Show sold countries only',
        'ro' => 'Doar țările vândute',
    ],
    'travel_core.dest_fold_show' => [
        'en' => 'Show them',
        'ro' => 'Arată-le',
    ],
    'travel_core.dest_fold_hide' => [
        'en' => 'Fold the countries with nothing synced',
        'ro' => 'Ascunde țările fără nimic sincronizat',
    ],
    'travel_core.dest_page_first' => [
        'en' => 'First page',
        'ro' => 'Prima pagină',
    ],
    'travel_core.dest_page_prev' => [
        'en' => 'Previous page',
        'ro' => 'Pagina anterioară',
    ],
    'travel_core.dest_page_next' => [
        'en' => 'Next page',
        'ro' => 'Pagina următoare',
    ],
    'travel_core.dest_page_last' => [
        'en' => 'Last page',
        'ro' => 'Ultima pagină',
    ],
    'travel_core.dest_summary_title' => [
        'en' => 'Whitelist summary',
        'ro' => 'Rezumatul listei',
    ],
    'travel_core.dest_save' => [
        'en' => 'Save whitelist',
        'ro' => 'Salvează lista',
    ],
    'travel_core.dest_undo' => [
        'en' => 'Undo changes',
        'ro' => 'Anulează modificările',
    ],
    'travel_core.dest_undo_short' => [
        'en' => 'Undo',
        'ro' => 'Anulează',
    ],
    'travel_core.dest_outside_label' => [
        'en' => 'Live products outside the whitelist',
        'ro' => 'Produse active în afara listei',
    ],
    'travel_core.dest_outside_button' => [
        'en' => 'Disable products outside the whitelist…',
        'ro' => 'Dezactivează produsele din afara listei…',
    ],
    'travel_core.dest_outside_confirm' => [
        'en' => 'These [n] live products are outside the saved whitelist. Disabling hides them from the store; they are not deleted and can be enabled again.',
        'ro' => 'Aceste [n] produse active sunt în afara listei salvate. Dezactivarea le ascunde din magazin; nu sunt șterse și pot fi reactivate.',
    ],
    'travel_core.dest_n_products' => [
        'en' => '[n] products',
        'ro' => '[n] produse',
    ],
    'travel_core.dest_outside_do' => [
        'en' => 'Disable [n] products',
        'ro' => 'Dezactivează [n] produse',
    ],
    'travel_core.dest_outside_note' => [
        'en' => 'Saving never changes existing products. Use the button above to disable them on purpose.',
        'ro' => 'Salvarea nu modifică niciodată produsele existente. Folosiți butonul de mai sus pentru a le dezactiva intenționat.',
    ],
    'travel_core.dest_badge_new' => [
        'en' => 'NEW',
        'ro' => 'NOU',
    ],
    'travel_core.dest_badge_new_n' => [
        'en' => '[n] new',
        'ro' => '[n] noi',
    ],
    'travel_core.dest_mode_legend' => [
        'en' => 'What we sell in [country]',
        'ro' => 'Ce vindem în [country]',
    ],
    'travel_core.dest_select_shown' => [
        'en' => 'Select shown',
        'ro' => 'Bifează cele afișate',
    ],
    'travel_core.dest_clear_shown' => [
        'en' => 'Clear shown',
        'ro' => 'Debifează cele afișate',
    ],
    'travel_core.dest_chips_label' => [
        'en' => 'Show',
        'ro' => 'Afișează',
    ],
    'travel_core.dest_chip_all' => [
        'en' => 'All',
        'ro' => 'Toate',
    ],
    'travel_core.dest_chip_sold' => [
        'en' => 'Sold',
        'ro' => 'Vândute',
    ],
    'travel_core.dest_chip_unsold' => [
        'en' => 'Not sold',
        'ro' => 'Nevândute',
    ],
    'travel_core.dest_chip_new' => [
        'en' => 'New',
        'ro' => 'Noi',
    ],
    'travel_core.dest_sort' => [
        'en' => 'Sort',
        'ro' => 'Sortare',
    ],
    'travel_core.dest_expand' => [
        'en' => 'Expand all',
        'ro' => 'Deschide tot',
    ],
    'travel_core.dest_collapse' => [
        'en' => 'Collapse all',
        'ro' => 'Închide tot',
    ],
    'travel_core.dest_fold_group' => [
        'en' => 'Show or hide the cities of [group]',
        'ro' => 'Arată sau ascunde orașele din [group]',
    ],
    'travel_core.dest_not_saved' => [
        'en' => 'Not saved',
        'ro' => 'Nesalvat',
    ],
    'travel_core.dest_live_title' => [
        'en' => 'Live products',
        'ro' => 'Produse active',
    ],
    'travel_core.dest_n_live' => [
        'en' => '[n] live',
        'ro' => '[n] active',
    ],
    'travel_core.dest_no_item_match' => [
        'en' => 'Nothing here matches the filter.',
        'ro' => 'Nimic de aici nu se potrivește filtrului.',
    ],
    'travel_core.dest_none_sold' => [
        'en' => 'Choose at least one country to sell. Nothing was saved.',
        'ro' => 'Alegeți cel puțin o țară de vândut. Nu s-a salvat nimic.',
    ],
    'travel_core.dest_save_failed' => [
        'en' => 'The whitelist could not be saved. Nothing was changed.',
        'ro' => 'Lista nu a putut fi salvată. Nu s-a modificat nimic.',
    ],
    'travel_core.dest_disabled' => [
        'en' => '[n] products disabled.',
        'ro' => '[n] produse dezactivate.',
    ],
    'travel_core.dest_w_search' => [
        'en' => 'Search countries or destinations…',
        'ro' => 'Caută țări sau destinații…',
    ],
    'travel_core.dest_w_filter' => [
        'en' => 'Filter…',
        'ro' => 'Filtrează…',
    ],
    'travel_core.dest_w_item_type' => [
        'en' => 'Destination',
        'ro' => 'Destinație',
    ],
    'travel_core.dest_w_group_type' => [
        'en' => 'Region',
        'ro' => 'Regiune',
    ],
    'travel_core.dest_w_country_type' => [
        'en' => 'Country',
        'ro' => 'Țară',
    ],
    'travel_core.dest_w_gone' => [
        'en' => 'not in feed',
        'ro' => 'nu mai e în feed',
    ],
    'travel_core.dest_w_pending' => [
        'en' => '[n] change not saved|[n] changes not saved',
        'ro' => '[n] modificare nesalvată|[n] modificări nesalvate|[n] de modificări nesalvate',
    ],
    'travel_core.dest_w_no_pending' => [
        'en' => 'All changes saved',
        'ro' => 'Toate modificările sunt salvate',
    ],
    'travel_core.dest_w_badge_all' => [
        'en' => 'ALL',
        'ro' => 'TOATE',
    ],
    'travel_core.dest_w_group_whole' => [
        'en' => 'WHOLE REGION',
        'ro' => 'TOATĂ REGIUNEA',
    ],
    'travel_core.dest_w_group_some' => [
        'en' => '[sold] of [total]',
        'ro' => '[sold] din [total]',
    ],
    'travel_core.dest_w_group_none' => [
        'en' => 'none',
        'ro' => 'niciunul',
    ],
    'travel_core.dest_w_sold' => [
        'en' => 'sold',
        'ro' => 'vândut',
    ],
    'travel_core.dest_w_not_sold' => [
        'en' => 'not sold',
        'ro' => 'nevândut',
    ],
    'travel_core.dest_w_no_match' => [
        'en' => 'No country or destination matches.',
        'ro' => 'Nicio țară sau destinație nu se potrivește.',
    ],
    'travel_core.dest_w_more' => [
        'en' => 'Show [n] more',
        'ro' => 'Arată încă [n]',
    ],
    'travel_core.dest_w_showing' => [
        'en' => 'Showing [shown] of [total]',
        'ro' => 'Se afișează [shown] din [total]',
    ],
    'travel_core.dest_w_visible' => [
        'en' => '[shown] / [total] countries',
        'ro' => '[shown] / [total] țări',
    ],
    'travel_core.dest_w_fold' => [
        'en' => '[n] more country has nothing synced and is not sold.|[n] more countries have nothing synced and are not sold.',
        'ro' => 'Încă [n] țară nu are nimic sincronizat și nu este vândută.|Încă [n] țări nu au nimic sincronizat și nu sunt vândute.|Încă [n] de țări nu au nimic sincronizat și nu sunt vândute.',
    ],
    'travel_core.dest_w_loading' => [
        'en' => 'Loading…',
        'ro' => 'Se încarcă…',
    ],
    'travel_core.dest_w_load_failed' => [
        'en' => 'This country could not be loaded. Close it and open it again to retry.',
        'ro' => 'Țara nu a putut fi încărcată. Închideți-o și deschideți-o din nou.',
    ],
    'travel_core.dest_card_col_country' => [
        'en' => 'Country',
        'ro' => 'Țară',
    ],
    'travel_core.dest_card_col_sell' => [
        'en' => 'What we sell',
        'ro' => 'Ce vindem',
    ],
    'travel_core.dest_card_col_review' => [
        'en' => 'To review',
        'ro' => 'De verificat',
    ],
    'travel_core.dest_card_edit' => [
        'en' => 'Edit destinations →',
        'ro' => 'Editează destinațiile →',
    ],
    'travel_core.dest_card_off' => [
        'en' => '[n] more countries are not sold.',
        'ro' => 'Încă [n] țări nu sunt vândute.',
    ],
    'travel_core.dest_card_none' => [
        'en' => 'No country is sold.',
        'ro' => 'Nicio țară nu este vândută.',
    ],
    'travel_core.dest_card_review' => [
        'en' => 'Review destinations',
        'ro' => 'Verifică destinațiile',
    ],

    // Cart / checkout booking card (components/cart_booking_details.tpl,
    // ViewModels/CartBookingCardFactory).
    'travel_core.price_per_night' => [
        'en' => '[price] / night',
        'ro' => '[price] / noapte',
    ],
    'travel_core.edit_guests' => [
        'en' => 'Edit guests',
        'ro' => 'Modifică turiștii',
    ],
    'travel_core.lead_guest' => [
        'en' => 'Lead guest',
        'ro' => 'Titular rezervare',
    ],
    'travel_core.guest_n' => [
        'en' => 'Guest [n]',
        'ro' => 'Turist [n]',
    ],
    'travel_core.how_you_pay' => [
        'en' => 'How you pay',
        'ro' => 'Cum plătiți',
    ],
    'travel_core.split_today' => [
        'en' => 'Today',
        'ro' => 'Astăzi',
    ],
    'travel_core.cancel_then_pay' => [
        'en' => 'After that, cancelling costs [amount]',
        'ro' => 'După aceea, anularea costă [amount]',
    ],
    'travel_core.cancel_now_costs' => [
        'en' => 'Cancelling now costs [amount]',
        'ro' => 'Anularea acum costă [amount]',
    ],
    'travel_core.cancel_now_full' => [
        'en' => 'Cancelling now costs the full price',
        'ro' => 'Anularea acum costă prețul integral',
    ],
    // Stay summary block at the top of the checkout (blocks/stay_summary.tpl).
    // block_<type> is CS-Cart's Block Manager display name, hence no prefix.
    'block_travel_stay_summary' => [
        'en' => 'Travel: stay summary (checkout, phones)',
        'ro' => 'Travel: rezumat sejur (checkout, telefon)',
    ],
    // Template name in the block's Template dropdown (stay_summary.tpl line 1).
    'tmpl_travel_stay_summary' => [
        'en' => 'Stay summary (collapsible bar)',
        'ro' => 'Rezumat sejur (bară pliabilă)',
    ],
    'travel_core.stay_details' => [
        'en' => 'Details',
        'ro' => 'Detalii',
    ],
    'travel_core.stay_hide' => [
        'en' => 'Hide',
        'ro' => 'Ascunde',
    ],
    'travel_core.obc_departure' => [
        'en' => 'Departure',
        'ro' => 'Plecare',
    ],
    'travel_core.obc_return' => [
        'en' => 'Return',
        'ro' => 'Întoarcere',
    ],
    'travel_core.obc_trip' => [
        'en' => 'Trip',
        'ro' => 'Circuit',
    ],
    'travel_core.obc_stay' => [
        'en' => 'Stay',
        'ro' => 'Sejur',
    ],
    'travel_core.obc_n_days' => [
        'en' => '[n] day|[n] days',
        'ro' => '[n] zi|[n] zile|[n] de zile',
    ],
    'travel_core.obc_kind_circuit' => [
        'en' => 'Circuit',
        'ro' => 'Circuit',
    ],
    'travel_core.obc_kind_package' => [
        'en' => 'Package',
        'ro' => 'Pachet',
    ],
    'travel_core.obc_kind_flight_hotel' => [
        'en' => 'Flight + hotel',
        'ro' => 'Avion + hotel',
    ],
    'travel_core.obc_kind_bus_hotel' => [
        'en' => 'Bus + hotel',
        'ro' => 'Autocar + hotel',
    ],
    'travel_core.obc_status_pending' => [
        'en' => 'Awaiting confirmation',
        'ro' => 'În așteptarea confirmării',
    ],
    'travel_core.obc_status_confirmed' => [
        'en' => 'Confirmed',
        'ro' => 'Confirmată',
    ],
    'travel_core.obc_status_completed' => [
        'en' => 'Completed',
        'ro' => 'Finalizată',
    ],
    'travel_core.obc_status_cancelled' => [
        'en' => 'Cancelled',
        'ro' => 'Anulată',
    ],
    'travel_core.obc_status_failed' => [
        'en' => 'Failed',
        'ro' => 'Eșuată',
    ],
    'travel_core.obc_status_ask' => [
        'en' => 'On request',
        'ro' => 'La cerere',
    ],
    'travel_core.obc_status_waiting' => [
        'en' => 'Waiting list',
        'ro' => 'Listă de așteptare',
    ],
    'travel_core.obc_status_not_sent' => [
        'en' => 'Not sent',
        'ro' => 'Netrimisă',
    ],
    'travel_core.obc_ref' => [
        'en' => 'Ref',
        'ro' => 'Ref.',
    ],
    'travel_core.obc_our_ref' => [
        'en' => 'Our ref',
        'ro' => 'Ref. noastră',
    ],
    'travel_core.obc_no_ref' => [
        'en' => 'No supplier reference',
        'ro' => 'Fără referință de la furnizor',
    ],
    'travel_core.obc_copy' => [
        'en' => 'Copy',
        'ro' => 'Copiază',
    ],
    'travel_core.obc_copied' => [
        'en' => 'Copied',
        'ro' => 'Copiat',
    ],
    'travel_core.obc_copy_ref' => [
        'en' => 'Copy the supplier reference',
        'ro' => 'Copiază referința furnizorului',
    ],
    'travel_core.obc_booking_n' => [
        'en' => 'Booking #[id]',
        'ro' => 'Rezervarea #[id]',
    ],
    'travel_core.obc_open_booking' => [
        'en' => 'Open booking',
        'ro' => 'Deschide rezervarea',
    ],
    'travel_core.obc_failed_title' => [
        'en' => '[provider] did not confirm this booking',
        'ro' => '[provider] nu a confirmat această rezervare',
    ],
    'travel_core.obc_failed_text' => [
        'en' => 'Nothing is reserved at the supplier yet.',
        'ro' => 'Deocamdată nu este nimic rezervat la furnizor.',
    ],
    'travel_core.obc_not_sent_title' => [
        'en' => 'Not sent to [provider] yet',
        'ro' => 'Netrimisă încă la [provider]',
    ],
    'travel_core.obc_not_sent_text' => [
        'en' => 'The booking never reached the supplier, so nothing is reserved yet.',
        'ro' => 'Rezervarea nu a ajuns la furnizor, deci deocamdată nu este nimic rezervat.',
    ],
    'travel_core.obc_supplier_answer' => [
        'en' => 'Supplier answer',
        'ro' => 'Răspunsul furnizorului',
    ],
    'travel_core.obc_supplier_note' => [
        'en' => 'Supplier note',
        'ro' => 'Notă furnizor',
    ],
    'travel_core.obc_transport' => [
        'en' => 'Transport',
        'ro' => 'Transport',
    ],
    'travel_core.obc_transport_flight' => [
        'en' => 'Flight',
        'ro' => 'Avion',
    ],
    'travel_core.obc_transport_bus' => [
        'en' => 'Bus',
        'ro' => 'Autocar',
    ],
    'travel_core.obc_from_city' => [
        'en' => 'from [city]',
        'ro' => 'din [city]',
    ],
    'travel_core.obc_extras' => [
        'en' => 'Included',
        'ro' => 'Inclus',
    ],
    'travel_core.obc_show_schedule' => [
        'en' => 'Show schedule',
        'ro' => 'Arată eșalonarea',
    ],
    'travel_core.obc_hide_schedule' => [
        'en' => 'Hide schedule',
        'ro' => 'Ascunde eșalonarea',
    ],
    'travel_core.obc_from_date' => [
        'en' => 'from [date]',
        'ro' => 'din [date]',
    ],
    'travel_core.obc_payment' => [
        'en' => 'Payment',
        'ro' => 'Plată',
    ],
    'travel_core.obc_full_stay' => [
        'en' => 'Full stay',
        'ro' => 'Sejur complet',
    ],
    'travel_core.obc_deposit_paid' => [
        'en' => 'Deposit paid',
        'ro' => 'Avans plătit',
    ],
    'travel_core.obc_balance_due' => [
        'en' => 'Balance · due [date]',
        'ro' => 'Rest de plată · scadent [date]',
    ],
    'travel_core.obc_balance_open' => [
        'en' => 'Open',
        'ro' => 'De plată',
    ],
    'travel_core.obc_balance_overdue' => [
        'en' => 'Overdue',
        'ro' => 'Termen depășit',
    ],
    'travel_core.obc_balance_paid' => [
        'en' => 'Paid',
        'ro' => 'Plătit',
    ],
    'travel_core.obc_balance_cancelled' => [
        'en' => 'Cancelled',
        'ro' => 'Anulat',
    ],
    'travel_core.obc_copy_pay_link' => [
        'en' => 'Copy balance pay link',
        'ro' => 'Copiază linkul de plată a restului',
    ],
    'travel_core.obc_reminders' => [
        'en' => '[n] reminder sent|[n] reminders sent',
        'ro' => '[n] reamintire trimisă|[n] reamintiri trimise|[n] de reamintiri trimise',
    ],
    'travel_core.obc_supplier_price' => [
        'en' => 'Supplier price',
        'ro' => 'Preț furnizor',
    ],
    'travel_core.obc_booked_at' => [
        'en' => 'Added to cart [date]',
        'ro' => 'Adăugat în coș [date]',
    ],
    'travel_core.obc_linked_at' => [
        'en' => 'Linked to order [date]',
        'ro' => 'Asociat comenzii [date]',
    ],
    'travel_core.obc_on_booking' => [
        'en' => 'on booking',
        'ro' => 'la rezervare',
    ],
    'travel_core.obc_updated_at' => [
        'en' => 'Updated [date]',
        'ro' => 'Actualizat [date]',
    ],
    'travel_core.obc_your_booking' => [
        'en' => 'Your booking',
        'ro' => 'Rezervarea ta',
    ],
    'travel_core.availability_mode_off' => [
        'en' => 'Off',
        'ro' => 'Oprit',
    ],
    'travel_core.availability_mode_report' => [
        'en' => 'Report only',
        'ro' => 'Doar raport',
    ],
    'travel_core.availability_mode_automatic' => [
        'en' => 'Automatic',
        'ro' => 'Automat',
    ],
    'travel_core.availability_state_bookable' => [
        'en' => 'Bookable',
        'ro' => 'Rezervabil',
    ],
    'travel_core.availability_state_between_seasons' => [
        'en' => 'Between seasons',
        'ro' => 'Între sezoane',
    ],
    'travel_core.availability_state_not_offered' => [
        'en' => 'Not offered',
        'ro' => 'Neoferit',
    ],
    'travel_core.availability_state_dormant' => [
        'en' => 'Dormant',
        'ro' => 'Inactiv',
    ],
    'travel_core.availability_state_left_feed' => [
        'en' => 'Left the supplier\'s list',
        'ro' => 'Ieșit din lista furnizorului',
    ],
    'travel_core.availability_state_closed' => [
        'en' => 'Closed',
        'ro' => 'Închis',
    ],
    'travel_core.availability_state_no_data' => [
        'en' => 'No data yet',
        'ro' => 'Fără date încă',
    ],
    'travel_core.availability_state_bookable_hint' => [
        'en' => 'An offer was seen in the last 8 days, or its destination sells and its last offer is under 14 days old.',
        'ro' => 'S-a văzut o ofertă în ultimele 8 zile, sau destinația se vinde și ultima ofertă a hotelului are sub 14 zile.',
    ],
    'travel_core.availability_state_between_seasons_hint' => [
        'en' => 'No offer now, but it had offers, prices or bookings in the last 13 months, or has prices for a future date. Normal outside the season.',
        'ro' => 'Fără ofertă acum, dar a avut oferte, prețuri sau rezervări în ultimele 13 luni, ori are prețuri pentru o dată viitoare. Normal în afara sezonului.',
    ],
    'travel_core.availability_state_not_offered_hint' => [
        'en' => 'Its destination sells (at least 25% of 5 or more checked hotels had offers), but this hotel had none for 14 days.',
        'ro' => 'Destinația se vinde (cel puțin 25% din minimum 5 hoteluri verificate au avut oferte), dar acest hotel nu a avut niciuna de 14 zile.',
    ],
    'travel_core.availability_state_dormant_hint' => [
        'en' => 'No offer, price or booked stay for [months] months, although the supplier still lists it.',
        'ro' => 'Nicio ofertă, niciun preț și niciun sejur rezervat de [months] luni, deși furnizorul încă îl listează.',
    ],
    'travel_core.availability_state_left_feed_hint' => [
        'en' => 'Missing from the supplier\'s complete hotel list 3 times in a row.',
        'ro' => 'Lipsește de 3 ori la rând din lista completă de hoteluri a furnizorului.',
    ],
    'travel_core.availability_state_closed_hint' => [
        'en' => 'An admin marked it closed.',
        'ro' => 'Un administrator l-a marcat ca închis.',
    ],
    'travel_core.availability_state_no_data_hint' => [
        'en' => 'Nothing recorded for it yet.',
        'ro' => 'Nimic înregistrat încă pentru el.',
    ],
    'travel_core.availability_reason_offer_seen' => [
        'en' => 'Offer seen in the last 8 days',
        'ro' => 'Ofertă văzută în ultimele 8 zile',
    ],
    'travel_core.availability_reason_offer_recent' => [
        'en' => 'Destination sells; last offer under 14 days old',
        'ro' => 'Destinația se vinde; ultima ofertă are sub 14 zile',
    ],
    'travel_core.availability_reason_peers_selling' => [
        'en' => 'Destination sells; this hotel has no offer',
        'ro' => 'Destinația se vinde; hotelul nu are ofertă',
    ],
    'travel_core.availability_reason_season_memory' => [
        'en' => 'Offers, prices or bookings in the last 13 months',
        'ro' => 'Oferte, prețuri sau rezervări în ultimele 13 luni',
    ],
    'travel_core.availability_reason_no_availability' => [
        'en' => 'No offer, price or booking for a long time',
        'ro' => 'Fără ofertă, preț sau rezervare de mult timp',
    ],
    'travel_core.availability_reason_left_feed' => [
        'en' => 'Missing from the hotel list',
        'ro' => 'Lipsește din lista de hoteluri',
    ],
    'travel_core.availability_reason_override_closed' => [
        'en' => 'Marked closed by an admin',
        'ro' => 'Marcat închis de un administrator',
    ],
    'travel_core.availability_reason_no_evidence' => [
        'en' => 'Nothing recorded yet',
        'ro' => 'Nimic înregistrat încă',
    ],
    'travel_core.availability_mail_intro' => [
        'en' => 'The weekly hotel availability review is done. Report only: no product was changed.',
        'ro' => 'Revizuirea săptămânală a disponibilității hotelurilor s-a încheiat. Doar raport: niciun produs nu a fost modificat.',
    ],
    'travel_core.availability_mail_first' => [
        'en' => '[n] hotels classified for the first time.',
        'ro' => '[n] hoteluri clasificate pentru prima dată.',
    ],
    'travel_core.availability_mail_hidden' => [
        'en' => 'Hidden by the availability rules: [n]',
        'ro' => 'Ascunse de regulile de disponibilitate: [n]',
    ],
    'travel_core.availability_mail_shown' => [
        'en' => 'Shown again, their offers are back: [n]',
        'ro' => 'Reafișate, ofertele lor au revenit: [n]',
    ],
    'travel_core.availability_mail_released' => [
        'en' => 'Changed by hand after the rules hid them, now left as you set them: [n]',
        'ro' => 'Modificate manual după ce regulile le-au ascuns, lăsate cum le-ați setat: [n]',
    ],
    'travel_core.availability_mail_braked' => [
        'en' => 'Not hidden: [n] hotels would have been hidden at once, more than one run may hide. Check them on the Hotel availability page and confirm there.',
        'ro' => 'Neascunse: [n] hoteluri ar fi fost ascunse deodată, mai multe decât poate ascunde o rulare. Verificați-le în pagina Disponibilitate hoteluri și confirmați de acolo.',
    ],
    'travel_core.availability_mail_would_hide' => [
        'en' => 'Would be hidden in Automatic mode: [n]',
        'ro' => 'S-ar ascunde în modul Automat: [n]',
    ],
    'travel_core.availability_mail_subject_gate' => [
        'en' => 'Hotel availability: [n] hotels hidden, shown or held back',
        'ro' => 'Disponibilitate hoteluri: [n] hoteluri ascunse, reafișate sau reținute',
    ],
    'travel_core.availability_mail_changes' => [
        'en' => 'Changes',
        'ro' => 'Schimbări',
    ],
    'travel_core.availability_mail_more' => [
        'en' => '...and [n] more on the page.',
        'ro' => '...și încă [n] pe pagină.',
    ],
    'travel_core.availability_mail_page' => [
        'en' => 'Every hotel: [url]',
        'ro' => 'Toate hotelurile: [url]',
    ],
    'travel_core.availability_mail_subject' => [
        'en' => 'Hotel availability: [changed] changes this week',
        'ro' => 'Disponibilitate hoteluri: [changed] schimbări săptămâna aceasta',
    ],
    'travel_core.hotel_availability' => [
        'en' => 'Hotel availability',
        'ro' => 'Disponibilitate hoteluri',
    ],
    'travel_core.availability_page_intro' => [
        'en' => 'Each supplier hotel\'s state from the weekly review, and its product. In Report only nothing here hides or changes a product; in Automatic mode the rules hide and show products, and your decision on a hotel wins.',
        'ro' => 'Starea fiecărui hotel al furnizorilor, din revizuirea săptămânală, și produsul lui. În modul Doar raport nimic de aici nu ascunde și nu modifică produse; în modul Automat regulile ascund și afișează produse, iar decizia dvs. pentru un hotel are prioritate.',
    ],
    'travel_core.availability_gate_filter' => [
        'en' => 'Product',
        'ro' => 'Produs',
    ],
    'travel_core.availability_gate_would_hide' => [
        'en' => 'Would be hidden',
        'ro' => 'S-ar ascunde',
    ],
    'travel_core.availability_gate_hidden' => [
        'en' => 'Hidden by the rules',
        'ro' => 'Ascuns de reguli',
    ],
    'travel_core.availability_gate_released' => [
        'en' => 'Left as you set it',
        'ro' => 'Lăsat cum l-ați setat',
    ],
    'travel_core.availability_gate_override' => [
        'en' => 'With your decision',
        'ro' => 'Cu decizia dvs.',
    ],
    'travel_core.availability_gate_next_review' => [
        'en' => 'Hidden at the next review',
        'ro' => 'Se ascunde la următoarea verificare',
    ],
    'travel_core.availability_product' => [
        'en' => 'Product',
        'ro' => 'Produs',
    ],
    'travel_core.availability_tile_hidden' => [
        'en' => 'Hidden by the rules: [n]',
        'ro' => 'Ascunse de reguli: [n]',
    ],
    'travel_core.availability_tile_would_hide' => [
        'en' => 'Would be hidden in Automatic mode: [n]',
        'ro' => 'S-ar ascunde în modul Automat: [n]',
    ],
    'travel_core.availability_tile_released' => [
        'en' => 'Left as you set them: [n]',
        'ro' => 'Lăsate cum le-ați setat: [n]',
    ],
    'travel_core.availability_tile_override' => [
        'en' => 'Your decisions: [n]',
        'ro' => 'Deciziile dvs.: [n]',
    ],
    'travel_core.availability_braked' => [
        'en' => 'The last review would have hidden [n] hotels at once, more than one run may hide (over [min], or [percent]% of the visible hotels), so it hid none.',
        'ro' => 'Ultima verificare ar fi ascuns [n] hoteluri deodată, mai multe decât poate ascunde o rulare (peste [min] sau [percent]% din hotelurile vizibile), așa că nu a ascuns niciunul.',
    ],
    'travel_core.availability_braked_check' => [
        'en' => 'Check the list',
        'ro' => 'Verificați lista',
    ],
    'travel_core.availability_hide_now' => [
        'en' => 'Hide these [n] hotels now',
        'ro' => 'Ascunde acum aceste [n] hoteluri',
    ],
    'travel_core.availability_gate_applied' => [
        'en' => '[hidden] hotels hidden, [shown] shown again.',
        'ro' => '[hidden] hoteluri ascunse, [shown] reafișate.',
    ],
    'travel_core.availability_gate_not_automatic' => [
        'en' => 'This supplier is not in Automatic mode: nothing was hidden.',
        'ro' => 'Acest furnizor nu este în modul Automat: nu s-a ascuns nimic.',
    ],
    'travel_core.availability_override_label' => [
        'en' => 'Your decision for [hotel]',
        'ro' => 'Decizia dvs. pentru [hotel]',
    ],
    'travel_core.availability_override_none' => [
        'en' => 'The rules decide',
        'ro' => 'Decid regulile',
    ],
    'travel_core.availability_override_keep_visible' => [
        'en' => 'Keep visible',
        'ro' => 'Păstrează vizibil',
    ],
    'travel_core.availability_override_keep_hidden' => [
        'en' => 'Keep hidden',
        'ro' => 'Păstrează ascuns',
    ],
    'travel_core.availability_override_closed' => [
        'en' => 'Closed',
        'ro' => 'Închis',
    ],
    'travel_core.availability_override_note' => [
        'en' => 'Note (optional)',
        'ro' => 'Notă (opțional)',
    ],
    'travel_core.availability_override_saved' => [
        'en' => 'Your decision for [hotel] is saved.',
        'ro' => 'Decizia dvs. pentru [hotel] a fost salvată.',
    ],
    'travel_core.availability_override_hidden' => [
        'en' => 'The product is hidden now.',
        'ro' => 'Produsul este ascuns acum.',
    ],
    'travel_core.availability_override_shown' => [
        'en' => 'The product is visible again.',
        'ro' => 'Produsul este din nou vizibil.',
    ],
    'travel_core.availability_override_report' => [
        'en' => 'It applies once this supplier is in Automatic mode.',
        'ro' => 'Se aplică după ce acest furnizor trece în modul Automat.',
    ],
    'travel_core.availability_gate_propose_closed' => [
        'en' => 'Proposed to close',
        'ro' => 'Propuse pentru închidere',
    ],
    'travel_core.availability_tile_propose_closed' => [
        'en' => 'Proposed to close: [n]',
        'ro' => 'Propuse pentru închidere: [n]',
    ],
    'travel_core.availability_propose_closed' => [
        'en' => 'Gone from the supplier\'s list for [months] months: proposed to close.',
        'ro' => 'Lipsește din lista furnizorului de [months] luni: propus pentru închidere.',
    ],
    'travel_core.availability_mail_propose_closed' => [
        'en' => 'Gone from the supplier\'s list for 6 months, proposed to close: [n]',
        'ro' => 'Lipsesc din lista furnizorului de 6 luni, propuse pentru închidere: [n]',
    ],
    'travel_core.availability_redirect_resort' => [
        'en' => 'its resort page',
        'ro' => 'pagina stațiunii',
    ],
    'travel_core.availability_redirect_active' => [
        'en' => 'Its page redirects (301) to [target].',
        'ro' => 'Pagina lui redirecționează (301) către [target].',
    ],
    'travel_core.availability_redirect_scheduled' => [
        'en' => 'Its page redirects (301) to [target] from [date].',
        'ro' => 'Pagina lui redirecționează (301) către [target] din [date].',
    ],
    'travel_core.availability_redirect_report' => [
        'en' => 'Its page redirects to [target] from [date], once this supplier is in Automatic mode.',
        'ro' => 'Pagina lui redirecționează către [target] din [date], după ce acest furnizor trece în modul Automat.',
    ],
    'travel_core.availability_redirect_waits_not_hidden' => [
        'en' => 'The redirect waits: the product is not hidden.',
        'ro' => 'Redirecționarea așteaptă: produsul nu este ascuns.',
    ],
    'travel_core.availability_redirect_waits_bookings' => [
        'en' => 'The redirect waits: a stay booked there is not over yet.',
        'ro' => 'Redirecționarea așteaptă: un sejur rezervat acolo nu s-a încheiat încă.',
    ],
    'travel_core.availability_redirect_waits_balance' => [
        'en' => 'The redirect waits: a balance for it is still to be paid.',
        'ro' => 'Redirecționarea așteaptă: un rest de plată pentru el nu este achitat încă.',
    ],
    'travel_core.availability_redirect_waits_no_target' => [
        'en' => 'The redirect waits: there is no active page to send it to (resort page or product).',
        'ro' => 'Redirecționarea așteaptă: nu există o pagină activă spre care să trimită (pagina stațiunii sau un produs).',
    ],
    'travel_core.availability_redirect_target' => [
        'en' => 'Product code (empty: the resort page)',
        'ro' => 'Cod produs (gol: pagina stațiunii)',
    ],
    'travel_core.availability_redirect_from_label' => [
        'en' => 'Redirect from',
        'ro' => 'Redirecționează din',
    ],
    'travel_core.availability_redirect_saved' => [
        'en' => 'The redirect for [hotel] is saved.',
        'ro' => 'Redirecționarea pentru [hotel] a fost salvată.',
    ],
    'travel_core.availability_redirect_unknown' => [
        'en' => 'The hotel was not found.',
        'ro' => 'Hotelul nu a fost găsit.',
    ],
    'travel_core.availability_redirect_not_closed' => [
        'en' => 'Mark the hotel closed first.',
        'ro' => 'Marcați mai întâi hotelul ca închis.',
    ],
    'travel_core.availability_redirect_bad_target' => [
        'en' => 'No product has that code, or it is this hotel or another closed one.',
        'ro' => 'Niciun produs nu are acest cod, sau este chiar acest hotel ori alt hotel închis.',
    ],
    'travel_core.availability_redirect_bad_date' => [
        'en' => 'The date is not valid.',
        'ro' => 'Data nu este validă.',
    ],
    'travel_core.availability_sort_demand' => [
        'en' => 'Most wanted',
        'ro' => 'Cele mai căutate',
    ],
    'travel_core.availability_demand' => [
        'en' => 'Page views: [views] · waiting to be notified: [waiting] · requests in 12 months: [requests]',
        'ro' => 'Vizualizări: [views] · așteaptă anunțul: [waiting] · cereri în 12 luni: [requests]',
    ],
    'travel_core.availability_purchasing_list' => [
        'en' => 'Purchasing list (CSV)',
        'ro' => 'Listă de achiziții (CSV)',
    ],
    'travel_core.availability_purchasing_list_hint' => [
        'en' => 'The hotels this supplier does not offer while their resort sells, most wanted first: for the account manager, to ask for allotment or a contract.',
        'ro' => 'Hotelurile pe care acest furnizor nu le oferă deși stațiunea lor se vinde, cele mai căutate primele: pentru managerul de cont, ca să ceară alocare sau contract.',
    ],
    'travel_core.availability_override_failed' => [
        'en' => 'The decision could not be saved: the hotel was not found.',
        'ro' => 'Decizia nu a putut fi salvată: hotelul nu a fost găsit.',
    ],
    'travel_core.availability_state' => [
        'en' => 'State',
        'ro' => 'Stare',
    ],
    'travel_core.availability_reason' => [
        'en' => 'Why',
        'ro' => 'Motiv',
    ],
    'travel_core.availability_since' => [
        'en' => 'since [date]',
        'ro' => 'din [date]',
    ],
    'travel_core.availability_next_season' => [
        'en' => 'Next season published',
        'ro' => 'Sezonul următor publicat',
    ],
    'travel_core.availability_last_offer' => [
        'en' => 'Last offer seen',
        'ro' => 'Ultima ofertă văzută',
    ],
    'travel_core.availability_for_stay' => [
        'en' => 'stay on [date]',
        'ro' => 'sejur pe [date]',
    ],
    'travel_core.availability_never' => [
        'en' => 'never',
        'ro' => 'niciodată',
    ],
    'travel_core.availability_prices' => [
        'en' => 'Prices published',
        'ro' => 'Prețuri publicate',
    ],
    'travel_core.availability_none_published' => [
        'en' => 'none',
        'ro' => 'fără',
    ],
    'travel_core.availability_last_priced' => [
        'en' => 'last priced date [date]',
        'ro' => 'ultima dată cu preț [date]',
    ],
    'travel_core.availability_last_booking' => [
        'en' => 'Last booked stay',
        'ro' => 'Ultimul sejur rezervat',
    ],
    'travel_core.availability_hotel_list' => [
        'en' => 'In hotel list',
        'ro' => 'În lista de hoteluri',
    ],
    'travel_core.availability_missed_lists' => [
        'en' => 'missing from [n] lists',
        'ro' => 'lipsește din [n] liste',
    ],
    'travel_core.availability_no_product' => [
        'en' => 'no product',
        'ro' => 'fără produs',
    ],
    'travel_core.availability_no_offer_for' => [
        'en' => 'No offer for',
        'ro' => 'Fără ofertă de',
    ],
    'travel_core.availability_months' => [
        'en' => '[n] months',
        'ro' => '[n] luni',
    ],
    'travel_core.availability_sort' => [
        'en' => 'Sort by',
        'ro' => 'Sortare',
    ],
    'travel_core.availability_sort_hotel' => [
        'en' => 'Hotel name',
        'ro' => 'Numele hotelului',
    ],
    'travel_core.availability_sort_offer' => [
        'en' => 'Longest without an offer',
        'ro' => 'Cel mai mult timp fără ofertă',
    ],
    'travel_core.availability_sort_changed' => [
        'en' => 'Latest state change',
        'ro' => 'Cea mai recentă schimbare de stare',
    ],
    'travel_core.availability_search_placeholder' => [
        'en' => 'Hotel, destination or id',
        'ro' => 'Hotel, destinație sau id',
    ],
    'travel_core.availability_export_csv' => [
        'en' => 'Export CSV',
        'ro' => 'Export CSV',
    ],
    'travel_core.availability_review_title' => [
        'en' => 'Weekly review',
        'ro' => 'Revizuirea săptămânală',
    ],
    'travel_core.availability_review_now' => [
        'en' => 'Review now',
        'ro' => 'Revizuiește acum',
    ],
    'travel_core.availability_last_review' => [
        'en' => 'Last review: [date]',
        'ro' => 'Ultima revizuire: [date]',
    ],
    'travel_core.availability_next_review' => [
        'en' => 'the next from [date]',
        'ro' => 'următoarea de la [date]',
    ],
    'travel_core.availability_no_review_yet' => [
        'en' => 'No review yet. The first runs with Travel Core\'s next daily cron, or press Review now.',
        'ro' => 'Nicio revizuire încă. Prima rulează cu următorul cron zilnic Travel Core, sau apăsați Revizuiește acum.',
    ],
    'travel_core.availability_review_done' => [
        'en' => 'Review done: [hotels] hotels classified, [changed] state changes.',
        'ro' => 'Revizuire încheiată: [hotels] hoteluri clasificate, [changed] schimbări de stare.',
    ],
    'travel_core.availability_review_busy' => [
        'en' => 'The review waits while [jobs] runs. Try again when it ends.',
        'ro' => 'Revizuirea așteaptă cât timp rulează [jobs]. Încercați din nou după ce se termină.',
    ],
    'travel_core.availability_review_none' => [
        'en' => 'No supplier records hotel availability yet.',
        'ro' => 'Niciun furnizor nu înregistrează încă disponibilitatea hotelurilor.',
    ],
    'travel_core.availability_review_failed' => [
        'en' => 'The review failed: [error]',
        'ro' => 'Revizuirea a eșuat: [error]',
    ],
    'travel_core.availability_no_records' => [
        'en' => 'No hotel records yet: the suppliers\' jobs fill them as they run.',
        'ro' => 'Nicio înregistrare încă: joburile furnizorilor le completează pe măsură ce rulează.',
    ],
    'travel_core.availability_no_hotels_supplier' => [
        'en' => 'No hotels recorded yet.',
        'ro' => 'Niciun hotel înregistrat încă.',
    ],
    'travel_core.availability_legend' => [
        'en' => 'What the states mean',
        'ro' => 'Ce înseamnă stările',
    ],
    'travel_core.availability_tools_desc' => [
        'en' => 'Weekly report of supplier hotels with no offers, between seasons or gone from the supplier\'s list. Report only.',
        'ro' => 'Raport săptămânal al hotelurilor furnizorilor fără oferte, între sezoane sau ieșite din lista furnizorului. Doar raport.',
    ],
    'travel_core.availability_open_page' => [
        'en' => 'Open the report',
        'ro' => 'Deschide raportul',
    ],
    'travel_core.availability_review_counts' => [
        'en' => '[hotels] hotels, [changed] state changes',
        'ro' => '[hotels] hoteluri, [changed] schimbări de stare',
    ],
    'travel_core.availability_mail_subject_first' => [
        'en' => 'Hotel availability: first review, [n] hotels',
        'ro' => 'Disponibilitate hoteluri: prima revizuire, [n] hoteluri',
    ],
    'travel_core.availability_card_intro' => [
        'en' => 'What [supplier]\'s jobs record, reviewed once a week',
        'ro' => 'Ce înregistrează joburile [supplier], revizuit o dată pe săptămână',
    ],
    'travel_core.availability_card_none' => [
        'en' => 'No hotel recorded yet: [supplier]\'s jobs add them as they run.',
        'ro' => 'Niciun hotel înregistrat încă: joburile [supplier] le adaugă pe măsură ce rulează.',
    ],
    'travel_core.availability_card_not_reviewed' => [
        'en' => 'Not reviewed yet: the review runs with Travel Core\'s next daily cron.',
        'ro' => 'Nerevizuit încă: revizuirea rulează cu următorul cron zilnic Travel Core.',
    ],
    // Hotel page "notify me" requests (docs/novoton-availability-gaps-plan.md §8):
    // the Availability Requests grid, and the one email when booking opens.
    'travel_core.request_type' => [
        'en' => 'Type',
        'ro' => 'Tip',
    ],
    'travel_core.request_type_alternatives' => [
        'en' => 'Alternatives',
        'ro' => 'Alternative',
    ],
    'travel_core.request_type_notify' => [
        'en' => 'Notify me',
        'ro' => 'Anunță-mă',
    ],
    'travel_core.notify_watch_prices' => [
        'en' => 'When prices appear',
        'ro' => 'Când apar prețurile',
    ],
    'travel_core.notify_watch_booking' => [
        'en' => 'When it can be booked',
        'ro' => 'Când se poate rezerva',
    ],
    'travel_core.notify_watch_return' => [
        'en' => 'If it returns',
        'ro' => 'Dacă revine',
    ],
    'travel_core.notify_address_removed' => [
        'en' => 'Address removed',
        'ro' => 'Adresă ștearsă',
    ],
    'travel_core.notify_mail_subject_booking' => [
        'en' => '[hotel] can be booked again',
        'ro' => '[hotel] se poate rezerva din nou',
    ],
    'travel_core.notify_mail_body_booking' => [
        'en' => 'Hello,

On [date] you asked us to let you know when [hotel] could be booked. It can now be booked on our site:
[link]

This is the only email about it: we have deleted your email address from this request.',
        'ro' => 'Bună ziua,

Pe [date] ne-ați rugat să vă anunțăm când se poate rezerva [hotel]. Acum se poate rezerva pe site-ul nostru:
[link]

Acesta este singurul e-mail pe acest subiect: am șters adresa dvs. de e-mail din această cerere.',
    ],
    'travel_core.notify_mail_subject_prices' => [
        'en' => 'Prices for [hotel] are out',
        'ro' => 'Au apărut prețurile pentru [hotel]',
    ],
    'travel_core.notify_mail_body_prices' => [
        'en' => 'Hello,

On [date] you asked us to let you know when prices for [hotel] were published. They are now on our site:
[link]

This is the only email about it: we have deleted your email address from this request.',
        'ro' => 'Bună ziua,

Pe [date] ne-ați rugat să vă anunțăm când se publică prețurile pentru [hotel]. Acum sunt pe site-ul nostru:
[link]

Acesta este singurul e-mail pe acest subiect: am șters adresa dvs. de e-mail din această cerere.',
    ],
    // The hotel page's availability panel (AvailabilityPanel, plan §7-8). [from] and
    // [to] are months, [date] a day, as the page formats them.
    'travel_core.availability_panel_between_seasons' => [
        'en' => 'Prices for the next season are not published yet.',
        'ro' => 'Prețurile pentru sezonul următor nu sunt publicate încă.',
    ],
    'travel_core.availability_panel_last_season' => [
        'en' => 'Last season: [from] – [to].',
        'ro' => 'Sezonul trecut: [from] – [to].',
    ],
    'travel_core.availability_panel_last_season_month' => [
        'en' => 'Last season: [month].',
        'ro' => 'Sezonul trecut: [month].',
    ],
    'travel_core.availability_panel_published_from' => [
        'en' => 'Prices are published for stays from [date].',
        'ro' => 'Prețurile sunt publicate pentru sejururi de la [date].',
    ],
    'travel_core.availability_panel_not_offered' => [
        'en' => 'Online booking for this hotel is not available at the moment.',
        'ro' => 'Rezervarea online pentru acest hotel nu este disponibilă momentan.',
    ],
    'travel_core.availability_panel_dormant' => [
        'en' => 'This hotel has had no offers for over a year.',
        'ro' => 'Acest hotel nu a avut oferte de peste un an.',
    ],
    'travel_core.availability_panel_unavailable' => [
        'en' => 'No longer available for booking.',
        'ro' => 'Nu mai este disponibil pentru rezervare.',
    ],
    'travel_core.availability_panel_similar' => [
        'en' => 'Similar hotels you can book now',
        'ro' => 'Hoteluri asemănătoare pe care le puteți rezerva acum',
    ],
    'travel_core.notify_me_prices' => [
        'en' => 'Notify me when prices appear',
        'ro' => 'Anunță-mă când apar prețurile',
    ],
    'travel_core.notify_me_booking' => [
        'en' => 'Notify me when it can be booked',
        'ro' => 'Anunță-mă când se poate rezerva',
    ],
    'travel_core.notify_me_return' => [
        'en' => 'Notify me if it returns',
        'ro' => 'Anunță-mă dacă revine',
    ],
    'travel_core.notify_email_placeholder' => [
        'en' => 'Your email address',
        'ro' => 'Adresa dvs. de e-mail',
    ],
    'travel_core.notify_consent' => [
        'en' => 'I agree to receive one email when booking opens for this hotel. My email address is used only for this and is deleted once the email is sent, or after 12 months at the latest.',
        'ro' => 'Sunt de acord să primesc un singur e-mail când se deschid rezervările pentru acest hotel. Adresa mea de e-mail este folosită doar în acest scop și este ștearsă după trimiterea e-mailului sau cel târziu după 12 luni.',
    ],
    'travel_core.notify_consent_privacy' => [
        'en' => 'See the Privacy Policy.',
        'ro' => 'Vezi Politica de confidențialitate.',
    ],
    'travel_core.notify_request_saved' => [
        'en' => 'Thank you. We will email you once, when booking opens for this hotel.',
        'ro' => 'Mulțumim. Vă vom trimite un singur e-mail, când se deschid rezervările pentru acest hotel.',
    ],
    'travel_core.notify_request_no_consent' => [
        'en' => 'Please tick the box to agree to the email.',
        'ro' => 'Bifați căsuța pentru a fi de acord cu e-mailul.',
    ],
    'travel_core.notify_request_unavailable' => [
        'en' => 'This hotel takes no "notify me" requests at the moment.',
        'ro' => 'Acest hotel nu primește cereri „Anunță-mă” momentan.',
    ],
    'travel_core.notify_submit' => [
        'en' => 'Notify me',
        'ro' => 'Anunță-mă',
    ],
    // Hotel page Design A (blocks/product_templates/travelcore_design_a.tpl).
    // BARE key by CS-Cart convention: the Appearance "Product detailed page
    // view" dropdown labels each blocks/product_templates/<file>.tpl with the
    // lang var named exactly after the file (no addon prefix).
    'travelcore_design_a' => [
        'en' => 'Travel Core · Design A',
        'ro' => 'Travel Core · Design A',
    ],
    // The title row's button and, before a search, the sticky header's
    // (a circuit keeps "Alege data plecării"). A phone shows the short word.
    'travel_core.pdpa_book_now' => [
        'en' => 'Book now',
        'ro' => 'Rezervă acum',
    ],
    'travel_core.pdpa_book_now_short' => [
        'en' => 'Book',
        'ro' => 'Rezervă',
    ],
    'travel_core.pdpa_show_map' => [
        'en' => 'Show on map',
        'ro' => 'Vezi pe hartă',
    ],
    'travel_core.pdpa_code' => [
        'en' => 'CODE: [code]',
        'ro' => 'COD: [code]',
    ],
    'travel_core.pdpa_from' => [
        'en' => 'from',
        'ro' => 'de la',
    ],
    'travel_core.pdpa_per_night' => [
        'en' => '/ night',
        'ro' => '/ noapte',
    ],
    'travel_core.pdpa_from_note' => [
        'en' => 'indicative price, 2 adults',
        'ro' => 'preț orientativ, 2 adulți',
    ],
    'travel_core.pdpa_open_photo' => [
        'en' => 'Open photo [n] of [total]',
        'ro' => 'Deschide fotografia [n] din [total]',
    ],
    'travel_core.pdpa_all_photos' => [
        'en' => 'All photos ([n])',
        'ro' => 'Toate fotografiile ([n])',
    ],
    // Sticky header, two lines (#40): line 1 once the hero has scrolled off,
    // line 2 (the product's tabs) once the page's own tab strip has passed.
    'travel_core.pdpa_sticky_label' => [
        'en' => 'Quick navigation',
        'ro' => 'Navigare rapidă',
    ],
    'travel_core.pdpa_back_to_top' => [
        'en' => 'back to the top',
        'ro' => 'înapoi sus',
    ],
    'travel_core.pdpa_show_map_new_tab' => [
        'en' => 'Show on map (opens in a new tab)',
        'ro' => 'Vezi pe hartă (se deschide într-o filă nouă)',
    ],
    'travel_core.pdpa_choose_room' => [
        'en' => 'Select a room',
        'ro' => 'Alege cameră',
    ],
    'travel_core.pdpa_add_favourite' => [
        'en' => 'Add to favourites',
        'ro' => 'Adaugă la favorite',
    ],
    'travel_core.pdpa_sections_label' => [
        'en' => 'Sections of the page',
        'ro' => 'Secțiunile paginii',
    ],
    // Design A search bar and calendar (React engine, design=a booking config).
    'travel_core.add_date' => [
        'en' => 'Add date',
        'ro' => 'Adaugă data',
    ],
    'travel_core.see_prices' => [
        'en' => 'See prices',
        'ro' => 'Vezi prețurile',
    ],
    'travel_core.clear_dates' => [
        'en' => 'Clear dates',
        'ro' => 'Șterge datele',
    ],
    'travel_core.change_guests' => [
        'en' => 'Change guests',
        'ro' => 'Schimbă turiștii',
    ],
    'travel_core.lowest_prices' => [
        'en' => 'Lowest prices',
        'ro' => 'Cele mai mici prețuri',
    ],
    'travel_core.nightly_prices_note' => [
        'en' => 'Indicative prices per night, for 2 adults.',
        'ro' => 'Prețuri orientative pe noapte, pentru 2 adulți.',
    ],
    // The calendar's published-price window (CalendarPriceWindow, plan §7.1);
    // the two %s are the first and last date, as the calendar writes them.
    'travel_core.price_window_note' => [
        'en' => 'Prices are published for stays from %s to %s.',
        'ro' => 'Prețurile sunt publicate pentru sejururi între %s și %s.',
    ],
    'travel_core.outside_price_window' => [
        'en' => 'no prices published yet',
        'ro' => 'prețuri nepublicate încă',
    ],
    // Design A room-first results (components/design_a_results.tpl,
    // Results\RoomResultsBuilder). [rates] / [rooms] / [guests] / [nights]
    // take the *_one / *_few / *_many form RoomResultsBuilder::form() picks.
    'travel_core.pdpa_r_title' => [
        'en' => 'Rooms and prices',
        'ro' => 'Camere și prețuri',
    ],
    'travel_core.pdpa_r_count' => [
        'en' => '[rates] in [rooms]',
        'ro' => '[rates] în [rooms]',
    ],
    'travel_core.pdpa_r_rates_one' => [
        'en' => '[n] rate',
        'ro' => '[n] tarif',
    ],
    'travel_core.pdpa_r_rates_few' => [
        'en' => '[n] rates',
        'ro' => '[n] tarife',
    ],
    'travel_core.pdpa_r_rates_many' => [
        'en' => '[n] rates',
        'ro' => '[n] de tarife',
    ],
    'travel_core.pdpa_r_room_types_one' => [
        'en' => '[n] room type',
        'ro' => '[n] tip de cameră',
    ],
    'travel_core.pdpa_r_room_types_few' => [
        'en' => '[n] room types',
        'ro' => '[n] tipuri de cameră',
    ],
    'travel_core.pdpa_r_room_types_many' => [
        'en' => '[n] room types',
        'ro' => '[n] de tipuri de cameră',
    ],
    // An offer for the whole party per card (Sphinx, Eurosite, several rooms): RoomSet
    'travel_core.pdpa_r_room_sets_one' => [
        'en' => '[n] room combination',
        'ro' => '[n] combinație de camere',
    ],
    'travel_core.pdpa_r_room_sets_few' => [
        'en' => '[n] room combinations',
        'ro' => '[n] combinații de camere',
    ],
    'travel_core.pdpa_r_room_sets_many' => [
        'en' => '[n] room combinations',
        'ro' => '[n] de combinații de camere',
    ],
    'travel_core.pdpa_r_meals_label' => [
        'en' => 'Meal plan: the lowest price of each',
        'ro' => 'Masă: cel mai mic preț pe tip de masă',
    ],
    'travel_core.pdpa_r_all_meals' => [
        'en' => 'All meal plans',
        'ro' => 'Toate mesele',
    ],
    'travel_core.pdpa_r_filters_label' => [
        'en' => 'Filter the rates',
        'ro' => 'Filtrează tarifele',
    ],
    'travel_core.pdpa_r_chip_free' => [
        'en' => 'Free cancellation',
        'ro' => 'Anulare gratuită',
    ],
    'travel_core.pdpa_r_chip_immediate' => [
        'en' => 'Instant confirmation',
        'ro' => 'Confirmare imediată',
    ],
    'travel_core.pdpa_r_sort' => [
        'en' => 'Sort',
        'ro' => 'Sortează',
    ],
    'travel_core.pdpa_r_sort_low' => [
        'en' => 'Lowest price',
        'ro' => 'Cel mai mic preț',
    ],
    'travel_core.pdpa_r_sort_high' => [
        'en' => 'Highest price',
        'ro' => 'Cel mai mare preț',
    ],
    'travel_core.pdpa_r_adults_one' => [
        'en' => '[n] adult',
        'ro' => '[n] adult',
    ],
    'travel_core.pdpa_r_adults_few' => [
        'en' => '[n] adults',
        'ro' => '[n] adulți',
    ],
    'travel_core.pdpa_r_adults_many' => [
        'en' => '[n] adults',
        'ro' => '[n] de adulți',
    ],
    'travel_core.pdpa_r_children_one' => [
        'en' => '[n] child',
        'ro' => '[n] copil',
    ],
    'travel_core.pdpa_r_children_few' => [
        'en' => '[n] children',
        'ro' => '[n] copii',
    ],
    'travel_core.pdpa_r_children_many' => [
        'en' => '[n] children',
        'ro' => '[n] de copii',
    ],
    'travel_core.pdpa_r_nights_one' => [
        'en' => '[n] night',
        'ro' => '[n] noapte',
    ],
    'travel_core.pdpa_r_nights_few' => [
        'en' => '[n] nights',
        'ro' => '[n] nopți',
    ],
    'travel_core.pdpa_r_nights_many' => [
        'en' => '[n] nights',
        'ro' => '[n] de nopți',
    ],
    'travel_core.pdpa_r_immediate' => [
        'en' => 'Instant confirmation',
        'ro' => 'Confirmare imediată',
    ],
    'travel_core.pdpa_r_on_request_tag' => [
        'en' => 'On request',
        'ro' => 'La cerere',
    ],
    'travel_core.pdpa_r_last_room' => [
        'en' => 'Last room available',
        'ro' => 'Ultima cameră disponibilă',
    ],
    'travel_core.pdpa_r_few_left' => [
        'en' => 'Only [n] rooms available',
        'ro' => 'Doar [n] camere disponibile',
    ],
    'travel_core.pdpa_r_pay_full' => [
        'en' => 'Full payment when you book',
        'ro' => 'Plată integrală la rezervare',
    ],
    'travel_core.pdpa_r_pay_deposit' => [
        'en' => '[percent]% deposit now, the rest by [date]',
        'ro' => 'Avans [percent]% acum, restul până la [date]',
    ],
    'travel_core.pdpa_r_pay_on_request' => [
        'en' => 'If the hotel does not confirm, you pay nothing: anything paid is refunded',
        'ro' => 'Dacă hotelul nu confirmă, nu plătești: îți returnăm orice sumă achitată',
    ],
    'travel_core.pdpa_r_terms' => [
        'en' => 'Payment and cancellation terms',
        'ro' => 'Condiții de plată și anulare',
    ],
    'travel_core.pdpa_r_cheapest' => [
        'en' => 'Lowest price',
        'ro' => 'Cel mai mic preț',
    ],
    'travel_core.pdpa_r_non_refundable' => [
        'en' => 'Non-refundable',
        'ro' => 'Nerambursabil',
    ],
    'travel_core.pdpa_r_free_until' => [
        'en' => 'Free cancellation until [date] inclusive',
        'ro' => 'Anulare gratuită până la [date] inclusiv',
    ],
    'travel_core.pdpa_r_free_until_time' => [
        'en' => 'Free cancellation until [date], [time]',
        'ro' => 'Anulare gratuită până pe [date], ora [time]',
    ],
    'travel_core.pdpa_r_free_tomorrow' => [
        'en' => 'Free cancellation until tomorrow ([date]), [time]',
        'ro' => 'Anulare gratuită până mâine ([date]), ora [time]',
    ],
    'travel_core.pdpa_r_free_today' => [
        'en' => 'Free cancellation until today, [time]',
        'ro' => 'Anulare gratuită până azi la ora [time]',
    ],
    'travel_core.pdpa_r_penalty_now' => [
        'en' => 'Cancelling costs [amount] from today ([what])',
        'ro' => 'Anularea costă [amount] de azi ([what])',
    ],
    'travel_core.pdpa_r_penalty_now_plain' => [
        'en' => 'Cancelling costs [amount] from today',
        'ro' => 'Anularea costă [amount] de azi',
    ],
    'travel_core.pdpa_r_what_first_nights' => [
        'en' => 'the first night|the first [n] nights',
        'ro' => 'prima noapte|primele [n] nopți|primele [n] de nopți',
    ],
    'travel_core.pdpa_r_what_nights_avg' => [
        'en' => 'one night at the average rate|[n] nights at the average rate',
        'ro' => 'o noapte la prețul mediu|[n] nopți la prețul mediu|[n] de nopți la prețul mediu',
    ],
    'travel_core.pdpa_r_what_percent' => [
        'en' => '[percent] of the price',
        'ro' => '[percent] din preț',
    ],
    'travel_core.pdpa_r_no_free_lead' => [
        'en' => 'No free cancellation',
        'ro' => 'Fără anulare gratuită',
    ],
    'travel_core.pdpa_r_no_free_today' => [
        'en' => 'from today.',
        'ro' => 'de azi.',
    ],
    'travel_core.pdpa_r_nrf_lead' => [
        'en' => 'Non-refundable:',
        'ro' => 'Nerambursabil:',
    ],
    'travel_core.pdpa_r_nrf_warn' => [
        'en' => 'if you cancel, you get no refund.',
        'ro' => 'dacă anulezi, nu primești banii înapoi.',
    ],
    'travel_core.tl_until_time' => [
        'en' => 'Until [date], [time]',
        'ro' => 'Până pe [date], ora [time]',
    ],
    'travel_core.tl_until_tomorrow' => [
        'en' => 'Until tomorrow ([date]), [time]',
        'ro' => 'Până mâine ([date]), ora [time]',
    ],
    'travel_core.tl_until_today' => [
        'en' => 'Until today, [time]',
        'ro' => 'Până azi la ora [time]',
    ],
    'travel_core.tl_last_from' => [
        'en' => 'From [date], and no-show',
        'ro' => 'Din [date] și la neprezentare',
    ],
    'travel_core.tl_last_arrival' => [
        'en' => 'From [date] (arrival day), and no-show',
        'ro' => 'Din [date] (ziua sosirii) și la neprezentare',
    ],
    'travel_core.tl_last_today' => [
        'en' => 'From today, and no-show',
        'ro' => 'De azi și la neprezentare',
    ],
    'travel_core.tl_cost_first_nights' => [
        'en' => 'Costs the first night|Costs the first [n] nights',
        'ro' => 'Costă prima noapte|Costă primele [n] nopți|Costă primele [n] de nopți',
    ],
    'travel_core.tl_cost_nights_avg' => [
        'en' => 'Costs one night at the average rate|Costs [n] nights at the average rate',
        'ro' => 'Costă o noapte la prețul mediu|Costă [n] nopți la prețul mediu|Costă [n] de nopți la prețul mediu',
    ],
    'travel_core.tl_cost_all' => [
        'en' => 'Costs the full price',
        'ro' => 'Costă tot prețul',
    ],
    'travel_core.tl_cost_percent' => [
        'en' => 'Costs [percent] of the price',
        'ro' => 'Costă [percent] din preț',
    ],
    'travel_core.tl_cost' => [
        'en' => 'Costs',
        'ro' => 'Costă',
    ],
    'travel_core.tl_cutoff_note' => [
        'en' => 'Deadlines run until [time] on the day shown, Romanian time.',
        'ro' => 'Termenele țin până la ora [time] a zilei scrise, ora României.',
    ],
    'travel_core.tl_terms_close' => [
        'en' => 'Close the terms',
        'ro' => 'Închide condițiile',
    ],
    'travel_core.pdpa_r_per_night' => [
        'en' => '≈ [price] / night',
        'ro' => '≈ [price] / noapte',
    ],
    'travel_core.pdpa_r_book' => [
        'en' => 'Book',
        'ro' => 'Rezervă',
    ],
    'travel_core.pdpa_r_request' => [
        'en' => 'Request booking',
        'ro' => 'Cere rezervarea',
    ],
    'travel_core.pdpa_r_no_match' => [
        'en' => 'No rate matches these filters.',
        'ro' => 'Niciun tarif nu corespunde filtrelor.',
    ],
    'travel_core.pdpa_r_clear_filters' => [
        'en' => 'Show all rates',
        'ro' => 'Arată toate tarifele',
    ],
    'travel_core.pdpa_r_footnote' => [
        'en' => 'Prices are reconfirmed when you book. Total prices for [nights] and [guests].',
        'ro' => 'Prețurile se reconfirmă la rezervare. Prețuri totale pentru [nights] și [guests].',
    ],
    'travel_core.pdpa_r_footnote_meals' => [
        'en' => 'Prices are reconfirmed when you book. Total prices for [nights] and [guests], meals included.',
        'ro' => 'Prețurile se reconfirmă la rezervare. Prețuri totale pentru [nights] și [guests], cu masa inclusă.',
    ],
    'travel_core.pdpa_r_count_meal_one' => [
        'en' => '[rooms], with [meal]',
        'ro' => '[rooms], cu [meal]',
    ],
    'travel_core.pdpa_r_count_meal_few' => [
        'en' => '[rooms], all with [meal]',
        'ro' => '[rooms], toate cu [meal]',
    ],
    'travel_core.pdpa_r_count_meal_many' => [
        'en' => '[rooms], all with [meal]',
        'ro' => '[rooms], toate cu [meal]',
    ],
    'travel_core.pdpa_r_meal_aria' => [
        'en' => '[meal]: [rooms], from [price]',
        'ro' => '[meal]: [rooms], de la [price]',
    ],
    'travel_core.pdpa_r_room_code' => [
        'en' => 'Room code',
        'ro' => 'Codul camerei',
    ],
    'travel_core.pdpa_r_capacity_one' => [
        'en' => 'Max. [n] person',
        'ro' => 'Max. [n] persoană',
    ],
    'travel_core.pdpa_r_capacity_few' => [
        'en' => 'Max. [n] people',
        'ro' => 'Max. [n] persoane',
    ],
    'travel_core.pdpa_r_capacity_many' => [
        'en' => 'Max. [n] people',
        'ro' => 'Max. [n] de persoane',
    ],
    'travel_core.pdpa_r_rooms_left_one' => [
        'en' => '[n] room available',
        'ro' => '[n] cameră disponibilă',
    ],
    'travel_core.pdpa_r_rooms_left_few' => [
        'en' => '[n] rooms available',
        'ro' => '[n] camere disponibile',
    ],
    'travel_core.pdpa_r_rooms_left_many' => [
        'en' => '[n] rooms available',
        'ro' => '[n] de camere disponibile',
    ],
    'travel_core.pdpa_r_amenities' => [
        'en' => 'Room facilities',
        'ro' => 'Dotări în cameră',
    ],
    'travel_core.pdpa_r_all_amenities' => [
        'en' => 'All facilities (+[n])',
        'ro' => 'Toate dotările (+[n])',
    ],
    'travel_core.pdpa_r_only_meal' => [
        'en' => 'The only meal option',
        'ro' => 'Singura opțiune de masă',
    ],
    'travel_core.pdpa_r_choose_meal' => [
        'en' => 'Choose the meal plan',
        'ro' => 'Alege masa',
    ],
    'travel_core.pdpa_r_package' => [
        'en' => 'Package: [name]',
        'ro' => 'Pachet: [name]',
    ],
    'travel_core.pdpa_r_deal_included' => [
        'en' => '[deal], included in the price',
        'ro' => '[deal], inclus în preț',
    ],
    'travel_core.pdpa_r_deal_until_included' => [
        'en' => '[deal] until [date], included in the price',
        'ro' => '[deal] până la [date], inclus în preț',
    ],
    'travel_core.pdpa_r_deal_saving' => [
        'en' => '[deal] · you save [amount]',
        'ro' => '[deal] · economisești [amount]',
    ],
    'travel_core.pdpa_r_deal_until_saving' => [
        'en' => '[deal] until [date] · you save [amount]',
        'ro' => '[deal] până la [date] · economisești [amount]',
    ],
    'travel_core.pdpa_r_deal_until' => [
        'en' => '[deal] until [date]',
        'ro' => '[deal] până la [date]',
    ],
    'travel_core.pdpa_r_free' => [
        'en' => 'Free cancellation',
        'ro' => 'Anulare gratuită',
    ],
    'travel_core.pdpa_r_terms_loading' => [
        'en' => 'Loading the terms…',
        'ro' => 'Se încarcă condițiile…',
    ],
    'travel_core.pdpa_r_terms_error' => [
        'en' => 'We couldn\'t load the terms. You\'ll see them in full before you pay.',
        'ro' => 'Nu am putut încărca condițiile. Le vezi complet înainte de plată.',
    ],
    'travel_core.pdpa_r_total' => [
        'en' => 'Total · [nights] · [guests]',
        'ro' => 'Total · [nights] · [guests]',
    ],
    'travel_core.pdpa_r_total_short' => [
        'en' => 'total',
        'ro' => 'total',
    ],
    'travel_core.pdpa_r_was' => [
        'en' => 'Price without the discount',
        'ro' => 'Preț fără reducere',
    ],
    'travel_core.pdpa_r_off' => [
        'en' => 'discount',
        'ro' => 'reducere',
    ],
    'travel_core.pdpa_r_no_pay_yet' => [
        'en' => 'You don\'t pay yet',
        'ro' => 'Nu plătești încă',
    ],
    'travel_core.pdpa_r_reply_48h' => [
        'en' => 'Reply within 48 h',
        'ro' => 'Răspuns în max. 48 h',
    ],
    'travel_core.pdpa_r_how_request' => [
        'en' => 'How a request works',
        'ro' => 'Cum funcționează cererea',
    ],
    'travel_core.pdpa_r_request_step1_lead' => [
        'en' => 'You send the request.',
        'ro' => 'Trimiți cererea.',
    ],
    'travel_core.pdpa_r_request_step1' => [
        'en' => 'The hotel confirms availability within 48 h.',
        'ro' => 'Hotelul confirmă disponibilitatea în max. 48 h.',
    ],
    'travel_core.pdpa_r_request_step2_lead' => [
        'en' => 'You don\'t pay for a room the hotel does not confirm:',
        'ro' => 'Nu plătești o cameră pe care hotelul nu o confirmă:',
    ],
    'travel_core.pdpa_r_request_step2' => [
        'en' => 'anything paid is refunded.',
        'ro' => 'orice sumă achitată îți este returnată.',
    ],
    'travel_core.pdpa_r_request_step3_lead' => [
        'en' => 'If the hotel doesn\'t confirm,',
        'ro' => 'Dacă hotelul nu confirmă,',
    ],
    'travel_core.pdpa_r_request_step3' => [
        'en' => 'we email you similar alternatives: hotels in the same area, of the same category.',
        'ro' => 'îți trimitem pe email alternative similare: hoteluri din aceeași zonă, de aceeași categorie.',
    ],
    'travel_core.pdpa_r_close' => [
        'en' => 'Close',
        'ro' => 'Închide',
    ],
    'travel_core.pdpa_r_see_all_rooms' => [
        'en' => 'See all [rooms]',
        'ro' => 'Vezi toate cele [rooms]',
    ],
    'travel_core.pdpa_r_more_rooms' => [
        'en' => '[n] more: [names], from [price]',
        'ro' => 'Încă [n]: [names], de la [price]',
    ],
    'travel_core.pdpa_r_footnote_struck' => [
        'en' => 'The struck price is the price without the discount.',
        'ro' => 'Prețul tăiat este prețul fără reducere.',
    ],
    'travel_core.pdpa_r_footnote_struck_deal' => [
        'en' => 'The struck price is the price without the [deal] discount.',
        'ro' => 'Prețul tăiat este prețul fără reducerea [deal].',
    ],
    'travel_core.pdpa_r_room_only' => [
        'en' => 'Room only',
        'ro' => 'Fără masă',
    ],
    // The booking page (travel_bookings.view, BookingPageFactory) and a room
    // as the supplier names it on the admin order card.
    'travel_core.obc_supplier_room' => [
        'en' => '[provider] room',
        'ro' => 'Cameră [provider]',
    ],
    'travel_core.bv_check_status' => [
        'en' => 'Check status',
        'ro' => 'Verifică statusul',
    ],
    'travel_core.bv_open_order' => [
        'en' => 'Open order #[id]',
        'ro' => 'Deschide comanda #[id]',
    ],
    'travel_core.bv_order' => [
        'en' => 'Order',
        'ro' => 'Comandă',
    ],
    'travel_core.bv_created' => [
        'en' => 'Created [date]',
        'ro' => 'Creată [date]',
    ],
    'travel_core.bv_awaiting_title' => [
        'en' => '[provider] hasn\'t confirmed this booking yet',
        'ro' => '[provider] nu a confirmat încă această rezervare',
    ],
    'travel_core.bv_awaiting_no_ref' => [
        'en' => 'No supplier reference has come back since it was sent on [date].',
        'ro' => 'Nu a venit nicio referință de la furnizor de când a fost trimisă, pe [date].',
    ],
    'travel_core.bv_awaiting_ref' => [
        'en' => 'The supplier has it, but has not confirmed it yet.',
        'ro' => 'Furnizorul o are, dar nu a confirmat-o încă.',
    ],
    'travel_core.bv_check_in_days' => [
        'en' => 'Check-in is in [n] day.|Check-in is in [n] days.',
        'ro' => 'Check-in-ul este peste [n] zi.|Check-in-ul este peste [n] zile.|Check-in-ul este peste [n] de zile.',
    ],
    'travel_core.bv_check_in_today' => [
        'en' => 'Check-in is today.',
        'ro' => 'Check-in-ul este azi.',
    ],
    'travel_core.bv_awaiting_hint' => [
        'en' => 'Use Check status to ask [provider] again.',
        'ro' => 'Folosește Verifică statusul pentru a întreba din nou [provider].',
    ],
    'travel_core.bv_booking_total' => [
        'en' => 'Booking total',
        'ro' => 'Total rezervare',
    ],
    'travel_core.bv_order_total' => [
        'en' => 'Order total',
        'ro' => 'Total comandă',
    ],
    // Booking page, the order card: TS under the order's total (ViewModels\OrderMargin):
    // what was paid through NETOPIA less the supplier's price, in the supplier's currency.
    'travel_core.bv_ts' => [
        'en' => 'TS',
        'ro' => 'TS',
    ],
    'travel_core.bv_ts_paid' => [
        'en' => 'Paid through NETOPIA',
        'ro' => 'Plătit prin NETOPIA',
    ],
    'travel_core.bv_ts_supplier' => [
        'en' => 'Supplier price',
        'ro' => 'Preț furnizor',
    ],
    'travel_core.bv_ts_n_bookings' => [
        'en' => '[n] booking|[n] bookings',
        'ro' => '[n] rezervare|[n] rezervări|[n] de rezervări',
    ],
    'travel_core.bv_ts_rates' => [
        'en' => 'BNR rate [rates], of [date]',
        'ro' => 'Curs BNR [rates], din [date]',
    ],
    'travel_core.bv_ts_unpaid' => [
        'en' => 'Nothing paid through NETOPIA yet',
        'ro' => 'Nimic plătit încă prin NETOPIA',
    ],
    'travel_core.bv_ts_no_supplier_price' => [
        'en' => 'The supplier price is not known',
        'ro' => 'Prețul furnizorului nu se cunoaște',
    ],
    'travel_core.bv_ts_no_rate' => [
        'en' => 'No BNR rate for [currency]',
        'ro' => 'Lipsește cursul BNR pentru [currency]',
    ],
    'travel_core.bv_ts_open_balance' => [
        'en' => 'The balance is not paid yet: TS grows once it is.',
        'ro' => 'Soldul nu e plătit încă: TS crește după plată.',
    ],
    'travel_core.bv_view_storefront' => [
        'en' => 'View on storefront',
        'ro' => 'Vezi pe site',
    ],
    'travel_core.bv_guest' => [
        'en' => 'Guest',
        'ro' => 'Turist',
    ],
    'travel_core.bv_type' => [
        'en' => 'Type',
        'ro' => 'Tip',
    ],
    'travel_core.bv_age' => [
        'en' => 'Age',
        'ro' => 'Vârstă',
    ],
    'travel_core.bv_adult' => [
        'en' => 'Adult',
        'ro' => 'Adult',
    ],
    'travel_core.bv_child' => [
        'en' => 'Child',
        'ro' => 'Copil',
    ],
    'travel_core.bv_terms' => [
        'en' => 'Cancellation & payment',
        'ro' => 'Anulare și plată',
    ],
    'travel_core.bv_supplier' => [
        'en' => 'Supplier',
        'ro' => 'Furnizor',
    ],
    'travel_core.bv_status' => [
        'en' => 'Status',
        'ro' => 'Status',
    ],
    'travel_core.bv_reference' => [
        'en' => 'Reference',
        'ro' => 'Referință',
    ],
    'travel_core.bv_not_received' => [
        'en' => 'Not received yet',
        'ro' => 'Nu a fost primită încă',
    ],
    'travel_core.bv_ids_hint' => [
        'en' => '[provider]\'s own booking numbers show here once it confirms the booking.',
        'ro' => 'Numerele de rezervare [provider] apar aici după ce confirmă rezervarea.',
    ],
    'travel_core.bv_placed' => [
        'en' => 'Placed',
        'ro' => 'Plasată',
    ],
    'travel_core.bv_history' => [
        'en' => 'History',
        'ro' => 'Istoric',
    ],
    'travel_core.bv_history_order' => [
        'en' => 'Order #[id] placed',
        'ro' => 'Comanda #[id] a fost plasată',
    ],
    'travel_core.bv_history_linked' => [
        'en' => 'Linked to order #[id]',
        'ro' => 'Asociată comenzii #[id]',
    ],
    'travel_core.bv_history_created' => [
        'en' => 'Booking created (added to a cart)',
        'ro' => 'Rezervare creată (adăugată în coș)',
    ],
    'travel_core.bv_history_updated' => [
        'en' => 'Last updated',
        'ro' => 'Ultima actualizare',
    ],
    'travel_core.bv_technical' => [
        'en' => 'Technical details',
        'ro' => 'Detalii tehnice',
    ],
    'travel_core.bv_technical_hint' => [
        'en' => 'Everything the supplier keeps for this booking, what was sent to it and what it answered. For troubleshooting.',
        'ro' => 'Tot ce păstrează furnizorul pentru această rezervare, ce i s-a trimis și ce a răspuns. Pentru depanare.',
    ],
    // Booking page, technical details (ViewModels\BookingTechnicalPanel): its head, its note,
    // the supplier's fields, the exchange's steps and code viewer, the hotel's rooms.
    // [n] keys take the plural forms; [provider] is the provider's name.
    'travel_core.bv_tech_copy_all' => [
        'en' => 'Copy all for support',
        'ro' => 'Copiază tot pentru suport',
    ],
    'travel_core.bv_tech_chip_not_sent' => [
        'en' => 'Not sent',
        'ro' => 'Netrimisă',
    ],
    'travel_core.bv_tech_chip_failed' => [
        'en' => 'Sending failed',
        'ro' => 'Trimitere eșuată',
    ],
    'travel_core.bv_tech_chip_awaiting' => [
        'en' => 'Sent, not confirmed yet',
        'ro' => 'Trimisă, neconfirmată încă',
    ],
    'travel_core.bv_tech_chip_no_answer' => [
        'en' => 'No answer from the supplier',
        'ro' => 'Fără răspuns de la furnizor',
    ],
    'travel_core.bv_tech_chip_answer' => [
        'en' => 'Answer received',
        'ro' => 'Răspuns primit',
    ],
    'travel_core.bv_tech_n_empty_ids' => [
        'en' => '[n] identifier still empty|[n] identifiers still empty',
        'ro' => '[n] identificator încă gol|[n] identificatori încă goi|[n] de identificatori încă goi',
    ],
    'travel_core.bv_tech_n_empty_fields' => [
        'en' => '[n] field still empty|[n] fields still empty',
        'ro' => '[n] câmp încă gol|[n] câmpuri încă goale|[n] de câmpuri încă goale',
    ],
    'travel_core.bv_tech_not_sent_title' => [
        'en' => 'The booking was not sent to [provider]',
        'ro' => 'Rezervarea nu a fost trimisă la [provider]',
    ],
    'travel_core.bv_tech_failed_title' => [
        'en' => 'Sending to [provider] failed',
        'ro' => 'Trimiterea la [provider] a eșuat',
    ],
    'travel_core.bv_tech_note_title' => [
        'en' => 'Booking note',
        'ro' => 'Nota rezervării',
    ],
    'travel_core.bv_tech_note_label' => [
        'en' => 'Note',
        'ro' => 'Notă',
    ],
    'travel_core.bv_tech_ids' => [
        'en' => 'Supplier identifiers',
        'ro' => 'Identificatori furnizor',
    ],
    'travel_core.bv_tech_fields' => [
        'en' => 'Supplier fields',
        'ro' => 'Câmpurile furnizorului',
    ],
    'travel_core.bv_tech_empty_value' => [
        'en' => 'Not filled in yet',
        'ro' => 'Încă necompletat',
    ],
    'travel_core.bv_tech_empty_hint' => [
        'en' => 'Appears after the supplier answers',
        'ro' => 'Apare după răspunsul furnizorului',
    ],
    'travel_core.bv_tech_exchange' => [
        'en' => 'Exchange with the supplier',
        'ro' => 'Schimbul cu furnizorul',
    ],
    'travel_core.bv_tech_raw' => [
        'en' => 'Raw supplier data',
        'ro' => 'Date brute de la furnizor',
    ],
    'travel_core.bv_tech_step_data' => [
        'en' => 'Booking data',
        'ro' => 'Datele rezervării',
    ],
    'travel_core.bv_tech_step_request_prepared' => [
        'en' => 'Prepared request',
        'ro' => 'Cererea pregătită',
    ],
    'travel_core.bv_tech_step_request_sent' => [
        'en' => 'Sent request',
        'ro' => 'Cererea trimisă',
    ],
    'travel_core.bv_tech_step_answer' => [
        'en' => '[provider]\'s answer',
        'ro' => 'Răspunsul [provider]',
    ],
    'travel_core.bv_tech_panel_data' => [
        'en' => 'Booking data, as the add-on received it',
        'ro' => 'Datele rezervării, așa cum le-a primit modulul',
    ],
    'travel_core.bv_tech_panel_request_prepared' => [
        'en' => 'Request prepared for [provider]',
        'ro' => 'Cererea pregătită pentru [provider]',
    ],
    'travel_core.bv_tech_panel_request_sent' => [
        'en' => 'Request sent to [provider]',
        'ro' => 'Cererea trimisă la [provider]',
    ],
    'travel_core.bv_tech_meta_not_sent' => [
        'en' => 'not sent',
        'ro' => 'netrimisă',
    ],
    'travel_core.bv_tech_meta_nothing_received' => [
        'en' => 'Nothing received',
        'ro' => 'Nimic primit',
    ],
    'travel_core.bv_tech_meta_empty' => [
        'en' => 'Empty',
        'ro' => 'Gol',
    ],
    'travel_core.bv_tech_n_lines' => [
        'en' => '[n] line|[n] lines',
        'ro' => '[n] rând|[n] rânduri|[n] de rânduri',
    ],
    'travel_core.bv_tech_wrap' => [
        'en' => 'Wrap lines',
        'ro' => 'Încadrează rândurile',
    ],
    'travel_core.bv_tech_download' => [
        'en' => 'Download',
        'ro' => 'Descarcă',
    ],
    'travel_core.bv_tech_masked' => [
        'en' => 'The username and password stay masked (*****).',
        'ro' => 'Utilizatorul și parola rămân mascate (*****).',
    ],
    'travel_core.bv_tech_no_answer' => [
        'en' => 'No answer received',
        'ro' => 'Niciun răspuns primit',
    ],
    'travel_core.bv_tech_no_answer_not_sent' => [
        'en' => 'The request did not leave for [provider]',
        'ro' => 'Cererea nu a plecat spre [provider]',
    ],
    'travel_core.bv_tech_no_answer_text' => [
        'en' => 'The answer shows here once [provider] answers.',
        'ro' => 'Răspunsul apare aici după ce [provider] răspunde.',
    ],
    'travel_core.bv_tech_nothing_kept' => [
        'en' => 'Nothing kept',
        'ro' => 'Nimic păstrat',
    ],
    'travel_core.bv_tech_nothing_kept_text' => [
        'en' => 'The supplier keeps nothing here for this booking yet.',
        'ro' => 'Furnizorul nu păstrează încă nimic aici pentru această rezervare.',
    ],
    'travel_core.bv_tech_hotel_rooms' => [
        'en' => 'Hotel rooms',
        'ro' => 'Camerele hotelului',
    ],
    'travel_core.bv_tech_n_types' => [
        'en' => '[n] type|[n] types',
        'ro' => '[n] tip|[n] tipuri|[n] de tipuri',
    ],
    'travel_core.bv_tech_from' => [
        'en' => 'from',
        'ro' => 'din',
    ],
    'travel_core.bv_tech_booked' => [
        'en' => 'booked',
        'ro' => 'rezervată',
    ],
    // Design A, several rooms (components/design_a_groups.tpl, Results\RoomGroupsBuilder,
    // pdp-design-a-rooms.js). [rooms] / [guests] / [nights] take the *_one / *_few / *_many form
    // RoomResultsBuilder::form() picks; the script fills the placeholders it builds.
    'travel_core.pdpa_m_tabs' => [
        'en' => 'Rooms searched',
        'ro' => 'Camerele căutate',
    ],
    'travel_core.pdpa_m_tabs_groups' => [
        'en' => 'Rooms searched, grouped by their guests',
        'ro' => 'Camerele căutate, grupate după turiști',
    ],
    'travel_core.pdpa_m_room' => [
        'en' => 'Room [n]',
        'ro' => 'Camera [n]',
    ],
    'travel_core.pdpa_m_rooms_one' => [
        'en' => '[n] room',
        'ro' => '[n] cameră',
    ],
    'travel_core.pdpa_m_rooms_few' => [
        'en' => '[n] rooms',
        'ro' => '[n] camere',
    ],
    'travel_core.pdpa_m_rooms_many' => [
        'en' => '[n] rooms',
        'ro' => '[n] de camere',
    ],
    'travel_core.pdpa_m_numbers' => [
        'en' => 'Rooms [numbers]',
        'ro' => 'Camerele [numbers]',
    ],
    'travel_core.pdpa_m_ages_one' => [
        'en' => '([ages] year)',
        'ro' => '([ages] an)',
    ],
    'travel_core.pdpa_m_ages_few' => [
        'en' => '([ages] years)',
        'ro' => '([ages] ani)',
    ],
    'travel_core.pdpa_m_ages_many' => [
        'en' => '([ages] years)',
        'ro' => '([ages] de ani)',
    ],
    'travel_core.pdpa_m_state_todo_one' => [
        'en' => 'Not chosen',
        'ro' => 'Nealeasă',
    ],
    'travel_core.pdpa_m_state_todo_many' => [
        'en' => 'Not chosen',
        'ro' => 'Nealese',
    ],
    'travel_core.pdpa_m_state_now' => [
        'en' => 'Choosing now',
        'ro' => 'Alegi acum',
    ],
    'travel_core.pdpa_m_state_part' => [
        'en' => '[chosen] of [size] chosen · [left] to go',
        'ro' => '[chosen] din [size] alese · mai alegi [left]',
    ],
    'travel_core.pdpa_m_state_done_one' => [
        'en' => 'Chosen,',
        'ro' => 'Aleasă,',
    ],
    'travel_core.pdpa_m_state_done_many' => [
        'en' => 'Chosen,',
        'ro' => 'Alese,',
    ],
    'travel_core.pdpa_m_head_room' => [
        'en' => 'Room [n] · [guests]',
        'ro' => 'Camera [n] · [guests]',
    ],
    'travel_core.pdpa_m_head_group' => [
        'en' => '[rooms] for [guests] each',
        'ro' => '[rooms] pentru câte [guests]',
    ],
    'travel_core.pdpa_m_sub_two' => [
        'en' => 'Your choice is for both rooms.',
        'ro' => 'Alegerea se aplică la ambele camere.',
    ],
    'travel_core.pdpa_m_sub_many' => [
        'en' => 'Your choice is for all [n] rooms. You can also take different types: choose how many rooms of each.',
        'ro' => 'Alegerea se aplică la toate cele [n] camere. Poți lua și tipuri diferite: alegi câte camere vrei din fiecare.',
    ],
    // Room by room in a group (board 13c.9)
    'travel_core.pdpa_m_by_room' => [
        'en' => 'Choose each room separately',
        'ro' => 'Aleg fiecare cameră separat',
    ],
    'travel_core.pdpa_m_by_group' => [
        'en' => 'One choice for the whole group',
        'ro' => 'Aleg pentru tot grupul',
    ],
    'travel_core.pdpa_m_sub_rooms' => [
        'en' => 'You choose each room in turn. You can go back to one choice for the whole group at any time.',
        'ro' => 'Alegi fiecare cameră pe rând. Te poți întoarce oricând la o singură alegere pentru tot grupul.',
    ],
    'travel_core.pdpa_m_strip' => [
        'en' => 'Rooms [numbers], one by one',
        'ro' => 'Camerele [numbers], una câte una',
    ],
    'travel_core.pdpa_m_strip_prev' => [
        'en' => 'Previous rooms',
        'ro' => 'Camerele anterioare',
    ],
    'travel_core.pdpa_m_strip_next' => [
        'en' => 'Next rooms',
        'ro' => 'Camerele următoare',
    ],
    'travel_core.pdpa_m_state_now_count' => [
        'en' => 'Choosing now · [chosen] of [size]',
        'ro' => 'Alegi acum · [chosen] din [size]',
    ],
    'travel_core.pdpa_m_qty' => [
        'en' => 'Rooms',
        'ro' => 'Camere',
    ],
    'travel_core.pdpa_m_qty_of' => [
        'en' => 'of [n]',
        'ro' => 'din [n]',
    ],
    'travel_core.pdpa_m_qty_less' => [
        'en' => 'One room fewer',
        'ro' => 'O cameră mai puțin',
    ],
    'travel_core.pdpa_m_qty_more' => [
        'en' => 'One room more',
        'ro' => 'O cameră în plus',
    ],
    'travel_core.pdpa_m_total_rooms' => [
        'en' => 'Total · [rooms] · [nights]',
        'ro' => 'Total · [rooms] · [nights]',
    ],
    'travel_core.pdpa_m_per_room' => [
        'en' => '[price] / room',
        'ro' => '[price] / cameră',
    ],
    'travel_core.pdpa_m_choose_room' => [
        'en' => 'Choose for Room [n]',
        'ro' => 'Alege pentru Camera [n]',
    ],
    'travel_core.pdpa_m_choose_rooms' => [
        'en' => 'Choose for [rooms]',
        'ro' => 'Alege pentru [rooms]',
    ],
    'travel_core.pdpa_m_chosen' => [
        'en' => 'Chosen',
        'ro' => 'Aleasă',
    ],
    'travel_core.pdpa_m_chosen_rooms' => [
        'en' => 'Chosen · [rooms]',
        'ro' => 'Aleasă · [rooms]',
    ],
    'travel_core.pdpa_m_cap' => [
        'en' => 'Enough for [n] of the [size] rooms',
        'ro' => 'Ajung pentru [n] din cele [size] camere',
    ],
    'travel_core.pdpa_m_sold_out' => [
        'en' => 'No rooms of this type left',
        'ro' => 'Nu mai sunt camere de acest tip',
    ],
    'travel_core.pdpa_m_request_step1_lead' => [
        'en' => 'Only this room is on request.',
        'ro' => 'Doar camera aceasta e la cerere.',
    ],
    'travel_core.pdpa_m_request_step1' => [
        'en' => 'The other rooms you choose are booked at once.',
        'ro' => 'Celelalte camere alese se rezervă imediat.',
    ],
    'travel_core.pdpa_m_request_step2_lead' => [
        'en' => 'The hotel replies within 48 h.',
        'ro' => 'Hotelul răspunde în max. 48 h.',
    ],
    'travel_core.pdpa_m_request_step2' => [
        'en' => 'If it is not confirmed, you don\'t pay for it: anything paid for it is refunded.',
        'ro' => 'Dacă nu se confirmă, nu o plătești: orice sumă achitată pentru ea îți este returnată.',
    ],
    'travel_core.pdpa_m_request_step3_lead' => [
        'en' => 'If the hotel does not confirm it,',
        'ro' => 'Dacă hotelul nu o confirmă,',
    ],
    'travel_core.pdpa_m_request_step3' => [
        'en' => 'we email you similar alternatives for it; the other rooms stay booked.',
        'ro' => 'îți trimitem pe email alternative similare pentru ea; celelalte camere rămân rezervate.',
    ],
    'travel_core.pdpa_m_done' => [
        'en' => '[what] chosen for [rooms]: +[amount].',
        'ro' => 'Am ales [what] pentru [rooms]: +[amount].',
    ],
    'travel_core.pdpa_m_done_left' => [
        'en' => '[left] more to choose for [guests] each.',
        'ro' => 'Mai alegi [left] pentru câte [guests].',
    ],
    'travel_core.pdpa_m_undo' => [
        'en' => 'Undo',
        'ro' => 'Anulează',
    ],
    'travel_core.pdpa_m_undo_aria' => [
        'en' => 'Undo the choice for [rooms]',
        'ro' => 'Anulează alegerea pentru [rooms]',
    ],
    'travel_core.pdpa_m_all_done' => [
        'en' => 'All [n] rooms are chosen.',
        'ro' => 'Toate cele [n] camere sunt alese.',
    ],
    'travel_core.pdpa_m_suggest_lead' => [
        'en' => 'For the other [rooms], the closest:',
        'ro' => 'Pentru celelalte [rooms], cea mai apropiată:',
    ],
    'travel_core.pdpa_m_suggest' => [
        'en' => '[room] · [meal], [price] a room ([diff] compared with [was]).',
        'ro' => '[room] · [meal], [price] de cameră ([diff] față de [was]).',
    ],
    'travel_core.pdpa_m_suggest_btn' => [
        'en' => 'Choose for [rooms] ([n] × [price] = [total])',
        'ro' => 'Alege pentru [rooms] ([n] × [price] = [total])',
    ],
    'travel_core.pdpa_m_suggest_all' => [
        'en' => 'See all types',
        'ro' => 'Văd toate tipurile',
    ],
    'travel_core.pdpa_m_bar' => [
        'en' => 'Rooms chosen',
        'ro' => 'Camerele alese',
    ],
    'travel_core.pdpa_m_bar_progress' => [
        'en' => 'Rooms chosen: [n] of [total]',
        'ro' => 'Camere alese: [n] din [total]',
    ],
    'travel_core.pdpa_m_bar_more' => [
        'en' => 'See your choices ([n])',
        'ro' => 'Vezi alegerile ([n])',
    ],
    'travel_core.pdpa_m_bar_pick' => [
        'en' => '[rooms]: [room] · [meal]',
        'ro' => '[rooms]: [room] · [meal]',
    ],
    'travel_core.pdpa_m_change' => [
        'en' => 'Change',
        'ro' => 'Schimbă',
    ],
    'travel_core.pdpa_m_change_aria' => [
        'en' => 'Change the choice for [rooms]',
        'ro' => 'Schimbă alegerea pentru [rooms]',
    ],
    'travel_core.pdpa_m_so_far' => [
        'en' => 'Total so far',
        'ro' => 'Total până acum',
    ],
    'travel_core.pdpa_m_total' => [
        'en' => 'Total',
        'ro' => 'Total',
    ],
    'travel_core.pdpa_m_goto' => [
        'en' => 'Go to [rooms]',
        'ro' => 'Mergi la [rooms]',
    ],
    'travel_core.pdpa_m_book' => [
        'en' => 'Book [rooms] · [total]',
        'ro' => 'Rezervă [rooms] · [total]',
    ],
    'travel_core.pdpa_m_book_aria' => [
        'en' => 'Book [rooms], total [total] for [nights]',
        'ro' => 'Rezervă [rooms], total [total] pentru [nights]',
    ],
    'travel_core.pdpa_m_book_mixed' => [
        'en' => 'Book [booked] · request [requested]',
        'ro' => 'Rezervă [booked] · cere [requested]',
    ],
    'travel_core.pdpa_m_book_mixed_aria' => [
        'en' => 'Book [booked] now and request [requested] from the hotel; total [total]',
        'ro' => 'Rezervă acum [booked] și cere la hotel [requested]; total [total]',
    ],
    'travel_core.pdpa_m_request_part' => [
        'en' => 'of which [amount] on request',
        'ro' => 'din care [amount] la cerere',
    ],
    'travel_core.pdpa_m_reply_48h_for' => [
        'en' => 'Reply within 48 h for [rooms]',
        'ro' => 'Răspuns în max. 48 h pentru [rooms]',
    ],
    'travel_core.pdpa_m_bar_step1_lead' => [
        'en' => 'The rooms confirmed at once are booked now',
        'ro' => 'Camerele cu confirmare imediată se rezervă acum',
    ],
    'travel_core.pdpa_m_bar_step1' => [
        'en' => 'and paid when you book.',
        'ro' => 'și se plătesc la rezervare.',
    ],
    'travel_core.pdpa_m_bar_step2_lead' => [
        'en' => 'The rooms on request wait for the hotel:',
        'ro' => 'Camerele la cerere așteaptă hotelul:',
    ],
    'travel_core.pdpa_m_bar_step2' => [
        'en' => 'it replies within 48 h. You don\'t pay for them unless confirmed: anything paid for them is refunded.',
        'ro' => 'răspunde în max. 48 h. Nu le plătești dacă nu se confirmă: orice sumă achitată pentru ele îți este returnată.',
    ],
    'travel_core.pdpa_m_bar_step3_lead' => [
        'en' => 'If the hotel does not confirm them,',
        'ro' => 'Dacă hotelul nu le confirmă,',
    ],
    'travel_core.pdpa_m_bar_step3' => [
        'en' => 'we email you similar alternatives; the rooms booked stay booked.',
        'ro' => 'îți trimitem pe email alternative similare; camerele rezervate rămân rezervate.',
    ],
    // Editing a cart line's guests (booking_steps.tpl header, booking_form_actions.tpl).
    'travel_core.edit_booking_title' => [
        'en' => 'Edit booking details #[id]',
        'ro' => 'Editare detalii rezervare #[id]',
    ],
    'travel_core.edit_back_to_booking' => [
        'en' => 'Back to booking details',
        'ro' => 'Înapoi la detalii rezervare',
    ],
    'travel_core.edit_cancel' => [
        'en' => 'Cancel',
        'ro' => 'Anulează',
    ],
    // Hotel list card (board 15): ViewModels\ListCardFactory, components/list_card.tpl,
    // components/list_view.tpl and the two list views in blocks/product_list_templates/.
    'travel_core.list_view_list' => [
        'en' => 'Travel Core: hotel cards, list',
        'ro' => 'Travel Core: carduri de hotel, listă',
    ],
    'travel_core.list_view_grid' => [
        'en' => 'Travel Core: hotel cards, grid',
        'ro' => 'Travel Core: carduri de hotel, grilă',
    ],
    'travel_core.list_facilities' => [
        'en' => 'Facilities',
        'ro' => 'Dotări',
    ],
    'travel_core.list_all_destinations' => [
        'en' => 'All destinations ([n])',
        'ro' => 'Toate destinațiile ([n])',
    ],
    'travel_core.list_fewer_destinations' => [
        'en' => 'Fewer destinations',
        'ro' => 'Mai puține destinații',
    ],
    'travel_core.list_cta_product' => [
        'en' => 'See details',
        'ro' => 'Vezi detalii',
    ],
    'travel_core.list_cta_hotel' => [
        'en' => 'See availability',
        'ro' => 'Vezi disponibilitățile',
    ],
    'travel_core.list_from' => [
        'en' => 'from',
        'ro' => 'de la',
    ],
    'travel_core.list_per_night' => [
        'en' => '/ night · indicative price',
        'ro' => '/ noapte · preț orientativ',
    ],
    'travel_core.list_for_two' => [
        'en' => 'for 2 adults',
        'ro' => 'pentru 2 adulți',
    ],
    'travel_core.list_price_with_dates' => [
        'en' => 'You see the price once you pick dates.',
        'ro' => 'Prețul îl vezi după ce alegi datele.',
    ],
    'travel_core.list_shown' => [
        'en' => 'Showing [from]–[to] of [total]',
        'ro' => 'Afișate [from]–[to] din [total]',
    ],
    'travel_core.list_load_more' => [
        'en' => 'Load [count] more',
        'ro' => 'Încarcă încă [count]',
    ],
    'travel_core.list_footnote' => [
        'en' => 'Indicative prices for one night and 2 adults, from the latest prices we know; you see the final price once you pick dates.',
        'ro' => 'Prețuri orientative pentru o noapte și 2 adulți, din ultimele prețuri cunoscute; prețul final îl vezi după ce alegi datele.',
    ],
    // The circuit bar on a circuit's product page (board 16.3, CircuitBar.jsx).
    'travel_core.departure_from' => [
        'en' => 'Departure from',
        'ro' => 'Plecare din',
    ],
    'travel_core.departure_date' => [
        'en' => 'Departure date',
        'ro' => 'Data plecării',
    ],
    'travel_core.departures_from' => [
        'en' => 'Departures from [city], [month]:',
        'ro' => 'Plecări din [city], [month]:',
    ],
    'travel_core.circuit_prices_note' => [
        'en' => 'Total prices for 2 adults, with the transport and the accommodation; your group\'s price comes with the rooms.',
        'ro' => 'Prețuri totale pentru 2 adulți, cu transportul și cazarea; prețul pentru grupul tău îl vezi la camere.',
    ],
    'travel_core.no_departures' => [
        'en' => 'No departures from [city] in the coming months.',
        'ro' => 'Nicio plecare din [city] în lunile următoare.',
    ],
    'travel_core.loading_departures' => [
        'en' => 'Loading the departures…',
        'ro' => 'Se încarcă plecările…',
    ],
    'travel_core.departures_error' => [
        'en' => 'The departures cannot be loaded right now. Please try again.',
        'ro' => 'Plecările nu se pot încărca acum. Încearcă din nou.',
    ],
    'travel_core.choose_departure_date' => [
        'en' => 'Choose a departure date',
        'ro' => 'Alege data plecării',
    ],
    // The same button on a phone's sticky header (a circuit, a package by
    // coach or plane), where every letter it saves shows more of the name.
    'travel_core.choose_departure_date_short' => [
        'en' => 'Departure date',
        'ro' => 'Data plecării',
    ],
    'travel_core.circuit_see_price' => [
        'en' => 'Check availability',
        'ro' => 'Verifică disponibilitatea',
    ],
    // Its rooms: "Camera pentru tot circuitul" (board 16.3, CircuitBar.jsx).
    'travel_core.circuit_modify' => [
        'en' => 'Change',
        'ro' => 'Modifică',
    ],
    'travel_core.circuit_rooms_title' => [
        'en' => 'Room for the whole circuit',
        'ro' => 'Camera pentru tot circuitul',
    ],
    'travel_core.circuit_rooms_departure' => [
        'en' => 'departure [date]',
        'ro' => 'plecare [date]',
    ],
    'travel_core.circuit_outbound' => [
        'en' => 'Outbound',
        'ro' => 'Dus',
    ],
    'travel_core.circuit_inbound' => [
        'en' => 'Return',
        'ro' => 'Întors',
    ],
    'travel_core.circuit_hotels_stars' => [
        'en' => '[stars]★ hotels on the route',
        'ro' => 'Hoteluri de [stars]★ pe traseu',
    ],
    'travel_core.circuit_hotels' => [
        'en' => 'Accommodation on the route',
        'ro' => 'Cazare pe traseu',
    ],
    'travel_core.circuit_nights_one' => [
        'en' => '[n] night',
        'ro' => '[n] noapte',
    ],
    'travel_core.circuit_nights_few' => [
        'en' => '[n] nights',
        'ro' => '[n] nopți',
    ],
    'travel_core.circuit_nights_many' => [
        'en' => '[n] nights',
        'ro' => '[n] de nopți',
    ],
    'travel_core.circuit_per_person' => [
        'en' => '≈ [price] / person',
        'ro' => '≈ [price] / persoană',
    ],
    'travel_core.circuit_for_one_adult' => [
        'en' => 'for 1 adult',
        'ro' => 'pentru 1 adult',
    ],
    'travel_core.circuit_book' => [
        'en' => 'Book',
        'ro' => 'Rezervă',
    ],
    'travel_core.circuit_loading_rooms' => [
        'en' => 'Looking for the rooms…',
        'ro' => 'Căutăm camerele…',
    ],
    'travel_core.circuit_rooms_error' => [
        'en' => 'The rooms cannot be loaded right now. Please try again.',
        'ro' => 'Camerele nu se pot încărca acum. Încearcă din nou.',
    ],
    'travel_core.circuit_no_rooms' => [
        'en' => 'No rooms left for this departure. Choose another date.',
        'ro' => 'Nu mai sunt camere pentru această plecare. Alege altă dată.',
    ],
    'travel_core.circuit_rooms_ages' => [
        'en' => 'Choose each child\'s age to see the price.',
        'ro' => 'Alege vârsta fiecărui copil ca să vezi prețul.',
    ],
    'travel_core.circuit_terms_at_booking' => [
        'en' => 'You see the cancellation and payment terms when you book.',
        'ro' => 'Condițiile de anulare și de plată le vezi la rezervare.',
    ],
    // Under its rooms: the program, hotels, things to know, inclusions (board 16.3,
    // components/circuit_details.tpl).
    'travel_core.circuit_menu_label' => [
        'en' => 'About the circuit',
        'ro' => 'Despre circuit',
    ],
    'travel_core.circuit_menu_program' => [
        'en' => 'Day by day',
        'ro' => 'Program pe zile',
    ],
    'travel_core.circuit_menu_include' => [
        'en' => 'What\'s included',
        'ro' => 'Ce include',
    ],
    'travel_core.circuit_menu_stays' => [
        'en' => 'Accommodation',
        'ro' => 'Cazare',
    ],
    'travel_core.circuit_menu_notes' => [
        'en' => 'Good to know',
        'ro' => 'De știut',
    ],
    'travel_core.circuit_day' => [
        'en' => 'Day [n]',
        'ro' => 'Ziua [n]',
    ],
    'travel_core.circuit_hotel' => [
        'en' => 'hotel',
        'ro' => 'hotel',
    ],
    'travel_core.circuit_night' => [
        'en' => 'Night [n]',
        'ro' => 'Noaptea [n]',
    ],
    'travel_core.circuit_nights_range' => [
        'en' => 'Nights [from]–[to]',
        'ro' => 'Nopțile [from]–[to]',
    ],
    'travel_core.circuit_or_similar' => [
        'en' => 'or similar',
        'ro' => 'sau similar',
    ],
    'travel_core.circuit_included' => [
        'en' => 'Included',
        'ro' => 'Include',
    ],
    'travel_core.circuit_not_included' => [
        'en' => 'Not included',
        'ro' => 'Nu include',
    ],
    'travel_core.circuit_group_min_one' => [
        'en' => 'The circuit leaves with at least [n] traveller; if not enough sign up, we offer you another date or refund what you paid.',
        'ro' => 'Circuitul pleacă de la minimum [n] persoană; dacă nu se adună, îți propunem altă dată sau îți returnăm suma plătită.',
    ],
    'travel_core.circuit_group_min_few' => [
        'en' => 'The circuit leaves with at least [n] travellers; if not enough sign up, we offer you another date or refund what you paid.',
        'ro' => 'Circuitul pleacă de la minimum [n] persoane; dacă nu se adună, îți propunem altă dată sau îți returnăm suma plătită.',
    ],
    'travel_core.circuit_group_min_many' => [
        'en' => 'The circuit leaves with at least [n] travellers; if not enough sign up, we offer you another date or refund what you paid.',
        'ro' => 'Circuitul pleacă de la minimum [n] de persoane; dacă nu se adună, îți propunem altă dată sau îți returnăm suma plătită.',
    ],
    'travel_core.circuit_age_min_one' => [
        'en' => 'Travellers must be at least [n] year old.',
        'ro' => 'Turiștii trebuie să aibă cel puțin [n] an.',
    ],
    'travel_core.circuit_age_min_few' => [
        'en' => 'Travellers must be at least [n] years old.',
        'ro' => 'Turiștii trebuie să aibă cel puțin [n] ani.',
    ],
    'travel_core.circuit_age_min_many' => [
        'en' => 'Travellers must be at least [n] years old.',
        'ro' => 'Turiștii trebuie să aibă cel puțin [n] de ani.',
    ],
    'travel_core.circuit_age_max_one' => [
        'en' => 'Travellers must be at most [n] year old.',
        'ro' => 'Turiștii trebuie să aibă cel mult [n] an.',
    ],
    'travel_core.circuit_age_max_few' => [
        'en' => 'Travellers must be at most [n] years old.',
        'ro' => 'Turiștii trebuie să aibă cel mult [n] ani.',
    ],
    'travel_core.circuit_age_max_many' => [
        'en' => 'Travellers must be at most [n] years old.',
        'ro' => 'Turiștii trebuie să aibă cel mult [n] de ani.',
    ],
    // Under its title: the route, the length, the transport and the group (board 16.3,
    // components/circuit_facts.tpl).
    'travel_core.circuit_menu_excursions' => [
        'en' => 'Optional excursions',
        'ro' => 'Excursii opționale',
    ],
    'travel_core.circuit_highlights' => [
        'en' => 'Why you\'ll love this trip',
        'ro' => 'Ce te va încânta',
    ],
    'travel_core.circuit_expand_all' => [
        'en' => 'Expand all days',
        'ro' => 'Deschide toate zilele',
    ],
    'travel_core.circuit_collapse_all' => [
        'en' => 'Collapse all days',
        'ro' => 'Închide toate zilele',
    ],
    'travel_core.circuit_day_highlight' => [
        'en' => 'Highlight',
        'ro' => 'Punct de atracție',
    ],
    'travel_core.circuit_day_photo' => [
        'en' => 'Day [n], photo [m]',
        'ro' => 'Ziua [n], fotografia [m]',
    ],
    'travel_core.circuit_excursions_intro' => [
        'en' => 'Not included in the price: you book and pay for them separately.',
        'ro' => 'Nu sunt incluse în preț: se rezervă și se plătesc separat.',
    ],
    'travel_core.circuit_excursion_price' => [
        'en' => '[price] / person',
        'ro' => '[price] / persoană',
    ],
    'travel_core.circuit_price_notes' => [
        'en' => 'Discounts and supplements',
        'ro' => 'Reduceri și suplimente',
    ],
    'travel_core.circuit_documents' => [
        'en' => 'Documents',
        'ro' => 'Documente',
    ],
    'travel_core.circuit_new_tab' => [
        'en' => 'opens in a new tab',
        'ro' => 'se deschide într-o filă nouă',
    ],
    'travel_core.circuit_difficulty' => [
        'en' => 'Difficulty',
        'ro' => 'Dificultate',
    ],
    'travel_core.circuit_difficulty_1' => [
        'en' => 'Easy',
        'ro' => 'Ușor',
    ],
    'travel_core.circuit_difficulty_2' => [
        'en' => 'Light',
        'ro' => 'Lejer',
    ],
    'travel_core.circuit_difficulty_3' => [
        'en' => 'Moderate',
        'ro' => 'Moderat',
    ],
    'travel_core.circuit_difficulty_4' => [
        'en' => 'Demanding',
        'ro' => 'Solicitant',
    ],
    'travel_core.circuit_difficulty_5' => [
        'en' => 'Challenging',
        'ro' => 'Dificil',
    ],
    'travel_core.circuit_difficulty_level' => [
        'en' => 'Level [n] of 5',
        'ro' => 'Nivelul [n] din 5',
    ],
    'travel_core.circuit_hotel_stars' => [
        'en' => '[n]★ hotel',
        'ro' => 'Hotel [n]★',
    ],
    'travel_core.circuit_hotels_range' => [
        'en' => '[min]–[max]★ hotels',
        'ro' => 'Hoteluri [min]–[max]★',
    ],
    'travel_core.circuit_age_range' => [
        'en' => 'Age [min]–[max]',
        'ro' => 'Vârsta [min]–[max] ani',
    ],
    'travel_core.circuit_age_from' => [
        'en' => 'Age [n]+',
        'ro' => 'Vârsta minimă [n] ani',
    ],
    'travel_core.circuit_age_up_to' => [
        'en' => 'Age up to [n]',
        'ro' => 'Vârsta maximă [n] ani',
    ],
    'travel_core.circuit_from_per_person' => [
        'en' => '/ person',
        'ro' => '/ persoană',
    ],
    'travel_core.circuit_from_note' => [
        'en' => 'indicative price, per person for 2 adults',
        'ro' => 'preț orientativ, de persoană pentru 2 adulți',
    ],
    'travel_core.circuit_price_includes' => [
        'en' => 'What the price includes',
        'ro' => 'Ce include prețul',
    ],
    'travel_core.circuit_flight_options' => [
        'en' => 'Flight options',
        'ro' => 'Variante de zbor',
    ],
    'travel_core.circuit_transport_details' => [
        'en' => 'See the flights',
        'ro' => 'Vezi zborurile',
    ],
    'travel_core.circuit_month_title' => [
        'en' => 'Choose the month',
        'ro' => 'Alege luna',
    ],
    'travel_core.circuit_no_departures_month' => [
        'en' => 'No departure',
        'ro' => 'Fără plecare',
    ],
    'travel_core.circuit_use_flight' => [
        'en' => 'Show this flight\'s rooms',
        'ro' => 'Vezi camerele acestui zbor',
    ],
    'travel_core.circuit_flights_loading' => [
        'en' => 'Looking for the flights of this date…',
        'ro' => 'Căutăm zborurile acestei date…',
    ],
    'travel_core.circuit_flight_from_price' => [
        'en' => 'from [price]',
        'ro' => 'de la [price]',
    ],
    'travel_core.circuit_extras_at_booking' => [
        'en' => 'Optional extras, chosen when you book:',
        'ro' => 'Extra opționale, alese la rezervare:',
    ],
    'travel_core.circuit_admin_status' => [
        'en' => 'Status',
        'ro' => 'Stare',
    ],
    'travel_core.circuit_admin_active' => [
        'en' => 'Active',
        'ro' => 'Activ',
    ],
    'travel_core.circuit_admin_departures_ahead' => [
        'en' => '[n] departures ahead',
        'ro' => '[n] plecări viitoare',
    ],
    'travel_core.circuit_admin_transport_flight' => [
        'en' => 'Flight',
        'ro' => 'Avion',
    ],
    'travel_core.circuit_admin_transport_bus' => [
        'en' => 'Coach',
        'ro' => 'Autocar',
    ],
    'travel_core.circuit_admin_days_nights' => [
        'en' => '[days] days / [nights] nights',
        'ro' => '[days] zile / [nights] nopți',
    ],
    'travel_core.circuit_admin_destinations' => [
        'en' => 'Destinations',
        'ro' => 'Destinații',
    ],
    'travel_core.circuit_admin_departure_cities' => [
        'en' => 'Departure cities',
        'ro' => 'Orașe de plecare',
    ],
    'travel_core.circuit_admin_tags' => [
        'en' => 'Tags',
        'ro' => 'Etichete',
    ],
    'travel_core.circuit_admin_difficulty_value' => [
        'en' => '[level] of 5',
        'ro' => '[level] din 5',
    ],
    'travel_core.circuit_admin_travellers' => [
        'en' => '[min]–[max] travellers',
        'ro' => '[min]–[max] călători',
    ],
    'travel_core.circuit_admin_age_not_required' => [
        'en' => 'Not required',
        'ro' => 'Nu se cere',
    ],
    'travel_core.circuit_admin_accommodation' => [
        'en' => 'Accommodation',
        'ro' => 'Cazare',
    ],
    'travel_core.circuit_admin_media' => [
        'en' => 'Photos and documents',
        'ro' => 'Fotografii și documente',
    ],
    'travel_core.circuit_admin_media_value' => [
        'en' => '[photos] photos · [documents] documents',
        'ro' => '[photos] fotografii · [documents] documente',
    ],
    'travel_core.circuit_admin_not_sent' => [
        'en' => 'Not sent by the supplier',
        'ro' => 'Netrimis de furnizor',
    ],
    'travel_core.circuit_admin_itinerary' => [
        'en' => 'Itinerary · [n] days',
        'ro' => 'Program · [n] zile',
    ],
    'travel_core.circuit_admin_day' => [
        'en' => 'Day',
        'ro' => 'Ziua',
    ],
    'travel_core.circuit_admin_text' => [
        'en' => 'Text',
        'ro' => 'Text',
    ],
    'travel_core.circuit_admin_show' => [
        'en' => 'Show',
        'ro' => 'Arată',
    ],
    'travel_core.circuit_admin_none' => [
        'en' => 'None',
        'ro' => 'Niciuna',
    ],
    'travel_core.circuit_admin_no_program' => [
        'en' => 'The supplier sent no day-by-day program for this circuit.',
        'ro' => 'Furnizorul nu a trimis programul pe zile pentru acest circuit.',
    ],
    'travel_core.circuit_admin_tab' => [
        'en' => 'Circuit',
        'ro' => 'Circuit',
    ],
    'travel_core.circuit_admin_readonly' => [
        'en' => 'Read-only: this content comes from the supplier.',
        'ro' => 'Doar citire: conținutul vine de la furnizor.',
    ],
    'travel_core.circuit_admin_readonly_text' => [
        'en' => 'Every [provider] circuits sync replaces it, so it cannot be edited here. To change it, change the circuit at the supplier.',
        'ro' => 'Fiecare sincronizare a circuitelor [provider] îl înlocuiește, deci nu se poate edita aici. Pentru a-l schimba, modifică circuitul la furnizor.',
    ],
    'travel_core.circuit_admin_id' => [
        'en' => 'Supplier, circuit ID',
        'ro' => 'Furnizor, ID circuit',
    ],
    'travel_core.circuit_admin_transport' => [
        'en' => 'Transport',
        'ro' => 'Transport',
    ],
    'travel_core.circuit_admin_duration' => [
        'en' => 'Days / nights',
        'ro' => 'Zile / nopți',
    ],
    'travel_core.circuit_admin_group' => [
        'en' => 'Group size',
        'ro' => 'Mărimea grupului',
    ],
    'travel_core.circuit_admin_age' => [
        'en' => 'Age',
        'ro' => 'Vârstă',
    ],
    'travel_core.circuit_admin_day_title' => [
        'en' => 'Title',
        'ro' => 'Titlu',
    ],
    'travel_core.circuit_admin_meals' => [
        'en' => 'Meals',
        'ro' => 'Mese',
    ],
    'travel_core.circuit_admin_photos' => [
        'en' => 'Photos',
        'ro' => 'Fotografii',
    ],
    'travel_core.circuit_admin_notes' => [
        'en' => 'Notes and where the page shows them',
        'ro' => 'Note și unde le arată pagina',
    ],
    'travel_core.circuit_admin_note_title' => [
        'en' => 'Title from the supplier',
        'ro' => 'Titlu de la furnizor',
    ],
    'travel_core.circuit_admin_shown_in' => [
        'en' => 'Shown in',
        'ro' => 'Afișată în',
    ],
    'travel_core.circuit_admin_section_highlights' => [
        'en' => 'Highlights',
        'ro' => 'Puncte de atracție',
    ],
    'travel_core.circuit_admin_section_excursions' => [
        'en' => 'Optional excursions',
        'ro' => 'Excursii opționale',
    ],
    'travel_core.circuit_admin_section_prices' => [
        'en' => 'Discounts and supplements',
        'ro' => 'Reduceri și suplimente',
    ],
    'travel_core.circuit_admin_section_notes' => [
        'en' => 'Good to know',
        'ro' => 'De știut',
    ],
    'travel_core.circuit_admin_departures' => [
        'en' => 'Departures from today ([n])',
        'ro' => 'Plecări de azi încolo ([n])',
    ],
    'travel_core.circuit_admin_supplier_price' => [
        'en' => 'Supplier price, 2 adults',
        'ro' => 'Preț furnizor, 2 adulți',
    ],
    'travel_core.circuit_admin_availability' => [
        'en' => 'Availability',
        'ro' => 'Disponibilitate',
    ],
    'travel_core.circuit_admin_more_departures' => [
        'en' => '[n] more departures.',
        'ro' => 'Încă [n] plecări.',
    ],
    'travel_core.circuit_admin_no_departures' => [
        'en' => 'No departure saved: run the circuits sync.',
        'ro' => 'Nicio plecare salvată: rulează sincronizarea circuitelor.',
    ],
    'travel_core.package_admin_tab' => [
        'en' => 'Packages',
        'ro' => 'Pachete',
    ],
    'travel_core.package_admin_readonly_text' => [
        'en' => 'Every [provider] package routes sync replaces it, so it cannot be edited here. Nothing in it is saved on the product.',
        'ro' => 'Fiecare sincronizare a rutelor de pachete [provider] îl înlocuiește, deci nu se poate edita aici. Nimic de aici nu se salvează pe produs.',
    ],
    'travel_core.package_admin_id' => [
        'en' => 'Supplier, hotel ID',
        'ro' => 'Furnizor, ID hotel',
    ],
    'travel_core.package_admin_sold' => [
        'en' => 'Sold as a package',
        'ro' => 'Se vinde ca pachet',
    ],
    'travel_core.package_admin_reason_none' => [
        'en' => 'No saved package route reaches this hotel.',
        'ro' => 'Nicio rută de pachet salvată nu ajunge la acest hotel.',
    ],
    'travel_core.package_admin_reason_ended' => [
        'en' => 'Its package routes have no departure ahead.',
        'ro' => 'Rutele sale de pachet nu mai au plecări viitoare.',
    ],
    'travel_core.package_admin_on_page' => [
        'en' => 'On the hotel\'s page',
        'ro' => 'Pe pagina hotelului',
    ],
    'travel_core.package_admin_nights' => [
        'en' => 'Nights',
        'ro' => 'Nopți',
    ],
    'travel_core.package_admin_places' => [
        'en' => 'Places checked',
        'ro' => 'Locuri verificate',
    ],
    'travel_core.package_admin_place_routes' => [
        'en' => 'routes: [n]',
        'ro' => 'rute: [n]',
    ],
    'travel_core.package_admin_place_city' => [
        'en' => 'city',
        'ro' => 'oraș',
    ],
    'travel_core.package_admin_place_region' => [
        'en' => 'region',
        'ro' => 'regiune',
    ],
    'travel_core.package_admin_place_country' => [
        'en' => 'country',
        'ro' => 'țară',
    ],
    'travel_core.package_admin_place_continent' => [
        'en' => 'continent',
        'ro' => 'continent',
    ],
    'travel_core.package_admin_place_destination' => [
        'en' => 'destination',
        'ro' => 'destinație',
    ],
    'travel_core.package_admin_no_place' => [
        'en' => 'Not known: the supplier has no active record of this hotel with its place.',
        'ro' => 'Necunoscut: furnizorul nu are o înregistrare activă a acestui hotel, cu locul lui.',
    ],
    'travel_core.package_admin_season' => [
        'en' => 'Season',
        'ro' => 'Sezon',
    ],
    'travel_core.package_admin_next' => [
        'en' => 'Next departure',
        'ro' => 'Următoarea plecare',
    ],
    'travel_core.package_admin_prices' => [
        'en' => 'Prices',
        'ro' => 'Prețuri',
    ],
    'travel_core.package_admin_prices_live' => [
        'en' => 'Asked live on the hotel\'s page; none are stored.',
        'ro' => 'Se cer pe loc, pe pagina hotelului; nu se salvează.',
    ],
    'travel_core.package_admin_synced' => [
        'en' => 'Routes synced',
        'ro' => 'Rute sincronizate',
    ],
    'travel_core.package_admin_never' => [
        'en' => 'Never',
        'ro' => 'Niciodată',
    ],
    'travel_core.package_admin_explain' => [
        'en' => 'Package routes go only where the supplier flies or drives. When one reaches a place checked, the next routes sync adds “By coach” or “By plane” to the hotel\'s page and fills in this tab.',
        'ro' => 'Rutele de pachete merg doar unde zboară sau circulă furnizorul. Când una ajunge într-un loc verificat, următoarea sincronizare a rutelor adaugă „Cu autocarul” sau „Cu avionul” pe pagina hotelului și completează această filă.',
    ],
    'travel_core.package_admin_routes' => [
        'en' => 'Routes · [n]',
        'ro' => 'Rute · [n]',
    ],
    'travel_core.package_admin_from' => [
        'en' => 'From',
        'ro' => 'Din',
    ],
    'travel_core.package_admin_to' => [
        'en' => 'To',
        'ro' => 'Spre',
    ],
    'travel_core.package_admin_departures' => [
        'en' => 'Departures ahead',
        'ro' => 'Plecări viitoare',
    ],
    'travel_core.package_admin_first_last' => [
        'en' => 'First → last',
        'ro' => 'Prima → ultima',
    ],
    'travel_core.package_admin_none_ahead' => [
        'en' => 'none ahead',
        'ro' => 'niciuna viitoare',
    ],
    'travel_core.package_admin_by_month' => [
        'en' => 'Departures by month · [n]',
        'ro' => 'Plecări pe luni · [n]',
    ],
    'travel_core.package_admin_route' => [
        'en' => 'Route',
        'ro' => 'Rută',
    ],
    'travel_core.package_admin_total' => [
        'en' => 'Total',
        'ro' => 'Total',
    ],
    'travel_core.package_admin_all' => [
        'en' => 'All',
        'ro' => 'Toate',
    ],
    'travel_core.circuit_route' => [
        'en' => 'Route',
        'ro' => 'Traseu',
    ],
    'travel_core.circuit_days_one' => [
        'en' => '[n] day',
        'ro' => '[n] zi',
    ],
    'travel_core.circuit_days_few' => [
        'en' => '[n] days',
        'ro' => '[n] zile',
    ],
    'travel_core.circuit_days_many' => [
        'en' => '[n] days',
        'ro' => '[n] de zile',
    ],
    'travel_core.circuit_flight' => [
        'en' => 'Flight',
        'ro' => 'Avion',
    ],
    'travel_core.circuit_flight_from' => [
        'en' => 'Flight from [city]',
        'ro' => 'Avion din [city]',
    ],
    'travel_core.circuit_bus' => [
        'en' => 'Coach',
        'ro' => 'Autocar',
    ],
    'travel_core.circuit_bus_from' => [
        'en' => 'Coach from [city]',
        'ro' => 'Autocar din [city]',
    ],
    'travel_core.circuit_departs_from' => [
        'en' => 'Departure from [city]',
        'ro' => 'Plecare din [city]',
    ],
    'travel_core.circuit_group_range_one' => [
        'en' => 'Group of [min]–[max] person',
        'ro' => 'Grup [min]–[max] persoană',
    ],
    'travel_core.circuit_group_range_few' => [
        'en' => 'Group of [min]–[max] people',
        'ro' => 'Grup [min]–[max] persoane',
    ],
    'travel_core.circuit_group_range_many' => [
        'en' => 'Group of [min]–[max] people',
        'ro' => 'Grup [min]–[max] de persoane',
    ],
    'travel_core.circuit_group_from_one' => [
        'en' => 'Group of at least [n] person',
        'ro' => 'Grup de minimum [n] persoană',
    ],
    'travel_core.circuit_group_from_few' => [
        'en' => 'Group of at least [n] people',
        'ro' => 'Grup de minimum [n] persoane',
    ],
    'travel_core.circuit_group_from_many' => [
        'en' => 'Group of at least [n] people',
        'ro' => 'Grup de minimum [n] de persoane',
    ],
    'travel_core.circuit_group_up_to_one' => [
        'en' => 'Group of up to [n] person',
        'ro' => 'Grup de maximum [n] persoană',
    ],
    'travel_core.circuit_group_up_to_few' => [
        'en' => 'Group of up to [n] people',
        'ro' => 'Grup de maximum [n] persoane',
    ],
    'travel_core.circuit_group_up_to_many' => [
        'en' => 'Group of up to [n] people',
        'ro' => 'Grup de maximum [n] de persoane',
    ],
    // The hotel's page in a package mode (board 16.2, PackageBar.jsx, PackageRooms.jsx).
    'travel_core.package_switch_label' => [
        'en' => 'How you travel',
        'ro' => 'Cum călătorești',
    ],
    'travel_core.package_stay_only' => [
        'en' => 'Accommodation only',
        'ro' => 'Doar cazare',
    ],
    'travel_core.package_by_bus' => [
        'en' => 'By coach',
        'ro' => 'Cu autocarul',
    ],
    'travel_core.package_by_plane' => [
        'en' => 'By plane',
        'ro' => 'Cu avionul',
    ],
    'travel_core.package_nights' => [
        'en' => 'Nights',
        'ro' => 'Nopți',
    ],
    'travel_core.package_prices_note_flight' => [
        'en' => 'Total prices for [party], with the return flight and the accommodation.',
        'ro' => 'Prețuri totale pentru [party], cu zborul dus-întors și cazarea.',
    ],
    'travel_core.package_prices_note_bus' => [
        'en' => 'Total prices for [party], with the return coach trip and the accommodation.',
        'ro' => 'Prețuri totale pentru [party], cu autocarul dus-întors și cazarea.',
    ],
    'travel_core.package_rooms_title' => [
        'en' => 'Rooms and prices',
        'ro' => 'Camere și prețuri',
    ],
    'travel_core.package_same_transport' => [
        'en' => 'the transport is the same for every room',
        'ro' => 'transportul e același pentru toate camerele',
    ],
    'travel_core.package_flight_choice' => [
        'en' => '[count] flights leave that day: choose the room under the flight you want.',
        'ro' => 'În ziua aceea pleacă [count] zboruri: alege camera sub zborul dorit.',
    ],
    'travel_core.package_included_flight' => [
        'en' => 'Included: the return flight · [nights] at the hotel',
        'ro' => 'Inclus: zborul dus-întors · [nights] de cazare',
    ],
    'travel_core.package_included_bus' => [
        'en' => 'Included: a coach seat, return · [nights] at the hotel',
        'ro' => 'Inclus: loc în autocar dus-întors · [nights] de cazare',
    ],
    'travel_core.package_direct' => [
        'en' => 'direct',
        'ro' => 'direct',
    ],
    'travel_core.package_with_stops' => [
        'en' => 'with a stop',
        'ro' => 'cu escală',
    ],
    'travel_core.package_loading_rooms' => [
        'en' => 'Looking for the prices of this departure… it can take up to half a minute.',
        'ro' => 'Căutăm prețurile pentru această plecare… poate dura până la jumătate de minut.',
    ],
    // The providers' scheduled-jobs cards (components/jobs_card.tpl, job_row.tpl,
    // run_job.tpl, commands_card.tpl) and the schedule words of Cron\CronJobPlan.
    'travel_core.jobs_title' => [
        'en' => 'Scheduled jobs',
        'ro' => 'Joburi programate',
    ],
    'travel_core.jobs_intro' => [
        'en' => 'In the order the jobs run: each stage needs the one before it. Run works as a signed-in admin action, so the cron key stays out of the address bar. ⋯ › Run cron URL opens the job\'s cron address, real key included, in a new window, and the browser keeps it in its history; the copy items give the crontab line, URL or CLI command with the real key.',
        'ro' => 'În ordinea în care rulează: fiecare etapă are nevoie de cea dinainte. Rulează funcționează ca acțiune de administrator autentificat, așa că cheia cron nu apare în bara de adrese. ⋯ › Rulează cron URL deschide adresa cron a jobului, cu cheia reală, într-o fereastră nouă, iar browserul o păstrează în istoric; opțiunile de copiere dau linia crontab, URL-ul sau comanda CLI, cu cheia reală.',
    ],
    'travel_core.jobs_col_job' => [
        'en' => 'Job',
        'ro' => 'Job',
    ],
    'travel_core.jobs_col_schedule' => [
        'en' => 'Schedule',
        'ro' => 'Program',
    ],
    'travel_core.jobs_col_last_run' => [
        'en' => 'Last run',
        'ro' => 'Ultima rulare',
    ],
    'travel_core.jobs_col_actions' => [
        'en' => 'Actions',
        'ro' => 'Acțiuni',
    ],
    'travel_core.jobs_recommended' => [
        'en' => 'Recommended',
        'ro' => 'Recomandat',
    ],
    'travel_core.jobs_sched_every_minutes' => [
        'en' => 'Every [n] min',
        'ro' => 'La fiecare [n] min',
    ],
    'travel_core.jobs_sched_hourly' => [
        'en' => 'Hourly at :[minute]',
        'ro' => 'Din oră în oră, la :[minute]',
    ],
    'travel_core.jobs_sched_every_hours' => [
        'en' => 'Every [n] hours at :[minute]',
        'ro' => 'La fiecare [n] ore, la :[minute]',
    ],
    'travel_core.jobs_sched_daily' => [
        'en' => 'Daily [time]',
        'ro' => 'Zilnic [time]',
    ],
    'travel_core.jobs_sched_twice_daily' => [
        'en' => 'Daily [time] and [time2]',
        'ro' => 'Zilnic [time] și [time2]',
    ],
    'travel_core.jobs_sched_every_days' => [
        'en' => 'Every [n] days, [time]',
        'ro' => 'La fiecare [n] zile, [time]',
    ],
    'travel_core.jobs_sched_monthly' => [
        'en' => 'Monthly on day [day], [time]',
        'ro' => 'Lunar, pe data de [day], [time]',
    ],
    'travel_core.jobs_sched_weekly_sun' => [
        'en' => 'Sundays [time]',
        'ro' => 'Duminica [time]',
    ],
    'travel_core.jobs_sched_weekly_mon' => [
        'en' => 'Mondays [time]',
        'ro' => 'Lunea [time]',
    ],
    'travel_core.jobs_sched_weekly_tue' => [
        'en' => 'Tuesdays [time]',
        'ro' => 'Marțea [time]',
    ],
    'travel_core.jobs_sched_weekly_wed' => [
        'en' => 'Wednesdays [time]',
        'ro' => 'Miercurea [time]',
    ],
    'travel_core.jobs_sched_weekly_thu' => [
        'en' => 'Thursdays [time]',
        'ro' => 'Joia [time]',
    ],
    'travel_core.jobs_sched_weekly_fri' => [
        'en' => 'Fridays [time]',
        'ro' => 'Vinerea [time]',
    ],
    'travel_core.jobs_sched_weekly_sat' => [
        'en' => 'Saturdays [time]',
        'ro' => 'Sâmbăta [time]',
    ],
    'travel_core.jobs_sched_raw' => [
        'en' => '[cron]',
        'ro' => '[cron]',
    ],
    'travel_core.jobs_sched_on_demand' => [
        'en' => 'On demand',
        'ro' => 'La cerere',
    ],
    'travel_core.jobs_state_ok' => [
        'en' => 'On time',
        'ro' => 'La timp',
    ],
    'travel_core.jobs_state_late' => [
        'en' => 'Late',
        'ro' => 'Întârziat',
    ],
    'travel_core.jobs_state_failed' => [
        'en' => 'Failed',
        'ro' => 'Eșuat',
    ],
    'travel_core.jobs_state_running' => [
        'en' => 'Running',
        'ro' => 'Rulează',
    ],
    'travel_core.jobs_state_stalled' => [
        'en' => 'Stalled',
        'ro' => 'Blocat',
    ],
    'travel_core.jobs_state_never' => [
        'en' => 'No runs yet',
        'ro' => 'Nicio rulare încă',
    ],
    'travel_core.jobs_finished_at' => [
        'en' => 'Finished [date]',
        'ro' => 'Terminat [date]',
    ],
    // How long ago a job's last run finished, beside its state (CronJobPlan::ago(); CS-Cart's plural: the count passed as [$n]).
    'travel_core.jobs_ago_now' => [
        'en' => 'just now',
        'ro' => 'chiar acum',
    ],
    'travel_core.jobs_ago_minutes' => [
        'en' => '[n] minute ago|[n] minutes ago',
        'ro' => 'acum [n] minut|acum [n] minute|acum [n] de minute',
    ],
    'travel_core.jobs_ago_hours' => [
        'en' => '[n] hour ago|[n] hours ago',
        'ro' => 'acum [n] oră|acum [n] ore|acum [n] de ore',
    ],
    'travel_core.jobs_ago_days' => [
        'en' => '[n] day ago|[n] days ago',
        'ro' => 'acum [n] zi|acum [n] zile|acum [n] de zile',
    ],
    'travel_core.jobs_started_at' => [
        'en' => 'Started [date]',
        'ro' => 'Pornit [date]',
    ],
    'travel_core.jobs_stalled_hint' => [
        'en' => 'Started [date] and never finished',
        'ro' => 'Pornit [date] și neterminat',
    ],
    'travel_core.jobs_run' => [
        'en' => 'Run',
        'ro' => 'Rulează',
    ],
    'travel_core.jobs_more_actions' => [
        'en' => 'More actions',
        'ro' => 'Mai multe acțiuni',
    ],
    // ⋯ › Run cron URL: the job's cron address, opened in a new window (job_row.tpl).
    'travel_core.jobs_run_url' => [
        'en' => 'Run cron URL',
        'ro' => 'Rulează cron URL',
    ],
    'travel_core.jobs_run_url_hint' => [
        'en' => 'New window, with the real address and key',
        'ro' => 'Fereastră nouă, cu adresa și cheia reale',
    ],
    // A run started from the job's row (cron-jobs.js): its log, and what the row says when the page cannot follow it.
    'travel_core.jobs_view_log' => [
        'en' => 'View log',
        'ro' => 'Vezi jurnalul',
    ],
    'travel_core.jobs_log_title' => [
        'en' => 'Run log: [job]',
        'ro' => 'Jurnalul rulării: [job]',
    ],
    'travel_core.jobs_log_copy' => [
        'en' => 'Copy log',
        'ro' => 'Copiază jurnalul',
    ],
    'travel_core.jobs_log_close' => [
        'en' => 'Close',
        'ro' => 'Închide',
    ],
    'travel_core.jobs_log_empty' => [
        'en' => 'Nothing printed yet.',
        'ro' => 'Nimic afișat încă.',
    ],
    'travel_core.jobs_run_not_started' => [
        'en' => 'The run did not start. Reload the page and try again.',
        'ro' => 'Rularea nu a pornit. Reîncarcă pagina și încearcă din nou.',
    ],
    'travel_core.jobs_run_lost' => [
        'en' => 'The page lost touch with the run. The job may still be running: its row updates by itself.',
        'ro' => 'Pagina a pierdut legătura cu rularea. Jobul poate rula în continuare: rândul lui se actualizează singur.',
    ],
    'travel_core.jobs_copy_crontab_line' => [
        'en' => 'Copy crontab line',
        'ro' => 'Copiază linia crontab',
    ],
    'travel_core.jobs_copy_url' => [
        'en' => 'Copy URL',
        'ro' => 'Copiază URL-ul',
    ],
    'travel_core.jobs_copy_cli' => [
        'en' => 'Copy CLI command',
        'ro' => 'Copiază comanda CLI',
    ],
    'travel_core.jobs_copied' => [
        'en' => 'Copied',
        'ro' => 'Copiat',
    ],
    'travel_core.jobs_copy_failed' => [
        'en' => 'Copy failed',
        'ro' => 'Copierea a eșuat',
    ],
    'travel_core.jobs_check_status' => [
        'en' => 'Check status',
        'ro' => 'Verifică starea',
    ],
    'travel_core.jobs_force_full' => [
        'en' => 'Force full sync',
        'ro' => 'Forțează sincronizarea completă',
    ],
    'travel_core.jobs_force_full_confirm' => [
        'en' => 'Run a full sync of [job] now? It re-reads every hotel and makes many API calls.',
        'ro' => 'Rulezi acum sincronizarea completă pentru [job]? Recitește toate hotelurile și face multe apeluri API.',
    ],
    'travel_core.jobs_redo_all' => [
        'en' => 'Redo all hotels',
        'ro' => 'Refă toate hotelurile',
    ],
    'travel_core.jobs_redo_all_confirm' => [
        'en' => 'Run [job] again for every hotel, including the ones already done? It continues in the scheduled runs until every hotel is done.',
        'ro' => 'Rulezi din nou [job] pentru fiecare hotel, inclusiv pentru cele deja făcute? Continuă în rulările programate până termină toate hotelurile.',
    ],
    'travel_core.jobs_reset_progress' => [
        'en' => 'Reset progress…',
        'ro' => 'Resetează progresul…',
    ],
    'travel_core.jobs_reset_confirm' => [
        'en' => 'Reset the progress of [job]? Its next run starts again from the first hotel.',
        'ro' => 'Resetezi progresul pentru [job]? Următoarea rulare începe din nou de la primul hotel.',
    ],
    'travel_core.jobs_menu_needs_key' => [
        'en' => 'Set the cron key in Travel Core to run the cron URL or copy the commands.',
        'ro' => 'Setează cheia cron în Travel Core ca să rulezi URL-ul cron sau să copiezi comenzile.',
    ],
    'travel_core.jobs_on_demand_title' => [
        'en' => 'Other jobs, run on demand ([n])',
        'ro' => 'Alte joburi, rulate la cerere ([n])',
    ],
    'travel_core.jobs_commands_title' => [
        'en' => 'Cron commands',
        'ro' => 'Comenzi cron',
    ],
    'travel_core.jobs_commands_hint' => [
        'en' => 'CLI (php): paste into the server crontab or cPanel → Cron Jobs. URL: for a cron service; add each one at the time shown.',
        'ro' => 'CLI (php): lipește în crontab-ul serverului sau în cPanel → Cron Jobs. URL: pentru un serviciu cron; adaugă fiecare adresă la ora arătată.',
    ],
    'travel_core.jobs_commands_count' => [
        'en' => '[n] command|[n] commands',
        'ro' => '[n] comandă|[n] comenzi|[n] de comenzi',
    ],
    'travel_core.jobs_commands_for' => [
        'en' => 'for a crontab or a cron service',
        'ro' => 'pentru crontab sau un serviciu cron',
    ],
    // Needs attention's one line for the jobs the cron no longer runs
    // (components/cron_stopped.tpl, Cron\CronStoppedAlert): stopped, or running
    // but not every job; each {a|b} is DestinationPicker::plurals()'s.
    'travel_core.jobs_stopped_title' => [
        'en' => 'The cron seems to have stopped:',
        'ro' => 'Cronul pare oprit:',
    ],
    'travel_core.jobs_skipped_title' => [
        'en' => 'The cron runs, but not every job:',
        'ro' => 'Cronul rulează, dar nu toate joburile:',
    ],
    'travel_core.jobs_stopped_late' => [
        'en' => '[late] {job is|jobs are} late.',
        'ro' => '[late] {job este întârziat|joburi sunt întârziate|de joburi sunt întârziate}.',
    ],
    'travel_core.jobs_stopped_late_never_one' => [
        'en' => '[late] {job is|jobs are} late, and [job] has never run.',
        'ro' => '[late] {job este întârziat|joburi sunt întârziate|de joburi sunt întârziate}, iar [job] n-a rulat niciodată.',
    ],
    'travel_core.jobs_stopped_late_never_many' => [
        'en' => '[late] {job is|jobs are} late, and [never] have never run.',
        'ro' => '[late] {job este întârziat|joburi sunt întârziate|de joburi sunt întârziate}, iar [never] n-au rulat niciodată.',
    ],
    'travel_core.jobs_stopped_last' => [
        'en' => 'The cron\'s last run finished on [date].',
        'ro' => 'Ultima rulare din cron s-a terminat la [date].',
    ],
    'travel_core.jobs_stopped_check' => [
        'en' => 'Check the cron commands',
        'ro' => 'Verifică comenzile cron',
    ],
    'travel_core.jobs_stopped_show' => [
        'en' => 'See the [n] {job|jobs}',
        'ro' => 'Vezi cele [n] {job|joburi|de joburi}',
    ],
    // How long a run took (Cron\RunDuration): seconds, minutes and seconds, hours and minutes.
    'travel_core.duration_s' => [
        'en' => '[s] s',
        'ro' => '[s] s',
    ],
    'travel_core.duration_min' => [
        'en' => '[m] min',
        'ro' => '[m] min',
    ],
    'travel_core.duration_min_s' => [
        'en' => '[m] min [s] s',
        'ro' => '[m] min [s] s',
    ],
    'travel_core.duration_h' => [
        'en' => '[h] h',
        'ro' => '[h] h',
    ],
    'travel_core.duration_h_min' => [
        'en' => '[h] h [m] min',
        'ro' => '[h] h [m] min',
    ],
    'travel_core.jobs_format_label' => [
        'en' => 'Command format',
        'ro' => 'Formatul comenzii',
    ],
    'travel_core.jobs_format_cli' => [
        'en' => 'CLI (php)',
        'ro' => 'CLI (php)',
    ],
    'travel_core.jobs_format_url' => [
        'en' => 'URL',
        'ro' => 'URL',
    ],
    'travel_core.jobs_plan_label' => [
        'en' => 'Plan',
        'ro' => 'Plan',
    ],
    'travel_core.jobs_copy_all' => [
        'en' => 'Copy all',
        'ro' => 'Copiază tot',
    ],
    'travel_core.jobs_key_hidden_note' => [
        'en' => 'The key is hidden here; Copy copies the real one. Anyone with the key can start these jobs; rotate it on Travel Core → Tools.',
        'ro' => 'Cheia e ascunsă aici; Copiază copiază cheia reală. Oricine are cheia poate porni aceste joburi; o poți schimba în Travel Core → Instrumente.',
    ],
    'travel_core.jobs_open_tools' => [
        'en' => 'Open Travel Core → Tools',
        'ro' => 'Deschide Travel Core → Instrumente',
    ],
    'travel_core.jobs_no_key_title' => [
        'en' => 'No cron key is set',
        'ro' => 'Nu este setată nicio cheie cron',
    ],
    'travel_core.jobs_no_key_body' => [
        'en' => 'Scheduled runs are refused until the shared cron key is set in Travel Core. Run still works from here.',
        'ro' => 'Rulările programate sunt refuzate până când cheia cron comună este setată în Travel Core. Rulează funcționează în continuare de aici.',
    ],
    'travel_core.jobs_set_key' => [
        'en' => 'Generate one on Travel Core → Tools',
        'ro' => 'Generează una în Travel Core → Instrumente',
    ],
    // The jobs' tile in a provider's At a glance row (components/jobs_tile.tpl).
    'travel_core.jobs_tile_failing' => [
        'en' => 'Failing: [n]',
        'ro' => 'Eșuează: [n]',
    ],
    'travel_core.jobs_tile_late' => [
        'en' => 'Late: [n]',
        'ro' => 'Întârziate: [n]',
    ],
    'travel_core.jobs_tile_never' => [
        'en' => 'No runs yet: [n]',
        'ro' => 'Încă nerulate: [n]',
    ],
    'travel_core.jobs_tile_ok' => [
        'en' => 'All on time',
        'ro' => 'Toate la timp',
    ],
    'travel_core.jobs_tile_note' => [
        'en' => 'On time: [ok] · late: [late] · no runs yet: [never]',
        'ro' => 'La timp: [ok] · întârziate: [late] · încă nerulate: [never]',
    ],
    'travel_core.jobs_tile_open' => [
        'en' => 'See the jobs ↓',
        'ro' => 'Vezi joburile ↓',
    ],
    'travel_core.package_searching' => [
        'en' => 'Searching…',
        'ro' => 'Se caută…',
    ],
    // Storefront labels that lived only in the .po files, which CS-Cart reads
    // at install: on a store installed before them they printed as raw keys
    // ("_travel_core.total_price"). TemplateLangKeysSeededTest keeps every
    // travel_core label an add-on's template uses in a seeded source.
    'travel_core.total_price' => [
        'en' => 'Total price',
        'ro' => 'Preț total',
    ],
    'travel_core.payment_terms' => [
        'en' => 'Terms of Payment',
        'ro' => 'Termeni de plată',
    ],
    'travel_core.cancellation_policy' => [
        'en' => 'Cancellation Policy',
        'ro' => 'Politica de anulare',
    ],
    'travel_core.days' => [
        'en' => 'days',
        'ro' => 'zile',
    ],
    'travel_core.must_be_under_18' => [
        'en' => 'Must be under 18 years old.',
        'ro' => 'Trebuie să aibă sub 18 ani.',
    ],
    // An adult's minimum age (Services\AdultAge): the server's notification,
    // and the inline message under an adult's date of birth ([age] = the
    // age that date gives at check-in, with its unit: "17 ani", "1 an").
    'travel_core.adult_must_be_18' => [
        'en' => 'An adult must be at least 18 years old on the check-in date. Add younger travellers as children, with their age.',
        'ro' => 'Un adult trebuie să aibă cel puțin 18 ani la data check-in-ului. Adăugați turiștii mai tineri drept copii, cu vârsta lor.',
    ],
    'travel_core.adult_too_young' => [
        'en' => 'At check-in this guest will be [age] old: an adult must be at least 18.',
        'ro' => 'La check-in, turistul va avea [age]: un adult trebuie să aibă cel puțin 18 ani.',
    ],
    'travel_core.child_age_mismatch' => [
        'en' => 'The child [guest] will be [actual] years old at check-in, but the offer was priced for age [declared]. The search was re-run with the correct ages — please choose an offer again.',
        'ro' => 'Copilul [guest] va avea [actual] ani la check-in, dar oferta a fost calculată pentru [declared] ani. Căutarea a fost refăcută cu vârstele corecte — vă rugăm să alegeți din nou o ofertă.',
    ],
    // Feature Mappings › Circuits tab (the circuit facts mapped to CS-Cart features).
    'travel_core.fmc_tab_hotels' => [
        'en' => 'Hotels',
        'ro' => 'Hoteluri',
    ],
    'travel_core.fmc_tab_circuits' => [
        'en' => 'Circuits',
        'ro' => 'Circuite',
    ],
    'travel_core.fmc_tab_packages' => [
        'en' => 'Packages',
        'ro' => 'Pachete',
    ],
    'travel_core.fmc_intro' => [
        'en' => 'Choose the CS-Cart feature each circuit detail is written to. The feature keeps its own style (number, text or a list of values), so the storefront filters stay the ones you set up in CS-Cart.',
        'ro' => 'Alegeți caracteristica CS-Cart în care se scrie fiecare detaliu al circuitului. Caracteristica își păstrează stilul (număr, text sau listă de valori), deci filtrele din magazin rămân cele configurate în CS-Cart.',
    ],
    'travel_core.fmc_col_fact' => [
        'en' => 'Circuit detail',
        'ro' => 'Detaliu circuit',
    ],
    'travel_core.fmc_col_feature' => [
        'en' => 'CS-Cart feature',
        'ro' => 'Caracteristică CS-Cart',
    ],
    'travel_core.fmc_col_type' => [
        'en' => 'Style it needs',
        'ro' => 'Stilul necesar',
    ],
    'travel_core.fmc_col_rule' => [
        'en' => 'How the value is made',
        'ro' => 'Cum se formează valoarea',
    ],
    'travel_core.fmc_not_mapped' => [
        'en' => 'Not mapped',
        'ro' => 'Nemapat',
    ],
    'travel_core.fmc_not_linked' => [
        'en' => 'Not linked',
        'ro' => 'Nelegat',
    ],
    'travel_core.fmc_field_transport' => [
        'en' => 'Transport',
        'ro' => 'Transport',
    ],
    'travel_core.fmc_field_duration' => [
        'en' => 'Duration (nights)',
        'ro' => 'Durată (nopți)',
    ],
    'travel_core.fmc_field_countries' => [
        'en' => 'Countries visited',
        'ro' => 'Țări vizitate',
    ],
    'travel_core.fmc_field_month' => [
        'en' => 'Departure month',
        'ro' => 'Luna plecării',
    ],
    'travel_core.fmc_field_departure_city' => [
        'en' => 'Departure city',
        'ro' => 'Oraș de plecare',
    ],
    'travel_core.fmc_field_tags' => [
        'en' => 'Tags',
        'ro' => 'Etichete',
    ],
    'travel_core.fmc_rule_transport' => [
        'en' => 'The value you link below to flight and to bus. An unlinked one is left out.',
        'ro' => 'Valoarea pe care o legați mai jos de flight și de bus. Una nelegată este lăsată deoparte.',
    ],
    'travel_core.fmc_rule_duration' => [
        'en' => 'The number of nights, in the feature\'s own style: the number for a Number feature, the matching value of a list (e.g. "7 nights"; created when missing).',
        'ro' => 'Numărul de nopți, în stilul caracteristicii: numărul pentru o caracteristică Număr, valoarea potrivită dintr-o listă (ex. „7 nopți”; creată dacă lipsește).',
    ],
    'travel_core.fmc_rule_countries' => [
        'en' => 'Each destination is looked up in the static destinations and rolled up to its country. A missing value is created.',
        'ro' => 'Fiecare destinație este căutată în destinațiile statice și ridicată la țara ei. O valoare lipsă este creată.',
    ],
    'travel_core.fmc_rule_month' => [
        'en' => 'The months with a departure still on sale, as the values you link below. Refreshed on each circuits sync.',
        'ro' => 'Lunile cu o plecare încă la vânzare, ca valorile pe care le legați mai jos. Actualizate la fiecare sincronizare a circuitelor.',
    ],
    'travel_core.fmc_rule_departure_city' => [
        'en' => 'The cities the circuit leaves from, as the provider prices them. A missing value is created.',
        'ro' => 'Orașele din care pleacă circuitul, așa cum le tarifează furnizorul. O valoare lipsă este creată.',
    ],
    'travel_core.fmc_rule_tags' => [
        'en' => 'The provider\'s tags, by name. A missing value is created.',
        'ro' => 'Etichetele furnizorului, după nume. O valoare lipsă este creată.',
    ],
    'travel_core.fmc_type_S' => [
        'en' => 'List, one value',
        'ro' => 'Listă, o valoare',
    ],
    'travel_core.fmc_type_N' => [
        'en' => 'Number list, one value',
        'ro' => 'Listă de numere, o valoare',
    ],
    'travel_core.fmc_type_E' => [
        'en' => 'List, one value',
        'ro' => 'Listă, o valoare',
    ],
    'travel_core.fmc_type_M' => [
        'en' => 'Checkboxes, several values',
        'ro' => 'Căsuțe, mai multe valori',
    ],
    'travel_core.fmc_type_O' => [
        'en' => 'Number',
        'ro' => 'Număr',
    ],
    'travel_core.fmc_type_T' => [
        'en' => 'Text',
        'ro' => 'Text',
    ],
    'travel_core.fmc_transport_values' => [
        'en' => 'Transport values',
        'ro' => 'Valori pentru transport',
    ],
    'travel_core.fmc_month_values' => [
        'en' => 'Month values',
        'ro' => 'Valori pentru lună',
    ],
    'travel_core.fmc_month_hint' => [
        'en' => 'Link each calendar month to one of the values you filled in on the feature (e.g. "May" or "May 2027").',
        'ro' => 'Legați fiecare lună calendaristică de una dintre valorile completate la caracteristică (ex. „Mai” sau „Mai 2027”).',
    ],
    'travel_core.fmc_values_first' => [
        'en' => 'Choose its feature above and save; the feature\'s values then appear here to be linked. If none appear, first add values to the feature in Products › Features.',
        'ro' => 'Alegeți caracteristica mai sus și salvați; valorile ei apar apoi aici pentru a fi legate. Dacă nu apare niciuna, adăugați mai întâi valori caracteristicii în Produse › Caracteristici.',
    ],
    'travel_core.fmc_saved' => [
        'en' => 'The circuit feature mapping was saved.',
        'ro' => 'Maparea caracteristicilor de circuit a fost salvată.',
    ],
    'travel_core.fmc_apply' => [
        'en' => 'Apply to all circuits',
        'ro' => 'Aplică tuturor circuitelor',
    ],
    'travel_core.fmc_apply_hint' => [
        'en' => 'Writes the mapped features to every circuit product now. The circuits sync does it too.',
        'ro' => 'Scrie acum caracteristicile mapate la fiecare produs de circuit. O face și sincronizarea circuitelor.',
    ],
    'travel_core.fmc_apply_confirm' => [
        'en' => 'Write the mapped features to every circuit product now?',
        'ro' => 'Scrieți acum caracteristicile mapate la fiecare produs de circuit?',
    ],
    'travel_core.fmc_applied' => [
        'en' => 'Features written for [count] circuit products.',
        'ro' => 'Caracteristici scrise pentru [count] produse de circuit.',
    ],
    'travel_core.fmc_nothing_mapped' => [
        'en' => 'No feature is mapped yet: choose at least one and save.',
        'ro' => 'Nicio caracteristică nu este mapată încă: alegeți cel puțin una și salvați.',
    ],
    'travel_core.fmc_month_1' => [
        'en' => 'January',
        'ro' => 'Ianuarie',
    ],
    'travel_core.fmc_month_2' => [
        'en' => 'February',
        'ro' => 'Februarie',
    ],
    'travel_core.fmc_month_3' => [
        'en' => 'March',
        'ro' => 'Martie',
    ],
    'travel_core.fmc_month_4' => [
        'en' => 'April',
        'ro' => 'Aprilie',
    ],
    'travel_core.fmc_month_5' => [
        'en' => 'May',
        'ro' => 'Mai',
    ],
    'travel_core.fmc_month_6' => [
        'en' => 'June',
        'ro' => 'Iunie',
    ],
    'travel_core.fmc_month_7' => [
        'en' => 'July',
        'ro' => 'Iulie',
    ],
    'travel_core.fmc_month_8' => [
        'en' => 'August',
        'ro' => 'August',
    ],
    'travel_core.fmc_month_9' => [
        'en' => 'September',
        'ro' => 'Septembrie',
    ],
    'travel_core.fmc_month_10' => [
        'en' => 'October',
        'ro' => 'Octombrie',
    ],
    'travel_core.fmc_month_11' => [
        'en' => 'November',
        'ro' => 'Noiembrie',
    ],
    'travel_core.fmc_month_12' => [
        'en' => 'December',
        'ro' => 'Decembrie',
    ],
    'travel_core.fmc_ungrouped' => [
        'en' => 'Ungrouped features',
        'ro' => 'Caracteristici fără grup',
    ],
    'travel_core.fmc_field_included' => [
        'en' => 'Included in the price',
        'ro' => 'Inclus în preț',
    ],
    'travel_core.fmc_field_not_included' => [
        'en' => 'Not included in the price',
        'ro' => 'Neinclus în preț',
    ],
    'travel_core.fmc_rule_included' => [
        'en' => 'Each "included" item of the circuit, by its title, as one value of the feature (use a checkbox feature). A missing value is created; a title is cut at 255 letters.',
        'ro' => 'Fiecare element „inclus” al circuitului, după titlu, ca o valoare a caracteristicii (folosiți o caracteristică cu căsuțe). O valoare lipsă este creată; un titlu este tăiat la 255 de litere.',
    ],
    'travel_core.fmc_rule_not_included' => [
        'en' => 'Each "not included" item of the circuit, by its title, as one value of the feature (use a checkbox feature). A missing value is created; a title is cut at 255 letters.',
        'ro' => 'Fiecare element „neinclus” al circuitului, după titlu, ca o valoare a caracteristicii (folosiți o caracteristică cu căsuțe). O valoare lipsă este creată; un titlu este tăiat la 255 de litere.',
    ],
    'travel_core.fmc_field_difficulty' => [
        'en' => 'Difficulty',
        'ro' => 'Dificultate',
    ],
    'travel_core.fmc_field_group_size' => [
        'en' => 'Group size',
        'ro' => 'Mărimea grupului',
    ],
    'travel_core.fmc_field_stars' => [
        'en' => 'Hotel stars',
        'ro' => 'Stelele hotelurilor',
    ],
    'travel_core.fmc_rule_difficulty' => [
        'en' => 'The level, 1 (easy) to 5 (challenging), in the feature\'s own style: the number for a Number feature, the matching value of a list (e.g. „3 – Moderate”, or a value named „Moderate”; created when missing).',
        'ro' => 'Nivelul, de la 1 (ușor) la 5 (dificil), în stilul caracteristicii: numărul pentru o caracteristică Număr, valoarea potrivită dintr-o listă (de ex. „3 – Moderat” sau o valoare numită „Moderat”; creată dacă lipsește).',
    ],
    'travel_core.fmc_rule_group_size' => [
        'en' => 'The most people in the group (the fewest when only that is known): the number for a Number feature (best for a range filter), the matching value of a list (e.g. „20 people”; created when missing).',
        'ro' => 'Numărul maxim de persoane din grup (minimul, când doar acesta e cunoscut): numărul pentru o caracteristică Număr (potrivită pentru un filtru pe interval), valoarea potrivită dintr-o listă (de ex. „20 persoane”; creată dacă lipsește).',
    ],
    'travel_core.fmc_rule_stars' => [
        'en' => 'The stars of the hotels on the route: each as a value of a checkbox feature (e.g. „4 stars”; created when missing), the lowest for a one-value list or a Number feature.',
        'ro' => 'Stelele hotelurilor de pe traseu: fiecare ca valoare a unei caracteristici cu căsuțe (de ex. „4 stele”; creată dacă lipsește), cea mai mică pentru o listă cu o valoare sau o caracteristică Număr.',
    ],
    'travel_core.fmc_type_C' => [
        'en' => 'Single checkbox (yes/no)',
        'ro' => 'O singură căsuță (da/nu)',
    ],
    'travel_core.fmc_type_D' => [
        'en' => 'Date',
        'ro' => 'Dată',
    ],
    'travel_core.fmc_type_other' => [
        'en' => 'Style not supported here',
        'ro' => 'Stil nesuportat aici',
    ],
    'travel_core.fmc_not_written' => [
        'en' => 'Some mapped features were not written',
        'ro' => 'Unele caracteristici mapate nu au fost scrise',
    ],

    // Feature Mappings' CS-Cart features: the Hotels card, the shared
    // feature list and the settings page's pointer to it
    'travel_core.fmh_title' => [
        'en' => 'CS-Cart features for hotel details',
        'ro' => 'Caracteristici CS-Cart pentru detaliile hotelurilor',
    ],
    'travel_core.fmh_col_detail' => [
        'en' => 'Hotel detail',
        'ro' => 'Detaliu hotel',
    ],
    'travel_core.fmh_col_values' => [
        'en' => 'Values',
        'ro' => 'Valori',
    ],
    'travel_core.fmh_field_stars' => [
        'en' => 'Stars / classification',
        'ro' => 'Stele / clasificare',
    ],
    'travel_core.fmh_field_board' => [
        'en' => 'Meal plan',
        'ro' => 'Masă',
    ],
    'travel_core.fmh_field_room_type' => [
        'en' => 'Room type',
        'ro' => 'Tip cameră',
    ],
    'travel_core.fmh_field_property_type' => [
        'en' => 'Property type',
        'ro' => 'Tip proprietate',
    ],
    'travel_core.fmh_field_resort' => [
        'en' => 'Location',
        'ro' => 'Locație',
    ],
    'travel_core.fmh_field_region' => [
        'en' => 'Region',
        'ro' => 'Regiune',
    ],
    'travel_core.fmh_field_city' => [
        'en' => 'City',
        'ro' => 'Oraș',
    ],
    'travel_core.fmh_field_travel_group' => [
        'en' => 'Travel group',
        'ro' => 'Grup de călătorie',
    ],
    'travel_core.fmh_field_hotel_facility' => [
        'en' => 'Hotel facilities',
        'ro' => 'Facilități hotel',
    ],
    'travel_core.fmh_field_room_facility' => [
        'en' => 'Room facilities',
        'ro' => 'Facilități cameră',
    ],
    'travel_core.fmh_field_beach_access' => [
        'en' => 'Beach access',
        'ro' => 'Acces plajă',
    ],
    'travel_core.fmh_values' => [
        'en' => '[count] values',
        'ro' => '[count] valori',
    ],
    'travel_core.fmh_note_derived' => [
        'en' => 'Worked out from the hotel\'s facilities',
        'ro' => 'Dedus din facilitățile hotelului',
    ],
    'travel_core.fmh_note_by_name' => [
        'en' => 'Written by name; a missing value is created',
        'ro' => 'Scris după nume; o valoare care lipsește este creată',
    ],
    'travel_core.fmh_saved' => [
        'en' => 'The CS-Cart features for hotel details were saved.',
        'ro' => 'Caracteristicile CS-Cart pentru detaliile hotelurilor au fost salvate.',
    ],
    'travel_core.fg_tag_in' => [
        'en' => 'In [group]',
        'ro' => 'În [group]',
    ],
    'travel_core.fg_tag_none' => [
        'en' => 'In no group',
        'ro' => 'În niciun grup',
    ],
    'travel_core.fg_edit' => [
        'en' => 'Edit this feature in Products › Features',
        'ro' => 'Editează caracteristica în Produse › Caracteristici',
    ],
    'travel_core.fg_unsaved' => [
        'en' => 'Not saved yet',
        'ro' => 'Nesalvat încă',
    ],
    'travel_core.fg_undo' => [
        'en' => 'Undo',
        'ro' => 'Anulați',
    ],
    'travel_core.fgu_used' => [
        'en' => 'used by [use]',
        'ro' => 'folosită de [use]',
    ],
    'travel_core.fgu_values' => [
        'en' => '[detail] ([count] values)',
        'ro' => '[detail] (valori: [count])',
    ],
    'travel_core.fgu_also_one' => [
        'en' => 'Also used by [use]. Change one of the two.',
        'ro' => 'Folosită și de [use]. Schimbați una dintre cele două.',
    ],
    'travel_core.fgu_also_many' => [
        'en' => 'Also used by [use]. Each detail needs a feature of its own.',
        'ro' => 'Folosită și de [use]. Fiecare detaliu are nevoie de caracteristica lui.',
    ],
    'travel_core.fgu_not_linked_transport' => [
        'en' => 'None of its values is linked to flight or bus yet. Link them under Transport values.',
        'ro' => 'Nicio valoare a ei nu este legată încă de flight sau bus. Legați-le la „Valori pentru transport”.',
    ],
    'travel_core.fgu_not_linked_month' => [
        'en' => 'None of its values is linked to a month yet. Link them under Month values.',
        'ro' => 'Nicio valoare a ei nu este legată încă de o lună. Legați-le la „Valori pentru lună”.',
    ],
    'travel_core.fgu_tab_count' => [
        'en' => 'To check: [count]',
        'ro' => 'De verificat: [count]',
    ],
    'travel_core.fgu_attention_unset' => [
        'en' => 'No CS-Cart feature yet: [details].',
        'ro' => 'Fără caracteristică CS-Cart încă: [details].',
    ],
    'travel_core.fgu_attention_own_values' => [
        'en' => '[detail] has no CS-Cart feature, so its values may not reach the hotels. Values that keep a feature of their own: [count].',
        'ro' => '[detail] nu are o caracteristică CS-Cart, deci valorile lui pot să nu ajungă la hoteluri. Valori care păstrează o caracteristică proprie: [count].',
    ],
    'travel_core.fgu_attention_none_circuits' => [
        'en' => 'None of the [count] circuit details is written to circuits yet. “Apply to all circuits” writes nothing until one is.',
        'ro' => 'Niciunul dintre cele [count] detalii ale circuitelor nu se scrie încă la circuite. „Aplică tuturor circuitelor” nu scrie nimic până nu alegeți o caracteristică.',
    ],
    'travel_core.fgu_attention_none_packages' => [
        'en' => 'None of the [count] package details is written to hotels yet. “Apply to all hotels with packages” writes nothing until one is.',
        'ro' => 'Niciunul dintre cele [count] detalii ale pachetelor nu se scrie încă la hoteluri. „Aplică la toate hotelurile cu pachete” nu scrie nimic până nu alegeți o caracteristică.',
    ],
    'travel_core.fgu_style_list' => [
        'en' => 'a list of words',
        'ro' => 'o listă de cuvinte',
    ],
    'travel_core.fgu_style_list_many' => [
        'en' => 'a list of words, best with checkboxes',
        'ro' => 'o listă de cuvinte, ideal cu căsuțe',
    ],
    'travel_core.fgu_style_number' => [
        'en' => 'a number, a text or a list',
        'ro' => 'un număr, un text sau o listă',
    ],
    'travel_core.fgu_style_checkbox' => [
        'en' => 'a single checkbox',
        'ro' => 'o singură căsuță',
    ],
    'travel_core.fga_title' => [
        'en' => 'Apply check',
        'ro' => 'Verificare înainte de aplicare',
    ],
    'travel_core.fga_writes' => [
        'en' => 'Writes [count] of [total]: [features].',
        'ro' => 'Scrie [count] din [total]: [features].',
    ],
    'travel_core.fga_writes_none' => [
        'en' => 'Writes nothing yet.',
        'ro' => 'Nu scrie nimic încă.',
    ],
    'travel_core.fga_same_feature' => [
        'en' => '[details] are written to one feature (#[id]), so a product keeps at most one of them.',
        'ro' => '[details] se scriu la o singură caracteristică (#[id]), deci un produs păstrează cel mult unul dintre ele.',
    ],
    'travel_core.fga_skips_all' => [
        'en' => 'Skips all [count]: no feature chosen.',
        'ro' => 'Le omite pe toate cele [count]: nicio caracteristică aleasă.',
    ],
    'travel_core.fga_skips_rest' => [
        'en' => 'Skips the other [count]: no feature chosen.',
        'ro' => 'Omite celelalte [count]: nicio caracteristică aleasă.',
    ],
    'travel_core.fga_skips_no_feature' => [
        'en' => 'Skips [details]: no feature chosen.',
        'ro' => 'Omite [details]: nicio caracteristică aleasă.',
    ],
    'travel_core.fga_skips_gone' => [
        'en' => 'Skips [details]: the chosen feature no longer exists.',
        'ro' => 'Omite [details]: caracteristica aleasă nu mai există.',
    ],
    'travel_core.fga_skips_shared' => [
        'en' => 'Skips [details]: the chosen feature holds a hotel detail.',
        'ro' => 'Omite [details]: caracteristica aleasă păstrează un detaliu al hotelului.',
    ],
    'travel_core.fga_skips_style' => [
        'en' => 'Skips [details]: the chosen feature\'s style cannot hold it.',
        'ro' => 'Omite [details]: stilul caracteristicii alese nu îl poate păstra.',
    ],
    'travel_core.fga_skips_not_linked' => [
        'en' => 'Skips [details]: none of the feature\'s values is linked.',
        'ro' => 'Omite [details]: nicio valoare a caracteristicii nu este legată.',
    ],
    'travel_core.fga_partly' => [
        'en' => '[detail]: [linked] is linked, [unlinked] is not, so [unlinked] is skipped.',
        'ro' => '[detail]: [linked] este legat, [unlinked] nu, deci [unlinked] se omite.',
    ],
    'travel_core.fga_months' => [
        'en' => '[detail]: months linked: [count] of 12; the others are skipped.',
        'ro' => '[detail]: luni legate: [count] din 12; celelalte se omit.',
    ],
    'travel_core.fga_save_first' => [
        'en' => 'Save first: Apply writes the saved choices.',
        'ro' => 'Salvați mai întâi: se aplică alegerile salvate.',
    ],
    'travel_core.fm_feature_missing' => [
        'en' => 'Feature #[id] no longer exists. Choose another one.',
        'ro' => 'Caracteristica #[id] nu mai există. Alegeți alta.',
    ],
    'travel_core.fm_settings_header' => [
        'en' => 'Feature Mapping',
        'ro' => 'Mapare Caracteristici',
    ],
    'travel_core.fm_settings_moved' => [
        'en' => 'The CS-Cart feature each hotel detail is written to is now chosen on Feature Mappings › Hotels.',
        'ro' => 'Caracteristica CS-Cart în care se scrie fiecare detaliu al hotelului se alege acum în Mapare Caracteristici › Hoteluri.',
    ],
    'travel_core.fm_settings_open' => [
        'en' => 'Open Feature Mappings',
        'ro' => 'Deschideți Mapare Caracteristici',
    ],
    'travel_core.fmp_intro' => [
        'en' => 'A package is a hotel sold with transport, so its details are written to the hotel\'s own product. Choose the CS-Cart feature each package detail is written to. The feature keeps its own style, so the storefront filters stay the ones you set up in CS-Cart.',
        'ro' => 'Un pachet este un hotel vândut cu transport, deci detaliile lui se scriu în produsul hotelului. Alegeți caracteristica CS-Cart în care se scrie fiecare detaliu al pachetului. Caracteristica își păstrează stilul, deci filtrele din magazin rămân cele configurate în CS-Cart.',
    ],
    'travel_core.fmp_col_fact' => [
        'en' => 'Package detail',
        'ro' => 'Detaliu pachet',
    ],
    'travel_core.fmp_col_suppliers' => [
        'en' => 'Suppliers',
        'ro' => 'Furnizori',
    ],
    'travel_core.fmp_field_transport' => [
        'en' => 'Transport',
        'ro' => 'Transport',
    ],
    'travel_core.fmp_field_departure_city' => [
        'en' => 'Departure city',
        'ro' => 'Oraș de plecare',
    ],
    'travel_core.fmp_field_nights' => [
        'en' => 'Nights',
        'ro' => 'Nopți',
    ],
    'travel_core.fmp_field_month' => [
        'en' => 'Departure month',
        'ro' => 'Luna plecării',
    ],
    'travel_core.fmp_field_available' => [
        'en' => 'Package available',
        'ro' => 'Pachet disponibil',
    ],
    'travel_core.fmp_field_departure_airport' => [
        'en' => 'Departure airport',
        'ro' => 'Aeroport de plecare',
    ],
    'travel_core.fmp_field_arrival_airport' => [
        'en' => 'Arrival airport',
        'ro' => 'Aeroport de sosire',
    ],
    'travel_core.fmp_rule_transport' => [
        'en' => 'Each way the hotel is reached (bus, flight), as the value you link below. An unlinked one is left out.',
        'ro' => 'Fiecare mod în care se ajunge la hotel (bus, flight), ca valoarea pe care o legați mai jos. Una nelegată este lăsată deoparte.',
    ],
    'travel_core.fmp_rule_departure_city' => [
        'en' => 'Every city a package leaves from (București, Cluj-Napoca). A missing value is created.',
        'ro' => 'Fiecare oraș din care pleacă un pachet (București, Cluj-Napoca). O valoare lipsă este creată.',
    ],
    'travel_core.fmp_rule_nights' => [
        'en' => 'The stays on sale, in the feature\'s own style: a Number feature gets the shortest, a Text feature lists them, checkboxes get each one (“7 nights”, created when missing), a one-value list the shortest.',
        'ro' => 'Sejururile de vânzare, în stilul caracteristicii: o caracteristică Număr primește cel mai scurt, una Text le enumeră, căsuțele primesc fiecare sejur („7 nopți”, create dacă lipsesc), o listă cu o valoare pe cel mai scurt.',
    ],
    'travel_core.fmp_rule_month' => [
        'en' => 'The months with a departure still ahead, as the values you link below.',
        'ro' => 'Lunile care mai au plecări, ca valorile pe care le legați mai jos.',
    ],
    'travel_core.fmp_rule_available' => [
        'en' => 'Ticked while the hotel has a departure ahead: a “with transport” filter.',
        'ro' => 'Bifată cât timp hotelul are o plecare viitoare: un filtru „cu transport”.',
    ],
    'travel_core.fmp_rule_departure_airport' => [
        'en' => 'Flights only: the airport\'s code and city (OTP – București). A missing value is created.',
        'ro' => 'Doar zboruri: codul și orașul aeroportului (OTP – București). O valoare lipsă este creată.',
    ],
    'travel_core.fmp_rule_arrival_airport' => [
        'en' => 'Flights only: where the flight lands (AYT – Antalya). A missing value is created.',
        'ro' => 'Doar zboruri: unde aterizează zborul (AYT – Antalya). O valoare lipsă este creată.',
    ],
    'travel_core.fmp_needs_checkbox' => [
        'en' => 'Cannot hold this detail: choose a single checkbox feature.',
        'ro' => 'Nu poate păstra acest detaliu: alegeți o caracteristică cu o singură căsuță.',
    ],
    'travel_core.fmp_needs_number' => [
        'en' => 'Cannot hold this detail: choose a Number, Text or list feature.',
        'ro' => 'Nu poate păstra acest detaliu: alegeți o caracteristică Număr, Text sau listă.',
    ],
    'travel_core.fmp_needs_list' => [
        'en' => 'Cannot hold this detail: choose a list of words (one value or checkboxes).',
        'ro' => 'Nu poate păstra acest detaliu: alegeți o listă de cuvinte (o valoare sau căsuțe).',
    ],
    'travel_core.fmp_later' => [
        'en' => 'Saving changes no product: the next package routes sync writes the features, or “Apply to all hotels with packages” below does it now.',
        'ro' => 'Salvarea nu modifică niciun produs: următoarea sincronizare a rutelor de pachete scrie caracteristicile, sau „Aplică la toate hotelurile cu pachete” de mai jos o face acum.',
    ],
    'travel_core.fmp_saved' => [
        'en' => 'The package feature mapping was saved.',
        'ro' => 'Maparea caracteristicilor de pachet a fost salvată.',
    ],
    'travel_core.fmp_apply' => [
        'en' => 'Apply to all hotels with packages',
        'ro' => 'Aplică la toate hotelurile cu pachete',
    ],
    'travel_core.fmp_apply_hint' => [
        'en' => 'Writes the mapped features to every hotel product a package route reaches now, and clears them from the hotels with no departure ahead. The package routes sync does it too.',
        'ro' => 'Scrie acum caracteristicile mapate la fiecare produs hotel la care ajunge o rută de pachet și le șterge de la hotelurile fără plecări viitoare. O face și sincronizarea rutelor de pachete.',
    ],
    'travel_core.fmp_apply_confirm' => [
        'en' => 'Write the package features to every hotel product now?',
        'ro' => 'Scrieți acum caracteristicile de pachet la fiecare produs hotel?',
    ],
    'travel_core.fmp_applying' => [
        'en' => 'Writing the package features',
        'ro' => 'Se scriu caracteristicile de pachet',
    ],
    'travel_core.fmp_applied' => [
        'en' => 'Package features written for [count] hotel products; cleared for [cleared] with no departure ahead.',
        'ro' => 'Caracteristici de pachet scrise pentru [count] produse hotel; șterse pentru [cleared] fără plecări viitoare.',
    ],
    'travel_core.package_admin_features' => [
        'en' => 'Features written',
        'ro' => 'Caracteristici scrise',
    ],
    'travel_core.package_admin_values' => [
        'en' => 'Value on the product',
        'ro' => 'Valoare pe produs',
    ],
    'travel_core.package_admin_no_value' => [
        'en' => 'None written',
        'ro' => 'Nimic scris',
    ],
    'travel_core.package_admin_features_note' => [
        'en' => 'Written by the package routes sync, as mapped on Feature Mappings › Packages.',
        'ro' => 'Scrise de sincronizarea rutelor de pachete, după maparea din Mapare Caracteristici › Pachete.',
    ],

    // Feature Mappings › Hotels: the dashboard, one hotel detail's values
    // (the selection bar, the delete dialog) and the notices after an action
    'travel_core.fml_count_one' => [
        'en' => '1 value',
        'ro' => '1 valoare',
    ],
    'travel_core.fml_count' => [
        'en' => '[count] values',
        'ro' => '[count] valori',
    ],
    'travel_core.fml_written_to' => [
        'en' => 'written to the CS-Cart feature',
        'ro' => 'scrise în caracteristica CS-Cart',
    ],
    'travel_core.fml_no_feature' => [
        'en' => 'not written to hotels yet: choose its CS-Cart feature',
        'ro' => 'încă nu se scriu la hoteluri: alegeți caracteristica CS-Cart',
    ],
    'travel_core.fml_fixed_title' => [
        'en' => '[type] is a fixed list.',
        'ro' => '[type] este o listă fixă.',
    ],
    'travel_core.fml_fixed_text' => [
        'en' => 'Its values can\'t be deleted: disable one to stop giving it to hotels.',
        'ro' => 'Valorile ei nu pot fi șterse: dezactivați una ca hotelurile să nu o mai primească.',
    ],
    'travel_core.fml_unlinked_one' => [
        'en' => '1 value can be linked to a CS-Cart variant.',
        'ro' => '1 valoare poate fi legată de o variantă CS-Cart.',
    ],
    'travel_core.fml_unlinked' => [
        'en' => '[count] values can be linked to CS-Cart variants.',
        'ro' => '[count] valori pot fi legate de variante CS-Cart.',
    ],
    'travel_core.fml_unlinked_text' => [
        'en' => 'A sync links each one to the [feature] variant with the same name, or creates that variant, the first time it gives a hotel the value. Link them now to check them in Products › Features first.',
        'ro' => 'O sincronizare leagă fiecare valoare de varianta cu același nume din [feature], sau o creează, prima dată când o dă unui hotel. Legați-le acum ca să le verificați mai întâi în Produse › Caracteristici.',
    ],
    'travel_core.fml_link_now' => [
        'en' => 'Link variants now',
        'ro' => 'Leagă variantele acum',
    ],
    'travel_core.fml_values_of' => [
        'en' => '[type] values',
        'ro' => 'Valori [type]',
    ],
    'travel_core.fml_selected' => [
        'en' => '[count] of [total] selected',
        'ro' => '[count] din [total] selectate',
    ],
    'travel_core.fml_select_page' => [
        'en' => 'Select all [count] on this page',
        'ro' => 'Selectează toate cele [count] de pe pagină',
    ],
    'travel_core.fml_page_selected' => [
        'en' => 'All [count] values on this page are selected.',
        'ro' => 'Sunt selectate toate valorile de pe această pagină ([count]).',
    ],
    'travel_core.fml_select_matching' => [
        'en' => 'Select all [total] values that match',
        'ro' => 'Selectează toate valorile găsite ([total])',
    ],
    'travel_core.fml_matching_selected' => [
        'en' => 'All [total] values that match are selected.',
        'ro' => 'Sunt selectate toate valorile găsite ([total]).',
    ],
    'travel_core.fml_select_every' => [
        'en' => 'Select all [total] values',
        'ro' => 'Selectează toate valorile ([total])',
    ],
    'travel_core.fml_every_selected' => [
        'en' => 'All [total] values are selected.',
        'ro' => 'Sunt selectate toate valorile ([total]).',
    ],
    'travel_core.fml_clear_selection' => [
        'en' => 'Clear selection',
        'ro' => 'Anulează selecția',
    ],
    'travel_core.fml_link_count' => [
        'en' => 'Link variants ([count])',
        'ro' => 'Leagă variantele ([count])',
    ],
    'travel_core.fml_hint' => [
        'en' => 'Tick values to activate, disable or delete several at once.',
        'ro' => 'Bifați valori pentru a activa, dezactiva sau șterge mai multe deodată.',
    ],
    'travel_core.fml_hint_no_delete' => [
        'en' => 'Tick values to activate or disable several at once.',
        'ro' => 'Bifați valori pentru a activa sau dezactiva mai multe deodată.',
    ],
    'travel_core.fml_clear' => [
        'en' => 'Clear',
        'ro' => 'Deselectează',
    ],
    'travel_core.fml_activate' => [
        'en' => 'Activate',
        'ro' => 'Activează',
    ],
    'travel_core.fml_disable' => [
        'en' => 'Disable',
        'ro' => 'Dezactivează',
    ],
    'travel_core.fml_col_select' => [
        'en' => 'Select',
        'ro' => 'Selectează',
    ],
    'travel_core.fml_col_code' => [
        'en' => 'Code',
        'ro' => 'Cod',
    ],
    'travel_core.fml_col_variant' => [
        'en' => 'CS-Cart variant',
        'ro' => 'Variantă CS-Cart',
    ],
    'travel_core.fml_select_value' => [
        'en' => 'Select [value]',
        'ro' => 'Selectează [value]',
    ],
    'travel_core.fml_from_provider' => [
        'en' => 'From provider data',
        'ro' => 'Din datele furnizorului',
    ],
    'travel_core.fml_from_provider_hint' => [
        'en' => 'Added from what a provider sent: not one of the standard values.',
        'ro' => 'Adăugată din ce a trimis un furnizor: nu este una dintre valorile standard.',
    ],
    'travel_core.fml_not_linked' => [
        'en' => 'Not linked yet',
        'ro' => 'Încă nelegată',
    ],
    'travel_core.fml_not_linked_hint' => [
        'en' => 'linked when a hotel first gets it',
        'ro' => 'se leagă când un hotel o primește prima dată',
    ],
    'travel_core.fml_status_of' => [
        'en' => 'Status of [value]',
        'ro' => 'Starea valorii [value]',
    ],
    'travel_core.fml_edit_value' => [
        'en' => 'Edit [value]',
        'ro' => 'Editează [value]',
    ],
    'travel_core.fml_del_more' => [
        'en' => '+ [count] more',
        'ro' => '+ încă [count]',
    ],
    'travel_core.fml_del_title_one' => [
        'en' => 'Delete 1 value from [type]?',
        'ro' => 'Ștergeți 1 valoare din [type]?',
    ],
    'travel_core.fml_del_title' => [
        'en' => 'Delete [count] values from [type]?',
        'ro' => 'Ștergeți [count] valori din [type]?',
    ],
    'travel_core.fml_del_aliases_one' => [
        'en' => '1 provider value is deleted too: [providers].',
        'ro' => 'Se șterge și 1 valoare a unui furnizor: [providers].',
    ],
    'travel_core.fml_del_aliases' => [
        'en' => '[count] provider values are deleted too: [providers].',
        'ro' => 'Se șterg și [count] valori ale furnizorilor: [providers].',
    ],
    'travel_core.fml_del_aliases_every' => [
        'en' => 'Their provider values are deleted too.',
        'ro' => 'Se șterg și valorile lor de la furnizori.',
    ],
    'travel_core.fml_del_dynamic_one' => [
        'en' => '[type] grows from what providers send: while a provider still sends this value, its next sync adds it back, named as that provider names it.',
        'ro' => '[type] crește din ce trimit furnizorii: cât timp un furnizor încă trimite această valoare, următoarea sincronizare o adaugă din nou, cu numele dat de furnizor.',
    ],
    'travel_core.fml_del_dynamic' => [
        'en' => '[type] grows from what providers send: while a provider still sends these values, its next sync adds them back, named as that provider names them.',
        'ro' => '[type] crește din ce trimit furnizorii: cât timp un furnizor încă trimite aceste valori, următoarea sincronizare le adaugă din nou, cu numele date de furnizor.',
    ],
    'travel_core.fml_del_variants' => [
        'en' => 'The variants in the CS-Cart feature [feature] stay.',
        'ro' => 'Variantele din caracteristica CS-Cart [feature] rămân.',
    ],
    'travel_core.fml_del_final' => [
        'en' => 'Deleting can\'t be undone.',
        'ro' => 'Ștergerea nu poate fi anulată.',
    ],
    'travel_core.fml_del_tip_one' => [
        'en' => 'Only want to stop using it? Disable it instead: nothing is deleted, and you can turn it back on at any time.',
        'ro' => 'Vreți doar să nu o mai folosiți? Dezactivați-o: nu se șterge nimic și o puteți reactiva oricând.',
    ],
    'travel_core.fml_del_tip' => [
        'en' => 'Only want to stop using them? Disable them instead: nothing is deleted, and you can turn them back on at any time.',
        'ro' => 'Vreți doar să nu le mai folosiți? Dezactivați-le: nu se șterge nimic și le puteți reactiva oricând.',
    ],
    'travel_core.fml_disable_instead' => [
        'en' => 'Disable instead',
        'ro' => 'Dezactivează în schimb',
    ],
    'travel_core.fml_del_button_one' => [
        'en' => 'Delete 1 value',
        'ro' => 'Șterge 1 valoare',
    ],
    'travel_core.fml_del_button' => [
        'en' => 'Delete [count] values',
        'ro' => 'Șterge [count] valori',
    ],
    'travel_core.fmd_maintenance' => [
        'en' => 'Maintenance',
        'ro' => 'Întreținere',
    ],
    'travel_core.fmd_link' => [
        'en' => 'Link missing variants',
        'ro' => 'Leagă variantele lipsă',
    ],
    'travel_core.fmd_link_text' => [
        'en' => 'Every hotel detail: links each value to the CS-Cart variant with the same name, or creates it.',
        'ro' => 'Pentru fiecare detaliu al hotelului: leagă fiecare valoare de varianta CS-Cart cu același nume, sau o creează.',
    ],
    'travel_core.fmd_link_confirm' => [
        'en' => 'Link every value that has no CS-Cart variant yet to the variant with the same name, creating the ones that are missing?',
        'ro' => 'Legați fiecare valoare fără variantă CS-Cart de varianta cu același nume, creând variantele care lipsesc?',
    ],
    'travel_core.fmd_restore' => [
        'en' => 'Restore standard values',
        'ro' => 'Restaurează valorile standard',
    ],
    'travel_core.fmd_restore_text' => [
        'en' => 'Adds back any standard value that is missing, such as a deleted hotel facility. The values you have don\'t change.',
        'ro' => 'Adaugă înapoi orice valoare standard care lipsește, de exemplu o facilitate de hotel ștearsă. Valorile existente nu se schimbă.',
    ],
    'travel_core.fmd_restore_confirm' => [
        'en' => 'Add back the standard values that are missing? The values you have don\'t change.',
        'ro' => 'Adăugați înapoi valorile standard care lipsesc? Valorile existente nu se schimbă.',
    ],
    'travel_core.fmd_tile_values' => [
        'en' => 'Values',
        'ro' => 'Valori',
    ],
    'travel_core.fmd_tile_values_hint' => [
        'en' => 'in [count] hotel details',
        'ro' => 'în [count] detalii ale hotelului',
    ],
    'travel_core.fmd_tile_unlinked' => [
        'en' => 'Not linked yet',
        'ro' => 'Încă nelegate',
    ],
    'travel_core.fmd_tile_unlinked_hint' => [
        'en' => 'linked when a hotel first gets them',
        'ro' => 'se leagă când un hotel le primește prima dată',
    ],
    'travel_core.fmd_tile_unlinked_waiting' => [
        'en' => 'some wait for a feature that fits',
        'ro' => 'unele așteaptă o caracteristică potrivită',
    ],
    'travel_core.fmd_tile_unlinked_none' => [
        'en' => 'every value has a CS-Cart variant',
        'ro' => 'fiecare valoare are o variantă CS-Cart',
    ],
    'travel_core.fmd_tile_aliases' => [
        'en' => 'Provider values',
        'ro' => 'Valori furnizori',
    ],
    'travel_core.fmd_tile_raw_review' => [
        'en' => 'Review them',
        'ro' => 'Verificați-le',
    ],
    'travel_core.fmd_tile_raw_none' => [
        'en' => 'nothing to review',
        'ro' => 'nimic de verificat',
    ],
    'travel_core.fmd_attention_no_feature' => [
        'en' => '[detail] has no CS-Cart feature, so its values reach no hotel.',
        'ro' => '[detail] nu are o caracteristică CS-Cart, deci valorile lui nu ajung la niciun hotel.',
    ],
    'travel_core.fmd_details_intro' => [
        'en' => 'One row per hotel detail: the feature it is written to, its values, whether they are in CS-Cart yet, and which providers send them.',
        'ro' => 'Un rând pentru fiecare detaliu al hotelului: caracteristica în care se scrie, valorile lui, dacă sunt deja în CS-Cart și ce furnizori le trimit.',
    ],
    'travel_core.fmd_col_in_cscart' => [
        'en' => 'In CS-Cart',
        'ro' => 'În CS-Cart',
    ],
    'travel_core.fmd_col_providers' => [
        'en' => 'Providers',
        'ro' => 'Furnizori',
    ],
    'travel_core.fmd_feature_for' => [
        'en' => 'CS-Cart feature for [detail]',
        'ro' => 'Caracteristica CS-Cart pentru [detail]',
    ],
    'travel_core.fmd_not_written' => [
        'en' => 'Not written to hotels until chosen',
        'ro' => 'Nu se scrie la hoteluri până nu alegeți una',
    ],
    'travel_core.fmd_unlinked' => [
        'en' => '[count] not linked yet',
        'ro' => '[count] încă nelegate',
    ],
    'travel_core.fmd_all_linked' => [
        'en' => 'All linked',
        'ro' => 'Toate legate',
    ],
    'travel_core.fmd_by_name_providers' => [
        'en' => 'Taken by name from each provider\'s hotel data',
        'ro' => 'Preluat după nume din datele hotelurilor fiecărui furnizor',
    ],
    'travel_core.fm_done_none_active' => [
        'en' => 'The selected values were already active.',
        'ro' => 'Valorile selectate erau deja active.',
    ],
    'travel_core.fm_done_activated_one' => [
        'en' => '[value] activated.',
        'ro' => 'Valoarea [value] a fost activată.',
    ],
    'travel_core.fm_done_activated' => [
        'en' => '[count] values activated.',
        'ro' => '[count] valori activate.',
    ],
    'travel_core.fm_done_none_disabled' => [
        'en' => 'The selected values were already disabled.',
        'ro' => 'Valorile selectate erau deja dezactivate.',
    ],
    'travel_core.fm_done_disabled_one' => [
        'en' => '[value] disabled.',
        'ro' => 'Valoarea [value] a fost dezactivată.',
    ],
    'travel_core.fm_done_disabled' => [
        'en' => '[count] values disabled.',
        'ro' => '[count] valori dezactivate.',
    ],
    'travel_core.fm_done_deleted_one' => [
        'en' => '[value] deleted. Provider values deleted with it: [aliases].',
        'ro' => 'Valoarea [value] a fost ștearsă. Valori ale furnizorilor șterse odată cu ea: [aliases].',
    ],
    'travel_core.fm_done_deleted' => [
        'en' => '[count] values deleted. Provider values deleted with them: [aliases].',
        'ro' => '[count] valori șterse. Valori ale furnizorilor șterse odată cu ele: [aliases].',
    ],
    'travel_core.fm_done_kept_fixed' => [
        'en' => 'Selected values kept: [count]. [type]\'s values can\'t be deleted; disable them to stop giving them to hotels.',
        'ro' => 'Valori selectate păstrate: [count]. Valorile listei [type] nu pot fi șterse; dezactivați-le ca hotelurile să nu le mai primească.',
    ],
    'travel_core.fm_done_link_none' => [
        'en' => 'No value to link: the selected values have a CS-Cart variant, or are kept as they are.',
        'ro' => 'Nicio valoare de legat: valorile selectate au o variantă CS-Cart sau sunt păstrate așa cum sunt.',
    ],
    'travel_core.fm_done_linked_one' => [
        'en' => '[value] linked to its [feature] variant.',
        'ro' => 'Valoarea [value] a fost legată de varianta ei din [feature].',
    ],
    'travel_core.fm_done_linked' => [
        'en' => '[count] values linked to [feature] variants.',
        'ro' => '[count] valori legate de variante din [feature].',
    ],
    'travel_core.fm_done_linked_all' => [
        'en' => 'Values linked to CS-Cart variants: [count].',
        'ro' => 'Valori legate de variante CS-Cart: [count].',
    ],
    'travel_core.fm_done_link_failed' => [
        'en' => 'Values that could not be linked: [count]. Check the CS-Cart feature they are written to in Products › Features.',
        'ro' => 'Valori care nu au putut fi legate: [count]. Verificați caracteristica CS-Cart în care se scriu, în Produse › Caracteristici.',
    ],
    'travel_core.fm_done_undo' => [
        'en' => 'Undo',
        'ro' => 'Anulează',
    ],
    'travel_core.fm_done_undone' => [
        'en' => 'Undone. Values put back as they were: [count].',
        'ro' => 'Anulat. Valori readuse cum erau: [count].',
    ],
    'travel_core.fm_done_undo_gone' => [
        'en' => 'That change can no longer be undone.',
        'ro' => 'Această modificare nu mai poate fi anulată.',
    ],
    'travel_core.fm_restored' => [
        'en' => 'The standard values that were missing are back. The values you had didn\'t change.',
        'ro' => 'Valorile standard care lipseau au fost adăugate înapoi. Valorile existente nu s-au schimbat.',
    ],

    // Admin menu keys: CS-Cart titles an admin page "__(section) :: __(item)"
    // from schemas/menu/menu.post.php, so each key needs a label of its own.
    'travel_bookings' => [
        'en' => 'Travel Bookings',
        'ro' => 'Rezervări Turism',
    ],
    'travel_alternatives' => [
        'en' => 'Availability Requests',
        'ro' => 'Cereri de Disponibilitate',
    ],
    'travel_hotel_availability' => [
        'en' => 'Hotel availability',
        'ro' => 'Disponibilitate hoteluri',
    ],
    'travel_feature_mappings' => [
        'en' => 'Feature Mappings',
        'ro' => 'Mapare Caracteristici',
    ],
    'travel_booking_styles' => [
        'en' => 'Booking Form Appearance',
        'ro' => 'Aspect formular rezervare',
    ],
    'travel_tools' => [
        'en' => 'Tools & Cron',
        'ro' => 'Instrumente & Cron',
    ],
];
