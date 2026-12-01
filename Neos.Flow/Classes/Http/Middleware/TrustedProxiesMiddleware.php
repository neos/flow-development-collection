<?php

declare(strict_types=1);

namespace Neos\Flow\Http\Middleware;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Configuration\Exception\InvalidConfigurationException;
use Neos\Flow\Http\ServerRequestAttributes;
use Neos\Flow\Utility\Ip as IpUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware that checks request headers against a configured list of trusted proxy IP addresses.
 */
class TrustedProxiesMiddleware implements MiddlewareInterface
{
    public const HEADER_CLIENT_IP = 'clientIp';
    public const HEADER_HOST = 'host';
    public const HEADER_PORT = 'port';
    public const HEADER_PROTOCOL = 'proto';

    // Patterns for Forwarded headers, according to https://tools.ietf.org/html/rfc7239#section-4
    public const FOR_PATTERN = '(?:for=(?<for>"[^"]+"|[0-9a-z_\.:\-]+))';
    public const PROTO_PATTERN = '(?:proto=(?<proto>[a-z][a-z0-9+\.\-]+))';
    public const HOST_PATTERN = '(?:host=(?<host>"[^"]+"|[0-9a-z_\.:\-]+))';

    /**
     * @var array{proxies: "*"|array<string>, headers?: string|array<string,string>}
     */
    protected $settings;

    /**
     * Injects the configuration settings
     *
     * @todo enforce with extractor
     * @param array<mixed> $settings
     * @return void
     * @throws InvalidConfigurationException
     */
    public function injectSettings(array $settings)
    {
        $this->settings = $settings['http']['trustedProxies'];

        if ($this->settings['proxies'] === false) {
            $this->settings['proxies'] = [];
            return;
        }

        if ($this->settings['proxies'] === ['*']) {
            $this->settings['proxies'] = '*';
        }

        if (is_string($this->settings['proxies']) && $this->settings['proxies'] !== '*') {
            $this->settings['proxies'] = array_map('trim', explode(',', $this->settings['proxies']));
        }

        if (!is_array($this->settings['proxies']) && $this->settings['proxies'] !== '*') {
            throw new InvalidConfigurationException('The Neos.Flow.http.trustedProxies.proxies setting may only be the single string "*" or a list of IP addresses or address ranges (in CIDR notation) given as an array or comma separated string. Got "' . var_export($this->settings['proxies'], true) . '" instead.', 1564659249);
        }
        if (is_array($this->settings['proxies']) && in_array('*', $this->settings['proxies'], true)) {
            throw new InvalidConfigurationException('The Neos.Flow.http.trustedProxies.proxies setting is an array of IP addresses or address ranges (in CIDR notation) but also contains the string "*". Did you intend to allow all proxies? If so set the setting to the explicit string "*".', 1564659250);
        }

        // Only a single header per type is supported. With a list of headers the result would depend on which of
        // the headers the client chose to send, as every header that is not overwritten by the proxy is passed through.
        $headers = $this->settings['headers'] ?? [];
        $headerSettings = is_array($headers) ? $headers : ['*' => $headers];
        foreach ($headerSettings as $type => $header) {
            if (is_string($header) && str_contains($header, ',')) {
                throw new InvalidConfigurationException(sprintf('The Neos.Flow.http.trustedProxies.headers setting%s must contain a single header name, got "%s". Lists of headers are not supported anymore, because they allow clients to choose which header is evaluated. Configure only the header your proxy sets.', $type === '*' ? '' : ' for "' . $type . '"', $header), 1796058239);
            }
        }
    }


    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $trustedRequest = $request->withAttribute(ServerRequestAttributes::TRUSTED_PROXY, $this->isFromTrustedProxy($request));

        $trustedRequest = $trustedRequest->withAttribute(ServerRequestAttributes::CLIENT_IP, $this->getTrustedClientIpAddress($trustedRequest));

        $protocolHeader = $this->getFirstTrustedProxyHeaderValue(self::HEADER_PROTOCOL, $trustedRequest);
        if ($protocolHeader !== null) {
            $trustedRequest = $trustedRequest->withUri($trustedRequest->getUri()->withScheme($protocolHeader), true);
        }

