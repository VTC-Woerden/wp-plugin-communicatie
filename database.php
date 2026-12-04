<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * All functions that read or write the database are in this file.
 * Other files never write SQL themselves, they call these functions.
 */

/*
 * The full name of one of our tables.
 * vtc_comm_table('addresses') gives for example 'wp_vtc_comm_addresses'.
 */
function vtc_comm_table($name) {
	global $wpdb;
	return $wpdb->prefix . 'vtc_comm_' . $name;
}

/*
 * ------------------------------------------------------------
 * Persons
 * ------------------------------------------------------------
 */

/*
 * All persons, sorted by name, each with its email address in ->email.
 * $search = only persons whose name or email contains this text ('' = all).
 */
function vtc_comm_get_persons($search = '') {
	global $wpdb;
	$persons = vtc_comm_table('persons');
	$addresses = vtc_comm_table('addresses');

	$sql = "SELECT p.*, a.address AS email
		FROM $persons p
		LEFT JOIN $addresses a ON a.entity_type = 'person' AND a.entity_id = p.id AND a.channel = 'email'";

	if ($search != '') {
		$like = '%' . $wpdb->esc_like($search) . '%';
		return $wpdb->get_results($wpdb->prepare("$sql WHERE p.name LIKE %s OR a.address LIKE %s ORDER BY p.name", $like, $like));
	}

	return $wpdb->get_results("$sql ORDER BY p.name");
}

// One person, or null
function vtc_comm_get_person($id) {
	global $wpdb;
	$table = vtc_comm_table('persons');

	return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
}

/*
 * Adds a new person ($id = 0) or changes the name of an existing one.
 * Returns the id, or a WP_Error.
 */
function vtc_comm_save_person($name, $id = 0) {
	global $wpdb;
	$table = vtc_comm_table('persons');

	if ($id > 0) {
		$result = $wpdb->update($table, array('name' => $name), array('id' => $id));
	} else {
		$result = $wpdb->insert($table, array('name' => $name, 'created_at' => current_time('mysql')));
		$id = $wpdb->insert_id;
	}

	if ($result === false) {
		return new WP_Error('database', 'Opslaan is niet gelukt: ' . $wpdb->last_error);
	}

	return $id;
}

// Deletes a person, with its addresses and its place in groups
function vtc_comm_delete_person($id) {
	global $wpdb;

	$wpdb->delete(vtc_comm_table('addresses'), array('entity_type' => 'person', 'entity_id' => $id));
	$wpdb->delete(vtc_comm_table('group_members'), array('person_id' => $id));
	$wpdb->delete(vtc_comm_table('persons'), array('id' => $id));
}

/*
 * ------------------------------------------------------------
 * Addresses of a person (one per channel)
 * ------------------------------------------------------------
 */

// The addresses of a person: array('email' => 'jan@example.nl', ...)
function vtc_comm_get_person_addresses($person_id) {
	global $wpdb;
	$table = vtc_comm_table('addresses');

	$rows = $wpdb->get_results($wpdb->prepare(
		"SELECT channel, address FROM $table WHERE entity_type = 'person' AND entity_id = %d",
		$person_id
	));

	$addresses = array();
	foreach ($rows as $row) {
		$addresses[$row->channel] = $row->address;
	}

	return $addresses;
}

/*
 * Sets the address of a person for one channel. An empty address removes it.
 * The address must already be checked (vtc_comm_validate_address).
 */
function vtc_comm_set_person_address($person_id, $channel, $address) {
	global $wpdb;
	$table = vtc_comm_table('addresses');

	$wpdb->delete($table, array('entity_type' => 'person', 'entity_id' => $person_id, 'channel' => $channel));

	if ($address == '') {
		return;
	}

	$wpdb->insert($table, array(
		'entity_type' => 'person',
		'entity_id' => $person_id,
		'channel' => $channel,
		'address' => $address,
		'name' => '',
		'created_at' => current_time('mysql'),
	));
}

/*
 * ------------------------------------------------------------
 * Groups
 * ------------------------------------------------------------
 */

