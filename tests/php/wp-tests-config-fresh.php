<?php
/**
 * For fresh-activation.php: the same database, with tables of its own, so
 * nothing the main test run did with the plugin is already there.
 *
 * @package Podgagement
 */

require __DIR__ . '/wp-tests-config.php';

$table_prefix = 'podgagement_fresh_';
