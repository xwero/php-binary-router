---
name: binary-code-generation
description: Rules for generating OS-targetable binary code that is testable via PHPUnit
---

# Binary Code Generation

## When to use

When generating machine code, assembly, or binary output that needs to be:
- Executable by the operating system
- Tested using PHPUnit
- Cross-platform compatible

## Architecture

Use a two-layer architecture:
1. **Generator Layer** (PHP classes) - Creates binary/assembly/machine code
2. **Execution Layer** (FFI or subprocess) - Tests the generated code

## Implementation Rules

### Code Generation
- Generate binary as byte arrays or string buffers
- Support multiple architectures (x86, x86_64, ARM64)
- Use platform detection to determine target architecture
- Validate binary output with checksums before execution

### Testing with PHPUnit
- Use PHP FFI extension for in-process testing of compiled code
- Create C header files that match the generated binary interface
- Mock external dependencies in FFI declarations
- Use temporary files only when FFI unavailable
- Never execute untrusted binary code in tests

### FFI Setup
```php
// Example FFI setup for testing generated code
$ffi = FFI::cdef("header content", "path/to/library.so");
```

### Safety Requirements
- Validate all binary offsets and memory accesses
- Use memory-safe wrappers around generated code
- Implement timeout mechanisms for binary execution
- Sanitize all inputs before they reach binary generation
- Never generate executable code from user input without validation

### Platform Considerations
- Detect OS and architecture at runtime
- Handle calling convention differences (System V vs Windows x64)
- Account for endianness in binary output
- Test on all target platforms in CI

### Output Formats
- ELF for Linux
- PE/COFF for Windows
- Mach-O for macOS
- Raw binary for embedded targets

## Testing Strategy

1. **Unit tests**: Test generator logic without execution
2. **Integration tests**: Use FFI to call generated functions
3. **Validation tests**: Verify binary structure using parsers
4. **Property-based tests**: Generate random valid inputs

## Example Structure

```
src/
  Generator/          # Binary generation classes
    X86Generator.php
    Arm64Generator.php
  Runtime/            # FFI bindings and execution
    FfiRunner.php
    SubprocessRunner.php
tests/
  Unit/               # PHPUnit tests
    GeneratorTest.php
  Integration/        # FFI-based execution tests
    BinaryExecutionTest.php
```
