<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/config.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Tests the configuration loader precedence: env var > config/env.php > default.
 * Deterministic and isolated — no network, no live DB.
 */
class config_Test extends TestCase
{
    use AssertMultipleTrait;

    /** @var string|null */
    private $tmpEnvFile = null;

    protected function tearDown(): void
    {
        // Undo any env vars set during a test so other tests are unaffected.
        putenv('CPRESS_TEST_KEY');
        putenv('CPRESS_ENV_FILE');
        if ($this->tmpEnvFile !== null && is_file($this->tmpEnvFile)) {
            unlink($this->tmpEnvFile);
        }
        $this->tmpEnvFile = null;
        // Reset the static file cache so a later test does not see stale values.
        cpress_env_file_values(true);
    }

    public function testDefaultReturnedWhenKeyMissingEverywhere()
    {
        $this->assertSame('the-default', cpress_config('CPRESS_TEST_KEY', 'the-default', array()));
    }

    public function testFileValueWinsOverDefault()
    {
        $file = array('CPRESS_TEST_KEY' => 'from-file');
        $this->assertSame('from-file', cpress_config('CPRESS_TEST_KEY', 'the-default', $file));
    }

    public function testEnvVarWinsOverFileAndDefault()
    {
        putenv('CPRESS_TEST_KEY=from-env');
        $file = array('CPRESS_TEST_KEY' => 'from-file');
        $this->assertSame('from-env', cpress_config('CPRESS_TEST_KEY', 'the-default', $file));
    }

    public function testExplicitlyEmptyEnvVarIsARealValue()
    {
        // An explicitly-set empty env var beats the file value (getenv distinguishes
        // unset (false) from empty string).
        putenv('CPRESS_TEST_KEY=');
        $file = array('CPRESS_TEST_KEY' => 'from-file');
        $this->assertSame('', cpress_config('CPRESS_TEST_KEY', 'the-default', $file));
    }

    public function testEnvFileIsLoadedFromDiskViaOverridePath()
    {
        $this->tmpEnvFile = tempnam(sys_get_temp_dir(), 'cpress_env_') . '.php';
        file_put_contents(
            $this->tmpEnvFile,
            "<?php\nreturn array('CPRESS_TEST_KEY' => 'from-disk');\n"
        );
        putenv('CPRESS_ENV_FILE=' . $this->tmpEnvFile);

        // Force a reload so the override path is read.
        $values = cpress_env_file_values(true);
        $this->assertMultiple(
            fn () => $this->assertArrayHasKey('CPRESS_TEST_KEY', $values),
            // With no explicit fileValues, cpress_config falls back to the loaded file.
            fn () => $this->assertSame('from-disk', cpress_config('CPRESS_TEST_KEY', 'the-default'))
        );
    }

    public function testMissingEnvFileYieldsEmptyArray()
    {
        putenv('CPRESS_ENV_FILE=' . sys_get_temp_dir() . '/definitely-not-here-' . getmypid() . '.php');
        $this->assertSame(array(), cpress_env_file_values(true));
    }
}
