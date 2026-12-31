<?php
/**
 * De reeks: datums maken, bijwerken en stoppen. Elke datum is een gewoon evenement van
 * The Events Calendar; de datums van één reeks delen het kenmerk LP_AGENDA_REEKS.
 */

defined( 'ABSPATH' ) || exit;

/** Begin en einde zoals ingevuld (plaatselijke tijd), of null als er nog geen datum is. */
function lp_agenda_tijden( int $id ): ?array {
	$s = date_create_immutable( (string) get_post_meta( $id, '_EventStartDate', true ) ?: 'x' );
	$e = date_create_immutable( (string) get_post_meta( $id, '_EventEndDate', true ) ?: 'x' );
	return $s && $e ? array( $s, $e ) : null;
}

/** Alle evenementen in de reeks van $id, op datum: [ id => Y-m-d ]. Zonder reeks: leeg. */
function lp_agenda_leden( int $id ): array {
	$reeks = (string) get_post_meta( $id, LP_AGENDA_REEKS, true );
	if ( '' === $reeks ) {
		return array();
	}
	global $wpdb;
	$rijen = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT p.ID, s.meta_value AS begin FROM {$wpdb->posts} p
			JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = %s AND r.meta_value = %s
			JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_EventStartDate'
			WHERE p.post_type = 'tribe_events' AND p.post_status NOT IN ( 'trash', 'auto-draft' )
			ORDER BY s.meta_value, p.ID",
			LP_AGENDA_REEKS,
			$reeks
		)
	);
	return array_map( static fn( string $b ): string => substr( $b, 0, 10 ), wp_list_pluck( $rijen, 'begin', 'ID' ) );
}

/** De datums van de reeks die na die van $id komen. */
function lp_agenda_latere( int $id ): array {
	$leden = lp_agenda_leden( $id );
	$eigen = $leden[ $id ] ?? '9999-12-31';
	return array_filter( $leden, static fn( string $d ): bool => $d > $eigen );
}

/** Velden die bij één datum horen en dus nooit worden overgenomen. */
function lp_agenda_eigen_veld( string $sleutel ): bool {
	return (bool) preg_match(
		'/^(_edit_|_wp_|_lp_agenda_|_tec_|_tribe_events_status|_tribe_modified_fields$|_tribe_events_errors$|lp_extern_|_?lp_agg_|_EventOrigin$|_Event(Start|End)Date(UTC)?$|_EventDuration$|_EventTimezone(Abbr)?$)/',
		$sleutel
	);
}

/** Zet datum en tijd via The Events Calendar, zodat ook de eigen tabellen van die plugin kloppen. */
function lp_agenda_zet_datum( int $bron, int $doel, string $datum ): bool {
	list( $s, $e ) = lp_agenda_tijden( $bron );
	$dagen         = (int) $s->setTime( 0, 0 )->diff( $e->setTime( 0, 0 ) )->format( '%a' );
	$eind          = ( new DateTimeImmutable( $datum ) )->modify( "+$dagen days" )->format( 'Y-m-d' );
	$r             = tribe_events()->where( 'post_status', 'any' )->where( 'id', $doel )->set_args(
		array(
			'start_date' => $datum . ' ' . $s->format( 'H:i:s' ),
			'end_date'   => $eind . ' ' . $e->format( 'H:i:s' ),
			'timezone'   => Tribe__Events__Timezones::get_event_timezone_string( $bron ),
			'all_day'    => tribe_is_truthy( get_post_meta( $bron, '_EventAllDay', true ) ),
		)
	)->save();
	return ! empty( $r[ $doel ] );
}

