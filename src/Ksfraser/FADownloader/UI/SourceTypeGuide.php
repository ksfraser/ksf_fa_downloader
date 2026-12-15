<?php
/**
 * SourceTypeGuide — SRP renderer for the source type reference table.
 *
 * Renders a standalone FA-styled table describing each download source type
 * (github_user, github_search, generic_listing, direct_repo, zip_dir).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\UI
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\UI;

final class SourceTypeGuide
{
    /**
     * @var array<string, string> source type => description
     */
    private const GUIDES = [
        'github_user'    => 'Repos owned by a GitHub user/org. Pattern e.g. ksf_FA*.',
        'github_search'  => 'GitHub repository search. Pattern e.g. ksf_FA-*.',
        'generic_listing'=> 'Any JSON listing of module names.',
        'direct_repo'    => 'Single repo ZIP/git archive (pattern unused).',
        'zip_dir'        => 'Web directory serving <module>.zip files (pattern lists exact names).',
    ];

    /**
     * @return void
     */
    public function render(): void
    {
        echo '<h3>' . _('Source Type Guide') . '</h3>';
        echo '<table class="tablestyle" cellpadding="2" cellspacing="0">';
        echo '<tr class="tableheader"><th>' . _('Source Type') . '</th><th>' . _('Description') . '</th></tr>';

        $color = 0;
        foreach (self::GUIDES as $type => $desc) {
            echo $color === 0 ? '<tr class="oddrow">' : '<tr class="evenrow">';
            $color = 1 - $color;
            echo '<td>' . $type . '</td>';
            echo '<td><em>' . _($desc) . '</em></td>';
            echo '</tr>';
        }

        echo '</table>';
    }
}
