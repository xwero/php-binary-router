<?php

declare(strict_types=1);

namespace David\Binaryrouter;

/**
 * ARM64 Binary Router Generator
 * 
 * Generates ARM64 (AArch64) machine code for route matching on ARM processors.
 * Supports Apple Silicon (M1/M2/M3) and ARM64 Linux servers.
 */
class Arm64Router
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

        foreach ($this->routes as $routeName => $routePattern) {
            if ($this->isMatch($pathParts, $routePattern)) {
                return $routeName;
            }
        }

        return 'catchall';
    }

    /**
     * Compile routes into ARM64 machine code
     * 
     * ARM64 calling convention (AArch64 AAPCS):
     * - x0-x7: Arguments (x0 = path pointer, x1 = path length)
     * - x0: Return value
     * - x19-x28: Callee-saved registers
     * - sp: Stack pointer (must be 16-byte aligned)
     */
    private function compile(): void
    {
        $this->machineCode = '';
        
        // Function prologue
        $this->emitBytes([0xFD, 0x7B, 0xBF, 0xA9]); // stp x29, x30, [sp, #-16]!
        $this->emitBytes([0xFD, 0x03, 0x00, 0x91]); // mov x29, sp
        
        // Save callee-saved registers we'll use
        $this->emitBytes([0xF4, 0x4F, 0xBF, 0xA9]); // stp x20, x19, [sp, #-16]!
        
        // Arguments:
        // x0 = path pointer
        // x1 = path length
        
        // Save arguments
        $this->emitBytes([0xF5, 0x03, 0x00, 0xAA]); // mov x21, x0 (path pointer)
        $this->emitBytes([0xF6, 0x03, 0x01, 0xAA]); // mov x22, x1 (path length)
        
        $routeIndex = 0;
        foreach ($this->routes as $routeName => $routePattern) {
            $this->compileRouteCheck($routeIndex, $routePattern);
            $routeIndex++;
        }
        
        // Return 0 (catchall)
        $this->emitBytes([0x00, 0x00, 0x80, 0xD2]); // mov x0, #0
        
        // Epilogue
        $this->emitBytes([0xF4, 0x4F, 0xC1, 0xA8]); // ldp x20, x19, [sp], #16
        $this->emitBytes([0xFD, 0x7B, 0xC1, 0xA8]); // ldp x29, x30, [sp], #16
        $this->emitBytes([0xC0, 0x03, 0x5F, 0xD6]); // ret
    }

    /**
     * Compile check for a single route
     */
    private function compileRouteCheck(int $routeIndex, string $pattern): void
    {
        $normalized = '/' . ltrim($pattern, '/');
        $bytes = unpack('C*', $normalized);
        $length = count($bytes);
        
        // Compare path length: cmp x22, #length
        if ($length < 4096) {
            // Use immediate comparison for small values
            $this->emitBytes($this->encodeCmpImmediate(22, $length));
        } else {
            // Load into register first
            $this->emitBytes($this->encodeMovWideImmediate(23, $length));
            $this->emitBytes([0xE0, 0x02, 0x17, 0xEB]); // cmp x22, x23
        }
        
        // b.ne next_route
        $this->emitBranchConditional(1, 1); // b.ne (condition: NE = 1)
        
        // Compare each character
        for ($i = 0; $i < $length; $i++) {
            // Load byte: ldrb w23, [x21, #i]
            if ($i < 256) {
                $this->emitBytes($this->encodeLoadByteImmediate(23, 21, $i));
            } else {
                // Use offset register
                $this->emitBytes($this->encodeMovWideImmediate(24, $i));
                $this->emitBytes([0x78, 0x6A, 0x68, 0xB8]); // ldrb w23, [x21, x24]
            }
            
            // Compare with pattern byte
            $this->emitBytes($this->encodeCmpImmediate(23, $bytes[$i + 1]));
            
            // b.ne next_route
            $this->emitBranchConditional(1, 1);
        }
        
        // Route matched - return routeIndex + 1
        $this->emitBytes($this->encodeMovWideImmediate(0, $routeIndex + 1));
        
        // Epilogue before return
        $this->emitBytes([0xF4, 0x4F, 0xC1, 0xA8]); // ldp x20, x19, [sp], #16
        $this->emitBytes([0xFD, 0x7B, 0xC1, 0xA8]); // ldp x29, x30, [sp], #16
        $this->emitBytes([0xC0, 0x03, 0x5F, 0xD6]); // ret
    }

    /**
     * Encode CMP immediate instruction
     * CMP Xn, #imm
     */
    private function encodeCmpImmediate(int $reg, int $imm): array
    {
        // SUBS XZR, Xn, #imm
        // sf=1 (64-bit), op=1, S=1, opcode=110100010
        $instr = 0xF100001F;
        $instr |= ($reg & 0x1F) << 5;
        
        // Encode 12-bit immediate
        if ($imm < 4096) {
            $instr |= ($imm & 0xFFF) << 10;
        }
        
        return $this->dwordToBytes($instr);
    }

    /**
     * Encode MOV wide immediate
     * MOVZ Xd, #imm{, LSL #shift}
     */
    private function encodeMovWideImmediate(int $reg, int $imm, int $shift = 0): array
    {
        // MOVZ instruction: sf=1, opc=10, hw=shift/16, imm16=imm
        // 1 10 100101 hw imm16 Rd
        $hw = ($shift / 16) & 0x3;
        $instr = 0xD2800000;
        $instr |= ($reg & 0x1F);
        $instr |= ($imm & 0xFFFF) << 5;
        $instr |= $hw << 21;
        
        return $this->dwordToBytes($instr);
    }

    /**
     * Encode LDRB (immediate) instruction
     * LDRB Wt, [Xn, #offset]
     */
    private function encodeLoadByteImmediate(int $dst, int $base, int $offset): array
    {
        // LDRB (unsigned offset): size=00, V=0, opc=01
        // 00 111 0 01 imm12 Rn Rt
        $instr = 0x39400000;
        $instr |= ($dst & 0x1F);
        $instr |= ($base & 0x1F) << 5;
        $instr |= ($offset & 0xFFF) << 10;
        
        return $this->dwordToBytes($instr);
    }

    /**
     * Emit conditional branch
     * cond: 0=EQ, 1=NE, 2=HS/CS, 3=LO/CC, etc.
     */
    private function emitBranchConditional(int $cond, int $offset): void
    {
        // B.cond: 01010100 imm19 cond
        $instr = 0x54000000;
        $instr |= ($offset & 0x7FFFF) << 5;
        $instr |= ($cond & 0xF);
        
        $this->emitBytes($this->dwordToBytes($instr));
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

    /**
     * Save machine code to file
     */
    public function saveToFile(string $filepath): void
    {
        file_put_contents($filepath, $this->machineCode);
    }
}
