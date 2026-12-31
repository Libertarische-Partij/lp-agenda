<?php
/** Draaien met: php tests/regels-test.php */
const LP_AGENDA_MAX = 60;
require __DIR__ . '/../includes/regels.php';
$fouten = 0;
function check( string $wat, $is, $moet ): void {
	global $fouten;
	$ok = $is === $moet;
	$fouten += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FOUT ' ) . $wat . ( $ok ? '' : "\n  is:   " . json_encode( $is ) . "\n  moet: " . json_encode( $moet ) ) . "\n";
}
$d = static fn( string $s ) => new DateTimeImmutable( $s );
$r = static fn( array $a ) => lp_agenda_regel( $a );

$x = $r( array( 'soort' => 'maand_weekdag', 'aantal' => 4 ) );
check( 'Gelderland, tweede vrijdag', lp_agenda_datums( $d( '2027-01-08 17:00' ), $x ), array( '2027-02-12', '2027-03-12', '2027-04-09', '2027-05-14' ) );
check( 'Gelderland, tekst', lp_agenda_regel_tekst( $d( '2027-01-08' ), $x ), 'Elke tweede vrijdag van de maand' );
check( 'Utrecht, derde vrijdag', lp_agenda_datums( $d( '2027-01-15 19:00' ), $x ), array( '2027-02-19', '2027-03-19', '2027-04-16', '2027-05-21' ) );
$x = $r( array( 'soort' => 'maand_laatste', 'aantal' => 5 ) );
check( 'Amsterdam, laatste donderdag', lp_agenda_datums( $d( '2027-01-28 17:00' ), $x ), array( '2027-02-25', '2027-03-25', '2027-04-29', '2027-05-27', '2027-06-24' ) );
check( 'Niet de laatste', '' !== lp_agenda_regel_fout( $d( '2027-01-08' ), $x ), true );
check( 'Wel de laatste', lp_agenda_regel_fout( $d( '2027-01-28' ), $x ), '' );
check( 'Vijfde weekdag geweigerd', '' !== lp_agenda_regel_fout( $d( '2027-01-29' ), $r( array( 'soort' => 'maand_weekdag' ) ) ), true );
check( 'De 31e slaat korte maanden over', lp_agenda_datums( $d( '2027-01-31' ), $r( array( 'soort' => 'maand_datum', 'aantal' => 3 ) ) ), array( '2027-03-31', '2027-05-31', '2027-07-31' ) );
check( 'Om de 2 weken tot einddatum', lp_agenda_datums( $d( '2027-03-16' ), $r( array( 'soort' => 'week', 'interval' => 2, 'einde' => 'datum', 'tot' => '2027-04-27' ) ) ), array( '2027-03-30', '2027-04-13', '2027-04-27' ) );
check( 'Bestaande datums tellen niet mee', lp_agenda_datums( $d( '2027-01-08' ), $r( array( 'aantal' => 2 ) ), array( '2027-02-12' ) ), array( '2027-03-12', '2027-04-09' ) );
check( 'Schrikkeldag', lp_agenda_datums( $d( '2028-01-29' ), $r( array( 'soort' => 'maand_datum', 'aantal' => 1 ) ) ), array( '2028-02-29' ) );
check( 'Maximum', count( lp_agenda_datums( $d( '2027-01-01' ), $r( array( 'soort' => 'week', 'einde' => 'datum', 'tot' => '2099-01-01' ) ) ) ), 60 );
check( 'Ongeldige einddatum', lp_agenda_regel( array( 'tot' => '2027-02-31' ) )['tot'], '' );
exit( $fouten ? 1 : 0 );
