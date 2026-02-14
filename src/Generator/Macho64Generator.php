<?php

declare(strict_types=1);

namespace David\Binaryrouter\Generator;

/**
 * Mach-O 64-bit Executable Generator
 * 
 * Wraps raw machine code in a proper Mach-O format for macOS systems.
 * Enables execution of generated router binaries on macOS.
 */
class Macho64Generator
{
    /** @var string Raw machine code */
    private string $machineCode;
    
    /** @var int Preferred load address */
    private int $vmAddress = 0x100000000;

    public function __construct(string $machineCode)
    {
        $this->machineCode = $machineCode;
    }

    /**
     * Generate a complete Mach-O 64-bit executable
     */
    public function generate(): string
    {
        $codeSize = strlen($this->machineCode);
        $pageSize = 0x1000;
        
        // Align code to page size
        $codeAligned = $this->alignUp($codeSize, $pageSize);
        
        $macho = '';
        
        // Mach-O Header (32 bytes for 64-bit)
        $macho .= $this->generateMachoHeader();
        
        // Load commands
        $loadCommands = '';
        
        // LC_SEGMENT_64 for __TEXT segment
        $loadCommands .= $this->generateSegmentCommand($codeAligned);
        
        // LC_SEGMENT_64 for __DATA segment (minimal)
        $loadCommands .= $this->generateDataSegmentCommand();
        
        // LC_UNIXTHREAD (entry point for static binaries)
        $loadCommands .= $this->generateUnixThreadCommand();
        
        // Update header with load command count and size
        $macho = '';
        $macho .= $this->generateMachoHeaderWithLoadCommands(strlen($loadCommands), 3);
        $macho .= $loadCommands;
        
        // Pad to code offset
        $headerSize = strlen($macho);
        $macho = str_pad($macho, $pageSize, "\x00");
        
        // Code
        $macho .= $this->machineCode;
        
        // Pad to page alignment
        $macho = str_pad($macho, $pageSize + $codeAligned, "\x00");
        
        return $macho;
    }

    /**
     * Generate Mach-O 64-bit header
     */
    private function generateMachoHeader(): string
    {
        return $this->generateMachoHeaderWithLoadCommands(0, 0);
    }

    /**
     * Generate Mach-O header with load command info
     */
    private function generateMachoHeaderWithLoadCommands(int $loadCommandsSize, int $numCommands): string
    {
        $header = '';
        
        // Magic - MH_MAGIC_64 (0xFEEDFACF)
        $header .= pack('N', 0xFEEDFACF);
        
        // CPU Type - CPU_TYPE_X86_64 (0x01000007)
        $header .= pack('I', 0x01000007);
        
        // CPU SubType - CPU_SUBTYPE_X86_64_ALL (0x80000003)
        $header .= pack('I', 0x80000003);
        
        // File Type - MH_EXECUTE (2)
        $header .= pack('I', 2);
        
        // Number of Load Commands
        $header .= pack('I', $numCommands);
        
        // Size of Load Commands
        $header .= pack('I', $loadCommandsSize);
        
        // Flags - no flags needed for basic executable
        $header .= pack('I', 0);
        
        // Reserved (64-bit only)
        $header .= pack('I', 0);
        
        return $header;
    }

    /**
     * Generate LC_SEGMENT_64 command for __TEXT
     */
    private function generateSegmentCommand(int $codeSize): string
    {
        $cmd = '';
        $pageSize = 0x1000;
        
        // cmd - LC_SEGMENT_64 (0x19)
        $cmd .= pack('I', 0x19);
        
        // cmdsize - will be calculated (segment_command_64 is 72 bytes + sections)
        $sectionSize = 80; // Each section_64 is 80 bytes
        $cmdSize = 72 + $sectionSize; // One section
        
        // segname - "__TEXT\0\0\0\0\0\0\0\0" (16 bytes)
        $cmd .= str_pad('__TEXT', 16, "\x00");
        
        // vmaddr - Virtual memory address
        $cmd .= pack('Q', $this->vmAddress);
        
        // vmsize - Virtual memory size (aligned)
        $cmd .= pack('Q', $pageSize);
        
        // fileoff - File offset
        $cmd .= pack('Q', 0);
        
        // filesize - File size
        $cmd .= pack('Q', $pageSize);
        
        // maxprot - Maximum VM protection (VM_PROT_READ | VM_PROT_WRITE | VM_PROT_EXECUTE = 7)
        $cmd .= pack('I', 7);
        
        // initprot - Initial VM protection (VM_PROT_READ | VM_PROT_EXECUTE = 5)
        $cmd .= pack('I', 5);
        
        // nsects - Number of sections (1)
        $cmd .= pack('I', 1);
        
        // flags - No flags
        $cmd .= pack('I', 0);
        
        // __text section (section_64 structure, 80 bytes)
        // sectname - "__text\0\0\0\0\0\0\0\0\0\0" (16 bytes)
        $cmd .= str_pad('__text', 16, "\x00");
        
        // segname - "__TEXT\0\0\0\0\0\0\0\0" (16 bytes)
        $cmd .= str_pad('__TEXT', 16, "\x00");
        
        // addr - Section address
        $cmd .= pack('Q', $this->vmAddress);
        
        // size - Section size
        $cmd .= pack('Q', strlen($this->machineCode));
        
        // offset - File offset
        $cmd .= pack('I', $pageSize);
        
        // align - Section alignment (log2 of page size, 12 = 4096)
        $cmd .= pack('I', 12);
        
        // reloff - Relocation file offset (0)
        $cmd .= pack('I', 0);
        
        // nreloc - Number of relocations (0)
        $cmd .= pack('I', 0);
        
        // flags - S_REGULAR | S_ATTR_PURE_INSTRUCTIONS | S_ATTR_SOME_INSTRUCTIONS (0x80000400)
        $cmd .= pack('I', 0x80000400);
        
        // reserved1 (0)
        $cmd .= pack('I', 0);
        
        // reserved2 (0)
        $cmd .= pack('I', 0);
        
        // reserved3 (0) - 64-bit only
        $cmd .= pack('I', 0);
        
        // Go back and update cmdsize
        $cmdSize = strlen($cmd);
        $cmd = substr_replace($cmd, pack('I', $cmdSize), 4, 4);
        
        return $cmd;
    }

