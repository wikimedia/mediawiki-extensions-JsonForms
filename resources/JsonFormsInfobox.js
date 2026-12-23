/**
 * This file is part of the MediaWiki extension JsonForms.
 *
 * JsonForms is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 *
 * JsonForms is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with JsonForms. If not, see <http://www.gnu.org/licenses/>.
 *
 * @file
 * @author thomas-topway-it <support@topway.it>
 * @copyright Copyright ©2026, https://wikisphere.org
 */

/* eslint-disable es-x/no-rest-spread-properties */
/* eslint-disable camelcase */
/* eslint-disable no-console */
/* eslint-disable no-unused-vars */

function JsonFormsInfobox() {}

( function ( $ ) {
	$( () => {
		$( '.json-forms-copy-to-clipboard' ).on( 'click', async function () {
			const text = $( this ).text();
			const copied = await copyToClipboard( text, { debug: false } );
			if ( copied ) {
				const config = {
					type: 'success',
					htmlMessage: mw.msg( 'jsonforms-infobox-copied-to-clipboard' )
				};
				const nonModalDialog = new JsonForms.NonModalDialog();
				nonModalDialog.open( config );
			}
		} );
	} );

// eslint-disable-next-line no-undef
}( jQuery ) );
