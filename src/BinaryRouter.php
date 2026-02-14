<?php

declare(strict_types=1);

namespace David\Binaryrouter;

class BinaryRouter
{
    private array $routes = [];
    private string $binary = '';
    private int $entryPoint = 0;
    private const CATCHALL_INDEX = 0;

    public function __construct(string $routesJson)
    {
        $routes = json_decode($routesJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException('Invalid routes JSON: ' . json_last_error_msg());
        }
        $this->routes = array_values($routes);
        $this->compile();
    }

    public function match(string $path): int
    {
        // Normalize path
        $path = '/' . ltrim($path, '/');
        
        // Try to match each route
        foreach ($this->routes as $index => $pattern) {
            if ($this->matchPattern($path, $pattern)) {
                return $index + 1; // 1-based index, 0 is catchall
            }
        }
        
        return self::CATCHALL_INDEX;
    }

    public function getBinary(): string
    {
        return $this->binary;
    }

    public function getEntryPoint(): int
    {
        return $this->entryPoint;
    }

    private function compile(): void
    {
        $this->binary = '';
        $this->entryPoint = 0;
        
        if (empty($this->routes)) {
            return;
        }

        // Generate machine code for each route
        foreach ($this->routes as $index => $pattern) {
            $this->compileRoute($index, $pattern);
        }
        
        // Add catchall return at the end (return 0)
        $this->addBytes([0xB8, 0x00, 0x00, 0x00, 0x00]); // mov eax, 0
        $this->addBytes([0xC3]); // ret
    }

    private function compileRoute(int $index, string $pattern): void
    {
        // Normalize pattern
        $pattern = '/' . ltrim($pattern, '/');
        $patternParts = $this->parsePattern($pattern);
        
        // Generate comparison code
        // This is a simplified version - real implementation would generate
        // actual x86_64 machine code for string comparison
        
        // For now, we generate placeholder code structure
        // In a real implementation, this would emit:
        // - Load path pointer into register
        // - Compare each character with pattern
        // - Handle wildcards like {param}
        // - Jump to success or next route
        
        $routeCode = $this->generateRouteMatcher($index, $patternParts);
        $this->addBytes($routeCode);
    }

    private function parsePattern(string $pattern): array
    {
        $parts = explode('/', trim($pattern, '/'));
        $result = [];
        
        foreach ($parts as $part) {
            if (empty($part)) {
                continue;
            }
            
            if (isset($part[0]) && $part[0] === '{' && substr($part, -1) === '}') {
                $result[] = ['type' => 'param', 'name' => substr($part, 1, -1)];
            } else {
                $result[] = ['type' => 'literal', 'value' => $part];
            }
        }
        
        return $result;
    }

    private function generateRouteMatcher(int $routeIndex, array $parts): array
    {
        $code = [];
        
        // Simplified machine code generation
        // In real implementation, this would emit x86_64 instructions
        // For now, we create a placeholder structure
        
        // mov eax, routeIndex + 1 (if matched)
        $code[] = 0xB8;
        $code[] = ($routeIndex + 1) & 0xFF;
        $code[] = (($routeIndex + 1) >> 8) & 0xFF;
        $code[] = (($routeIndex + 1) >> 16) & 0xFF;
        $code[] = (($routeIndex + 1) >> 24) & 0xFF;
        
        // ret
        $code[] = 0xC3;
        
        return $code;
    }

    private function matchPattern(string $path, string $pattern): bool
    {
        $pathParts = explode('/', trim($path, '/'));
        $patternParts = $this->parsePattern($pattern);
        
        if (count($pathParts) !== count($patternParts)) {
            return false;
        }
        
        foreach ($patternParts as $index => $part) {
            if (!isset($pathParts[$index])) {
                return false;
            }
            
            if ($part['type'] === 'literal') {
                if ($pathParts[$index] !== $part['value']) {
                    return false;
                }
            }
            // Params always match
        }
        
        return true;
    }

    private function addBytes(array $bytes): void
    {
        foreach ($bytes as $byte) {
            $this->binary .= chr($byte & 0xFF);
        }
    }

    public function saveToFile(string $filepath): void
    {
        file_put_contents($filepath, $this->binary);
    }
}
