<?php
/**
 * SourceFactory — map a SearchTarget to its source implementation.
 *
 * Single SRP composition point; lets the controller, downloader and upgrade
 * checker treat every configured source uniformly (FR-SRCH-001..004).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Source
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Source;

use Ksfraser\FADownloader\Auth\AuthFactory;
use Ksfraser\FADownloader\Contract\HttpClientInterface;
use Ksfraser\FADownloader\Contract\SourceInterface;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\SearchTarget;

class SourceFactory
{
    /** @var HttpClientInterface */
    private $httpClient;

    /** @var AuthFactory */
    private $authFactory;

    /**
     * @param HttpClientInterface   $httpClient
     * @param AuthFactory|null      $authFactory
     */
    public function __construct(HttpClientInterface $httpClient, ?AuthFactory $authFactory = null)
    {
        $this->httpClient = $httpClient;
        $this->authFactory = $authFactory !== null ? $authFactory : new AuthFactory();
    }

    /**
     * @param SearchTarget $target
     * @return SourceInterface
     *
     * @throws DownloaderException For an unknown source_type.
     */
    public function create(SearchTarget $target): SourceInterface
    {
        $auth = $this->authFactory->create($target);

        switch ($target->getSourceType()) {
            case 'github_user':
                return new GitHubUserSource($target, $this->httpClient, $auth);
            case 'github_search':
                return new GitHubSearchSource($target, $this->httpClient, $auth);
            case 'generic_listing':
                return new GenericListingSource($target, $this->httpClient, $auth);
            case 'direct_repo':
                return new DirectRepoSource($target, $this->httpClient, $auth);
            case 'zip_dir':
                return new ZipDirSource($target, $this->httpClient, $auth);
        }

        throw new DownloaderException(
            'Unknown source type "' . $target->getSourceType() . '" for target "' . $target->getName() . '".'
        );
    }
}