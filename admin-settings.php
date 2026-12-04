<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Page: Communicatie > Instellingen
 *
 * The layout of all emails: sender name, logo, colour and footer text.
 * Saved in the option 'vtc_comm_settings' (see vtc_comm_get_settings in templates.php).
 */

function vtc_comm_settings_menu() {
	add_submenu_page('vtc-comm', 'Instellingen', 'Instellingen', VTC_COMM_CAPABILITY, 'vtc-comm-settings', 'vtc_comm_page_settings');
}

// Priority 15: the last item in the Communicatie menu (see admin.php)
add_action('admin_menu', 'vtc_comm_settings_menu', 15);

function vtc_comm_page_settings() {
	$settings = vtc_comm_get_settings();
	?>
	<div class="wrap">
		<h1>Instellingen</h1>
		<p>De opmaak van alle e-mails. Bekijk het resultaat in het voorbeeld van een template.</p>

		<?php vtc_comm_show_message(); ?>

		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="vtc_comm_save_settings">
			<?php wp_nonce_field('vtc_comm_save_settings'); ?>

			<table class="form-table">
				<tr>
					<th><label for="vtc-comm-from-name">Afzender</label></th>
					<td>
						<input type="text" id="vtc-comm-from-name" name="from_name" class="regular-text" value="<?php echo esc_attr($settings['from_name']); ?>" required>
						<p class="description">De naam die mensen als afzender zien. Het adres is altijd <code><?php echo esc_html(vtc_comm_from_address()); ?></code>.</p>
					</td>
				</tr>
				<tr>
					<th><label for="vtc-comm-logo">Logo</label></th>
					<td>
						<input type="url" id="vtc-comm-logo" name="logo_url" class="large-text" value="<?php echo esc_attr($settings['logo_url']); ?>">
						<p class="description">De URL van een afbeelding. Upload het logo in de <a href="<?php echo esc_url(admin_url('upload.php')); ?>">Mediabibliotheek</a> en kopieer daar de URL. Leeg = de afzendernaam als tekst.</p>
						<?php if ($settings['logo_url'] != '') : ?>
							<p class="vtc-comm-logo-preview" style="background-color:<?php echo esc_attr($settings['color']); ?>;">
								<img src="<?php echo esc_url($settings['logo_url']); ?>" alt="">
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th><label for="vtc-comm-color">Kleur</label></th>
					<td>
						<input type="color" id="vtc-comm-color" name="color" value="<?php echo esc_attr($settings['color']); ?>">
						<p class="description">De balk bovenaan en de kleur van links en koppen. Kies een donkere kleur, de afzendernaam staat er in het wit op.</p>
					</td>
				</tr>
				<tr>
					<th><label for="vtc-comm-footer">Voettekst</label></th>
					<td>
						<textarea id="vtc-comm-footer" name="footer" class="large-text" rows="3"><?php echo esc_textarea($settings['footer']); ?></textarea>
						<p class="description">Onderaan elke e-mail.</p>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary">Opslaan</button>
			</p>
		</form>
	</div>
	<?php
}

function vtc_comm_handle_save_settings() {
	vtc_comm_check_permission();
	check_admin_referer('vtc_comm_save_settings');

	$defaults = vtc_comm_default_settings();

	$from_name = isset($_POST['from_name']) ? sanitize_text_field(wp_unslash($_POST['from_name'])) : '';
	$color = isset($_POST['color']) ? sanitize_hex_color(wp_unslash($_POST['color'])) : '';

	update_option('vtc_comm_settings', array(
		'from_name' => $from_name != '' ? $from_name : $defaults['from_name'],
		'logo_url' => isset($_POST['logo_url']) ? esc_url_raw(wp_unslash($_POST['logo_url'])) : '',
		'color' => $color ? $color : $defaults['color'],
		'footer' => isset($_POST['footer']) ? sanitize_textarea_field(wp_unslash($_POST['footer'])) : '',
	));

	vtc_comm_redirect(admin_url('admin.php?page=vtc-comm-settings&message=settings_saved'));
}

add_action('admin_post_vtc_comm_save_settings', 'vtc_comm_handle_save_settings');
