<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The clock of the plugin.
 *
 * Every place that means "now" (when a message is due, when it was sent, what is older than a year)
 * asks these functions instead of the real clock. Normally they give the real time. The tests in the
 * vtc-tests repo use the filter 'vtc_comm_now' to move the clock, for example to "Monday 08:00".
 *
 * Not through this clock, on purpose:
 * - the lock of the worker (it measures how long a run really takes)
 * - planning the WP-Cron event (WP-Cron works with the real time)
 */

// Now, as a DateTime in the time zone of the site
function vtc_comm_now() {
	$now = apply_filters('vtc_comm_now', new DateTime('now', wp_timezone()));

	// A copy, so a caller that changes it (modify, setTime) does not change the clock
	return clone $now;
}

/*
 * Now as a database value in site time, '2026-12-15 20:30:00'. The same as current_time('mysql').
 * $offset_seconds moves it: -7 * DAY_IN_SECONDS is a week ago.
 */
function vtc_comm_now_mysql($offset_seconds = 0) {
	return wp_date('Y-m-d H:i:s', vtc_comm_now()->getTimestamp() + $offset_seconds);
}
