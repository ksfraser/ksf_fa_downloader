<?php
/**
 * Form — FA-aware form control renderer (SRP component).
 *
 * Delegates to FrontAccounting's `start_form`/`end_form`/`text_row`/... when
 * present so pages keep the native FA look, with a small escaped fallback for
 * standalone use and tests. No markup is built in view logic; views call these
 * methods only.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\UI
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\UI;

final class Form
{
    /**
     * @param string $action
     * @param string $method
     * @param bool   $multi  multipart/form-data (for file uploads)
     * @return void
     */
    public static function open(string $action = '', string $method = 'POST', bool $multi = false): void
    {
        if (function_exists('start_form')) {
            // FA 2.4 start_form signature: ($multi=false, $dummy=false, $action="", $name="").
            // Pass an explicit action URL so FA emits action='...' not action='POST'.
            $formAction = $action !== '' ? $action : ($_SERVER['PHP_SELF'] ?? '');
            start_form($multi, false, $formAction);

            return;
        }
        echo '<form method="' . htmlspecialchars($method, ENT_QUOTES)
            . '" enctype="' . ($multi ? 'multipart/form-data' : 'application/x-www-form-urlencoded')
            . '" action="' . htmlspecialchars($action, ENT_QUOTES) . '">' . "\n";
    }

    /**
     * @return void
     */
    public static function close(): void
    {
        if (function_exists('end_form')) {
            end_form();

            return;
        }
        echo "</form>\n";
    }

    /**
     * Open a table for form rows (delegates to FA's start_table()).
     *
     * @return void
     */
    public static function startTable(): void
    {
        if (function_exists('start_table')) {
            $tableClass = defined('TABLESTYLE') ? TABLESTYLE : 0;
            start_table($tableClass);

            return;
        }
        echo "<table class='tablestyle' cellpadding='2' cellspacing='0'>\n";
    }

    /**
     * Close a table opened by startTable().
     *
     * @return void
     */
    public static function endTable(): void
    {
        if (function_exists('end_table')) {
            end_table();

            return;
        }
        echo "</table>\n";
    }

    /**
     * @param string $label
     * @param string $name
     * @param string $value
     * @param int    $size
     * @param int    $max
     * @return void
     */
    public static function textRow(string $label, string $name, string $value = '', int $size = 40, int $max = 512): void
    {
        if (function_exists('text_row')) {
            text_row($label, $name, $value, $size, $max);

            return;
        }
        echo '<p><label>' . self::h($label) . '</label>'
            . '<input type="text" name="' . self::h($name) . '" value="' . self::h($value)
            . '" size="' . $size . '" maxlength="' . $max . '"></p>' . "\n";
    }

    /**
     * @param string $label
     * @param string $name
     * @param string $value
     * @param int    $size
     * @param int    $max
     * @return void
     */
    public static function passwordRow(string $label, string $name, string $value = '', int $size = 40, int $max = 512): void
    {
        if (function_exists('password_row')) {
            password_row($label, $name, $value, $size, $max);

            return;
        }
        echo '<p><label>' . self::h($label) . '</label>'
            . '<input type="password" name="' . self::h($name) . '" value="' . self::h($value)
            . '" size="' . $size . '" maxlength="' . $max . '"></p>' . "\n";
    }

    /**
     * @param string $label
     * @param string $name
     * @return void
     */
    public static function fileRow(string $label, string $name): void
    {
        if (function_exists('file_row')) {
            file_row($label, $name);

            return;
        }
        echo '<tr><td class="label">' . self::h($label) . '</td>'
            . '<td><input type="file" name="' . self::h($name) . '"></td></tr>' . "\n";
    }

    /**
     * @param string                    $label
     * @param string $name
     * @param array<int|string, string> $options id => label
     * @param string                    $selected
     * @param bool                      $submitOnChange
     * @return void
     */
    public static function selectRow(string $label, string $name, array $options, string $selected = '', bool $submitOnChange = false): void
    {
        if (function_exists('select_row')) {
            $arrayOptions = [];
            foreach ($options as $id => $optionLabel) {
                $arrayOptions[(string) $id] = $optionLabel;
            }
            select_row($label, $name, $selected, $arrayOptions, null, (int) $submitOnChange);

            return;
        }
        echo '<tr><td class="label">' . self::h($label) . '</td>'
            . '<td><select name="' . self::h($name) . '"'
            . ($submitOnChange ? ' onchange="this.form.submit()"' : '') . '>';
        foreach ($options as $id => $optionLabel) {
            $sel = (string) $id === (string) $selected ? ' selected' : '';
            echo '<option value="' . self::h((string) $id) . '"' . $sel . '>'
                . self::h((string) $optionLabel) . '</option>';
        }
        echo '</select></td></tr>' . "\n";
    }

    /**
     * @param string $label
     * @param string $name
     * @param bool   $checked
     * @return void
     */
    public static function checkRow(string $label, string $name, bool $checked): void
    {
        if (function_exists('check_row')) {
            check_row($label, $name, $checked);

            return;
        }
        echo '<tr><td class="label"><label><input type="checkbox" name="' . self::h($name) . '" value="1"'
            . ($checked ? ' checked' : '') . '> ' . self::h($label) . '</label></td></tr>' . "\n";
    }

    /**
     * @param string $name
     * @param string $value
     * @return void
     */
    public static function hidden(string $name, string $value): void
    {
        if (function_exists('hidden')) {
            hidden($name, $value);

            return;
        }
        echo '<input type="hidden" name="' . self::h($name) . '" value="' . self::h($value) . '">' . "\n";
    }

    /**
     * @param string $name
     * @param string $label
     * @param string $class
     * @return void
     */
    public static function submit(string $name, string $label, string $class = 'ajaxsubmit'): void
    {
        if (function_exists('submit')) {
            $echo = true;
            // Empty string means no ajax aspect (regular full-page submit).
            $atype = $class === '' ? false : $class;
            submit($name, $label, $echo, '', $atype);

            return;
        }
        echo '<button class="button" type="submit" name="' . self::h($name) . '" id="' . self::h($name)
            . '"><span>' . self::h($label) . '</span></button>' . "\n";
    }

    /**
     * @param string $header
     * @return void
     */
    public static function heading(string $header): void
    {
        echo '<h3>' . self::h($header) . "</h3>\n";
    }

    /**
     * @param string $value
     * @return string
     */
    private static function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES);
    }
}
