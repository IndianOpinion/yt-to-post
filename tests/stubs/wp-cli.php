<?php

/**
 * A small stand-in for the WP_CLI class, so command methods can be called
 * from PHPUnit. Output is recorded; error() and halt() throw instead of
 * exiting.
 */

declare(strict_types=1);

final class WpCliHalt extends RuntimeException
{
}

class WP_CLI
{
    /** @var list<array{0:string,1:string}> */
    public static array $out = [];

    public static function reset(): void
    {
        self::$out = [];
    }

    public static function line(string $message = ''): void
    {
        self::$out[] = ['line', $message];
    }

    public static function success(string $message): void
    {
        self::$out[] = ['success', $message];
    }

    public static function warning(string $message): void
    {
        self::$out[] = ['warning', $message];
    }

    public static function error(string $message, bool $exit = true): never
    {
        self::$out[] = ['error', $message];
        throw new WpCliHalt($message, 1);
    }

    public static function halt(int $code): never
    {
        throw new WpCliHalt('halt', $code);
    }
}
