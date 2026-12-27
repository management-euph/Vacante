<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Services\MealPlanNames;
use Tygh\Addons\TravelCore\ViewModels\CartBookingCardFactory;

/**
 * A Eurosite meal reads as the plan its text names, in the store's language,
 * with the hotel's own word in brackets (eurosite.meal_plan_<plan>).
 */
final class MealPlanNamesTest extends TestCase
{
    /** CS-Cart's __() over the seeded labels: a missing one comes back raw. */
    private static function seeded(): \Closure
    {
        /** @var array<string, array<string, string>> $keys */
        $keys = require dirname(__DIR__, 3) . '/lang_keys.php';

        return static fn (string $key, string $lang): string => $keys[$key][$lang] ?? '_' . $key;
    }

    private static function ro(string $name): string
    {
        return MealPlanNames::label($name, 'ro', self::seeded());
    }

    public function testCasaGeorgiusKraussBbReadsAsBreakfast(): void
    {
        // <Meal Type="2" Code="2036">BB</Meal>, 2 Nov 2026.
        self::assertSame('Mic dejun (BB)', self::ro('BB'));
        self::assertSame('Breakfast (BB)', MealPlanNames::label('BB', 'en', self::seeded()));
    }

    /**
     * Type is Eurosite's service type (2 = meals) on every meal: the
     * specification's own examples carry Type="2" on all of these. The plan
     * comes from the text.
     */
    public function testThePlanComesFromTheTextNotFromType2(): void
    {
        self::assertSame('Mic dejun', self::ro('Mic dejun'), 'the text only repeats the plan');
        self::assertSame('All inclusive', self::ro('All Inclusive'));
        self::assertSame('Demipensiune', self::ro('Demipensiune'));
        self::assertSame('Ultra all inclusive (UAI)', self::ro('UAI'));
    }

    public function testEveryWayAHotelWritesAPlan(): void
    {
        self::assertSame('Demipensiune (HB)', self::ro('HB'));
        self::assertSame('Pensiune completă', self::ro('Pensiune completa'));
        self::assertSame('Pensiune completă (FB)', self::ro('FB'));
        self::assertSame('All inclusive (AI)', self::ro('AI'));
        self::assertSame('Fără masă', self::ro('fara masa'));
        self::assertSame('Fără masă (RO)', self::ro('RO'));
        self::assertSame('Self catering (selfcatering)', self::ro('selfcatering'));
        self::assertSame('Bonuri valorice', self::ro('bonuri valorice'));
    }

    /**
     * Real texts of the 2027 season. The cart leaves out what is in brackets,
     * so "All inclusive (All Inclusive Light)" would be sold there as "All
     * inclusive": text with the plan's own words in it is shown alone.
     */
    public function testTextThatSaysMoreThanThePlanIsShownAlone(): void
    {
        foreach ([
            'All Inclusive Light', 'Pensiune completa Plus', 'Ultra All Inclusive Platinum', 'Mic dejun 6 nopti',
            'Supliment All Inclusive', 'Mic dejun = All inclusive Light',
        ] as $text) {
            self::assertSame($text, self::ro($text));
            self::assertSame($text, CartBookingCardFactory::splitCode(self::ro($text))['name'], 'and so in the cart');
        }
        self::assertSame('Ultra all inclusive', self::ro('Ultra  All Inclusive'), 'two spaces are not more');
        self::assertSame('Half board (Supliment Demipensiune)', MealPlanNames::label('Supliment Demipensiune', 'en', self::seeded()), 'in another language it says less');
    }

    /** Legacy and Fortuna send breakfast and dinner as one meal: "Mic dejun + Cina". */
    public function testEachMealOfATextHasItsOwnLabel(): void
    {
        self::assertSame('Mic dejun + Cina', self::ro('Mic dejun + Cina'));
        self::assertSame('Mic dejun (BB) + Cina', self::ro('BB + Cina'));
        $english = MealPlanNames::label('Mic dejun + Cina', 'en', self::seeded());
        self::assertSame('Breakfast (Mic dejun) + Cina', $english);
        self::assertSame($english, CartBookingCardFactory::splitCode($english)['name'], 'the cart keeps the dinner');
        self::assertSame('Ultra all inclusive (UAI+)', self::ro('UAI+'), 'a "plus" plan is one plan');
    }

    /** Condor and Apollo send them as two: every page, the cart and the order name both. */
    public function testAnOfferNamesAllItsMeals(): void
    {
        $meal = static fn (string $name): array => ['type' => '2', 'code' => '1', 'name' => $name, 'label' => self::ro($name), 'price' => '0'];

        self::assertSame('Mic dejun + Cina', MealPlanNames::ofOffer([$meal('Mic dejun'), $meal('Cina')]));
        self::assertSame('Mic dejun + Cina + Pranz', MealPlanNames::ofOffer([$meal('Mic dejun'), $meal('Cina'), $meal('Pranz')]), 'in the hotel\'s order');
        self::assertSame('Mic dejun (BB)', MealPlanNames::ofOffer([$meal('BB'), $meal(' BB '), $meal('')]), 'each once');
        self::assertSame('BB + Cina', MealPlanNames::ofOffer([['name' => 'BB'], ['name' => 'Cina', 'label' => '']]), 'an offer stored before labels');
        self::assertSame('', MealPlanNames::ofOffer([]));
    }

    public function testEveryPlanIsSeededInEnglishAndRomanian(): void
    {
        foreach (MealPlanNames::plans() as $plan) {
            foreach (['en', 'ro'] as $lang) {
                self::assertStringNotContainsString('_eurosite.', (self::seeded())(MealPlanNames::langKey($plan), $lang), "{$plan} [{$lang}]");
            }
        }
    }

    public function testTextNamingNoPlanStaysAsItIs(): void
    {
        self::assertSame('Pachet spa', self::ro('Pachet spa'));
        self::assertSame('', self::ro(''));
        self::assertSame('BB', MealPlanNames::label('BB', '', self::seeded()), 'outside the store');
        self::assertSame('BB', MealPlanNames::label('BB', 'ro', static fn (string $key): string => '_' . $key), 'a label not seeded yet');
    }
}
