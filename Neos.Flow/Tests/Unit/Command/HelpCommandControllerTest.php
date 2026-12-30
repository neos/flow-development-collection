<?php

declare(strict_types=1);

namespace Neos\Flow\Tests\Unit\Command;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */
use Neos\Flow\Cli\ConsoleOutput;
use Neos\Flow\Cli\Exception\StopCommandException;
use Neos\Flow\Cli\Response;
use Neos\Flow\Command\HelpCommandController;
use Neos\Flow\Mvc\Exception\CommandException;
use Neos\Flow\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Testcase for the Help Command Controller
 */
final class HelpCommandControllerTest extends UnitTestCase
{
    #[Test]
    public function errorCommandOutputsMessageLiterallyAndQuitsWithErrorCode()
    {
        $bufferedOutput = new BufferedOutput();
        $consoleOutput = new ConsoleOutput();
        $consoleOutput->setOutput($bufferedOutput);
        $response = new Response();

        $helpCommandController = new HelpCommandController();
        $this->inject($helpCommandController, 'output', $consoleOutput);
        $this->inject($helpCommandController, 'response', $response);

        try {
            $helpCommandController->errorCommand(new CommandException('100% <b>wrong</info>'));
            self::fail('The command did not quit');
        } catch (StopCommandException) {
        }

        self::assertStringStartsWith('100% <b>wrong</info>' . PHP_EOL, $bufferedOutput->fetch());
        self::assertSame(1, $response->getExitCode());
    }
}
