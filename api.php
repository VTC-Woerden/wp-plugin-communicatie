<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * ------------------------------------------------------------
 * The public functions for other plugins
 * ------------------------------------------------------------
 *
 * Only the functions in THIS file are meant for other plugins. They keep working the same way
 * in later versions. All other vtc_comm_ functions are internal and can change at any time.
 *
 * Check that the plugin is active (and new enough) before calling anything:
 *
 *   if (defined('VTC_COMM_API_VERSION') && VTC_COMM_API_VERSION >= 1) {
 *       vtc_comm_queue('bardienst', 'team:' . $team_id, array('inhoud' => $text), 'taken');
 *   }
 *
 * Recipients are written as 'type:id':
 *   'person:5' = one person
 *   'group:3'  = every person in group 3
 *   'team:14'  = the group linked to team 14 (a post of the 'teams' post type)
 *
 * Extending the plugin (also public):
 *   filter 'vtc_comm_channels'     = add a channel next to email (see channels.php)
 *   filter 'vtc_comm_entity_types' = add a recipient type (see entities.php)
 */

// Raised when a function is added to this file (2, 3, ...). Existing functions never change.
define('VTC_COMM_API_VERSION', 1);

/*
 * ------------------------------------------------------------
 * Sending
 * ------------------------------------------------------------
 */

/*
 * Queues a message. It is sent at the next send moment (see vtc_comm_next_send_time).
 *
 * Example:
 *   vtc_comm_queue('bardienst', 'team:14', array('inhoud' => $text, 'datum' => '12 december'), 'taken');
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
 * True when a template with this key exists, for example vtc_comm_template_exists('bardienst').
 * Handy to warn the admin of your plugin early: without the template nothing is sent.
 */
function vtc_comm_template_exists($template_key) {
	return (bool) vtc_comm_get_template_by_key(sanitize_key($template_key));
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

/*
 * ------------------------------------------------------------
 * Who can receive messages
 * ------------------------------------------------------------
 */

/*
 * All groups and persons, sorted by name: groups first, then persons. For a "send to" list.
 * Email addresses are not given out: other plugins only need the key.
 *
 * Returns a list of arrays like:
 *   array(
 *       'key'     => 'group:3',      // what you pass to vtc_comm_queue()
 *       'type'    => 'group',        // 'group' or 'person'
 *       'name'    => 'Heren 2',
 *       'team_id' => 15,             // the linked team, 0 when none (always 0 for a person)
 *       'count'   => 3,              // how many people with an email address get a message
 *   )
 */
function vtc_comm_get_recipients() {
	$list = array();

	foreach (vtc_comm_get_groups() as $group) {
		$list[] = array(
			'key' => 'group:' . $group->id,
			'type' => 'group',
			'name' => $group->name,
			'team_id' => intval($group->team_id),
			'count' => count(vtc_comm_get_group_recipients($group->id)),
		);
	}

	foreach (vtc_comm_get_persons() as $person) {
		$list[] = array(
			'key' => 'person:' . $person->id,
			'type' => 'person',
			'name' => $person->name,
			'team_id' => 0,
			'count' => $person->email ? 1 : 0,
		);
	}

	return $list;
}

/*
 * Who would get a message sent to this recipient right now, for example vtc_comm_check_recipient('team:14').
 * Use it to warn the admin of your plugin before the message is sent.
 *
 * Returns an array:
 *   array(
 *       'key'     => 'team:14',
 *       'name'    => 'Heren 1 coaches',   // the group or person that gets it ('' when it does not exist)
 *       'count'   => 3,                   // how many people get it
 *       'ok'      => true,                // false when nobody gets it
 *       'problem' => '',                  // why nobody gets it, for example 'Team Heren 2 is niet gekoppeld aan een groep.'
 *   )
 * Or a WP_Error when the key is not in the form 'type:id'.
 */
function vtc_comm_check_recipient($key) {
	$entity = vtc_comm_parse_entity($key);

	if (!$entity) {
		return new WP_Error('vtc_comm_recipient', 'Onbekende ontvanger: ' . (is_scalar($key) ? $key : gettype($key)));
	}

	$resolved = vtc_comm_resolve_entity($entity['type'], $entity['id']);
	$count = count($resolved['recipients']);

	return array(
		'key' => $entity['type'] . ':' . $entity['id'],
		'name' => $resolved['title'],
		'count' => $count,
		'ok' => $count > 0,
		'problem' => $resolved['problem'],
	);
}

/*
 * The teams that are linked to a group, as team_id => group name: array(14 => 'Heren 1 coaches').
 * A team that is not in this list gets nothing when you send to 'team:ID'.
 */
function vtc_comm_get_linked_teams() {
	$teams = array();

	foreach (vtc_comm_get_groups() as $group) {
		if ($group->team_id) {
			$teams[intval($group->team_id)] = $group->name;
		}
	}

	return $teams;
}
