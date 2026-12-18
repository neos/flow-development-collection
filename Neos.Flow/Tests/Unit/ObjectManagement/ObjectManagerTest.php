<?php

declare(strict_types=1);

namespace Neos\Flow\Tests\Unit\ObjectManagement;

use Neos\Flow\Core\ApplicationContext;
use Neos\Flow\ObjectManagement\Configuration\Configuration as ObjectConfiguration;
use Neos\Flow\ObjectManagement\Configuration\ConfigurationArgument;
use Neos\Flow\ObjectManagement\ObjectManager;
use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Neos\Flow\Tests\Unit\ObjectManagement\Fixture\BasicClass;
use Neos\Flow\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

require_once(__DIR__ . '/Fixture/BasicClass.php');

final class ObjectManagerTest extends UnitTestCase
{
    public static function factoryGenerationDataProvider(): \Iterator
    {
        yield 'generatePrototype' => [
            'scope' => ObjectConfiguration::SCOPE_PROTOTYPE,
            'factoryCalls' => 2
        ];
        yield 'generateSingleton' => [
            'scope' => ObjectConfiguration::SCOPE_SINGLETON,
            'factoryCalls' => 1
        ];
    }

    /**
     * @param int $scope
     * @param int $factoryCalls
     */
    #[DataProvider('factoryGenerationDataProvider')]
    #[Test]
    public function getFactoryGeneratedPrototypeObject($scope, $factoryCalls)
    {
        /** @var ObjectManager $objectManager */
        $objectManager = $this->getMockBuilder(ObjectManager::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['buildObjectByFactory'])->getMock();
        $objectManager->expects($this->exactly($factoryCalls))
            ->method('buildObjectByFactory')->willReturnCallback(function () {
                return new BasicClass();
            });

        $objects = [
            BasicClass::class => [
                'f' => 'SomeFactory',
                's' => $scope
            ]
        ];
        $objectManager->setObjects($objects);

        $object1 = $objectManager->get(BasicClass::class);
        $object2 = $objectManager->get(BasicClass::class);

        if ($scope === ObjectConfiguration::SCOPE_PROTOTYPE) {
            self::assertNotSame($object1, $object2);
        } else {
            self::assertSame($object1, $object2);
        }
    }

    #[Test]
    public function staticFactoryGeneratedPrototypeObject()
    {
        $objects = [
            BasicClass::class => [
                'f' => ['', 'Neos\Flow\Tests\Unit\ObjectManagement\Fixture\StaticFactory::create'],
                'fa' => [
                    ['t' => ConfigurationArgument::ARGUMENT_TYPES_STRAIGHTVALUE, 'v' => 'Foo']
                ],
                's' => ObjectConfiguration::SCOPE_PROTOTYPE
            ]
        ];

        $context = $this->createStub(ApplicationContext::class);
        $logger = $this->createStub(LoggerInterface::class);
        $objectManager = new ObjectManager($context, $logger);
        $objectManager->setObjects($objects);

        $instance = $objectManager->get(BasicClass::class);
        self::assertInstanceOf(BasicClass::class, $instance);
        self::assertSame('Foo', $instance->getSomeProperty());
    }

    #[Test]
    public function autowireArgumentsKeepsExplicitlyPassedNullArguments(): void
    {
        $objectManager = $this->getAccessibleMock(ObjectManager::class, ['getConfiguredArgument'], [], '', false);
        $objectManager->expects(self::never())->method('getConfiguredArgument');

        $configuration = [
            1 => ['t' => ConfigurationArgument::ARGUMENT_TYPES_OBJECT, 'v' => 'Some\\Dependency'],
            'other' => ['t' => ConfigurationArgument::ARGUMENT_TYPES_OBJECT, 'v' => 'Some\\OtherDependency'],
        ];

        self::assertSame([0 => null, 'other' => null], $objectManager->_call('autowireArguments', $configuration, [0 => null, 'other' => null]));
    }

    #[Test]
    public function autowireArgumentsFillsInMissingArguments(): void
    {
        $objectManager = $this->getAccessibleMock(ObjectManager::class, ['getConfiguredArgument'], [], '', false);
        $objectManager->method('getConfiguredArgument')->willReturn('autowired');

        $configuration = [
            1 => ['t' => ConfigurationArgument::ARGUMENT_TYPES_OBJECT, 'v' => 'Some\\Dependency'],
            2 => ['t' => ConfigurationArgument::ARGUMENT_TYPES_OBJECT, 'v' => 'Some\\OtherDependency'],
        ];

        self::assertSame([0 => 'given', 1 => 'autowired'], $objectManager->_call('autowireArguments', $configuration, [0 => 'given']));
    }

