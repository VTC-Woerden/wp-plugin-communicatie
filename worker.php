<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The worker: runs every 5 minutes (see cron.php) and does the actual sending.
 *
 * 1. Messages whose send moment (08:00) has passed are turned into emails:
 *    one per address, with the template filled in.
 * 2. Emails that are due are sent: new ones, and failed ones whose next attempt has come.
 *    A failed email is tried again after 5 minutes, then after 15 minutes. After 3 attempts it is 'failed'.
 */

// At most this many emails per run. The rest simply goes 5 minutes later.
define('VTC_COMM_BATCH_SIZE', 100);

// After 3 failed attempts an email gets the status 'failed'
define('VTC_COMM_MAX_ATTEMPTS', 3);

/*
 * Stop starting new work after this many seconds. Hosting (TransIP) stops a PHP request after
 * about 30 seconds; what is left simply goes in the next run, 5 minutes later.
 */
define('VTC_COMM_TIME_LIMIT', 20);

/*
 * Minutes to wait before the next attempt, after attempt 1 and attempt 2 failed.
 */
function vtc_comm_retry_minutes($attempts) {
	$waits = array(1 => 5, 2 => 15);

	return isset($waits[$attempts]) ? $waits[$attempts] : 60;
}

/*
 * Runs the worker once.
 * $force = true: send everything now, also messages for a later 08:00 and retries that are not due yet.
 *          Used by the "Nu verwerken" button.
 *
 * Returns what happened: array('messages' => .., 'sent' => .., 'failed' => .., 'busy' => true/false,
 * 'more' => true when it stopped because of the time limit and there is still something to send)
 */
function vtc_comm_run_worker($force = false) {
	$result = array('messages' => 0, 'sent' => 0, 'failed' => 0, 'busy' => false, 'more' => false);

	// Two runs at the same time would send emails twice
	if (!vtc_comm_lock()) {
		$result['busy'] = true;
		return $result;
	}

	$stop_at = microtime(true) + VTC_COMM_TIME_LIMIT;

	foreach (vtc_comm_get_due_messages($force) as $message) {
		if (microtime(true) > $stop_at) {
			$result['more'] = true;
			break;
		}

		vtc_comm_process_message($message);
		$result['messages']++;
	}

	foreach (vtc_comm_get_due_deliveries(VTC_COMM_BATCH_SIZE, $force) as $delivery) {
		if (microtime(true) > $stop_at) {
			$result['more'] = true;
			break;
		}

		if (vtc_comm_send_delivery($delivery)) {
			$result['sent']++;
		} else {
			$result['failed']++;
		}
	}

	vtc_comm_unlock();

	return $result;
}

/*
 * Turns one message into emails: one delivery row per address.
 * The template and the addresses are read now, so changes made before 08:00 are used.
 *
 * Safe to run twice for the same message: addresses that already have an email for this message
 * are skipped. That matters when a run crashed halfway (the message is then still 'queued'),
 * and for "Opnieuw proberen" after some recipients were missing.
 */
function vtc_comm_process_message($message) {
	$template = vtc_comm_get_template_by_key($message->template_key);

	if (!$template) {
		vtc_comm_set_message_status($message->id, 'error', 'Template "' . $message->template_key . '" bestaat niet.');
		return;
	}

	$problems = array();
	$done = vtc_comm_get_message_delivery_keys($message->id); // channel + address that already have this message

	foreach ($message->recipients as $recipient) {
		$entity = vtc_comm_parse_entity($recipient);

		if (!$entity) {
			$problems[] = 'Onbekende ontvanger ' . $recipient . '.';
			continue;
		}

		// A group gives the addresses of all its members. 'team:14' gives the group linked to team 14.
		$resolved = vtc_comm_resolve_entity($entity['type'], $entity['id']);

		if ($resolved['problem'] != '') {
			$problems[] = $resolved['problem'];
		}

		foreach ($resolved['recipients'] as $address) {
			$unique = $address->channel . ':' . $address->address;

			if (isset($done[$unique])) {
				continue;
			}

			$email = vtc_comm_render($template, $message->data, array(
				'naam' => $address->name,
				'email' => $address->address,
				'groep' => $resolved['groep'],
				'team' => $resolved['team'],
			));

			$saved = vtc_comm_insert_delivery(array(
				'message_id' => $message->id,
				'entity_type' => $resolved['entity_type'],
				'entity_id' => $resolved['entity_id'],
				'channel' => $address->channel,
				'address' => $address->address,
				'name' => $address->name,
				'subject' => $email['subject'],
				'body' => $email['body'],
			));

			if ($saved) {
				$done[$unique] = true;
			} else {
				$problems[] = 'De e-mail aan ' . $address->address . ' kon niet worden opgeslagen.';
			}
		}
	}

	$error = empty($problems) ? null : implode(' ', $problems);

	// Nobody got it: that is an error. Some got it: processed, with a note about the others.
	$status = count($done) == 0 ? 'error' : 'processed';

	vtc_comm_set_message_status($message->id, $status, $error);
}

/*
 * Sends one email and saves the result. Returns true when it was sent.
 */
function vtc_comm_send_delivery($delivery) {
	$result = vtc_comm_send($delivery->channel, $delivery->address, $delivery->name, $delivery->subject, $delivery->body);
	$attempts = intval($delivery->attempts) + 1;

	if ($result === true) {
		vtc_comm_update_delivery($delivery->id, array(
			'status' => 'sent',
			'attempts' => $attempts,
			'sent_at' => current_time('mysql'),
			'next_attempt_at' => null,
			'last_error' => null,
		));
		return true;
	}

	$error = is_wp_error($result) ? $result->get_error_message() : 'Onbekende fout';

	if ($attempts >= VTC_COMM_MAX_ATTEMPTS) {
		vtc_comm_update_delivery($delivery->id, array(
			'status' => 'failed',
			'attempts' => $attempts,
			'next_attempt_at' => null,
			'last_error' => $error,
		));
	} else {
		vtc_comm_update_delivery($delivery->id, array(
			'status' => 'retry',
			'attempts' => $attempts,
			'next_attempt_at' => wp_date('Y-m-d H:i:s', time() + vtc_comm_retry_minutes($attempts) * MINUTE_IN_SECONDS),
			'last_error' => $error,
		));
	}

	return false;
}

/*
 * ------------------------------------------------------------
 * Lock, so the worker never runs twice at the same time
 * ------------------------------------------------------------
 */

/*
 * Takes the lock. Returns false when another run has it.
 * add_option() only works when the option does not exist yet, so only one run can get it.
 * When a run crashed, its lock is ignored after 10 minutes.
 */
function vtc_comm_lock() {
	if (add_option('vtc_comm_lock', time() + 10 * MINUTE_IN_SECONDS, '', 'no')) {
		return true;
	}

	$expires = intval(get_option('vtc_comm_lock'));

	if ($expires < time()) {
		delete_option('vtc_comm_lock');
		return add_option('vtc_comm_lock', time() + 10 * MINUTE_IN_SECONDS, '', 'no');
	}

	return false;
}

function vtc_comm_unlock() {
	delete_option('vtc_comm_lock');
}

/*
 * ------------------------------------------------------------
 * Cleaning up
 * ------------------------------------------------------------
 */

// Runs once a day: messages and emails are kept for one year
function vtc_comm_run_cleanup() {
	vtc_comm_delete_old(365);
}
