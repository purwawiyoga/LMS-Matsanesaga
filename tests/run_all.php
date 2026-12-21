<?php

declare(strict_types=1);

$testsDir = __DIR__;
$files = glob($testsDir . DIRECTORY_SEPARATOR . '*Test.php');
if ($files === false) {
    fwrite(STDERR, "Failed to discover test files in {$testsDir}\n");
    exit(1);
}

sort($files);

if ($files === []) {
    fwrite(STDERR, "No *Test.php files found in {$testsDir}\n");
    exit(1);
}

$passed = 0;
$failed = 0;

foreach ($files as $file) {
    $name = basename($file);
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1';
    $output = [];
    $exitCode = 0;
    exec($cmd, $output, $exitCode);

    $text = implode(PHP_EOL, $output);
    if ($text !== '') {
        echo $text . PHP_EOL;
    }

    if ($exitCode === 0) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name} (exit code {$exitCode})\n");
    }
}

echo sprintf("Summary: %d passed, %d failed (total %d)\n", $passed, $failed, $passed + $failed);
exit($failed === 0 ? 0 : 1);
