<?php

declare(strict_types=1);

namespace David\Binaryrouter;

/**
 * x86_64 Machine Code Router Generator
 * 
 * Generates x86_64 machine code that performs route matching at native speed.
 * The generated code takes a path string and returns the route index.
 */
class X86_64Router
{
    private array $routes = [];
    private string $code = '';
    private const SYSTEM_V_AMD64_ABI = true; // Linux/macOS calling convention
    
    // x86_64 registers
    private const RAX = 0;
    private const RCX = 1;
    private const RDX = 2;
    private const RBX = 3;
    private const RSP = 4;
    private const RBP = 5;
    private const RSI = 6;
    private const RDI = 7;
    private const R8 = 8;
    private const R9 = 9;
    private const R10 = 10;
    private const R11 = 11;
    private const R12 = 12;
    private const R13 = 13;
    private const R14 = 14;
    private const R15 = 15;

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
     * Get the generated machine code as binary string
     */
    public function getBinary(): string
    {
        return $this->code;
    }

    /**
     * Match a path against routes (PHP implementation)
     * The generated machine code would do this natively
     */
    public function match(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        $pathParts = explode('/', trim($path, '/'));

        foreach ($this->routes as $routeName => $routePattern) {
            if ($this->isMatch($pathParts, $routePattern)) {
                return $routeName;
            }
        }

        return 'catchall';
    }

    /**
     * Save machine code to file for execution via FFI
     */
    public function saveExecutable(string $filepath): void
    {
        // Add ELF header for Linux or appropriate format for target OS
        $executable = $this->wrapInExecutableFormat($this->code);
        file_put_contents($filepath, $executable);
        chmod($filepath, 0755);
    }

    /**
     * Compile routes into x86_64 machine code
     */
    private function compile(): void
    {
        $this->code = '';
        
        if (empty($this->routes)) {
            // Return catchall (0) if no routes
            $this->movRax(0);
            $this->ret();
            return;
        }

        // Function prologue
        $this->pushRbp();
        $this->movRbpRsp();
        
        // Save registers we'll use
        $this->pushReg(self::RBX);
        $this->pushReg(self::R12);
        $this->pushReg(self::R13);
        
        // RDI contains pointer to path string (System V AMD64 ABI)
        // RSI contains path length
        
        $routeIndex = 0;
        foreach ($this->routes as $routeName => $routePattern) {
            $this->compileRouteCheck($routeIndex, $routePattern);
            $routeIndex++;
        }
        
        // No match found - return catchall (0)
        $this->movRax(0);
        
        // Epilogue
        $this->popReg(self::R13);
        $this->popReg(self::R12);
        $this->popReg(self::RBX);
        $this->popRbp();
        $this->ret();
    }

    /**
     * Compile a single route check
     */
    private function compileRouteCheck(int $routeIndex, string $pattern): void
    {
        $normalizedPattern = '/' . ltrim($pattern, '/');
        $patternBytes = array_values(unpack('C*', $normalizedPattern));
        $patternLength = count($patternBytes);
        
        // Load path pointer into RBX
        $this->movRegReg(self::RBX, self::RDI);
        
        // Compare pattern character by character
        for ($i = 0; $i < $patternLength; $i++) {
            $byte = $patternBytes[$i];
            
            // Load byte from path[i]
            $this->movzxRaxBytePtrRbx($i);
            
            // Compare with pattern byte
            $this->cmpRaxImm8($byte);
            
            // If not equal, jump to next route
            $this->jneRelative(0); // Placeholder, will be patched
        }
        
        // Pattern matched - return route index + 1
        $this->movRax($routeIndex + 1);
        
        // Epilogue before return
        $this->popReg(self::R13);
        $this->popReg(self::R12);
        $this->popReg(self::RBX);
        $this->popRbp();
        $this->ret();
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
                continue; // Parameter matches anything
            }

