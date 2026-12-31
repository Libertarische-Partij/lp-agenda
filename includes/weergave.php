<?php
/**
 * Op de site: in lijsten staat van elke reeks alleen de eerstvolgende datum. De maand- en
 * dagweergave, het archief met afgelopen evenementen en de agenda-feed tonen alle datums.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Evenementen die in een lijst worden overgeslagen: alle datums van een reeks na de eerste
 * die op of na $vanaf nog bezig is. $vanaf is een UTC-tijd (Y-m-d H:i:s).
 */
function lp_agenda_verborgen( string $vanaf = '' ): array {
	static $cache = array();
	$nu    = gmdate( 'Y-m-d H:i:s' );
	$vanaf = max( $nu, $vanaf );
	$k     = get_current_blog_id() . '|' . substr( $vanaf, 0, 16 );
	if ( isset( $cache[ $k ] ) ) {
		return $cache[ $k ];
	}
	global $wpdb;
	$rijen = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT p.ID, r.meta_value AS reeks FROM {$wpdb->posts} p
			JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = %s
			JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_EventStartDateUTC'
			JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = '_EventEndDateUTC'
			WHERE p.post_type = 'tribe_events' AND p.post_status = 'publish' AND e.meta_value >= %s
			ORDER BY s.meta_value, p.ID",
			LP_AGENDA_REEKS,
			$vanaf
		)
	);
	$gezien = array();
	$weg    = array();
	foreach ( $rijen as $r ) {
		if ( isset( $gezien[ $r->reeks ] ) ) {
			$weg[] = (int) $r->ID;
		}
		$gezien[ $r->reeks ] = true;
	}
	return $cache[ $k ] = $weg;
}

/* Lijstweergave en de widget "Evenementenlijst". */
add_filter(
	'tribe_events_views_v2_view_repository_args',
	static function ( $args, $context, $view ) {
		$slug = $view::get_view_slug();
		if ( ! in_array( $slug, array( 'list', 'widget-events-list' ), true ) || 'past' === $context->get( 'event_display_mode' ) ) {
			return $args;
		}
		$vanaf = '';
		$datum = $context->get( 'event_date' ); // Gekozen in de datumkiezer: dan de eerste vanaf die dag.
		if ( is_string( $datum ) && preg_match( '/^\d{4}-\d{2}-\d{2}/', $datum ) ) {
			$vanaf = get_gmt_from_date( substr( $datum, 0, 10 ) . ' 00:00:00' );
		}
		$weg = lp_agenda_verborgen( $vanaf );
		if ( $weg ) {
			$args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? array() ), $weg ) ) );
			$args['lp_agenda']    = $weg;
		}
		return $args;
	},
	20,
	3
);

/* De agenda-feed (iCal, Google Agenda) krijgt wel alle datums. */
add_filter(
	'tribe_events_views_v2_view_ical_repository_args',
	static function ( $args ) {
		if ( ! empty( $args['lp_agenda'] ) ) {
			$args['post__not_in'] = array_values( array_diff( $args['post__not_in'], $args['lp_agenda'] ) );
			if ( ! $args['post__not_in'] ) {
				unset( $args['post__not_in'] );
			}
		}
		unset( $args['lp_agenda'] );
		return $args;
	},
	20
);

/* Evenementen op de homepage: shortcode [lp_events] uit LP Core. */
function lp_agenda_in_shortcode( ?bool $zet = null ): bool {
	static $aan = false;
	if ( null !== $zet ) {
		$aan = $zet;
	}
	return $aan;
}
add_filter(
	'pre_do_shortcode_tag',
	static function ( $uit, $tag ) {
		if ( 'lp_events' === $tag ) {
			lp_agenda_in_shortcode( true );
		}
		return $uit;
	},
	10,
	2
);
add_filter(
	'do_shortcode_tag',
	static function ( $uit, $tag ) {
		if ( 'lp_events' === $tag ) {
			lp_agenda_in_shortcode( false );
		}
		return $uit;
	},
	10,
	2
);
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ): void {
		if ( lp_agenda_in_shortcode() && in_array( 'tribe_events', (array) $q->get( 'post_type' ), true ) ) {
			$q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), lp_agenda_verborgen() ) );
		}
	},
	5
);

