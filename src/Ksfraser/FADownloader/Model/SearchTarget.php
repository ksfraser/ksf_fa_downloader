<?php
/**
 * SearchTarget — immutable value object for one configured download source.
 *
 * Represents a row of `ksf_downloader_targets`. Source types follow the v1.1
 * spec (FR-TGT-001/002): github_user, github_search, generic_listing and
 * direct_repo. Auth is none/bearer/basic only (FR-AUTH-001); OAuth2
 * authorisation-code and HTML-form/cookie scraping are intentionally out of
 * scope.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Model
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Model;

class SearchTarget
{
    const SOURCE_TYPES = ['github_user', 'github_search', 'generic_listing', 'direct_repo', 'zip_dir'];
    const AUTH_TYPES = ['none', 'bearer', 'basic', 'gitlab_token'];

    /** @var int */
    private $id;

    /** @var string */
    private $name;

    /** @var string */
    private $sourceType;

    /** @var string */
    private $baseUrl;

    /** @var string */
    private $searchPattern;

    /** @var string */
    private $authType;

    /** @var string */
    private $authValue;

    /** @var bool */
    private $enabled;

    /**
     * @param int    $id
     * @param string $name
     * @param string $sourceType
     * @param string $baseUrl
     * @param string $searchPattern
     * @param string $authType
     * @param string $authValue
     * @param bool   $enabled
     */
    public function __construct(
        int $id,
        string $name,
        string $sourceType = 'github_user',
        string $baseUrl = '',
        string $searchPattern = '',
        string $authType = 'none',
        string $authValue = '',
        bool $enabled = true
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->sourceType = $sourceType;
        $this->baseUrl = $baseUrl;
        $this->searchPattern = $searchPattern;
        $this->authType = $authType;
        $this->authValue = $authValue;
        $this->enabled = $enabled;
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
            (string) ($row['name'] ?? ''),
            (string) ($row['source_type'] ?? 'github_user'),
            (string) ($row['base_url'] ?? ''),
            (string) ($row['search_pattern'] ?? ''),
            (string) ($row['auth_type'] ?? 'none'),
            (string) ($row['auth_value'] ?? ''),
            (bool) ($row['enabled'] ?? true)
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
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return string One of SOURCE_TYPES
     */
    public function getSourceType(): string
    {
        return $this->sourceType;
    }

    /**
     * @return string
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * @return string
     */
    public function getSearchPattern(): string
    {
        return $this->searchPattern;
    }

    /**
     * @return string One of AUTH_TYPES
     */
    public function getAuthType(): string
    {
        return $this->authType;
    }

    /**
     * @return string
     */
    public function getAuthValue(): string
    {
        return $this->authValue;
    }

    /**
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Row representation for DB writes (column => value; null for SQL NULL).
     *
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'name' => $this->name,
            'source_type' => $this->sourceType,
            'base_url' => $this->baseUrl,
            'search_pattern' => $this->searchPattern === '' ? null : $this->searchPattern,
            'auth_type' => $this->authType,
            'auth_value' => $this->authValue === '' ? null : $this->authValue,
            'enabled' => $this->enabled ? '1' : '0',
        ];
    }
}