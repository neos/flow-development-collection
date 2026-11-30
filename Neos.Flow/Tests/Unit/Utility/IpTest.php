<?php

declare(strict_types=1);

namespace Neos\Flow\Tests\Unit\Utility;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Neos\Flow\Tests\UnitTestCase;
use Neos\Flow\Utility\Ip;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Testcase for the Utility Ip class
 *
 */
final class IpTest extends UnitTestCase
{
    /**
     * Data provider with valid and invalid IP ranges
     */
    public static function validAndInvalidIpPatterns(): \Iterator
    {
        yield ['127.0.0.1', '127.0.0.1', true];
        yield ['127.0.0.0/24', '127.0.0.1', true];
        yield ['255.255.255.255/0', '127.0.0.1', true];
        yield ['127.0.255.255/16', '127.0.0.1', true];
        yield ['127.0.0.1/32', '127.0.0.1', true];
        yield ['1:2::3:4', '1:2:0:0:0:0:3:4', true];
        yield ['127.0.0.2/32', '127.0.0.1', false];
        yield ['127.0.1.0/24', '127.0.0.1', false];
        yield ['127.0.0.255/31', '127.0.0.1', false];
        yield ['::1', '127.0.0.1', false];
        yield ['::127.0.0.1', '127.0.0.1', true];
        yield ['127.0.0.1', '::127.0.0.1', true];

        // Single IPs ... V4 and V6
        yield ['::1', '::1', true];
        yield ['1:2::3:4', '1:2:0:0:0:0:3:4', true];
        yield ['127.0.0.1', '127.0.0.1', true];
        yield ['::7f00:1', '::7f00:1', true];
        yield ['::7f00:1', '::7F00:1', true];
        yield ['::1', '::2', false];
        yield ['127.0.0.2', '127.0.0.1', false];
        yield ['1:2::3:4', '1:2::3:5', false];
        yield ['1:2::3:4', '1:2:0:0:0:0:3:5', false];

        // Mixed V4 and V6
        yield ['::7f00:1', '127.0.0.1', true];
        yield ['::7f00:1', '::127.0.0.1', true];
        yield ['::ffff:7f00:2', '127.0.0.2', true];
        yield ['127.0.0.2', '::ffff:127.0.0.2', true];
        yield ['::ffff:7f00:2', '::ffff:127.0.0.2', true];
        yield ['::7f00:1', '127.0.0.2', false];
        yield ['::ffff:7f00:2', '127.0.0.1', false];
        yield ['127.0.0.2', '::ffff:127.0.0.1', false];
        yield ['::ffff:7f00:2', '::ffff:127.0.0.1', false];

        // IPv4
        yield ['192.168.1.0/24', '192.168.1.42', true];
        yield ['192.168.1.0/24', '192.168.2.42', false];

        // IPv4: verify byte border
        yield ['192.168.1.128/25', '192.168.1.127', false];
        yield ['192.168.1.128/25', '192.168.1.128', true];
        yield ['192.168.1.128/25', '192.168.1.255', true];

        // IPv4 in V6
        yield ['192.168.1.0/24', '::ffff:192.168.1.42', true];
        yield ['192.168.1.0/24', '::ffff:192.168.2.42', false];
        yield ['::ffff:192.168.1.0/120', '192.168.1.42', true];
        yield ['::ffff:192.168.1.0/120', '192.168.2.42', false];
        yield ['::ffff:192.168.1.0/120', '::ffff:192.168.1.42', true];
        yield ['::ffff:192.168.1.0/120', '::ffff:192.168.2.42', false];
        yield ['::ffff:192.0.2.0/127', '192.0.2.1', true];
        yield ['::ffff:192.0.2.0/127', '192.0.2.2', false];
        yield ['198.51.100.0/24', '::ffff:203.0.113.7', false];
        yield ['127.0.0.0/8', '::1', false];
        yield ['198.51.100.0/24', '::ffff:198.51.100.7', true];

        // IPv6 CIDR
        yield ['2001:db8::/32', '2001:db8::42', true];
        yield ['2001:db8::/32', '2001:db9::42', false];

        // IPv6: verify byte border
        yield ['2001:db8::/65', '2001:db8:0:0:7fff::', true];
        yield ['2001:db8::/65', '2001:db8:0:0:8000::', false];

        // IPv6: last bits and complete mask
        yield ['2001:db8::/127', '2001:db8::1', true];
        yield ['2001:db8::/127', '2001:db8::2', false];
        yield ['2001:db8::1/128', '2001:db8::1', true];
        yield ['2001:db8::1/128', '2001:db8::2', false];

        // Invalid external IPs
        yield ['192.168.1.0/24', '', false];
        yield ['192.168.1.0/24', 'garbage', false];
        yield ['192.168.1.0/24', '192.168.1.256', false];
        yield ['192.168.1.0/24', '192.168.1.1:80', false];
        yield ['192.168.1.0/24', '192.168.1.1/24', false];

        // Match everything (within the same family)
        yield ['0.0.0.0/0', '8.8.8.8', true];
        yield ['::/0', '2001:db8::1', true];

        // Behavior between address families
        yield ['0.0.0.0/0', '2001:db8::1', false];
        yield ['0.0.0.0/0', '::ffff:192.0.2.1', true];
        yield ['::/0', '192.0.2.1', true];

        // Reject invalid masks
        yield ['192.168.1.0/255.0.255.0', '192.168.1.42', false];
        yield ['192.168.1.0/suppe', '192.168.1.42', false];
        yield ['192.168.1.0/24/suppe', '192.168.1.42', false];
        yield ['192.168.1.0/-1', '10.0.0.1', false];
        yield ['192.168.1.0/+24', '192.168.1.42', false];
        yield ['192.168.1.0/24.0', '192.168.1.42', false];
        yield ['192.168.1.0/2.4e1', '192.168.1.42', false];
        yield ['192.168.1.0/ 24', '192.168.1.42', false];
        yield ['192.168.1.0/', '192.168.1.42', false];
        yield ['2001:db8::/129', '2001:db8::', false];
        yield ['2001:db8::/200', '2001:db8::', false];
    }

    #[DataProvider('validAndInvalidIpPatterns')]
    #[Test]
    public function cidrMatchCorrectlyMatchesIpRanges($range, $ip, $expected)
    {
        self::assertEquals($expected, Ip::cidrMatch($ip, $range));
    }
}