// All groups, sorted by name, each with the number of members in ->members
function vtc_comm_get_groups() {
	global $wpdb;
	$groups = vtc_comm_table('groups');
	$members = vtc_comm_table('group_members');

	return $wpdb->get_results(
		"SELECT g.*, COUNT(m.person_id) AS members
		FROM $groups g
		LEFT JOIN $members m ON m.group_id = g.id
		GROUP BY g.id
		ORDER BY g.name"
	);
}

// One group, or null
function vtc_comm_get_group($id) {
	global $wpdb;
	$table = vtc_comm_table('groups');

	return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
}

// The group that is linked to a team (a post of the 'teams' post type), or null
function vtc_comm_get_group_by_team($team_id) {
	global $wpdb;
	$table = vtc_comm_table('groups');

	return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE team_id = %d", $team_id));
}

/*
 * Adds a new group ($id = 0) or changes an existing one.
 * $data has: name, team_id (0 = not linked to a team).
 * A team can only be linked to one group. Returns the id, or a WP_Error.
 */
function vtc_comm_save_group($data, $id = 0) {
	global $wpdb;
	$table = vtc_comm_table('groups');

	if ($data['team_id'] > 0) {
		$other = vtc_comm_get_group_by_team($data['team_id']);

		if ($other && intval($other->id) != $id) {
			return new WP_Error('team_taken', 'Dit team is al gekoppeld aan groep "' . $other->name . '".');
		}
	}

	$row = array(
		'name' => $data['name'],
		'team_id' => $data['team_id'] > 0 ? $data['team_id'] : null,
	);

	if ($id > 0) {
		$result = $wpdb->update($table, $row, array('id' => $id));
	} else {
		$row['created_at'] = current_time('mysql');
		$result = $wpdb->insert($table, $row);
		$id = $wpdb->insert_id;
	}

	if ($result === false) {
		return new WP_Error('database', 'Opslaan is niet gelukt: ' . $wpdb->last_error);
	}

	return $id;
}

// Deletes a group. The persons in it stay.
function vtc_comm_delete_group($id) {
	global $wpdb;

	$wpdb->delete(vtc_comm_table('group_members'), array('group_id' => $id));
	$wpdb->delete(vtc_comm_table('groups'), array('id' => $id));
}

/*
 * ------------------------------------------------------------
 * Group members
 * ------------------------------------------------------------
 */

// The ids of the persons in a group
function vtc_comm_get_group_member_ids($group_id) {
	global $wpdb;
	$table = vtc_comm_table('group_members');

	return array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT person_id FROM $table WHERE group_id = %d", $group_id)));
}

// The ids of the groups a person is in
function vtc_comm_get_person_group_ids($person_id) {
	global $wpdb;
	$table = vtc_comm_table('group_members');

	return array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT group_id FROM $table WHERE person_id = %d", $person_id)));
}

/*
 * The group names of every person, for the Personen list in one query.
 * Returns array: person_id => array('Bestuur', 'Heren 2')
 */
function vtc_comm_get_group_names_per_person() {
	global $wpdb;
	$groups = vtc_comm_table('groups');
	$members = vtc_comm_table('group_members');

	$rows = $wpdb->get_results("SELECT m.person_id, g.name FROM $members m JOIN $groups g ON g.id = m.group_id ORDER BY g.name");

	$names = array();
	foreach ($rows as $row) {
		$names[intval($row->person_id)][] = $row->name;
	}

	return $names;
}

// Makes these persons the members of the group (everyone else is removed from it)
function vtc_comm_set_group_members($group_id, $person_ids) {
	global $wpdb;
	$table = vtc_comm_table('group_members');

	$wpdb->delete($table, array('group_id' => $group_id));

	foreach (array_unique(array_map('intval', $person_ids)) as $person_id) {
		if ($person_id > 0) {
			$wpdb->insert($table, array('group_id' => $group_id, 'person_id' => $person_id));
		}
	}
}

// Puts a person in exactly these groups (and takes them out of all others)
function vtc_comm_set_person_groups($person_id, $group_ids) {
	global $wpdb;
	$table = vtc_comm_table('group_members');

	$wpdb->delete($table, array('person_id' => $person_id));

	foreach (array_unique(array_map('intval', $group_ids)) as $group_id) {
		if ($group_id > 0) {
			$wpdb->insert($table, array('group_id' => $group_id, 'person_id' => $person_id));
		}
	}
}

