<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Page: Communicatie > Personen
 *
 * Without parameters: the list of persons, with a search box.
 * With &edit=5: the form to edit person 5. With &new=1: the form for a new person.
 *
 * A person has a name, an email address and can be in several groups.
 * A message can be sent to one person ('person:5') or to a whole group (see admin-groups.php).
 */

function vtc_comm_persons_menu() {
	add_submenu_page('vtc-comm', 'Personen', 'Personen', VTC_COMM_CAPABILITY, 'vtc-comm-persons', 'vtc_comm_page_persons');
}

// Priority 13: see the menu order in admin.php
add_action('admin_menu', 'vtc_comm_persons_menu', 13);

// The URL of the Personen page, optionally with extra parameters
function vtc_comm_persons_url($extra = array()) {
	return add_query_arg(array_merge(array('page' => 'vtc-comm-persons'), $extra), admin_url('admin.php'));
}

function vtc_comm_page_persons() {
	if (isset($_GET['edit'])) {
		$person = vtc_comm_get_person(intval($_GET['edit']));

		if ($person) {
			vtc_comm_page_person_form($person);
			return;
		}
	}

	if (isset($_GET['new'])) {
		vtc_comm_page_person_form(null);
		return;
	}

	vtc_comm_page_person_list();
}

/*
 * ------------------------------------------------------------
 * The list
 * ------------------------------------------------------------
 */

function vtc_comm_page_person_list() {
	$search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
	$persons = vtc_comm_get_persons($search);
	$group_names = vtc_comm_get_group_names_per_person();
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline">Personen</h1>
		<a href="<?php echo esc_url(vtc_comm_persons_url(array('new' => 1))); ?>" class="page-title-action">Nieuwe persoon</a>
		<hr class="wp-header-end">

		<p>Iedereen die berichten kan krijgen. Zet personen in <a href="<?php echo esc_url(admin_url('admin.php?page=vtc-comm-groups')); ?>">groepen</a> om ze samen een bericht te sturen.</p>

		<?php vtc_comm_show_message(); ?>

		<form method="get" class="vtc-comm-filters">
			<input type="hidden" name="page" value="vtc-comm-persons">
			<input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Naam of e-mailadres" aria-label="Zoeken">
			<button type="submit" class="button">Zoeken</button>
			<?php if ($search != '') : ?>
				<a href="<?php echo esc_url(vtc_comm_persons_url()); ?>">Alle personen</a>
			<?php endif; ?>
		</form>

		<?php if (empty($persons)) : ?>
			<p><?php echo $search != '' ? 'Niemand gevonden.' : 'Er zijn nog geen personen.'; ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat striped vtc-comm-table">
				<thead>
					<tr>
						<th>Naam</th>
						<th>E-mail</th>
						<th>Groepen</th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($persons as $person) : ?>
						<?php
						$edit_url = vtc_comm_persons_url(array('edit' => $person->id));
						$delete_url = wp_nonce_url(
							add_query_arg(array('action' => 'vtc_comm_delete_person', 'id' => $person->id), admin_url('admin-post.php')),
							'vtc_comm_delete_person_' . $person->id
						);
						$groups = isset($group_names[intval($person->id)]) ? $group_names[intval($person->id)] : array();
						?>
						<tr>
							<td><a href="<?php echo esc_url($edit_url); ?>"><strong><?php echo esc_html($person->name); ?></strong></a></td>
							<td>
								<?php if ($person->email) : ?>
									<?php echo esc_html($person->email); ?>
								<?php else : ?>
									<span class="vtc-comm-warning">Geen e-mailadres</span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html(implode(', ', $groups)); ?></td>
							<td class="vtc-comm-actions">
								<a href="<?php echo esc_url($edit_url); ?>">Bewerken</a> |
								<a href="<?php echo esc_url($delete_url); ?>" class="vtc-comm-delete" onclick="return confirm('Deze persoon verwijderen? Hij of zij gaat dan ook uit alle groepen.');">Verwijderen</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="vtc-comm-muted"><?php echo count($persons); ?> perso(o)n(en)</p>
		<?php endif; ?>
	</div>
	<?php
}

/*
 * ------------------------------------------------------------
 * The form
 * ------------------------------------------------------------
 */

