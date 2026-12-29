<?php

namespace Omaralalwi\Gpdf\Utilities;

use InvalidArgumentException;

class PathGuard
{
    public static function assertFileName(string $fileName): void
    {
        if (
            $fileName === ''
            || $fileName === '.'
            || $fileName === '..'
            || strpbrk($fileName, "/\\\0") !== false
        ) {
            throw new InvalidArgumentException('Invalid PDF file name.');
        }
    }

    public static function assertNoTraversal(string $path): void
    {
        if (str_contains($path, "\0")) {
            throw new InvalidArgumentException('Invalid path.');
        }

        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '..') {
                throw new InvalidArgumentException('Path must not contain ".." segments.');
            }
        }
    }
}
