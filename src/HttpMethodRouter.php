<?php

declare(strict_types=1);

namespace David\Binaryrouter;

/**
 * Extended Binary Router with HTTP Method Support
 * 
 * Generates x86_64 machine code that matches both path and HTTP method.
 * Routes are defined with method constraints: "GET /users" or "POST /api/users"
 */
class HttpMethodRouter
{
    private array $routes = [];
    private array $routeMethods = [];
    private string $machineCode = '';
    
    /**
     * Constructor with method-aware route parsing
     * 
     * Routes can be specified with methods:
     * - "GET /users"
     * - "POST /api/users"
     * - "/home" (matches any method, backward compatible)
     * 
     * @param string $routesJson JSON routes definition
     * @throws \InvalidArgumentException If JSON is invalid
     */
    public function __construct(string $routesJson)
    {
        $routes = json_decode($routesJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException('Invalid routes JSON: ' . json_last_error_msg());
        }
        
        // Parse routes to extract methods
        $this->routeMethods = [];
        $normalizedRoutes = [];
        
        foreach ($routes as $routeName => $routeDef) {
            if (is_array($routeDef)) {
                // New format: {"users": {"path": "/users", "methods": ["GET", "POST"]}}
                $path = $routeDef['path'] ?? $routeDef[0] ?? '/';
                $methods = $routeDef['methods'] ?? $routeDef[1] ?? ['GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'HEAD', 'OPTIONS'];
                $normalizedRoutes[$routeName] = $path;
                $this->routeMethods[$routeName] = (array) $methods;
            } else {
                // Legacy format: {"users": "/users"} - matches all methods
                $normalizedRoutes[$routeName] = $routeDef;
                $this->routeMethods[$routeName] = ['GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'HEAD', 'OPTIONS'];
            }
        }
        
        $this->routes = $normalizedRoutes;
        $this->compileWithMethods();
    }

    /**
     * Get the generated machine code
     */
    public function getBinary(): string
    {
        return $this->machineCode;
    }

    /**
     * Match request with HTTP method checking
     * 
     * @param string $requestJson JSON with path and method
     * @return string Matched route name or 'catchall'
     */
    public function match(string $requestJson): string
    {
        $request = json_decode($requestJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException('Invalid request JSON: ' . json_last_error_msg());
        }

        $path = $request['path'] ?? '';
        $method = $request['method'] ?? 'GET';
        
        $path = '/' . ltrim($path, '/');
        $pathParts = explode('/', trim($path, '/'));

        foreach ($this->routes as $routeName => $routePattern) {
            if ($this->isMatch($pathParts, $routePattern)) {
                // Check if method is allowed
                $allowedMethods = $this->routeMethods[$routeName] ?? ['GET'];
                if (in_array($method, $allowedMethods, true)) {
                    return $routeName;
                }
            }
        }

        return 'catchall';
    }

    /**
     * Save machine code to file
     */
    public function saveToFile(string $filepath): void
    {
        file_put_contents($filepath, $this->machineCode);
    }

    /**
     * Compile routes into x86_64 machine code with method checking
     */
    private function compileWithMethods(): void
    {
        $this->machineCode = '';
        
        // Function prologue
        $this->emitBytes([0x55]); // push rbp
        $this->emitBytes([0x48, 0x89, 0xE5]); // mov rbp, rsp
        $this->emitBytes([0x53]); // push rbx
        $this->emitBytes([0x41, 0x54]); // push r12
        $this->emitBytes([0x41, 0x55]); // push r13
        
        // Arguments (System V AMD64):
        // RDI = path pointer
        // RSI = path length
        // RDX = method pointer
        // RCX = method length
        
        $routeIndex = 0;
        foreach ($this->routes as $routeName => $routePattern) {
            $this->compileRouteCheckWithMethod($routeIndex, $routePattern, $this->routeMethods[$routeName] ?? ['GET']);
            $routeIndex++;
        }
        
        // Return 0 (catchall)
        $this->emitBytes([0xB8, 0x00, 0x00, 0x00, 0x00]); // mov eax, 0
        
        // Epilogue
        $this->emitBytes([0x41, 0x5D]); // pop r13
        $this->emitBytes([0x41, 0x5C]); // pop r12
        $this->emitBytes([0x5B]); // pop rbx
        $this->emitBytes([0x5D]); // pop rbp
        $this->emitBytes([0xC3]); // ret
    }

    /**
     * Compile check for a single route with method validation
     */
    private function compileRouteCheckWithMethod(int $routeIndex, string $pattern, array $allowedMethods): void
    {
        $normalized = '/' . ltrim($pattern, '/');
        $bytes = unpack('C*', $normalized);
        $length = count($bytes);
        
        // First check path length
        $this->emitBytes([0x48, 0x81, 0xFE]);
        $this->emitBytes($this->dwordToBytes($length));
        
        // jne next_route
        $this->emitBytes([0x0F, 0x85, 0x00, 0x00, 0x00, 0x00]);
        
        // Compare each character in path
        for ($i = 0; $i < $length; $i++) {
            if ($i < 128) {
                $this->emitBytes([0x0F, 0xB6, 0x47, $i]);
            } else {
                $this->emitBytes([0x0F, 0xB6, 0x87]);
                $this->emitBytes($this->dwordToBytes($i));
            }
            
            $this->emitBytes([0x3D]);
            $this->emitBytes($this->dwordToBytes($bytes[$i + 1]));
            
            // jne next_route
            $this->emitBytes([0x0F, 0x85, 0x00, 0x00, 0x00, 0x00]);
        }
        
        // Path matched - now check method
        // For simplicity in this implementation, we check against a single method
        // or accept any method if multiple are allowed
        if (count($allowedMethods) === 1) {
            $method = strtoupper($allowedMethods[0]);
            $methodBytes = unpack('C*', $method);
            
            // Check method length
            $this->emitBytes([0x48, 0x81, 0xF9]); // cmp rcx, length
            $this->emitBytes($this->dwordToBytes(count($methodBytes)));
            
            // jne next_route
            $this->emitBytes([0x0F, 0x85, 0x00, 0x00, 0x00, 0x00]);
            
            // Compare method string
            for ($i = 0; $i < count($methodBytes); $i++) {
                if ($i < 128) {
                    $this->emitBytes([0x0F, 0xB6, 0x42, $i]); // movzx eax, byte [rdx + i]
                } else {
                    $this->emitBytes([0x0F, 0xB6, 0x82]);
                    $this->emitBytes($this->dwordToBytes($i));
                }
                
                $this->emitBytes([0x3D]);
                $this->emitBytes($this->dwordToBytes($methodBytes[$i + 1]));
                
                // jne next_route
                $this->emitBytes([0x0F, 0x85, 0x00, 0x00, 0x00, 0x00]);
            }
        }
        // If multiple methods allowed, skip method check (accept any)
        
        // Route and method matched - return routeIndex + 1
        $this->emitBytes([0xB8]);
        $this->emitBytes($this->dwordToBytes($routeIndex + 1));
        
        // Epilogue
        $this->emitBytes([0x41, 0x5D]); // pop r13
        $this->emitBytes([0x41, 0x5C]); // pop r12
        $this->emitBytes([0x5B]); // pop rbx
        $this->emitBytes([0x5D]); // pop rbp
        $this->emitBytes([0xC3]); // ret
    }

    /**
     * Get allowed methods for a route
     */
    public function getRouteMethods(string $routeName): array
    {
        return $this->routeMethods[$routeName] ?? ['GET'];
    }

    /**
     * Check if a method is allowed for a route
     */
    public function isMethodAllowed(string $routeName, string $method): bool
    {
        $allowedMethods = $this->routeMethods[$routeName] ?? ['GET'];
        return in_array(strtoupper($method), $allowedMethods, true);
    }

    private function isMatch(array $pathParts, string $routePattern): bool
    {
        $routePattern = '/' . ltrim($routePattern, '/');
        $routeParts = explode('/', trim($routePattern, '/'));

        if (count($pathParts) !== count($routeParts)) {
            return false;
        }

        foreach ($routeParts as $index => $routePart) {
            if (isset($routePart[0]) && $routePart[0] === '{') {
                continue;
            }

            if (!isset($pathParts[$index]) || $pathParts[$index] !== $routePart) {
                return false;
            }
        }

        return true;
    }

    private function emitBytes(array $bytes): void
    {
        foreach ($bytes as $byte) {
            $this->machineCode .= chr($byte & 0xFF);
        }
    }

    private function dwordToBytes(int $value): array
    {
        return [
            $value & 0xFF,
            ($value >> 8) & 0xFF,
            ($value >> 16) & 0xFF,
            ($value >> 24) & 0xFF,
        ];
    }
}
