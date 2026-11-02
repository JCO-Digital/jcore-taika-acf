<?php
/**
 * Runs when the plugin is deleted.
 *
 * The plugin stores no options, tables or meta of its own: field values
 * belong to ACF and the request ID meta to jcore-taika, so there is nothing
 * to remove.
 *
 * @package Jcore\TaikaAcf
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
