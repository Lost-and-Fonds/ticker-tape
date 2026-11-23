<?php

declare(strict_types=1);

namespace TickerTape\Internal;

use TickerTape\ObservedValue;
use TickerTape\SourceLocation;
use TickerTape\Validity;

/** @internal */
final class UriSyntax
{
    private const UNRESERVED = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._~';
    private const SUB_DELIMS = "!$&'()*+,;=";
    private const PCHAR = self::UNRESERVED . self::SUB_DELIMS . '%:@';

    /** @return ObservedValue<string> */
    public static function interpret(string $raw, SourceLocation $location): ObservedValue
    {
        $uri = Fields::trim($raw);
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9+.-]*:/', $uri, $scheme)) {
            return Fields::problem($raw, Validity::Invalid, 'uri.invalid-syntax',
                'The field requires an absolute URI.', $location);
        }
        if (preg_match('/[^\x00-\x7f]/', $uri)) {
            return Fields::problem($raw, Validity::Unsupported, 'uri.unsupported-iri',
                'Non-ASCII URI representations are unsupported.', $location);
        }
        if (!self::validRemainder(substr($uri, strlen($scheme[0])))) {
            return Fields::problem($raw, Validity::Invalid, 'uri.invalid-syntax',
                'The URI violates RFC 3986 syntax.', $location);
        }

        return new ObservedValue($raw, $uri, Validity::Valid);
    }

    private static function validRemainder(string $remainder): bool
    {
        [$beforeFragment, $fragment] = explode('#', $remainder, 2) + [1 => ''];
        [$path, $query] = explode('?', $beforeFragment, 2) + [1 => ''];
        if (str_starts_with($path, '//')) {
            $start = strpos($path, '/', 2);
            $authority = $start === false ? substr($path, 2) : substr($path, 2, $start - 2);
            if (!self::validAuthority($authority)) {
                return false;
            }
            $path = $start === false ? '' : substr($path, $start);
        }

        return self::component($path, self::PCHAR . '/')
            && self::component($query, self::PCHAR . '/?')
            && self::component($fragment, self::PCHAR . '/?');
    }

    private static function validAuthority(string $authority): bool
    {
        $parts = explode('@', $authority, 2);
        if (isset($parts[1]) && !self::component($parts[0], self::UNRESERVED . self::SUB_DELIMS . '%:')) {
            return false;
        }
        $hostPort = $parts[1] ?? $parts[0];
        if (str_starts_with($hostPort, '[')) {
            $end = strpos($hostPort, ']');
            if ($end === false || !self::validIpLiteral(substr($hostPort, 1, $end - 1))) {
                return false;
            }
            $suffix = substr($hostPort, $end + 1);

            return $suffix === '' || preg_match('/\A:[0-9]*\z/', $suffix) === 1;
        }

        [$host, $port] = explode(':', $hostPort, 2) + [1 => ''];

        return self::component($host, self::UNRESERVED . self::SUB_DELIMS . '%')
            && strspn($port, '0123456789') === strlen($port);
    }

    private static function validIpLiteral(string $address): bool
    {
        if (preg_match('/\A[vV][A-Fa-f0-9]+\./', $address, $version)) {
            $body = substr($address, strlen($version[0]));

            return $body !== '' && self::component($body, self::UNRESERVED . self::SUB_DELIMS . ':');
        }

        return str_contains($address, ':') && inet_pton($address) !== false;
    }

    private static function component(string $value, string $allowed): bool
    {
        return strspn($value, $allowed) === strlen($value)
            && preg_match('/%(?![0-9A-Fa-f]{2})/', $value) === 0;
    }
}
