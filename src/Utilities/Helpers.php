<?php

namespace Omaralalwi\Gpdf\Utilities;

use InvalidArgumentException;

class Helpers
{
    public static function getBaseAppUrl(?string $configuredBaseUrl = null): string
    {
        $configuredBaseUrl = trim((string) $configuredBaseUrl);

        if ($configuredBaseUrl !== '') {
            return rtrim($configuredBaseUrl, '/') . '/';
        }

        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

        return $scheme . '://' . self::getRequestHost() . '/';
    }

    private static function getRequestHost(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');

        if ($host === '') {
            return 'localhost';
        }

        if (!preg_match('/^(?:[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?|\[[0-9A-Fa-f:.]+\])(?::\d{1,5})?$/D', $host)) {
            throw new InvalidArgumentException('Invalid Host header.');
        }

        return $host;
    }
}
