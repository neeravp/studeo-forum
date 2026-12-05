<?php

declare(strict_types=1);

namespace Studeo\Forum\Support;

use Composer\InstalledVersions;

final class InstalledPackages
{
    /**
     * @param  list<string>|null  $only
     */
    public function __construct(
        private readonly ?array $only = null,
    ) {}

    public function has(string $package): bool
    {
        if ($this->only !== null) {
            return in_array($package, $this->only, true);
        }

        return InstalledVersions::isInstalled($package);
    }
}
