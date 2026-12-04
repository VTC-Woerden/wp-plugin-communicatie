<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Page: Communicatie > Overzicht (the main page of the menu)
 *
 * All emails that were made from messages, newest first, with filters.
 * Above the list: messages with a problem, and a button to send all failed emails again.
 * With &view=5: the details of email 5, with the email itself.
 */

// Emails per page
define('VTC_COMM_PER_PAGE', 50);

// The statuses of an email: key = in the database, value = shown on the screen
function vtc_comm_delivery_statuses() {
	return array(
		'queued' => 'Wacht',
		'retry' => 'Nieuwe poging',
		'sent' => 'Verstuurd',
		'failed' => 'Mislukt',
	);
}

// The URL of the Overzicht page, optionally with extra parameters
function vtc_comm_overview_url($extra = array()) {
	return add_query_arg(array_merge(array('page' => 'vtc-comm'), $extra), admin_url('admin.php'));
}

function vtc_comm_page_overview() {
	if (isset($_GET['view'])) {
		$delivery = vtc_comm_get_delivery(intval($_GET['view']));

		if ($delivery) {
			vtc_comm_page_delivery($delivery);
			return;
		}
	}

	vtc_comm_page_delivery_list();
}

/*
 * The filters, from the URL. For example: admin.php?page=vtc-comm&status=failed&recipient=group:3
 */
function vtc_comm_overview_filters() {
	$status = isset($_GET['status']) ? sanitize_key($_GET['status']) : '';
	if (!array_key_exists($status, vtc_comm_delivery_statuses())) {
		$status = '';
	}

	return array(
		'status' => $status,
		'template' => isset($_GET['template']) ? sanitize_key($_GET['template']) : '',
		'recipient' => isset($_GET['recipient']) && vtc_comm_parse_entity(sanitize_text_field(wp_unslash($_GET['recipient']))) ? sanitize_text_field(wp_unslash($_GET['recipient'])) : '',
		'from' => vtc_comm_clean_date(isset($_GET['from']) ? $_GET['from'] : ''),
		'to' => vtc_comm_clean_date(isset($_GET['to']) ? $_GET['to'] : ''),
	);
}

// A date from a date field ('2026-12-03'), or '' when it is not a valid date
function vtc_comm_clean_date($text) {
	$text = sanitize_text_field(wp_unslash($text));
	$date = DateTime::createFromFormat('Y-m-d', $text);

	return ($date && $date->format('Y-m-d') == $text) ? $text : '';
}

/*
 * ------------------------------------------------------------
 * The list
 * ------------------------------------------------------------
 */

function vtc_comm_page_delivery_list() {
	$filters = vtc_comm_overview_filters();
	$paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
	$result = vtc_comm_get_deliveries($filters, $paged, VTC_COMM_PER_PAGE);
	?>
	<div class="wrap">
		<h1>Overzicht</h1>
		<p>Alle e-mails die verstuurd zijn of nog verstuurd worden. Berichten die nog in de <a href="<?php echo esc_url(admin_url('admin.php?page=vtc-comm-queue')); ?>">wachtrij</a> staan, komen hier pas na het versturen.</p>

		<?php vtc_comm_show_message(); ?>

		<?php vtc_comm_show_problem_messages(); ?>
		<?php vtc_comm_show_resend_all_button(); ?>

		<?php vtc_comm_overview_filter_form($filters); ?>

		<?php if (empty($result['rows'])) : ?>
			<p>Geen e-mails gevonden.</p>
		<?php else : ?>
			<table class="wp-list-table widefat striped vtc-comm-overview">
				<thead>
					<tr>
						<th>Datum</th>
						<th>Template</th>
						<th>Aan</th>
						<th>Ontvanger</th>
						<th>Onderwerp</th>
						<th>Status</th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($result['rows'] as $delivery) : ?>
						<?php $view_url = vtc_comm_overview_url(array('view' => $delivery->id)); ?>
						<tr>
							<td><?php echo esc_html(vtc_comm_format_date($delivery->sent_at ? $delivery->sent_at : $delivery->created_at)); ?></td>
							<td><?php echo esc_html($delivery->template_key); ?></td>
							<td><?php echo esc_html(vtc_comm_entity_title($delivery->entity_type, $delivery->entity_id)); ?></td>
							<td>
								<?php echo esc_html($delivery->name); ?><br>
								<span class="vtc-comm-muted"><?php echo esc_html($delivery->address); ?></span>
							</td>
							<td><a href="<?php echo esc_url($view_url); ?>"><?php echo esc_html($delivery->subject); ?></a></td>
							<td><?php vtc_comm_show_delivery_status($delivery); ?></td>
							<td class="vtc-comm-actions">
								<a href="<?php echo esc_url($view_url); ?>">Bekijken</a>
								<?php if ($delivery->status == 'failed') : ?>
									| <a href="<?php echo esc_url(vtc_comm_resend_url($delivery->id)); ?>">Opnieuw versturen</a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php vtc_comm_overview_pagination($result['total'], $paged); ?>
		<?php endif; ?>
	</div>
	<?php
}

