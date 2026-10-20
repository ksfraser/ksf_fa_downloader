<?php
/**
 * DownloadRecord — immutable value object for one download history row.
 *
 * Maps 1:1 to `ksf_downloader_downloads` (FR-HIST-001/002, FR-STAT-001). Status is
 * either 'downloaded' or 'failed' (FR-STAT-002).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Model
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Model;

class DownloadRecord
{
    const STATUS_DOWNLOADED = 'downloaded';
    const STATUS_FAILED = 'failed';

    /** @var int */
    private $id;

    /** @var int|null */
    private $targetId;

    /** @var string */
    private $moduleName;

    /** @var string */
    private $sourceUrl;

    /** @var string */
    private $refType;

    /** @var string */
    private $refValue;

    /** @var string */
    private $extractionPath;

    /** @var string */
    private $status;

    /** @var string */
    private $downloadedAt;

    /** @var string */
    private $lastError;

    /**
     * @param int         $id
     * @param int|null    $targetId
     * @param string      $moduleName
     * @param string      $sourceUrl
     * @param string      $refType
     * @param string      $refValue
     * @param string      $extractionPath
     * @param string      $status
     * @param string      $downloadedAt
     * @param string      $lastError
     */
    public function __construct(
        int $id,
        ?int $targetId,
        string $moduleName,
        string $sourceUrl,
        string $refType,
        string $refValue,
        string $extractionPath = '',
        string $status = self::STATUS_DOWNLOADED,
        string $downloadedAt = '',
        string $lastError = ''
    ) {
        $this->id = $id;
        $this->targetId = $targetId;
        $this->moduleName = $moduleName;
        $this->sourceUrl = $sourceUrl;
        $this->refType = $refType;
        $this->refValue = $refValue;
        $this->extractionPath = $extractionPath;
        $this->status = $status;
        $this->downloadedAt = $downloadedAt;
        $this->lastError = $lastError;
    }

    /**
     * Build from a database row (column names = SQL schema).
     *
     * @param array<string, mixed> $row
     * @return self
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) ($row['id'] ?? 0),
            isset($row['target_id']) && $row['target_id'] !== null ? (int) $row['target_id'] : null,
            (string) ($row['module_name'] ?? ''),
            (string) ($row['source_url'] ?? ''),
            (string) ($row['ref_type'] ?? ''),
            (string) ($row['ref_value'] ?? ''),
            (string) ($row['extraction_path'] ?? ''),
            (string) ($row['status'] ?? self::STATUS_DOWNLOADED),
            (string) ($row['downloaded_at'] ?? ''),
            (string) ($row['last_error'] ?? '')
        );
    }

    /**
     * @return int
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return int|null
     */
    public function getTargetId(): ?int
    {
        return $this->targetId;
    }

    /**
     * @return string
     */
    public function getModuleName(): string
    {
        return $this->moduleName;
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
     * @return string
     */
    public function getExtractionPath(): string
    {
        return $this->extractionPath;
    }

    /**
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * @return string
     */
    public function getDownloadedAt(): string
    {
        return $this->downloadedAt;
    }

    /**
     * @return string
     */
    public function getLastError(): string
    {
        return $this->lastError;
    }
}