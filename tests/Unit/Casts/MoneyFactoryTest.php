<?php

declare(strict_types=1);

namespace Simtabi\Laranail\DbTools\Tests\Unit\Casts;

use LogicException;
use Brick\Money\Money;
use Brick\Math\RoundingMode;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Model;
use Simtabi\Laranail\DbTools\Tests\TestCase;
use Simtabi\Laranail\DbTools\Casts\CastMoney;
use Simtabi\Laranail\DbTools\Casts\BrickMoneyFactory;
use Simtabi\Laranail\DbTools\Providers\DbToolsServiceProvider;
use Simtabi\Laranail\DbTools\Exceptions\MoneyCurrencyException;
use Simtabi\Laranail\DbTools\Casts\Contracts\MoneyFactoryInterface;
use Simtabi\Laranail\DbTools\Exceptions\MissingOptionalDependencyException;

final class FactoryMoneyModel extends Model
{
    public $timestamps = false;

    protected $table = 'factory_money_models';

    protected $guarded = [];

    /** @var array<string, string> */
    protected $casts = ['price' => CastMoney::class . ':USD'];
}

/** Records what the cast asked for, and otherwise behaves like the shipped factory. */
final class SpyMoneyFactory implements MoneyFactoryInterface
{
    /** @var list<string> */
    public array $calls = [];

    public function __construct(private readonly MoneyFactoryInterface $inner = new BrickMoneyFactory) {}

    public function ofMinorUnits(int $minor, string $currency): Money
    {
        $this->calls[] = "ofMinorUnits({$minor}, {$currency})";

        return $this->inner->ofMinorUnits($minor, $currency);
    }

    public function ofMajorUnits(string $amount, string $currency): Money
    {
        $this->calls[] = "ofMajorUnits({$amount}, {$currency})";

        return $this->inner->ofMajorUnits($amount, $currency);
    }

    public function roundToMinorUnits(mixed $value, string $attribute): int
    {
        $this->calls[] = 'roundToMinorUnits';

        return $this->inner->roundToMinorUnits($value, $attribute);
    }
}

/** A decorator: the shipped factory with one decision changed. */
final readonly class FloorRoundingMoneyFactory implements MoneyFactoryInterface
{
    public function __construct(private MoneyFactoryInterface $inner) {}

    public function ofMinorUnits(int $minor, string $currency): Money
    {
        return $this->inner->ofMinorUnits($minor, $currency);
    }

    public function ofMajorUnits(string $amount, string $currency): Money
    {
        return Money::of($amount, $currency, roundingMode: RoundingMode::Floor);
    }

    public function roundToMinorUnits(mixed $value, string $attribute): int
    {
        return $this->inner->roundToMinorUnits($value, $attribute);
    }
}

/** Fails if it is touched at all; used to prove what runs before the factory is resolved. */
final class UnusableMoneyFactory implements MoneyFactoryInterface
{
    public function ofMinorUnits(int $minor, string $currency): Money
    {
        throw new LogicException('the factory was resolved when it should not have been');
    }

    public function ofMajorUnits(string $amount, string $currency): Money
    {
        throw new LogicException('the factory was resolved when it should not have been');
    }

    public function roundToMinorUnits(mixed $value, string $attribute): int
    {
        throw new LogicException('the factory was resolved when it should not have been');
    }
}

/**
 * The money cast takes its `Money` instances from a {@see MoneyFactoryInterface}, by construction,
 * from the container, or from a plain {@see BrickMoneyFactory} where neither is available. These
 * cover all three routes, the decoration case, and the order the availability check runs in.
 */