/*
 * ------------------------------------------------------------
 * Who receives a message
 * ------------------------------------------------------------
 */

/*
 * The addresses of all persons in a group: rows with ->name (of the person), ->channel and ->address.
 * A person without an address for a channel is simply not in the list.
 */
function vtc_comm_get_group_recipients($group_id) {
	global $wpdb;
	$members = vtc_comm_table('group_members');
	$persons = vtc_comm_table('persons');
	$addresses = vtc_comm_table('addresses');

	return $wpdb->get_results($wpdb->prepare(
		"SELECT p.name, a.channel, a.address
		FROM $members m
		JOIN $persons p ON p.id = m.person_id
		JOIN $addresses a ON a.entity_type = 'person' AND a.entity_id = p.id
		WHERE m.group_id = %d
		ORDER BY p.name",
		$group_id
	));
}

// The addresses of one person, in the same form as vtc_comm_get_group_recipients
function vtc_comm_get_person_recipients($person_id) {
	global $wpdb;
	$persons = vtc_comm_table('persons');
	$addresses = vtc_comm_table('addresses');

	return $wpdb->get_results($wpdb->prepare(
		"SELECT p.name, a.channel, a.address
		FROM $persons p
		JOIN $addresses a ON a.entity_type = 'person' AND a.entity_id = p.id
		WHERE p.id = %d",
		$person_id
	));
}

/*
 * ------------------------------------------------------------
 * Messages
 * ------------------------------------------------------------
 */

/*
 * Saves a new message with status 'queued'.
 * $data has: template_key, recipients (array), data (array), source, send_after. They must already be checked.
 * Returns the id, or 0 when saving failed.
 */
function vtc_comm_insert_message($data) {
	global $wpdb;

	$result = $wpdb->insert(vtc_comm_table('messages'), array(
		'template_key' => $data['template_key'],
		'recipients' => wp_json_encode($data['recipients']),
		'data' => wp_json_encode($data['data'], JSON_UNESCAPED_UNICODE),
		'source' => $data['source'],
		'status' => 'queued',
		'send_after' => $data['send_after'],
		'created_at' => current_time('mysql'),
	));

	return $result ? $wpdb->insert_id : 0;
}

/*
 * Turns the JSON columns of a message row into arrays:
 * $message->recipients becomes array('team:123', ...), $message->data becomes array('inhoud' => ..., ...).
 */
function vtc_comm_prepare_message($message) {
	if (!$message) {
		return null;
	}

	$recipients = json_decode($message->recipients, true);
	$data = json_decode($message->data, true);

	$message->recipients = is_array($recipients) ? $recipients : array();
	$message->data = is_array($data) ? $data : array();

	return $message;
}

// All messages that are still waiting to be sent, the first to go out at the top
function vtc_comm_get_queued_messages() {
	global $wpdb;
	$table = vtc_comm_table('messages');

	$rows = $wpdb->get_results("SELECT * FROM $table WHERE status = 'queued' ORDER BY send_after, id");

	return array_map('vtc_comm_prepare_message', $rows);
}

// One message, or null
function vtc_comm_get_message($id) {
	global $wpdb;
	$table = vtc_comm_table('messages');

	return vtc_comm_prepare_message($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id)));
}

/*
 * Deletes a message, but only while it is still waiting in the queue.
 * A message that was already sent stays, so the overview keeps showing what was sent.
 * Returns true when it was deleted.
 */
function vtc_comm_delete_queued_message($id) {
	global $wpdb;

	return (bool) $wpdb->delete(vtc_comm_table('messages'), array('id' => $id, 'status' => 'queued'));
}

/*
 * ------------------------------------------------------------
 * Templates
 * ------------------------------------------------------------
 */

// All templates, sorted by name
function vtc_comm_get_templates() {
	global $wpdb;
	$table = vtc_comm_table('templates');

	return $wpdb->get_results("SELECT * FROM $table ORDER BY name, template_key");
}