// The status of an email as a coloured label, with the attempts and the error
function vtc_comm_show_delivery_status($delivery) {
	$statuses = vtc_comm_delivery_statuses();
	$label = isset($statuses[$delivery->status]) ? $statuses[$delivery->status] : $delivery->status;

	echo '<span class="vtc-comm-status vtc-comm-status-' . esc_attr($delivery->status) . '">' . esc_html($label) . '</span>';

	if ($delivery->status == 'retry' && $delivery->next_attempt_at) {
		echo '<br><span class="vtc-comm-muted">Poging ' . intval($delivery->attempts + 1) . ' om ' . esc_html(substr($delivery->next_attempt_at, 11, 5)) . '</span>';
	}

	if ($delivery->last_error && $delivery->status != 'sent') {
		echo '<br><span class="vtc-comm-error-text">' . esc_html($delivery->last_error) . '</span>';
	}
}

/*
 * Messages of the last 30 days with a problem: missing template, team not linked, group without members.
 * After fixing the problem it can be tried again; only the people who did not get it yet get it then.
 */
function vtc_comm_show_problem_messages() {
	$messages = vtc_comm_get_problem_messages(30, 20);

	if (empty($messages)) {
		return;
	}
	?>
	<h2>Berichten met problemen <span class="vtc-comm-muted">(laatste 30 dagen)</span></h2>
	<table class="wp-list-table widefat striped vtc-comm-table vtc-comm-problems">
		<thead>
			<tr>
				<th>Gemaakt</th>
				<th>Template</th>
				<th>Ontvangers</th>
				<th>Probleem</th>
				<th></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($messages as $message) : ?>
				<tr>
					<td><?php echo esc_html(vtc_comm_format_date($message->created_at)); ?></td>
					<td><?php echo esc_html($message->template_key); ?></td>
					<td><?php vtc_comm_show_recipients($message->recipients); ?></td>
					<td>
						<span class="vtc-comm-error-text"><?php echo esc_html($message->error); ?></span>
						<?php if ($message->status == 'processed') : ?>
							<br><span class="vtc-comm-muted">De andere ontvangers hebben het bericht wel gekregen.</span>
						<?php endif; ?>
					</td>
					<td class="vtc-comm-actions">
						<?php if ($message->status == 'error' || $message->status == 'processed') : ?>
							<?php
							$retry_url = wp_nonce_url(
								add_query_arg(array('action' => 'vtc_comm_retry_message', 'id' => $message->id), admin_url('admin-post.php')),
								'vtc_comm_retry_message_' . $message->id
							);
							?>
							<a href="<?php echo esc_url($retry_url); ?>">Opnieuw proberen</a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description">Los eerst het probleem op (maak de template, koppel het team aan een groep of voeg leden toe), en klik dan op "Opnieuw proberen". Het bericht gaat dan binnen 5 minuten uit. Wie het al gekregen heeft, krijgt het niet nog een keer.</p>
	<?php
}

// A button to send all failed emails again, for example after the mail settings were fixed
function vtc_comm_show_resend_all_button() {
	$result = vtc_comm_get_deliveries(array('status' => 'failed', 'template' => '', 'recipient' => '', 'from' => '', 'to' => ''), 1, 1);

	if ($result['total'] == 0) {
		return;
	}
	?>
	<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="vtc-comm-run-now">
		<input type="hidden" name="action" value="vtc_comm_resend_all">
		<?php wp_nonce_field('vtc_comm_resend_all'); ?>
		<button type="submit" class="button" onclick="return confirm('Alle mislukte e-mails opnieuw versturen?');">Alle mislukte e-mails opnieuw versturen (<?php echo intval($result['total']); ?>)</button>
		<span class="description">Ze gaan binnen 5 minuten opnieuw uit.</span>
	</form>
	<?php
}