        $hostHeader = $this->getFirstTrustedProxyHeaderValue(self::HEADER_HOST, $trustedRequest);
        $portFromHost = null;
        if ($hostHeader !== null) {
            if (strpos($hostHeader, '[') === 0 && strrpos($hostHeader, ']') !== false) {
                $portSeparatorIndex = strrpos($hostHeader, ':', -strrpos($hostHeader, ']'));
            } else {
                $portSeparatorIndex = strrpos($hostHeader, ':');
            }
            if ($portSeparatorIndex !== false) {
                $portFromHost = (int)substr($hostHeader, $portSeparatorIndex + 1);
                $trustedRequest = $trustedRequest->withUri($trustedRequest->getUri()->withPort($portFromHost), true);
                $hostHeader = substr($hostHeader, 0, $portSeparatorIndex);
            }
            $trustedRequest = $trustedRequest->withUri($trustedRequest->getUri()->withHost($hostHeader), true);
        }

        $portHeader = $this->getFirstTrustedProxyHeaderValue(self::HEADER_PORT, $trustedRequest);
        if ($portHeader !== null) {
            $trustedRequest = $trustedRequest->withUri($trustedRequest->getUri()->withPort($portHeader), true);
        } elseif ($protocolHeader !== null && $portFromHost === null) {
            $trustedRequest = $trustedRequest->withUri($trustedRequest->getUri()->withPort(strtolower($protocolHeader) === 'https' ? 443 : 80), true);
        }

