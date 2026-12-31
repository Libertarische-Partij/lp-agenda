<?php
/**
 * Koppelt aanmeldingen (Gravity Forms) aan het evenement waar het formulier is ingevuld. Zo blijft
 * bij een reeks duidelijk voor welke datum iemand zich aanmeldt, ook als alle datums hetzelfde
 * formulier gebruiken. Aan de formulieren zelf hoeft niets te veranderen.
 */

defined( 'ABSPATH' ) || exit;

const LP_AGENDA_INZ_ID    = 'lp_agenda_evenement'; // ID van het evenement bij een inzending.
const LP_AGENDA_INZ_DATUM = 'lp_agenda_datum';     // Leesbaar: "2027-02-19 LP Utrecht borrel".

/** Formulieren die in een evenement staan: [ formulier-id, ... ]. */
function lp_agenda_formulieren(): array {
	static $cache = array();
	$blog = get_current_blog_id();
	if ( ! isset( $cache[ $blog ] ) ) {
		global $wpdb;
		$ids = array();
		foreach ( $wpdb->get_col( "SELECT post_content FROM {$wpdb->posts} WHERE post_type = 'tribe_events' AND post_status NOT IN ( 'trash', 'auto-draft' ) AND post_content LIKE '%gravityform%'" ) as $inhoud ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ids = array_merge( $ids, lp_agenda_formulieren_in( $inhoud ) );
		}
		$cache[ $blog ] = array_values( array_unique( $ids ) );
	}
	return $cache[ $blog ];
}

function lp_agenda_formulieren_in( string $inhoud ): array {
	preg_match_all( '/wp:gravityforms\/form \{[^}]*"formId":"?(\d+)|\[gravityforms?\b[^\]]*\bid=["\']?(\d+)/', $inhoud, $m );
	return array_values( array_map( 'intval', array_filter( array_merge( $m[1], $m[2] ) ) ) );
}

/** Het evenement waar deze inzending vandaan komt, of 0. */
function lp_agenda_evenement_bij( array $inzending ): int {
	$opties = array(
		did_action( 'wp' ) && ! is_admin() ? get_queried_object_id() : 0,
		(int) ( $inzending['source_id'] ?? 0 ),
		url_to_postid( (string) ( $inzending['source_url'] ?? '' ) ),
	);
	foreach ( $opties as $id ) {
		if ( $id && 'tribe_events' === get_post_type( $id ) ) {
			return (int) $id;
		}
	}
	return 0;
}

/** Gravity Forms vraagt hiermee de waarde op. Een waarde die er al is, verandert niet meer. */
function lp_agenda_inzending_waarde( $sleutel, $inzending, $formulier ) {
	$oud = ! empty( $inzending['id'] ) && function_exists( 'gform_get_meta' ) ? gform_get_meta( $inzending['id'], $sleutel ) : '';
	if ( $oud ) {
		return $oud;
	}
	$id = lp_agenda_evenement_bij( (array) $inzending );
	if ( ! $id ) {
		return '';
	}
	return LP_AGENDA_INZ_ID === $sleutel ? $id : substr( (string) get_post_meta( $id, '_EventStartDate', true ), 0, 10 ) . ' ' . get_the_title( $id );
}

add_filter(
	'gform_entry_meta',
	static function ( $meta, $formulier_id ) {
		if ( ! in_array( (int) $formulier_id, lp_agenda_formulieren(), true ) ) {
			return $meta;
		}
		$meta[ LP_AGENDA_INZ_DATUM ] = array(
			'label'                      => 'Evenement',
			'is_numeric'                 => false,
			'is_default_column'          => true,
			'update_entry_meta_callback' => 'lp_agenda_inzending_waarde',
			'filter'                     => array( 'operators' => array( 'is', 'isnot', 'contains' ) ),
		);
		$meta[ LP_AGENDA_INZ_ID ] = array(
			'label'                      => 'Evenement-ID',
			'is_numeric'                 => true,
			'is_default_column'          => false,
			'update_entry_meta_callback' => 'lp_agenda_inzending_waarde',
		);
		return $meta;
	},
	10,
	2
);

/** Aantal aanmeldingen per evenement: [ evenement-id => aantal ]. Null zonder Gravity Forms. */
function lp_agenda_aanmeldingen(): ?array {
	if ( ! class_exists( 'GFFormsModel' ) ) {
		return null;
	}
	global $wpdb;
	$meta  = GFFormsModel::get_entry_meta_table_name();
	$inz   = GFFormsModel::get_entry_table_name();
	$rijen = $wpdb->get_results( // phpcs:ignore WordPress.DB
		$wpdb->prepare( "SELECT m.meta_value AS id, COUNT( DISTINCT e.id ) AS n FROM $meta m JOIN $inz e ON e.id = m.entry_id AND e.status = 'active' WHERE m.meta_key = %s GROUP BY m.meta_value", LP_AGENDA_INZ_ID )
	);
	return array_map( 'intval', wp_list_pluck( $rijen, 'n', 'id' ) );
}