/** De omschrijving van de herhaling, zolang er meer dan één gepubliceerde datum is. */
function lp_agenda_tekst( int $id ): string {
	$tekst = (string) get_post_meta( $id, LP_AGENDA_TEKST, true );
	if ( '' === $tekst ) {
		return '';
	}
	$ids = array_filter( array_keys( lp_agenda_leden( $id ) ), static fn( int $i ): bool => 'publish' === get_post_status( $i ) );
	return count( $ids ) > 1 ? $tekst : '';
}

/* In de lijst: "Elke tweede vrijdag van de maand" onder de datum. */
add_action(
	'tribe_template_after_include:events/v2/list/event/date',
	static function ( $bestand, $naam, $template ): void {
		$event = $template->get( 'event' );
		$tekst = $event instanceof WP_Post ? lp_agenda_tekst( $event->ID ) : '';
		if ( '' !== $tekst ) {
			echo '<p class="lp-agenda-herhaling">' . esc_html( $tekst ) . '</p>';
		}
	},
	10,
	3
);

/* Op de pagina van het evenement: de herhaling en de volgende datums. */
add_filter(
	'the_content',
	static function ( $inhoud ) {
		$id = get_the_ID();
		if ( ! is_singular( 'tribe_events' ) || (int) get_queried_object_id() !== (int) $id || doing_filter( 'get_the_excerpt' ) ) {
			return $inhoud;
		}
		$tekst = lp_agenda_tekst( $id );
		if ( '' === $tekst ) {
			return $inhoud;
		}
		$nu    = current_time( 'Y-m-d' );
		$links = '';
		$n     = 0;
		foreach ( lp_agenda_leden( $id ) as $ander => $datum ) {
			if ( (int) $ander === (int) $id || $datum < $nu || 'publish' !== get_post_status( $ander ) ) {
				continue;
			}
			if ( ++$n > 6 ) {
				break;
			}
			$links .= '<li><a href="' . esc_url( get_permalink( $ander ) ) . '">' . esc_html( wp_date( 'l j F Y', strtotime( $datum . ' 12:00 UTC' ) ) ) . '</a></li>';
		}
		return $inhoud . '<section class="lp-agenda-reeks" aria-label="Herhaling"><p class="lp-agenda-herhaling">' . esc_html( $tekst ) . '</p>'
			. ( $links ? '<p class="lp-agenda-reeks__kop">Andere datums</p><ul>' . $links . '</ul>' : '' ) . '</section>';
	},
	20
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_register_style( 'lp-agenda', false, array(), LP_AGENDA_VERSION );
		wp_enqueue_style( 'lp-agenda' );
		wp_add_inline_style(
			'lp-agenda',
			'.lp-agenda-herhaling{margin:.35rem 0 0!important;font-size:.9rem;font-weight:700;color:var(--wp--preset--color--accent-3,#03254c)}'
			. '.lp-agenda-reeks{margin:2rem 0!important;padding:1.25rem 1.5rem;background:var(--wp--preset--color--accent-5,#f2f2f2);box-shadow:inset 6px 0 0 var(--wp--preset--color--accent-1,#f6921a)}'
			. '.lp-agenda-reeks .lp-agenda-herhaling{margin-top:0!important;font-size:1.05rem}'
			. '.lp-agenda-reeks__kop{margin:.75rem 0 .25rem!important;font-weight:700}'
			. '.lp-agenda-reeks ul{margin:0!important;padding-left:1.2em}'
			. '.lp-agenda-reeks a{color:var(--wp--preset--color--accent-3,#03254c)}'
		);
	}
);