            if (!isset($pathParts[$index]) || $pathParts[$index] !== $routePart) {
                return false;
            }
        }

        return true;
    }

    /**
     * x86_64 Instruction encoding methods
     */
    
    private function pushRbp(): void
    {
        $this->code .= "\x55";
    }

    private function popRbp(): void
    {
        $this->code .= "\x5D";
    }

    private function movRbpRsp(): void
    {
        $this->code .= "\x48\x89\xE5";
    }

    private function pushReg(int $reg): void
    {
        if ($reg < 8) {
            $this->code .= chr(0x50 + $reg);
        } else {
            $this->code .= "\x41\x50" . chr($reg - 8);
        }
    }

    private function popReg(int $reg): void
    {
        if ($reg < 8) {
            $this->code .= chr(0x58 + $reg);
        } else {
            $this->code .= "\x41\x58" . chr($reg - 8);
        }
    }

    private function movRax(int $value): void
    {
        $this->code .= "\x48\xC7\xC0";
        $this->code .= pack('V', $value);
    }

    private function movRegReg(int $dst, int $src): void
    {
        $this->code .= "\x48\x89";
        $this->code .= chr(0xC0 | ($src << 3) | $dst);
    }

    private function movzxRaxBytePtrRbx(int $offset): void
    {
        if ($offset === 0) {
            $this->code .= "\x48\x0F\xB6\x03";
        } else {
            $this->code .= "\x48\x0F\xB6\x83";
            $this->code .= pack('V', $offset);
        }
    }

    private function cmpRaxImm8(int $imm): void
    {
        $this->code .= "\x48\x83\xF8";
        $this->code .= chr($imm & 0xFF);
    }

    private function jneRelative(int $offset): void
    {
        $this->code .= "\x0F\x85";
        $this->code .= pack('V', $offset);
    }

    private function ret(): void
    {
        $this->code .= "\xC3";
    }

    private function wrapInExecutableFormat(string $code): string
    {
        // For simplicity, return raw code with ELF header
        // In production, use a proper ELF/PE/Mach-O generator
        return $this->createElf64($code);
    }

    private function createElf64(string $code): string
    {
        // Minimal ELF64 header for x86_64
        $elf = '';
        
        // ELF header (64 bytes)
        $elf .= "\x7FELF"; // Magic
        $elf .= "\x02"; // 64-bit
        $elf .= "\x01"; // Little endian
        $elf .= "\x01"; // ELF version
        $elf .= "\x00"; // OS/ABI (System V)
        $elf .= str_repeat("\x00", 8); // Padding
        $elf .= "\x02\x00"; // Type: EXEC
        $elf .= "\x3E\x00"; // Machine: x86_64
        $elf .= "\x01\x00\x00\x00"; // Version
        $elf .= pack('V', 0x400000 + 64 + 56); // Entry point (after headers)
        $elf .= pack('V', 64); // Program header offset
        $elf .= pack('V', 0); // Section header offset (none)
        $elf .= "\x00\x00\x00\x00"; // Flags
        $elf .= "\x40\x00"; // ELF header size (64)
        $elf .= "\x38\x00"; // Program header entry size (56)
        $elf .= "\x01\x00"; // Number of program headers
        $elf .= "\x40\x00"; // Section header entry size
        $elf .= "\x00\x00"; // Number of section headers
        $elf .= "\x00\x00"; // Section name string table index
        
        // Program header (56 bytes) - LOAD segment
        $elf .= "\x01\x00\x00\x00"; // Type: LOAD
        $elf .= "\x05\x00\x00\x00"; // Flags: R-X
        $elf .= pack('V', 0); // File offset
        $elf .= pack('V', 0x400000); // Virtual address
        $elf .= pack('V', 0x400000); // Physical address
        $elf .= pack('V', 64 + 56 + strlen($code)); // File size
        $elf .= pack('V', 64 + 56 + strlen($code)); // Memory size
        $elf .= pack('V', 0x1000); // Alignment
        
        // Code
        $elf .= $code;
        
        return $elf;
    }
}
