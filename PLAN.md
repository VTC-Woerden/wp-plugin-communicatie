# VTC Communicatie — plan

One plugin that every other VTC plugin uses to send messages to club members.
Other plugins say **what** goes to **whom**; this plugin knows **how** to reach them,
when to send, and what was sent.

Code style: plain PHP with `vtc_comm_` prefixed functions, no classes, same file
layout as `wp-plugin-taken` (`plugin.php`, `install.php`, `database.php`, `admin-*.php`).
All texts in the admin and in the emails are in Dutch.

---

## 1. Scope

**In scope (version 1)**

- Transactional messages only (task reminders, bar schedule, match changes).
- One way: members cannot reply through the plugin.
- Recipients are *entities*: persons and groups of persons. A group can be linked to a team.
- One channel: email, through `wp_mail()`. Built so more channels can be added.
- Templates made by hand in the admin: subject, styled body, placeholders.
- One queue: everything queued is sent at the next 08:00 run.
- Retry after a few minutes; overview page with all sent and failed emails.
- Messages kept for one year, visible to admins only.

**Out of scope (for now)**

- Newsletters, digests (grouping several messages into one email).
- Opt-out by members (handled by hand when a member contacts the club).
- Parents as separate contacts (for youth teams the coaches are the contacts).
- Other channels (WhatsApp, SMS, push), consent for those channels.
- Urgent "send now" messages.
- Opens, clicks or bounce tracking ("sent" is enough).
- Test or sandbox logic on production (testing happens locally; Local catches all
  mail in Mailpit).

---

## 2. Core ideas

### Entities and addresses

A message is sent to an entity, written as `type:id`:

- `person:5`: one person;
- `group:3`: every person in group 3;
- `team:123`: the group linked to team 123 (123 = the ID of a post of the `teams`
  post type, the same ID `wp_vtc_tasks.team_id` uses). A team without a linked
  group gets nothing, and the message shows that as a problem.

There is no member table in the site, so this plugin keeps its own address book:
an admin enters **persons** (name + email) once, and puts them in **groups**
("Bestuur", "Heren 2", …). A person can be in several groups. For a youth team the
group holds the coaches; for a senior team for example the captain and the coach.

Addresses are stored per person and channel, so `whatsapp` can later be another
channel without a redesign.

### Template key plus data

The calling plugin does not build the email. It sends:

- a **template key** (for example `bardienst`),
- the **recipients** (for example `['team:123']`),
- **data**: the body text (`inhoud`, plain text) and any extra values
  (for example `datum`, `tijd`).

The template (made in the admin) decides the subject, the layout and where the
body goes.

### One queue, one worker

Every message gets a `send_after` time: the next 08:00 (Europe/Amsterdam).
A queued message at 07:30 goes out at 08:00 the same day; one queued at 08:10
goes out the next morning.

One worker runs every 5 minutes. It sends everything that is due: new messages
whose `send_after` has passed, and failed emails whose next retry is due.
So the 08:00 moment is just a date stored on the message, not a separate job.
Adding "send now" later only means setting `send_after` to now.

---

## 3. Data model

All tables use the WordPress prefix, created with `dbDelta()` in `install.php`,
with a `VTC_COMM_DB_VERSION` constant like the taken plugin.

### `wp_vtc_comm_persons`

| column | type | notes |
|---|---|---|
| id | bigint, auto increment | |
| name | varchar(255) | used for `{{naam}}` |
| created_at | datetime | |

### `wp_vtc_comm_groups`

| column | type | notes |
|---|---|---|
| id | bigint, auto increment | |
| name | varchar(255) | used for `{{groep}}` |
| team_id | bigint, null | the linked team post; at most one group per team |
| created_at | datetime | |

### `wp_vtc_comm_group_members`

`group_id` + `person_id`, primary key on both.

### `wp_vtc_comm_addresses` — the address book

| column | type | notes |
|---|---|---|
| id | bigint, auto increment | |
| entity_type | varchar(30) | always `person` for now |
| entity_id | bigint | the person ID |
| channel | varchar(30) | `email` (later `whatsapp`, …) |
| address | varchar(255) | the email address |
| name | varchar(255) | |
| created_at | datetime | |

Key on `(entity_type, entity_id)`. One address per person and channel.

### `wp_vtc_comm_templates`

| column | type | notes |
|---|---|---|
| id | bigint, auto increment | |
| template_key | varchar(100), unique | what calling plugins use, e.g. `bardienst` |
| name | varchar(255) | name shown in the admin |
| subject | varchar(255) | may contain placeholders |
| body | longtext | HTML from the editor, contains `{{inhoud}}` and other placeholders |
| updated_at | datetime | |

### `wp_vtc_comm_messages` — one row per request from a plugin

| column | type | notes |
|---|---|---|
| id | bigint, auto increment | |
| template_key | varchar(100) | |
| recipients | text | JSON list, e.g. `["team:123","team:130"]` |
| data | longtext | JSON with the values from the calling plugin |
| source | varchar(50) | which plugin sent it, e.g. `taken` |
| status | varchar(20) | `queued` → `processed` / `error` |
| error | text, null | e.g. "Template bestaat niet" or "Geen adressen voor team H2" |
| send_after | datetime | next 08:00 |
| created_at | datetime | |

