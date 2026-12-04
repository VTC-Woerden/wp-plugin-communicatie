<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Page: Communicatie > Groepen
 *
 * Without parameters: the list of groups.
 * With &edit=3: the form to edit group 3. With &new=1: the form for a new group.
 *
 * A group is a list of persons, for example 'Bestuur' or 'Heren 2'.
 * A group can be linked to a team (a post of the 'teams' post type). Plugins that send to that
 * team ('team:14', like the Taken plugin) then reach the persons in this group.
 */

function vtc_comm_groups_menu() {
	add_submenu_page('vtc-comm', 'Groepen', 'Groepen', VTC_COMM_CAPABILITY, 'vtc-comm-groups', 'vtc_comm_page_groups');
}

// Priority 14: see the menu order in admin.php
add_action('admin_menu', 'vtc_comm_groups_menu', 14);

// The URL of the Groepen page, optionally with extra parameters
function vtc_comm_groups_url($extra = array()) {
	return add_query_arg(array_merge(array('page' => 'vtc-comm-groups'), $extra), admin_url('admin.php'));
}

function vtc_comm_page_groups() {
	if (isset($_GET['edit'])) {
		$group = vtc_comm_get_group(intval($_GET['edit']));

		if ($group) {
			vtc_comm_page_group_form($group);
			return;
		}
	}

	if (isset($_GET['new'])) {
		vtc_comm_page_group_form(null);
		return;
	}

	vtc_comm_page_group_list();
}

/*
 * ------------------------------------------------------------
 * The list
 * ------------------------------------------------------------
 */

