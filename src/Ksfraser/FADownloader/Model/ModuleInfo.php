<?php
/**
 * ModuleInfo — one downloadable module as discovered by a search source.
 *
 * Carries everything the downloader and upgrade checker need for a module:
 * identity, description, the canonical source URL, a zip/archive download URL
 * (when the source can produce one) and the default ref advertised for the
 * module by its source.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Model
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Model;

class ModuleInfo
{
    /** @var string */
    private $name;

    /** @var string */
    private $description;

    /** @var string */
    private $sourceType;

    /** @var string */
    private $sourceUrl;

    /** @var string */
    private $downloadUrl;

    /** @var string */
    private $refType;

    /** @var string */
    private $refValue;

    /** @var array<int, array{ref_type: string, ref_value: string}> */
    private $availableRefs;

    /**
     * @param string $name        Sanitised module directory name
     * @param string $description Human-readable description
     * @param string $sourceType  Source type that discovered it
     * @param string $sourceUrl   Canonical repository/web URL
     * @param string $downloadUrl Archive (zip) download URL, may be empty
     * @param string $refType     Default ref kind: branch|tag|commit|''
     * @param string $refValue    Default ref value (e.g. default branch name)
     * @param array<int, array{ref_type: string, ref_value: string}> $availableRefs
     *                          All refs the source can offer (tags, branches, commits)
     */
    public function __construct(
        string $name,
        string $description = '',
        string $sourceType = '',
        string $sourceUrl = '',
        string $downloadUrl = '',
        string $refType = 'branch',
        string $refValue = '',
        array $availableRefs = []
    ) {
        $this->name = $name;
        $this->description = $description;
        $this->sourceType = $sourceType;
        $this->sourceUrl = $sourceUrl;
        $this->downloadUrl = $downloadUrl;
        $this->refType = $refType;
        $this->refValue = $refValue;
        $this->availableRefs = $availableRefs;
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return string
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * @return string
     */
    public function getSourceType(): string
    {
        return $this->sourceType;
    }

    /**
     * @return string
     */
    public function getSourceUrl(): string
    {
        return $this->sourceUrl;
    }

    /**
     * @return string
     */
    public function getDownloadUrl(): string
    {
        return $this->downloadUrl;
    }

    /**
     * @return string
     */
    public function getRefType(): string
    {
        return $this->refType;
    }

    /**
     * @return string
     */
    public function getRefValue(): string
    {
        return $this->refValue;
    }

    /**
     * All refs the source can offer (tags, branches, commits).
     *
     * @return array<int, array{ref_type: string, ref_value: string}>
     */
    public function getAvailableRefs(): array
    {
        return $this->availableRefs;
    }

    /**
     * Plain-array form for session caching / transport.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'source_type' => $this->sourceType,
            'source_url' => $this->sourceUrl,
            'download_url' => $this->downloadUrl,
            'ref_type' => $this->refType,
            'ref_value' => $this->refValue,
            'available_refs' => $this->availableRefs,
        ];
    }

    /**
     * Rebuild from toArray() output (invalid entries are dropped).
     *
     * @param array<string, mixed> $data
     * @return self|null
     */
    public static function fromArray(array $data): ?self
    {
        $name = (string) ($data['name'] ?? '');
        if ($name === '') {
            return null;
        }

        return new self(
            $name,
            (string) ($data['description'] ?? ''),
            (string) ($data['source_type'] ?? ''),
            (string) ($data['source_url'] ?? ''),
            (string) ($data['download_url'] ?? ''),
            (string) ($data['ref_type'] ?? 'branch'),
            (string) ($data['ref_value'] ?? ''),
            is_array($data['available_refs'] ?? null) ? $data['available_refs'] : []
        );
    }
}