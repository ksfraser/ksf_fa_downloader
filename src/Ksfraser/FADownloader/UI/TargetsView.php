<?php
/**
 * TargetsView — SRP renderer for the search-target administration page.
 *
 * Owns both the add/edit target form and the master summary table of existing
 * targets. Edit/Delete are rendered as regular links (not form buttons) so
 * they do not trigger FA's Ajax interception and cause spinner hangs.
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
use Ksfraser\FADownloader\UI\SourceTypeGuide;
use Ksfraser\Frontaccounting\HTML\FormFooter;

class TargetsView
{
    /** @var TargetRepository */
    private $targets;

    /** @var SearchTarget|null */
    private $editing;

    /**
     * @param TargetRepository $targets
     */
    public function __construct(TargetRepository $targets)
    {
        $this->targets = $targets;
        $this->editing = null;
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
    }

    /**
     * Clear editing state (e.g. after a delete or save).
     *
     * @return void
     */
    public function refresh(): void
    {
        $this->editing = null;
    }

    /**
     * @return void
     */
    public function render(): void
    {
        // Summary table first, then the data-entry form (FA convention).
        Form::heading('FA Module Download Targets');
        NavBar::render('targets');
        $this->renderTable();
        $this->renderEditor();
    }

    /**
     * Render the master summary table of targets with Edit/Delete as links.
     *
     * Edit/Delete are regular <a> links (not form buttons) so they do not
     * trigger FA's JsHttpRequest Ajax interception and cause spinner hangs.
     *
     * @return void
     */
    private function renderTable(): void
    {
        $targets = $this->targets->findAll();

        echo '<h3>' . _('Search Targets') . '</h3>';
        if ($targets === []) {
            echo '<p><em>' . _('No search targets configured yet.') . '</em></p>';
            return;
        }

        echo '<table class="tablestyle" cellpadding="2" cellspacing="0">';
        echo '<tr class="tableheader">';
        echo '<th>' . _('Name') . '</th>';
        echo '<th>' . _('Source Type') . '</th>';
        echo '<th>' . _('Base URL') . '</th>';
        echo '<th>' . _('Search Pattern') . '</th>';
        echo '<th>' . _('Auth') . '</th>';
        echo '<th>' . _('Enabled') . '</th>';
        echo '<th>' . _('Actions') . '</th>';
        echo '</tr>';

        $color = 0;
        foreach ($targets as $target) {
            echo $color === 0 ? '<tr class="oddrow">' : '<tr class="evenrow">';
            $color = 1 - $color;

            echo '<td>' . $target->getName() . '</td>';
            echo '<td>' . $target->getSourceType() . '</td>';
            echo '<td>' . $target->getBaseUrl() . '</td>';
            echo '<td>' . $target->getSearchPattern() . '</td>';
            echo '<td>' . ($target->getAuthType() === 'none' ? 'none' : $target->getAuthType() . ' (' . _('token set') . ')') . '</td>';
            echo '<td>' . ($target->isEnabled() ? _('Yes') : _('No')) . '</td>';

            // Actions column — links, not form buttons (avoids Ajax interception)
            echo '<td>';
            echo '<a href="?view=targets&amp;edit_id=' . $target->getId() . '" class="menu_option">' . _('Edit') . '</a>';
            echo '&nbsp;';
            echo '<a href="?view=targets&amp;delete_id=' . $target->getId() . '" class="menu_option" onclick="return confirm(\'' . _('Delete this download target?') . '\');">' . _('Delete') . '</a>';
            echo '</td>';

            echo '</tr>';
        }

        echo '</table>';
    }

    /**
     * @return void
     */
    private function renderEditor(): void
    {
        $editing = $this->editing;

        // Source Type Guide as a standalone table (outside the form).
        (new SourceTypeGuide())->render();

        // Data-entry form: all fields in one table.
        Form::open();
        Form::hidden('view', 'targets');

        if ($editing !== null) {
            Form::heading(_('Edit Target'));
            Form::hidden('target_id', (string) $editing->getId());
        } else {
            Form::heading(_('Add Target'));
        }

        Form::startTable();

        Form::textRow(
            _('Name'),
            'name',
            $editing !== null ? $editing->getName() : '',
            30,
            64
        );

        $sourceType = $editing !== null ? $editing->getSourceType() : 'github_user';

        $sourceTypes = [];
        foreach (SearchTarget::SOURCE_TYPES as $type) {
            $sourceTypes[$type] = $type;
        }
        Form::selectRow(
            _('Source Type'),
            'source_type',
            $sourceTypes,
            $sourceType,
            false
        );

        $urlValue = $editing !== null ? $editing->getBaseUrl() : '';
        $urlDisabled = $sourceType === 'github_search';

        echo '<tr><td class="label">' . $this->urlLabel($sourceType) . '</td>';
        if ($urlDisabled) {
            echo '<td><em>' . _('Derived from Search Pattern') . '</em></td>';
        } else {
            echo '<td><input type="text" name="base_url" size="60" maxlength="512" value="' . htmlspecialchars($urlValue, ENT_QUOTES) . '"></td>';
        }
        echo '</tr>';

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

        Form::endTable();

        $footer = new FormFooter(
            'save_target',
            'cancel',
            $editing !== null ? _('Update Target') : _('Add Target'),
            _('Cancel'),
            false
        );
        $footer->render();
        Form::close();

        // Pre-fill Base URL when Source Type changes.
        echo '<script type="text/javascript">';
        echo 'document.addEventListener("DOMContentLoaded", function() {';
        echo '  var sel = document.querySelector("select[name=\'source_type\']");';
        echo '  var fld = document.querySelector("input[name=\'base_url\']");';
        echo '  if (!sel || !fld) return;';
        echo '  var defaults = {';
        echo '    github_user: "https://api.github.com/users/",';
        echo '    github_search: "https://api.github.com/search/repositories?q=",';
        echo '    generic_listing: "",';
        echo '    direct_repo: "",';
        echo '    zip_dir: ""';
        echo '  };';
        echo '  sel.addEventListener("change", function() {';
        echo '    var v = sel.value;';
        echo '    if (defaults[v] !== undefined && fld.value === "") {';
        echo '      fld.value = defaults[v];';
        echo '    }';
        echo '  });';
        echo '  // Pre-fill on load if empty and a type is already selected.';
        echo '  if (sel.value && defaults[sel.value] !== undefined && fld.value === "") {';
        echo '    fld.value = defaults[sel.value];';
        echo '  }';
        echo '});';
        echo '</script>';

        // --- ZIP file upload (local install, WordPress-style) ---
        echo '<h3>' . _('Install from ZIP File') . '</h3>';
        Form::open('', 'POST', true);
        Form::hidden('view', 'targets');
        Form::hidden('save_zip', '1');
        Form::startTable();
        Form::textRow(
            _('Module Name'),
            'zip_module_name',
            '',
            30,
            128
        );
        Form::fileRow(_('ZIP Archive'), 'zip_file');
        Form::endTable();
        $zipFooter = new FormFooter(
            'install_zip',
            'cancel_zip',
            _('Install ZIP'),
            _('Cancel'),
            false
        );
        $zipFooter->render();
        Form::close();
    }

    /**
     * Return the URL/slug field label based on source type.
     *
     * github_user → "User (slug)" — just the owner name, not a full URL
     * github_search → greyed out (query comes from Search Pattern)
     * everything else → "Location (URL)"
     *
     * @param string $sourceType
     * @return string
     */
    private function urlLabel(string $sourceType): string
    {
        static $labels = null;
        if ($labels === null) {
            $labels = [
                'github_user'    => _('User (slug)'),
                'github_search'  => _('URL (unused)'),
                'default'        => _('Location (URL)'),
            ];
        }

        return $labels[$sourceType] ?? $labels['default'];
    }
}
