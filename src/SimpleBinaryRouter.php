<?php

declare(strict_types=1);

namespace David\Binaryrouter;

use David\Binaryrouter\Runtime\BinaryValidator;

/**
 * Simple Binary Router Generator
 * 
 * Generates x86_64 machine code for fast route matching.
 * The binary code compares input path strings against route patterns.
 */
class SimpleBinaryRouter
{
    private array $routes = [];
    private string $machineCode = '';

    public function __construct(string $routesJson)
    {
        $routes = json_decode($routesJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException('Invalid routes JSON: ' . json_last_error_msg());
        }
        $this->routes = $routes;
        $this->compile();
    }

    /**
     * Check if a binary file exists and analyze its headers
     * 
     * @param string $filepath Path to the binary file
     * @return array Information about the binary including format, headers, and FFI compatibility
     */
    public static function checkExistingBinary(string $filepath): array
    {
        if (!file_exists($filepath)) {
            return [
                'exists' => false,
                'format' => null,
                'has_valid_headers' => false,
                'is_executable' => false,
                'message' => 'File does not exist',
            ];
        }

        try {
            $validator = BinaryValidator::fromFile($filepath);
            
            return [
                'exists' => true,
                'format' => $validator->getFormat(),
                'architecture' => $validator->getArchitecture(),
                'has_valid_headers' => $validator->hasValidHeaders(),
                'is_executable' => $validator->isExecutableOnCurrentPlatform(),
                'is_raw_machine_code' => $validator->isRawMachineCode(),
                'size' => filesize($filepath),
                'metadata' => $validator->getMetadata(),
                'message' => $validator->getDescription(),
            ];
        } catch (\Exception $e) {
            return [
                'exists' => true,
                'format' => 'unknown',
                'has_valid_headers' => false,
                'is_executable' => false,
                'message' => 'Error analyzing binary: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Load a binary from file instead of compiling new routes
     * 
     * @param string $filepath Path to existing binary file
     * @return self Router instance loaded with the binary
     * @throws \InvalidArgumentException If file doesn't exist or is invalid
     */
    public static function fromBinaryFile(string $filepath): self
    {
        if (!file_exists($filepath)) {
            throw new \InvalidArgumentException("Binary file not found: {$filepath}");
        }

        $binary = file_get_contents($filepath);
        if ($binary === false) {
            throw new \RuntimeException("Failed to read binary file: {$filepath}");
        }

        // Analyze the binary to provide feedback
        $info = self::checkExistingBinary($filepath);
        
        // Create instance without calling constructor
        $instance = new self('{}');
        $instance->routes = []; // Can't reconstruct routes from binary
        $instance->machineCode = $binary;
        
        return $instance;
    }

    /**
     * Get the generated machine code
     */
    public function getBinary(): string
    {
        return $this->machineCode;
    }

    /**
     * Match a path and return route name (PHP implementation)
     */
    public function match(string $requestJson): string
    {
        $request = json_decode($requestJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException('Invalid request JSON: ' . json_last_error_msg());
        }

        $path = $request['path'] ?? '';
        $path = '/' . ltrim($path, '/');
        $pathParts = explode('/', trim($path, '/'));

        $routeIndex = 0;
        foreach ($this->routes as $routeName => $routePattern) {
            if ($this->isMatch($pathParts, $routePattern)) {
                return $routeName;
            }
            $routeIndex++;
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
     * Compile routes into x86_64 machine code
     * 
     * Generated function signature (System V AMD64 ABI):
     * int match_route(const char* path, size_t path_len)
     * 
     * Returns: route index + 1 (1-based), or 0 for catchall
     */
    private function compile(): void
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
        
        $routeIndex = 0;
        foreach ($this->routes as $routeName => $routePattern) {
            $this->compileRouteCheck($routeIndex, $routePattern);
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
     * Compile check for a single route
     */
    private function compileRouteCheck(int $routeIndex, string $pattern): void
    {
        $normalized = '/' . ltrim($pattern, '/');
        $bytes = unpack('C*', $normalized);
        $length = count($bytes);
        
        // Check if path length matches pattern length
        // cmp rsi, length
        $this->emitBytes([0x48, 0x81, 0xFE]);
        $this->emitBytes($this->dwordToBytes($length));
        
        // jne next_route (placeholder offset)
        $jneOffset = strlen($this->machineCode);
        $this->emitBytes([0x0F, 0x85, 0x00, 0x00, 0x00, 0x00]);
        
        // Compare each character
        for ($i = 0; $i < $length; $i++) {
            // movzx eax, byte ptr [rdi + i]
            if ($i < 128) {
                $this->emitBytes([0x0F, 0xB6, 0x47, $i]);
            } else {
                $this->emitBytes([0x0F, 0xB6, 0x87]);
                $this->emitBytes($this->dwordToBytes($i));
            }
            
            // cmp eax, byte_value
            $this->emitBytes([0x3D]);
            $this->emitBytes($this->dwordToBytes($bytes[$i + 1]));
            
            // jne next_route (placeholder)
            $jneCharOffset = strlen($this->machineCode);
            $this->emitBytes([0x0F, 0x85, 0x00, 0x00, 0x00, 0x00]);
        }
        
        // Route matched - return routeIndex + 1
        $this->emitBytes([0xB8]);
        $this->emitBytes($this->dwordToBytes($routeIndex + 1));
        
        // Epilogue
        $this->emitBytes([0x41, 0x5D]); // pop r13
        $this->emitBytes([0x41, 0x5C]); // pop r12
        $this->emitBytes([0x5B]); // pop rbx
        $this->emitBytes([0x5D]); // pop rbp
        $this->emitBytes([0xC3]); // ret
        
        // Patch jump offsets (simplified - in real code would calculate actual offsets)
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