function vtc_comm_page_group_list() {
	$groups = vtc_comm_get_groups();
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline">Groepen</h1>
		<a href="<?php echo esc_url(vtc_comm_groups_url(array('new' => 1))); ?>" class="page-title-action">Nieuwe groep</a>
		<hr class="wp-header-end">

		<p>Een groep krijgt een bericht op het e-mailadres van iedere <a href="<?php echo esc_url(vtc_comm_persons_url()); ?>">persoon</a> in de groep. Koppel een groep aan een team, dan komen berichten van de Taken plugin voor dat team bij deze groep.</p>

		<?php vtc_comm_show_message(); ?>

		<?php if (empty($groups)) : ?>
			<p>Er zijn nog geen groepen.</p>
		<?php else : ?>
			<table class="wp-list-table widefat striped vtc-comm-table">
				<thead>
					<tr>
						<th>Naam</th>
						<th>Team</th>
						<th>Leden</th>
						<th>Voor plugins</th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($groups as $group) : ?>
						<?php
						$edit_url = vtc_comm_groups_url(array('edit' => $group->id));
						$delete_url = wp_nonce_url(
							add_query_arg(array('action' => 'vtc_comm_delete_group', 'id' => $group->id), admin_url('admin-post.php')),
							'vtc_comm_delete_group_' . $group->id
						);
						$team = $group->team_id ? vtc_comm_team_title($group->team_id) : '';
						?>
						<tr>
							<td><a href="<?php echo esc_url($edit_url); ?>"><strong><?php echo esc_html($group->name); ?></strong></a></td>
							<td><?php echo esc_html($team); ?></td>
							<td>
								<?php if (intval($group->members) == 0) : ?>
									<span class="vtc-comm-warning">Geen leden</span>
								<?php else : ?>
									<?php echo intval($group->members); ?>
								<?php endif; ?>
							</td>
							<td>
								<code>group:<?php echo intval($group->id); ?></code>
								<?php if ($group->team_id) : ?>
									of <code>team:<?php echo intval($group->team_id); ?></code>
								<?php endif; ?>
							</td>
							<td class="vtc-comm-actions">
								<a href="<?php echo esc_url($edit_url); ?>">Bewerken</a> |
								<a href="<?php echo esc_url($delete_url); ?>" class="vtc-comm-delete" onclick="return confirm('Deze groep verwijderen? De personen blijven bestaan.');">Verwijderen</a>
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

// $group = the group to edit, or null for a new one
function vtc_comm_page_group_form($group) {
	$persons = vtc_comm_get_persons();

	$name = $group ? $group->name : '';
	$team_id = $group ? intval($group->team_id) : 0;
	$member_ids = $group ? vtc_comm_get_group_member_ids($group->id) : array();

	// After an error, show what was typed instead of the saved values
	$typed = vtc_comm_get_typed_values();
	if ($typed && isset($typed['group_name'])) {
		$name = $typed['group_name'];
		$team_id = $typed['team_id'];
		$member_ids = $typed['member_ids'];
	}
	?>
	<div class="wrap">
		<h1><?php echo $group ? 'Groep bewerken' : 'Nieuwe groep'; ?></h1>
		<p><a href="<?php echo esc_url(vtc_comm_groups_url()); ?>">&larr; Alle groepen</a></p>

		<?php vtc_comm_show_message(); ?>

		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="vtc_comm_save_group">
			<input type="hidden" name="group_id" value="<?php echo esc_attr($group ? $group->id : 0); ?>">
			<?php wp_nonce_field('vtc_comm_save_group'); ?>

			<table class="form-table">
				<tr>
					<th><label for="vtc-comm-group-name">Naam</label></th>
					<td>
						<input type="text" id="vtc-comm-group-name" name="name" class="regular-text" value="<?php echo esc_attr($name); ?>" maxlength="255" required>
						<p class="description">Komt in het bericht op de plek van <code>{{groep}}</code>.</p>
					</td>
				</tr>
				<tr>
					<th><label for="vtc-comm-group-team">Team</label></th>
					<td>
						<?php vtc_comm_team_select($team_id, $group ? intval($group->id) : 0); ?>
						<p class="description">Optioneel. Berichten die een plugin naar dit team stuurt, gaan naar deze groep.</p>
					</td>
				</tr>
				<tr>
					<th>Leden</th>
					<td>
						<?php if (empty($persons)) : ?>
							<p>Er zijn nog geen personen.</p>
						<?php else : ?>
							<input type="search" class="vtc-comm-member-search" placeholder="Zoek een persoon" aria-label="Zoek een persoon" oninput="vtcCommFilterMembers(this)">
							<div class="vtc-comm-checklist vtc-comm-members">
								<?php foreach ($persons as $person) : ?>
									<label data-search="<?php echo esc_attr(strtolower($person->name . ' ' . $person->email)); ?>">
										<input type="checkbox" name="member_ids[]" value="<?php echo esc_attr($person->id); ?>" <?php checked(in_array(intval($person->id), array_map('intval', $member_ids), true)); ?>>
										<?php echo esc_html($person->name); ?>
										<span class="vtc-comm-muted"><?php echo esc_html($person->email ? $person->email : 'geen e-mailadres'); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
						<p><a href="<?php echo esc_url(vtc_comm_persons_url(array_merge(array('new' => 1), $group ? array('group' => $group->id) : array()))); ?>">Nieuwe persoon toevoegen</a><?php echo $group ? ' (komt direct in deze groep)' : ''; ?></p>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary">Opslaan</button>
			</p>
		</form>
	</div>

	<script>
	// Hides the persons that do not match the search text. Only hides them: ticked persons stay ticked.
	function vtcCommFilterMembers(input) {
		var text = input.value.toLowerCase();
		document.querySelectorAll('.vtc-comm-members label').forEach(function (label) {
			label.style.display = label.getAttribute('data-search').indexOf(text) === -1 ? 'none' : '';
		});
	}
	</script>
	<?php
}

/*
 * A select with all teams. Teams that are linked to another group cannot be chosen.
 * $selected = the team_id that is chosen now (0 = none), $group_id = the group being edited (0 = new)
 */
function vtc_comm_team_select($selected, $group_id) {
	$taken = array();
	foreach (vtc_comm_get_groups() as $group) {
		if ($group->team_id && intval($group->id) != $group_id) {
			$taken[intval($group->team_id)] = $group->name;
		}
	}
	?>
	<select id="vtc-comm-group-team" name="team_id">
		<option value="0">Geen team</option>
		<?php foreach (vtc_comm_team_list() as $team) : ?>
			<?php $other = isset($taken[$team['id']]) ? $taken[$team['id']] : ''; ?>
			<option value="<?php echo esc_attr($team['id']); ?>" <?php selected($selected, $team['id']); ?> <?php disabled($other != ''); ?>>
				<?php echo esc_html(str_repeat('— ', $team['depth']) . $team['title'] . ($other != '' ? ' (gekoppeld aan ' . $other . ')' : '')); ?>
			</option>
		<?php endforeach; ?>
	</select>
	<?php
}

/*
 * ------------------------------------------------------------
 * Saving and deleting
 * ------------------------------------------------------------
 */

function vtc_comm_handle_save_group() {
	vtc_comm_check_permission();
	check_admin_referer('vtc_comm_save_group');

	$id = isset($_POST['group_id']) ? intval($_POST['group_id']) : 0;

	if ($id > 0 && !vtc_comm_get_group($id)) {
		vtc_comm_redirect(vtc_comm_groups_url());
	}

	$name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
	$team_id = isset($_POST['team_id']) ? intval($_POST['team_id']) : 0;
	$member_ids = isset($_POST['member_ids']) && is_array($_POST['member_ids']) ? array_map('intval', $_POST['member_ids']) : array();

	$typed = array('group_name' => $name, 'team_id' => $team_id, 'member_ids' => $member_ids);
	$back = vtc_comm_groups_url($id > 0 ? array('edit' => $id) : array('new' => 1));

	if ($name == '' || mb_strlen($name) > 255) {
		vtc_comm_set_typed_values($typed);
		vtc_comm_set_notice('error', 'Vul een naam in (hoogstens 255 tekens).');
		vtc_comm_redirect($back);
	}

	// Only accept a team that really exists
	if ($team_id > 0 && vtc_comm_team_title($team_id) == '') {
		$team_id = 0;
	}

	$result = vtc_comm_save_group(array('name' => $name, 'team_id' => $team_id), $id);

	if (is_wp_error($result)) {
		vtc_comm_set_typed_values($typed);
		vtc_comm_set_notice('error', $result->get_error_message());
		vtc_comm_redirect($back);
	}

	vtc_comm_set_group_members($result, $member_ids);

	vtc_comm_set_notice('success', 'Groep ' . $name . ' is opgeslagen.');
	vtc_comm_redirect(vtc_comm_groups_url());
}

add_action('admin_post_vtc_comm_save_group', 'vtc_comm_handle_save_group');

function vtc_comm_handle_delete_group() {
	vtc_comm_check_permission();

	$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
	check_admin_referer('vtc_comm_delete_group_' . $id);

	$group = vtc_comm_get_group($id);

	if ($group) {
		vtc_comm_delete_group($id);
		vtc_comm_set_notice('success', 'Groep ' . $group->name . ' is verwijderd.');
	}

	vtc_comm_redirect(vtc_comm_groups_url());
}

add_action('admin_post_vtc_comm_delete_group', 'vtc_comm_handle_delete_group');
