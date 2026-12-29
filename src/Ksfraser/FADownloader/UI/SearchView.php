<?php
/**
 * SearchView — SRP renderer for the search + download page.
 *
 * Owns the source-search form (target + optional filter) and the results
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
use Ksfraser\FADownloader\Source\SourceFactory;

class SearchView
{
    /** @var TargetRepository */
    private $targets;

    /** @var ModuleScanner */
    private $scanner;

    /** @var SourceFactory */
    private $sources;

    /** @var int */
    private $targetId;

    /** @var string */
    private $filter;

    /** @var array<int, ModuleInfo>|null */
    private $results;

    /**
     * @param TargetRepository $targets
     * @param ModuleScanner    $scanner
     * @param SourceFactory    $sources
     */
    public function __construct(TargetRepository $targets, ModuleScanner $scanner, SourceFactory $sources)
    {
        $this->targets = $targets;
        $this->scanner = $scanner;
        $this->sources = $sources;
        $this->targetId = 0;
        $this->filter = '';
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
     * @param string $filter
     * @return void
     */
    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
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
     * The transport mode posted with the download request.
     *
     * @param array<string, mixed> $post
     * @return string 'files'|'shallow'|'full'
     */
    public function postedTransportMode(array $post): string
    {
        return $post['transport_mode'] ?? 'files';
    }

    /**
     * Whether the download form requested the full git history (devel only).
     *
     * @deprecated Use postedTransportMode() instead.
     * @param array<string, mixed> $post
     * @return bool
     */
    public function postedFullHistory(array $post): bool
    {
        return $this->postedTransportMode($post) === 'full';
    }

    /**
     * @return void
     */
    public function render(): void
    {
        Form::heading('Search and Download Modules');
        NavBar::render('search');
        $this->renderSearchForm();
        $this->renderResults();
    }

    /**
     * @return void
     */
    private function renderSearchForm(): void
    {
        (new SearchForm($this->targets, $this->targetId, $this->filter))->render();
    }

    /**
     * @return void
     */
    private function renderResults(): void
    {
        // Transport mode radio buttons always render (even with no results).
        Form::open();
        Form::hidden('view', 'search');
        Form::hidden('target_id', (string) $this->targetId);
        Form::hidden('filter', $this->filter);

        $transportModes = [
            'files'   => _('Just Files (Prod) — ZIP snapshot, no .git history'),
            'shallow' => _('Shallow Clone (Integration) — git clone --depth 1'),
            'full'    => _('Full Clone (Dev) — complete git history'),
        ];
        $selectedMode = 'files';
        echo '<table class="tablestyle" cellpadding="2" cellspacing="0">';
        echo '<tr class="tableheader"><th colspan="2">' . _('Download Transport') . '</th></tr>';
        foreach ($transportModes as $mode => $label) {
            $checked = $mode === $selectedMode ? ' checked' : '';
            echo '<tr><td class="label"><label><input type="radio" name="transport_mode" value="' . $mode . '"' . $checked . '> ' . $label . '</label></td></tr>';
        }
        echo '</table>';

        if ($this->results === null) {
            Form::close();
            return;
        }
        if ($this->results === []) {
            Messages::notify(_('No modules matched the target source / filter.'));
            Form::close();
            return;
        }

        $rows = [];

        // Fetch available refs (tags + default branch) from the source for the
        // current target, so each module row can offer a version dropdown.
        $target = $this->searchTarget();
        $source = $target !== null ? $this->sources->create($target) : null;

        foreach ($this->results as $module) {
            $installed = $this->scanner->isInstalled($module->getName()) ? _('Yes') : _('No');
            $availableRefs = $source !== null
                ? $source->availableRefs($module->getName())
                : [];
            $rows[] = [
                'name' => $module->getName(),
                'description' => $module->getDescription(),
                'source_url' => $module->getSourceUrl(),
                'ref' => $this->refLabel($module->getRefType(), $module->getRefValue()),
                'default_ref_type' => $module->getRefType(),
                'default_ref_value' => $module->getRefValue(),
                'available_refs' => $availableRefs,
                'installed' => $installed,
            ];
        }

        SimpleTable::render(
            [
                ['key' => 'name', 'label' => _('Module')],
                ['key' => 'description', 'label' => _('Description')],
                ['key' => 'source_url', 'label' => _('Source')],
                [
                    'key' => 'ref',
                    'label' => _('Ref'),
                    'raw' => true,
                ],
                ['key' => 'installed', 'label' => _('Installed')],
            ],
            $rows,
            [
                'ref' => function (string $value, array $row): string {
                    $moduleName = (string) ($row['name'] ?? '');
                    $availableRefs = (array) ($row['available_refs'] ?? []);
                    if ($availableRefs === []) {
                        return $value;
                    }
                    $defaultType = (string) ($row['default_ref_type'] ?? '');
                    $defaultValue = (string) ($row['default_ref_value'] ?? '');
                    $html = '<select name="ref_' . htmlspecialchars($moduleName, ENT_QUOTES) . '">';
                    foreach ($availableRefs as $ref) {
                        $rt = (string) ($ref['ref_type'] ?? '');
                        $rv = (string) ($ref['ref_value'] ?? '');
                        $selected = ($rt === $defaultType && $rv === $defaultValue) ? ' selected' : '';
                        $html .= '<option value="' . htmlspecialchars($rt, ENT_QUOTES)
                            . '|' . htmlspecialchars($rv, ENT_QUOTES) . '"' . $selected . '>'
                            . htmlspecialchars(($rt !== '' ? $rt . ' ' : '') . $rv, ENT_QUOTES)
                            . '</option>';
                    }
                    $html .= '</select>';
                    return $html;
                },
            ],
            function (array $row) {
                $label = $row['installed'] === _('Yes') ? _('Upgrade') : _('Download');

                return [[
                    'name' => 'download_' . $row['name'],
                    'value' => 'download',
                    'label' => _($label),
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