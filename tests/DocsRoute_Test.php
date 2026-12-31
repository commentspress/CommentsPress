<?php
/**
 * Tests for /docs route and OpenAPI spec. No network; file and content checks only.
 */
require_once __DIR__ . '/AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

class DocsRoute_Test extends TestCase
{
    use AssertMultipleTrait;

    private $basePath;

    protected function setUp(): void
    {
        $this->basePath = dirname(__DIR__);
    }

    public function testOpenApiSpecFileExists()
    {
        $this->assertFileExists($this->basePath . '/docs/openapi.php');
    }

    public function testOpenApiSpecContainsOpenApiVersion()
    {
        // Include the script and capture the output. In tests we set APP_ENV=testing so openapi.php will not exit.
        $specPath = $this->basePath . '/docs/openapi.php';
        ob_start();
        include $specPath;
        $content = ob_get_clean();
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('openapi:', $content),
            fn () => $this->assertStringContainsString('3.0', $content)
        );
    }

    public function testOpenApiSpecContainsPaths()
    {
        $specPath = $this->basePath . '/docs/openapi.php';
        ob_start();
        include $specPath;
        $content = ob_get_clean();
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('paths:', $content),
            fn () => $this->assertStringContainsString("\n  /api/v1/pages/{slug}/comments:", $content),
            fn () => $this->assertStringContainsString("\n  /api/v1/auth/login:", $content),
            fn () => $this->assertStringNotContainsString("\n  /comments/:", $content)
        );
    }

    public function testDocsIndexFileExists()
    {
        $this->assertFileExists($this->basePath . '/docs/index.php');
    }

    public function testDocsIndexLeadsToSwaggerUi()
    {
        $this->assertStringContainsString('Location: swagger.php', file_get_contents($this->basePath . '/docs/index.php'));
        $content = file_get_contents($this->basePath . '/docs/swagger.php');
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('swagger-ui', $content),
            fn () => $this->assertStringContainsString("url: 'openapi.php'", $content)
        );
    }
}
