<?php

declare(strict_types=1);

namespace Neos\Flow\Tests\Unit\Mvc\Controller;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */
use Neos\Error\Messages\Error;
use Neos\Error\Messages\Result;
use PHPUnit\Framework\Attributes\Test;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\ActionResponse;
use PHPUnit\Framework\MockObject\MockObject;
use Neos\Flow\Cli\CommandController;
use Neos\Flow\Cli\CommandManager;
use Neos\Flow\Cli\ConsoleOutput;
use Neos\Flow\Cli\Exception\StopCommandException;
use Neos\Flow\Cli\Request;
use Neos\Flow\Cli\Response;
use Neos\Flow\Command\HelpCommandController;
use Neos\Flow\Mvc\Controller\Argument;
use Neos\Flow\Mvc\Controller\Arguments;
use Neos\Flow\Property\PropertyMapper;
use Neos\Flow\Reflection\ReflectionService;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Flow\Mvc;

/**
 * Testcase for the Command Controller
 */
final class CommandControllerTest extends UnitTestCase
{
    /**
     * @var CommandController
     */
    protected $commandController;

    /**
     * @var ConsoleOutput|MockObject
     */
    protected $mockConsoleOutput;

    protected function setUp(): void
    {
        $this->commandController = $this->getAccessibleMock(CommandController::class, ['resolveCommandMethodName', 'callCommandMethod']);

        $mockCommandManager = $this->createMock(CommandManager::class);
        $mockCommandManager->method('getCommandMethodParameters')->willReturn(([]));
        $this->inject($this->commandController, 'commandManager', $mockCommandManager);

        $this->mockConsoleOutput = $this->createMock(ConsoleOutput::class);
        $this->inject($this->commandController, 'output', $this->mockConsoleOutput);
    }


    #[Test]
    public function processRequestThrowsExceptionIfGivenRequestIsNoCliRequest()
    {
        $this->expectException(\Error::class);
        $mockRequest = $this->createStub(ActionRequest::class);
        $mockResponse = new ActionResponse();

        $this->commandController->processRequest($mockRequest, $mockResponse);
    }

    #[Test]
    public function processRequestMarksRequestDispatched()
    {
        $mockRequest = $this->createMock(Request::class);
        $mockResponse = $this->createStub(Response::class);

        $mockRequest->expects($this->once())->method('setDispatched')->with(true);

        $this->commandController->processRequest($mockRequest, $mockResponse);
    }

    #[Test]
    public function processRequestResetsCommandMethodArguments()
    {
        $mockRequest = $this->createStub(Request::class);
        $mockResponse = $this->createStub(Response::class);

        $mockArguments = new Arguments();
        $mockArguments->addNewArgument('foo');
        $this->inject($this->commandController, 'arguments', $mockArguments);

        self::assertCount(1, $this->commandController->_get('arguments'));
        $this->commandController->processRequest($mockRequest, $mockResponse);
        self::assertCount(0, $this->commandController->_get('arguments'));
    }

    #[Test]
    public function outputWritesGivenStringToTheConsoleOutput()
    {
        $this->mockConsoleOutput->expects($this->once())->method('output')->with('some text');
        $this->commandController->_call('output', 'some text');
    }

    #[Test]
    public function outputReplacesArgumentsInGivenString()
    {
        $this->mockConsoleOutput->expects($this->once())->method('output')->with('%2$s %1$s', ['text', 'some']);
        $this->commandController->_call('output', '%2$s %1$s', ['text', 'some']);
    }

    #[Test]
    public function processRequestForwardsToErrorCommandIfRequiredArgumentCannotBeMapped()
    {
        $result = new Result();
        $result->addError(new Error('The date "%s" was not recognized (for format "%s").', 1307719788, ['100% wrong', 'Y-m-d']));
        $this->mockArguments($this->createArgument('date', null, $result));

        $this->commandController->expects($this->never())->method('callCommandMethod');

        $this->assertProcessRequestForwardsError(['date' => '100% wrong'], 'Argument "date": The date "100% wrong" was not recognized (for format "Y-m-d").');
    }

    #[Test]
    public function processRequestForwardsToErrorCommandIfOptionalArgumentCannotBeMapped()
    {
        $result = new Result();
        $result->addError(new Error('"%s" is not numeric.', 1332933658, ['ten']));
        $this->mockArguments($this->createArgument('limit', null, $result)->setRequired(false)->setDefaultValue(10));

        $this->commandController->expects($this->never())->method('callCommandMethod');

        $this->assertProcessRequestForwardsError(['limit' => 'ten'], 'Argument "limit": "ten" is not numeric.');
    }

    #[Test]
    public function processRequestReportsAllMappingErrorsOfAllArguments()
    {
        $dateResult = new Result();
        $dateResult->addError(new Error('First error'));
        $dateResult->addError(new Error('Second error'));
        $rangeResult = new Result();
        $rangeResult->forProperty('start')->addError(new Error('Nested error'));
        $this->mockArguments(
            $this->createArgument('date', null, $dateResult),
            $this->createArgument('range', [], $rangeResult)
        );

        $this->assertProcessRequestForwardsError(['date' => 'foo', 'range' => ['start' => 'bar']], implode(PHP_EOL, [
            'Argument "date": First error',
            'Argument "date": Second error',
            'Argument "range.start": Nested error',
        ]));
    }

    #[Test]
    public function processRequestCallsCommandMethodIfArgumentsAreValid()
    {
        $this->mockArguments(
            $this->createArgument('limit', 5, new Result()),
            $this->createArgument('offset', null, new Result())->setRequired(false)->setDefaultValue(10)
        );
        $request = new Request();
        $request->setArguments(['limit' => '5']);

        $this->commandController->expects($this->once())->method('callCommandMethod');

        $this->commandController->processRequest($request, new Response());

        $arguments = $this->commandController->_get('arguments');
        self::assertSame(5, $arguments->getArgument('limit')->getValue());
        self::assertSame(10, $arguments->getArgument('offset')->getValue());
    }

    private function createArgument(string $name, mixed $mappedValue, Result $mappingResult): Argument
    {
        $propertyMapper = $this->createStub(PropertyMapper::class);
        $propertyMapper->method('convert')->willReturn($mappedValue);
        $propertyMapper->method('getMessages')->willReturn($mappingResult);

        $argument = new Argument($name, 'string');
        $argument->setRequired(true);
        $this->inject($argument, 'propertyMapper', $propertyMapper);

        return $argument;
    }

    private function mockArguments(Argument ...$arguments): void
    {
        $this->commandController = $this->getAccessibleMock(CommandController::class, ['resolveCommandMethodName', 'initializeCommandMethodArguments', 'callCommandMethod']);
        foreach ($arguments as $argument) {
            $this->commandController->_get('arguments')->addArgument($argument);
        }
    }

    private function assertProcessRequestForwardsError(array $requestArguments, string $expectedMessage): void
    {
        $request = new Request();
        $request->setArguments($requestArguments);

        try {
            $this->commandController->processRequest($request, new Response());
            self::fail('The request was not forwarded to the error command');
        } catch (StopCommandException) {
        }

        self::assertFalse($request->isDispatched());
        self::assertSame(HelpCommandController::class, $request->getControllerObjectName());
        self::assertSame('error', $request->getControllerCommandName());
        self::assertSame($expectedMessage, $request->getArgument('exception')->getMessage());
    }
}
