#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * `json_decode()` of the whole file, over the documents bin/benchmark.php reads: the column every
 * streaming reader is compared against. One process per read, so that a read that needs gigabytes
 * leaves the next one nothing to inherit, and a second pass under a 512 MB limit to say which sizes
 * a common deployment can decode at all.
 *
 * Usage: php bin/benchmark-json-decode.php [--runs=3] [--sizes=10000,100000]
 */

$runs = 3;
$sizes = [10_000, 50_000, 100_000, 500_000, 1_000_000, 5_000_000];

foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--runs=')) {
        $runs = max(1, (int) substr($argument, 7));
    } elseif (str_starts_with($argument, '--sizes=')) {
        $sizes = array_map('intval', explode(',', substr($argument, 8)));
    } elseif (str_starts_with($argument, '--measure=')) {
        // A child: decode the file, print "milliseconds peakMegabytes count".
        $file = substr($argument, 10);
        $start = hrtime(true);
        $memory = memory_get_usage();
        $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        printf(
            "%.3f %.3f %d\n",
            (hrtime(true) - $start) / 1_000_000,
            (memory_get_peak_usage() - $memory) / 1024 / 1024,
            is_array($decoded) ? count($decoded) : 0,
        );
        exit(0);
    }
}

/**
 * The same document bin/benchmark.php builds: a root array of four-field records.
 */
function buildDocument(int $count): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'jdecode_');
    $handle = fopen($path, 'wb');
    if ($handle === false) {
        throw new RuntimeException('Cannot open a temporary file.');
    }

    fwrite($handle, '[');
    for ($i = 1; $i <= $count; $i++) {
        fwrite($handle, ($i > 1 ? ',' : '') . sprintf(
            '{"id":%d,"name":"test","surname":"test","createdAt":"2023-01-01T00:00:00.000Z"}',
            $i,
        ));
    }
    fwrite($handle, ']');
    fclose($handle);

    return $path;
}

/**
 * @return array{0: float, 1: float, 2: int}|null null when the child ran out of memory
 */
function measureInChild(string $file, string $memoryLimit): array|null
{
    $output = (string) shell_exec(sprintf(
        '%s -d memory_limit=%s %s --measure=%s 2>&1',
        escapeshellarg(PHP_BINARY),
        escapeshellarg($memoryLimit),
        escapeshellarg(__FILE__),
        escapeshellarg($file),
    ));

    if (preg_match('/^([\d.]+) ([\d.]+) (\d+)$/m', $output, $match) !== 1) {
        return null;
    }

    return [(float) $match[1], (float) $match[2], (int) $match[3]];
}

printf("json_decode() of the whole file, median of %d runs, one process each\n\n", $runs);
printf("%-10s %10s %12s %14s %s\n", 'Records', 'File MB', 'Time ms', 'Peak MB', 'Under 512 MB');
echo str_repeat('-', 64), "\n";

foreach ($sizes as $size) {
    $file = buildDocument($size);
    $times = [];
    $peaks = [];

    for ($run = 0; $run < $runs; $run++) {
        $result = measureInChild($file, '-1');
        if ($result === null || $result[2] !== $size) {
            throw new RuntimeException(sprintf('json_decode() of %d records failed.', $size));
        }

        $times[] = $result[0];
        $peaks[] = $result[1];
    }

    sort($times);
    sort($peaks);
    $fits = measureInChild($file, '512M') !== null;

    printf(
        "%-10d %10.1f %12.1f %14.1f %s\n",
        $size,
        filesize($file) / 1024 / 1024,
        $times[intdiv(count($times), 2)],
        $peaks[intdiv(count($peaks), 2)],
        $fits ? 'fine' : 'out of memory',
    );

    unlink($file);
}
