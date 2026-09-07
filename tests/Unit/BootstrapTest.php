<?php
/**
 * BootstrapTest — composition-root defaults and env overrides.
 *
 * @package Ksfraser\FADownloader\Tests\Unit
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit;

use Ksfraser\FADownloader\Bootstrap;
use PHPUnit\Framework\TestCase;

final class BootstrapTest extends TestCase
{
    public function testDefaultModulesDirResolvesFromCompositionRootPath(): void
    {
        $saved = getenv('FA_MODULES_DIR');
        putenv('FA_MODULES_DIR');

        // Bootstrap.php lives in <repo>/src/Ksfraser/FADownloader; the default
        // resolves 4 levels up (src/Ksfraser/FADownloader -> <parent>), which
        // holds the FA modules directory in the deployed <root>/modules layout.
        $expected = dirname(dirname(dirname(__DIR__)));

        $this->assertSame($expected, Bootstrap::modulesDir());

        if ($saved !== false) {
            putenv('FA_MODULES_DIR=' . $saved);
        } else {
            putenv('FA_MODULES_DIR');
        }
    }

    public function testEnvOverrideWinsForCronAndTests(): void
    {
        $saved = getenv('FA_MODULES_DIR');
        putenv('FA_MODULES_DIR=/tmp/ksf_modules');

        $this->assertSame('/tmp/ksf_modules', Bootstrap::modulesDir());

        if ($saved !== false) {
            putenv('FA_MODULES_DIR=' . $saved);
        } else {
            putenv('FA_MODULES_DIR');
        }
    }

    public function testConstructTrimsTrailingSlash(): void
    {
        $bootstrap = new Bootstrap('/tmp/ksf_modules/');

        $this->assertSame('/tmp/ksf_modules', $bootstrap->scanner()->modulesDir());
    }
}