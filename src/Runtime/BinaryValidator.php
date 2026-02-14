<?php

declare(strict_types=1);

namespace David\Binaryrouter\Runtime;

/**
 * Validates and analyzes binary files for executable format compatibility
 * 
 * Detects ELF (Linux), PE/COFF (Windows), Mach-O (macOS), and raw machine code formats.
 * Determines if a binary can be loaded via FFI based on its headers.
 */
class BinaryValidator
{
    /** @var string Binary file content */
    private string $binary;
    
    /** @var string|null Path to the binary file */
    private ?string $filePath;
    
    /** Format constants */
    public const FORMAT_UNKNOWN = 'unknown';
    public const FORMAT_RAW = 'raw';
    public const FORMAT_ELF = 'elf';
    public const FORMAT_PE = 'pe';
    public const FORMAT_MACHO = 'macho';
    
    /** Architecture constants */
    public const ARCH_UNKNOWN = 'unknown';
    public const ARCH_X86_64 = 'x86_64';
    public const ARCH_X86 = 'x86';
    public const ARCH_ARM64 = 'arm64';
    public const ARCH_ARM = 'arm';
    
    /** @var string Detected format */
    private string $format = self::FORMAT_UNKNOWN;
    
    /** @var string Detected architecture */
    private string $architecture = self::ARCH_UNKNOWN;
    
    /** @var bool Whether headers are valid for FFI execution */
    private bool $hasValidHeaders = false;
    
    /** @var array<string, mixed> Additional metadata from headers */
    private array $metadata = [];

    /**
     * Create validator from file path
     */
    public static function fromFile(string $filePath): self
    {
        if (!file_exists($filePath)) {
            throw new \InvalidArgumentException("Binary file not found: {$filePath}");
        }
        
        $binary = file_get_contents($filePath);
        if ($binary === false) {
            throw new \RuntimeException("Failed to read binary file: {$filePath}");
        }
        
        $validator = new self($binary);
        $validator->filePath = $filePath;
        return $validator;
    }

    /**
     * Create validator from binary string
     */
    public static function fromString(string $binary): self
    {
        return new self($binary);
    }

    private function __construct(string $binary)
    {
        $this->binary = $binary;
        $this->filePath = null;
        $this->analyze();
    }

    /**
     * Get the binary content
     */
    public function getBinary(): string
    {
        return $this->binary;
    }

    /**
     * Get detected format (elf, pe, macho, raw, unknown)
     */
    public function getFormat(): string
    {
        return $this->format;
    }

    /**
     * Get detected architecture (x86_64, x86, arm64, arm, unknown)
     */
    public function getArchitecture(): string
    {
        return $this->architecture;
    }

    /**
     * Check if binary has valid executable headers for FFI
     */
    public function hasValidHeaders(): bool
    {
        return $this->hasValidHeaders;
    }

    /**
     * Check if this is raw machine code without headers
     */
    public function isRawMachineCode(): bool
    {
        return $this->format === self::FORMAT_RAW;
    }

    /**
     * Get metadata extracted from headers
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    /**
     * Check if binary can be executed on current platform
     */
    public function isExecutableOnCurrentPlatform(): bool
    {
        if (!$this->hasValidHeaders) {
            return false;
        }
        
        $currentOs = PHP_OS_FAMILY;
        $currentArch = php_uname('m');
        
        // Map format to OS
        $formatToOs = [
            self::FORMAT_ELF => 'Linux',
            self::FORMAT_PE => 'Windows',
            self::FORMAT_MACHO => 'Darwin',
        ];
        
        // Map architecture names
        $archMap = [
            'x86_64' => ['x86_64', 'amd64'],
            'x86' => ['x86', 'i386', 'i686'],
            'arm64' => ['arm64', 'aarch64'],
            'arm' => ['arm'],
        ];
        
        // Check OS compatibility
        if (!isset($formatToOs[$this->format]) || $formatToOs[$this->format] !== $currentOs) {
            return false;
        }
        
        // Check architecture compatibility
        $expectedArchs = $archMap[$this->architecture] ?? [$this->architecture];
        if (!in_array($currentArch, $expectedArchs, true)) {
            return false;
        }
        
        return true;
    }

    /**
     * Get human-readable description of the binary
     */
    public function getDescription(): string
    {
        $parts = [];
        
        if ($this->filePath) {
            $parts[] = "File: {$this->filePath}";
        }
        
        $parts[] = "Size: " . strlen($this->binary) . " bytes";
        $parts[] = "Format: " . strtoupper($this->format);
        $parts[] = "Architecture: " . $this->architecture;
        $parts[] = "Valid Headers: " . ($this->hasValidHeaders ? 'Yes' : 'No');
        $parts[] = "FFI Compatible: " . ($this->isExecutableOnCurrentPlatform() ? 'Yes' : 'No');
        
        if (!empty($this->metadata)) {
            foreach ($this->metadata as $key => $value) {
                $parts[] = ucfirst($key) . ": " . $value;
            }
        }
        
        return implode("\n", $parts);
    }