function vtc_comm_overview_filter_form($filters) {
	$statuses = vtc_comm_delivery_statuses();
	$templates = vtc_comm_get_used_template_keys();
	$recipients = vtc_comm_recipient_options();
	$has_filter = $filters['status'] != '' || $filters['template'] != '' || $filters['recipient'] != '' || $filters['from'] != '' || $filters['to'] != '';
	?>
	<form method="get" class="vtc-comm-filters">
		<input type="hidden" name="page" value="vtc-comm">

		<select name="status" aria-label="Status">
			<option value="">Alle statussen</option>
			<?php foreach ($statuses as $key => $label) : ?>
				<option value="<?php echo esc_attr($key); ?>" <?php selected($filters['status'], $key); ?>><?php echo esc_html($label); ?></option>
			<?php endforeach; ?>
		</select>

		<select name="template" aria-label="Template">
			<option value="">Alle templates</option>
			<?php foreach ($templates as $key) : ?>
				<option value="<?php echo esc_attr($key); ?>" <?php selected($filters['template'], $key); ?>><?php echo esc_html($key); ?></option>
			<?php endforeach; ?>
		</select>

		<select name="recipient" aria-label="Groep of persoon">
			<option value="">Alle groepen en personen</option>
			<?php foreach ($recipients as $key => $label) : ?>
				<option value="<?php echo esc_attr($key); ?>" <?php selected($filters['recipient'], $key); ?>><?php echo esc_html($label); ?></option>
			<?php endforeach; ?>
		</select>

		<label>Van <input type="date" name="from" value="<?php echo esc_attr($filters['from']); ?>"></label>
		<label>Tot en met <input type="date" name="to" value="<?php echo esc_attr($filters['to']); ?>"></label>

		<button type="submit" class="button">Filteren</button>
		<?php if ($has_filter) : ?>
			<a href="<?php echo esc_url(vtc_comm_overview_url()); ?>">Filters wissen</a>
		<?php endif; ?>
	</form>
	<?php
}

// Page numbers under the list, when there are more emails than fit on one page
function vtc_comm_overview_pagination($total, $paged) {
	$pages = (int) ceil($total / VTC_COMM_PER_PAGE);

	echo '<p class="vtc-comm-muted">' . intval($total) . ' e-mail(s)</p>';

	if ($pages <= 1) {
		return;
	}

	// paginate_links keeps the filters of the current URL, and only changes 'paged'
	$links = paginate_links(array(
		'base' => add_query_arg('paged', '%#%'),
		'format' => '',
		'current' => $paged,
		'total' => $pages,
		'prev_text' => '&laquo; Vorige',
		'next_text' => 'Volgende &raquo;',
	));

	echo '<div class="tablenav"><div class="tablenav-pages">' . $links . '</div></div>';
}

/*
 * ------------------------------------------------------------
 * One email
 * ------------------------------------------------------------
 */

function vtc_comm_page_delivery($delivery) {
	$view_url = wp_nonce_url(
		add_query_arg(array('action' => 'vtc_comm_view_delivery', 'id' => $delivery->id), admin_url('admin-post.php')),
		'vtc_comm_view_delivery_' . $delivery->id
	);
	$back_url = wp_get_referer() && strpos(wp_get_referer(), 'page=vtc-comm') !== false && strpos(wp_get_referer(), 'view=') === false
		? wp_get_referer()
		: vtc_comm_overview_url();
	?>
	<div class="wrap">
		<h1>E-mail</h1>
		<p><a href="<?php echo esc_url($back_url); ?>">&larr; Overzicht</a></p>

		<?php vtc_comm_show_message(); ?>

		<table class="form-table vtc-comm-details">
			<tr><th>Onderwerp</th><td><strong><?php echo esc_html($delivery->subject); ?></strong></td></tr>
			<tr><th>Aan</th><td><?php echo esc_html($delivery->name . ' <' . $delivery->address . '>'); ?></td></tr>
			<tr><th>Via</th><td><?php echo esc_html(vtc_comm_entity_label($delivery->entity_type) . ': ' . vtc_comm_entity_title($delivery->entity_type, $delivery->entity_id)); ?></td></tr>
			<tr><th>Template</th><td><?php echo esc_html($delivery->template_key); ?> <span class="vtc-comm-muted">(van <?php echo esc_html($delivery->source); ?>)</span></td></tr>
			<tr><th>Status</th><td><?php vtc_comm_show_delivery_status($delivery); ?></td></tr>
			<tr><th>Pogingen</th><td><?php echo intval($delivery->attempts); ?></td></tr>
			<tr><th>Gemaakt</th><td><?php echo esc_html(vtc_comm_format_date($delivery->created_at)); ?></td></tr>
			<?php if ($delivery->sent_at) : ?>
				<tr><th>Verstuurd</th><td><?php echo esc_html(vtc_comm_format_date($delivery->sent_at)); ?></td></tr>
			<?php endif; ?>
		</table>

		<?php if ($delivery->status == 'failed') : ?>
			<p><a href="<?php echo esc_url(vtc_comm_resend_url($delivery->id)); ?>" class="button button-primary">Opnieuw versturen</a></p>
		<?php endif; ?>

		<h2>De e-mail</h2>
		<iframe class="vtc-comm-preview" src="<?php echo esc_url($view_url); ?>" title="De e-mail"></iframe>
	</div>
	<?php
}