// One template by id, or null
function vtc_comm_get_template($id) {
	global $wpdb;
	$table = vtc_comm_table('templates');

	return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
}

// One template by its key (for example 'bardienst'), or null
function vtc_comm_get_template_by_key($key) {
	global $wpdb;
	$table = vtc_comm_table('templates');

	return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE template_key = %s", $key));
}

// All template keys that exist, as an array: key => true. Used to warn about messages with an unknown template.
function vtc_comm_get_template_keys() {
	global $wpdb;
	$table = vtc_comm_table('templates');

	$keys = $wpdb->get_col("SELECT template_key FROM $table");

	return array_fill_keys($keys, true);
}

/*
 * Adds a new template ($id = 0) or changes an existing one.
 * $data has: template_key, name, subject, body. They must already be checked.
 * The key of an existing template is never changed, because other plugins use it.
 * Returns the id, or a WP_Error.
 */
function vtc_comm_save_template($data, $id = 0) {
	global $wpdb;
	$table = vtc_comm_table('templates');

	$row = array(
		'name' => $data['name'],
		'subject' => $data['subject'],
		'body' => $data['body'],
		'updated_at' => current_time('mysql'),
	);

	if ($id > 0) {
		$result = $wpdb->update($table, $row, array('id' => $id));
	} else {
		if (vtc_comm_get_template_by_key($data['template_key'])) {
			return new WP_Error('duplicate', 'Er is al een template met deze sleutel.');
		}

		$row['template_key'] = $data['template_key'];
		$result = $wpdb->insert($table, $row);
		$id = $wpdb->insert_id;
	}

	if ($result === false) {
		return new WP_Error('database', 'Opslaan is niet gelukt: ' . $wpdb->last_error);
	}

	return $id;
}

function vtc_comm_delete_template($id) {
	global $wpdb;
	$wpdb->delete(vtc_comm_table('templates'), array('id' => $id));
}

/*
 * The data of the newest message that used this template, or null.
 * Used as example data in the preview, so you see what a real message looks like.
 */
function vtc_comm_get_latest_message_data($template_key) {
	global $wpdb;
	$table = vtc_comm_table('messages');

	$row = $wpdb->get_row($wpdb->prepare(
		"SELECT * FROM $table WHERE template_key = %s ORDER BY id DESC LIMIT 1",
		$template_key
	));

	$message = vtc_comm_prepare_message($row);

	return $message ? $message->data : null;
}

/*
 * ------------------------------------------------------------
 * Sending (used by the worker in worker.php)
 * ------------------------------------------------------------
 */

/*
 * The queued messages whose send moment has passed, oldest first.
 * $force = true: all queued messages, also the ones for a later moment (the "Nu verwerken" button).
 */
function vtc_comm_get_due_messages($force = false) {
	global $wpdb;
	$table = vtc_comm_table('messages');

	if ($force) {
		$rows = $wpdb->get_results("SELECT * FROM $table WHERE status = 'queued' ORDER BY send_after, id");
	} else {
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT * FROM $table WHERE status = 'queued' AND send_after <= %s ORDER BY send_after, id",
			current_time('mysql')
		));
	}

	return array_map('vtc_comm_prepare_message', $rows);
}

// Changes the status of a message, and its error text (null = no error)
function vtc_comm_set_message_status($id, $status, $error = null) {
	global $wpdb;

	$wpdb->update(vtc_comm_table('messages'), array('status' => $status, 'error' => $error), array('id' => $id));
}

/*
 * Saves one email to one address, with status 'queued'.
 * $data has: message_id, entity_type, entity_id, channel, address, name, subject, body.
 * Returns the id of the new row, or 0 when it could not be saved.
 */
function vtc_comm_insert_delivery($data) {
	global $wpdb;

	// The columns hold at most 255 characters. A longer text would make the whole insert fail.
	$data['name'] = mb_substr((string) $data['name'], 0, 255);
	$data['subject'] = mb_substr((string) $data['subject'], 0, 255);

	$data['status'] = 'queued';
	$data['attempts'] = 0;
	$data['created_at'] = current_time('mysql');

	if (!$wpdb->insert(vtc_comm_table('deliveries'), $data)) {
		return 0;
	}

	return intval($wpdb->insert_id);
}

