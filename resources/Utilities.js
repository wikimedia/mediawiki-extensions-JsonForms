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

/* global JsonForms */
/* eslint-disable es-x/no-rest-spread-properties */

// IIFE ensures the names are scoped
( function () {
	function Utilities() {}

	Utilities.prototype.isObject = function ( item ) {
		return item && typeof item === 'object' && !Array.isArray( item );
	};

	Utilities.prototype.isEmptyObj = function ( item ) {
		return this.isObject( item ) || !Object.keys( item ).length;
	};

	Utilities.prototype.ucfirst = function ( str ) {
		if ( typeof str !== 'string' || !str ) {
			return str;
		}
		return str.charAt( 0 ).toUpperCase() + str.slice( 1 );
	};

	// @credits https://medium.com/javascript-inside/safely-accessing-deeply-nested-values-in-javascript-99bf72a0855a
	Utilities.prototype.getNestedProp = function ( path, obj ) {
		return path.reduce( ( xs, x ) => ( xs && xs[ x ] !== undefined ? xs[ x ] : undefined ), obj );
	};

	Utilities.prototype.removeArrayItem = function ( arr, value ) {
		if ( !arr ) {
			arr = [];
		}
		const index = arr.indexOf( value );
		if ( index !== -1 ) {
			arr.splice( index, 1 );
		}
		return arr;
	};

	Utilities.prototype.uniqueID = function () {
		return Math.random().toString( 16 ).slice( 2 );
	};

	Utilities.prototype.hasProtocol = function ( uri ) {
		return (
			uri.startsWith( 'http://' ) ||
			uri.startsWith( 'https://' ) ||
			uri.startsWith( '//' ) ||
			uri.startsWith( 'blob:' ) ||
			uri.startsWith( 'data:' ) ||
			uri.startsWith( '#' ) ||
			uri.startsWith( '/' )
		);
	};

	Utilities.prototype.clone = function ( obj, options = {} ) {
		if ( obj === null || typeof obj !== 'object' ) {
			return obj;
		}

		const exclude = options.exclude || [];
		const cyclicObjectValues = options.cyclicObjectValues || [];

		const shallow = {};
		const other = {};
		for ( const [ key, value ] of Object.entries( obj ) ) {
			if ( !exclude.includes( key ) ) {
				( cyclicObjectValues.includes( key ) ? shallow : other )[ key ] = value;
			}
		}

		return { ...JSON.parse( JSON.stringify( other ) ), ...shallow };
	};

	Utilities.prototype.flattenNested = function ( source, prefix = '', separator = '.', options = {} ) {
		const { ignoreNonPrimitives = true } = options;
		const result = {};

		for ( const [ key, value ] of Object.entries( source ) ) {
			const newKey = prefix === '' ? String( key ) : prefix + separator + key;

			if ( value !== null && typeof value === 'object' ) {
				const children = this.flattenNested( value, newKey, separator, options );

				// keep objects
				if ( !ignoreNonPrimitives ) {
					result[ newKey ] = value;
				}

				for ( const k of Object.keys( children ) ) {
					if ( !( k in result ) ) {
						result[ k ] = children[ k ];
					}
				}
			} else {
				result[ newKey ] = value;
			}
		}

		return result;
	};

	// attach instance
	JsonForms.Utilities = new Utilities();
}() );
