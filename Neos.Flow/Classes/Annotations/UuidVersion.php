<?php

namespace Neos\Flow\Annotations;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Doctrine\Common\Annotations\Annotation\NamedArgumentConstructor;

/**
 * This annotation is used to mark an entity as a UUID entity and specify the version of the UUID that should be used.
 *
 * @Annotation
 * @NamedArgumentConstructor
 * @Target("CLASS")
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UuidVersion
{
    public const SUPPORTED_VERSIONS = ['v4', 'v7'];

    public function __construct(
        public readonly string $version,
    ) {
        if (!in_array($version, self::SUPPORTED_VERSIONS, true)) {
            throw new \InvalidArgumentException(sprintf('Unsupported UUID version "%s", supported versions are: "%s".', $version, implode('", "', self::SUPPORTED_VERSIONS)), 1797860373);
        }
    }
}
