<?php

declare(strict_types=1);

namespace David\Binaryrouter\Tests;

use David\Binaryrouter\SimpleBinaryRouter;
use PHPUnit\Framework\TestCase;

class SimpleBinaryRouterTest extends TestCase
{
    public function testBasicRouteMatch(): void
    {
        $routes = json_encode([
            'home' => '/',
            'about' => '/about',
            'users' => '/users',
        ]);

        $router = new SimpleBinaryRouter($routes);

        $this->assertEquals('home', $router->match(json_encode(['path' => '/'])));
        $this->assertEquals('about', $router->match(json_encode(['path' => '/about'])));
        $this->assertEquals('users', $router->match(json_encode(['path' => '/users'])));
    }

    public function testParameterizedRouteMatch(): void
    {
        $routes = json_encode([
            'user_profile' => '/users/{id}',
            'post_detail' => '/posts/{slug}',
        ]);

        $router = new SimpleBinaryRouter($routes);

        $this->assertEquals('user_profile', $router->match(json_encode(['path' => '/users/123'])));
        $this->assertEquals('user_profile', $router->match(json_encode(['path' => '/users/abc'])));
        $this->assertEquals('post_detail', $router->match(json_encode(['path' => '/posts/hello-world'])));
    }

    public function testNestedRouteMatch(): void
    {
        $routes = json_encode([
            'user_posts' => '/users/{id}/posts',
            'user_post_detail' => '/users/{id}/posts/{postId}',
        ]);

        $router = new SimpleBinaryRouter($routes);

        $this->assertEquals('user_posts', $router->match(json_encode(['path' => '/users/123/posts'])));
        $this->assertEquals('user_post_detail', $router->match(json_encode(['path' => '/users/123/posts/456'])));
    }

    public function testCatchallForUnmatchedRoutes(): void
    {
        $routes = json_encode([
            'home' => '/',
            'users' => '/users',
        ]);

        $router = new SimpleBinaryRouter($routes);

        $this->assertEquals('catchall', $router->match(json_encode(['path' => '/nonexistent'])));
        $this->assertEquals('catchall', $router->match(json_encode(['path' => '/users/extra/path'])));
    }

    public function testBinaryGeneration(): void
    {
        $routes = json_encode([
            'home' => '/',
            'about' => '/about',
        ]);

        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();

        $this->assertNotEmpty($binary);
        $this->assertGreaterThan(10, strlen($binary));
    }

    public function testInvalidRoutesJsonThrowsException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid routes JSON');

        new SimpleBinaryRouter('invalid json');
    }

    public function testInvalidRequestJsonThrowsException(): void
    {
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid request JSON');

        $router->match('invalid json');
    }

    public function testSaveToFile(): void
    {
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);

        $tempFile = sys_get_temp_dir() . '/test_router_' . uniqid() . '.bin';
        $router->saveToFile($tempFile);

        $this->assertFileExists($tempFile);
        $this->assertEquals($router->getBinary(), file_get_contents($tempFile));

        unlink($tempFile);
    }

    public function testEmptyRoutesReturnsCatchall(): void
    {
        $routes = json_encode([]);
        $router = new SimpleBinaryRouter($routes);

        $this->assertEquals('catchall', $router->match(json_encode(['path' => '/anything'])));
    }

    public function testPathNormalization(): void
    {
        $routes = json_encode([
            'home' => '/',
            'users' => '/users',
        ]);

        $router = new SimpleBinaryRouter($routes);

        // Without leading slash
        $this->assertEquals('users', $router->match(json_encode(['path' => 'users'])));

        // With double slashes
        $this->assertEquals('users', $router->match(json_encode(['path' => '//users//'])));
    }
}
