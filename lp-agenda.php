<?php
/**
 * Plugin Name:       LP Agenda
 * Description:       Herhalende evenementen voor The Events Calendar (gratis versie). Maak van één evenement een reeks, bijvoorbeeld elke laatste donderdag van de maand. Elke datum is een gewoon evenement; in de lijst staat alleen de eerstvolgende. Met statistieken van aanmeldingen en opkomst.
 * Version:           1.1.0
 * Update URI:        https://github.com/Libertarische-Partij/lp-agenda
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Libertaire Partij
 * License:           GPL-2.0-or-later
 * Text Domain:       lp-agenda
 */

defined( 'ABSPATH' ) || exit;

const LP_AGENDA_VERSION = '1.1.0';
const LP_AGENDA_BESTAND = __FILE__;
const LP_AGENDA_REEKS   = '_lp_agenda_reeks'; // Kenmerk dat alle datums van een reeks delen.
const LP_AGENDA_TEKST   = '_lp_agenda_tekst'; // Omschrijving, bijv. "Elke tweede vrijdag van de maand".
const LP_AGENDA_REGEL   = '_lp_agenda_regel'; // De gekozen herhaling, om het formulier weer in te vullen.
const LP_AGENDA_MAX     = 60;                 // Hoogste aantal datums per keer.

require_once __DIR__ . '/includes/github-updater.php'; // Updates via GitHub-releases.
require_once __DIR__ . '/includes/regels.php';         // Datums berekenen.
require_once __DIR__ . '/includes/reeks.php';          // Datums maken en bijwerken.
require_once __DIR__ . '/includes/beheer.php';         // Vak "Herhaling" in de editor.
require_once __DIR__ . '/includes/weergave.php';       // Alleen de eerstvolgende in de lijst.
require_once __DIR__ . '/includes/aanmeldingen.php';   // Aanmelding bij de juiste datum.
require_once __DIR__ . '/includes/statistieken.php';   // Evenementen → Statistieken.
