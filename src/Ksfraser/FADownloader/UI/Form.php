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
     * @return void
     */
    public static function open(string $action = '', string $method = 'POST'): void
    {
        if (function_exists('start_form')) {
            start_form(false, $action !== '' ? $action : null, $method);

            return;
        }
        echo '<form method="' . htmlspecialchars($method, ENT_QUOTES)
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
     * @param string                    $label
     * @param string                    $name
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
        echo '<p><label>' . self::h($label) . '</label><select name="' . self::h($name) . '"'
            . ($submitOnChange ? ' onchange="this.form.submit()"' : '') . '>';
        foreach ($options as $id => $optionLabel) {
            $sel = (string) $id === (string) $selected ? ' selected' : '';
            echo '<option value="' . self::h((string) $id) . '"' . $sel . '>'
                . self::h((string) $optionLabel) . '</option>';
        }
        echo '</select></p>' . "\n";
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
        echo '<p><label><input type="checkbox" name="' . self::h($name) . '" value="1"'
            . ($checked ? ' checked' : '') . '> ' . self::h($label) . '</label></p>' . "\n";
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
            submit($name, $label, $echo, '', $class);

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