    /**
     * Generate LC_SEGMENT_64 command for __DATA (minimal stub)
     */
    private function generateDataSegmentCommand(): string
    {
        $cmd = '';
        
        // cmd - LC_SEGMENT_64 (0x19)
        $cmd .= pack('I', 0x19);
        
        // cmdsize - 72 bytes (no sections)
        $cmdSize = 72;
        $cmd .= pack('I', $cmdSize);
        
        // segname - "__DATA\0\0\0\0\0\0\0\0" (16 bytes)
        $cmd .= str_pad('__DATA', 16, "\x00");
        
        // vmaddr - After __TEXT segment
        $cmd .= pack('Q', $this->vmAddress + 0x1000);
        
        // vmsize - One page
        $cmd .= pack('Q', 0x1000);
        
        // fileoff - No file content
        $cmd .= pack('Q', 0);
        
        // filesize - No file content
        $cmd .= pack('Q', 0);
        
        // maxprot - VM_PROT_READ | VM_PROT_WRITE (3)
        $cmd .= pack('I', 3);
        
        // initprot - VM_PROT_READ | VM_PROT_WRITE (3)
        $cmd .= pack('I', 3);
        
        // nsects - No sections
        $cmd .= pack('I', 0);
        
        // flags
        $cmd .= pack('I', 0);
        
        return $cmd;
    }

    /**
     * Generate LC_UNIXTHREAD command (entry point)
     */
    private function generateUnixThreadCommand(): string
    {
        $cmd = '';
        
        // cmd - LC_UNIXTHREAD (0x5)
        $cmd .= pack('I', 0x05);
        
        // cmdsize - 184 bytes (for x86_64)
        // 8 bytes header + x86_thread_state64_t (168 bytes) + flavor + count
        $cmdSize = 8 + 4 + 4 + 168; // cmd + cmdsize + flavor + count + state
        $cmd .= pack('I', $cmdSize);
        
        // flavor - x86_THREAD_STATE64 (4)
        $cmd .= pack('I', 4);
        
        // count - Number of uint32_t in state (42 for x86_thread_state64_t)
        $cmd .= pack('I', 42);
        
        // x86_thread_state64_t structure (168 bytes)
        // All registers initialized to 0 except rip (entry point)
        
        // rax (0)
        $cmd .= pack('Q', 0);
        // rbx (0)
        $cmd .= pack('Q', 0);
        // rcx (0)
        $cmd .= pack('Q', 0);
        // rdx (0)
        $cmd .= pack('Q', 0);
        // rdi (0)
        $cmd .= pack('Q', 0);
        // rsi (0)
        $cmd .= pack('Q', 0);
        // rbp (0)
        $cmd .= pack('Q', 0);
        // rsp (stack pointer - use vm_address)
        $cmd .= pack('Q', $this->vmAddress + 0x2000);
        // r8 (0)
        $cmd .= pack('Q', 0);
        // r9 (0)
        $cmd .= pack('Q', 0);
        // r10 (0)
        $cmd .= pack('Q', 0);
        // r11 (0)
        $cmd .= pack('Q', 0);
        // r12 (0)
        $cmd .= pack('Q', 0);
        // r13 (0)
        $cmd .= pack('Q', 0);
        // r14 (0)
        $cmd .= pack('Q', 0);
        // r15 (0)
        $cmd .= pack('Q', 0);
        // rip (instruction pointer - entry point)
        $cmd .= pack('Q', $this->vmAddress);
        // rflags (0)
        $cmd .= pack('Q', 0);
        // cs (code segment)
        $cmd .= pack('Q', 0);
        // fs (0)
        $cmd .= pack('Q', 0);
        // gs (0)
        $cmd .= pack('Q', 0);
        
        return $cmd;
    }

    /**
     * Align value up to alignment boundary
     */
    private function alignUp(int $value, int $alignment): int
    {
        return (int)((($value + $alignment - 1) / $alignment) * $alignment);
    }

    /**
     * Set VM address
     */
    public function setVmAddress(int $address): self
    {
        $this->vmAddress = $address;
        return $this;
    }

    /**
     * Save Mach-O to file
     */
    public function saveToFile(string $filepath): void
    {
        file_put_contents($filepath, $this->generate());
    }
}
