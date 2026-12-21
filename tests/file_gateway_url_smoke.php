<?php

declare(strict_types=1);

/**
 * The download link must carry exactly one scheme and one /v1, however APPWRITE_URL is written.
 * Run: php tests/file_gateway_url_smoke.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/src/Services/FileGateway.php';

use App\Services\FileGateway;

$_ENV['APPWRITE_PROJECT_ID'] = 'project';
$_ENV['APPWRITE_APP_KEY'] = 'key';
$_ENV['APPWRITE_BUCKET_ID'] = 'bucket';
unset($_ENV['APPWRITE_LOCAL_STORAGE_DIR']);

$expected = 'https://files.example.com/v1/storage/buckets/bucket/files/abc/download?project=project';
$failures = 0;

foreach ([
    'files.example.com',
    'files.example.com/',
    'files.example.com/v1',
    'files.example.com/v1/',
    'https://files.example.com',
    'https://files.example.com/v1',
] as $configuredUrl) {
    $_ENV['APPWRITE_URL'] = $configuredUrl;
    $actual = (new FileGateway())->getUrlView('abc');
    $passed = $actual === $expected;
    $failures += $passed ? 0 : 1;
    echo ($passed ? 'PASS' : 'FAIL') . " {$configuredUrl} => {$actual}\n";
}

exit($failures === 0 ? 0 : 1);
