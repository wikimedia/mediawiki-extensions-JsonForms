/**
 * This file is part of the MediaWiki extension JsonForms.
 *
 * @license GPL-2.0-or-later
 */

( function ( $ ) {
	$( () => {
		const MAX_LINES = 3;

		const handleExpandable = function () {
			const $box = $( this );
			if ( !$box.length || $box.data( 'expandable-init' ) ) {
				return;
			}

			const el = $box[ 0 ];
			const cs = window.getComputedStyle( el );

			// Not laid out yet (hidden / display:none) — skip without marking done.
			if ( el.scrollHeight === 0 || el.offsetWidth === 0 || el.offsetHeight === 0 ) {
				return;
			}

			const lineHeight = parseFloat( cs.lineHeight ) || parseFloat( cs.fontSize ) * 1.2;
			const paddingY = parseFloat( cs.paddingTop ) + parseFloat( cs.paddingBottom );
			const clampedHeight = lineHeight * MAX_LINES + paddingY;

			if ( el.scrollHeight <= clampedHeight + 1 ) {
				// Fits — mark done so we don't re-measure it every scan.
				$box.data( 'expandable-init', true );
				return;
			}

			$box.addClass( 'expandable' ).css( '--line-clamp', MAX_LINES );

			const btn = new OO.ui.ButtonWidget( {
				label: mw.msg( 'jsonforms-instance-style-read-more' ),
				classes: [ 'read-more-btn' ],
				flags: [ 'primary', 'progressive' ],
				framed: false
			} );

			$box.after( btn.$element );

			btn.on( 'click', () => {
				const expanded = $box.hasClass( 'is-expanded' );
				$box.toggleClass( 'is-expanded', !expanded );
				btn.setLabel( expanded ?
					mw.msg( 'jsonforms-instance-style-read-more' ) :
					mw.msg( 'jsonforms-instance-style-read-less' )
				);
			} );

			// Mark done only after the button is actually in the DOM.
			$box.data( 'expandable-init', true );
		};

		const selectors = [ '.jsonforms-description', '.jsonforms-formcontrol label' ];
		const initAll = () => selectors.forEach( ( sel ) => {
			$( sel ).each( handleExpandable );
		} );

		initAll();

		let rafId = null;
		const scheduleInit = () => {
			if ( rafId ) {
				return;
			}
			rafId = requestAnimationFrame( () => {
				rafId = null;
				initAll();
			} );
		};
		new MutationObserver( scheduleInit ).observe( document.body, {
			childList: true,
			subtree: true
		} );

		const resizeTreeSidePanel = function () {
			const leftSelector =
				'.jsonforms-treewidget:not(.jsonforms-treewidget-resizeable).oo-ui-menuLayout-showMenu .oo-ui-menuLayout-menu';
			const rightSelector =
				'.jsonforms-treewidget:not(.jsonforms-treewidget-resizeable).oo-ui-menuLayout-showMenu .oo-ui-menuLayout-content';

			const $left = $( leftSelector );
			const $right = $( rightSelector );

			if ( !$left[ 0 ] || !$right[ 0 ] ) {
				return;
			}

			const leftRect = $left[ 0 ].getBoundingClientRect();
			const containerRect = $right[ 0 ].getBoundingClientRect();

			const viewportHeight = $( window ).height();
			const toViewport = viewportHeight - leftRect.top;
			const toContainer = containerRect.bottom - leftRect.top;
			let available = Math.min( toViewport, toContainer );
			available = Math.max( 0, available );

			$left.css( 'max-height', available + 'px' );
		};

		$( window ).on( 'scroll resize', resizeTreeSidePanel );
		resizeTreeSidePanel();
	} );

// eslint-disable-next-line no-undef
}( jQuery ) );
