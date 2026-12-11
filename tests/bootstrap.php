<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Doctrine\Deprecations\Deprecation;

require dirname(__DIR__).'/vendor/autoload.php';

// DoctrineBundle 2 registers its types through Type::hasType() and Type::overrideType(), which DBAL 4.6
// deprecates. Nothing in this bundle can avoid that, and DoctrineBundle 3, which fixes it, needs PHP 8.4.
// Ignore exactly that deprecation, and only while DoctrineBundle 2 is installed.
if (version_compare((string) InstalledVersions::getVersion('doctrine/doctrine-bundle'), '3.0', '<')) {
    Deprecation::ignoreDeprecations('https://github.com/doctrine/dbal/pull/7342');
}
