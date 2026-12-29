<?php
/**
 * Tests for /docs route and OpenAPI spec. No network; file and content checks only.
 */
use PHPUnit\Framework\TestCase;

class DocsRoute_Test extends TestCase
{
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
        $this->assertStringContainsString('openapi:', $content);
        $this->assertStringContainsString('3.0', $content);
    }

    public function testOpenApiSpecContainsPaths()
    {
        $specPath = $this->basePath . '/docs/openapi.php';
        ob_start();
        include $specPath;
        $content = ob_get_clean();
        $this->assertStringContainsString('paths:', $content);
        $this->assertStringContainsString('/comments/', $content);
        $this->assertStringContainsString('/form/', $content);
        $this->assertStringContainsString('/users/', $content);
        $this->assertStringContainsString('/conversations/', $content);
    }

    public function testDocsIndexFileExists()
    {
        $this->assertFileExists($this->basePath . '/docs/index.php');
    }

    public function testDocsIndexLeadsToSwaggerUi()
    {
        $this->assertStringContainsString('Location: swagger.php', file_get_contents($this->basePath . '/docs/index.php'));
        $content = file_get_contents($this->basePath . '/docs/swagger.php');
        $this->assertStringContainsString('swagger-ui', $content);
        $this->assertStringContainsString("url: 'openapi.php'", $content);
    }
}
