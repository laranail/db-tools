<?php

declare(strict_types=1);

namespace Simtabi\Laranail\DbTools\Casts;

use Brick\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Math\Exception\MathException;
use Simtabi\Laranail\DbTools\Exceptions\MoneyCurrencyException;
use Simtabi\Laranail\DbTools\Casts\Contracts\MoneyFactoryInterface;

/**
 * The shipped money factory: brick/money with half-up rounding.
 *
 * This is the one class in the package that depends on `brick/money`, which is a suggestion rather
 * than a requirement ({@see CastMoney}). It is bound to
 * {@see MoneyFactoryInterface} by the service provider and resolved only when a money cast is
 * actually used, so an application that casts no money never loads it.
 *
 * Half-up is the default because it is what a reader expects of money and what the cast promised
 * before this class existed. To change it, decorate rather than fork: wrap this instance and
 * override the one method you care about.
 */
final class BrickMoneyFactory implements MoneyFactoryInterface
{
    public function ofMinorUnits(int $minor, string $currency): Money
    {
        return Money::ofMinor($minor, $currency);
    }

    public function ofMajorUnits(string $amount, string $currency): Money
    {
        return Money::of($amount, $currency, roundingMode: RoundingMode::HalfUp);
    }

    public function roundToMinorUnits(mixed $value, string $attribute): int
    {
        try {
            return BigDecimal::of($value)->toScale(0, RoundingMode::HalfUp)->toInt();
        } catch (MathException $e) {
            // The message carries brick's own diagnosis, which names the offending value.
            throw MoneyCurrencyException::invalidMinorAmount($attribute, $e->getMessage());
        }
    }
}
