<?php

declare(strict_types=1);

namespace David\Binaryrouter\Generator;

/**
 * PE (Portable Executable) Generator
 * 
 * Wraps raw machine code in a proper PE format for Windows systems.
 * Enables execution of generated router binaries on Windows.
 */
class PeGenerator
{
    /** @var string Raw machine code */
    private string $machineCode;
    
    /** @var int Image base address */
    private int $imageBase = 0x400000;
    
    /** @var int Section alignment */
    private int $sectionAlignment = 0x1000;
    
    /** @var int File alignment */
    private int $fileAlignment = 0x200;

    public function __construct(string $machineCode)
    {
        $this->machineCode = $machineCode;
    }

    /**
     * Generate a complete PE executable
     */
    public function generate(): string
    {
        $codeSize = strlen($this->machineCode);
        $codeAligned = $this->alignUp($codeSize, $this->fileAlignment);
        
        $pe = '';
        
        // DOS Header (64 bytes minimum)
        $pe .= $this->generateDosHeader();
        
        // PE Signature
        $pe .= "PE\x00\x00";
        
        // COFF Header (20 bytes)
        $pe .= $this->generateCoffHeader();
        
        // Optional Header (PE32+ format for x64)
        $optionalHeader = $this->generateOptionalHeader($codeSize);
        $pe .= $optionalHeader;
        
        // Data directories (16 entries, 8 bytes each = 128 bytes)
        // We don't need any for a simple executable
        $pe .= str_repeat("\x00", 128);
        
        // Section Table (40 bytes per section)
        $pe .= $this->generateSectionTable($codeAligned, strlen($pe));
        
        // Pad to file alignment
        $currentSize = strlen($pe);
        $pe = str_pad($pe, $this->alignUp($currentSize, $this->fileAlignment), "\x00");
        
        // Code section
        $pe .= $this->machineCode;
        
        // Pad code section to alignment
        $pe = str_pad($pe, strlen($pe) + ($codeAligned - $codeSize), "\x00");
        
        return $pe;
    }

    /**
     * Generate DOS header
     */
    private function generateDosHeader(): string
    {
        $dos = '';
        
        // e_magic - "MZ"
        $dos .= 'MZ';
        
        // e_cblp - Bytes on last page of file (0)
        $dos .= pack('v', 0);
        
        // e_cp - Pages in file (1)
        $dos .= pack('v', 1);
        
        // e_crlc - Relocations (0)
        $dos .= pack('v', 0);
        
        // e_cparhdr - Size of header in paragraphs (4)
        $dos .= pack('v', 4);
        
        // e_minalloc - Minimum extra paragraphs needed (0)
        $dos .= pack('v', 0);
        
        // e_maxalloc - Maximum extra paragraphs needed (0xFFFF)
        $dos .= pack('v', 0xFFFF);
        
        // e_ss - Initial SS value (0)
        $dos .= pack('v', 0);
        
        // e_sp - Initial SP value (0xB8)
        $dos .= pack('v', 0xB8);
        
        // e_csum - Checksum (0)
        $dos .= pack('v', 0);
        
        // e_ip - Initial IP value (0)
        $dos .= pack('v', 0);
        
        // e_cs - Initial CS value (0)
        $dos .= pack('v', 0);
        
        // e_lfarlc - File address of relocation table (0x40)
        $dos .= pack('v', 0x40);
        
        // e_ovno - Overlay number (0)
        $dos .= pack('v', 0);
        
        // e_res - Reserved words (4 x 2 bytes = 8 bytes)
        $dos .= str_repeat("\x00", 8);
        
        // e_oemid - OEM identifier (0)
        $dos .= pack('v', 0);
        
        // e_oeminfo - OEM information (0)
        $dos .= pack('v', 0);
        
        // e_res2 - Reserved words (10 x 2 bytes = 20 bytes)
        $dos .= str_repeat("\x00", 20);
        
        // e_lfanew - File address of new exe header (PE header offset)
        // We put it at offset 64 (after DOS header)
        $dos .= pack('V', 64);
        
        return $dos;
    }

    /**
     * Generate COFF header
     */
    private function generateCoffHeader(): string
    {
        $coff = '';
        
        // Machine - IMAGE_FILE_MACHINE_AMD64 (0x8664)
        $coff .= pack('v', 0x8664);
        
        // NumberOfSections (1 - just .text)
        $coff .= pack('v', 1);
        
        // TimeDateStamp (current timestamp)
        $coff .= pack('V', time());
        
        // PointerToSymbolTable (0 - no symbols)
        $coff .= pack('V', 0);
        
        // NumberOfSymbols (0)
        $coff .= pack('V', 0);
        
        // SizeOfOptionalHeader (240 for PE32+)
        $coff .= pack('v', 240);
        
        // Characteristics - IMAGE_FILE_EXECUTABLE_IMAGE | IMAGE_FILE_LARGE_ADDRESS_AWARE (0x22)
        $coff .= pack('v', 0x22);
        
        return $coff;
    }

