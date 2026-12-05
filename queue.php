<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Helpers for vtc_comm_queue() (in api.php): checking what a plugin passes in.
 */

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
