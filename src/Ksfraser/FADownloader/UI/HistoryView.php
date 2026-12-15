<?php
/**
 * HistoryView — SRP renderer for module status + download history.
 *
 * Shows the union of what is installed on disk and what ksf_downloader_downloads records,
 * exposes the "check for upgrades" trigger, and renders the most recent
 * download attempts. When the controller supplies UpgradeCheckService results
 * these are merged as an upgrade-availability column (FR-STAT-001, FR-HIST-003).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\UI
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\UI;

use Ksfraser\FADownloader\Repository\DownloadRepository;
use Ksfraser\FADownloader\Service\StatusService;

class HistoryView
{
    /** @var StatusService */
    private $status;

    /** @var DownloadRepository */
    private $downloads;

    /** @var array<int, array<string, mixed>>|null */
    private $upgradeResults;

    /** @var int */
    private const HISTORY_LIMIT = 50;

    /**
     * @param StatusService      $status
     * @param DownloadRepository $downloads
     */
    public function __construct(StatusService $status, DownloadRepository $downloads)
    {
        $this->status = $status;
        $this->downloads = $downloads;
        $this->upgradeResults = null;
    }

    /**
     * @param array<int, array<string, mixed>>|null $results
     * @return void
     */
    public function setUpgradeResults(?array $results): void
    {
        $this->upgradeResults = $results;
    }

    /**
     * Whether the "check for upgrades" button was posted.
     *
     * @param array<string, mixed> $post
     * @return bool
     */
    public function postedCheck(array $post): bool
    {
        return isset($post['check_upgrades']);
    }

    /**
     * @return void
     */
    public function render(): void
    {
        Form::heading(_('Module Status and Download History'));
        NavBar::render('history');
        $this->renderUpgradeTrigger();
        $this->renderStatusTable();
        $this->renderHistoryTable();
    }

    /**
     * @return void
     */
    private function renderUpgradeTrigger(): void
    {
        Form::open();
        Form::hidden('view', 'history');
        Form::startTable();
        echo '<tr><td>';
        Form::submit('check_upgrades', _('Check for Upgrades'));
        echo '</td></tr>';
        Form::endTable();
        Form::close();
    }

    /**
     * @return void
     */
    private function renderStatusTable(): void
    {
        $upgrades = $this->upgradeIndex();

        $columns = [
            ['key' => 'module_name', 'label' => _('Module')],
            ['key' => 'installed', 'label' => _('Installed')],
            ['key' => 'ref', 'label' => _('Ref')],
            ['key' => 'downloaded_at', 'label' => _('Downloaded')],
            ['key' => 'last_status', 'label' => _('Last Result')],
            ['key' => 'last_error', 'label' => _('Last Error')],
        ];
        if ($upgrades !== null) {
            $columns[] = ['key' => 'upgrade', 'label' => _('Upgrade Available')];
        }

        $rows = [];
        foreach ($this->status->summary() as $statusRow) {
            $name = (string) ($statusRow['module_name'] ?? '');
            $row = [
                'module_name' => $name,
                'installed' => !empty($statusRow['installed']) ? _('Yes') : _('No'),
                'ref' => $this->refLabel(
                    (string) ($statusRow['installed_ref_type'] ?? ''),
                    (string) ($statusRow['installed_ref_value'] ?? '')
                ),
                'downloaded_at' => (string) ($statusRow['downloaded_at'] ?? ''),
                'last_status' => (string) ($statusRow['last_status'] ?? ''),
                'last_error' => (string) ($statusRow['last_error'] ?? ''),
            ];
            if ($upgrades !== null) {
                $row['upgrade'] = isset($upgrades[$name]) ? $upgrades[$name] : '—';
            }
            $rows[] = $row;
        }

        SimpleTable::render(
            $columns,
            $rows,
            [],
            null,
            [
                'title' => _('Known Modules'),
                'empty_message' => _('No modules tracked yet — search and download your first module.'),
            ]
        );
    }

    /**
     * @return void
     */
    private function renderHistoryTable(): void
    {
        $rows = [];
        foreach (array_slice($this->downloads->findAll(), 0, self::HISTORY_LIMIT) as $record) {
            $rows[] = [
                'module_name' => $record->getModuleName(),
                'ref' => $this->refLabel($record->getRefType(), $record->getRefValue()),
                'source_url' => $record->getSourceUrl(),
                'status' => $record->getStatus(),
                'downloaded_at' => $record->getDownloadedAt(),
                'last_error' => $record->getLastError(),
            ];
        }

        SimpleTable::render(
            [
                ['key' => 'module_name', 'label' => _('Module')],
                ['key' => 'ref', 'label' => _('Ref')],
                ['key' => 'source_url', 'label' => _('Source')],
                ['key' => 'status', 'label' => _('Result')],
                ['key' => 'downloaded_at', 'label' => _('At')],
                ['key' => 'last_error', 'label' => _('Error')],
            ],
            $rows,
            [],
            null,
            [
                'title' => _('Recent Downloads'),
                'empty_message' => _('No download attempts yet.'),
            ]
        );
    }

    /**
     * @return array<string, string>|null module => upgrade label/state
     */
    private function upgradeIndex(): ?array
    {
        if ($this->upgradeResults === null) {
            return null;
        }
        $map = [];
        foreach ($this->upgradeResults as $result) {
            $name = (string) ($result['module_name'] ?? '');
            if ($name === '') {
                continue;
            }
            $state = (string) ($result['state'] ?? '');
            if ($state === 'error') {
                $map[$name] = _('check failed');
            } elseif ($state === 'not_checkable') {
                $map[$name] = '—';
            } elseif ($state === 'installed_ref_unknown') {
                $map[$name] = '—';
            } elseif (!empty($result['upgrade_available'])) {
                $map[$name] = _('Yes');
            } else {
                $map[$name] = _('No');
            }
        }

        return $map;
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