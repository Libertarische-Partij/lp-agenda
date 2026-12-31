# LP Agenda

Herhalende evenementen voor de gratis versie van The Events Calendar. Maak van één evenement een reeks, bijvoorbeeld elke laatste donderdag van de maand.

Onderdeel van de website [stemlp.nl](https://stemlp.nl) van de Libertaire Partij.

## Een reeks maken

1. Maak het eerste evenement en sla het op.
2. Kies rechts in de editor bij **Herhaling** hoe vaak het terugkomt en klik op **Datums bekijken**.
3. Haal het vinkje weg bij datums die niet doorgaan en klik op **… datums maken**.

Mogelijk zijn: elke week, elke maand op dezelfde weekdag (tweede vrijdag), op de laatste weekdag (laatste donderdag) of op dezelfde datum. Met een interval kan het ook om de 2 of meer weken of maanden. Per keer maak je hoogstens 60 datums.

## Een reeks aanpassen

- **Eén datum:** bewerk dat evenement zoals elk ander evenement.
- **Deze en latere datums:** bewerk en bewaar het evenement en klik op **Neem dit evenement over op latere datums**. Wat op latere datums apart is aangepast, wordt overschreven. Datum, status en annulering blijven per evenement gelijk.
- **Verlengen:** kies opnieuw een herhaling. Datums die al bestaan worden overgeslagen.
- **Stoppen:** met **Latere datums naar de prullenbak**.

## Op de site

- Lijst, widget en `[lp_events]` op de homepage: alleen de eerstvolgende datum van elke reeks.
- Maand- en dagweergave, afgelopen evenementen en de agenda-feed: alle datums.
- Op de pagina van een evenement: de herhaling en de eerstvolgende andere datums.

Elke datum is een gewoon evenement. Zet je de plugin uit, dan blijven alle datums bestaan en staan ze allemaal in de lijst.

## Aanmeldingen en statistieken

- Staat er een Gravity Forms-formulier in een evenement, dan bewaart LP Agenda bij elke nieuwe inzending het evenement en de datum. In **Formulieren → Inzendingen** is dat de kolom *Evenement*; je kunt erop filteren en hij gaat mee in een export. Het formulier zelf verandert niet.
- **Evenementen → Statistieken** toont per jaar het aantal evenementen, aanmeldingen en aanwezigen, per categorie, tag en maand. De opkomst vul je daar na afloop in.

## Techniek

- `includes/regels.php`: datums berekenen. Test: `php tests/regels-test.php`.
- `includes/reeks.php`: datums maken en bijwerken via de functies van The Events Calendar.
- `includes/beheer.php` en `beheer.js`: het vak in de editor.
- `includes/weergave.php`: wat bezoekers zien.
- `includes/aanmeldingen.php`: koppeling met Gravity Forms.
- `includes/statistieken.php`: de statistiekenpagina.

## Updates

De plugin haalt updates zelf van GitHub. Verhoog het versienummer in `lp-agenda.php` (kop *Version* én `LP_AGENDA_VERSION`) en merge naar `main`; de workflow *Release* maakt dan een release met `lp-agenda.zip`. Zonder nieuw versienummer komt er geen release.

## Licentie

GPL-2.0-or-later