/** Neemt inhoud, afbeelding, locatie, organisator, kosten, categorieën enz. over. Datum en status niet. */
function lp_agenda_neem_over( int $bron, int $doel ): void {
	$b = get_post( $bron );
	wp_update_post(
		wp_slash(
			array(
				'ID'           => $doel,
				'post_title'   => $b->post_title,
				'post_content' => $b->post_content,
				'post_excerpt' => $b->post_excerpt,
			)
		)
	);

	$oud   = get_post_meta( $doel );
	$nieuw = get_post_meta( $bron );
	foreach ( array_keys( $oud + $nieuw ) as $sleutel ) {
		if ( lp_agenda_eigen_veld( $sleutel ) || ( $oud[ $sleutel ] ?? null ) === ( $nieuw[ $sleutel ] ?? null ) ) {
			continue;
		}
		delete_post_meta( $doel, $sleutel );
		foreach ( $nieuw[ $sleutel ] ?? array() as $waarde ) {
			add_post_meta( $doel, $sleutel, wp_slash( maybe_unserialize( $waarde ) ) );
		}
	}

	foreach ( get_object_taxonomies( 'tribe_events' ) as $tax ) {
		$termen = wp_get_object_terms( $bron, $tax, array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $termen ) ) {
			wp_set_object_terms( $doel, $termen, $tax );
		}
	}
}

/** Maakt één nieuwe datum. Pas als alles is ingevuld krijgt het evenement dezelfde status als het origineel. */
function lp_agenda_maak_datum( int $bron, string $datum, string $reeks ): int {
	list( $s ) = lp_agenda_tijden( $bron );
	$b         = get_post( $bron );
	$status    = in_array( $b->post_status, array( 'publish', 'private', 'pending' ), true ) ? $b->post_status : 'draft';
	if ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( get_post_type_object( 'tribe_events' )->cap->publish_posts ) ) {
		$status = 'pending';
	}
	$post = tribe_events()->set_args(
		array(
			'title'      => $b->post_title,
			'status'     => 'draft',
			'start_date' => $datum . ' ' . $s->format( 'H:i:s' ),
			'end_date'   => $datum . ' 23:59:59',
			'timezone'   => Tribe__Events__Timezones::get_event_timezone_string( $bron ),
		)
	)->create();
	if ( ! $post instanceof WP_Post ) {
		return 0;
	}
	lp_agenda_neem_over( $bron, $post->ID );
	lp_agenda_zet_datum( $bron, $post->ID, $datum );
	update_post_meta( $post->ID, LP_AGENDA_REEKS, $reeks );
	wp_update_post(
		array(
			'ID'             => $post->ID,
			'post_status'    => $status,
			'post_name'      => sanitize_title( $b->post_title . '-' . $datum ),
			'post_author'    => (int) $b->post_author,
			'comment_status' => $b->comment_status,
			'ping_status'    => $b->ping_status,
		)
	);
	return $post->ID;
}

/** Maakt de gekozen datums en geeft de nieuwe ID's terug. */
function lp_agenda_maak( int $bron, array $regel, array $datums ): array {
	$reeks = (string) get_post_meta( $bron, LP_AGENDA_REEKS, true );
	if ( '' === $reeks ) {
		$reeks = wp_generate_uuid4();
		update_post_meta( $bron, LP_AGENDA_REEKS, $reeks );
	}
	$ids = array();
	foreach ( $datums as $datum ) {
		$ids[] = lp_agenda_maak_datum( $bron, $datum, $reeks );
	}
	list( $s ) = lp_agenda_tijden( $bron );
	$tekst     = lp_agenda_regel_tekst( $s, $regel );
	foreach ( array_keys( lp_agenda_leden( $bron ) ) as $id ) {
		update_post_meta( $id, LP_AGENDA_TEKST, $tekst );
		update_post_meta( $id, LP_AGENDA_REGEL, $regel );
	}
	return array_values( array_filter( $ids ) );
}

function lp_agenda_maak_los( int $id ): void {
	foreach ( array( LP_AGENDA_REEKS, LP_AGENDA_TEKST, LP_AGENDA_REGEL ) as $sleutel ) {
		delete_post_meta( $id, $sleutel );
	}
}
