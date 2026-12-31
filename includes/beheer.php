<?php
/**
 * Het vak "Herhaling" bij een evenement (blokeditor en klassieke editor) en de acties erachter.
 * Er gebeurt niets bij gewoon opslaan: datums maken of bijwerken gaat altijd met een eigen knop.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'add_meta_boxes_tribe_events',
	static function (): void {
		if ( function_exists( 'tribe_events' ) ) {
			add_meta_box( 'lp-agenda', 'Herhaling', 'lp_agenda_vak', 'tribe_events', 'side', 'high' );
		}
	}
);

function lp_agenda_vak( WP_Post $post ): void {
	if ( get_post_meta( $post->ID, 'lp_extern_url', true ) ) {
		echo '<p>Dit evenement komt van een andere site en kan hier niet worden herhaald.</p>';
		return;
	}
	$regel = get_post_meta( $post->ID, LP_AGENDA_REGEL, true );
	$regel = lp_agenda_regel( is_array( $regel ) ? $regel : array() );
	$opt   = static function ( array $keuzes, string $nu ): string {
		$uit = '';
		foreach ( $keuzes as $k => $t ) {
			$uit .= '<option value="' . esc_attr( $k ) . '"' . selected( $k, $nu, false ) . '>' . esc_html( $t ) . '</option>';
		}
		return $uit;
	};
	?>
	<div id="lp-agenda-app" data-id="<?php echo (int) $post->ID; ?>">
		<div class="lp-agenda-status"><?php echo lp_agenda_status_html( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
		<p><label for="lp-agenda-soort">Herhaal</label><br>
			<select id="lp-agenda-soort" class="widefat">
				<?php
				echo $opt( // phpcs:ignore WordPress.Security.EscapeOutput
					array(
						'maand_weekdag' => 'Elke maand, zelfde weekdag',
						'maand_laatste' => 'Elke maand, laatste weekdag',
						'maand_datum'   => 'Elke maand, zelfde datum',
						'week'          => 'Elke week',
					),
					$regel['soort']
				);
				?>
			</select></p>
		<p><label for="lp-agenda-interval">Om de hoeveel weken of maanden</label><br>
			<input id="lp-agenda-interval" type="number" min="1" max="12" value="<?php echo (int) $regel['interval']; ?>" class="small-text"></p>
		<p><label for="lp-agenda-einde">Tot</label><br>
			<select id="lp-agenda-einde" class="widefat"><?php echo $opt( array( 'aantal' => 'Een aantal nieuwe datums', 'datum' => 'Een einddatum' ), $regel['einde'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></select></p>
		<p data-einde="aantal"><label for="lp-agenda-aantal">Aantal nieuwe datums</label><br>
			<input id="lp-agenda-aantal" type="number" min="1" max="<?php echo (int) LP_AGENDA_MAX; ?>" value="<?php echo (int) $regel['aantal']; ?>" class="small-text"></p>
		<p data-einde="datum"><label for="lp-agenda-tot">Tot en met</label><br>
			<input id="lp-agenda-tot" type="date" value="<?php echo esc_attr( $regel['tot'] ); ?>"></p>
		<p><button type="button" class="button" data-actie="voorbeeld">Datums bekijken</button></p>
		<div class="lp-agenda-voorbeeld" hidden></div>
		<p class="lp-agenda-melding" role="status" aria-live="polite"></p>
	</div>
	<?php
}

function lp_agenda_datum_label( string $datum ): string {
	return wp_date( 'D j M Y', strtotime( $datum . ' 12:00 UTC' ) );
}

/** Overzicht van de reeks, met de knoppen om hem bij te werken. */
function lp_agenda_status_html( int $id ): string {
	$leden = lp_agenda_leden( $id );
	if ( ! isset( $leden[ $id ] ) ) {
		return '<p>Dit evenement herhaalt nog niet.</p>';
	}
	$items = '';
	$nu    = current_time( 'Y-m-d' );
	$oud   = 0;
	foreach ( $leden as $lid => $datum ) {
		if ( $datum < $nu && (int) $lid !== $id ) {
			++$oud;
			continue;
		}
		$status = 'publish' === get_post_status( $lid ) ? '' : ' (' . esc_html( get_post_status_object( get_post_status( $lid ) )->label ?? '' ) . ')';
		$label  = esc_html( lp_agenda_datum_label( $datum ) );
		$items .= (int) $lid === $id
			? "<li><strong>$label (deze)</strong>$status</li>"
			: '<li><a href="' . esc_url( (string) get_edit_post_link( $lid ) ) . "\">$label</a>$status</li>";
	}
	$later = count( lp_agenda_latere( $id ) );
	$html  = '<p><strong>' . esc_html( (string) get_post_meta( $id, LP_AGENDA_TEKST, true ) ) . '</strong></p>'
		. ( $oud ? '<p>' . ( 1 === $oud ? '1 eerdere datum' : $oud . ' eerdere datums' ) . '</p>' : '' )
		. "<ul class=\"lp-agenda-lijst\">$items</ul>";
	if ( $later ) {
		$html .= '<p><button type="button" class="button" data-actie="toepassen" data-aantal="' . $later . '">Neem dit evenement over op latere datums</button></p>'
			. '<p><button type="button" class="button-link button-link-delete" data-actie="stoppen" data-aantal="' . $later . '">Latere datums naar de prullenbak</button></p>';
	}
	return $html . '<p><button type="button" class="button-link" data-actie="losmaken">Haal deze datum uit de reeks</button></p><hr><p><strong>Reeks verlengen</strong></p>';
}

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || 'tribe_events' !== get_current_screen()->post_type ) {
			return;
		}
		$js = dirname( LP_AGENDA_BESTAND ) . '/beheer.js';
		wp_enqueue_script( 'lp-agenda', plugins_url( 'beheer.js', LP_AGENDA_BESTAND ), array( 'wp-api-fetch' ), LP_AGENDA_VERSION . '.' . filemtime( $js ), true );
		wp_register_style( 'lp-agenda-beheer', false, array(), LP_AGENDA_VERSION );
		wp_enqueue_style( 'lp-agenda-beheer' );
		wp_add_inline_style( 'lp-agenda-beheer', '#lp-agenda-app select.widefat{box-sizing:border-box;width:100%;min-width:0;max-width:100%}#lp-agenda-app .lp-agenda-lijst,#lp-agenda-app .lp-agenda-keuze{max-height:220px;overflow:auto;margin:.5em 0;padding:.5em;border:1px solid #dcdcde}#lp-agenda-app li{margin:.2em 0}#lp-agenda-app .button{height:auto;padding:6px 12px;line-height:1.4;white-space:normal;text-align:left}#lp-agenda-app .lp-agenda-melding.is-fout{color:#b32d2e}' );
	}
);

