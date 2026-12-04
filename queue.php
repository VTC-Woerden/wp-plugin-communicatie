<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The function other plugins call to send a message, and the calculation of when it goes out.
 *
 * Example, in another plugin:
 *
 *   if (function_exists('vtc_comm_queue')) {
 *       vtc_comm_queue('bardienst', array('team:' . $team_id), array(
 *           'inhoud' => $text,
 *           'datum'  => $date,
 *       ), 'taken');
 *   }
 */

/*
 * Queues a message. It is sent at the next send moment (see vtc_comm_next_send_time).
 *
 * $template_key = the key of a template made in the admin, for example 'bardienst'
 * $recipients   = one entity or a list of entities, for example 'team:123' or array('team:123', 'team:130')
 * $data         = the values for the template: array('inhoud' => 'plain text', 'datum' => '...', ...)
 *                 Only text and numbers, no lists.
 * $source       = name of the calling plugin, for example 'taken'. Shown in the admin.
 *
 * Returns the id of the message, or a WP_Error when the input is wrong.
 *
 * Whether the template and the addresses exist is NOT checked here, but when the message is sent.
 * So a template can still be made or fixed before 08:00.
 */
function vtc_comm_queue($template_key, $recipients, $data = array(), $source = '') {
	$template_key = sanitize_key($template_key);

	if ($template_key == '') {
		return new WP_Error('vtc_comm_template', 'Geen template opgegeven.');
	}

	$recipients = vtc_comm_clean_recipients($recipients);
	if (is_wp_error($recipients)) {
		return $recipients;
	}

	$data = vtc_comm_clean_data($data);
	if (is_wp_error($data)) {
		return $data;
	}

	$id = vtc_comm_insert_message(array(
		'template_key' => $template_key,
		'recipients' => $recipients,
		'data' => $data,
		'source' => sanitize_key($source),
		'send_after' => vtc_comm_next_send_time(),
	));

	if (!$id) {
		return new WP_Error('vtc_comm_database', 'Het bericht kon niet worden opgeslagen.');
	}

	return $id;
}

/*
 * Checks the recipients and returns them as a clean list like array('team:123', 'team:130'),
 * without doubles. Returns a WP_Error when one of them is not in the form 'type:id'.
 */
function vtc_comm_clean_recipients($recipients) {
	// One recipient may also be given as text instead of a list
	if (!is_array($recipients)) {
		$recipients = array($recipients);
	}

	$clean = array();
	foreach ($recipients as $recipient) {
		$entity = vtc_comm_parse_entity($recipient);

		if (!$entity) {
			return new WP_Error('vtc_comm_recipient', 'Onbekende ontvanger: ' . (is_scalar($recipient) ? $recipient : gettype($recipient)));
		}

		$clean[] = $entity['type'] . ':' . $entity['id'];
	}

	if (empty($clean)) {
		return new WP_Error('vtc_comm_recipient', 'Geen ontvangers opgegeven.');
	}

	return array_values(array_unique($clean));
}

/*
 * Checks the data for the template. Keys become simple names (letters, numbers, _ and -),
 * values become text. Returns a WP_Error when a value is a list or an object.
 */
function vtc_comm_clean_data($data) {
	if (!is_array($data)) {
		return new WP_Error('vtc_comm_data', 'De gegevens moeten een array zijn.');
	}

	$clean = array();
	foreach ($data as $key => $value) {
		$key = sanitize_key($key);

		if ($key == '') {
			continue;
		}

		if (is_array($value) || is_object($value)) {
			return new WP_Error('vtc_comm_data', 'De waarde van "' . $key . '" moet tekst of een getal zijn.');
		}

		$clean[$key] = (string) $value;
	}

	return $clean;
}

/*
 * The next send moment, as 'Y-m-d H:i:s' in the time zone of the site (Amsterdam).
 * Before 08:00 that is today 08:00, from 08:00 on it is tomorrow 08:00.
 *
 * $now is only for testing: a DateTime to use instead of the current time.
 */
function vtc_comm_next_send_time($now = null) {
	if (!$now) {
		$now = new DateTime('now', wp_timezone());
	}

	list($hour, $minute) = explode(':', VTC_COMM_SEND_TIME);

	$send = clone $now;
	$send->setTime(intval($hour), intval($minute), 0);

	if ($send <= $now) {
		$send->modify('+1 day');
	}

	return $send->format('Y-m-d H:i:s');
}
