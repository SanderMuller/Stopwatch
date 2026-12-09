<?php declare(strict_types=1);

namespace SanderMuller\Stopwatch\Tests\Support;

final class Files
{
    /**
     * @return list<string>
     */
    public static function glob(string $pattern): array
    {
        $paths = glob($pattern);

        return $paths === false ? [] : $paths;
    }

    /**
     * @return list<string>
     */
    public static function lines(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);

        return $lines === false ? [] : $lines;
    }
}