Key on `(status, send_after)`.

### `wp_vtc_comm_deliveries` — one row per email to one address

| column | type | notes |
|---|---|---|
| id | bigint, auto increment | |
| message_id | bigint | |
| entity_type, entity_id | | which entity this address came from |
| channel | varchar(30) | |
| address | varchar(255) | |
| name | varchar(255) | |
| subject | varchar(255) | rendered, so the overview shows exactly what was sent |
| body | longtext | rendered HTML |
| status | varchar(20) | `queued` → `sent` / `retry` / `failed` |
| attempts | tinyint | |
| next_attempt_at | datetime, null | |
| last_error | text, null | |
| sent_at | datetime, null | |
| created_at | datetime | |

Keys on `message_id` and `(status, next_attempt_at)`.

Subject and body are rendered once, when the message is processed, using the
template and addresses as they are **at that moment** (08:00). Retries and the
"Opnieuw versturen" button send the stored version.

---

## 4. Public functions for other plugins

All public functions live in `api.php`; everything else is internal. `VTC_COMM_API_VERSION`
goes up when a function is added; existing functions keep working the same way.
Besides `vtc_comm_queue()` (below): `vtc_comm_template_exists()`, `vtc_comm_next_send_time()`,
`vtc_comm_get_recipients()` (groups and persons, no email addresses),
`vtc_comm_check_recipient($key)` (who would get it now, or why nobody) and
`vtc_comm_get_linked_teams()`.

```php
/*
 * Queues a message. It is sent at the next 08:00.
 *
 * $template_key = the key of a template made in the admin, e.g. 'bardienst'
 * $recipients   = list of entities, e.g. array('team:123', 'team:130')
 * $data         = array('inhoud' => 'plain text body', 'datum' => '...', ...)
 * $source       = name of the calling plugin, e.g. 'taken'
 *
 * Returns the message id, or a WP_Error when the input is wrong.
 */
vtc_comm_queue($template_key, $recipients, $data, $source);
```

In a calling plugin, always check that the plugin is active:

```php
if (function_exists('vtc_comm_queue')) {
	vtc_comm_queue('bardienst', array('team:' . $team_id), array(
		'inhoud' => $text,
		'datum'  => $date,
	), 'taken');
}
```

`vtc_comm_queue()` only checks the input (template key filled, recipients in
`type:id` form) and saves the message. It does **not** check whether the template
or addresses exist yet. That happens at 08:00, so a template can still be fixed in
the evening. Problems then show up on the overview page.

---

## 5. Templates and styling

### Placeholders

Written as `{{name}}`, in the subject and the body.

| placeholder | value |
|---|---|
| `{{naam}}` | name of the person |
| `{{email}}` | the email address |
| `{{groep}}` | name of the group (empty for a message to one person) |
| `{{team}}` | title of the team linked to the group (empty when there is none) |
| `{{inhoud}}` | the body from the calling plugin |
| `{{anything}}` | any other key in `$data` |

Rules:

- Every value is escaped with `esc_html()`. Calling plugins can never inject HTML.
- `{{inhoud}}` is plain text: escaped, then `wpautop()` turns blank lines into
  paragraphs and line breaks into `<br>`.
- The subject is plain text (tags removed).
- An unknown placeholder is replaced by an empty string. It does not count as a
  failure; the template preview shows a warning for it instead.

### Layout

One shared layout for all emails, set on the Instellingen page:

- logo, main colour, footer text
  (e.g. "Dit is een automatisch bericht van VTC Woerden. Je kunt hier niet op antwoorden.").
- Built as a simple table layout with inline CSS, because many email programs
  ignore `<style>` blocks.
- The template body is placed inside this layout.

### Template editor

- Fields: key, name, subject, body (`wp_editor()`, the normal WordPress editor).
- A list of available placeholders next to the editor.
- **Voorbeeld** (preview) with sample data.
- **Test versturen** to the logged-in admin's own address (on Local it ends up in
  Mailpit).

The key cannot be changed after saving, because plugins depend on it.

---

## 6. Channels (extensible)

Channels are registered with a filter, so a later plugin or update can add one:

```php
add_filter('vtc_comm_channels', function ($channels) {
	$channels['email'] = array(
		'label' => 'E-mail',
		'send'  => 'vtc_comm_send_email', // ($address, $name, $subject, $html) → true or WP_Error
	);
	return $channels;
});
```

**Email channel** (`vtc_comm_send_email`):

- `wp_mail()` with `Content-Type: text/html; charset=UTF-8`.
- From: `noreply@<domain>`, from name: "VTC Woerden".
- Listens to the `wp_mail_failed` action to store the real error text.
- Uses what WordPress uses now. When an SMTP or mail service plugin is installed
  later, it takes over `wp_mail()`; this plugin doesn't change.

## 7. Entity types (extensible)

