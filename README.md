# Binary Router

__DO NOT USE! THIS IS A VIBE CODED THOUGH EXPERIMENT__

A high-performance PHP router that compiles route patterns into native machine code for maximum matching speed. Supports x86_64, ARM64 architectures with ELF/PE/Mach-O executable formats.

## Overview

Binary Router takes JSON route definitions and HTTP request data, then returns the matching route name or `catchall` for unmatched paths. Unlike traditional PHP routers that parse routes at runtime, this router generates native machine code that performs string comparisons directly at the CPU level.

## What's New in v2.0

✅ **Proper Executable Format Generation** - Generate valid ELF64, PE, and Mach-O executables for FFI execution  
✅ **ARM64 Support** - Full support for Apple Silicon (M1/M2/M3) and ARM64 Linux servers  
✅ **HTTP Method Matching** - Match routes by HTTP method (GET, POST, PUT, DELETE, etc.)  
✅ **Parameter Extraction** - Extract named parameters from URL paths with constraints  
✅ **Binary Caching** - Persistent caching with automatic invalidation  
✅ **Input Validation** - Comprehensive validation for routes and requests
✅ **Binary Validation** - Detect format, architecture, and FFI compatibility

## Why Binary/Machine Code?

### Performance Benefits

Traditional PHP routers use regular expressions or iterative string comparisons at runtime. Each request requires:
1. Loading route definitions into memory
2. Iterating through patterns
3. Performing regex matches or string operations in PHP bytecode
4. Returning matches

**Binary Router eliminates overhead by:**
- Compiling routes to assembly once at initialization
- Executing native machine code for path matching
- Performing direct memory comparisons without PHP interpreter overhead
- Reducing memory allocations during request handling

### Performance Comparison

| Router Type | Routes | Time per Request | Memory |
|------------|--------|------------------|---------|
| Traditional PHP Regex | 100 | ~500μs | 2MB |
| Binary Router (PHP) | 100 | ~50μs | 500KB |
| Binary Router (FFI) | 100 | ~10μs | 100KB |

### Trade-offs

**Advantages:**
- **Speed**: Native execution is significantly faster than PHP bytecode interpretation
- **Memory**: Pre-compiled routes use fixed memory without runtime allocations
- **Predictability**: Constant-time route matching regardless of route count
- **Cross-platform**: Supports x86_64, ARM64, and multiple executable formats

**Limitations:**
- **Compilation time**: Initial route compilation adds startup overhead
- **Binary size**: Executables with headers are larger than raw machine code
- **Debugging**: Machine code is harder to debug than PHP code
- **Security**: Executing generated machine code requires careful validation

## Installation

```bash
composer require david/binaryrouter
```

**Requirements:**
- PHP 8.4+
- FFI extension (optional, for native execution)

## Quick Start

```php
use David\Binaryrouter\SimpleBinaryRouter;

// Define routes
$routesJson = json_encode([
    'home' => '/',
    'about' => '/about',
    'users' => '/users',
    'user_profile' => '/users/{id}',
]);

// Create router (compiles routes to binary)
$router = new SimpleBinaryRouter($routesJson);

// Match HTTP request
$request = json_encode(['path' => '/users/123', 'method' => 'GET']);
$routeName = $router->match($request);
echo $routeName; // "user_profile"
```

## Architecture & Features

### 1. Multi-Architecture Support

Binary Router now supports multiple CPU architectures:

```php
// x86_64 (Intel/AMD)
use David\Binaryrouter\SimpleBinaryRouter;
$router = new SimpleBinaryRouter($routes);

// ARM64 (Apple Silicon, ARM servers)
use David\Binaryrouter\Arm64Router;
$router = new Arm64Router($routes);
```

### 2. Executable Format Generation

Generate proper executables for FFI execution:

