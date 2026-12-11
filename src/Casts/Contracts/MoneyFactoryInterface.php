<?php

declare(strict_types=1);

namespace Simtabi\Laranail\DbTools\Casts\Contracts;

use Brick\Money\Money;
use Simtabi\Laranail\DbTools\Exceptions\MoneyCurrencyException;

/**
 * Builds the `Money` instances {@see \Simtabi\Laranail\DbTools\Casts\CastMoney} reads and writes,
 * and does the one piece of decimal arithmetic the cast needs.
 *
 * ## Why this exists
 *
 * The cast used to call `Money::ofMinor()` and `BigDecimal::of()` statically, which left an
 * application no way to say how its money should be built: the `Context` (two decimals? four, for a
 * crypto balance?) and the rounding mode were decided inside this package. Those are the
 * application's decisions, and a static call is not a decision anyone else can take part in.
 *
 * Supply one of these to change them, by any of three routes:
 *
 * ```php
 * // 1. Construction, for a cast you build yourself.
 * new CastMoney('USD', new MyMoneyFactory());
 *
 * // 2. The container, for every money cast in the application.
 * $this->app->singleton(MoneyFactoryInterface::class, MyMoneyFactory::class);
 *
 * // 3. Decoration, to keep the shipped behaviour and change one part of it.
 * $this->app->extend(
 *     MoneyFactoryInterface::class,
 *     fn (MoneyFactoryInterface $inner): MoneyFactoryInterface => new FloorRounding($inner),
 * );
 * ```
 *
 * ## Why it names brick/money rather than `object`
 *
 * This is the brick/money cast; its name says so, and `CastMoney::get()` returns a `Money`. Typing
 * these methods as `object` with accessors beside them would widen that return type, break the
 * `CastsAttributes<Money|null, int|null>` contract the cast declares, and advertise a
 * library-agnostic cast that does not exist. The seam is here so an application can control **how**
 * a `Money` is built, not to swap brick/money for something else — an extension point with no
 * implementation behind it is a liability, not foresight.
 *
 * Reading a `Money` needs no seam: `getMinorAmount()`, `getCurrency()` and `getAmount()` are calls
 * on a value whose type is already guaranteed, so the cast makes them directly.
 *
 * ## Implementing one
 *
 * Both factory methods must agree on rounding, because `CastMoney::set()` reaches them by different
 * branches for the same value: assigning `Money::of('1.2345', 'USD', new CustomContext(4))` and
 * assigning the string `'1.2345'` must store the same integer. `tests/Unit/Casts/CastMoneyTest.php`
 * asserts exactly that, and a factory that rounds the two differently makes a write-then-read round
 * trip lose money quietly.
 */
interface MoneyFactoryInterface
{
    /**
     * Build a Money from whole minor units (1234 => USD 12.34).
     *
     * @param int $minor whole minor units; never a fraction
     * @param string $currency ISO 4217 code, already resolved by the cast
     */
    public function ofMinorUnits(int $minor, string $currency): Money;

    /**
     * Build a Money from a major-unit amount ('12.34' => USD 12.34).
     *
     * The amount arrives as a string so the value the application assigned is parsed exactly once,
     * by the money library, rather than passing through a float first.
     *
     * @param string $amount numeric major-unit amount
     * @param string $currency ISO 4217 code, already resolved by the cast
     */
    public function ofMajorUnits(string $amount, string $currency): Money;

    /**
     * Round any numeric value to whole minor units.
     *
     * Rounds; never truncates. `(int) '1050.7'` is 1050, which loses money quietly and makes a
     * write-then-read round trip disagree with the rounding applied on the way in.
     *
     * @param mixed $value an int, float, numeric string or decimal value object
     * @param string $attribute the model attribute, for the exception message only
     *
     * @throws MoneyCurrencyException when the value is not a number this can round
     */
    public function roundToMinorUnits(mixed $value, string $attribute): int;
}
