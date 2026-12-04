<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Entities are the things a message can be sent to, written as 'type:id'.
 *
 * - 'person:5' = one person (Communicatie > Personen)
 * - 'group:3'  = all persons in a group (Communicatie > Groepen)
 * - 'team:14'  = the group that is linked to team 14 (a post of the 'teams' post type).
 *                So a plugin like Taken can send to a team without knowing the groups.
 *
 * Each type has:
 * - label   = shown in the admin
 * - title   = function($id) that returns the name, or '' when it does not exist
 * - resolve = function($id) that returns who gets the message (see vtc_comm_resolve_entity)
 *
 * Another plugin (or a later version) can add a type with the 'vtc_comm_entity_types' filter.
 */
function vtc_comm_entity_types() {
	$types = array(
		'person' => array(
			'label' => 'Persoon',
			'title' => 'vtc_comm_person_title',
			'resolve' => 'vtc_comm_resolve_person',
		),
		'group' => array(
			'label' => 'Groep',
			'title' => 'vtc_comm_group_title',
			'resolve' => 'vtc_comm_resolve_group',
		),
		'team' => array(
			'label' => 'Team',
			'title' => 'vtc_comm_team_title',
			'resolve' => 'vtc_comm_resolve_team',
		),
	);

	return apply_filters('vtc_comm_entity_types', $types);
}

// True when this type exists
function vtc_comm_entity_type_exists($type) {
	return array_key_exists($type, vtc_comm_entity_types());
}

// The label of a type, for example 'Groep'
function vtc_comm_entity_label($type) {
	$types = vtc_comm_entity_types();
	return isset($types[$type]) ? $types[$type]['label'] : $type;
}

// The name of one entity, for example 'Heren 2' or 'Jan de Vries'. Empty when it does not exist.
function vtc_comm_entity_title($type, $id) {
	$types = vtc_comm_entity_types();

	if (!isset($types[$type])) {
		return '';
	}

	return call_user_func($types[$type]['title'], $id);
}

/*
 * Who gets a message sent to this entity. Returns an array with:
 * - entity_type, entity_id = the entity that really gets it (for 'team' this is the linked group)
 * - title      = its name
 * - groep      = the group name, for {{groep}} ('' when sent to one person)
 * - team       = the name of the linked team, for {{team}} ('' when there is none)
 * - recipients = rows with ->name, ->channel and ->address
 * - problem    = '' or a text explaining why nobody gets it, for example 'Bestuur heeft geen leden.'
 */
function vtc_comm_resolve_entity($type, $id) {
	$types = vtc_comm_entity_types();

	if (!isset($types[$type])) {
		return vtc_comm_resolved($type, $id, '', array(), 'Onbekende ontvanger ' . $type . ':' . $id . '.');
	}

	return call_user_func($types[$type]['resolve'], $id);
}

// Builds the array that vtc_comm_resolve_entity returns
function vtc_comm_resolved($type, $id, $title, $recipients, $problem = '', $groep = '', $team = '') {
	return array(
		'entity_type' => $type,
		'entity_id' => intval($id),
		'title' => $title,
		'groep' => $groep,
		'team' => $team,
		'recipients' => $recipients,
		'problem' => $problem,
	);
}

/*
 * Turns 'group:3' into array('type' => 'group', 'id' => 3).
 * Returns null when the text is not in this form or the type does not exist.
 */
function vtc_comm_parse_entity($text) {
	$parts = explode(':', (string) $text);

	if (count($parts) != 2) {
		return null;
	}

	$type = sanitize_key($parts[0]);
	$id = intval($parts[1]);

	if (!vtc_comm_entity_type_exists($type) || $id <= 0) {
		return null;
	}

	return array('type' => $type, 'id' => $id);
}

/*
 * All groups and persons, for a select list: 'group:3' => 'Groep: Bestuur', 'person:5' => 'Jan de Vries'.
 */
function vtc_comm_recipient_options() {
	$options = array();

	foreach (vtc_comm_get_groups() as $group) {
		$options['group:' . $group->id] = 'Groep: ' . $group->name;
	}

	foreach (vtc_comm_get_persons() as $person) {
		$options['person:' . $person->id] = $person->name;
	}

	return $options;
}

/*
 * ------------------------------------------------------------
 * Type 'person'
 * ------------------------------------------------------------
 */

function vtc_comm_person_title($id) {
	$person = vtc_comm_get_person($id);
	return $person ? $person->name : '';
}

function vtc_comm_resolve_person($id) {
	$person = vtc_comm_get_person($id);

	if (!$person) {
		return vtc_comm_resolved('person', $id, '', array(), 'Persoon ' . $id . ' bestaat niet (meer).');
	}

	$recipients = vtc_comm_get_person_recipients($id);
	$problem = empty($recipients) ? $person->name . ' heeft geen e-mailadres.' : '';

	return vtc_comm_resolved('person', $id, $person->name, $recipients, $problem);
}

/*
 * ------------------------------------------------------------
 * Type 'group'
 * ------------------------------------------------------------
 */

function vtc_comm_group_title($id) {
	$group = vtc_comm_get_group($id);
	return $group ? $group->name : '';
}

function vtc_comm_resolve_group($id) {
	$group = vtc_comm_get_group($id);

	if (!$group) {
		return vtc_comm_resolved('group', $id, '', array(), 'Groep ' . $id . ' bestaat niet (meer).');
	}

	$recipients = vtc_comm_get_group_recipients($id);
	$problem = empty($recipients) ? 'Groep ' . $group->name . ' heeft geen leden met een e-mailadres.' : '';
	$team = $group->team_id ? vtc_comm_team_title($group->team_id) : '';

	return vtc_comm_resolved('group', $id, $group->name, $recipients, $problem, $group->name, $team);
}

/*
 * ------------------------------------------------------------
 * Type 'team' (the group linked to a team)
 * ------------------------------------------------------------
 */

function vtc_comm_team_title($id) {
	$post = get_post($id);

	if (!$post || $post->post_type != 'teams') {
		return '';
	}

	return $post->post_title;
}

function vtc_comm_resolve_team($id) {
	$title = vtc_comm_team_title($id);

	if ($title == '') {
		return vtc_comm_resolved('team', $id, '', array(), 'Team ' . $id . ' bestaat niet (meer).');
	}

	$group = vtc_comm_get_group_by_team($id);

	if (!$group) {
		return vtc_comm_resolved('team', $id, $title, array(), 'Team ' . $title . ' is niet gekoppeld aan een groep.');
	}

	// From here on it is simply a message to the linked group
	return vtc_comm_resolve_group($group->id);
}

/*
 * All published teams, in tree order: a sub team comes right after its parent team.
 * Used to link a group to a team. get_pages() sorts them, because 'teams' is a hierarchical post type.
 */
function vtc_comm_team_list() {
	$pages = get_pages(array(
		'post_type' => 'teams',
		'post_status' => 'publish',
		'sort_column' => 'post_title',
	));

	if (!$pages) {
		return array();
	}

	$teams = array();
	foreach ($pages as $page) {
		$teams[] = array(
			'id' => $page->ID,
			'title' => $page->post_title,
			'depth' => count(get_post_ancestors($page)),
		);
	}

	return $teams;
}