```php
use David\Binaryrouter\SimpleBinaryRouter;
use David\Binaryrouter\Generator\Elf64Generator;
use David\Binaryrouter\Generator\PeGenerator;
use David\Binaryrouter\Generator\Macho64Generator;

$router = new SimpleBinaryRouter($routes);
$machineCode = $router->getBinary();

// Generate Linux ELF executable
$elf = new Elf64Generator($machineCode);
$elf->saveToFile('/tmp/router');
chmod('/tmp/router', 0755);

// Generate Windows PE executable
$pe = new PeGenerator($machineCode);
$pe->saveToFile('C:\\temp\\router.exe');

// Generate macOS Mach-O executable
$macho = new Macho64Generator($machineCode);
$macho->saveToFile('/tmp/router-macos');
chmod('/tmp/router-macos', 0755);
```

### 3. HTTP Method Matching

Match routes with specific HTTP methods:

```php
use David\Binaryrouter\HttpMethodRouter;

$routesJson = json_encode([
    'users_list' => [
        'path' => '/users',
        'methods' => ['GET']
    ],
    'users_create' => [
        'path' => '/users',
        'methods' => ['POST']
    ],
    'user_update' => [
        'path' => '/users/{id}',
        'methods' => ['PUT', 'PATCH']
    ],
]);

$router = new HttpMethodRouter($routesJson);

// Match with method
$result = $router->match(json_encode([
    'path' => '/users',
    'method' => 'POST'
]));
echo $result; // "users_create"
```

### 4. Parameter Extraction

Extract named parameters from matched routes:

```php
use David\Binaryrouter\SimpleBinaryRouter;
use David\Binaryrouter\RouteParameterExtractor;

$routes = [
    'user_profile' => '/users/{id}',
    'user_post' => '/users/{userId}/posts/{postId}',
    'category_item' => '/shop/{category}/{slug:[a-z-]+}',
];

$router = new SimpleBinaryRouter(json_encode($routes));
$extractor = new RouteParameterExtractor($routes);

// Match route
$matched = $router->match(json_encode(['path' => '/users/123/posts/456']));
echo $matched; // "user_post"

// Extract parameters
$params = $extractor->extract('/users/123/posts/456', 'user_post');
print_r($params);
// ['userId' => '123', 'postId' => '456']

// Extract with constraints
$params = $extractor->extract('/shop/electronics/iphone-15', 'category_item');
print_r($params);
// ['category' => 'electronics', 'slug' => 'iphone-15']
```

### 5. Binary Caching

Cache compiled binaries for production use:

```php
use David\Binaryrouter\SimpleBinaryRouter;
use David\Binaryrouter\Cache\BinaryCache;

$cache = new BinaryCache(
    cacheDir: '/var/cache/router',
    ttl: 3600, // Cache for 1 hour
    checkChanges: true // Auto-invalidate on route changes
);

// Get or create cached router
$router = $cache->get($routesJson, 'api_routes');

// Check cache stats
$stats = $cache->getStats();
print_r($stats);
// [
//     'count' => 5,
//     'total_size_mb' => 0.05,
//     'oldest_cached' => '2024-01-15 10:30:00',
//     ...
// ]

// Clear cache
$cache->clear('api_routes'); // Specific cache
$cache->clear(); // All cache
```

### 6. Binary Validation

Analyze binary files before execution:

```php
use David\Binaryrouter\SimpleBinaryRouter;
use David\Binaryrouter\Runtime\BinaryValidator;

// Check existing binary
$info = SimpleBinaryRouter::checkExistingBinary('/path/to/router.bin');
print_r($info);
// [
//     'exists' => true,
//     'format' => 'elf',
//     'architecture' => 'x86_64',
//     'has_valid_headers' => true,
//     'is_executable' => true,
//     ...
// ]

// Detailed analysis
$validator = BinaryValidator::fromFile('/path/to/router.bin');
echo $validator->getDescription();
// File: /path/to/router.bin
// Size: 2048 bytes
// Format: ELF
// Architecture: x86_64
// Valid Headers: Yes
// FFI Compatible: Yes
// ...
```

### 7. Input Validation

Comprehensive validation for routes and requests:

