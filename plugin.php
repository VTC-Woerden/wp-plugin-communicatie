<?php

/*
 * Plugin Name: VTC Communicatie
 * Description: Verstuurt berichten van andere VTC plugins naar groepen en personen, op een vast moment per dag. De functies voor andere plugins staan in api.php.
 * Version: 0.1.0
 */

// Stop when this file is opened directly instead of through WordPress
if (!defined('ABSPATH')) {
	exit;
}

// Raise this number when a database table changes.
// The plugin then updates the tables automatically (see vtc_comm_check_version).
define('VTC_COMM_DB_VERSION', '1.1');

// The permission needed for all Communicatie pages (see install.php)
define('VTC_COMM_CAPABILITY', 'vtc_manage_communication');

// The time of day (site time zone) when queued messages are sent
define('VTC_COMM_SEND_TIME', '08:00');

require_once(dirname(__FILE__) . '/clock.php');
require_once(dirname(__FILE__) . '/database.php');
require_once(dirname(__FILE__) . '/entities.php');
require_once(dirname(__FILE__) . '/channels.php');
require_once(dirname(__FILE__) . '/queue.php');
require_once(dirname(__FILE__) . '/api.php');
require_once(dirname(__FILE__) . '/templates.php');
require_once(dirname(__FILE__) . '/worker.php');
require_once(dirname(__FILE__) . '/cron.php');
require_once(dirname(__FILE__) . '/install.php');
require_once(dirname(__FILE__) . '/admin.php');
require_once(dirname(__FILE__) . '/admin-overview.php');
require_once(dirname(__FILE__) . '/admin-queue.php');
require_once(dirname(__FILE__) . '/admin-templates.php');
require_once(dirname(__FILE__) . '/admin-persons.php');
require_once(dirname(__FILE__) . '/admin-groups.php');
require_once(dirname(__FILE__) . '/admin-settings.php');

// Create the tables and the permission when the plugin is activated
register_activation_hook(__FILE__, 'vtc_comm_install');

// Stop the scheduled jobs when the plugin is deactivated (see cron.php)
register_deactivation_hook(__FILE__, 'vtc_comm_unschedule_events');

// Also run the install again after a plugin update that changed a table
add_action('plugins_loaded', 'vtc_comm_check_version');