/*
 * The channel + address of every email already made for a message, as keys: array('email:jan@vtc.nl' => true).
 * Used so a message that is processed again (after a crash, or "Opnieuw proberen") reaches nobody twice.
 */
function vtc_comm_get_message_delivery_keys($message_id) {
	global $wpdb;
	$table = vtc_comm_table('deliveries');

	$rows = $wpdb->get_results($wpdb->prepare("SELECT channel, address FROM $table WHERE message_id = %d", $message_id));

	$keys = array();
	foreach ($rows as $row) {
		$keys[$row->channel . ':' . $row->address] = true;
	}

	return $keys;
}

/*
 * The emails that should be sent now: new ones ('queued') and failed ones whose next attempt is due ('retry').
 * $limit = at most this many, the rest goes in the next run.
 * $force = true: also retries whose next attempt is later (the "Nu verwerken" button).
 */
function vtc_comm_get_due_deliveries($limit, $force = false) {
	global $wpdb;
	$table = vtc_comm_table('deliveries');

	if ($force) {
		return $wpdb->get_results($wpdb->prepare(
			"SELECT * FROM $table WHERE status IN ('queued', 'retry') ORDER BY id LIMIT %d",
			$limit
		));
	}

	return $wpdb->get_results($wpdb->prepare(
		"SELECT * FROM $table
		WHERE status = 'queued' OR (status = 'retry' AND next_attempt_at <= %s)
		ORDER BY id LIMIT %d",
		current_time('mysql'),
		$limit
	));
}

// Changes columns of a delivery, for example array('status' => 'sent', 'sent_at' => ...)
function vtc_comm_update_delivery($id, $fields) {
	global $wpdb;

	$wpdb->update(vtc_comm_table('deliveries'), $fields, array('id' => $id));
}

/*
 * Deletes messages and emails older than $days days.
 * Messages still in the queue are never deleted.
 */
