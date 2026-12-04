<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Page: Communicatie > Templates
 *
 * Without parameters: the list of templates.
 * With &edit=5: the form to edit template 5, with a preview and a test button.
 * With &new=1: the form for a new template.
 */

function vtc_comm_templates_menu() {
	add_submenu_page('vtc-comm', 'Templates', 'Templates', VTC_COMM_CAPABILITY, 'vtc-comm-templates', 'vtc_comm_page_templates');
}

// Priority 12: see the menu order in admin.php
add_action('admin_menu', 'vtc_comm_templates_menu', 12);

// The URL of the templates page, optionally with extra parameters
function vtc_comm_templates_url($extra = array()) {
	return add_query_arg(array_merge(array('page' => 'vtc-comm-templates'), $extra), admin_url('admin.php'));
}

function vtc_comm_page_templates() {
	if (isset($_GET['edit'])) {
		$template = vtc_comm_get_template(intval($_GET['edit']));

		if ($template) {
			vtc_comm_page_template_form($template);
			return;
		}
	}

	if (isset($_GET['new'])) {
		vtc_comm_page_template_form(null);
		return;
	}

	vtc_comm_page_template_list();
}

/*
 * ------------------------------------------------------------
 * The list
 * ------------------------------------------------------------
 */

function vtc_comm_page_template_list() {
	$templates = vtc_comm_get_templates();
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline">Templates</h1>
		<a href="<?php echo esc_url(vtc_comm_templates_url(array('new' => 1))); ?>" class="page-title-action">Nieuwe template</a>
		<hr class="wp-header-end">

		<p>Een template bepaalt hoe een e-mail eruitziet: het onderwerp en de tekst rond de inhoud die een plugin meestuurt. Plugins kiezen een template met de <strong>sleutel</strong>.</p>

		<?php vtc_comm_show_message(); ?>

		<?php if (empty($templates)) : ?>
			<p>Er zijn nog geen templates.</p>
		<?php else : ?>
			<table class="wp-list-table widefat striped vtc-comm-table">
				<thead>
					<tr>
						<th>Naam</th>
						<th>Sleutel</th>
						<th>Onderwerp</th>
						<th>Gewijzigd</th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($templates as $template) : ?>
						<?php
						$edit_url = vtc_comm_templates_url(array('edit' => $template->id));
						$delete_url = wp_nonce_url(
							add_query_arg(array('action' => 'vtc_comm_delete_template', 'id' => $template->id), admin_url('admin-post.php')),
							'vtc_comm_delete_template_' . $template->id
						);
						?>
						<tr>
							<td><a href="<?php echo esc_url($edit_url); ?>"><strong><?php echo esc_html($template->name); ?></strong></a></td>
							<td><code><?php echo esc_html($template->template_key); ?></code></td>
							<td><?php echo esc_html($template->subject); ?></td>
							<td><?php echo esc_html(vtc_comm_format_date($template->updated_at)); ?></td>
							<td class="vtc-comm-actions">
								<a href="<?php echo esc_url($edit_url); ?>">Bewerken</a> |
								<a href="<?php echo esc_url($delete_url); ?>" class="vtc-comm-delete" onclick="return confirm('Deze template verwijderen? Berichten die deze template gebruiken kunnen dan niet meer verstuurd worden.');">Verwijderen</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

/*
 * ------------------------------------------------------------
 * The form
 * ------------------------------------------------------------
 */

// $template = the template to edit, or null for a new one
function vtc_comm_page_template_form($template) {
	$key = $template ? $template->template_key : '';
	$name = $template ? $template->name : '';
	$subject = $template ? $template->subject : '';
	$body = $template ? $template->body : "<p>Hoi {{naam}},</p>\n\n{{inhoud}}\n\n<p>Groeten,<br>VTC Woerden</p>";

	// After an error, show what was typed instead of the saved values (see vtc_comm_template_error)
	$typed = vtc_comm_get_typed_values();
	if ($typed && isset($typed['subject'])) {
		$key = $template ? $key : $typed['template_key'];
		$name = $typed['name'];
		$subject = $typed['subject'];
		$body = $typed['body'];
	}
	?>
	<div class="wrap">
		<h1><?php echo $template ? 'Template bewerken' : 'Nieuwe template'; ?></h1>
		<p><a href="<?php echo esc_url(vtc_comm_templates_url()); ?>">&larr; Alle templates</a></p>

		<?php vtc_comm_show_message(); ?>

		<div class="vtc-comm-template-layout">
			<div class="vtc-comm-template-main">
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
					<input type="hidden" name="action" value="vtc_comm_save_template">
					<input type="hidden" name="template_id" value="<?php echo esc_attr($template ? $template->id : 0); ?>">
					<?php wp_nonce_field('vtc_comm_save_template'); ?>

					<table class="form-table">
						<tr>
							<th><label for="vtc-comm-template-name">Naam</label></th>
							<td>
								<input type="text" id="vtc-comm-template-name" name="name" class="regular-text" value="<?php echo esc_attr($name); ?>" required>
								<p class="description">Alleen voor jezelf, bijvoorbeeld "Bardienst herinnering".</p>
							</td>
						</tr>
						<tr>
							<th><label for="vtc-comm-template-key">Sleutel</label></th>
							<td>
								<?php if ($template) : ?>
									<code><?php echo esc_html($key); ?></code>
									<p class="description">De sleutel kan niet meer veranderen, plugins gebruiken hem.</p>
								<?php else : ?>
									<input type="text" id="vtc-comm-template-key" name="template_key" class="regular-text" value="<?php echo esc_attr($key); ?>" pattern="[a-z0-9_\-]+" required>
									<p class="description">Kleine letters, cijfers, - en _. Bijvoorbeeld <code>bardienst</code>. Dit is de naam die een plugin gebruikt, en kan na opslaan niet meer veranderen.</p>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th><label for="vtc-comm-template-subject">Onderwerp</label></th>
							<td>
								<input type="text" id="vtc-comm-template-subject" name="subject" class="large-text" value="<?php echo esc_attr($subject); ?>" required>
								<p class="description">Je kunt placeholders gebruiken, bijvoorbeeld <code>Bardienst {{team}} op {{datum}}</code>.</p>
							</td>
						</tr>
					</table>

					<h2>Tekst</h2>
					<?php
					wp_editor($body, 'vtc_comm_template_body', array(
						'textarea_name' => 'body',
						'textarea_rows' => 16,
						'media_buttons' => true,
					));
					?>

					<p class="submit">
						<button type="submit" class="button button-primary">Opslaan</button>
					</p>
				</form>
			</div>

			<div class="vtc-comm-template-side">
				<?php vtc_comm_placeholder_help($template, $subject . ' ' . $body); ?>
			</div>
		</div>

		<?php if ($template) : ?>
			<?php vtc_comm_template_preview($template); ?>
		<?php endif; ?>
	</div>
	<?php
}

/*
 * The box next to the editor: which placeholders exist, and which ones this template uses.
 */
function vtc_comm_placeholder_help($template, $text) {
	$standard = vtc_comm_standard_placeholders();
	$used = vtc_comm_find_placeholders($text);
	$own = array_diff($used, array_keys($standard));
	?>
	<div class="vtc-comm-box">
		<h3>Placeholders</h3>
		<p>Deze vult de plugin altijd zelf in:</p>
		<ul>
			<?php foreach ($standard as $key => $description) : ?>
				<li><code>{{<?php echo esc_html($key); ?>}}</code> <?php echo esc_html($description); ?></li>
			<?php endforeach; ?>
		</ul>
		<p>Elke andere waarde die een plugin meestuurt kun je ook gebruiken, bijvoorbeeld <code>{{datum}}</code>. Een placeholder zonder waarde blijft leeg.</p>

		<?php if (!empty($own)) : ?>
			<p><strong>Deze template gebruikt ook:</strong></p>
			<ul>
				<?php foreach ($own as $key) : ?>
					<li><code>{{<?php echo esc_html($key); ?>}}</code></li>
				<?php endforeach; ?>
			</ul>
			<p>Die moet de plugin meesturen.</p>
		<?php endif; ?>

		<?php
		// Show what the newest real message with this template sent along, so you know what you can use
		$latest = $template ? vtc_comm_get_latest_message_data($template->template_key) : null;
		?>
		<?php if ($latest) : ?>
			<p><strong>Het laatste bericht met deze template stuurde mee:</strong></p>
			<ul>
				<?php foreach (array_keys($latest) as $key) : ?>
					<li><code>{{<?php echo esc_html($key); ?>}}</code></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}

/*
 * The preview of the saved template and the button to send a test email.
 */
function vtc_comm_template_preview($template) {
	$preview_url = wp_nonce_url(
		add_query_arg(array('action' => 'vtc_comm_preview_template', 'id' => $template->id), admin_url('admin-post.php')),
		'vtc_comm_preview_template_' . $template->id
	);

	$has_real_data = vtc_comm_get_latest_message_data($template->template_key) !== null;
	$user = wp_get_current_user();
	?>
	<h2>Voorbeeld</h2>
	<p class="description">
		Zo ziet de opgeslagen versie eruit<?php echo $has_real_data ? ', met de gegevens van het laatste echte bericht met deze template' : ', met voorbeeldtekst'; ?>.
		Sla eerst op om je wijzigingen te zien.
	</p>

	<iframe class="vtc-comm-preview" src="<?php echo esc_url($preview_url); ?>" title="Voorbeeld van de e-mail"></iframe>

	<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
		<input type="hidden" name="action" value="vtc_comm_test_template">
		<input type="hidden" name="id" value="<?php echo esc_attr($template->id); ?>">
		<?php wp_nonce_field('vtc_comm_test_template_' . $template->id); ?>
		<p>
			<button type="submit" class="button">Test versturen naar <?php echo esc_html($user->user_email); ?></button>
		</p>
	</form>
	<?php
}

/*
 * ------------------------------------------------------------
 * Saving, deleting, preview and test
 * ------------------------------------------------------------
 */

function vtc_comm_handle_save_template() {
	vtc_comm_check_permission();
	check_admin_referer('vtc_comm_save_template');

	$id = isset($_POST['template_id']) ? intval($_POST['template_id']) : 0;
	$existing = $id > 0 ? vtc_comm_get_template($id) : null;

	if ($id > 0 && !$existing) {
		vtc_comm_redirect(vtc_comm_templates_url());
	}

	// The key can only be chosen for a new template
	$typed_key = isset($_POST['template_key']) ? sanitize_text_field(wp_unslash($_POST['template_key'])) : '';
	$key = $existing ? $existing->template_key : sanitize_key($typed_key);

	$typed = array(
		'template_key' => $typed_key,
		'name' => isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '',
		'subject' => isset($_POST['subject']) ? sanitize_text_field(wp_unslash($_POST['subject'])) : '',
		// wp_kses_post keeps normal formatting (bold, links, images) and removes scripts
		'body' => isset($_POST['body']) ? wp_kses_post(wp_unslash($_POST['body'])) : '',
	);

	// sanitize_key() changes 'Bar dienst' into 'bardienst'. Refuse that, so the key is exactly what was typed.
	if (!$existing && ($key == '' || $key != $typed_key)) {
		vtc_comm_template_error($id, 'template_invalid_key', $typed);
	}

	if ($typed['name'] == '' || $typed['subject'] == '') {
		vtc_comm_template_error($id, 'template_missing', $typed);
	}

	$result = vtc_comm_save_template(array(
		'template_key' => $key,
		'name' => $typed['name'],
		'subject' => $typed['subject'],
		'body' => $typed['body'],
	), $id);

	if (is_wp_error($result)) {
		$code = $result->get_error_code() == 'duplicate' ? 'template_duplicate' : 'error';
		vtc_comm_template_error($id, $code, $typed);
	}

	vtc_comm_redirect(vtc_comm_templates_url(array('edit' => $result, 'message' => 'template_saved')));
}

add_action('admin_post_vtc_comm_save_template', 'vtc_comm_handle_save_template');

// Something was wrong: remember what was typed and go back to the form
function vtc_comm_template_error($id, $message, $typed) {
	vtc_comm_set_typed_values($typed);

	$extra = $id > 0 ? array('edit' => $id) : array('new' => 1);
	$extra['message'] = $message;

	vtc_comm_redirect(vtc_comm_templates_url($extra));
}

function vtc_comm_handle_delete_template() {
	vtc_comm_check_permission();

	$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
	check_admin_referer('vtc_comm_delete_template_' . $id);

	vtc_comm_delete_template($id);

	vtc_comm_redirect(vtc_comm_templates_url(array('message' => 'template_deleted')));
}

add_action('admin_post_vtc_comm_delete_template', 'vtc_comm_handle_delete_template');

// Shows the email as HTML, for the preview frame on the template page
function vtc_comm_handle_preview_template() {
	vtc_comm_check_permission();

	$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
	check_admin_referer('vtc_comm_preview_template_' . $id);

	$template = vtc_comm_get_template($id);
	if (!$template) {
		wp_die('Deze template bestaat niet.');
	}

	$email = vtc_comm_render($template, vtc_comm_example_data($template->template_key), vtc_comm_example_recipient());

	header('Content-Type: text/html; charset=utf-8');
	echo $email['body']; // The complete email, built by vtc_comm_render
	exit;
}

add_action('admin_post_vtc_comm_preview_template', 'vtc_comm_handle_preview_template');

// Sends the template with example data to the logged-in user
function vtc_comm_handle_test_template() {
	vtc_comm_check_permission();

	$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
	check_admin_referer('vtc_comm_test_template_' . $id);

	$template = vtc_comm_get_template($id);
	if (!$template) {
		vtc_comm_redirect(vtc_comm_templates_url());
	}

	$recipient = vtc_comm_example_recipient();
	$email = vtc_comm_render($template, vtc_comm_example_data($template->template_key), $recipient);

	$result = vtc_comm_send('email', $recipient['email'], $recipient['naam'], '[Test] ' . $email['subject'], $email['body']);

	if (is_wp_error($result)) {
		vtc_comm_set_notice('error', 'De test is niet verstuurd: ' . $result->get_error_message());
	} else {
		vtc_comm_set_notice('success', 'Test verstuurd naar ' . $recipient['email'] . '.');
	}

	vtc_comm_redirect(vtc_comm_templates_url(array('edit' => $id)));
}

add_action('admin_post_vtc_comm_test_template', 'vtc_comm_handle_test_template');
