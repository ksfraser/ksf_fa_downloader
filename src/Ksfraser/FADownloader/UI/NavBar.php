<?php
/**
 * NavBar — cross-view navigation for ksf_fa_downloader pages.
 *
 * Renders a simple tab-style navigation bar linking the three module views
 * (targets / search / history) so each screen refers to the others.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\UI
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\UI;

final class NavBar
{
    /**
     * @param string $currentView  One of 'targets', 'search', 'history'
     * @param string $selfUrl      Page URL (defaults to $_SERVER['PHP_SELF'])
     * @return void
     */
    public static function render(string $currentView, string $selfUrl = ''): void
    {
        if ($selfUrl === '') {
            $selfUrl = $_SERVER['PHP_SELF'] ?? '';
        }

        $items = [
            'targets' => _('Download Targets'),
            'search'  => _('Search Modules'),
            'history' => _('Module Status'),
        ];

        echo '<div class="tabs">';
        foreach ($items as $view => $label) {
            $active = $currentView === $view;
            $class = $active ? 'selected' : 'menu_tab';
            echo '<a class="' . $class . '" href="' . htmlspecialchars($selfUrl, ENT_QUOTES)
                . '?view=' . $view . '"';
            if ($active) {
                echo ' accesskey="' . substr($view, 0, 1) . '"';
            }
            echo '><u>' . substr($label, 0, 1) . '</u>' . substr($label, 1) . '</a>';
        }
        echo '</div>' . "\n";
    }
}
