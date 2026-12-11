<?php

declare(strict_types=1);

namespace Simtabi\Laranail\DbTools\Tests\Unit\Architecture;

use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use Illuminate\Database\Eloquent\Model;
use Simtabi\Laranail\DbTools\Tests\TestCase;
use Simtabi\Laranail\DbTools\Casts\CastMoney;
use Simtabi\Laranail\DbTools\Exceptions\MissingOptionalDependencyException;

/**
 * Two features need a library the rest of the package does not: money casting needs `brick/money`,
 * and the slug concern needs `spatie/laravel-sluggable`. Requiring them of every consumer installs
 * money handling in an application that only wanted a schema helper, so they are suggested.
 *
 * That only holds while nothing else in `src/` touches them, which is what these tests assert. The
 * other two libraries in `require`, `ramsey/uuid` and `symfony/uid`, stay there because
 * `laravel/framework` requires both already, so declaring what this package calls directly costs an
 * install nothing.
 */
final class OptionalDependencyTest extends TestCase
{
    /**
     * Package name => every file in src/ allowed to reference it.
     *
     * brick/money names three, and all three are the money cast: the cast itself (its `Money`
     * return type, and the `class_exists` that reports the package missing), the factory contract
     * (its signatures), and the shipped factory (the only place that calls brick at all). Keeping
     * the list exact is the point -- a fourth entry would mean the rest of the package had started
     * to need a suggested package.
     *
     * @var array<string, list<string>>
     */
    private const array OPTIONAL = [
        'brick/money' => [
            'src/Casts/CastMoney.php',
            'src/Casts/BrickMoneyFactory.php',
            'src/Casts/Contracts/MoneyFactoryInterface.php',
        ],
        'spatie/laravel-sluggable' => [
            'src/Concerns/HasSlug.php',
        ],
    ];

    private const array NAMESPACES = [
        'brick/money'              => 'Brick\\',
        'spatie/laravel-sluggable' => 'Spatie\\',
    ];

    public function test_neither_optional_package_is_required(): void
    {
        $manifest = $this->manifest();

        foreach (array_keys(self::OPTIONAL) as $package) {
            self::assertArrayNotHasKey($package, $manifest['require'], "[{$package}] must be suggested, not required");
            self::assertArrayHasKey($package, $manifest['suggest'] ?? [], "[{$package}] must be named in suggest");
            // In require-dev as well, or this package could not test the feature at all.
            self::assertArrayHasKey($package, $manifest['require-dev'], "[{$package}] must stay in require-dev");
        }
    }

    public function test_the_framework_already_requires_what_stays_in_require(): void
    {
        // The reason ramsey/uuid and symfony/uid are not moved: they cost an install nothing. If a
        // future framework release drops either, this fails and the decision gets re-made.
        $framework = (array) json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/vendor/laravel/framework/composer.json'), true);

        self::assertArrayHasKey('ramsey/uuid', $framework['require']);
        self::assertArrayHasKey('symfony/uid', $framework['require']);

        foreach (['ramsey/uuid', 'symfony/uid'] as $package) {
            self::assertArrayHasKey($package, $this->manifest()['require']);
        }
    }

    public function test_each_optional_library_is_confined_to_its_own_file(): void
    {
        $files = $this->sourceFiles();

        // Assert the size of what was inspected: a glob that stops matching must fail here.
        self::assertGreaterThan(100, count($files));

        foreach (self::OPTIONAL as $package => $allowed) {
            $needle = self::NAMESPACES[$package];
            $offenders = [];

            foreach ($files as $file) {
                $relative = 'src/' . ltrim(str_replace(dirname(__DIR__, 3) . '/src', '', $file), '/');

                if (! in_array($relative, $allowed, true) && str_contains((string) file_get_contents($file), $needle)) {
                    $offenders[] = $relative;
                }
            }

            sort($offenders);

            self::assertSame(
                [],
                $offenders,
                "[{$package}] is suggested, so only " . implode(', ', $allowed) . " may reference {$needle}",
            );

            // Positive control: every file allowed to use it must actually use it, or this test
            // would pass just as happily if the feature had been deleted -- and a stale entry would
            // quietly license a file that no longer has anything to do with money.
            foreach ($allowed as $allowedFile) {
                self::assertStringContainsString(
                    $needle,
                    (string) file_get_contents(dirname(__DIR__, 3) . '/' . $allowedFile),
                    "[{$allowedFile}] is listed as a user of {$package} but does not reference {$needle}",
                );
            }
        }
    }

    public function test_the_money_cast_says_what_to_install_when_brick_money_is_absent(): void
    {
        // The seam exists because the class is installed here: without it this refusal could only
        // be tested by uninstalling a dependency, which no test can do.
        $cast = new class extends CastMoney
        {
            protected function moneyIsAvailable(): bool
            {
                return false;
            }
        };

        foreach (['get', 'set'] as $method) {
            try {
                $cast->{$method}(new class extends Model {}, 'price', 1200, []);
                self::fail("CastMoney::{$method}() must refuse when brick/money is absent");
            } catch (MissingOptionalDependencyException $e) {
                self::assertStringContainsString('composer require brick/money', $e->getMessage());
                self::assertStringContainsString('brick/money', $e->getMessage());
            }
        }
    }

    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return (array) json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/composer.json'), true);
    }

    /** @return list<string> */
    private function sourceFiles(): array
    {
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/src')) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
