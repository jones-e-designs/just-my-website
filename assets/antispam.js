/**
 * Just My Website: spam protection (see inc/antispam.php). No jQuery.
 *
 * Adds this site's hidden proof field and an empty, off-screen trap field to its forms, including forms that
 * appear later (pop-ups, forms loaded by AJAX). Bots that post without running this script are turned away.
 * Settings come from window.jmwAntispam = { field, value, trap }.
 */
( function () {
	'use strict';

	var cfg = window.jmwAntispam;
	var NAME = /^[a-z][a-z0-9_]{5,39}$/;
	if ( ! cfg || ! NAME.test( cfg.field ) || ! NAME.test( cfg.trap ) || 'string' !== typeof cfg.value ) {
		return;
	}

	var FORMS = [
		'form.frm-fluent-form', '.ff_conv_app', // Fluent Forms
		'form#commentform', 'form.comment-form', // comments
		'form#loginform', 'form#lostpasswordform', 'form#registerform', // sign-in screens and Blocksy's account pop-up
		'form.woocommerce-checkout', 'form.woocommerce-form-login', 'form.woocommerce-form-register', 'form.woocommerce-ResetPassword',
		'form.uwp-login-form', 'form.uwp-registration-form', 'form.uwp-forgot-form', // UsersWP
		'.jmw-protect' // any other form (or a box around one)
	].join( ',' );
	var MARKER = 'input.jmw-as-init';
	var HIDE = { position: 'absolute', left: '-9999px', width: '1px', height: '1px', overflow: 'hidden', opacity: '0', 'pointer-events': 'none' };

	// Field names are only letters, digits and _, so they are safe inside a selector.
	function find( form, name ) {
		return form.querySelector( 'input[name="' + name + '"]' );
	}

	function add( form, type, name, value ) {
		var input = document.createElement( 'input' );
		input.type = type;
		input.name = name;
		input.setAttribute( 'value', value ); // what a form reset goes back to
		input.value = value;
		form.appendChild( input );
		return input;
	}

	function protect( form ) {
		if ( ! form || 'FORM' !== form.nodeName ) {
			return;
		}
		var proof = find( form, cfg.field );
		var trap = find( form, cfg.trap );
		if ( '1' === form.dataset.jmwAs && proof && trap ) {
			return; // already done: never add twice
		}
		if ( ! proof ) {
			add( form, 'hidden', cfg.field, cfg.value );
		}
		if ( ! trap ) {
			trap = add( form, 'text', cfg.trap, '' );
			trap.className = 'jmw-as-trap';
			trap.tabIndex = -1;
			trap.setAttribute( 'tabindex', '-1' );
			trap.setAttribute( 'aria-hidden', 'true' );
			trap.setAttribute( 'autocomplete', 'off' );
			// Password managers must never fill it in (LastPass, 1Password, Bitwarden, Dashlane).
			trap.setAttribute( 'data-lpignore', 'true' );
			trap.setAttribute( 'data-1p-ignore', 'true' );
			trap.setAttribute( 'data-bwignore', 'true' );
			trap.setAttribute( 'data-form-type', 'other' );
			for ( var prop in HIDE ) {
				trap.style.setProperty( prop, HIDE[ prop ], 'important' );
			}
		}
		form.dataset.jmwAs = '1';
	}

	function handle( el ) {
		if ( el.matches( MARKER ) ) {
			protect( el.closest( 'form' ) );
		} else if ( 'FORM' === el.nodeName ) {
			protect( el );
		} else {
			var inner = el.querySelectorAll( 'form' );
			for ( var i = 0; i < inner.length; i++ ) {
				protect( inner[ i ] );
			}
		}
	}

	function scan( root ) {
		if ( 1 === root.nodeType && ( root.matches( FORMS ) || root.matches( MARKER ) ) ) {
			handle( root );
		}
		var found = root.querySelectorAll( FORMS + ',' + MARKER );
		for ( var i = 0; i < found.length; i++ ) {
			handle( found[ i ] );
		}
	}

	// Fluent Forms conversational forms send window.fluent_forms_global_var*.extra_inputs with each answer.
	function conversational() {
		var keys;
		try {
			keys = Object.keys( window );
		} catch ( e ) {
			return;
		}
		for ( var i = 0; i < keys.length; i++ ) {
			if ( 0 !== keys[ i ].indexOf( 'fluent_forms_global_var' ) ) {
				continue;
			}
			var vars = window[ keys[ i ] ];
			if ( vars && 'object' === typeof vars && vars.extra_inputs && 'object' === typeof vars.extra_inputs ) {
				vars.extra_inputs[ cfg.field ] = cfg.value;
				vars.extra_inputs[ cfg.trap ] = '';
			}
		}
	}

	// Forms that appear later. Adding our own two fields also fires this; protect() then finds them and stops.
	function watch() {
		if ( ! window.MutationObserver ) {
			return;
		}
		new MutationObserver( function ( records ) {
			for ( var r = 0; r < records.length; r++ ) {
				var added = records[ r ].addedNodes;
				for ( var n = 0; n < added.length; n++ ) {
					var node = added[ n ];
					if ( 1 !== node.nodeType ) {
						continue;
					}
					var form = node.closest( 'form' );
					if ( form && '1' === form.dataset.jmwAs ) {
						protect( form ); // a protected form that redrew its fields gets them back
					}
					scan( node );
				}
			}
		} ).observe( document.documentElement, { childList: true, subtree: true } );
	}

	function start() {
		scan( document );
		conversational();
		watch();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
	window.addEventListener( 'load', conversational );
}() );
