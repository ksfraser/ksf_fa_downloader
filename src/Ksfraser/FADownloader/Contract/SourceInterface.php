<?php
/**
 * SourceInterface — contract for search/list/download sources (FR-SRCH-001/002).
 *
 * A source knows how to list modules, resolve a module's "latest" ref for
 * upgrade checks, and build a download URL for a requested ref. Implementations
 * are bound to a configured SearchTarget at construction time.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Contract
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Contract;

use Ksfraser\FADownloader\Model\ModuleInfo;

interface SourceInterface
{
    /**
     * @return string Machine source type (github_user|github_search|...)
     */
    public function type(): string;

    /**
     * List modules offered by this source (FR-SRCH-001..003).
     *
     * @return array<int, ModuleInfo>
     */
    public function search(): array;

    /**
     * Latest advertised ref for a module, used for upgrade checks.
     *
     * @param string $moduleName
     * @return array{ref_type: string, ref_value: string} Both '' when the
     *         source cannot express ref semantics (e.g. generic listings).
     */
    public function latestRef(string $moduleName): array;

    /**
     * Build the archive download URL for a pinned ref.
     *
     * @param string $moduleName
     * @param string $refType  branch|tag|commit|''
     * @param string $refValue Ref value (branch/tag name or commit sha)
     * @return string URL, or '' when the source has no zip transport
     */
    public function downloadUrl(string $moduleName, string $refType, string $refValue): string;

    /**
     * All refs available for a module (tags + default branch), fetched on demand.
     *
     * @param string $moduleName
     * @return array<int, array{ref_type: string, ref_value: string}>
     */
    public function availableRefs(string $moduleName): array;
}