<?php

declare(strict_types=1);

namespace David\Binaryrouter\Tests;

use David\Binaryrouter\SimpleBinaryRouter;
use David\Binaryrouter\Runtime\FfiRunner;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests for binary router with FFI execution
 * @requires extension ffi
 */
class BinaryIntegrationTest extends TestCase
{
    private ?FfiRunner $runner = null;

    protected function setUp(): void
    {
        if (!extension_loaded('ffi')) {
            $this->markTestSkipped('FFI extension not available');
        }
    }

    protected function tearDown(): void
    {
        if ($this->runner !== null) {
            unset($this->runner);
            $this->runner = null;
        }
    }

    public function testBinaryGenerationAndInspection(): void
    {
        $routes = json_encode([
            'home' => '/',
            'about' => '/about',
            'users' => '/users',
        ]);

        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();

        // Binary should contain x86_64 instructions
        $this->assertNotEmpty($binary);
        $this->assertGreaterThan(20, strlen($binary));

        // Should start with function prologue (push rbp)
        $this->assertEquals(0x55, ord($binary[0]));

        // Should end with return instruction
        $this->assertEquals(0xC3, ord($binary[strlen($binary) - 1]));
    }

    public function testBinaryHexDump(): void
    {
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);

        $runner = new FfiRunner($router);
        $disassembly = $runner->getDisassemblyHint();

        $this->assertStringContainsString('Binary length:', $disassembly);
        $this->assertStringContainsString('Hex dump:', $disassembly);
    }

    public function testRouteMatchingConsistency(): void
    {
        $routes = json_encode([
            'home' => '/',
            'about' => '/about',
            'users' => '/users',
            'user_profile' => '/users/{id}',
        ]);

        $router = new SimpleBinaryRouter($routes);
        $testCases = [
            ['path' => '/', 'expected_php' => 'home'],
            ['path' => '/about', 'expected_php' => 'about'],
            ['path' => '/users', 'expected_php' => 'users'],
            ['path' => '/users/123', 'expected_php' => 'user_profile'],
            ['path' => '/nonexistent', 'expected_php' => 'catchall'],
        ];

        foreach ($testCases as $case) {
            $result = $router->match(json_encode(['path' => $case['path']]));
            $this->assertEquals(
                $case['expected_php'],
                $result,
                "Path {$case['path']} should match {$case['expected_php']}"
            );
        }
    }

    public function testBinaryFileOutput(): void
    {
        $routes = json_encode(['home' => '/', 'about' => '/about']);
        $router = new SimpleBinaryRouter($routes);

        $tempFile = sys_get_temp_dir() . '/integration_test_' . uniqid() . '.bin';
        $router->saveToFile($tempFile);

        $this->assertFileExists($tempFile);
        $this->assertEquals($router->getBinary(), file_get_contents($tempFile));

        unlink($tempFile);
    }

    public function testFfiRunnerAvailability(): void
    {
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);

        $runner = new FfiRunner($router);
        // FFI may or may not be available depending on system configuration
        // The binary generated is raw machine code, not a proper ELF/PE/Mach-O
        // so FFI loading will likely fail, but it shouldn't crash
        $this->assertIsBool($runner->isAvailable());
    }

    public function testEmptyRoutesBinaryGeneration(): void
    {
        $routes = json_encode([]);
        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();

        $this->assertNotEmpty($binary);
        // Should still have prologue and epilogue
        $this->assertGreaterThan(10, strlen($binary));
    }

    public function testComplexRoutesBinaryGeneration(): void
    {
        $routes = json_encode([
            'api_users' => '/api/users',
            'api_user_detail' => '/api/users/{id}',
            'api_user_posts' => '/api/users/{id}/posts',
            'api_user_post_detail' => '/api/users/{id}/posts/{postId}',
            'api_health' => '/api/health',
        ]);

        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();

        // Complex routes should generate more machine code
        $this->assertGreaterThan(50, strlen($binary));

        // Test all routes match correctly
        $this->assertEquals('api_users', $router->match(json_encode(['path' => '/api/users'])));
        $this->assertEquals('api_user_detail', $router->match(json_encode(['path' => '/api/users/123'])));
        $this->assertEquals('api_user_posts', $router->match(json_encode(['path' => '/api/users/123/posts'])));
        $this->assertEquals('api_user_post_detail', $router->match(json_encode(['path' => '/api/users/123/posts/456'])));
        $this->assertEquals('api_health', $router->match(json_encode(['path' => '/api/health'])));
        $this->assertEquals('catchall', $router->match(json_encode(['path' => '/api/unknown'])));
    }
}
