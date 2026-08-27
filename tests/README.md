# Tests for Polylang GPT Translate Plugin

This directory contains test suites for the Polylang GPT Translate plugin.

## Structure

```
tests/
├── Unit/              # Unit tests for individual classes
├── Integration/       # Lightweight integration tests using bootstrap mocks
├── WPIntegration/     # WordPress runtime integration tests
├── bootstrap/         # Bootstrap files for test environments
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

4. Run WordPress runtime integration tests:
```bash
bash bin/install-wp-tests.sh <db-name> <db-user> <db-auth> <db-host> latest
WP_TESTS_DIR=/tmp/wordpress-tests-lib vendor/bin/phpunit -c phpunit-wp.xml.dist
```

These tests use real WordPress test bootstrap and are intentionally separate from default `composer test`.

5. Run specific test file:
```bash
vendor/bin/phpunit tests/Unit/LoggerTest.php
```

6. Run with coverage:
```bash
vendor/bin/phpunit --coverage-html coverage/
```

## Test Categories

### Unit Tests (`tests/Unit/`)
- **LoggerTest.php**: Tests for PLGT_Logger class
- **CollectionHelperTest.php**: Tests for PLGT_Collection_Helper class
- More unit tests to be added...

### Integration Tests (`tests/Integration/`)
- Lightweight integration tests for ACF handlers (Post, Term, Option Page)
- Lightweight tests for translation workflows with local mocks/skips where WordPress runtime is unavailable

### WordPress Integration Tests (`tests/WPIntegration/`)
- Runtime tests using WordPress PHPUnit bootstrap and real WP options/posts/REST APIs
- Covers REST route/auth behavior, Yoast term option merge, GPT HTTP API seams, and Polylang relationship linking when Polylang is active
- Requires `WP_TESTS_DIR` and a local WordPress test database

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