/* ---- Acties ----------------------------------------------------------- */

add_action(
	'rest_api_init',
	static function (): void {
		foreach ( array( 'voorbeeld', 'maken', 'toepassen', 'stoppen', 'losmaken', 'opkomst' ) as $actie ) {
			register_rest_route(
				'lp-agenda/v1',
				'/(?P<id>\d+)/' . $actie,
				array(
					'methods'             => 'POST',
					'callback'            => 'lp_agenda_rest_' . $actie,
					'permission_callback' => static fn( WP_REST_Request $r ): bool =>
						function_exists( 'tribe_events' ) && 'tribe_events' === get_post_type( (int) $r['id'] ) && current_user_can( 'edit_post', (int) $r['id'] ),
				)
			);
		}
	}
);

function lp_agenda_fout( string $tekst ): WP_Error {
	return new WP_Error( 'lp_agenda', $tekst, array( 'status' => 400 ) );
}

/** Controleert het evenement en de regel. Geeft [ regel, datums, begin ] of een fout. */
function lp_agenda_bereken( WP_REST_Request $r ) {
	$id     = (int) $r['id'];
	$tijden = lp_agenda_tijden( $id );
	if ( 'auto-draft' === get_post_status( $id ) || ! $tijden ) {
		return lp_agenda_fout( 'Vul eerst de datum in en sla het evenement op.' );
	}
	if ( get_post_meta( $id, 'lp_extern_url', true ) ) {
		return lp_agenda_fout( 'Een evenement van een andere site kan hier niet worden herhaald.' );
	}
	$regel = lp_agenda_regel( (array) $r['regel'] );
	$fout  = lp_agenda_regel_fout( $tijden[0], $regel );
	if ( '' !== $fout ) {
		return lp_agenda_fout( $fout );
	}
	return array( $regel, lp_agenda_datums( $tijden[0], $regel, array_values( lp_agenda_leden( $id ) ) ), $tijden[0] );
}

