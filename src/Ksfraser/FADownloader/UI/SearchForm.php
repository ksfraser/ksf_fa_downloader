<?php
/**
 * SearchForm — SRP renderer for the search target + filter form.
 *
 * Owns the entire search form markup: target selector, filter field, and
 * search submit button, all inside a single FA-styled table with the button
 * centred below the fields.
 *
 * The URL/source fields belong on the Targets config page, not here — the
 * Search page uses the stored target's base_url/slug when calling the source.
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

final class SearchForm
{
    /** @var TargetRepository */
    private $targets;

    /** @var int */
    private $targetId;

    /** @var string */
    private $filter;

    /**
     * @param TargetRepository $targets
     * @param int              $targetId  Currently selected target id
     * @param string           $filter    Current filter text
     */
    public function __construct(TargetRepository $targets, int $targetId = 0, string $filter = '')
    {
        $this->targets = $targets;
        $this->targetId = $targetId;
        $this->filter = $filter;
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
     * @return void
     */
    public function render(): void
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
        Form::startTable();

        Form::selectRow(_('Target'), 'target_id', $options, $selected, true);
        Form::textRow(_('Filter (optional)'), 'filter', $this->filter, 40, 128);

        // Centre the search button below the fields.
        echo '<tr><td colspan="2" style="text-align:center;">';
        Form::submit('search', _('Search'), '');
        echo '</td></tr>';

        Form::endTable();
        Form::close();
    }
}
