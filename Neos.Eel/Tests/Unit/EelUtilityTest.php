<?php

declare(strict_types=1);

namespace Neos\Eel\Tests\Unit;

/*
 * This file is part of the Neos.Eel package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */
use Neos\Eel\Helper\ArrayHelper;
use Neos\Eel\Helper\StringHelper;
use Neos\Eel\Utility;
use Neos\Flow\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Eel utility test
 */
final class EelUtilityTest extends UnitTestCase
{
    #[Test]
    public function testContextIsCreatedAsExpected(): void
    {
        $config = [
            'String' => 'Neos\Eel\Helper\StringHelper',
            'Array' => 'Neos\Eel\Helper\ArrayHelper',
            'Nested.Object.String' => 'Neos\Eel\Helper\StringHelper',
            'Nested.Object.Array' => 'Neos\Eel\Helper\ArrayHelper',
            'q' => 'Neos\Eel\FlowQuery\FlowQuery::q'
        ];

        $context = Utility::getDefaultContextVariables($config);

        $this->assertInstanceOf(StringHelper::class, $context['String']);
        $this->assertInstanceOf(ArrayHelper::class, $context['Array']);
        $this->assertInstanceOf(StringHelper::class, $context['Nested']['Object']['String']);
        $this->assertInstanceOf(ArrayHelper::class, $context['Nested']['Object']['Array']);
        $this->assertIsCallable($context['q']);
    }

}
