<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Page: Communicatie > Wachtrij
 *
 * The messages other plugins queued that have not been sent yet.
 * Warns when a message will not arrive: the template does not exist (yet), or a group has no members.
 * A message can be deleted here as long as it is still waiting.
 */

function vtc_comm_queue_menu() {
	add_submenu_page('vtc-comm', 'Wachtrij', 'Wachtrij', VTC_COMM_CAPABILITY, 'vtc-comm-queue', 'vtc_comm_page_queue');
}

// Priority 11: see the menu order in admin.php
add_action('admin_menu', 'vtc_comm_queue_menu', 11);

function vtc_comm_page_queue() {
	$messages = vtc_comm_get_queued_messages();
	$template_keys = vtc_comm_get_template_keys();
	?>
	<div class="wrap">
		<h1>Wachtrij</h1>
		<p>Berichten die nog verstuurd worden. Alles in de wachtrij gaat de volgende ochtend om <?php echo esc_html(VTC_COMM_SEND_TIME); ?> uit.</p>

		<?php vtc_comm_show_message(); ?>

		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="vtc-comm-run-now">
			<input type="hidden" name="action" value="vtc_comm_run_now">
			<?php wp_nonce_field('vtc_comm_run_now'); ?>
			<button type="submit" class="button" onclick="return confirm('Alles in de wachtrij nu versturen, zonder te wachten tot <?php echo esc_js(VTC_COMM_SEND_TIME); ?>? Ook mislukte e-mails worden meteen opnieuw geprobeerd.');">Nu verwerken</button>
			<span class="description">Verstuurt alles meteen, bijvoorbeeld nadat je een template hebt verbeterd.</span>
		</form>

		<?php if (empty($messages)) : ?>
			<p>De wachtrij is leeg.</p>
		<?php else : ?>
			<table class="wp-list-table widefat striped vtc-comm-table vtc-comm-queue">
				<thead>
					<tr>
						<th>Versturen op</th>
						<th>Template</th>
						<th>Ontvangers</th>
						<th>Inhoud</th>
						<th>Van</th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($messages as $message) : ?>
						<tr>
							<td><?php echo esc_html(vtc_comm_format_date($message->send_after)); ?></td>
							<td>
								<?php echo esc_html($message->template_key); ?>
								<?php if (!isset($template_keys[$message->template_key])) : ?>
									<br><span class="vtc-comm-warning">Template bestaat niet</span>
								<?php endif; ?>
							</td>
							<td><?php vtc_comm_show_recipients($message->recipients); ?></td>
							<td><?php vtc_comm_show_data($message->data); ?></td>
							<td><?php echo esc_html($message->source); ?></td>
							<td class="vtc-comm-actions">
								<?php
								$delete_url = wp_nonce_url(
									add_query_arg(array('action' => 'vtc_comm_delete_message', 'id' => $message->id), admin_url('admin-post.php')),
									'vtc_comm_delete_message_' . $message->id
								);
								?>
								<a href="<?php echo esc_url($delete_url); ?>" class="vtc-comm-delete" onclick="return confirm('Dit bericht uit de wachtrij verwijderen? Het wordt dan niet verstuurd.');">Verwijderen</a>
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
 * The recipients of a message, one per line, with a link to the person or group.
 * In red when nobody would get it, with the reason (for example: a team without a linked group).
 */
function vtc_comm_show_recipients($recipients) {
	foreach ($recipients as $recipient) {
		$entity = vtc_comm_parse_entity($recipient);

		if (!$entity) {
			echo '<span class="vtc-comm-warning">Onbekende ontvanger ' . esc_html($recipient) . '</span><br>';
			continue;
		}

		$resolved = vtc_comm_resolve_entity($entity['type'], $entity['id']);
		$url = vtc_comm_entity_url($resolved['entity_type'], $resolved['entity_id']);

		if ($resolved['title'] != '' && $url != '') {
			echo '<a href="' . esc_url($url) . '">' . esc_html($resolved['title']) . '</a>';
		} else {
			echo esc_html($resolved['title'] != '' ? $resolved['title'] : $recipient);
		}

		// For a team: show which group gets it
		if ($entity['type'] == 'team' && $resolved['entity_type'] == 'group') {
			echo ' <span class="vtc-comm-muted">(team ' . esc_html(vtc_comm_team_title($entity['id'])) . ')</span>';
		}

		if ($resolved['problem'] != '') {
			echo '<br><span class="vtc-comm-warning">' . esc_html($resolved['problem']) . '</span>';
		} else {
			echo ' <span class="vtc-comm-muted">(' . count($resolved['recipients']) . ')</span>';
		}

		echo '<br>';
	}
}

// The admin page of a person or group, or '' for other types
function vtc_comm_entity_url($type, $id) {
	if ($type == 'person') {
		return vtc_comm_persons_url(array('edit' => $id));
	}

	if ($type == 'group') {
		return vtc_comm_groups_url(array('edit' => $id));
	}

	return '';
}

/*
 * The data of a message: the 'inhoud' text (shortened), and all values when you click "Alle gegevens".
 */
function vtc_comm_show_data($data) {
	if (isset($data['inhoud']) && $data['inhoud'] != '') {
		echo '<div>' . esc_html(wp_trim_words($data['inhoud'], 20)) . '</div>';
	}

	if (empty($data)) {
		return;
	}
	?>
	<details>
		<summary>Alle gegevens</summary>
		<table class="vtc-comm-data">
			<?php foreach ($data as $key => $value) : ?>
				<tr>
					<th><code>{{<?php echo esc_html($key); ?>}}</code></th>
					<td><?php echo nl2br(esc_html($value)); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	</details>
	<?php
}

// '2026-12-04 08:00:00' becomes 'do 4 dec 2026 08:00' (in Dutch when the site language is Dutch)
function vtc_comm_format_date($mysql_date) {
	$date = DateTime::createFromFormat('Y-m-d H:i:s', $mysql_date, wp_timezone());

	if (!$date) {
		return $mysql_date;
	}

	return wp_date('D j M Y H:i', $date->getTimestamp());
}

/*
 * ------------------------------------------------------------
 * Deleting
 * ------------------------------------------------------------
 */

function vtc_comm_handle_delete_message() {
	vtc_comm_check_permission();

	$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
	check_admin_referer('vtc_comm_delete_message_' . $id);

	$deleted = vtc_comm_delete_queued_message($id);

	// Not deleted = it was just sent (or deleted by someone else)
	$message = $deleted ? 'message_deleted' : 'message_not_deleted';

	vtc_comm_redirect(admin_url('admin.php?page=vtc-comm-queue&message=' . $message));
}

add_action('admin_post_vtc_comm_delete_message', 'vtc_comm_handle_delete_message');

/*
 * The "Nu verwerken" button: runs the worker now and ignores the 08:00 moment.
 */
function vtc_comm_handle_run_now() {
	vtc_comm_check_permission();
	check_admin_referer('vtc_comm_run_now');

	$result = vtc_comm_run_worker(true);
	$rest = $result['more'] ? ' Nog niet alles is verstuurd: de rest gaat binnen 5 minuten uit.' : '';

	if ($result['busy']) {
		vtc_comm_set_notice('error', 'Er wordt op dit moment al verstuurd. Probeer het over een paar minuten opnieuw.');
	} elseif ($result['failed'] > 0) {
		vtc_comm_set_notice('error', sprintf(
			'%d bericht(en) verwerkt, %d e-mail(s) verstuurd, %d mislukt. Mislukte e-mails worden later opnieuw geprobeerd.',
			$result['messages'], $result['sent'], $result['failed']
		) . $rest);
	} else {
		vtc_comm_set_notice('success', sprintf(
			'%d bericht(en) verwerkt, %d e-mail(s) verstuurd.',
			$result['messages'], $result['sent']
		) . $rest);
	}

	vtc_comm_redirect(admin_url('admin.php?page=vtc-comm-queue'));
}

add_action('admin_post_vtc_comm_run_now', 'vtc_comm_handle_run_now');