    /**
     * Analyze binary to detect format and headers
     */
    private function analyze(): void
    {
        if (strlen($this->binary) < 4) {
            $this->format = self::FORMAT_UNKNOWN;
            return;
        }
        
        // Check for ELF format
        if ($this->checkElf()) {
            return;
        }
        
        // Check for PE format
        if ($this->checkPe()) {
            return;
        }
        
        // Check for Mach-O format
        if ($this->checkMachO()) {
            return;
        }
        
        // Check if it looks like raw x86_64 machine code
        if ($this->checkRawMachineCode()) {
            $this->format = self::FORMAT_RAW;
            $this->hasValidHeaders = false;
            return;
        }
        
        $this->format = self::FORMAT_UNKNOWN;
        $this->hasValidHeaders = false;
    }

    /**
     * Check for ELF format (Linux)
     */
    private function checkElf(): bool
    {
        // ELF magic: 0x7F 'E' 'L' 'F'
        if (!isset($this->binary[3])) {
            return false;
        }
        
        if ($this->binary[0] !== "\x7F" || 
            $this->binary[1] !== 'E' || 
            $this->binary[2] !== 'L' || 
            $this->binary[3] !== 'F') {
            return false;
        }
        
        $this->format = self::FORMAT_ELF;
        $this->hasValidHeaders = true;
        
        // Parse ELF header
        if (strlen($this->binary) >= 20) {
            // Class (32/64-bit)
            $class = ord($this->binary[4]);
            $this->metadata['class'] = ($class === 2) ? '64-bit' : (($class === 1) ? '32-bit' : 'unknown');
            
            // Endianness
            $endian = ord($this->binary[5]);
            $this->metadata['endian'] = ($endian === 2) ? 'big' : 'little';
            
            // Machine type (offset 18 for 64-bit)
            if (strlen($this->binary) >= 19) {
                $machine = ord($this->binary[18]) | (ord($this->binary[19]) << 8);
                
                switch ($machine) {
                    case 0x3E: // EM_X86_64
                        $this->architecture = self::ARCH_X86_64;
                        break;
                    case 0x03: // EM_386
                        $this->architecture = self::ARCH_X86;
                        break;
                    case 0xB7: // EM_AARCH64
                        $this->architecture = self::ARCH_ARM64;
                        break;
                    case 0x28: // EM_ARM
                        $this->architecture = self::ARCH_ARM;
                        break;
                }
            }
            
            // Entry point (offset 24 for 64-bit)
            if ($class === 2 && strlen($this->binary) >= 32) {
                $entryPoint = unpack('Q', substr($this->binary, 24, 8))[1];
                $this->metadata['entry_point'] = sprintf('0x%016X', $entryPoint);
            }
        }
        
        return true;
    }

    /**
     * Check for PE format (Windows)
     */
    private function checkPe(): bool
    {
        // DOS header starts with 'MZ'
        if (strlen($this->binary) < 2) {
            return false;
        }
        
        if ($this->binary[0] !== 'M' || $this->binary[1] !== 'Z') {
            return false;
        }
        
        // Get PE header offset from DOS header (at offset 60)
        if (strlen($this->binary) < 64) {
            return false;
        }
        
        $peOffset = unpack('V', substr($this->binary, 60, 4))[1];
        
        if ($peOffset >= strlen($this->binary) - 4) {
            return false;
        }
        
        // Check PE signature 'PE\0\0'
        if ($this->binary[$peOffset] !== 'P' || 
            $this->binary[$peOffset + 1] !== 'E' ||
            $this->binary[$peOffset + 2] !== "\x00" ||
            $this->binary[$peOffset + 3] !== "\x00") {
            return false;
        }
        
        $this->format = self::FORMAT_PE;
        $this->hasValidHeaders = true;
        
        // Parse COFF header
        $coffOffset = $peOffset + 4;
        if (strlen($this->binary) >= $coffOffset + 20) {
            // Machine type (offset 0 in COFF)
            $machine = unpack('v', substr($this->binary, $coffOffset, 2))[1];
            
            switch ($machine) {
                case 0x8664: // IMAGE_FILE_MACHINE_AMD64
                    $this->architecture = self::ARCH_X86_64;
                    break;
                case 0x14c: // IMAGE_FILE_MACHINE_I386
                    $this->architecture = self::ARCH_X86;
                    break;
                case 0xAA64: // IMAGE_FILE_MACHINE_ARM64
                    $this->architecture = self::ARCH_ARM64;
                    break;
                case 0x1c0: // IMAGE_FILE_MACHINE_ARM
                    $this->architecture = self::ARCH_ARM;
                    break;
            }
            
            // Number of sections
            $numSections = unpack('v', substr($this->binary, $coffOffset + 2, 2))[1];
            $this->metadata['sections'] = $numSections;
            
            // Characteristics
            $characteristics = unpack('v', substr($this->binary, $coffOffset + 18, 2))[1];
            $this->metadata['executable'] = ($characteristics & 0x0002) !== 0; // IMAGE_FILE_EXECUTABLE_IMAGE
        }
        
        return true;
    }