final class MoneyFactoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('factory_money_models', function ($t): void {
            $t->id();
            $t->integer('price')->nullable();
        });
    }

    public function test_the_shipped_factory_is_bound_for_the_application(): void
    {
        self::assertInstanceOf(BrickMoneyFactory::class, $this->app->make(MoneyFactoryInterface::class));
    }

    public function test_an_application_binding_is_left_alone(): void
    {
        // singletonIf: a factory bound before this package's provider registers keeps its place.
        // Registration is re-run against a binding that is already there, which is the ordering an
        // application's own provider produces when it is registered first.
        $own = new SpyMoneyFactory;
        $this->app->instance(MoneyFactoryInterface::class, $own);

        $provider = $this->app->getProvider(DbToolsServiceProvider::class);
        self::assertInstanceOf(DbToolsServiceProvider::class, $provider);
        $provider->packageRegistered();

        self::assertSame($own, $this->app->make(MoneyFactoryInterface::class));
    }

    public function test_a_factory_given_to_the_constructor_is_the_one_used(): void
    {
        $spy = new SpyMoneyFactory;

        $money = (new CastMoney('USD', $spy))->get($this->model(), 'price', 1234, []);

        self::assertInstanceOf(Money::class, $money);
        self::assertSame('12.34', (string) $money->getAmount());
        self::assertSame(['roundToMinorUnits', 'ofMinorUnits(1234, USD)'], $spy->calls);
    }

    public function test_the_constructor_factory_wins_over_the_container(): void
    {
        $container = new SpyMoneyFactory;
        $this->app->instance(MoneyFactoryInterface::class, $container);

        $given = new SpyMoneyFactory;

        (new CastMoney('USD', $given))->get($this->model(), 'price', 500, []);

        self::assertNotSame([], $given->calls);
        self::assertSame([], $container->calls, 'the container was consulted despite an injected factory');
    }

    public function test_an_eloquent_cast_uses_the_container_factory(): void
    {
        // The route that matters: Eloquent builds a cast from its string arguments only, so the
        // container is the only way to reach a cast the application did not construct itself.
        $spy = new SpyMoneyFactory;
        $this->app->instance(MoneyFactoryInterface::class, $spy);

        $model = FactoryMoneyModel::query()->create(['price' => '9.99']);

        self::assertSame(999, $model->getAttributes()['price']);
        self::assertInstanceOf(Money::class, $model->price);
        self::assertNotSame([], $spy->calls);
    }

    public function test_decorating_the_binding_changes_how_money_is_built(): void
    {
        $halfUp = (new CastMoney('USD'))->set($this->model(), 'price', '12.345', []);

        $this->app->extend(
            MoneyFactoryInterface::class,
            fn (MoneyFactoryInterface $inner): MoneyFactoryInterface => new FloorRoundingMoneyFactory($inner),
        );

        $floored = (new CastMoney('USD'))->set($this->model(), 'price', '12.345', []);

        self::assertSame(1235, $halfUp, 'the shipped factory rounds half-up');
        self::assertSame(1234, $floored, 'the decorator was not consulted');
    }

    public function test_the_cast_works_in_a_container_with_no_binding(): void
    {
        // A model's casts must keep working where this package's provider was never registered.
        $application = Container::getInstance();

        try {
            Container::setInstance(new Container);

            self::assertFalse(Container::getInstance()->bound(MoneyFactoryInterface::class));
            self::assertSame(1234, (new CastMoney('USD'))->set($this->model(), 'price', '12.34', []));
        } finally {
            Container::setInstance($application);
        }
    }

    public function test_a_missing_brick_money_is_reported_before_the_factory_is_touched(): void
    {
        $cast = new class(null, new UnusableMoneyFactory) extends CastMoney
        {
            protected function moneyIsAvailable(): bool
            {
                return false;
            }
        };

        try {
            $cast->get($this->model(), 'price', 1234, []);
            self::fail('an absent brick/money must be refused');
        } catch (MissingOptionalDependencyException $e) {
            self::assertStringContainsString('composer require brick/money', $e->getMessage());
        }
    }

    public function test_the_shipped_factory_builds_from_minor_and_major_units(): void
    {
        $factory = new BrickMoneyFactory;

        self::assertSame('12.34', (string) $factory->ofMinorUnits(1234, 'USD')->getAmount());
        self::assertSame('KES', $factory->ofMinorUnits(1, 'KES')->getCurrency()->getCurrencyCode());
        self::assertSame('9.99', (string) $factory->ofMajorUnits('9.99', 'USD')->getAmount());
    }

    public function test_the_shipped_factory_rounds_both_ways_half_up_and_identically(): void
    {
        $factory = new BrickMoneyFactory;

        // The contract requires the two to agree: CastMoney::set() reaches them by different
        // branches for the same assigned value.
        self::assertSame(1235, $factory->roundToMinorUnits('1234.5', 'price'));
        self::assertSame(
            $factory->roundToMinorUnits('123.45', 'price'),
            $factory->ofMajorUnits('1.2345', 'USD')->getMinorAmount()->toInt(),
        );
    }

    public function test_the_shipped_factory_names_the_attribute_when_a_value_cannot_be_rounded(): void
    {
        $this->expectException(MoneyCurrencyException::class);
        $this->expectExceptionMessageMatches('/price/');

        (new BrickMoneyFactory)->roundToMinorUnits('not a number', 'price');
    }

    private function model(): FactoryMoneyModel
    {
        return new FactoryMoneyModel;
    }
}