    /**
     * Generate Optional Header (PE32+ format)
     */
    private function generateOptionalHeader(int $codeSize): string
    {
        $opt = '';
        
        // Magic - PE32+ (0x20B)
        $opt .= pack('v', 0x20B);
        
        // MajorLinkerVersion (1)
        $opt .= chr(1);
        
        // MinorLinkerVersion (0)
        $opt .= chr(0);
        
        // SizeOfCode (aligned code size)
        $codeAligned = $this->alignUp($codeSize, $this->sectionAlignment);
        $opt .= pack('V', $codeAligned);
        
        // SizeOfInitializedData (0)
        $opt .= pack('V', 0);
        
        // SizeOfUninitializedData (0)
        $opt .= pack('V', 0);
        
        // AddressOfEntryPoint (RVA of entry point)
        $entryPointRva = $this->sectionAlignment; // Start of .text section
        $opt .= pack('V', $entryPointRva);
        
        // BaseOfCode (RVA of code section)
        $opt .= pack('V', $entryPointRva);
        
        // ImageBase (preferred load address)
        $opt .= pack('P', $this->imageBase);
        
        // SectionAlignment
        $opt .= pack('V', $this->sectionAlignment);
        
        // FileAlignment
        $opt .= pack('V', $this->fileAlignment);
        
        // MajorOperatingSystemVersion (6)
        $opt .= pack('v', 6);
        
        // MinorOperatingSystemVersion (0)
        $opt .= pack('v', 0);
        
        // MajorImageVersion (0)
        $opt .= pack('v', 0);
        
        // MinorImageVersion (0)
        $opt .= pack('v', 0);
        
        // MajorSubsystemVersion (6)
        $opt .= pack('v', 6);
        
        // MinorSubsystemVersion (0)
        $opt .= pack('v', 0);
        
        // Win32VersionValue (0)
        $opt .= pack('V', 0);
        
        // SizeOfImage (aligned image size)
        $imageSize = $this->alignUp($this->sectionAlignment + $codeSize, $this->sectionAlignment);
        $opt .= pack('V', $imageSize);
        
        // SizeOfHeaders (aligned headers size)
        $headersSize = 64 + 4 + 20 + 240 + 128 + 40; // DOS + sig + COFF + opt + dirs + section
        $headersSize = $this->alignUp($headersSize, $this->fileAlignment);
        $opt .= pack('V', $headersSize);
        
        // CheckSum (0 - Windows doesn't require it for most executables)
        $opt .= pack('V', 0);
        
        // Subsystem - IMAGE_SUBSYSTEM_WINDOWS_CUI (3) or WINDOWS_GUI (2)
        $opt .= pack('v', 3); // Console application
        
        // DllCharacteristics (0)
        $opt .= pack('v', 0);
        
        // SizeOfStackReserve
        $opt .= pack('P', 0x100000);
        
        // SizeOfStackCommit
        $opt .= pack('P', 0x1000);
        
        // SizeOfHeapReserve
        $opt .= pack('P', 0x100000);
        
        // SizeOfHeapCommit
        $opt .= pack('P', 0x1000);
        
        // LoaderFlags (0)
        $opt .= pack('V', 0);
        
        // NumberOfRvaAndSizes (16 - standard number of data directories)
        $opt .= pack('V', 16);
        
        return $opt;
    }

    /**
     * Generate section table
     */
    private function generateSectionTable(int $codeSize, int $headerSize): string
    {
        $section = '';
        
        // Name - ".text" (8 bytes, null-padded)
        $section .= ".text\x00\x00\x00";
        
        // VirtualSize (actual code size)
        $section .= pack('V', strlen($this->machineCode));
        
        // VirtualAddress (RVA)
        $section .= pack('V', $this->sectionAlignment);
        
        // SizeOfRawData (aligned size in file)
        $section .= pack('V', $codeSize);
        
        // PointerToRawData (file offset)
        $rawOffset = $this->alignUp($headerSize, $this->fileAlignment);
        $section .= pack('V', $rawOffset);
        
        // PointerToRelocations (0)
        $section .= pack('V', 0);
        
        // PointerToLinenumbers (0)
        $section .= pack('V', 0);
        
        // NumberOfRelocations (0)
        $section .= pack('v', 0);
        
        // NumberOfLinenumbers (0)
        $section .= pack('v', 0);
        
        // Characteristics - IMAGE_SCN_CNT_CODE | IMAGE_SCN_MEM_EXECUTE | IMAGE_SCN_MEM_READ (0x60000020)
        $section .= pack('V', 0x60000020);
        
        return $section;
    }

    /**
     * Align value up to alignment boundary
     */
    private function alignUp(int $value, int $alignment): int
    {
        return (int)((($value + $alignment - 1) / $alignment) * $alignment);
    }

    /**
     * Set image base address
     */
    public function setImageBase(int $base): self
    {
        $this->imageBase = $base;
        return $this;
    }

    /**
     * Save PE to file
     */
    public function saveToFile(string $filepath): void
    {
        file_put_contents($filepath, $this->generate());
    }
}