// $person = the person to edit, or null for a new one
function vtc_comm_page_person_form($person) {
	$channels = vtc_comm_channels();
	$groups = vtc_comm_get_groups();

	$name = $person ? $person->name : '';
	$addresses = $person ? vtc_comm_get_person_addresses($person->id) : array();
	$group_ids = $person ? vtc_comm_get_person_group_ids($person->id) : array();

	// When coming from a group page with &group=3, that group is already ticked
	if (!$person && isset($_GET['group'])) {
		$group_ids = array(intval($_GET['group']));
	}

	// After an error, show what was typed instead of the saved values
	$typed = vtc_comm_get_typed_values();
	if ($typed && isset($typed['person_name'])) {
		$name = $typed['person_name'];
		$addresses = $typed['addresses'];
		$group_ids = $typed['group_ids'];
	}
	?>
	<div class="wrap">
		<h1><?php echo $person ? 'Persoon bewerken' : 'Nieuwe persoon'; ?></h1>
		<p><a href="<?php echo esc_url(vtc_comm_persons_url()); ?>">&larr; Alle personen</a></p>

		<?php vtc_comm_show_message(); ?>

		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="vtc_comm_save_person">
			<input type="hidden" name="person_id" value="<?php echo esc_attr($person ? $person->id : 0); ?>">
			<?php wp_nonce_field('vtc_comm_save_person'); ?>

			<table class="form-table">
				<tr>
					<th><label for="vtc-comm-person-name">Naam</label></th>
					<td>
						<input type="text" id="vtc-comm-person-name" name="name" class="regular-text" value="<?php echo esc_attr($name); ?>" maxlength="255" required>
						<p class="description">Komt in het bericht op de plek van <code>{{naam}}</code>.</p>
					</td>
				</tr>

				<?php foreach ($channels as $key => $channel) : ?>
					<tr>
						<th><label for="vtc-comm-address-<?php echo esc_attr($key); ?>"><?php echo esc_html($channel['label']); ?></label></th>
						<td>
							<input type="<?php echo $key == 'email' ? 'email' : 'text'; ?>" id="vtc-comm-address-<?php echo esc_attr($key); ?>" name="addresses[<?php echo esc_attr($key); ?>]" class="regular-text" value="<?php echo esc_attr(isset($addresses[$key]) ? $addresses[$key] : ''); ?>" maxlength="255" <?php echo $key == 'email' ? 'required' : ''; ?>>
						</td>
					</tr>
				<?php endforeach; ?>

				<tr>
					<th>Groepen</th>
					<td>
						<?php if (empty($groups)) : ?>
							<p>Er zijn nog geen groepen. <a href="<?php echo esc_url(admin_url('admin.php?page=vtc-comm-groups&new=1')); ?>">Maak een groep</a>.</p>
						<?php else : ?>
							<div class="vtc-comm-checklist">
								<?php foreach ($groups as $group) : ?>
									<label>
										<input type="checkbox" name="group_ids[]" value="<?php echo esc_attr($group->id); ?>" <?php checked(in_array(intval($group->id), array_map('intval', $group_ids), true)); ?>>
										<?php echo esc_html($group->name); ?>
									</label>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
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

/*
 * ------------------------------------------------------------
 * Saving and deleting
 * ------------------------------------------------------------
 */

function vtc_comm_handle_save_person() {
	vtc_comm_check_permission();
	check_admin_referer('vtc_comm_save_person');

	$id = isset($_POST['person_id']) ? intval($_POST['person_id']) : 0;

	if ($id > 0 && !vtc_comm_get_person($id)) {
		vtc_comm_redirect(vtc_comm_persons_url());
	}

	$name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
	$typed_addresses = isset($_POST['addresses']) && is_array($_POST['addresses']) ? wp_unslash($_POST['addresses']) : array();
	$group_ids = isset($_POST['group_ids']) && is_array($_POST['group_ids']) ? array_map('intval', $_POST['group_ids']) : array();

	// Check every address with its channel. An empty field is allowed, except for email.
	$addresses = array();
	$typed = array('person_name' => $name, 'addresses' => array(), 'group_ids' => $group_ids);
	$error = '';

	foreach (vtc_comm_channels() as $channel => $settings) {
		$raw = isset($typed_addresses[$channel]) ? sanitize_text_field($typed_addresses[$channel]) : '';
		$typed['addresses'][$channel] = $raw;

		$clean = $raw == '' ? '' : vtc_comm_validate_address($channel, $raw);
		if ($raw != '' && $clean == '') {
			$error = 'Dit is geen geldig ' . strtolower($settings['label']) . 'adres: ' . $raw;
		}

		$addresses[$channel] = $clean;
	}

	if ($name == '') {
		$error = 'Vul een naam in.';
	} elseif ($error == '' && $addresses['email'] == '') {
		$error = 'Vul een e-mailadres in.';
	} elseif (mb_strlen($name) > 255) {
		$error = 'De naam is te lang.';
	}

	if ($error != '') {
		vtc_comm_set_typed_values($typed);
		vtc_comm_set_notice('error', $error);
		vtc_comm_redirect(vtc_comm_persons_url($id > 0 ? array('edit' => $id) : array('new' => 1)));
	}

	$result = vtc_comm_save_person($name, $id);

	if (is_wp_error($result)) {
		vtc_comm_set_typed_values($typed);
		vtc_comm_set_notice('error', $result->get_error_message());
		vtc_comm_redirect(vtc_comm_persons_url($id > 0 ? array('edit' => $id) : array('new' => 1)));
	}

	foreach ($addresses as $channel => $address) {
		vtc_comm_set_person_address($result, $channel, $address);
	}

	vtc_comm_set_person_groups($result, $group_ids);

	vtc_comm_set_notice('success', $name . ' is opgeslagen.');
	vtc_comm_redirect(vtc_comm_persons_url());
}

add_action('admin_post_vtc_comm_save_person', 'vtc_comm_handle_save_person');

function vtc_comm_handle_delete_person() {
	vtc_comm_check_permission();

	$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
	check_admin_referer('vtc_comm_delete_person_' . $id);

	$person = vtc_comm_get_person($id);

	if ($person) {
		vtc_comm_delete_person($id);
		vtc_comm_set_notice('success', $person->name . ' is verwijderd.');
	}

	vtc_comm_redirect(vtc_comm_persons_url());
}

add_action('admin_post_vtc_comm_delete_person', 'vtc_comm_handle_delete_person');
