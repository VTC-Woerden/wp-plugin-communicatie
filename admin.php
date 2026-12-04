<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The Communicatie menu and small helpers shared by all admin pages.
 * Each page has its own file (admin-overview.php, admin-queue.php, admin-templates.php, ...).
 *
 * Forms send their data to admin-post.php, WordPress then calls our function
 * through the 'admin_post_...' hook.
 */

/*
 * The menu. The other pages add themselves in their own file, in this order:
 * Overzicht (here), Wachtrij (11), Templates (12), Personen (13), Groepen (14), Instellingen (15).
 */
function vtc_comm_admin_menu() {
	// A red number next to the menu when emails failed in the last 7 days, like WordPress does for updates
	$failed = vtc_comm_count_recent_failed();
	$bubble = $failed > 0 ? ' <span class="awaiting-mod">' . intval($failed) . '</span>' : '';

	// Only users with the 'vtc_manage_communication' permission see this menu (see install.php)
	add_menu_page('Communicatie', 'Communicatie' . $bubble, VTC_COMM_CAPABILITY, 'vtc-comm', 'vtc_comm_page_overview', 'dashicons-email-alt', 53);

	// The first submenu item uses the same slug as the main menu, so it replaces the duplicate "Communicatie" item
	add_submenu_page('vtc-comm', 'Overzicht', 'Overzicht' . $bubble, VTC_COMM_CAPABILITY, 'vtc-comm', 'vtc_comm_page_overview');
}

add_action('admin_menu', 'vtc_comm_admin_menu');

// Load our CSS, only on our own pages
function vtc_comm_admin_styles($hook) {
	if (strpos($hook, 'vtc-comm') === false) {
		return;
	}

	// Raise the version number when you change the CSS, so browsers load the new file
	wp_enqueue_style('vtc_comm_admin', plugin_dir_url(__FILE__) . 'admin-style.css', array(), '0.6.0');
}

add_action('admin_enqueue_scripts', 'vtc_comm_admin_styles');

/*
 * The green or red message at the top of a page, after saving or deleting.
 * It comes from the URL (for example &message=saved), or from vtc_comm_set_notice().
 */
function vtc_comm_show_message() {
	vtc_comm_show_notice();

	if (!isset($_GET['message'])) {
		return;
	}

	$messages = array(
		'template_saved' => array('success', 'Template opgeslagen.'),
		'template_deleted' => array('success', 'Template verwijderd.'),
		'template_invalid_key' => array('error', 'De sleutel mag alleen kleine letters, cijfers, - en _ bevatten.'),
		'template_missing' => array('error', 'Vul een naam en een onderwerp in.'),
		'template_duplicate' => array('error', 'Er is al een template met deze sleutel.'),
		'settings_saved' => array('success', 'Instellingen opgeslagen.'),
		'error' => array('error', 'Er ging iets mis bij het opslaan.'),
		'message_deleted' => array('success', 'Bericht verwijderd, het wordt niet verstuurd.'),
		'message_not_deleted' => array('error', 'Dit bericht staat niet meer in de wachtrij. Het is misschien net verstuurd.'),
	);

	$code = sanitize_key($_GET['message']);

	if (!isset($messages[$code])) {
		return;
	}

	$type = $messages[$code][0];
	$text = $messages[$code][1];

	echo '<div class="notice notice-' . esc_attr($type) . ' is-dismissible"><p>' . esc_html($text) . '</p></div>';
}

/*
 * A message with its own text, for example with the error of a failed test email.
 * Kept for one minute for this user and shown once on the next page.
 * $type = 'success' or 'error'
 */
function vtc_comm_set_notice($type, $text) {
	set_transient('vtc_comm_notice_' . get_current_user_id(), array('type' => $type, 'text' => $text), MINUTE_IN_SECONDS);
}

function vtc_comm_show_notice() {
	$key = 'vtc_comm_notice_' . get_current_user_id();
	$notice = get_transient($key);

	if (!is_array($notice)) {
		return;
	}

	delete_transient($key);

	echo '<div class="notice notice-' . esc_attr($notice['type']) . ' is-dismissible"><p>' . esc_html($notice['text']) . '</p></div>';
}

/*
 * What was typed in a form, kept for one minute for this user when saving failed,
 * so the form can show it again instead of being empty.
 * Not in the URL, because it can contain an email address.
 */
function vtc_comm_set_typed_values($typed) {
	set_transient('vtc_comm_typed_' . get_current_user_id(), $typed, MINUTE_IN_SECONDS);
}

// The values typed before an error, or null. They are removed after reading, so they show only once.
function vtc_comm_get_typed_values() {
	$key = 'vtc_comm_typed_' . get_current_user_id();
	$typed = get_transient($key);

	if (!is_array($typed)) {
		return null;
	}

	delete_transient($key);

	return $typed;
}

// Stops the request when the user does not have our permission
function vtc_comm_check_permission() {
	if (!current_user_can(VTC_COMM_CAPABILITY)) {
		wp_die('Je hebt geen toegang tot deze pagina.');
	}
}

// Goes to another admin page and stops (used after saving or deleting)
function vtc_comm_redirect($url) {
	wp_safe_redirect($url);
	exit;
}
