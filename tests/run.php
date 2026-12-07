<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'ImpulseMail\\Sdk\\Tests\\' => __DIR__ . '/',
        'ImpulseMail\\Sdk\\' => dirname(__DIR__) . '/src/',
    ];
    foreach ($prefixes as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = $dir . $rel . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
    }
});

$test = new ImpulseMail\Sdk\Tests\ClientTest();
$methods = array_values(array_filter(
    get_class_methods($test),
    static fn (string $m): bool => str_starts_with($m, 'test'),
));

$passed = 0;
$failed = 0;
foreach ($methods as $method) {
    try {
        $test->{$method}();
        echo "PASS {$method}\n";
        $passed++;
    } catch (Throwable $e) {
        fwrite(STDERR, "FAIL {$method}: {$e->getMessage()}\n");
        $failed++;
    }
}

echo sprintf("\nPHP SDK tests: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
