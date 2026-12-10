/**
 * Loan scenario calculator: picks the result card when Calculate is pressed.
 *
 * The results come from config.php, printed by render.php in data-rules.
 * This file holds no copy and no thresholds: it reads the rows in order and
 * takes the first one that matches. See the comment at the top of config.php.
 */
( function () {
	'use strict';

	function read( form ) {
		var values = {};

		Array.prototype.forEach.call( form.querySelectorAll( 'select' ), function ( select ) {
			values[ select.name ] = select.value;
		} );

		values.events = form.querySelector( 'input[name="events"]' ).checked ? 'yes' : 'no';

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

	// The first row that matches these answers: its program and its message.
	function evaluate( config, v ) {
		for ( var i = 0; i < config.results.length; i++ ) {
			if ( matches( config.results[ i ].when, v ) ) {
				return {
					program: config.results[ i ].program,
					message: config.results[ i ].message || '',
				};
			}
		}

		return { program: 'none', message: '' };
	}

	function show( root, config, result ) {
		var fits = result.program !== 'none';
		var message = result.message || ( fits ? '' : config.noFit );

		Array.prototype.forEach.call( root.querySelectorAll( '.vm-calc__card' ), function ( card ) {
			var chosen = card.getAttribute( 'data-program' ) === result.program;
			var note = card.querySelector( '.vm-calc__note' );

			card.hidden = ! chosen;

			if ( note ) {
				note.textContent = chosen ? message : '';
				note.hidden = ! chosen || ! message;
			}
		} );

		if ( ! fits ) {
			root.querySelector( '.vm-calc__reason' ).textContent = message;
		}

		root.querySelector( '.vm-calc__status' ).textContent = fits
			? 'Result: ' + config.programs[ result.program ].name + '. ' + message
			: 'Result: no program fits. ' + message;
	}

	function init( root ) {
		var config;

		try {
			config = JSON.parse( root.getAttribute( 'data-rules' ) );
		} catch ( e ) {
			return;
		}

		var form = root.querySelector( '.vm-calc__form' );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			show( root, config, evaluate( config, read( form ) ) );
		} );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '.vm-calc[data-rules]' ), init );

	// Exposed for testing only.
	window.vmLoanCalculator = { evaluate: evaluate };
}() );
