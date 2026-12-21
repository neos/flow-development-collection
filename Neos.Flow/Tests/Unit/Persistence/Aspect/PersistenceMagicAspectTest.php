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
use Neos\Flow\Annotations\UuidVersion;
use Neos\Flow\Aop\JoinPointInterface;
use Neos\Flow\Persistence\Aspect\PersistenceMagicAspect;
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

    public static function uuidVersionDataProvider(): array
    {
        return [
            'setting v4, no annotation' => ['v4', null, '4'],
            'setting v7, no annotation' => ['v7', null, '7'],
            'setting v4, UuidVersion("v7")' => ['v4', 'v7', '7'],
            'setting v7, UuidVersion("v4")' => ['v7', 'v4', '4'],
        ];
    }

    #[Test]
    #[DataProvider('uuidVersionDataProvider')]
    public function generateUuidUsesConfiguredUuidVersionUnlessOverriddenByAnnotation(string $configuredVersion, ?string $annotatedVersion, string $expectedVersionDigit): void
    {
        $className = 'Class' . md5(uniqid((string)mt_rand(), true));
        eval('class ' . $className . ' implements \Neos\Flow\Persistence\Aspect\PersistenceMagicInterface { public $Persistence_Object_Identifier = NULL; }');
        $object = new $className();

        $this->mockJoinPoint->method('getProxy')->willReturn($object);
        $this->persistenceMagicAspect->_set('uuidVersion', $configuredVersion);
        $this->mockReflectionService->method('getClassAnnotation')->with($className, UuidVersion::class)->willReturn($annotatedVersion !== null ? new UuidVersion($annotatedVersion) : null);
        $this->persistenceMagicAspect->generateUuid($this->mockJoinPoint);

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-' . $expectedVersionDigit . '[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $object->Persistence_Object_Identifier);
    }
}