Also registered with a filter (`vtc_comm_entity_types`). Built in: `person`, `group`, `team`.

```php
$types['group'] = array(
	'label'   => 'Groep',
	'title'   => 'vtc_comm_group_title',   // (id) → "Bestuur", or '' when it does not exist
	'resolve' => 'vtc_comm_resolve_group', // (id) → who gets it, see vtc_comm_resolve_entity()
);
```

`resolve` returns the recipients (name, channel, address), the values for
`{{groep}}` and `{{team}}`, and a problem text when nobody gets it.
`team` resolves to its linked group, so from there on it is a normal group message.
Teams come from the `teams` post type (sub teams included, shown indented).

---

## 8. The worker (every 5 minutes)

1. **Lock.** Stop if another run is busy (lock option with a 10 minute expiry).
2. **Process due messages** (`status = queued`, `send_after <= now`), per message:
   - template missing → message `error`, stop with this message;
   - resolve each entity to its persons' addresses; nobody (team not linked, group
     without members, person without email) → note in the message error, continue
     with the other entities;
   - remove duplicate addresses within the message (same channel + address), and skip
     addresses that already have a delivery for this message — so processing the same
     message again (after a crash, or "Opnieuw proberen") never sends anything twice;
   - subject and name are cut to 255 characters; a delivery that cannot be saved is
     noted in the message error;
   - render subject and body per address, create a delivery row (`queued`);
   - message → `processed`.
3. **Send due deliveries** (`queued`, or `retry` with `next_attempt_at <= now`),
   at most 100 per run and stopping after 20 seconds (more simply go in the next run,
   5 minutes later), with a plain-text part next to the HTML:
   - success → `sent`, `sent_at` = now;
   - failure → `attempts + 1`, store the error;
     - attempt 1 failed → `retry` in 5 minutes,
     - attempt 2 failed → `retry` in 15 minutes,
     - attempt 3 failed → `failed` (stays on the overview page).
4. **Release the lock.**

A separate daily job deletes messages and deliveries older than 365 days.

### Cron

- The plugin registers a 5-minute WP-Cron schedule and the two events on activation,
  and removes them on deactivation.
- **Production (TransIP):** a TransIP cron job every 5 minutes calls
  `https://<site>/wp-cron.php?doing_wp_cron`, and `wp-config.php` gets
  `define('DISABLE_WP_CRON', true);` so nothing depends on visitors.
- **Local:** normal WP-Cron (runs on page visits) plus an admin button
  **Nu verwerken** that runs the worker immediately, ignoring `send_after`.
  This button is also handy on production after fixing a template.

---

## 9. Admin screens

Menu **Communicatie**, only for users with the capability `vtc_manage_communication`
(given to administrators on activation).

1. **Overzicht** — all deliveries, newest first.
   - Filters: status, template, group or person, date.
   - Columns: date, template, group/person, name/address, status, attempts, error.
   - Click to see the email exactly as sent.
   - Button **Opnieuw versturen** on failed deliveries (resets attempts, back to `queued`).
   - Above the list: messages with status `error` (missing template, team not linked, group without members).
   - Number of failed deliveries shown as a bubble next to the menu item.
2. **Berichten in wachtrij** — messages that will go out at the next 08:00, with
   **Verwijderen** and the **Nu verwerken** button.
3. **Templates** — list, add, edit, preview, test send.
4. **Personen** — all persons with their email and groups; add, edit, delete, search.
5. **Groepen** — all groups with linked team and number of members; add, edit, delete.
   A team can be linked to one group only. Groups without members are marked.
6. **Instellingen** — layout (logo, colour, footer), from name.

---

## 10. Build order

1. **Basis** — plugin skeleton, `install.php` with the four tables, capability,
   `Adressen` screen.
2. **Queue** — `vtc_comm_queue()`, `send_after` calculation, `Berichten in wachtrij` screen.
3. **Templates** — template screens, placeholder rendering, layout, preview, test send.
4. **Sending** — channel registry, email channel, worker, retries, cron, lock,
   `Nu verwerken` button.
5. **Overzicht** — delivery list, filters, view email, resend, failed bubble,
   one-year cleanup.
5b. **Personen and groepen** — replaced the per-team address list: persons, groups
   (optionally linked to a team), `person:`/`group:`/`team:` recipients (DB version 1.1).
6. **First user: taken** — make template `bardienst` by hand, link the team groups,
   let `wp-plugin-taken` call `vtc_comm_queue()` with `team:<id>`.
7. **Production** — TransIP cron, `DISABLE_WP_CRON`, check SPF/DKIM/DMARC for the
   `noreply@` sender, send a real test to yourself.

Each step can be tested locally on its own with Mailpit.

---

## 11. Later

- SMTP or a mail service (Brevo, Mailgun, Postmark) for better delivery.
  Check how production sends mail now before members rely on it.
- Fill persons from a member table or Sportlink instead of by hand.
- Opt-out per member and per message type.
- "Send now" for urgent messages (`send_after` = now).
- Digest: one email per address with all of that morning's messages.
- More channels (WhatsApp, SMS, push).
