<?php

declare(strict_types=1);

namespace Simtabi\Laranail\DbTools\Exceptions;

/**
 * Thrown when a feature is used whose Composer package the application has not installed.
 *
 * Two of this package's features need a library the rest of it does not: money casting needs
 * `brick/money`, and the slug concern needs `spatie/laravel-sluggable`. Requiring them of every
 * consumer would install money handling in an application that only wanted a schema helper, so they
 * are suggested rather than required -- and the cost of that is a "class not found" at the first
 * call, which says nothing about what to do. This says it.
 */
class MissingOptionalDependencyException extends DbToolsException
{
    public static function package(string $package, string $feature): self
    {
        return new self(sprintf(
            '%s needs the [%s] package, which is not installed. Run `composer require %s`. '
            . 'laranail/db-tools suggests it rather than requiring it, so that an application not '
            . 'using this feature does not install it.',
            $feature,
            $package,
            $package,
        ));
    }
}
