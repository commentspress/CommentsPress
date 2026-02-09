<?php
/**
 * Tests for /docs route and OpenAPI spec. No network; file and content checks only.
 */
use PHPUnit\Framework\TestCase;

class DocsRoute_Test extends TestCase
{
    private $basePath;

    protected function setUp()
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
        $this->assertContains('openapi:', $content);
        $this->assertContains('3.0', $content);
    }

    public function testOpenApiSpecContainsPaths()
    {
        $specPath = $this->basePath . '/docs/openapi.php';
        ob_start();
        include $specPath;
        $content = ob_get_clean();
        $this->assertContains('paths:', $content);
        $this->assertContains('/comments/', $content);
        $this->assertContains('/form/', $content);
        $this->assertContains('/users/', $content);
        $this->assertContains('/conversations/', $content);
    }

    public function testDocsIndexFileExists()
    {
        $this->assertFileExists($this->basePath . '/docs/index.php');
    }

    public function testDocsIndexContainsSwaggerUi()
    {
        $content = file_get_contents($this->basePath . '/docs/index.php');
        $this->assertContains('swagger-ui', $content);
        $this->assertContains('openapi.yaml', $content);
    }
}
