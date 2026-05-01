<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/downloader.inc';

class DownloaderTest extends TestCase {
    protected function setUp(): void {
        global $db;
        if (!isset($db)) {
            $db = new MockDB();
        }
    }
    
    public function testGetAvailableModules(): void {
        $modules = fa_downloader_get_available_modules();
        $this->assertIsArray($modules);
        $this->assertGreaterThan(20, count($modules));
    }
    
    public function testModuleStructure(): void {
        $modules = fa_downloader_get_available_modules();
        $first = $modules[0];
        $this->assertArrayHasKey('name', $first);
        $this->assertArrayHasKey('description', $first);
        $this->assertArrayHasKey('packagist', $first);
        $this->assertArrayHasKey('installed', $first);
    }
    
    public function testDownloadModuleReturnsArray(): void {
        $result = fa_downloader_download_module('ksf_FA_Test', 'github');
        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        $this->assertArrayHasKey('message', $result);
        $this->assertArrayHasKey('module', $result);
    }
    
    public function testRenderPage(): void {
        // Just verify it doesn't crash
        fa_downloader_render_page();
        $this->assertTrue(true);
    }
}
