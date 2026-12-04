<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The scheduled jobs (WP-Cron):
 * - vtc_comm_worker  every 5 minutes: sends what is due (see worker.php)
 * - vtc_comm_cleanup once a day: deletes messages and emails older than one year
 *
 * WP-Cron only runs when someone visits the site. On production a real cron job at TransIP
 * calls wp-cron.php every 5 minutes, and wp-config.php has define('DISABLE_WP_CRON', true).
 * See PLAN.md, chapter 8.
 */

// Adds the interval "every 5 minutes" to WordPress, it only knows hourly and daily by itself
function vtc_comm_cron_schedules($schedules) {
	$schedules['vtc_comm_five_minutes'] = array(
		'interval' => 5 * MINUTE_IN_SECONDS,
		'display' => 'Elke 5 minuten',
	);

	return $schedules;
}

add_filter('cron_schedules', 'vtc_comm_cron_schedules');

/*
 * Plans the two jobs when they are not planned yet.
 * Called on activation, and on every page load as a safety net (wp_next_scheduled is cheap).
 */
function vtc_comm_schedule_events() {
	if (!wp_next_scheduled('vtc_comm_worker')) {
		wp_schedule_event(time(), 'vtc_comm_five_minutes', 'vtc_comm_worker');
	}

	if (!wp_next_scheduled('vtc_comm_cleanup')) {
		// At night, so it never runs at the same time as the 08:00 sending
		$night = new DateTime('tomorrow 03:00', wp_timezone());
		wp_schedule_event($night->getTimestamp(), 'daily', 'vtc_comm_cleanup');
	}
}

add_action('init', 'vtc_comm_schedule_events');

// Removes the jobs when the plugin is deactivated
function vtc_comm_unschedule_events() {
	wp_clear_scheduled_hook('vtc_comm_worker');
	wp_clear_scheduled_hook('vtc_comm_cleanup');
}

// What the jobs do
function vtc_comm_cron_worker() {
	vtc_comm_run_worker(false);
}

add_action('vtc_comm_worker', 'vtc_comm_cron_worker');
add_action('vtc_comm_cleanup', 'vtc_comm_run_cleanup');
