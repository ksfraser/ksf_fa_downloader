<?php
/**
 * TargetsView — SRP renderer for the search-target administration page.
 *
 * Owns both the add/edit target form and the master summary table of existing
 * targets. Exposes postedAction() so the controller can interpret row actions
 * without being coupled to the table component in use.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\UI
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\UI;

use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Repository\TargetRepository;

class TargetsView
{
    /** @var TargetRepository */
    private $targets;

    /** @var SearchTarget|null */
    private $editing;

    /** @var MasterTable */
    private $table;

    /**
     * @param TargetRepository $targets
     */
    public function __construct(TargetRepository $targets)
    {
        $this->targets = $targets;
        $this->editing = null;
        $this->table = $this->buildTable();
    }

    /**
     * Target currently being edited, if any.
     *
     * @return SearchTarget|null
     */
    public function editingTarget(): ?SearchTarget
    {
        return $this->editing;
    }

    /**
     * @param SearchTarget|null $target
     * @return void
     */
    public function setEditing(?SearchTarget $target): void
    {
        $this->editing = $target;
        // buildTable() re-queries and maps rows to arrays; raw SearchTarget
        // objects break the FA MasterSummaryTable row indexing.
        $this->table = $this->buildTable();
    }

    /**
     * Re-query the target table so row actions (delete) are reflected in the
     * next render.
     *
     * @return void
     */
    public function refresh(): void
    {
        $this->editing = null;
        $this->table = $this->buildTable();
    }

    /**
     * Interpret a POSTed edit_<id>/delete_<id> row action.
     *
     * @param array<string, mixed> $post
     * @return array{action: string, id: string}|null
     */
    public function postedAction(array $post): ?array
    {
        return $this->table->postedAction($post);
    }

    /**
     * @return void
     */
    public function render(): void
    {
        Form::heading('FA Module Download Targets');
        $this->renderEditor();
        $this->table->render();
    }

    /**
     * @return void
     */
    private function renderEditor(): void
    {
        $editing = $this->editing;

        Form::open();
        Form::hidden('view', 'targets');

        if ($editing !== null) {
            Form::heading(_('Edit Target'));
            Form::hidden('target_id', (string) $editing->getId());
        } else {
            Form::heading(_('Add Target'));
        }

        Form::textRow(
            _('Name'),
            'name',
            $editing !== null ? $editing->getName() : '',
            30,
            64
        );

        $sourceTypes = [];
        foreach (SearchTarget::SOURCE_TYPES as $type) {
            $sourceTypes[$type] = $type;
        }
        Form::selectRow(
            _('Source Type'),
            'source_type',
            $sourceTypes,
            $editing !== null ? $editing->getSourceType() : 'github_user',
            false
        );

        Form::textRow(
            _('Base URL'),
            'base_url',
            $editing !== null ? $editing->getBaseUrl() : '',
            60,
            512
        );

        Form::textRow(
            _('Search Pattern'),
            'search_pattern',
            $editing !== null ? $editing->getSearchPattern() : 'ksf_FA*',
            30,
            128
        );

        $authTypes = [];
        foreach (SearchTarget::AUTH_TYPES as $type) {
            $authTypes[$type] = $type;
        }
        Form::selectRow(
            _('Auth Type'),
            'auth_type',
            $authTypes,
            $editing !== null ? $editing->getAuthType() : 'none',
            false
        );

        Form::passwordRow(
            _('Auth Value (token / user:pass)'),
            'auth_value',
            $editing !== null && $editing->getAuthValue() !== '' ? '********' : '',
            40,
            512
        );

        Form::checkRow(_('Enabled'), 'enabled', $editing === null || $editing->isEnabled());
        Form::submit('save_target', $editing !== null ? _('Update Target') : _('Add Target'));
        Form::close();
    }

    /**
     * @return MasterTable
     */
    private function buildTable(): MasterTable
    {
        $rows = [];
        foreach ($this->targets->findAll() as $target) {
            $rows[] = [
                'id' => (string) $target->getId(),
                'name' => $target->getName(),
                'source_type' => $target->getSourceType(),
                'base_url' => $target->getBaseUrl(),
                'auth' => $target->getAuthType() === 'none'
                    ? 'none'
                    : $target->getAuthType() . ' (token set)',
                'enabled' => $target->isEnabled() ? _('Yes') : _('No'),
            ];
        }

        return new MasterTable(
            [
                ['key' => 'name', 'label' => _('Name')],
                ['key' => 'source_type', 'label' => _('Source Type')],
                ['key' => 'base_url', 'label' => _('Base URL')],
                ['key' => 'auth', 'label' => _('Auth')],
                ['key' => 'enabled', 'label' => _('Enabled')],
            ],
            $rows,
            ['edit' => true, 'delete' => true],
            [
                'record_id_field' => 'target_id',
                'row_id_field' => 'id',
                'record_id' => $this->editing !== null ? (string) $this->editing->getId() : '',
                'show_footer' => false,
                'title' => _('Search Targets'),
                'empty_message' => _('No search targets configured yet.'),
                'delete_confirm_message' => _('Delete this download target?'),
            ]
        );
    }
}