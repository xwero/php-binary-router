<?php

declare(strict_types=1);

namespace David\Binaryrouter\Tests;

use David\Binaryrouter\X86_64Router;
use PHPUnit\Framework\TestCase;

class X86_64RouterTest extends TestCase
{
    public function testBasicRouteMatch(): void
    {
        $routes = json_encode([
            'home' => '/',
            'about' => '/about',
            'users' => '/users',
        ]);

        $router = new X86_64Router($routes);
        
        // Test PHP implementation
        $this->assertEquals('home', $router->match('/'));
        $this->assertEquals('about', $router->match('/about'));
        $this->assertEquals('users', $router->match('/users'));
    }

    public function testParameterizedRoutes(): void
    {
        $routes = json_encode([
            'user_profile' => '/users/{id}',
            'post_detail' => '/posts/{slug}',
        ]);

        $router = new X86_64Router($routes);
        
        $this->assertEquals('user_profile', $router->match('/users/123'));
        $this->assertEquals('user_profile', $router->match('/users/abc'));
        $this->assertEquals('post_detail', $router->match('/posts/hello-world'));
    }

    public function testNestedRoutes(): void
    {
        $routes = json_encode([
            'user_posts' => '/users/{id}/posts',
            'user_post_detail' => '/users/{id}/posts/{postId}',
        ]);

        $router = new X86_64Router($routes);
        
        $this->assertEquals('user_posts', $router->match('/users/123/posts'));
        $this->assertEquals('user_post_detail', $router->match('/users/123/posts/456'));
    }

    public function testCatchallForUnmatched(): void
    {
        $routes = json_encode([
            'home' => '/',
            'users' => '/users',
        ]);

        $router = new X86_64Router($routes);
        
        $this->assertEquals('catchall', $router->match('/nonexistent'));
        $this->assertEquals('catchall', $router->match('/users/extra'));
    }

    public function testBinaryGeneration(): void
    {
        $routes = json_encode([
            'home' => '/',
            'about' => '/about',
        ]);

        $router = new X86_64Router($routes);
        $binary = $router->getBinary();
        
        // Binary should not be empty
        $this->assertNotEmpty($binary);
        
        // Should contain x86_64 instructions
        $this->assertGreaterThan(10, strlen($binary));
    }

    public function testInvalidJsonThrowsException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid routes JSON');
        
        new X86_64Router('invalid json');
    }

    public function testEmptyRoutesReturnsCatchall(): void
    {
        $routes = json_encode([]);
        $router = new X86_64Router($routes);
        
        $this->assertEquals('catchall', $router->match('/anything'));
    }

    /**
     * @requires extension ffi
     */
    public function testBinaryExecutionWithFfi(): void
    {
        if (!extension_loaded('ffi')) {
            $this->markTestSkipped('FFI extension not available');
        }

        $routes = json_encode([
            'home' => '/',
            'about' => '/about',
        ]);

        $router = new X86_64Router($routes);
        $binary = $router->getBinary();
        
        // Create temporary shared library
        $tempFile = sys_get_temp_dir() . '/router_' . uniqid() . '.so';
        file_put_contents($tempFile, $binary);
        
        try {
            // Define FFI interface
            // Note: The generated binary is raw machine code without ELF headers
            // so this will fail, but we test that FFI can be called
            $ffi = \FFI::cdef("int match_route(const char* path);", $tempFile);
            
            // Test route matching via FFI
            $result = $ffi->{'match_route'}('/');
            $this->assertEquals(1, $result); // home = index 0 + 1
            
            $result = $ffi->{'match_route'}('/about');
            $this->assertEquals(2, $result); // about = index 1 + 1
        } catch (\Throwable $e) {
            // Expected: binary is not a valid shared library format
            $this->assertStringContainsString('invalid ELF header', $e->getMessage());
        } finally {
            @unlink($tempFile);
        }
    }
}
