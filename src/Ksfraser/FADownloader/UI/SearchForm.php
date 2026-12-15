<?php
/**
 * SearchForm — SRP renderer for the search target + filter form.
 *
 * Owns the entire search form markup: target selector, filter field, and
 * search submit button, all inside a single FA-styled table with the button
 * centred below the fields.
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

    /** @var string|null URL value for the selected target (from first enabled target) */
    private $url;

    /** @var string|null source type of the selected target */
    private $sourceType;

    /**
     * @param TargetRepository $targets
     * @param int              $targetId  Currently selected target id
     * @param string           $filter    Current filter text
     * @param string|null      $url       URL/slug value for the selected target
     * @param string|null      $sourceType source type of the selected target
     */
    public function __construct(TargetRepository $targets, int $targetId = 0, string $filter = '', ?string $url = null, ?string $sourceType = null)
    {
        $this->targets = $targets;
        $this->targetId = $targetId;
        $this->filter = $filter;
        $this->url = $url;
        $this->sourceType = $sourceType;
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
     * @param string|null $url
     * @return void
     */
    public function setUrl(?string $url): void
    {
        $this->url = $url;
    }

    /**
     * @param string|null $sourceType
     * @return void
     */
    public function setSourceType(?string $sourceType): void
    {
        $this->sourceType = $sourceType;
    }

    /**
     * Return the URL field label based on source type.
     *
     * @param string|null $sourceType
     * @return string
     */
    private function urlLabel(?string $sourceType): string
    {
        if ($sourceType === 'github_user') {
            return _('User (slug)');
        }
        if ($sourceType === 'github_search') {
            return _('Query (in Search Pattern)');
        }

        return _('Location (URL)');
    }

    /**
     * Whether the URL field should be rendered as a greyed cell (no input).
     *
     * github_search derives its query from Search Pattern, so the URL field
     * is unused.
     *
     * @param string|null $sourceType
     * @return bool
     */
    private function urlFieldDisabled(?string $sourceType): bool
    {
        return $sourceType === 'github_search';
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

        $urlValue = $this->url ?? '';
        $urlDisabled = $this->urlFieldDisabled($this->sourceType);

        echo '<tr><td class="label">' . $this->urlLabel($this->sourceType) . '</td>';
        if ($urlDisabled) {
            echo '<td><em>' . _('Derived from Search Pattern') . '</em></td>';
        } else {
            echo '<td><input type="text" name="url" size="60" maxlength="512" value="' . htmlspecialchars($urlValue, ENT_QUOTES) . '"></td>';
        }
        echo '</tr>';

        Form::textRow(_('Filter (optional)'), 'filter', $this->filter, 40, 128);

        // Centre the search button below the fields.
        echo '<tr><td colspan="2" style="text-align:center;">';
        Form::submit('search', _('Search'), '');
        echo '</td></tr>';

        Form::endTable();
        Form::close();
    }
}
