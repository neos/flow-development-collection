<?php

declare(strict_types=1);

namespace Neos\Flow\Tests\Functional\Session;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Neos\Flow\Mvc\Routing\Route;
use Neos\Flow\Security\SessionDataContainer;
use Neos\Flow\Session;
use Neos\Flow\Session\SessionInterface;
use Neos\Flow\Session\SessionManagerInterface;
use Neos\Flow\Tests\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;

final class SessionManagementTest extends FunctionalTestCase
{
    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $route = new Route();
        $route->setName('Functional Test - Session::SessionTest');
        $route->setUriPattern('test/session(/{@action})');
        $route->setDefaults([
            '@package' => 'Neos.Flow',
            '@subpackage' => 'Tests\Functional\Session\Fixtures',
            '@controller' => 'SessionTest',
            '@action' => 'sessionStart',
            '@format' =>'html'
        ]);
        $this->router->addRoute($route);
    }

    #[Test]
    public function objectManagerAlwaysReturnsTheSameSessionIfInterfaceIsSpecified()
    {
        $session1 = $this->objectManager->get(SessionInterface::class);
        $session2 = $this->objectManager->get(SessionInterface::class);
        self::assertSame($session1, $session2);
    }

    #[Test]
    public function objectManagerAlwaysReturnsANewSessionInstanceIfClassNameIsSpecified()
    {
        $session1 = $this->objectManager->get(Session\Session::class);
        $session2 = $this->objectManager->get(Session\Session::class);
        self::assertNotSame($session1, $session2);
    }

    /**
     * Checks if getCurrentSessionSession() returns the one and only session which can also
     * be retrieved through Dependency Injection using the SessionInterface.
     */
    #[Test]
    public function getCurrentSessionReturnsTheCurrentlyActiveSession()
    {
        $injectedSession = $this->objectManager->get(SessionInterface::class);
        $sessionManager = $this->objectManager->get(SessionManagerInterface::class);
        $otherInjectedSession = $this->objectManager->get(SessionInterface::class);

        $retrievedSession = $sessionManager->getCurrentSession();
        self::assertSame($injectedSession, $retrievedSession);
        self::assertSame($otherInjectedSession, $retrievedSession);
    }

    /**
     * Makes sure that the functional base testcase initializes an HTTP request and
     * an HTTP response which can be retrieved from the special request handler by
     * the session initialization in order to retrieve or set the session cookie.
     *
     * See bug #43590
     */
    #[Test]
    #[DoesNotPerformAssertions]
    public function aSessionCanBeStartedInAFunctionalTest()
    {
        $session = $this->objectManager->get(SessionInterface::class);
        $session->start();
    }

    /**
     * This test makes sure that if a session is used through the HTTP Browser in
     * a functional test, the Session does not have side effects which result, for
     * example, in a cookie sent only at the end of the first request.
     */
    #[Test]
    public function aSessionUsedInAFunctionalTestVirtualBrowserSendsCookiesOnEachRequest()
    {
        $response = $this->browser->request('http://localhost/test/session');
        self::assertTrue($response->hasHeader('Set-Cookie'), 'Available Cookies are: ' . implode(', ', array_keys($response->getHeader('Set-Cookie'))));
        self::assertStringContainsString('Flow_Testing_Session', implode(',', $response->getHeader('Set-Cookie')));

        $response = $this->browser->request('http://localhost/test/session');
        self::assertTrue($response->hasHeader('Set-Cookie'), 'Available Cookies are: ' . implode(', ', array_keys($response->getHeader('Set-Cookie'))));
        self::assertStringContainsString('Flow_Testing_Session', implode(',', $response->getHeader('Set-Cookie')));
    }

    /**
     * Session scoped objects must not survive Session::destroy(), otherwise they
     * leak into a new session started later in the same request (for example by
     * a flash message after a logout).
     */
    #[Test]
    public function sessionScopedObjectsDoNotSurviveSessionDestroy()
    {
        $session = $this->objectManager->get(Session\SessionInterface::class);
        $session->start();

        $oldContainer = $this->objectManager->get(SessionDataContainer::class);
        $oldContainer->setCsrfProtectionTokens(['token-of-previous-user' => true]);

        $session->destroy('Functional test');
        $session->start();

        $newContainer = $this->objectManager->get(SessionDataContainer::class);
        self::assertNotSame($oldContainer, $newContainer, 'Session scoped instance survived Session::destroy()');
        self::assertSame([], $newContainer->getCsrfProtectionTokens());
        self::assertSame([], $oldContainer->getCsrfProtectionTokens());
    }
}
