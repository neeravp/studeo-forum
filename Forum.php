<?php

declare(strict_types=1);

namespace Studeo\Forum;

use LogicException;

/**
 * Package-level opt-out hooks for host applications and optional frontend packages.
 */
final class Forum
{
    private static bool $ignoreRoutes = false;

    private static bool $routesEvaluated = false;

    public static function ignoreRoutes(): void
    {
        if (self::$routesEvaluated) {
            throw new LogicException('Forum has already evaluated route registration; call Forum::ignoreRoutes() in the register method of a service provider.');
        }

        self::$ignoreRoutes = true;
    }

    public static function routesAreIgnored(): bool
    {
        return self::$ignoreRoutes;
    }

    public static function shouldRegisterRoutes(bool $configEnabled): bool
    {
        self::$routesEvaluated = true;

        return $configEnabled && ! self::$ignoreRoutes;
    }

    public static function flushState(): void
    {
        self::$ignoreRoutes = false;
        self::$routesEvaluated = false;
    }
}