    /**
     * Check for Mach-O format (macOS)
     */
    private function checkMachO(): bool
    {
        if (strlen($this->binary) < 4) {
            return false;
        }
        
        // Mach-O magic numbers
        $magic = unpack('N', substr($this->binary, 0, 4))[1];
        
        $isMachO = false;
        $is64Bit = false;
        
        switch ($magic) {
            case 0xFEEDFACE: // MH_MAGIC (32-bit)
                $isMachO = true;
                $is64Bit = false;
                break;
            case 0xFEEDFACF: // MH_MAGIC_64 (64-bit)
                $isMachO = true;
                $is64Bit = true;
                break;
            case 0xCAFEBABE: // FAT_MAGIC (universal binary)
            case 0xCAFEBABF: // FAT_MAGIC_64
                $isMachO = true;
                $is64Bit = false; // Can contain both
                break;
        }
        
        if (!$isMachO) {
            return false;
        }
        
        $this->format = self::FORMAT_MACHO;
        $this->hasValidHeaders = true;
        $this->metadata['class'] = $is64Bit ? '64-bit' : '32-bit';
        
        // Parse header
        if ($is64Bit && strlen($this->binary) >= 12) {
            // CPU type (offset 4) - use unsigned interpretation
            $cpuTypeData = unpack('I', substr($this->binary, 4, 4))[1];
            
            // Handle signed interpretation for comparison
            $cpuType = $cpuTypeData > 2147483647 ? $cpuTypeData - 4294967296 : $cpuTypeData;
            
            // CPU type constants (with ABI64 flag for 64-bit)
            $CPU_TYPE_X86 = 0x00000007;
            $CPU_TYPE_X86_64 = 0x01000007;
            $CPU_TYPE_ARM = 0x0000000C;
            $CPU_TYPE_ARM64 = 0x0100000C;
            
            // Check against full type (including ABI64 bit for 64-bit architectures)
            switch ($cpuType) {
                case $CPU_TYPE_X86:
                    $this->architecture = self::ARCH_X86;
                    break;
                case $CPU_TYPE_X86_64:
                    $this->architecture = self::ARCH_X86_64;
                    break;
                case $CPU_TYPE_ARM:
                    $this->architecture = self::ARCH_ARM;
                    break;
                case $CPU_TYPE_ARM64:
                    $this->architecture = self::ARCH_ARM64;
                    break;
            }
            
            // File type (offset 12 for 64-bit)
            if (strlen($this->binary) >= 16) {
                $fileType = unpack('I', substr($this->binary, 12, 4))[1];
                $fileTypeNames = [
                    2 => 'MH_EXECUTE',
                    6 => 'MH_DYLIB',
                    8 => 'MH_BUNDLE',
                ];
                $this->metadata['file_type'] = $fileTypeNames[$fileType] ?? 'Unknown (' . $fileType . ')';
            }
        }
        
        return true;
    }

    /**
     * Check if binary appears to be raw x86_64 machine code
     */
    private function checkRawMachineCode(): bool
    {
        // Minimum size for meaningful code
        if (strlen($this->binary) < 5) {
            return false;
        }
        
        // Common x86_64 function prologue patterns
        $firstByte = ord($this->binary[0]);
        
        // push rbp (0x55)
        // push rbx (0x53)
        // push r12 (0x41 0x54)
        // sub rsp, imm (0x48 0x83 0xEC)
        $validPrologues = [
            0x55, // push rbp
            0x53, // push rbx
            0x41, // push r12-r15
            0x48, // REX.W prefix (common in x86_64)
            0x4C, // REX.R prefix
            0x90, // nop
        ];
        
        if (!in_array($firstByte, $validPrologues, true)) {
            return false;
        }
        
        // Check for reasonable instruction patterns
        $validCount = 0;
        $sampleSize = min(100, strlen($this->binary));
        
        for ($i = 0; $i < $sampleSize; $i++) {
            $byte = ord($this->binary[$i]);
            // Common x86_64 instruction bytes
            if ($byte <= 0x5F || ($byte >= 0x80 && $byte <= 0xFF)) {
                $validCount++;
            }
        }
        
        // If most bytes look like valid instructions, it's probably machine code
        $validityRatio = $validCount / $sampleSize;
        
        if ($validityRatio > 0.7) {
            // Assume x86_64 since that's what our router generates
            $this->architecture = self::ARCH_X86_64;
            return true;
        }
        
        return false;
    }
}
