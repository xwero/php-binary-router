<?php

declare(strict_types=1);

namespace David\Binaryrouter\Generator;

/**
 * ELF64 Executable Generator
 * 
 * Wraps raw machine code in a proper ELF64 format for Linux systems.
 * Enables FFI execution of generated router binaries.
 */
class Elf64Generator
{
    /** @var string Raw machine code */
    private string $machineCode;
    
    /** @var int Virtual address base */
    private int $baseAddress = 0x400000;
    
    /** @var int Page size */
    private int $pageSize = 0x1000;

    public function __construct(string $machineCode)
    {
        $this->machineCode = $machineCode;
    }

    /**
     * Generate a complete ELF64 executable
     */
    public function generate(): string
    {
        $codeSize = strlen($this->machineCode);
        $codeAligned = $this->alignUp($codeSize, $this->pageSize);
        
        // Build sections
        $elf = '';
        
        // ELF Header (64 bytes)
        $elf .= $this->generateElfHeader();
        
        // Program Header (56 bytes per entry)
        $elf .= $this->generateProgramHeaders($codeAligned);
        
        // Section Header (64 bytes per entry) - Optional but included for completeness
        // We place section headers after the code
        $sectionHeadersOffset = 64 + (2 * 56); // After ELF header and 2 program headers
        $codeOffset = $sectionHeadersOffset;
        
        // Pad to code offset
        $elf = str_pad($elf, $codeOffset, "\x00");
        
        // Code section
        $elf .= $this->machineCode;
        
        return $elf;
    }

    /**
     * Generate ELF64 header
     */
    private function generateElfHeader(): string
    {
        $header = '';
        
        // e_ident[EI_MAG0-3] - Magic number
        $header .= "\x7FELF";
        
        // e_ident[EI_CLASS] - 64-bit
        $header .= "\x02";
        
        // e_ident[EI_DATA] - Little endian
        $header .= "\x01";
        
        // e_ident[EI_VERSION] - Current version
        $header .= "\x01";
        
        // e_ident[EI_OSABI] - System V
        $header .= "\x00";
        
        // e_ident padding (8 bytes total, 4 used so far + 8 more = 12)
        $header .= str_repeat("\x00", 8);
        
        // e_type - ET_EXEC (2)
        $header .= pack('v', 2);
        
        // e_machine - EM_X86_64 (0x3E)
        $header .= pack('v', 0x3E);
        
        // e_version - EV_CURRENT (1)
        $header .= pack('V', 1);
        
        // e_entry - Entry point virtual address (after headers)
        $entryPoint = $this->baseAddress + 64 + (2 * 56); // After ELF header and program headers
        $header .= pack('P', $entryPoint);
        
        // e_phoff - Program header offset (immediately after ELF header)
        $header .= pack('P', 64);
        
        // e_shoff - Section header offset (0 = no sections)
        $header .= pack('P', 0);
        
        // e_flags - Processor-specific flags (0 for x86_64)
        $header .= pack('V', 0);
        
        // e_ehsize - ELF header size (64)
        $header .= pack('v', 64);
        
        // e_phentsize - Program header entry size (56)
        $header .= pack('v', 56);
        
        // e_phnum - Number of program headers (1 for code)
        $header .= pack('v', 1);
        
        // e_shentsize - Section header entry size (64)
        $header .= pack('v', 64);
        
        // e_shnum - Number of section headers (0)
        $header .= pack('v', 0);
        
        // e_shstrndx - Section name string table index (0)
        $header .= pack('v', 0);
        
        return $header;
    }

    /**
     * Generate program headers
     */
    private function generateProgramHeaders(int $codeSize): string
    {
        $headers = '';
        
        // PT_LOAD segment for code (executable, readable)
        // p_type - PT_LOAD (1)
        $headers .= pack('V', 1);
        
        // p_flags - PF_X | PF_R (1 | 4 = 5)
        $headers .= pack('V', 5);
        
        // p_offset - Offset in file (after headers)
        $offset = 64 + 56; // After ELF header and 1 program header
        $headers .= pack('P', $offset);
        
        // p_vaddr - Virtual address
        $vaddr = $this->baseAddress + $offset;
        $headers .= pack('P', $vaddr);
        
        // p_paddr - Physical address (same as virtual)
        $headers .= pack('P', $vaddr);
        
        // p_filesz - Size in file
        $headers .= pack('P', $codeSize);
        
        // p_memsz - Size in memory
        $headers .= pack('P', $codeSize);
        
        // p_align - Alignment (page size)
        $headers .= pack('P', $this->pageSize);
        
        return $headers;
    }

    /**
     * Align value up to alignment boundary
     */
    private function alignUp(int $value, int $alignment): int
    {
        return (($value + $alignment - 1) / $alignment) * $alignment;
    }

    /**
     * Set base virtual address
     */
    public function setBaseAddress(int $address): self
    {
        $this->baseAddress = $address;
        return $this;
    }

    /**
     * Save ELF to file
     */
    public function saveToFile(string $filepath): void
    {
        file_put_contents($filepath, $this->generate());
    }
}
