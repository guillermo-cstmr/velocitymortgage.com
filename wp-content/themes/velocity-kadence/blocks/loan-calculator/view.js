/**
 * Loan scenario calculator: picks the result card each time an answer changes.
 *
 * The results come from config.php, printed by render.php in data-rules.
 * This file holds no copy and no thresholds: it takes the first result that
 * matches, then adds every note that matches. See the top of config.php.
 */
( function () {
	'use strict';

	function read( form ) {
		var values = {};

		Array.prototype.forEach.call( form.querySelectorAll( 'select' ), function ( select ) {
			values[ select.name ] = select.value;
		} );

		return values;
	}

	function matches( when, v ) {
		for ( var field in when ) {
			if ( Object.prototype.hasOwnProperty.call( when, field ) && when[ field ].indexOf( v[ field ] ) === -1 ) {
				return false;
			}
		}

		return true;
	}

	// The program for these answers, and the sentences shown with it.
	function evaluate( config, v ) {
		var result = { program: 'none', message: [] };
		var i;

		for ( i = 0; i < config.results.length; i++ ) {
			if ( matches( config.results[ i ].when, v ) ) {
				result.program = config.results[ i ].program;
				result.message = ( config.results[ i ].message || [] ).slice();
				break;
			}
		}

		// Notes can depend on the program just chosen.
		var answers = { program: result.program };

		for ( var field in v ) {
			if ( Object.prototype.hasOwnProperty.call( v, field ) ) {
				answers[ field ] = v[ field ];
			}
		}

		for ( i = 0; i < config.notes.length; i++ ) {
			if ( matches( config.notes[ i ].when, answers ) ) {
				result.message.push( config.notes[ i ].text );
			}
		}

		return result;
	}

	// One paragraph per sentence of the message.
	function fill( box, lines ) {
		while ( box.firstChild ) {
			box.removeChild( box.firstChild );
		}

		lines.forEach( function ( line ) {
			var p = document.createElement( 'p' );

			p.textContent = line;
			box.appendChild( p );
		} );
	}

	// "announce" is false when nobody asked: screen readers stay quiet then.
	function show( root, config, result, announce ) {
		var fits = result.program !== 'none';
		var lines = result.message.length || fits ? result.message : [ config.noFit ];

		Array.prototype.forEach.call( root.querySelectorAll( '.vm-calc__card' ), function ( card ) {
			var chosen = card.getAttribute( 'data-program' ) === result.program;
			var note = card.querySelector( '.vm-calc__note' );

			card.hidden = ! chosen;

			if ( note ) {
				fill( note, chosen ? lines : [] );
				note.hidden = ! chosen || ! lines.length;
			}
		} );

		if ( ! fits ) {
			root.querySelector( '.vm-calc__reason' ).textContent = lines.join( ' ' );
		}

		if ( ! announce ) {
			return;
		}

		root.querySelector( '.vm-calc__status' ).textContent = fits
			? 'Result: ' + config.programs[ result.program ].name + '. ' + lines.join( ' ' )
			: 'Result: no program fits. ' + lines.join( ' ' );
	}

	function init( root ) {
		var config;

		try {
			config = JSON.parse( root.getAttribute( 'data-rules' ) );
		} catch ( e ) {
			return;
		}

		var form = root.querySelector( '.vm-calc__form' );

		function update( announce ) {
			show( root, config, evaluate( config, read( form ) ), announce );
		}

		// There is no button: every change of an answer gives its result.
		form.addEventListener( 'change', function () {
			update( true );
		} );

		// A browser can bring back earlier answers on reload or on Back.
		window.addEventListener( 'pageshow', function () {
			update( false );
		} );

		// Enter in a field must not send the form.
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			update( true );
		} );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '.vm-calc[data-rules]' ), init );

	// Exposed for testing only.
	window.vmLoanCalculator = { evaluate: evaluate };
}() );
