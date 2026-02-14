<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use David\Binaryrouter\SimpleBinaryRouter;
use David\Binaryrouter\Runtime\BinaryValidator;

// Define routes: route_name => path_pattern
$routesJson = json_encode([
    'home' => '/',
    'about' => '/about',
    'users' => '/users',
    'user_profile' => '/users/{id}',
    'user_posts' => '/users/{id}/posts',
    'user_post_detail' => '/users/{id}/posts/{postId}',
]);

echo "=== Binary Router with Header Detection ===\n\n";

// Create router
$router = new SimpleBinaryRouter($routesJson);

// Save binary to file
$binaryFile = __DIR__ . '/router.bin';
$router->saveToFile($binaryFile);
echo "✓ Binary saved to: $binaryFile\n\n";

// Check the binary that was just created
echo "--- Checking Generated Binary ---\n";
$info = SimpleBinaryRouter::checkExistingBinary($binaryFile);

echo "Exists: " . ($info['exists'] ? 'Yes' : 'No') . "\n";
echo "Format: " . strtoupper($info['format']) . "\n";
echo "Architecture: " . $info['architecture'] . "\n";
echo "Has Valid Headers: " . ($info['has_valid_headers'] ? 'Yes' : 'No') . "\n";
echo "Is Raw Machine Code: " . ($info['is_raw_machine_code'] ? 'Yes' : 'No') . "\n";
echo "Size: " . $info['size'] . " bytes\n";
echo "FFI Compatible: " . ($info['is_executable'] ? 'Yes' : 'No') . "\n";

if (!empty($info['metadata'])) {
    echo "Metadata:\n";
    foreach ($info['metadata'] as $key => $value) {
        echo "  - $key: $value\n";
    }
}

echo "\n--- Detailed Description ---\n";
echo $info['message'] . "\n\n";

// Test matching
$tests = [
    ['path' => '/', 'method' => 'GET'],
    ['path' => '/about', 'method' => 'GET'],
    ['path' => '/users', 'method' => 'GET'],
    ['path' => '/users/123', 'method' => 'GET'],
    ['path' => '/users/abc/posts', 'method' => 'GET'],
    ['path' => '/users/123/posts/456', 'method' => 'GET'],
    ['path' => '/nonexistent', 'method' => 'GET'],
];

echo "--- Route Matching Tests ---\n";
foreach ($tests as $request) {
    $requestJson = json_encode($request);
    $matchedRoute = $router->match($requestJson);
    printf("%-30s => %s\n", $request['path'], $matchedRoute);
}

echo "\n";

// Demonstrate loading from file
echo "--- Loading Binary from File ---\n";
try {
    $loadedRouter = SimpleBinaryRouter::fromBinaryFile($binaryFile);
    echo "✓ Successfully loaded router from binary file\n";
    echo "  Binary size: " . strlen($loadedRouter->getBinary()) . " bytes\n";
    echo "  Note: Routes cannot be reconstructed from binary alone\n";
    echo "  The binary contains only the compiled machine code\n";
    
    // Note: Without the original routes, match() will return catchall
    // because routes array is empty. The binary can be inspected but
    // not used for matching without the route definitions.
    $testResult = $loadedRouter->match(json_encode(['path' => '/users/123']));
    echo "  Test match (routes not loaded): /users/123 => $testResult\n";
} catch (\Exception $e) {
    echo "✗ Error loading binary: " . $e->getMessage() . "\n";
}

echo "\n";

// Check for non-existent file
echo "--- Checking Non-Existent File ---\n";
$nonExistent = SimpleBinaryRouter::checkExistingBinary('/nonexistent/router.bin');
echo "Exists: " . ($nonExistent['exists'] ? 'Yes' : 'No') . "\n";
echo "Message: " . $nonExistent['message'] . "\n\n";

// Demonstrate BinaryValidator directly
echo "--- Using BinaryValidator Directly ---\n";
$validator = BinaryValidator::fromFile($binaryFile);

echo "Using fromFile():\n";
echo "  Format: " . $validator->getFormat() . "\n";
echo "  Architecture: " . $validator->getArchitecture() . "\n";
echo "  Raw Machine Code: " . ($validator->isRawMachineCode() ? 'Yes' : 'No') . "\n";

// Create ELF binary and validate it
echo "\n--- Creating and Validating ELF Binary ---\n";
$elfFile = __DIR__ . '/test.elf';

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
$elf = str_pad($elf, 64, "\x00");
$elf .= "\x55\x48\x89\xE5\xB8\x00\x00\x00\x00\x5D\xC3"; // Machine code

file_put_contents($elfFile, $elf);

$elfValidator = BinaryValidator::fromFile($elfFile);
echo "ELF Binary:\n";
echo "  Format: " . $elfValidator->getFormat() . "\n";
echo "  Architecture: " . $elfValidator->getArchitecture() . "\n";
echo "  Valid Headers: " . ($elfValidator->hasValidHeaders() ? 'Yes' : 'No') . "\n";
echo "  FFI Compatible: " . ($elfValidator->isExecutableOnCurrentPlatform() ? 'Yes' : 'No') . "\n";
echo "  Metadata:\n";
foreach ($elfValidator->getMetadata() as $key => $value) {
    echo "    - $key: $value\n";
}

// Cleanup
unlink($elfFile);

echo "\n--- Summary ---\n";
echo "The binary validator helps you:\n";
echo "  1. Check if a binary file exists\n";
echo "  2. Detect the format (ELF, PE, Mach-O, or raw)\n";
echo "  3. Determine if headers are valid for FFI execution\n";
echo "  4. Check platform compatibility\n";
echo "\n";
echo "Raw machine code (as generated by SimpleBinaryRouter) cannot be\n";
echo "executed via FFI directly. It needs proper ELF/PE/Mach-O headers.\n";
echo "Use this information to decide whether to execute via FFI or fall\n";
echo "back to PHP-based matching.\n";