function lp_agenda_rest_voorbeeld( WP_REST_Request $r ) {
	$b = lp_agenda_bereken( $r );
	if ( is_wp_error( $b ) ) {
		return $b;
	}
	return array(
		'tekst'       => lp_agenda_regel_tekst( $b[2], $b[0] ),
		'datums'      => array_map( static fn( string $d ): array => array( 'datum' => $d, 'label' => lp_agenda_datum_label( $d ) ), $b[1] ),
		'gepubliceerd' => 'publish' === get_post_status( (int) $r['id'] ),
		'afgekapt'    => 'datum' === $b[0]['einde'] && LP_AGENDA_MAX === count( $b[1] ),
	);
}

function lp_agenda_rest_maken( WP_REST_Request $r ) {
	$b = lp_agenda_bereken( $r );
	if ( is_wp_error( $b ) ) {
		return $b;
	}
	$keuze = array_values( array_intersect( $b[1], array_map( 'strval', (array) $r['datums'] ) ) );
	if ( ! $keuze ) {
		return lp_agenda_fout( 'Kies minstens één datum.' );
	}
	if ( ! current_user_can( get_post_type_object( 'tribe_events' )->cap->create_posts ) ) {
		return lp_agenda_fout( 'Je mag geen evenementen maken.' );
	}
	$id  = (int) $r['id'];
	$ids = lp_agenda_maak( $id, $b[0], $keuze );
	$n   = count( $ids );
	$m   = count( $keuze ) - $n;
	return array(
		'melding' => ( 1 === $n ? '1 datum gemaakt.' : "$n datums gemaakt." ) . ( $m ? " Bij $m ging het mis." : '' ),
		'html'    => lp_agenda_status_html( $id ),
	);
}

function lp_agenda_rest_toepassen( WP_REST_Request $r ) {
	$id = (int) $r['id'];
	$n  = 0;
	foreach ( lp_agenda_latere( $id ) as $doel => $datum ) {
		if ( current_user_can( 'edit_post', $doel ) ) {
			lp_agenda_neem_over( $id, $doel );
			$n += lp_agenda_zet_datum( $id, $doel, $datum ) ? 1 : 0;
		}
	}
	return array( 'melding' => 1 === $n ? '1 datum bijgewerkt.' : "$n datums bijgewerkt.", 'html' => lp_agenda_status_html( $id ) );
}

function lp_agenda_rest_stoppen( WP_REST_Request $r ) {
	$id = (int) $r['id'];
	$n  = 0;
	foreach ( array_keys( lp_agenda_latere( $id ) ) as $doel ) {
		if ( current_user_can( 'delete_post', $doel ) && wp_trash_post( $doel ) ) {
			++$n;
		}
	}
	return array( 'melding' => 1 === $n ? '1 datum naar de prullenbak verplaatst.' : "$n datums naar de prullenbak verplaatst.", 'html' => lp_agenda_status_html( $id ) );
}

function lp_agenda_rest_losmaken( WP_REST_Request $r ) {
	lp_agenda_maak_los( (int) $r['id'] );
	return array( 'melding' => 'Deze datum hoort niet meer bij de reeks.', 'html' => lp_agenda_status_html( (int) $r['id'] ) );
}

/* ---- Kolom in het overzicht van evenementen ---------------------------- */

add_filter( 'manage_tribe_events_posts_columns', static fn( array $k ): array => $k + array( 'lp_agenda' => 'Herhaling' ), 20 );
add_action(
	'manage_tribe_events_posts_custom_column',
	static function ( string $kolom, $id ): void {
		if ( 'lp_agenda' === $kolom ) {
			echo esc_html( (string) get_post_meta( (int) $id, LP_AGENDA_TEKST, true ) );
		}
	},
	10,
	2
);
