<?php

declare(strict_types=1);

namespace David\Binaryrouter\Tests;

use David\Binaryrouter\Runtime\BinaryValidator;
use David\Binaryrouter\SimpleBinaryRouter;
use PHPUnit\Framework\TestCase;

class BinaryValidatorTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/binary_validator_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        // Cleanup temp directory
        if (is_dir($this->tempDir)) {
            $files = glob($this->tempDir . '/*');
            foreach ($files as $file) {
                unlink($file);
            }
            rmdir($this->tempDir);
        }
    }

    public function testFromFileThrowsExceptionForMissingFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Binary file not found');
        
        BinaryValidator::fromFile('/nonexistent/path/binary.bin');
    }

    public function testFromStringCreatesValidator(): void
    {
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();
        
        $validator = BinaryValidator::fromString($binary);
        
        $this->assertInstanceOf(BinaryValidator::class, $validator);
        $this->assertEquals(BinaryValidator::FORMAT_RAW, $validator->getFormat());
        $this->assertFalse($validator->hasValidHeaders());
        $this->assertTrue($validator->isRawMachineCode());
    }

    public function testDetectsRawMachineCode(): void
    {
        $routes = json_encode(['home' => '/', 'about' => '/about']);
        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();
        
        $tempFile = $this->tempDir . '/router.bin';
        file_put_contents($tempFile, $binary);
        
        $validator = BinaryValidator::fromFile($tempFile);
        
        $this->assertEquals(BinaryValidator::FORMAT_RAW, $validator->getFormat());
        $this->assertFalse($validator->hasValidHeaders());
        $this->assertTrue($validator->isRawMachineCode());
        $this->assertEquals(BinaryValidator::ARCH_X86_64, $validator->getArchitecture());
    }

    public function testDetectsElf64Format(): void
    {
        // Create a minimal ELF64 header
        $elf = '';
        $elf .= "\x7FELF"; // Magic
        $elf .= "\x02"; // 64-bit
        $elf .= "\x01"; // Little endian
        $elf .= "\x01"; // ELF version
        $elf .= "\x00"; // OS/ABI
        $elf .= str_repeat("\x00", 8); // Padding
        $elf .= "\x02\x00"; // Type: EXEC
        $elf .= "\x3E\x00"; // Machine: x86_64
        $elf .= "\x01\x00\x00\x00"; // Version
        $elf .= pack('V', 0x400000); // Entry point
        $elf .= pack('V', 64); // Program header offset
        $elf .= pack('V', 0); // Section header offset
        $elf .= "\x00\x00\x00\x00"; // Flags
        $elf .= "\x40\x00"; // ELF header size
        $elf .= "\x38\x00"; // Program header entry size
        $elf .= "\x01\x00"; // Number of program headers
        $elf .= "\x40\x00"; // Section header entry size
        $elf .= "\x00\x00"; // Number of section headers
        $elf .= "\x00\x00"; // Section name string table index
        
        // Pad to full header size
        $elf .= str_repeat("\x00", 64 - strlen($elf));
        
        // Add some machine code
        $elf .= "\x55\x48\x89\xE5\xB8\x00\x00\x00\x00\x5D\xC3";
        
        $tempFile = $this->tempDir . '/test.elf';
        file_put_contents($tempFile, $elf);
        
        $validator = BinaryValidator::fromFile($tempFile);
        
        $this->assertEquals(BinaryValidator::FORMAT_ELF, $validator->getFormat());
        $this->assertTrue($validator->hasValidHeaders());
        $this->assertFalse($validator->isRawMachineCode());
        $this->assertEquals(BinaryValidator::ARCH_X86_64, $validator->getArchitecture());
        
        $metadata = $validator->getMetadata();
        $this->assertArrayHasKey('class', $metadata);
        $this->assertEquals('64-bit', $metadata['class']);
        $this->assertArrayHasKey('endian', $metadata);
    }

    public function testDetectsPeFormat(): void
    {
        // Create a minimal PE header
        $pe = '';
        
        // DOS Header
        $pe .= 'MZ'; // DOS signature
        $pe .= str_repeat("\x00", 58); // DOS header padding
        $pe .= pack('V', 64); // PE header offset at byte 60
        
        // PE Signature
        $pe .= "PE\x00\x00";
        
        // COFF Header
        $pe .= pack('v', 0x8664); // Machine: x86_64
        $pe .= pack('v', 1); // Number of sections
        $pe .= pack('V', 0); // Timestamp
        $pe .= pack('V', 0); // Symbol table offset
        $pe .= pack('V', 0); // Number of symbols
        $pe .= pack('v', 0); // Optional header size
        $pe .= pack('v', 0x0002); // Characteristics: executable
        
        $tempFile = $this->tempDir . '/test.exe';
        file_put_contents($tempFile, $pe);
        
        $validator = BinaryValidator::fromFile($tempFile);
        
        $this->assertEquals(BinaryValidator::FORMAT_PE, $validator->getFormat());
        $this->assertTrue($validator->hasValidHeaders());
        $this->assertEquals(BinaryValidator::ARCH_X86_64, $validator->getArchitecture());
        
        $metadata = $validator->getMetadata();
        $this->assertArrayHasKey('sections', $metadata);
        $this->assertArrayHasKey('executable', $metadata);
    }

    public function testDetectsMachOFormat(): void
    {
        // Create a minimal Mach-O 64-bit header
        $macho = '';
        $macho .= pack('N', 0xFEEDFACF); // Magic: MH_MAGIC_64
        $macho .= pack('I', 0x01000007 | 0x01000000); // CPU_TYPE_X86_64 with ABI64
        $macho .= pack('I', 0x80000003); // CPU_SUBTYPE_X86_64_ALL
        $macho .= pack('I', 2); // MH_EXECUTE
        $macho .= pack('I', 0); // Number of load commands
        $macho .= pack('I', 0); // Size of load commands
        $macho .= pack('I', 0); // Flags
        $macho .= pack('I', 0); // Reserved (64-bit only)
        
        $tempFile = $this->tempDir . '/test.macho';
        file_put_contents($tempFile, $macho);
        
        $validator = BinaryValidator::fromFile($tempFile);
        
        $this->assertEquals(BinaryValidator::FORMAT_MACHO, $validator->getFormat());
        $this->assertTrue($validator->hasValidHeaders());
        $this->assertEquals(BinaryValidator::ARCH_X86_64, $validator->getArchitecture());
        
        $metadata = $validator->getMetadata();
        $this->assertArrayHasKey('class', $metadata);
        $this->assertEquals('64-bit', $metadata['class']);
    }

    public function testDetectsUnknownFormat(): void
    {
        // Create a file with random data that doesn't match any format
        $random = random_bytes(100);
        // Make sure it doesn't start with known magic numbers
        $random[0] = '\x00';
        $random[1] = '\x00';
        
        $tempFile = $this->tempDir . '/random.bin';
        file_put_contents($tempFile, $random);
        
        $validator = BinaryValidator::fromFile($tempFile);
        
        $this->assertEquals(BinaryValidator::FORMAT_UNKNOWN, $validator->getFormat());
        $this->assertFalse($validator->hasValidHeaders());
        $this->assertFalse($validator->isRawMachineCode());
    }

    public function testIsExecutableOnCurrentPlatformWithRawBinary(): void
    {
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();
        
        $validator = BinaryValidator::fromString($binary);
        
        // Raw machine code cannot be executed via FFI
        $this->assertFalse($validator->isExecutableOnCurrentPlatform());
    }

    public function testIsExecutableOnCurrentPlatformWithElf(): void
    {
        // Create ELF binary
        $elf = '';
        $elf .= "\x7FELF";
        $elf .= "\x02\x01\x01\x00";
        $elf .= str_repeat("\x00", 8);
        $elf .= "\x02\x00\x3E\x00\x01\x00\x00\x00";
        $elf .= pack('V', 0x400000);
        $elf .= pack('V', 64);
        $elf .= pack('V', 0);
        $elf .= "\x00\x00\x00\x00";
        $elf .= "\x40\x00\x38\x00\x01\x00";
        $elf .= "\x40\x00\x00\x00\x00\x00";
        $elf = str_pad($elf, 64, "\x00");
        $elf .= "\x55\x48\x89\xE5\xB8\x00\x00\x00\x00\x5D\xC3";
        
        $validator = BinaryValidator::fromString($elf);
        
        // Should only be executable on Linux x86_64
        $currentOs = PHP_OS_FAMILY;
        $currentArch = php_uname('m');
        
        if ($currentOs === 'Linux' && in_array($currentArch, ['x86_64', 'amd64'], true)) {
            $this->assertTrue($validator->isExecutableOnCurrentPlatform());
        } else {
            $this->assertFalse($validator->isExecutableOnCurrentPlatform());
        }
    }

    public function testGetDescription(): void
    {
        $routes = json_encode(['home' => '/', 'about' => '/about']);
        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();
        
        $tempFile = $this->tempDir . '/router.bin';
        file_put_contents($tempFile, $binary);
        
        $validator = BinaryValidator::fromFile($tempFile);
        $description = $validator->getDescription();
        
        $this->assertStringContainsString('File:', $description);
        $this->assertStringContainsString('Size:', $description);
        $this->assertStringContainsString('Format: RAW', $description);
        $this->assertStringContainsString('Architecture:', $description);
        $this->assertStringContainsString('Valid Headers:', $description);
        $this->assertStringContainsString('FFI Compatible:', $description);
    }

    public function testGetDescriptionWithoutFile(): void
    {
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();
        
        $validator = BinaryValidator::fromString($binary);
        $description = $validator->getDescription();
        
        // Should not contain File: line when created from string
        $this->assertStringContainsString('Size:', $description);
        $this->assertStringNotContainsString('File:', $description);
    }

    public function testGetBinary(): void
    {
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);
        $binary = $router->getBinary();
        
        $validator = BinaryValidator::fromString($binary);
        
        $this->assertEquals($binary, $validator->getBinary());
    }

    public function testRouterCheckExistingBinaryMethod(): void
    {
        // Test with non-existent file
        $info = SimpleBinaryRouter::checkExistingBinary('/nonexistent/file.bin');
        $this->assertFalse($info['exists']);
        $this->assertEquals('File does not exist', $info['message']);
        
        // Test with existing raw binary
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);
        $tempFile = $this->tempDir . '/existing.bin';
        $router->saveToFile($tempFile);
        
        $info = SimpleBinaryRouter::checkExistingBinary($tempFile);
        $this->assertTrue($info['exists']);
        $this->assertEquals('raw', $info['format']);
        $this->assertFalse($info['has_valid_headers']);
        $this->assertTrue($info['is_raw_machine_code']);
        $this->assertGreaterThan(0, $info['size']);
        $this->assertIsArray($info['metadata']);
    }

    public function testRouterFromBinaryFile(): void
    {
        $routes = json_encode(['home' => '/']);
        $router = new SimpleBinaryRouter($routes);
        $originalBinary = $router->getBinary();
        
        $tempFile = $this->tempDir . '/loaded.bin';
        $router->saveToFile($tempFile);
        
        $loadedRouter = SimpleBinaryRouter::fromBinaryFile($tempFile);
        
        $this->assertEquals($originalBinary, $loadedRouter->getBinary());
    }

    public function testRouterFromBinaryFileThrowsExceptionForMissingFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Binary file not found');
        
        SimpleBinaryRouter::fromBinaryFile('/nonexistent/file.bin');
    }

    public function testSmallBinaryIsUnknown(): void
    {
        // Binary too small to be valid
        $tiny = '\x55'; // Just push rbp
        
        $validator = BinaryValidator::fromString($tiny);
        
        $this->assertEquals(BinaryValidator::FORMAT_UNKNOWN, $validator->getFormat());
    }

    public function testInvalidBinaryDataDetection(): void
    {
        // Binary that doesn't look like machine code
        $invalid = str_repeat('\x00', 100);
        
        $validator = BinaryValidator::fromString($invalid);
        
        $this->assertFalse($validator->isRawMachineCode());
    }
}
