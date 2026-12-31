<?php
/**
 * Rekenen met herhalingen. Gebruikt geen WordPress-functies, zodat tests/regels-test.php los kan draaien.
 *
 * Een regel is een array:
 *   soort    week | maand_datum | maand_weekdag | maand_laatste
 *   interval 1 = elke week/maand, 2 = elke 2 weken/maanden, enz.
 *   einde    aantal | datum
 *   aantal   aantal nieuwe datums (bij einde = aantal)
 *   tot      Y-m-d, tot en met (bij einde = datum)
 */

/** Maakt van losse invoer een geldige regel. */
function lp_agenda_regel( array $in ): array {
	$soort = (string) ( $in['soort'] ?? '' );
	$tot   = (string) ( $in['tot'] ?? '' );
	$d     = DateTimeImmutable::createFromFormat( '!Y-m-d', $tot );
	return array(
		'soort'    => in_array( $soort, array( 'week', 'maand_datum', 'maand_weekdag', 'maand_laatste' ), true ) ? $soort : 'maand_weekdag',
		'interval' => min( 12, max( 1, (int) ( $in['interval'] ?? 1 ) ) ),
		'einde'    => 'datum' === ( $in['einde'] ?? '' ) ? 'datum' : 'aantal',
		'aantal'   => min( LP_AGENDA_MAX, max( 1, (int) ( $in['aantal'] ?? 12 ) ) ),
		'tot'      => $d && $d->format( 'Y-m-d' ) === $tot ? $tot : '',
	);
}

/** Waarom deze regel niet bij de begindatum past, of '' als hij past. */
function lp_agenda_regel_fout( DateTimeImmutable $basis, array $regel ): string {
	$dag  = lp_agenda_dagnaam( $basis );
	$over = (int) $basis->format( 't' ) - (int) $basis->format( 'j' );
	if ( 'maand_weekdag' === $regel['soort'] && (int) $basis->format( 'j' ) > 28 ) {
		return "Deze datum is de vijfde $dag van de maand, en die is er niet elke maand. Kies \"Elke maand, laatste weekdag\".";
	}
	if ( 'maand_laatste' === $regel['soort'] && $over >= 7 ) {
		return "Deze datum is niet de laatste $dag van de maand. Pas de datum aan of kies een andere herhaling.";
	}
	if ( 'datum' === $regel['einde'] && '' === $regel['tot'] ) {
		return 'Vul een einddatum in.';
	}
	if ( 'datum' === $regel['einde'] && $regel['tot'] <= $basis->format( 'Y-m-d' ) ) {
		return 'De einddatum moet na de datum van dit evenement liggen.';
	}
	return '';
}

/**
 * De nieuwe datums (Y-m-d) na de begindatum. Datums in $bestaand worden overgeslagen en tellen niet mee.
 */
function lp_agenda_datums( DateTimeImmutable $basis, array $regel, array $bestaand = array() ): array {
	$basis = $basis->setTime( 0, 0 );
	$eind  = 'datum' === $regel['einde'] ? $regel['tot'] : '9999-12-31';
	$max   = 'aantal' === $regel['einde'] ? $regel['aantal'] : LP_AGENDA_MAX;
	$dag   = (int) $basis->format( 'j' );
	$week  = (int) ceil( $dag / 7 );
	$naam  = $basis->format( 'l' ); // Engelse dagnaam, voor modify().
	$uit   = array();

	for ( $i = 1; $i <= 1200 && count( $uit ) < $max; $i++ ) {
		$stap = $i * $regel['interval'];
		if ( 'week' === $regel['soort'] ) {
			$d = $basis->modify( "+$stap weeks" );
		} else {
			$maand = $basis->modify( 'first day of this month' )->modify( "+$stap months" );
			if ( 'maand_datum' === $regel['soort'] ) {
				if ( $dag > (int) $maand->format( 't' ) ) {
					continue; // Bijv. de 31e in een maand met 30 dagen: die maand overslaan.
				}
				$d = $maand->modify( '+' . ( $dag - 1 ) . ' days' );
			} elseif ( 'maand_laatste' === $regel['soort'] ) {
				$d = $maand->modify( "last $naam of this month" );
			} else {
				$d = $maand->modify( "first $naam of this month" )->modify( '+' . ( $week - 1 ) . ' weeks' );
			}
		}
		$iso = $d->format( 'Y-m-d' );
		if ( $iso > $eind ) {
			break;
		}
		if ( ! in_array( $iso, $bestaand, true ) ) {
			$uit[] = $iso;
		}
	}
	return $uit;
}

function lp_agenda_dagnaam( DateTimeInterface $d ): string {
	return array( 'zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag' )[ (int) $d->format( 'w' ) ];
}

/** "Elke tweede vrijdag van de maand", "Elke 2 weken op dinsdag", enz. */
function lp_agenda_regel_tekst( DateTimeImmutable $basis, array $regel ): string {
	$n   = $regel['interval'];
	$dag = lp_agenda_dagnaam( $basis );
	if ( 'week' === $regel['soort'] ) {
		return 1 === $n ? "Elke $dag" : "Elke $n weken op $dag";
	}
	if ( 'maand_datum' === $regel['soort'] ) {
		$j = $basis->format( 'j' );
		return 1 === $n ? "Elke maand op de {$j}e" : "Elke $n maanden op de {$j}e";
	}
	$welke = 'maand_laatste' === $regel['soort']
		? 'laatste'
		: array( 1 => 'eerste', 'tweede', 'derde', 'vierde', 'vijfde' )[ (int) ceil( (int) $basis->format( 'j' ) / 7 ) ];
	return 1 === $n ? "Elke $welke $dag van de maand" : "Elke $n maanden op de $welke $dag";
}
