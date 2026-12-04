<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Creates (or updates) the tables and adds the permission.
 * See PLAN.md, chapter 3, for what each table is for.
 *
 * dbDelta() is picky about the layout of the SQL:
 * - every column on its own line
 * - two spaces after PRIMARY KEY
 * It creates a table when it does not exist, and adds new columns when it does.
 */
function vtc_comm_install() {
	global $wpdb;

	$charset_collate = $wpdb->get_charset_collate();

	require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

	// The persons you can send messages to. Their addresses are in the addresses table.
	$table = vtc_comm_table('persons');
	$sql = "CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(255) NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY name (name)
	) $charset_collate;";
	dbDelta($sql);

	// Groups of persons, for example 'Bestuur' or 'Heren 2'.
	// team_id = optional: the post ID of a team (from the 'teams' post type). Messages to that team go to this group.
	$table = vtc_comm_table('groups');
	$sql = "CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(255) NOT NULL,
		team_id bigint(20) unsigned NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY team_id (team_id)
	) $charset_collate;";
	dbDelta($sql);

	// Which person is in which group. A person can be in several groups.
	$table = vtc_comm_table('group_members');
	$sql = "CREATE TABLE $table (
		group_id bigint(20) unsigned NOT NULL,
		person_id bigint(20) unsigned NOT NULL,
		PRIMARY KEY  (group_id,person_id),
		KEY person_id (person_id)
	) $charset_collate;";
	dbDelta($sql);

	// The addresses of a person: one per channel (for now only email).
	// entity_type = 'person', entity_id = the id in the persons table
	// name      = not used anymore since version 1.1 (the name is in the persons table)
	$table = vtc_comm_table('addresses');
	$sql = "CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		entity_type varchar(30) NOT NULL,
		entity_id bigint(20) unsigned NOT NULL,
		channel varchar(30) NOT NULL DEFAULT 'email',
		address varchar(255) NOT NULL,
		name varchar(255) NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY entity (entity_type,entity_id)
	) $charset_collate;";
	dbDelta($sql);

	// The templates, made by hand in the admin.
	// template_key = what other plugins use, for example 'bardienst'. Cannot change after saving.
	$table = vtc_comm_table('templates');
	$sql = "CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		template_key varchar(100) NOT NULL,
		name varchar(255) NOT NULL,
		subject varchar(255) NOT NULL,
		body longtext NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY template_key (template_key)
	) $charset_collate;";
	dbDelta($sql);

	// One row per request from another plugin.
	// recipients = JSON list like ["team:123","team:130"]
	// data       = JSON with the values from the calling plugin
	// status     = 'queued', then 'processed' or 'error'
	// send_after = the 08:00 moment after which the message may be sent
	$table = vtc_comm_table('messages');
	$sql = "CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		template_key varchar(100) NOT NULL,
		recipients text NOT NULL,
		data longtext NOT NULL,
		source varchar(50) NOT NULL DEFAULT '',
		status varchar(20) NOT NULL DEFAULT 'queued',
		error text NULL,
		send_after datetime NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY status_send_after (status,send_after),
		KEY created_at (created_at)
	) $charset_collate;";
	dbDelta($sql);

	// One row per email to one address. Subject and body are stored as they were sent.
	// status = 'queued', then 'sent', 'retry' or 'failed'
	$table = vtc_comm_table('deliveries');
	$sql = "CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		message_id bigint(20) unsigned NOT NULL,
		entity_type varchar(30) NOT NULL,
		entity_id bigint(20) unsigned NOT NULL,
		channel varchar(30) NOT NULL,
		address varchar(255) NOT NULL,
		name varchar(255) NOT NULL,
		subject varchar(255) NOT NULL,
		body longtext NOT NULL,
		status varchar(20) NOT NULL DEFAULT 'queued',
		attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
		next_attempt_at datetime NULL,
		last_error text NULL,
		sent_at datetime NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY message_id (message_id),
		KEY status_next_attempt (status,next_attempt_at),
		KEY created_at (created_at)
	) $charset_collate;";
	dbDelta($sql);

	vtc_comm_upgrade(get_option('vtc_comm_db_version'));
	vtc_comm_add_capability();
	vtc_comm_schedule_events();

	update_option('vtc_comm_db_version', VTC_COMM_DB_VERSION);
}

/*
 * Changes to existing data when the plugin is updated.
 * $from = the database version before the update ('' or false for a new install).
 */
function vtc_comm_upgrade($from) {
	global $wpdb;

	// 1.1: addresses belong to persons instead of teams. Team addresses only existed as test data
	// before this version, so they are removed.
	if ($from && version_compare($from, '1.1', '<')) {
		$wpdb->delete(vtc_comm_table('addresses'), array('entity_type' => 'team'));
	}
}

/*
 * Runs on every page load, but only does something when the saved
 * database version is different from VTC_COMM_DB_VERSION in plugin.php.
 */
function vtc_comm_check_version() {
	if (get_option('vtc_comm_db_version') != VTC_COMM_DB_VERSION) {
		vtc_comm_install();
	}
}

/*
 * Gives administrators the permission 'vtc_manage_communication'.
 * The pages show email addresses of members, so only administrators get it.
 */
function vtc_comm_add_capability() {
	$admin = get_role('administrator');
	if ($admin) {
		$admin->add_cap(VTC_COMM_CAPABILITY);
	}
}
