<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use David\Binaryrouter\SimpleBinaryRouter;

// Define routes: route_name => path_pattern
$routesJson = json_encode([
    'home' => '/',
    'about' => '/about',
    'users' => '/users',
    'user_profile' => '/users/{id}',
    'user_posts' => '/users/{id}/posts',
    'user_post_detail' => '/users/{id}/posts/{postId}',
]);

echo "=== Binary Router Example ===\n\n";

// Create router
$router = new SimpleBinaryRouter($routesJson);

echo "Generated binary size: " . strlen($router->getBinary()) . " bytes\n";
echo "Binary hex dump (first 64 bytes):\n";
echo bin2hex(substr($router->getBinary(), 0, 64)) . "\n\n";

// Test matching
$tests = [
    ['path' => '/', 'method' => 'GET'],
    ['path' => '/about', 'method' => 'GET'],
    ['path' => '/users', 'method' => 'GET'],
    ['path' => '/users/123', 'method' => 'GET'],
    ['path' => '/users/abc/posts', 'method' => 'GET'],
    ['path' => '/users/123/posts/456', 'method' => 'GET'],
    ['path' => '/nonexistent', 'method' => 'GET'],
    ['path' => '/users/extra/path', 'method' => 'GET'],
];

echo "Route matching tests:\n";
echo str_repeat('-', 60) . "\n";

foreach ($tests as $request) {
    $requestJson = json_encode($request);
    $matchedRoute = $router->match($requestJson);
    printf("%-30s => %s\n", $request['path'], $matchedRoute);
}

echo "\n";

// Save binary to file for inspection
$binaryFile = __DIR__ . '/router.bin';
$router->saveToFile($binaryFile);
echo "Binary saved to: $binaryFile\n";