        return $handler->handle($trustedRequest);
    }

    /**
     * @param array<string> $array
     * @return array<int,string>
     */
    protected function unquoteArray($array): array
    {
        return array_map(function ($value) {
            return trim($value, '"');
        }, array_values(array_filter($array)));
    }

    /**
     * @param string $type The header value type to retrieve from the Forwarded header value. One of the HEADER_* constants.
     * @param array<string> $headerValues The Forwarded header value, e.g. "for=192.168.178.5; host=www.acme.org:8080"
     * @return array<mixed>|null The array of values for the header type or null if the header
     */
    protected function getForwardedHeader($type, array $headerValues)
    {
        $patterns = [
            self::HEADER_CLIENT_IP => self::FOR_PATTERN,
            self::HEADER_HOST => self::HOST_PATTERN,
            self::HEADER_PROTOCOL => self::PROTO_PATTERN
        ];
        if (!isset($patterns[$type])) {
            return null;
        }
        $headerValue = reset($headerValues);
        if (!$headerValue) {
            return null;
        }
        preg_match_all('/' . $patterns[$type] . '/i', $headerValue, $matches);
        $matchedHeader = $this->unquoteArray($matches[1]);
        if ($matchedHeader === []) {
            return null;
        }
        return $matchedHeader;
    }

    /**
     * Get the values of the trusted proxy header for the given type.
     *
     * @param string $type One of the HEADER_* constants
     * @param ServerRequestInterface $request The request to get the trusted proxy header from
<<<<<<< HEAD
     * @return \Generator<array<mixed>|null> Yields the array of the values for this header type or yields NULL if this header type should not be trusted
=======
     * @return string[]|null The values of the header for this type or NULL if it is not set or should not be trusted
>>>>>>> security/9.1
     */
    protected function getTrustedProxyHeaderValues($type, ServerRequestInterface $request): ?array
    {
        if (isset($this->settings['headers']) && is_string($this->settings['headers'])) {
            $trustedHeader = $this->settings['headers'];
        } else {
            $trustedHeader = $this->settings['headers'][$type] ?? '';
        }
        $trustedHeader = trim($trustedHeader);
        if ($trustedHeader === '' || !$request->getAttribute(ServerRequestAttributes::TRUSTED_PROXY) || !$request->hasHeader($trustedHeader)) {
            return null;
        }
        if (strtolower($trustedHeader) === 'forwarded') {
            return $this->getForwardedHeader($type, $request->getHeader($trustedHeader));
        }
        return array_map('trim', explode(',', implode(',', $request->getHeader($trustedHeader))));
    }

    /**
     * Convenience getter for the first value of a given trusted proxy header.
     *
     * @param string $type One of the HEADER_* constants
     * @param ServerRequestInterface $request The request to get the trusted proxy header from
     * @return mixed|null The first value of this header type or NULL if this header type should not be trusted
     */
    protected function getFirstTrustedProxyHeaderValue($type, ServerRequestInterface $request)
    {
        $values = $this->getTrustedProxyHeaderValues($type, $request);
        return $values !== null ? reset($values) : null;
    }

    /**
     * Check if the given IP address is from a trusted proxy.
     *
     * @param string $ipAddress
     * @return bool
     */
    protected function ipIsTrustedProxy($ipAddress): bool
    {
        if (filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6) === false) {
            return false;
        }
        $allowedProxies = $this->settings['proxies'];
        if ($allowedProxies === '*') {
            return true;
        }
        foreach ($allowedProxies as $ipPattern) {
            if (IpUtility::cidrMatch($ipAddress, $ipPattern)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if the given request is from a trusted proxy.
     *
     * @param ServerRequestInterface $request
     * @return bool If the server REMOTE_ADDR is from a trusted proxy
     */
    protected function isFromTrustedProxy(ServerRequestInterface $request): bool
    {
        $server = $request->getServerParams();
        if (!isset($server['REMOTE_ADDR'])) {
            return false;
        }
        return $this->ipIsTrustedProxy($server['REMOTE_ADDR']);
    }

    /**
     * Get the most trusted client's IP address.
     *
     * This is the right-most valid address in the trusted client IP header, that is not a trusted proxy address.
     * If all proxies are trusted ("*", deprecated and only meant for development), this is the left-most valid
     * address in the header.
     * If no proxies are trusted or no client IP header is trusted, this is the remote address of the machine
     * directly connected to the server.
     *
     * @param ServerRequestInterface $request
     * @return string|bool The most trusted client's IP address or false if no remote address can be found
     */
    protected function getTrustedClientIpAddress(ServerRequestInterface $request)
    {
        $server = $request->getServerParams();
        if (!isset($server['REMOTE_ADDR'])) {
            return false;
        }

        $ipAddress = $server['REMOTE_ADDR'];

        $ipCandidates = $this->getTrustedProxyHeaderValues(self::HEADER_CLIENT_IP, $request) ?? [];

        if (empty($ipCandidates) || empty($this->settings['proxies'])) {
            return $ipAddress;
        }

        // with trusted proxies * we pick the first valid item from the left (SPOOFABLE -> DEPRECATED)
        if ($this->settings['proxies'] === '*') {
            foreach ($ipCandidates as $ipCandidate) {
                if (preg_match('/^\[([^]]+)]:(\d+)$/', $ipCandidate, $matches)) { // IPv6 with port [ip]:port
                    return $matches[1];
                } elseif (filter_var($ipCandidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) { // IPv6 without port
                    return $ipCandidate;
                } elseif (strpos($ipCandidate, ':') !== false) { // IPv4 with port
                    $parts = explode(':', $ipCandidate);
                    if (count($parts) === 2) {
                        return $parts[0];
                    }
                } elseif (filter_var($ipCandidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { // IPv4 address
                    return $ipCandidate;
                }
            }
            return $ipAddress;
        }

        // with explicitly configured proxies we pick the first valid item from the right that is not trusted proxy
        if ($this->ipIsTrustedProxy($ipAddress)) {
            foreach (array_reverse($ipCandidates) as $ipCandidateString) {
                $ipCandidate = null;
                if (preg_match('/^\[([^]]+)]:(\d+)$/', $ipCandidateString, $matches)) { // IPv6 with port [ip]:port
                    $ipCandidate = $matches[1];
                } elseif (filter_var($ipCandidateString, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) { // IPv6 without port
                    $ipCandidate = $ipCandidateString;
                } elseif (strpos($ipCandidateString, ':') !== false) { // IPv4 with port
                    $parts = explode(':', $ipCandidateString);
                    if (count($parts) === 2) {
                        $ipCandidate = $parts[0];
                    }
                } elseif (filter_var($ipCandidateString, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { // IPv4 address
                    $ipCandidate = $ipCandidateString;
                }
                if (is_string($ipCandidate) && !$this->ipIsTrustedProxy($ipCandidate)) {
                    return $ipCandidate;
                }
            }
        }

        return $ipAddress;
    }
}
