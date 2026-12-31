/* Vak "Herhaling" bij een evenement. */
( function () {
	function start() {
		var app = document.getElementById( 'lp-agenda-app' );
		if ( ! app || app.dataset.klaar ) {
			return;
		}
		app.dataset.klaar = '1';
		var $ = function ( s ) { return app.querySelector( s ); };
		var voorbeeld = $( '.lp-agenda-voorbeeld' );
		var melding = $( '.lp-agenda-melding' );

		function meld( tekst, fout ) {
			melding.textContent = tekst;
			melding.classList.toggle( 'is-fout', !! fout );
		}
		function regel() {
			var uit = {};
			[ 'soort', 'interval', 'einde', 'aantal', 'tot' ].forEach( function ( v ) { uit[ v ] = $( '#lp-agenda-' + v ).value; } );
			return uit;
		}
		function velden() {
			app.querySelectorAll( '[data-einde]' ).forEach( function ( p ) { p.hidden = p.dataset.einde !== $( '#lp-agenda-einde' ).value; } );
		}
		function onopgeslagen() {
			var ed = window.wp && wp.data && wp.data.select( 'core/editor' );
			if ( ! ed || ! ed.getCurrentPostId || ! ed.getCurrentPostId() ) {
				return false; // Klassieke editor.
			}
			return ed.isEditedPostNew() || ed.isEditedPostDirty() || ed.isSavingPost();
		}
		function doe( actie, data ) {
			if ( onopgeslagen() ) {
				meld( 'Sla het evenement eerst op.', true );
				return Promise.resolve( null );
			}
			app.querySelectorAll( 'button' ).forEach( function ( b ) { b.disabled = true; } );
			meld( 'Bezig…' );
			return wp.apiFetch( { path: '/lp-agenda/v1/' + app.dataset.id + '/' + actie, method: 'POST', data: data || {} } )
				.then( function ( r ) {
					if ( r.html ) {
						$( '.lp-agenda-status' ).innerHTML = r.html;
						voorbeeld.hidden = true;
					}
					meld( r.melding || '' );
					return r;
				} )
				.catch( function ( e ) {
					meld( ( e && e.message ) || 'Er ging iets mis.', true );
					return null;
				} )
				.finally( function () {
					app.querySelectorAll( 'button' ).forEach( function ( b ) { b.disabled = false; } );
				} );
		}
		function toonVoorbeeld( r ) {
			voorbeeld.textContent = '';
			var kop = document.createElement( 'p' );
			var vet = document.createElement( 'strong' );
			vet.textContent = r.tekst;
			kop.append( vet );
			voorbeeld.append( kop );
			voorbeeld.hidden = false;
			if ( ! r.datums.length ) {
				voorbeeld.append( 'Er zijn geen nieuwe datums.' );
				return;
			}
			var lijst = document.createElement( 'div' );
			lijst.className = 'lp-agenda-keuze';
			r.datums.forEach( function ( d ) {
				var l = document.createElement( 'label' );
				var i = document.createElement( 'input' );
				i.type = 'checkbox';
				i.checked = true;
				i.value = d.datum;
				l.style.display = 'block';
				l.append( i, ' ' + d.label );
				lijst.append( l );
			} );
			var uitleg = document.createElement( 'p' );
			uitleg.textContent = 'Haal het vinkje weg bij datums die je niet wilt. ' +
				( r.gepubliceerd ? 'De nieuwe datums staan meteen op de site.' : 'De nieuwe datums krijgen dezelfde status als dit evenement.' ) +
				( r.afgekapt ? ' Dit is het maximum per keer; je kunt de reeks daarna verlengen.' : '' );
			var p = document.createElement( 'p' );
			var knop = document.createElement( 'button' );
			knop.type = 'button';
			knop.className = 'button button-primary';
			knop.dataset.actie = 'maken';
			p.append( knop );
			voorbeeld.append( lijst, uitleg, p );
			telling();
		}
		function gekozen() {
			return Array.prototype.map.call( voorbeeld.querySelectorAll( 'input:checked' ), function ( i ) { return i.value; } );
		}
		function telling() {
			var knop = voorbeeld.querySelector( '[data-actie="maken"]' );
			var n = gekozen().length;
			if ( knop ) {
				knop.textContent = n === 1 ? '1 datum maken' : n + ' datums maken';
				knop.disabled = ! n;
			}
		}

		app.addEventListener( 'change', function ( e ) {
			if ( voorbeeld.contains( e.target ) ) {
				telling();
			} else {
				velden();
				voorbeeld.hidden = true;
			}
		} );
		app.addEventListener( 'click', function ( e ) {
			var knop = e.target.closest( 'button[data-actie]' );
			if ( ! knop ) {
				return;
			}
			var n = Number( knop.dataset.aantal );
			var datums = n === 1 ? '1 latere datum' : n + ' latere datums';
			switch ( knop.dataset.actie ) {
				case 'voorbeeld':
					doe( 'voorbeeld', { regel: regel() } ).then( function ( r ) { if ( r ) { toonVoorbeeld( r ); } } );
					break;
				case 'maken':
					doe( 'maken', { regel: regel(), datums: gekozen() } );
					break;
				case 'toepassen':
					if ( window.confirm( 'Titel, tekst, afbeelding, tijden, locatie en overige gegevens van dit evenement overnemen op ' + datums + '? Wat daar apart is aangepast, wordt overschreven. De datums blijven gelijk.' ) ) {
						doe( 'toepassen' );
					}
					break;
				case 'stoppen':
					if ( window.confirm( datums + ' naar de prullenbak verplaatsen? Je kunt ze daar nog terughalen.' ) ) {
						doe( 'stoppen' );
					}
					break;
				case 'losmaken':
					if ( window.confirm( 'Deze datum uit de reeks halen? Het evenement zelf blijft staan.' ) ) {
						doe( 'losmaken' );
					}
			}
		} );
		velden();
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
