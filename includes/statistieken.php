<?php
/**
 * Evenementen → Statistieken: evenementen, aanmeldingen en opkomst per jaar, categorie, tag en maand.
 * Evenementen van andere sites (LP Aggregate) tellen niet mee.
 */

defined( 'ABSPATH' ) || exit;

const LP_AGENDA_OPKOMST = '_lp_agenda_opkomst'; // Aantal aanwezigen, na afloop ingevuld.

add_action(
	'admin_menu',
	static function (): void {
		$type = get_post_type_object( 'tribe_events' );
		if ( $type ) {
			add_submenu_page( 'edit.php?post_type=tribe_events', 'Statistieken', 'Statistieken', $type->cap->edit_others_posts, 'lp-agenda-statistieken', 'lp_agenda_statistieken_pagina' );
		}
	},
	20
);

/** Jaren waarin eigen evenementen staan, nieuwste eerst. */
function lp_agenda_jaren(): array {
	global $wpdb;
	return array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT LEFT( m.meta_value, 4 ) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_EventStartDate' AND p.post_type = 'tribe_events' AND p.post_status = 'publish' ORDER BY 1 DESC" ) ); // phpcs:ignore WordPress.DB
}

/** Eigen, gepubliceerde evenementen in een jaar, op datum. */
function lp_agenda_statistiek_rijen( int $jaar ): array {
	global $wpdb;
	$rijen = $wpdb->get_results( // phpcs:ignore WordPress.DB
		$wpdb->prepare(
			"SELECT p.ID, p.post_title, p.post_content, s.meta_value AS begin FROM {$wpdb->posts} p
			JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_EventStartDate'
			LEFT JOIN {$wpdb->postmeta} x ON x.post_id = p.ID AND x.meta_key = 'lp_extern_url' AND x.meta_value <> ''
			WHERE p.post_type = 'tribe_events' AND p.post_status = 'publish' AND x.meta_id IS NULL AND s.meta_value BETWEEN %s AND %s
			ORDER BY s.meta_value, p.ID",
			"$jaar-01-01 00:00:00",
			"$jaar-12-31 23:59:59"
		)
	);
	$ids = wp_list_pluck( $rijen, 'ID' );
	update_meta_cache( 'post', $ids );
	update_object_term_cache( $ids, 'tribe_events' );
	$aanm = lp_agenda_aanmeldingen();
	$uit  = array();
	foreach ( $rijen as $r ) {
		$id        = (int) $r->ID;
		$namen     = static function ( string $tax ) use ( $id ): array {
			$t = get_the_terms( $id, $tax );
			return is_array( $t ) ? wp_list_pluck( $t, 'name' ) : array();
		};
		$opkomst   = get_post_meta( $id, LP_AGENDA_OPKOMST, true );
		$formulier = null !== $aanm && ( isset( $aanm[ $id ] ) || lp_agenda_formulieren_in( $r->post_content ) );
		$uit[]     = array(
			'id'           => $id,
			'titel'        => $r->post_title,
			'datum'        => substr( $r->begin, 0, 10 ),
			'categorieen'  => $namen( 'tribe_events_cat' ),
			'tags'         => $namen( 'post_tag' ),
			'aanmeldingen' => $formulier ? ( $aanm[ $id ] ?? 0 ) : null, // null = geen formulier
			'opkomst'      => '' === $opkomst ? null : (int) $opkomst,   // null = niet ingevuld
			'geannuleerd'  => 'canceled' === get_post_meta( $id, '_tribe_events_status', true ),
		);
	}
	return $uit;
}

/** Telt op per groep. $groepen geeft per rij de namen van de groepen waar hij in valt. */
function lp_agenda_optellen( array $rijen, callable $groepen ): array {
	$uit = array();
	foreach ( $rijen as $r ) {
		foreach ( $groepen( $r ) as $g ) {
			$uit[ $g ] ??= array( 'evenementen' => 0, 'aanmeldingen' => null, 'opkomst' => null );
			++$uit[ $g ]['evenementen'];
			foreach ( array( 'aanmeldingen', 'opkomst' ) as $k ) {
				if ( null !== $r[ $k ] ) {
					$uit[ $g ][ $k ] = (int) $uit[ $g ][ $k ] + $r[ $k ];
				}
			}
		}
	}
	return $uit;
}

function lp_agenda_getal( ?int $n ): string {
	return null === $n ? '<span aria-label="geen gegevens">–</span>' : esc_html( number_format_i18n( $n ) );
}