/*
 * ------------------------------------------------------------
 * Actions
 * ------------------------------------------------------------
 */

function vtc_comm_resend_url($id) {
	return wp_nonce_url(
		add_query_arg(array('action' => 'vtc_comm_resend', 'id' => $id), admin_url('admin-post.php')),
		'vtc_comm_resend_' . $id
	);
}

// Back to the page the click came from (so the filters stay), or to the Overzicht
function vtc_comm_redirect_back() {
	$referer = wp_get_referer();
	vtc_comm_redirect($referer ? $referer : vtc_comm_overview_url());
}

// Sends one failed email again
function vtc_comm_handle_resend() {
	vtc_comm_check_permission();

	$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
	check_admin_referer('vtc_comm_resend_' . $id);

	if (vtc_comm_resend_failed($id) > 0) {
		vtc_comm_set_notice('success', 'De e-mail gaat binnen 5 minuten opnieuw uit.');
	} else {
		vtc_comm_set_notice('error', 'Deze e-mail is niet mislukt, of wordt al opnieuw verstuurd.');
	}

	vtc_comm_redirect_back();
}

add_action('admin_post_vtc_comm_resend', 'vtc_comm_handle_resend');

// Sends all failed emails again
function vtc_comm_handle_resend_all() {
	vtc_comm_check_permission();
	check_admin_referer('vtc_comm_resend_all');

	$count = vtc_comm_resend_failed(0);
	vtc_comm_set_notice('success', sprintf('%d e-mail(s) gaan binnen 5 minuten opnieuw uit.', $count));

	vtc_comm_redirect_back();
}

add_action('admin_post_vtc_comm_resend_all', 'vtc_comm_handle_resend_all');

// Puts a message with a problem back in the queue (after the problem was fixed)
function vtc_comm_handle_retry_message() {
	vtc_comm_check_permission();

	$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
	check_admin_referer('vtc_comm_retry_message_' . $id);

	$message = vtc_comm_get_message($id);

	// Without the template it would fail again, so first ask to make it
	if ($message && !vtc_comm_get_template_by_key($message->template_key)) {
		vtc_comm_set_notice('error', 'Template "' . $message->template_key . '" bestaat nog niet. Maak die eerst bij Templates, en probeer het dan opnieuw.');
	} elseif (vtc_comm_retry_message($id)) {
		vtc_comm_set_notice('success', 'Het bericht staat weer in de wachtrij en gaat binnen 5 minuten uit.');
	} else {
		vtc_comm_set_notice('error', 'Dit bericht kan niet opnieuw geprobeerd worden.');
	}

	vtc_comm_redirect_back();
}

add_action('admin_post_vtc_comm_retry_message', 'vtc_comm_handle_retry_message');

// Shows the email exactly as it was sent, for the frame on the email page
function vtc_comm_handle_view_delivery() {
	vtc_comm_check_permission();

	$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
	check_admin_referer('vtc_comm_view_delivery_' . $id);

	$delivery = vtc_comm_get_delivery($id);
	if (!$delivery) {
		wp_die('Deze e-mail bestaat niet (meer).');
	}

	header('Content-Type: text/html; charset=utf-8');
	echo $delivery->body; // The complete email as it was built by vtc_comm_render and sent
	exit;
}

add_action('admin_post_vtc_comm_view_delivery', 'vtc_comm_handle_view_delivery');