    #[Test]
    public function objectNamesWithLeadingBackslashAreNormalized(): void
    {
        $logger = $this->createStub(LoggerInterface::class);
        $objectManager = new ObjectManager($this->createStub(ApplicationContext::class), $logger);
        $objectManager->setObjects([
            BasicClass::class => [
                'c' => BasicClass::class,
                's' => ObjectConfiguration::SCOPE_SINGLETON,
                'p' => 'Neos.Flow',
            ]
        ]);
        $fullyQualifiedName = '\\' . BasicClass::class;

        self::assertTrue($objectManager->isRegistered($fullyQualifiedName));
        self::assertTrue($objectManager->has($fullyQualifiedName));
        self::assertSame(ObjectConfiguration::SCOPE_SINGLETON, $objectManager->getScope($fullyQualifiedName));
        self::assertSame(BasicClass::class, $objectManager->getObjectNameByClassName($fullyQualifiedName));
        self::assertSame(BasicClass::class, $objectManager->getClassNameByObjectName($fullyQualifiedName));
        self::assertSame('Neos.Flow', $objectManager->getPackageKeyByObjectName($fullyQualifiedName));

        $instance = new BasicClass();
        $objectManager->setInstance($fullyQualifiedName, $instance);
        self::assertTrue($objectManager->hasInstance(BasicClass::class));
        self::assertTrue($objectManager->hasInstance($fullyQualifiedName));
        self::assertSame($instance, $objectManager->getInstance($fullyQualifiedName));
        self::assertSame($instance, $objectManager->get($fullyQualifiedName));
        self::assertSame($instance, $objectManager->get(BasicClass::class));

        $objectManager->forgetInstance($fullyQualifiedName);
        self::assertFalse($objectManager->hasInstance(BasicClass::class));
    }

    #[Test]
    public function registeringAnInstanceKeepsTheConfigurationOfProvidedInterfaces(): void
    {
        $objectManager = new ObjectManager($this->createStub(ApplicationContext::class), $this->createStub(LoggerInterface::class));
        $objectManager->setObjects([
            BasicClass::class => ['s' => ObjectConfiguration::SCOPE_SINGLETON, 'p' => 'Neos.Flow'],
            // any existing interface works here, BasicClass does not have to implement it
            \Countable::class => ['c' => BasicClass::class, 's' => ObjectConfiguration::SCOPE_SINGLETON, 'p' => 'Neos.Flow'],
        ]);
        $instance = new BasicClass();
        $objectManager->setInstance(BasicClass::class, $instance);

        self::assertSame($instance, $objectManager->getInstance(\Countable::class));
        self::assertSame(BasicClass::class, $objectManager->getClassNameByObjectName(\Countable::class));
        self::assertSame('Neos.Flow', $objectManager->getPackageKeyByObjectName(\Countable::class));

        $objectManager->forgetInstance(\Countable::class);
        self::assertSame($instance, $objectManager->get(\Countable::class));
    }

    #[Test]
    public function setObjectsKeepsTheConfigurationOfTheObjectManagerItself(): void
    {
        $objectManager = new ObjectManager($this->createStub(ApplicationContext::class), $this->createStub(LoggerInterface::class));
        $objectManager->setObjects([
            ObjectManager::class => ['s' => ObjectConfiguration::SCOPE_SINGLETON, 'p' => 'Neos.Flow'],
            ObjectManagerInterface::class => ['c' => ObjectManager::class, 's' => ObjectConfiguration::SCOPE_SINGLETON, 'p' => 'Neos.Flow'],
        ]);

        self::assertSame($objectManager, $objectManager->get(ObjectManagerInterface::class));
        self::assertSame($objectManager, $objectManager->get(ObjectManager::class));
        self::assertSame(ObjectManager::class, $objectManager->getClassNameByObjectName(ObjectManagerInterface::class));
        self::assertSame('Neos.Flow', $objectManager->getPackageKeyByObjectName(ObjectManagerInterface::class));
        self::assertSame('Neos.Flow', $objectManager->getPackageKeyByObjectName(ObjectManager::class));
    }
}
