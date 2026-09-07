<?php
/**
 * FakeSourceFactory — SourceFactory double resolving per-target FakeSources.
 *
 * Maps a configured target name to a scripted source; any target without an
 * explicit entry resolves to the fallback ('*'), so tests exercise target
 * routing (enabled/disabled, name lookup) without any network.
 *
 * @package Ksfraser\FADownloader\Tests\Unit\Support
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit\Support;

use Ksfraser\FADownloader\Contract\SourceInterface;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Source\SourceFactory;

final class FakeSourceFactory extends SourceFactory
{
    /** @var array<string, SourceInterface> */
    private $sources;

    /**
     * @param array<string, SourceInterface> $sources target name => source ('*' = fallback)
     */
    public function __construct(array $sources = [])
    {
        parent::__construct(new StubHttpClient());
        $this->sources = $sources;
    }

    /**
     * {@inheritdoc}
     */
    public function create(SearchTarget $target): SourceInterface
    {
        if (isset($this->sources[$target->getName()])) {
            return $this->sources[$target->getName()];
        }
        if (isset($this->sources['*'])) {
            return $this->sources['*'];
        }

        return new FakeSource([]);
    }
}