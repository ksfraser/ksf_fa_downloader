<?php
/**
 * MasterTable — CRUD master-summary table wrapper.
 *
 * Uses the shared HTML package (Ksfraser\Frontaccounting\HTML\MasterSummaryTable)
 * whenever it is available so the FA look and edit/delete+a11y semantics match
 * other KSF modules; falls back to the bundled SimpleTable renderer otherwise
 * (module must stay standalone — the shared package lives in ksf-fa-common).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\UI
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\UI;

final class MasterTable
{
    /** @var \Ksfraser\Frontaccounting\HTML\MasterSummaryTable|null */
    private $shared;

    /** @var array<int, array{key: string, label: string}> */
    private $columns;

    /** @var array<int, array<string, mixed>> */
    private $rows;

    /** @var array<string, bool> */
    private $rowActions;

    /** @var array<string, mixed> */
    private $options;

    /**
     * @param array<int, array{key: string, label: string}> $columns
     * @param array<int, array<string, mixed>>             $rows
     * @param array<string, bool>                          $rowActions
     * @param array<string, mixed>                         $options
     */
    public function __construct(array $columns, array $rows, array $rowActions = [], array $options = [])
    {
        $this->columns = $columns;
        $this->rows = $rows;
        $this->rowActions = $rowActions;
        $this->options = $options;

        if (class_exists('Ksfraser\Frontaccounting\HTML\MasterSummaryTable')) {
            $this->shared = new \Ksfraser\Frontaccounting\HTML\MasterSummaryTable(
                $columns,
                $rows,
                $rowActions,
                $options
            );
        }
    }

    /**
     * Rebuild against the latest rows (after a save/delete re-query).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return void
     */
    public function setRows(array $rows): void
    {
        $this->rows = $rows;
        if ($this->shared !== null) {
            $this->shared = new \Ksfraser\Frontaccounting\HTML\MasterSummaryTable(
                $this->columns,
                $rows,
                $this->rowActions,
                $this->options
            );
        }
    }

    /**
     * @return void
     */
    public function render(): void
    {
        if ($this->shared !== null) {
            $this->shared->render();

            return;
        }
        SimpleTable::render(
            $this->columns,
            $this->rows,
            [],
            $this->fallbackActions(),
            [
                'title' => $this->option('title', ''),
                'empty_message' => $this->option('empty_message', ''),
            ]
        );
    }

    /**
     * Detect a posted edit/delete row action (delegates to the shared table
     * when available so confirmation JS and semantics match).
     *
     * @param array<string, mixed> $post
     * @return array{action: string, id: string}|null
     */
    public function postedAction(array $post): ?array
    {
        if ($this->shared !== null) {
            return $this->shared->getPostedAction($post);
        }

        foreach ($post as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if (preg_match('/^(edit|delete)_(\d+)$/', $key, $m)) {
                return ['action' => $m[1], 'id' => $m[2]];
            }
        }

        return null;
    }

    /**
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    private function option(string $key, $default)
    {
        return $this->options[$key] ?? $default;
    }

    /**
     * @return callable|null
     */
    private function fallbackActions(): ?callable
    {
        $actions = [];
        if (!empty($this->rowActions['edit'])) {
            $actions[] = 'edit';
        }
        if (!empty($this->rowActions['delete'])) {
            $actions[] = 'delete';
        }
        if ($actions === []) {
            return null;
        }

        return function (array $row) use ($actions) {
            $id = (string) ($row[$this->option('row_id_field', 'id')] ?? '');
            $out = [];
            foreach ($actions as $action) {
                $out[] = [
                    'name' => $action . '_' . $id,
                    'value' => $id,
                    'label' => ucfirst($action),
                    'confirm' => $action === 'delete' ? 'Delete this record?' : '',
                ];
            }

            return $out;
        };
    }
}