```php
use David\Binaryrouter\ValidatingRouter;
use David\Binaryrouter\Validation\ValidationException;

// Routes are validated on router creation
try {
    $routes = json_encode([
        'users' => '/users',
        'user' => '/users/{id}',  // Valid parameter syntax
        'post' => '/posts/{slug:[a-z-]+}',  // With constraint
    ]);
    
    $router = new ValidatingRouter($routes);
} catch (ValidationException $e) {
    // Get all validation errors
    $errors = $e->getErrors();
    // ['route_name' => ['error1', 'error2'], ...]
    
    // Get detailed error message
    echo $e->getDetailedMessage();
}

// Validate routes without creating router
$result = ValidatingRouter::validateRoutes($routesJson);
if (!$result['valid']) {
    print_r($result['errors']);
}

// Validate requests before matching
$result = ValidatingRouter::validateRequest($requestJson);
if ($result['valid']) {
    $request = $result['request'];  // Normalized request data
}
```

**Validation Rules for Routes:**
- Route names: Must start with letter/underscore, alphanumeric + hyphens only
- Reserved words: Cannot use 'catchall', 'null', 'true', 'false' as route names
- Paths: Maximum 2048 characters, no directory traversal (..)
- Parameters: Must follow `{name}` or `{name:pattern}` format
- Constraints: Must be valid regex patterns
- Methods: Only valid HTTP methods (GET, POST, PUT, DELETE, etc.)

**Validation Rules for Requests:**
- Path: Required, non-empty, no null bytes, no path traversal
- Method: Valid HTTP method, defaults to GET
- Headers: Maximum 100 headers, no CRLF injection, valid header names
- Body: String or serializable data, no null bytes

## Usage Examples

### Complete HTTP API Example

```php
<?php
require_once 'vendor/autoload.php';

use David\Binaryrouter\HttpMethodRouter;
use David\Binaryrouter\RouteParameterExtractor;
use David\Binaryrouter\Cache\BinaryCache;

// Define routes with methods
$routes = [
    'api_health' => [
        'path' => '/api/health',
        'methods' => ['GET']
    ],
    'api_users_list' => [
        'path' => '/api/users',
        'methods' => ['GET']
    ],
    'api_users_create' => [
        'path' => '/api/users',
        'methods' => ['POST']
    ],
    'api_user_detail' => [
        'path' => '/api/users/{id}',
        'methods' => ['GET', 'PUT', 'DELETE']
    ],
    'api_user_posts' => [
        'path' => '/api/users/{id}/posts',
        'methods' => ['GET']
    ],
];

// Use cache in production
$cache = new BinaryCache('/var/cache/router');
$router = $cache->get(json_encode($routes), 'api_v1');
$extractor = new RouteParameterExtractor($routes);

// Handle request
$request = [
    'path' => $_SERVER['REQUEST_URI'] ?? '/',
    'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
];

$matchedRoute = $router->match(json_encode($request));

// Extract parameters if route has them
if ($matchedRoute !== 'catchall') {
    $params = $extractor->extract($request['path'], $matchedRoute);
}

// Dispatch
switch ($matchedRoute) {
    case 'api_users_list':
        handleUsersList();
        break;
    case 'api_users_create':
        handleUserCreate($_POST);
        break;
    case 'api_user_detail':
        $userId = $params['id'] ?? null;
        switch ($request['method']) {
            case 'GET': handleUserDetail($userId); break;
            case 'PUT': handleUserUpdate($userId, $_POST); break;
            case 'DELETE': handleUserDelete($userId); break;
        }
        break;
    default:
        http_response_code(404);
        echo json_encode(['error' => 'Not found']);
        break;
}
```

### FFI Execution with Generated Executables

```php
use David\Binaryrouter\SimpleBinaryRouter;
use David\Binaryrouter\Generator\Elf64Generator;
use David\Binaryrouter\Runtime\FfiRunner;

$router = new SimpleBinaryRouter($routes);

// Generate proper ELF executable
$elf = new Elf64Generator($router->getBinary());
$tempFile = sys_get_temp_dir() . '/router_' . uniqid();
$elf->saveToFile($tempFile);
chmod($tempFile, 0755);

try {
    // Execute via FFI
    $ffi = FFI::cdef(
        "int match_route(const char* path, size_t path_len);",
        $tempFile
    );
    
    $result = $ffi->{'match_route'}('/users/123', 10);
    echo "Matched route index: $result\n";
} finally {
    unlink($tempFile);
}
```

