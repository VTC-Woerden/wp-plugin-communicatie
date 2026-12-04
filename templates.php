<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Turning a template + data into the email that is sent:
 * 1. the placeholders like {{naam}} in the subject and body are filled in,
 * 2. the body is put inside the club layout (logo, colour, footer).
 *
 * The layout settings are made on Communicatie > Instellingen.
 */

/*
 * ------------------------------------------------------------
 * Layout settings
 * ------------------------------------------------------------
 */

function vtc_comm_default_settings() {
	return array(
		'from_name' => 'VTC Woerden',
		'logo_url' => '',
		'color' => '#1e3a8a',
		'footer' => 'Dit is een automatisch bericht van VTC Woerden. Je kunt hier niet op antwoorden.',
	);
}

// The saved settings, with the default value for anything that was never saved
function vtc_comm_get_settings() {
	$saved = get_option('vtc_comm_settings', array());

	if (!is_array($saved)) {
		$saved = array();
	}

	return array_merge(vtc_comm_default_settings(), $saved);
}

/*
 * ------------------------------------------------------------
 * Placeholders
 * ------------------------------------------------------------
 */

/*
 * The placeholders this plugin always fills in itself, with a description for the admin.
 * All other placeholders come from the data the calling plugin gives.
 */
function vtc_comm_standard_placeholders() {
	return array(
		'naam' => 'De naam van de persoon, bijvoorbeeld "Jan de Vries"',
		'email' => 'Het e-mailadres van de persoon',
		'groep' => 'De naam van de groep, bijvoorbeeld "Bestuur" (leeg bij een bericht aan één persoon)',
		'team' => 'Het team dat aan de groep gekoppeld is, bijvoorbeeld "Heren 2" (leeg als er geen team is)',
		'inhoud' => 'De tekst die de plugin meestuurt (de inhoud van het bericht)',
	);
}

// All placeholder names used in a text: 'Hoi {{naam}}, {{datum}}' gives array('naam', 'datum')
function vtc_comm_find_placeholders($text) {
	$text = vtc_comm_fix_encoded_placeholders($text);

	preg_match_all('/\{\{\s*([a-z0-9_\-]+)\s*\}\}/i', $text, $matches);

	return array_values(array_unique(array_map('strtolower', $matches[1])));
}

/*
 * The editor turns {{naam}} inside a link (href="...") into %7B%7Bnaam%7D%7D.
 * This turns it back, so placeholders in links work too.
 */
function vtc_comm_fix_encoded_placeholders($text) {
	return str_ireplace(array('%7B%7B', '%7D%7D'), array('{{', '}}'), $text);
}

/*
 * Fills in the placeholders of a text.
 *
 * $values = array('naam' => 'Jan', 'inhoud' => '...', ...)
 * $html   = true for the body: every value is made safe for HTML, and {{inhoud}} gets paragraphs.
 *           false for the subject: plain text.
 *
 * A placeholder without a value becomes empty.
 */
function vtc_comm_fill_placeholders($text, $values, $html) {
	$text = vtc_comm_fix_encoded_placeholders($text);

	return preg_replace_callback('/\{\{\s*([a-z0-9_\-]+)\s*\}\}/i', function ($match) use ($values, $html) {
		$key = strtolower($match[1]);
		$value = isset($values[$key]) ? (string) $values[$key] : '';

		if (!$html) {
			return $value;
		}

		// The body text is plain text: make it safe, then blank lines become paragraphs and enters become <br>
		if ($key == 'inhoud') {
			return wpautop(esc_html($value));
		}

		return esc_html($value);
	}, $text);
}

/*
 * ------------------------------------------------------------
 * Rendering
 * ------------------------------------------------------------
 */

/*
 * Makes the email for one recipient.
 *
 * $template  = a template row (from vtc_comm_get_template_by_key)
 * $data      = the data of the message, from the calling plugin
 * $recipient = array('naam' => .., 'email' => .., 'groep' => .., 'team' => ..)
 *
 * Returns array('subject' => plain text, 'body' => the complete HTML email).
 * The recipient values win over the data, so a plugin cannot change {{naam}} or {{email}}.
 */
function vtc_comm_render($template, $data, $recipient) {
	$values = array_merge($data, $recipient);

	$subject = vtc_comm_fill_placeholders($template->subject, $values, false);
	$subject = trim(wp_strip_all_tags($subject));

	$body = vtc_comm_fill_placeholders(vtc_comm_template_html($template->body), $values, true);

	return array(
		'subject' => $subject,
		'body' => vtc_comm_layout($subject, $body),
	);
}

