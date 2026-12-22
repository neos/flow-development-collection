<?php

declare(strict_types=1);

namespace Neos\Flow\Persistence;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

/**
 * The type of the technical identifier (Persistence_Object_Identifier) generated for an entity
 *
 * @api
 */
enum IdentifierType
{
    /**
     * Random UUID (version 4)
     */
    case UuidV4;

    /**
     * Time-ordered UUID (version 7, RFC 9562)
     */
    case UuidV7;
}