function lp_agenda_statistiek_tabel( string $titel, string $kolom, array $groepen, string $leeg ): void {
	echo '<div class="lp-agenda-blok"><h2>' . esc_html( $titel ) . '</h2>';
	if ( ! $groepen ) {
		echo '<p>' . esc_html( $leeg ) . '</p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html( $kolom ) . '</th><th scope="col" class="num">Evenementen</th><th scope="col" class="num">Aanmeldingen</th><th scope="col" class="num">Opkomst</th></tr></thead><tbody>';
	foreach ( $groepen as $naam => $g ) {
		echo '<tr><th scope="row">' . esc_html( (string) $naam ) . '</th><td class="num">' . lp_agenda_getal( $g['evenementen'] ) . '</td><td class="num">' . lp_agenda_getal( $g['aanmeldingen'] ) . '</td><td class="num">' . lp_agenda_getal( $g['opkomst'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</tbody></table></div>';
}

function lp_agenda_statistieken_pagina(): void {
	$jaren = lp_agenda_jaren();
	$nu    = (int) current_time( 'Y' );
	$jaren = array_values( array_unique( array_merge( $jaren, array( $nu ) ) ) );
	rsort( $jaren );
	$jaar  = isset( $_GET['jaar'] ) ? absint( $_GET['jaar'] ) : $nu; // phpcs:ignore WordPress.Security.NonceVerification
	$jaar  = in_array( $jaar, $jaren, true ) ? $jaar : $nu;
	$alles = lp_agenda_statistiek_rijen( $jaar );
	$rijen = array_values( array_filter( $alles, static fn( array $r ): bool => ! $r['geannuleerd'] ) );
	$tot   = lp_agenda_optellen( $rijen, static fn(): array => array( 't' ) )['t'] ?? array( 'evenementen' => 0, 'aanmeldingen' => null, 'opkomst' => null );
	$vandaag = current_time( 'Y-m-d' );
	$geweest = count( array_filter( $rijen, static fn( array $r ): bool => $r['datum'] < $vandaag ) );
	$aflopend = static function ( array $g ): array {
		uasort( $g, static fn( array $a, array $b ): int => $b['evenementen'] <=> $a['evenementen'] );
		return $g;
	};
	?>
	<div class="wrap lp-agenda-stat">
		<h1>Statistieken</h1>
		<form method="get">
			<input type="hidden" name="post_type" value="tribe_events"><input type="hidden" name="page" value="lp-agenda-statistieken">
			<label for="lp-agenda-jaar">Jaar</label>
			<select id="lp-agenda-jaar" name="jaar">
				<?php foreach ( $jaren as $j ) : ?>
					<option value="<?php echo (int) $j; ?>" <?php selected( $j, $jaar ); ?>><?php echo (int) $j; ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button">Toon</button>
		</form>
		<ul class="lp-agenda-totalen">
			<li><strong><?php echo lp_agenda_getal( $tot['evenementen'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></strong> <?php echo 1 === $tot['evenementen'] ? 'evenement' : 'evenementen'; ?>, waarvan <?php echo (int) $geweest; ?> geweest</li>
			<li><strong><?php echo lp_agenda_getal( $tot['aanmeldingen'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></strong> <?php echo 1 === $tot['aanmeldingen'] ? 'aanmelding' : 'aanmeldingen'; ?></li>
			<li><strong><?php echo lp_agenda_getal( $tot['opkomst'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></strong> <?php echo 1 === $tot['opkomst'] ? 'aanwezige' : 'aanwezigen'; ?></li>
		</ul>
		<p class="description">Een aanmelding is één ingevuld formulier, ook als iemand meer mensen meeneemt. Aanmeldingen tellen mee vanaf het moment dat LP Agenda ze bijhoudt; oudere staan onder Formulieren → Inzendingen. Geannuleerde evenementen en evenementen van andere sites tellen niet mee.</p>
		<div class="lp-agenda-blokken">
			<?php
			lp_agenda_statistiek_tabel( 'Per categorie', 'Categorie', $aflopend( lp_agenda_optellen( $rijen, static fn( array $r ): array => $r['categorieen'] ?: array( 'Zonder categorie' ) ) ), 'Geen evenementen in dit jaar.' );
			lp_agenda_statistiek_tabel( 'Per tag', 'Tag', $aflopend( lp_agenda_optellen( $rijen, static fn( array $r ): array => $r['tags'] ) ), 'Nog geen tags. Geef evenementen een tag, zoals Utrecht of Gelderland, om per regio te vergelijken.' );
			lp_agenda_statistiek_tabel( 'Per maand', 'Maand', lp_agenda_optellen( $rijen, static fn( array $r ): array => array( wp_date( 'F', strtotime( $r['datum'] . ' 12:00 UTC' ) ) ) ), 'Geen evenementen in dit jaar.' );
			?>
		</div>
		<h2>Alle evenementen</h2>
		<p id="lp-agenda-opkomst-uitleg">Vul na afloop in hoeveel mensen er waren. Het wordt meteen bewaard.</p>
		<p class="lp-agenda-opkomst-melding" role="status" aria-live="polite"></p>
		<table class="widefat striped">
			<thead><tr><th scope="col">Datum</th><th scope="col">Evenement</th><th scope="col">Categorie</th><th scope="col" class="num">Aanmeldingen</th><th scope="col" class="num">Opkomst</th></tr></thead>
			<tbody>
			<?php foreach ( $alles as $r ) : ?>
				<tr>
					<td><?php echo esc_html( lp_agenda_datum_label( $r['datum'] ) ); ?></td>
					<th scope="row"><a href="<?php echo esc_url( (string) get_edit_post_link( $r['id'] ) ); ?>"><?php echo esc_html( $r['titel'] ); ?></a><?php echo $r['geannuleerd'] ? ' (geannuleerd)' : ''; ?></th>
					<td><?php echo esc_html( implode( ', ', $r['categorieen'] ) ); ?></td>
					<td class="num"><?php echo lp_agenda_getal( $r['aanmeldingen'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					<td class="num">
						<?php if ( $r['datum'] <= $vandaag && ! $r['geannuleerd'] && current_user_can( 'edit_post', $r['id'] ) ) : ?>
							<input type="number" min="0" max="99999" class="small-text lp-agenda-opkomst" data-id="<?php echo (int) $r['id']; ?>" value="<?php echo null === $r['opkomst'] ? '' : (int) $r['opkomst']; ?>" aria-label="<?php echo esc_attr( 'Opkomst ' . $r['titel'] . ' ' . lp_agenda_datum_label( $r['datum'] ) ); ?>" aria-describedby="lp-agenda-opkomst-uitleg">
						<?php else : ?>
							<?php echo lp_agenda_getal( $r['opkomst'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $alles ) : ?>
				<tr><td colspan="5">Geen evenementen in dit jaar.</td></tr>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
	<style>
		.lp-agenda-stat .num{text-align:right}
		.lp-agenda-stat table th[scope=row]{font-weight:400}
		.lp-agenda-totalen{display:flex;flex-wrap:wrap;gap:12px;margin:16px 0}
		.lp-agenda-totalen li{margin:0;padding:12px 18px;background:#fff;border:1px solid #c3c4c7}
		.lp-agenda-totalen strong{display:block;font-size:26px;line-height:1.3}
		.lp-agenda-blokken{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,440px),1fr));gap:0 24px;align-items:start}.lp-agenda-blok{min-width:0;overflow-x:auto}
		.lp-agenda-opkomst-melding{min-height:1.5em}.lp-agenda-opkomst-melding.is-fout{color:#b32d2e}
	</style>
	<script>
	( function () {
		var melding = document.querySelector( '.lp-agenda-opkomst-melding' );
		document.querySelectorAll( '.lp-agenda-opkomst' ).forEach( function ( veld ) {
			veld.addEventListener( 'change', function () {
				wp.apiFetch( { path: '/lp-agenda/v1/' + veld.dataset.id + '/opkomst', method: 'POST', data: { aantal: veld.value } } ).then( function () {
					melding.classList.remove( 'is-fout' );
					melding.textContent = 'Opkomst bewaard. De totalen kloppen weer als je de pagina ververst.';
				} ).catch( function ( e ) {
					melding.classList.add( 'is-fout' );
					melding.textContent = 'Niet bewaard: ' + ( ( e && e.message ) || 'er ging iets mis.' );
				} );
			} );
		} );
	}() );
	</script>
	<?php
}

add_action(
	'admin_enqueue_scripts',
	static function (): void {
		if ( 'lp-agenda-statistieken' === ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_enqueue_script( 'wp-api-fetch' );
		}
	}
);

/** Bewaart de opkomst. Een leeg veld wist hem. */
function lp_agenda_rest_opkomst( WP_REST_Request $r ) {
	$waarde = trim( (string) $r['aantal'] );
	if ( '' === $waarde ) {
		delete_post_meta( (int) $r['id'], LP_AGENDA_OPKOMST );
	} elseif ( ctype_digit( $waarde ) && (int) $waarde <= 99999 ) {
		update_post_meta( (int) $r['id'], LP_AGENDA_OPKOMST, (int) $waarde );
	} else {
		return lp_agenda_fout( 'Vul een heel getal in.' );
	}
	return array( 'ok' => true );
}
