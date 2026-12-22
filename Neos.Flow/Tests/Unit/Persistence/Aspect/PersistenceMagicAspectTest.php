<?php

declare(strict_types=1);

namespace Neos\Flow\Tests\Unit\Persistence\Aspect;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */
use Neos\Flow\Annotations\Entity;
use Neos\Flow\Aop\JoinPointInterface;
use Neos\Flow\Persistence\Aspect\PersistenceMagicAspect;
use Neos\Flow\Persistence\IdentifierType;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\Reflection\ReflectionService;
use Neos\Flow\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Testcase for the PersistenceMagicAspect
 */
final class PersistenceMagicAspectTest extends UnitTestCase
{
    /**
     * @var PersistenceMagicAspect
     */
    protected $persistenceMagicAspect;

    /**
     * @var JoinPointInterface
     */
    protected $mockJoinPoint;

    /**
     * @var PersistenceManagerInterface
     */
    protected $mockPersistenceManager;

    /**
     * @var ReflectionService
     */
    protected $mockReflectionService;

    /**
     * Sets up this test case
     */
    protected function setUp(): void
    {
        $this->persistenceMagicAspect = $this->getAccessibleMock(PersistenceMagicAspect::class, [], []);

        $this->mockPersistenceManager = $this->createMock(PersistenceManagerInterface::class);
        $this->persistenceMagicAspect->_set('persistenceManager', $this->mockPersistenceManager);

        $this->mockReflectionService = $this->createMock(ReflectionService::class);
        $this->persistenceMagicAspect->_set('reflectionService', $this->mockReflectionService);

        $this->mockJoinPoint = $this->createMock(JoinPointInterface::class);
    }

    /**
     * @return void
     */
    #[Test]
    public function generateUuidGeneratesUuidAndRegistersProxyAsNewObject()
    {
        $className = 'Class' . md5(uniqid((string)mt_rand(), true));
        eval('class ' . $className . ' implements \Neos\Flow\Persistence\Aspect\PersistenceMagicInterface { public $Persistence_Object_Identifier = NULL; }');
        $object = new $className();

        $this->mockJoinPoint->expects($this->atLeastOnce())->method('getProxy')->willReturn(($object));
        $this->mockPersistenceManager->expects($this->atLeastOnce())->method('registerNewObject')->with($object);
        $this->persistenceMagicAspect->generateUuid($this->mockJoinPoint);

        self::assertSame(36, strlen($object->Persistence_Object_Identifier));
    }

    public static function identifierTypeDataProvider(): array
    {
        return [
            'no Flow Entity annotation' => [null, '4'],
            'Entity without identifierType' => [new Entity(), '4'],
            'Entity(identifierType: UuidV4)' => [new Entity(identifierType: IdentifierType::UuidV4), '4'],
            'Entity(identifierType: UuidV7)' => [new Entity(identifierType: IdentifierType::UuidV7), '7'],
        ];
    }

    #[Test]
    #[DataProvider('identifierTypeDataProvider')]
    public function generateUuidUsesIdentifierTypeOfEntityAnnotation(?Entity $entityAnnotation, string $expectedVersionDigit): void
    {
        $className = 'Class' . md5(uniqid((string)mt_rand(), true));
        eval('class ' . $className . ' implements \Neos\Flow\Persistence\Aspect\PersistenceMagicInterface { public $Persistence_Object_Identifier = NULL; }');
        $object = new $className();

        $this->mockJoinPoint->method('getProxy')->willReturn($object);
        $this->mockReflectionService->method('getClassAnnotation')->with($className, Entity::class)->willReturn($entityAnnotation);
        $this->persistenceMagicAspect->generateUuid($this->mockJoinPoint);

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-' . $expectedVersionDigit . '[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $object->Persistence_Object_Identifier);
    }
}
