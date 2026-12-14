# VTC Communicatie

WordPress plugin voor VTC Woerden waarmee andere VTC plugins (zoals [VTC Taken](https://github.com/VTC-Woerden/wp-plugin-taken)) berichten naar groepen en personen sturen. Berichten worden in een wachtrij gezet en elke ochtend om 08:00 verstuurd.

Het volledige ontwerp staat in [PLAN.md](PLAN.md).

## Wat zit erin

- **Communicatie > Overzicht**: alle verstuurde en mislukte e-mails, met filters (status, template, groep of persoon, datum), de e-mail zelf bekijken, en mislukte e-mails opnieuw versturen (los of allemaal tegelijk). Bovenaan de berichten met problemen van de laatste 30 dagen (template bestaat niet, team niet gekoppeld, groep zonder leden). Na het oplossen van een probleem zet **Opnieuw proberen** het bericht terug in de wachtrij; wie het al gekregen heeft, krijgt het niet nog een keer. Een rood getal in het menu toont hoeveel e-mails de laatste 7 dagen mislukt zijn.

- **Communicatie > Personen**: iedereen die berichten kan krijgen (naam + e-mailadres). Een persoon kan in meerdere groepen zitten.
- **Communicatie > Groepen**: groepen van personen, bijvoorbeeld "Bestuur" of "Heren 2". Een groep kan aan een team gekoppeld worden; berichten die een plugin naar dat team stuurt, gaan dan naar de groep. Voor jeugdteams zet je de coaches in de groep.
- **Communicatie > Wachtrij**: berichten die nog verstuurd worden, met per ontvanger hoeveel mensen het krijgen en waarschuwingen (template bestaat niet, team niet gekoppeld, groep zonder leden), verwijderen, en de knop **Nu verwerken** om alles meteen te versturen.
- **Versturen**: elke 5 minuten verstuurt de plugin wat aan de beurt is. Een mislukte e-mail wordt na 5 en na 15 minuten opnieuw geprobeerd; na 3 pogingen krijgt hij de status *mislukt*. Elke run stopt na 20 seconden (de rest gaat 5 minuten later), zodat de PHP-tijdslimiet van de hosting niet wordt geraakt. Elke e-mail heeft naast HTML ook een platte-tekstversie. Berichten en e-mails worden een jaar bewaard.
- **Communicatie > Templates**: templates maken met onderwerp, opgemaakte tekst en placeholders (`{{naam}}`, `{{email}}`, `{{groep}}`, `{{team}}`, `{{inhoud}}` en alles wat de plugin meestuurt). Met een voorbeeld en een knop om een test naar jezelf te sturen.
- **Communicatie > Instellingen**: afzendernaam, logo, kleur en voettekst van alle e-mails. Afzenderadres is altijd `noreply@` + het domein van de site.
- De tabellen voor personen, groepen, adressen, templates, berichten en verzendingen.
- Recht `vtc_manage_communication`, alleen voor beheerders.

## Functies voor andere plugins (API)

Alle functies die andere plugins mogen gebruiken staan in [api.php](api.php), met uitleg en voorbeelden. Die blijven in latere versies hetzelfde werken. Alle andere `vtc_comm_` functies zijn intern en kunnen veranderen.

| functie | wat |
|---|---|
| `vtc_comm_queue($template_key, $recipients, $data, $source)` | zet een bericht in de wachtrij |
| `vtc_comm_template_exists($template_key)` | bestaat deze template? |
| `vtc_comm_next_send_time()` | wanneer een bericht uitgaat, bijvoorbeeld `2026-12-06 08:00:00` |
| `vtc_comm_get_recipients()` | alle groepen en personen (sleutel, naam, gekoppeld team, aantal mensen), zonder e-mailadressen |
| `vtc_comm_check_recipient($key)` | wie een bericht nu zou krijgen, en zo niet: waarom niet |
| `vtc_comm_get_linked_teams()` | welke teams aan een groep gekoppeld zijn (`team_id => groepsnaam`) |
| `vtc_comm_preview($template, $ontvanger, $data)` | de e-mail zoals die eruit gaat zien (onderwerp en HTML), zonder iets te versturen (versie 2) |
| `vtc_comm_send_test($template, $ontvanger, $data, $adres)` | die e-mail nu meteen naar één adres sturen, met `[Test]` ervoor; de echte ontvangers krijgen niets (versie 2) |

Uitbreiden kan met de filters `vtc_comm_channels` (een kanaal naast e-mail) en `vtc_comm_entity_types` (een nieuw soort ontvanger).

Controleer eerst of de plugin actief is. `VTC_COMM_API_VERSION` gaat omhoog als er een functie bijkomt:

```php
if (defined('VTC_COMM_API_VERSION') && VTC_COMM_API_VERSION >= 1) {
	$check = vtc_comm_check_recipient('team:' . $team_id);
	if (!$check['ok']) {
		// Waarschuw de beheerder: $check['problem']
	}
}
```

## Een bericht versturen vanuit een andere plugin

```php
if (defined('VTC_COMM_API_VERSION')) {
	vtc_comm_queue('bardienst', array('team:' . $team_id), array(
		'inhoud' => $text,   // platte tekst, komt op de plek van {{inhoud}}
		'datum'  => $date,   // elke extra waarde wordt {{datum}}, {{tijd}}, ...
	), 'taken');
}
```

Ontvangers schrijf je als `type:id`:

- `person:5`: één persoon
- `group:3`: alle personen in groep 3
- `team:14`: de groep die aan team 14 gekoppeld is (een post van het `teams` post type). Zo hoeft de Taken plugin niets van groepen te weten.

Iemand die via meerdere ontvangers in hetzelfde bericht zit, krijgt het maar één keer.

Geeft het id van het bericht terug, of een `WP_Error` als de invoer niet klopt. Het bericht gaat de eerstvolgende ochtend om 08:00 uit (tijdzone van de site).

## Productie: cron instellen

WordPress voert geplande taken (WP-Cron) alleen uit als iemand de site bezoekt. Zet daarom op productie:

1. In `wp-config.php`: `define('DISABLE_WP_CRON', true);`
2. Bij TransIP een cronjob die elke 5 minuten deze URL aanroept: `https://<site>/wp-cron.php?doing_wp_cron`

## Deployen

Net als bij VTC Taken: de GitHub Action **deploy** (handmatig starten) zet de plugin via SFTP op de server. Nodig zijn de secrets `SFTP_HOST`, `SFTP_PORT`, `SFTP_USER`, `SFTP_PASSWORD` en `SFTP_REMOTE_DIR` (de map van deze plugin op de server).

## Vereisten

- Het `teams` post type (komt uit het thema van de website), alleen om groepen aan teams te koppelen.

## Database

| tabel | inhoud |
|---|---|
| `wp_vtc_comm_persons` | personen |
| `wp_vtc_comm_groups` | groepen, optioneel gekoppeld aan een team |
| `wp_vtc_comm_group_members` | wie in welke groep zit |
| `wp_vtc_comm_addresses` | het e-mailadres van elke persoon (later ook andere kanalen) |
| `wp_vtc_comm_templates` | templates |
| `wp_vtc_comm_messages` | berichten van andere plugins |
| `wp_vtc_comm_deliveries` | één e-mail per adres, met status |
