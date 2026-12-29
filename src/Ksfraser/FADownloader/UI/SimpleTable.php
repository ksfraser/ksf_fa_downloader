<?php
/**
 * SimpleTable — lightweight FA-styled table (bundled fallback / transaction rows).
 *
 * Used for search results and history (read-mostly rows with custom action
 * buttons) where the shared MasterSummaryTable's edit/delete CRUD semantics do
 * not fit. All values are escaped unless a formatter callback is provided.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\UI
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\UI;

final class SimpleTable
{
    /**
     * @param array<int, array{key: string, label: string}>        $columns
     * @param array<int, array<string, mixed>>                     $rows
     * @param array<string, callable>                              $formatters key => function($value, $row): string
     * @param callable|null                                        $rowActions function(array $row): array<int, array{name:string,value:string,label:string,confirm?:string}>
     * @param array<string, mixed>                                 $options title, empty_message
     * @return void
     */
    public static function render(
        array $columns,
        array $rows,
        array $formatters = [],
        ?callable $rowActions = null,
        array $options = []
    ): void {
        $title = (string) ($options['title'] ?? '');
        $emptyMessage = (string) ($options['empty_message'] ?? '');

        if ($title !== '') {
            echo '<h3>' . htmlspecialchars($title, ENT_QUOTES) . "</h3>\n";
        }

        echo "<table class=\"tablestyle\">\n";
        echo "<tr class=\"tableheader\">\n";
        foreach ($columns as $column) {
            echo '<th>' . htmlspecialchars((string) ($column['label'] ?? ''), ENT_QUOTES) . "</th>\n";
        }
        if ($rowActions !== null) {
            echo '<th>' . htmlspecialchars('Actions', ENT_QUOTES) . "</th>\n";
        }
        echo "</tr>\n";

        $color = 0;
        foreach ($rows as $row) {
            echo $color === 0 ? "<tr class=\"oddrow\">\n" : "<tr class=\"evenrow\">\n";
            $color = 1 - $color;

            foreach ($columns as $column) {
                $key = (string) ($column['key'] ?? '');
                $value = isset($row[$key]) ? (string) $row[$key] : '';
                if (isset($formatters[$key])) {
                    $value = (string) call_user_func($formatters[$key], $value, $row);
                }
                $raw = isset($column['raw']) && $column['raw'] === true;
                echo '<td>' . ($raw ? $value : htmlspecialchars($value, ENT_QUOTES)) . "</td>\n";
            }

            if ($rowActions !== null) {
                echo "<td>\n";
                foreach (call_user_func($rowActions, $row) as $action) {
                    echo self::actionButton($action);
                }
                echo "</td>\n";
            }

            echo "</tr>\n";
        }

        if ($rows === [] && $emptyMessage !== '') {
            $span = count($columns) + ($rowActions !== null ? 1 : 0);
            echo '<tr><td colspan="' . $span . '"><em>'
                . htmlspecialchars($emptyMessage, ENT_QUOTES) . "</em></td></tr>\n";
        }

        echo "</table>\n";
    }

    /**
     * @param array{name:string,value:string,label:string,confirm?:string} $action
     * @return string
     */
    private static function actionButton(array $action): string
    {
        $name = htmlspecialchars((string) ($action['name'] ?? ''), ENT_QUOTES);
        $value = htmlspecialchars((string) ($action['value'] ?? ''), ENT_QUOTES);
        $label = htmlspecialchars((string) ($action['label'] ?? ''), ENT_QUOTES);

        $extra = '';
        if (isset($action['confirm']) && $action['confirm'] !== '') {
            $msg = htmlspecialchars((string) $action['confirm'], ENT_QUOTES);
            $extra = ' onclick="return confirm(\'' . str_replace("'", "\\'", (string) $action['confirm']) . '\');"';
        }

        return '<button class="inputsubmit" type="submit" formnovalidate name="' . $name
            . '" id="' . $name . '" value="' . $value . '"' . $extra
            . '><span>' . $label . '</span></button> ';
    }
}