/*
 * The WordPress editor saves text without <p> tags, just like posts: an empty line means a new
 * paragraph. wpautop() adds the tags, the same way WordPress does when it shows a post.
 *
 * {{inhoud}} on its own line would become <p>{{inhoud}}</p>, but the inhoud gets its own
 * paragraphs. A paragraph inside a paragraph is wrong HTML, so the outer one is removed.
 */
function vtc_comm_template_html($body) {
	$html = wpautop(vtc_comm_fix_encoded_placeholders($body));

	return preg_replace('#<p>\s*(\{\{\s*inhoud\s*\}\})\s*</p>#i', '$1', $html);
}

/*
 * Puts the body inside the club layout and returns the complete HTML email.
 *
 * Email programs (Outlook, Gmail) support much less HTML and CSS than browsers.
 * That is why this uses tables and styles on the elements themselves (inline),
 * which is the old-fashioned but reliable way to build an email.
 */
function vtc_comm_layout($subject, $body) {
	$settings = vtc_comm_get_settings();
	$color = sanitize_hex_color($settings['color']) ? $settings['color'] : '#1e3a8a';
	$font = 'Arial, Helvetica, sans-serif';

	if ($settings['logo_url'] != '') {
		$header = '<img src="' . esc_url($settings['logo_url']) . '" alt="' . esc_attr($settings['from_name']) . '" style="display:block;max-height:56px;max-width:240px;border:0;">';
	} else {
		$header = '<span style="font-family:' . $font . ';font-size:20px;font-weight:bold;color:#ffffff;">' . esc_html($settings['from_name']) . '</span>';
	}

	ob_start();
	?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html($subject); ?></title>
<style>
	body { margin: 0; padding: 0; }
	.vtc-mail-body p { margin: 0 0 16px 0; }
	.vtc-mail-body a { color: <?php echo esc_attr($color); ?>; }
	.vtc-mail-body h1, .vtc-mail-body h2, .vtc-mail-body h3 { color: <?php echo esc_attr($color); ?>; margin: 0 0 12px 0; }
	.vtc-mail-body img { max-width: 100%; height: auto; }
</style>
</head>
<body style="margin:0;padding:0;background-color:#f3f4f6;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f3f4f6;">
	<tr>
		<td align="center" style="padding:24px 12px;">
			<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background-color:#ffffff;border-radius:8px;overflow:hidden;">
				<tr>
					<td style="background-color:<?php echo esc_attr($color); ?>;padding:20px 32px;">
						<?php echo $header; // Built above with esc_url / esc_html ?>
					</td>
				</tr>
				<tr>
					<td class="vtc-mail-body" style="padding:32px;font-family:<?php echo $font; ?>;font-size:16px;line-height:1.5;color:#1f2937;">
						<?php echo $body; // The template (checked with wp_kses_post when saved) with escaped values ?>
					</td>
				</tr>
				<?php if ($settings['footer'] != '') : ?>
					<tr>
						<td style="padding:16px 32px;background-color:#f9fafb;font-family:<?php echo $font; ?>;font-size:13px;line-height:1.5;color:#6b7280;">
							<?php echo nl2br(esc_html($settings['footer'])); ?>
						</td>
					</tr>
				<?php endif; ?>
			</table>
		</td>
	</tr>
</table>
</body>
</html>
	<?php
	return ob_get_clean();
}

/*
 * ------------------------------------------------------------
 * Example data for the preview and the test email
 * ------------------------------------------------------------
 */

/*
 * The data of the newest message that used this template, so the preview looks like a real message.
 * When there is none yet: an example text.
 */
function vtc_comm_example_data($template_key) {
	$data = vtc_comm_get_latest_message_data($template_key);

	if ($data) {
		return $data;
	}

	return array(
		'inhoud' => "Dit is een voorbeeld van de tekst die de plugin meestuurt.\n\nDeze tekst komt op de plek van {{inhoud}}.",
	);
}

// An example recipient: the logged-in admin, as if they were in the group of a team
function vtc_comm_example_recipient() {
	$user = wp_get_current_user();

	return array(
		'naam' => $user->display_name != '' ? $user->display_name : 'Jan de Vries',
		'email' => $user->user_email,
		'groep' => 'Heren 1',
		'team' => 'Heren 1',
	);
}
