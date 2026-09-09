<?php
/**
 * SearchView — SRP renderer for the search + download page.
 *
 * Owns the source-search form (target + optional pattern) and the results
 * listing with per-module download actions. Interprets a posted download
 * button back into a ModuleInfo so the controller never touches markup.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\UI
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\UI;

use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Repository\TargetRepository;
use Ksfraser\FADownloader\Service\ModuleScanner;

class SearchView
{
    /** @var TargetRepository */
    private $targets;

    /** @var ModuleScanner */
    private $scanner;

    /** @var int */
    private $targetId;

    /** @var string */
    private $pattern;

    /** @var array<int, ModuleInfo>|null */
    private $results;

    /**
     * @param TargetRepository $targets
     * @param ModuleScanner    $scanner
     */
    public function __construct(TargetRepository $targets, ModuleScanner $scanner)
    {
        $this->targets = $targets;
        $this->scanner = $scanner;
        $this->targetId = 0;
        $this->pattern = '';
        $this->results = null;
    }

    /**
     * @param int $targetId
     * @return void
     */
    public function setTargetId(int $targetId): void
    {
        $this->targetId = $targetId;
    }

    /**
     * @param string $pattern
     * @return void
     */
    public function setPattern(string $pattern): void
    {
        $this->pattern = $pattern;
    }

    /**
     * @param array<int, ModuleInfo>|null $results
     * @return void
     */
    public function setResults(?array $results): void
    {
        $this->results = $results;
    }

    /**
     * The enabled target the search page is scoped to.
     *
     * @return SearchTarget|null
     */
    public function searchTarget(): ?SearchTarget
    {
        if ($this->targetId <= 0) {
            return null;
        }
        foreach ($this->targets->findAll() as $target) {
            if ($target->getId() === $this->targetId && $target->isEnabled()) {
                return $target;
            }
        }

        return null;
    }

    /**
     * Interpret a posted download_<module> action into its ModuleInfo.
     *
     * @param array<string, mixed> $post
     * @return ModuleInfo|null
     */
    public function postedDownload(array $post): ?ModuleInfo
    {
        $name = null;
        foreach ($post as $key => $value) {
            if (is_string($key) && strpos($key, 'download_') === 0) {
                $name = substr($key, strlen('download_'));
                break;
            }
        }
        if ($name === null || $this->results === null) {
            return null;
        }
        foreach ($this->results as $module) {
            if ($module->getName() === $name) {
                return $module;
            }
        }

        return null;
    }

    /**
     * Whether the download form requested the full git history (devel only).
     *
     * @param array<string, mixed> $post
     * @return bool
     */
    public function postedFullHistory(array $post): bool
    {
        return isset($post['full_history']);
    }

    /**
     * @return void
     */
    public function render(): void
    {
        Form::heading('Search and Download Modules');
        $this->renderSearchForm();
        $this->renderResults();
    }

    /**
     * @return void
     */
    private function renderSearchForm(): void
    {
        $options = [];
        $selected = '';
        foreach ($this->targets->findAll() as $target) {
            if (!$target->isEnabled()) {
                continue;
            }
            $options[(string) $target->getId()] = $target->getName();
            if ($this->targetId === $target->getId()) {
                $selected = (string) $target->getId();
            }
        }
        if ($selected === '' && $options !== []) {
            // First visit: preselect the first enabled target.
            $selected = (string) array_key_first($options);
            $this->targetId = (int) $selected;
        }

        Form::open();
        Form::hidden('view', 'search');
        Form::selectRow(_('Target'), 'target_id', $options, $selected, true);
        Form::textRow(_('Pattern (optional)'), 'pattern', $this->pattern, 40, 128);
        Form::submit('search', _('Search'));
        Form::close();
    }

    /**
     * @return void
     */
    private function renderResults(): void
    {
        if ($this->results === null) {
            return;
        }
        if ($this->results === []) {
            Messages::notify(_('No modules matched the target source / pattern.'));

            return;
        }

        $rows = [];
        foreach ($this->results as $module) {
            $rows[] = [
                'name' => $module->getName(),
                'description' => $module->getDescription(),
                'source_url' => $module->getSourceUrl(),
                'ref' => $this->refLabel($module->getRefType(), $module->getRefValue()),
                'installed' => $this->scanner->isInstalled($module->getName()) ? _('Yes') : _('No'),
            ];
        }

        Form::open();
        Form::hidden('view', 'search');
        Form::hidden('target_id', (string) $this->targetId);
        Form::hidden('pattern', $this->pattern);
        Form::checkRow(_('Download full git history (development only)'), 'full_history', false);
        SimpleTable::render(
            [
                ['key' => 'name', 'label' => _('Module')],
                ['key' => 'description', 'label' => _('Description')],
                ['key' => 'source_url', 'label' => _('Source')],
                ['key' => 'ref', 'label' => _('Ref')],
                ['key' => 'installed', 'label' => _('Installed')],
            ],
            $rows,
            [],
            function (array $row) {
                if ($row['installed'] === _('Yes')) {
                    return [];
                }

                return [[
                    'name' => 'download_' . $row['name'],
                    'value' => 'download',
                    'label' => _('Download'),
                    'confirm' => '',
                ]];
            },
            [
                'title' => _('Search Results'),
                'empty_message' => _('No modules found.'),
            ]
        );
        Form::close();
    }

    /**
     * @param string $refType
     * @param string $refValue
     * @return string
     */
    private function refLabel(string $refType, string $refValue): string
    {
        if ($refValue === '') {
            return '';
        }

        return $refType !== '' ? $refType . ' ' . $refValue : $refValue;
    }
}