function vtc_comm_delete_old($days) {
	global $wpdb;
	$messages = vtc_comm_table('messages');
	$deliveries = vtc_comm_table('deliveries');

	$before = wp_date('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);

	$wpdb->query($wpdb->prepare("DELETE FROM $deliveries WHERE created_at < %s", $before));
	$wpdb->query($wpdb->prepare("DELETE FROM $messages WHERE created_at < %s AND status != 'queued'", $before));
}

/*
 * ------------------------------------------------------------
 * Overzicht page
 * ------------------------------------------------------------
 */

/*
 * The SQL WHERE part for the filters of the Overzicht page, and its values for prepare().
 * $filters has: status, template, recipient ('group:3' or 'person:5'), from, to (dates as 'Y-m-d'), all may be empty.
 */
function vtc_comm_delivery_filter_sql($filters) {
	$where = array('1=1');
	$values = array();

	if ($filters['status'] != '') {
		$where[] = 'd.status = %s';
		$values[] = $filters['status'];
	}

	if ($filters['template'] != '') {
		$where[] = 'm.template_key = %s';
		$values[] = $filters['template'];
	}

	if ($filters['recipient'] != '') {
		$entity = vtc_comm_parse_entity($filters['recipient']);

		if ($entity) {
			$where[] = 'd.entity_type = %s AND d.entity_id = %d';
			$values[] = $entity['type'];
			$values[] = $entity['id'];
		}
	}

	if ($filters['from'] != '') {
		$where[] = 'd.created_at >= %s';
		$values[] = $filters['from'] . ' 00:00:00';
	}

	if ($filters['to'] != '') {
		$where[] = 'd.created_at <= %s';
		$values[] = $filters['to'] . ' 23:59:59';
	}

	return array(implode(' AND ', $where), $values);
}

/*
 * One page of emails for the Overzicht, newest first, with the template key of their message.
 * Returns array('rows' => [...], 'total' => number of emails that match the filters).
 */
function vtc_comm_get_deliveries($filters, $page, $per_page) {
	global $wpdb;
	$deliveries = vtc_comm_table('deliveries');
	$messages = vtc_comm_table('messages');

	list($where, $values) = vtc_comm_delivery_filter_sql($filters);
	$from = "FROM $deliveries d LEFT JOIN $messages m ON m.id = d.message_id WHERE $where";

	$count_sql = "SELECT COUNT(*) $from";
	$total = intval(empty($values) ? $wpdb->get_var($count_sql) : $wpdb->get_var($wpdb->prepare($count_sql, $values)));

	// The body is not needed in the list, and can be big
	$sql = "SELECT d.id, d.message_id, d.entity_type, d.entity_id, d.channel, d.address, d.name, d.subject,
			d.status, d.attempts, d.next_attempt_at, d.last_error, d.sent_at, d.created_at, m.template_key, m.source
		$from ORDER BY d.id DESC LIMIT %d OFFSET %d";
	$values[] = $per_page;
	$values[] = ($page - 1) * $per_page;

	return array(
		'rows' => $wpdb->get_results($wpdb->prepare($sql, $values)),
		'total' => $total,
	);
}

// One email with the template key and source of its message, or null
function vtc_comm_get_delivery($id) {
	global $wpdb;
	$deliveries = vtc_comm_table('deliveries');
	$messages = vtc_comm_table('messages');

	return $wpdb->get_row($wpdb->prepare(
		"SELECT d.*, m.template_key, m.source FROM $deliveries d LEFT JOIN $messages m ON m.id = d.message_id WHERE d.id = %d",
		$id
	));
}

// Number of emails that failed in the last 7 days, for the red number in the menu
function vtc_comm_count_recent_failed() {
	global $wpdb;
	$table = vtc_comm_table('deliveries');

	return intval($wpdb->get_var($wpdb->prepare(
		"SELECT COUNT(*) FROM $table WHERE status = 'failed' AND created_at >= %s",
		wp_date('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)
	)));
}

// All template keys that were ever used in a message, for the template filter
function vtc_comm_get_used_template_keys() {
	global $wpdb;
	$table = vtc_comm_table('messages');

	return $wpdb->get_col("SELECT DISTINCT template_key FROM $table ORDER BY template_key");
}

/*
 * Messages of the last $days days that had a problem: nobody got it ('error'),
 * or some recipients did not get it ('processed' with an error text). Newest first.
 */
function vtc_comm_get_problem_messages($days, $limit) {
	global $wpdb;
	$table = vtc_comm_table('messages');

	$rows = $wpdb->get_results($wpdb->prepare(
		"SELECT * FROM $table WHERE error IS NOT NULL AND error != '' AND status != 'queued' AND created_at >= %s ORDER BY id DESC LIMIT %d",
		wp_date('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS),
		$limit
	));

	return array_map('vtc_comm_prepare_message', $rows);
}

/*
 * Puts a message with a problem back in the queue, to be processed at the next run (within 5 minutes).
 * Used after the problem was fixed (template made, team linked, members added).
 * Works for 'error' (nobody got it) and for 'processed' with an error (some got it):
 * people who already got the message do not get it again (see vtc_comm_process_message).
 * Returns true when it worked.
 */
function vtc_comm_retry_message($id) {
	global $wpdb;
	$table = vtc_comm_table('messages');

	return (bool) $wpdb->query($wpdb->prepare(
		"UPDATE $table SET status = 'queued', error = NULL, send_after = %s
		WHERE id = %d AND (status = 'error' OR (status = 'processed' AND error IS NOT NULL AND error != ''))",
		current_time('mysql'),
		$id
	));
}

/*
 * Puts failed emails back to 'queued' with 0 attempts, so they are sent at the next run.
 * $id = one email, or 0 for all failed emails. Returns how many were changed.
 */
function vtc_comm_resend_failed($id = 0) {
	global $wpdb;

	$where = array('status' => 'failed');
	if ($id > 0) {
		$where['id'] = $id;
	}

	return intval($wpdb->update(
		vtc_comm_table('deliveries'),
		array('status' => 'queued', 'attempts' => 0, 'next_attempt_at' => null, 'last_error' => null),
		$where
	));
}
