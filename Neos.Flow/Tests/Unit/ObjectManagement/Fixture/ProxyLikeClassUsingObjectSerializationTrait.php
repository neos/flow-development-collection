<?php

namespace Neos\Flow\Tests\Unit\ObjectManagement\Fixture;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Neos\Flow\ObjectManagement\Proxy\ObjectSerializationTrait;
use Neos\Flow\ObjectManagement\Proxy\RelatedEntitiesContainer;

/**
 * A stub which declares and creates the related entities container like a generated proxy
 * class does: as a private readonly property, set in the constructor. Instantiating it without
 * calling the constructor mimics an entity hydrated by Doctrine.
 */
class ProxyLikeClassUsingObjectSerializationTrait
{
    use ObjectSerializationTrait;

    public ?SomeEntity $entityProperty = null;
    public string $uninitializedProperty;

    private readonly RelatedEntitiesContainer $Flow_Persistence_RelatedEntitiesContainer;

    public function __construct()
    {
        $this->Flow_Persistence_RelatedEntitiesContainer = new RelatedEntitiesContainer();
    }

    public function __sleep(): array
    {
        return $this->Flow_serializeRelatedEntities([], []);
    }

    public function __wakeup(): void
    {
        $this->Flow_setRelatedEntities();
    }

    /**
     * @return string[]
     */
    public function serializeRelatedEntities(): array
    {
        return $this->Flow_serializeRelatedEntities([], []);
    }

    public function getRelatedEntitiesContainer(): RelatedEntitiesContainer
    {
        return $this->Flow_Persistence_RelatedEntitiesContainer;
    }
}
