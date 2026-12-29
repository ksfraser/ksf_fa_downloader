<?php
/**
 * FakeSource — scripted SourceInterface for upgrade-check tests.
 *
 * Returns the module list injected at construction; latestRef() resolves from
 * that same list ('' refs when the module is unknown).
 *
 * @package Ksfraser\FADownloader\Tests\Unit\Support
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit\Support;

use Ksfraser\FADownloader\Contract\SourceInterface;
use Ksfraser\FADownloader\Model\ModuleInfo;

final class FakeSource implements SourceInterface
{
    /** @var array<int, ModuleInfo> */
    private $modules;

    /**
     * @param array<int, ModuleInfo> $modules
     */
    public function __construct(array $modules = [])
    {
        $this->modules = $modules;
    }

    /**
     * {@inheritdoc}
     */
    public function type(): string
    {
        return 'github_user';
    }

    /**
     * {@inheritdoc}
     */
    public function search(): array
    {
        return $this->modules;
    }

    /**
     * {@inheritdoc}
     */
    public function latestRef(string $moduleName): array
    {
        foreach ($this->modules as $module) {
            if ($module->getName() === $moduleName) {
                return [
                    'ref_type' => $module->getRefType(),
                    'ref_value' => $module->getRefValue(),
                ];
            }
        }

        return ['ref_type' => '', 'ref_value' => ''];
    }

    /**
     * {@inheritdoc}
     */
    public function downloadUrl(string $moduleName, string $refType, string $refValue): string
    {
        return 'https://codeload.example.com/' . $moduleName . '/' . $refValue . '.zip';
    }

    /**
     * {@inheritdoc}
     */
    public function availableRefs(string $moduleName): array
    {
        return [];
    }
}