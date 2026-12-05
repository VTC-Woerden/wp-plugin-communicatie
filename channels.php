<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Channels are the ways a message can reach someone. For now only 'email'.
 *
 * Each channel has:
 * - label    = shown in the admin ('E-mail')
 * - validate = function that gets the typed address and returns the cleaned address,
 *              or '' when it is not a valid address for this channel
 * - send     = function($address, $name, $subject, $html) that sends one message,
 *              and returns true or a WP_Error with the reason it failed
 *
 * Another plugin (or a later version) can add a channel with the 'vtc_comm_channels' filter.
 */
function vtc_comm_channels() {
	$channels = array(
		'email' => array(
			'label' => 'E-mail',
			'validate' => 'vtc_comm_validate_email',
			'send' => 'vtc_comm_send_email',
		),
	);

	return apply_filters('vtc_comm_channels', $channels);
}

function vtc_comm_channel_exists($channel) {
	return array_key_exists($channel, vtc_comm_channels());
}

function vtc_comm_channel_label($channel) {
	$channels = vtc_comm_channels();
	return isset($channels[$channel]) ? $channels[$channel]['label'] : $channel;
}

// Returns the cleaned address, or '' when it is not valid for this channel
function vtc_comm_validate_address($channel, $address) {
	$channels = vtc_comm_channels();

	if (!isset($channels[$channel])) {
		return '';
	}

	return call_user_func($channels[$channel]['validate'], $address);
}

// Sends one message through a channel. Returns true or a WP_Error.
function vtc_comm_send($channel, $address, $name, $subject, $html) {
	$channels = vtc_comm_channels();

	if (!isset($channels[$channel]) || empty($channels[$channel]['send'])) {
		return new WP_Error('vtc_comm_channel', 'Onbekend kanaal: ' . $channel);
	}

	return call_user_func($channels[$channel]['send'], $address, $name, $subject, $html);
}

/*
 * ------------------------------------------------------------
 * Channel 'email'
 * ------------------------------------------------------------
 */

function vtc_comm_validate_email($address) {
	// Lower case, so 'Jan@VTC.nl' and 'jan@vtc.nl' count as the same address
	$address = strtolower(sanitize_email($address));

	return is_email($address) ? $address : '';
}

/*
 * Sends one email with wp_mail(), from noreply@ the domain of the site.
 *
 * wp_mail() is what WordPress uses for all its mail. When an SMTP plugin is installed later,
 * it takes over wp_mail() and this function does not have to change.
 *
 * Returns true, or a WP_Error with the reason from wp_mail.
 */
function vtc_comm_send_email($address, $name, $subject, $html) {
	global $vtc_comm_mail_error;
	$vtc_comm_mail_error = null;

	// Only for this one email: our sender, and catching the error. Removed again below.
	add_filter('wp_mail_from', 'vtc_comm_from_address', 99);
	add_filter('wp_mail_from_name', 'vtc_comm_from_name', 99);
	add_action('wp_mail_failed', 'vtc_comm_catch_mail_error');

	// A plain-text version next to the HTML: some mail programs show it, and spam filters like it
	global $vtc_comm_alt_body;
	$vtc_comm_alt_body = vtc_comm_html_to_text($html);
	add_action('phpmailer_init', 'vtc_comm_set_alt_body');

	// 'Coach H2 <coach@example.nl>'. Quotes, commas and < > are removed from the name,
	// because wp_mail would then read the name wrong (a comma means: next address).
	$clean_name = trim(str_replace(array('"', ',', '<', '>'), '', $name));
	$to = $clean_name != '' ? $clean_name . ' <' . $address . '>' : $address;
	$sent = wp_mail($to, $subject, $html, array('Content-Type: text/html; charset=UTF-8'));

	remove_filter('wp_mail_from', 'vtc_comm_from_address', 99);
	remove_filter('wp_mail_from_name', 'vtc_comm_from_name', 99);
	remove_action('wp_mail_failed', 'vtc_comm_catch_mail_error');
	remove_action('phpmailer_init', 'vtc_comm_set_alt_body');
	$vtc_comm_alt_body = '';

	if ($sent) {
		return true;
	}

	if (is_wp_error($vtc_comm_mail_error)) {
		return new WP_Error('vtc_comm_email', $vtc_comm_mail_error->get_error_message());
	}

	return new WP_Error('vtc_comm_email', 'wp_mail kon de e-mail niet versturen.');
}

// wp_mail calls this when sending fails. We keep the error, so it can be shown on the overview page.
function vtc_comm_catch_mail_error($error) {
	global $vtc_comm_mail_error;
	$vtc_comm_mail_error = $error;
}

// The sender name, from Communicatie > Instellingen
function vtc_comm_from_name() {
	$settings = vtc_comm_get_settings();
	return $settings['from_name'];
}

// 'noreply@' + the domain of the site, without 'www.'. For example noreply@vtcwoerden.nl
function vtc_comm_from_address() {
	$host = wp_parse_url(home_url(), PHP_URL_HOST);
	$host = preg_replace('/^www\./i', '', (string) $host);

	return 'noreply@' . $host;
}

// wp_mail calls this just before sending: adds the plain-text version made in vtc_comm_send_email
function vtc_comm_set_alt_body($phpmailer) {
	global $vtc_comm_alt_body;

	if ($vtc_comm_alt_body != '') {
		$phpmailer->AltBody = $vtc_comm_alt_body;
	}
}

/*
 * Turns the HTML email into plain text: paragraphs become empty lines,
 * a link becomes 'text (https://...)', and all other tags are removed.
 */
function vtc_comm_html_to_text($html) {
	// Only what is inside <body>, without the <style> block
	if (preg_match('#<body[^>]*>(.*)</body>#is', $html, $match)) {
		$html = $match[1];
	}
	$html = preg_replace('#<(style|script|head)[^>]*>.*?</\1>#is', '', $html);

	// Links: keep the address, unless the text already is the address
	$html = preg_replace_callback('#<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', 'vtc_comm_link_to_text', $html);

	// Line breaks for the tags that start a new line or paragraph
	// A <br /> is often followed by a real line break (wpautop does that): that one is taken along, else it would become two
	$html = preg_replace('#<br\s*/?>[ \t]*\r?\n?#i', "\n", $html);
	$html = preg_replace('#</(p|h[1-6]|tr|div|ul|ol|table)>#i', "\n\n", $html);
	$html = preg_replace('#<li[^>]*>#i', "\n- ", $html);

	$text = html_entity_decode(wp_strip_all_tags($html, false), ENT_QUOTES, 'UTF-8');

	// Tidy up: no spaces at the start or end of lines, at most one empty line in a row
	$lines = array_map('trim', explode("\n", str_replace("\r", '', $text)));
	$text = preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines));

	return trim($text);
}

function vtc_comm_link_to_text($match) {
	$url = trim($match[1]);
	$text = trim(wp_strip_all_tags($match[2]));

	if ($text == '' || $text == $url || strpos($url, 'mailto:') === 0) {
		return $text != '' ? $text : $url;
	}

	return $text . ' (' . $url . ')';
}
