<?php
/**
 * ZipDirSourceTest — flat zip directory source (FR-TGT-004).
 *
 * A web server hosting `<module>.zip` files is addressed by a base_url
 * directory; the target's search_pattern carries exact module names.
 *
 * @package Ksfraser\FADownloader\Tests\Unit
 * @BABOK Related: FR-TGT-004
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit;

use Ksfraser\FADownloader\Auth\NoneAuth;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Source\ZipDirSource;
use Ksfraser\FADownloader\Tests\Unit\Support\StubHttpClient;
use PHPUnit\Framework\TestCase;

final class ZipDirSourceTest extends TestCase
{
    /**
     * @param string $pattern
     * @return ZipDirSource
     */
    private function source(string $pattern): ZipDirSource
    {
        return new ZipDirSource(
            new SearchTarget(1, 'zips', 'zip_dir', 'https://zips.ksf.example.com/modules/', $pattern, 'none', '', true),
            new StubHttpClient(),
            new NoneAuth()
        );
    }

    public function testCommaSeparatedNamesBecomeModuleRows(): void
    {
        $results = $this->source('ksf_FA_Alpha, ksf_FA_Beta')->search();

        $this->assertCount(2, $results);
        $this->assertSame('ksf_FA_Alpha', $results[0]->getName());
        $this->assertSame('https://zips.ksf.example.com/modules/ksf_FA_Alpha.zip', $results[0]->getDownloadUrl());
        $this->assertSame('', $results[0]->getRefType());
        $this->assertSame('', $results[0]->getRefValue());
        $this->assertSame('zip_dir', $results[0]->getSourceType());
        $this->assertSame('ksf_FA_Beta', $results[1]->getName());
    }

    public function testWhitespaceSeparationAndTrailingSlashNormalisation(): void
    {
        $source = new ZipDirSource(
            new SearchTarget(1, 'zips', 'zip_dir', 'https://zips.example.com/modules', 'ksf_FA_Solo', 'none', '', true),
            new StubHttpClient(),
            new NoneAuth()
        );
        $results = $source->search();

        $this->assertCount(1, $results);
        $this->assertSame('https://zips.example.com/modules/ksf_FA_Solo.zip', $results[0]->getDownloadUrl());
    }

    public function testEmptyPatternYieldsNoModules(): void
    {
        $this->assertSame([], $this->source('')->search());
    }

    public function testWildcardNameIsRejected(): void
    {
        $this->expectException(DownloaderException::class);
        $this->expectExceptionMessageMatches('/Invalid module name/');

        $this->source('ksf_FA_*')->search();
    }

    public function testNonHttpBaseUrlIsRejected(): void
    {
        $target = new SearchTarget(1, 'zips', 'zip_dir', '/var/www/zips/', 'ksf_FA_Solo', 'none', '', true);
        $this->expectException(DownloaderException::class);
        $this->expectExceptionMessageMatches('/http\(s\) base URL/');

        new ZipDirSource($target, new StubHttpClient(), new NoneAuth());
    }

    public function testDownloadUrlIgnoresRefsAndUnknownNames(): void
    {
        $source = $this->source('ksf_FA_Alpha ksf_FA_Beta');

        $this->assertSame(
            'https://zips.ksf.example.com/modules/ksf_FA_Alpha.zip',
            $source->downloadUrl('ksf_FA_Alpha', 'branch', 'main')
        );
        $this->assertSame(
            'https://zips.ksf.example.com/modules/ksf_FA_Beta.zip',
            $source->downloadUrl('ksf_FA_Beta', '', '')
        );
        $this->assertSame('', $source->downloadUrl('ksf_FA_Unknown', '', ''));
    }

    public function testLatestRefHasNoRefSemantics(): void
    {
        $this->assertSame(
            ['ref_type' => '', 'ref_value' => ''],
            $this->source('ksf_FA_Alpha')->latestRef('ksf_FA_Alpha')
        );
    }

    public function testTypeIsZipDir(): void
    {
        $this->assertSame('zip_dir', $this->source('ksf_FA_Alpha')->type());
    }
}
