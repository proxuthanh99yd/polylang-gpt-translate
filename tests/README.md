# Tests for Polylang GPT Translate Plugin

This directory contains test suites for the Polylang GPT Translate plugin.

## Structure

```
tests/
├── Unit/              # Unit tests for individual classes
├── Integration/       # Integration tests for features
├── bootstrap/         # Bootstrap files for test environment
└── README.md          # This file
```

## Setup

1. Install PHPUnit and dependencies:
```bash
composer install --dev
```

2. Run all tests:
```bash
vendor/bin/phpunit
```

3. Run specific test suite:
```bash
vendor/bin/phpunit --testsuite Unit
vendor/bin/phpunit --testsuite Integration
```

4. Run specific test file:
```bash
vendor/bin/phpunit tests/Unit/LoggerTest.php
```

5. Run with coverage:
```bash
vendor/bin/phpunit --coverage-html coverage/
```

## Test Categories

### Unit Tests (`tests/Unit/`)
- **LoggerTest.php**: Tests for PLGT_Logger class
- **CollectionHelperTest.php**: Tests for PLGT_Collection_Helper class
- More unit tests to be added...

### Integration Tests (`tests/Integration/`)
- Integration tests for ACF handlers (Post, Term, Option Page)
- Integration tests for translation workflows
- More integration tests to be added...

## Writing Tests

### Unit Test Example

```php
<?php
use PHPUnit\Framework\TestCase;

class MyClassTest extends TestCase
{
    public function testMyMethod()
    {
        // Arrange
        $input = 'test';
        
        // Act
        $result = MyClass::myMethod($input);
        
        // Assert
        $this->assertEquals('expected', $result);
    }
}
```

### Integration Test Example

```php
<?php
use PHPUnit\Framework\TestCase;

class MyIntegrationTest extends TestCase
{
    public function testFeature()
    {
        // Test integration between components
        // May require WordPress environment
    }
}
```

## Notes

- Unit tests should not require WordPress environment
- Integration tests may require WordPress and ACF to be available
- Mock WordPress functions when possible for unit tests
- Use dependency injection to make classes testable

## Continuous Integration

Tests should pass before merging PRs. All tests must pass for deployment.