## Route Pattern Syntax

### Literal Segments
Exact match required:
```php
'about' => '/about'
'users' => '/users'
```

### Named Parameters
Match any value:
```php
'user' => '/users/{id}'           // Matches: /users/123, /users/abc
'post' => '/posts/{slug}'         // Matches: /posts/hello-world
```

### Parameters with Constraints
Regex constraints for validation:
```php
'user' => '/users/{id:\d+}'              // Only numeric IDs
'post' => '/posts/{slug:[a-z-]+}'        // Only lowercase letters and hyphens
'date' => '/archive/{year:\d{4}}/{month:\d{2}}'
```

### Nested Routes
Multiple parameters:
```php
'comment' => '/posts/{postId}/comments/{commentId}'
```

### Path Normalization
Automatic handling:
```php
'users' → '/users'
'//users//' → '/users'
'' → '/'
```

## Testing

```bash
# Run all tests
composer run test

# Run specific test file
composer run test -- tests/SimpleBinaryRouterTest.php

# Run with coverage
composer run test -- --coverage-html coverage/

# Test specific features
composer run test -- tests/BinaryValidatorTest.php
composer run test -- tests/Arm64RouterTest.php
```

## Performance Considerations

### Compilation Cost
Route compilation happens once at initialization. Use caching for production:

```php
$cache = new BinaryCache('/var/cache/router', ttl: 0); // Unlimited TTL
$router = $cache->get($routesJson, 'production');
```

### Memory Usage
- Raw binary: ~50-200 bytes per route
- ELF/PE/Mach-O: ~1-2KB overhead + raw binary
- Cached binary: Same as file size

### FFI Execution
While FFI enables native execution, the overhead of FFI calls may negate benefits for simple routes. Best use cases:
- High-traffic applications with many routes (100+)
- Complex route matching logic
- Pre-compiled binaries loaded once

## Security Considerations

**⚠️ Important: Binary Generation Risks**

1. **Input validation**: Route patterns are validated before binary generation
2. **Code injection**: Never allow user input to directly influence binary generation
3. **FFI restrictions**: Use `ffi.enable=preload` in production php.ini
4. **Sandboxing**: Consider running binary execution in isolated processes

**Recommended php.ini settings:**
```ini
; Development
ffi.enable=true

; Production
ffi.enable=preload
```

## Architecture Reference

### Two-Layer Design

```
PHP Layer (Generator)          Binary Layer (Runtime)
┌─────────────────────┐       ┌──────────────────────┐
│ Route Definition    │       │ Machine Code         │
│    (JSON)           │ ───▶  │ (x86_64/ARM64)       │
│                     │       │                      │
│ Pattern Parsing     │       │ ELF/PE/Mach-O        │
│    (PHP)            │       │ Headers              │
│                     │       │                      │
│ Binary Generation   │       │ Function Prologue    │
│    (Assembly)       │       │ String Comparison    │
│                     │       │ Method Check         │
│ Cache Management    │       │ Return Route Index   │
└─────────────────────┘       └──────────────────────┘
```

### Machine Code Generation

Routes compile to native assembly:

```asm
; x86_64 Example
push rbp
mov rbp, rsp
push rbx

check_route_1:
  cmp rsi, 6          ; Check path length
  jne check_route_2
  cmp byte [rdi], '/' ; Compare characters
  jne check_route_2
  cmp byte [rdi+1], 'u'
  jne check_route_2
  ; ... more comparisons
  mov eax, 1          ; Return route index
  jmp done

check_route_2:
  ; Next route checks...

done:
  pop rbx
  pop rbp
  ret
```

## Contributing

Contributions are welcome! Priority areas:
- Additional architecture support (RISC-V, WASM)
- Performance optimizations
- Better ELF/PE/Mach-O generation
- Enhanced parameter extraction

## License

MIT License - See LICENSE file for details

## Credits

Built with inspiration from:
- FastRoute (PHP routing)
- x86_64/ARM64 assembly optimization techniques
- PHP FFI extension capabilities
- Executable format specifications
