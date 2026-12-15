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
 * @copyright Copyright ©2025-2026, https://wikisphere.org
 */

/* eslint-disable es-x/no-rest-spread-properties */
/* eslint-disable camelcase */
/* eslint-disable no-console */
/* eslint-disable no-unused-vars */

function JsonForms( el, data ) {
	this.moduleCache = new Map();
	this.el = el;
	this.schema = data.schema;
	this.schemaName = data.schemaName;
	this.startval = data.startval;
	this.initialConfig = {};
	this.editor = null;
	this.data = data;

	this._schemaCache = {};
	this._articleCache = {};

	this._pendingRequests = {};
	this._pendingRequestsContent = {};

	this.callbacksMap = {
		enum_providers: 'enumProviders',
		autocomplete_providers: 'autocompleteProviders',
		converters: 'valueConverters',
		actions: 'actions',
		events: 'events',
		template: 'template'
	};
}

JsonForms.prototype.initialize = async function () {
	this.editorOptions = await this.getModule( this.data.editorOptions );

	this.enumProviders = new JsonForms.EnumProviders();
	this.autocompleteProviders = new JsonForms.AutocompleteProviders();
	this.valueConverters = new JsonForms.ValueConverters();
	this.events = new JsonForms.Events();
	this.actions = new JsonForms.Actions();

	const defaultOptions = {
		...JFEditor.defaults.options,
		...this.editorOptions
	};

	defaultOptions.callbacks = defaultOptions.callbacks || {};

	for ( const key in this.callbacksMap ) {
		defaultOptions.callbacks[ key ] = {
			...this[ this.callbacksMap[ key ] ],
			... ( defaultOptions.callbacks && defaultOptions.callbacks[ key ] )
		};
	}

	this.defaultOptions = defaultOptions;
};

JsonForms.prototype.getValidContexts = function ( objName, funcName ) {
	let contexts = [];
	if ( objName in this.defaultOptions.callbacks ) {
		contexts.push( this.defaultOptions.callbacks[ objName ] );
	}

	if ( this.callbacksMap[ objName ] && this[ this.callbacksMap[ objName ] ] ) {
		contexts.push( this[ this.callbacksMap[ objName ] ] );
	}

	if ( !contexts.length ) {
		return [];
	}

	const ret = [];
	for ( const context of contexts ) {
		if ( typeof context === 'function' ) {
			ret.push( context );

		} else {
			if ( JsonForms.Utilities.isObject( context ) ) {
				if ( !funcName || context[ funcName ] ) {
					ret.push( context );
				}
			}
		}
	}

	return ret;
};

JsonForms.prototype.getCallbackObj = function ( objName, funcName ) {
	const contexts = this.getValidContexts( objName, funcName );
	return contexts.length ? contexts[ 0 ] : null;
};

JsonForms.prototype.emitEvent = function ( editor, name, eventData ) {
	// the first argument must be the event name
	JsonForms.emitter.emit( name, this, editor, eventData );
};

JsonForms.prototype.registerEvent = function ( context, eventName, methodName ) {
	JsonForms.emitter.connect( context, {
		[ eventName ]: methodName
	} );
};

JsonForms.prototype.unregisterEvent = function ( context, eventName ) {
	JsonForms.emitter.disconnect( context, {
		[ eventName ]: null
	} );
};

JsonForms.prototype.registerConverter = function ( name, fn ) {
	JsonForms.ValueConverters.prototype[ name ] = fn;
};

JsonForms.prototype.registerAutocompleteProvider = function ( name, fn ) {
	JsonForms.AutocompleteProviders.prototype[ name ] = fn;
};

JsonForms.prototype.registerEnumProvider = function ( name, fn ) {
	JsonForms.EnumProviders.prototype[ name ] = fn;
};

JsonForms.prototype.registerAction = function ( name, fn ) {
	JsonForms.Actions.prototype[ name ] = fn;
};

JsonForms.registerHook = function ( name, fn ) {
	( JsonForms.hooks[ name ] = JsonForms.hooks[ name ] || [] ).push( fn );
};

JsonForms.prototype.hooks = function ( name, args ) {
	// available hooks:
	// * beforeSubEditorConstructor
	// * afterSubEditorConstructor
	// * getRegularInputWidget
	// * metaSchemaFormatToInput (enum provider)
	// * onDescribedByFetchSchema (alter ref value)
	const list = JsonForms.hooks[ name ];
	if ( !list ) {
		return;
	}

	for ( let i = 0; i < list.length; i++ ) {
		if ( typeof list[ i ] !== 'function' ) {
			console.warn( 'JsonForms hooks, item is not a function', i, list );
			continue;
		}
		const result = list[ i ].apply( this, args );
		if ( result !== undefined ) {
			return result;
		}
	}
};

JsonForms.prototype.createDefaultEditor = function ( config = {} ) {
	config = {
		schema: this.schema,
		schemaName: this.schemaName,
		startval: this.startval,
		...( this.data.formDescriptor || {} ).editor_options,
		...config
	};

	this.createEditor( this.el, config );
	return this.editor;
};

JsonForms.prototype.getInitialConfig = function () {
	return this.initialConfig || {};
};

/*
// @see KnowledgeGraph.js
JsonForms.prototype.getModule = async function (str) {
	if (this.moduleCache.has(str)) {
		return this.moduleCache.get(str);
	}

	try {
		const module = await import(`data:text/javascript;base64,${btoa(str)}`);
		const result = module.default ?? null;
		this.moduleCache.set(str, result);
		return result;
	} catch (err) {
		console.error('Failed to load module:', err);
		return null;
	}
}
*/
JsonForms.prototype.getModule = async function ( str ) {
	const cacheKey = typeof str === 'string' ? str.slice( 0, 100 ) : str;

	if ( this.moduleCache.has( cacheKey ) ) {
		return this.moduleCache.get( cacheKey );
	}

	if ( typeof str !== 'string' ) {
		return str;
	}

	let url = null;
	try {
		const blob = new Blob( [ str ], { type: 'application/javascript' } );
		url = URL.createObjectURL( blob );

		// eslint-disable-next-line es-x/no-dynamic-import
		const module = await import( url );
		const result = module.default || null;
		this.moduleCache.set( cacheKey, result );
		return result;
	} catch ( err ) {
		console.error( 'Failed to load module:', err );
		return null;
	} finally {
		if ( url ) {
			URL.revokeObjectURL( url );
		}
	}
};

JsonForms.prototype.parseSchemaId = function ( str ) {
	if ( typeof str !== 'string' ) {
		return '';
	}
	const arr = str.split( 'JsonSchema:' );
	if ( arr.length < 2 ) {
		return '';
	}
	return arr[ 1 ].split( '/' ).pop();
};

JsonForms.prototype.getMsg = function ( key, params ) {
	return this.getMwMessage( 'jsonforms-instance-' + key, params );
};

JsonForms.prototype.getMwMessage = function ( key, params ) {
	/* eslint-disable mediawiki/msg-doc */
	return mw.msg( key, ...( params || [] ) );
};

JsonForms.prototype.getMWConfigValues = function () {
	return mw.config.values;
};

// use as schema loader - location
JsonForms.prototype.getBasePath = function () {
	const server = mw.config.get( 'wgServer' );

	// "/wiki/$1" or "/index.php/$1"
	const articlePath = mw.config.get( 'wgArticlePath' );

	// "/wiki/" or "/index.php/"
	const basePath = articlePath.replace( '$1', '' );
	return server + basePath;
};

// use as schema loader - fetchUrl
JsonForms.prototype.MWSchemaUrl = function ( schemaName ) {
	if ( schemaName.includes( '#' ) ) {
		schemaName = schemaName.split( '#' )[ 0 ];
	}

	// OR
	// return mw.config.get('jsonforms.schemaPath') + schemaName;
	const mwBaseUrl = mw.config.get( 'wgServer' ) + mw.config.get( 'wgScript' );
	return `${ mwBaseUrl }?title=${ schemaName }&action=raw`;
};

JsonForms.prototype.isMWSchema = function ( maybeUrl, fileBase ) {
	// filebase is from core -> location

	if ( JsonForms.Utilities.hasProtocol( maybeUrl ) ) {
		return false;
	}
	if ( !fileBase ) {
		return true;
	}

	const basePath = this.getBasePath();
	return fileBase.startsWith( basePath ) || basePath.startsWith( fileBase );
};

JsonForms.prototype.processSchema = function ( schema ) {
	const payload = {
		action: 'jsonforms-process-schema',
		format: 'json',
		schema: JSON.stringify( schema )
	};

	return new Promise( ( resolve, reject ) => {
		new mw.Api()
			.post( payload )
			.done( ( thisRes ) => {
				let result = thisRes[ payload.action ].result;
				result = JSON.parse( result );
				resolve( result );
			} )
			.fail( ( error, errorCode ) => {
				console.error( 'API call failed - error:', error );
				console.error( 'Error code:', errorCode );
				reject( error );
			} );
	} ).catch( ( err ) => {
		console.error( 'API call failed:', err );
		throw err;
	} );
};

JsonForms.prototype.notifyError = function ( options, params ) {
	// const external = options.external === true;
	const config = {
		type: 'error',
		htmlMessage: mw.msg( options.error, ...params )
	};
	if ( !this.isPopup ) {
		const nonModalDialog = new JsonForms.NonModalDialog();
		nonModalDialog.open( config );
	} else {
		JsonForms.Alert( config.htmlMessage );
	}
};

JsonForms.prototype.fetchArticleContent = function ( articleTitle ) {
	// @IMPORTANT !! otherwise the processed schema could
	// be returned instead of the original schema
	/* eslint-disable arrow-body-style */
	const returnClone = ( schema ) => {
		return Promise.resolve( JsonForms.Utilities.clone( schema ) );
	};

	if ( this._articleCache[ articleTitle ] ) {
		return returnClone( this._articleCache[ articleTitle ] );
	}

	if ( this._pendingRequestsContent[ articleTitle ] ) {
		return this._pendingRequestsContent[ articleTitle ].then( returnClone );
	}

	const payload = {
		action: 'query',
		prop: 'revisions',
		revslots: 'main',
		titles: articleTitle,
		formatversion: 2,
		rvprop: 'content'
	};

	this._pendingRequestsContent[ articleTitle ] = new Promise( ( resolve, reject ) => {
		new mw.Api()
			.get( payload )
			.done( ( data ) => {
				const pages = JsonForms.Utilities.getNestedProp(
					[ 'query', 'pages' ],
					data
				);

				if ( !pages || pages.length === 0 || pages[ 0 ].missing ) {
					reject( new Error( `Article not found: ${ articleTitle }` ) );
					return;
				}

				const content = JsonForms.Utilities.getNestedProp(
					[ 0, 'revisions', 0, 'content' ],
					pages
				);

				if ( content === undefined || content === null ) {
					reject( new Error( `No content returned for: ${ articleTitle }` ) );
					return;
				}
				this._articleCache[ articleTitle ] = content;
				resolve( content );
			} )
			.fail( ( error, errorCode ) => {
				console.error( 'API call failed - error:', error );
				console.error( 'Error code:', errorCode );
				reject( error );
			} ).always( () => {
				delete this._pendingRequestsContent[ articleTitle ];
			} );
	} );

	return this._pendingRequestsContent[ articleTitle ].then( returnClone );
};

JsonForms.prototype.fetchSchema = function ( schemaName ) {
	// @IMPORTANT !! otherwise the processed schema could
	// be returned instead of the original schema
	/* eslint-disable arrow-body-style */
	const returnClone = ( schema ) => {
		return Promise.resolve( JsonForms.Utilities.clone( schema ) );
	};

	if ( this._schemaCache[ schemaName ] ) {
		return returnClone( this._schemaCache[ schemaName ] );
	}

	if ( this._pendingRequests[ schemaName ] ) {
		return this._pendingRequests[ schemaName ].then( returnClone );
	}

	const payload = {
		action: 'jsonforms-fetch-schema',
		format: 'json',
		schema: schemaName
	};

	this._pendingRequests[ schemaName ] = new Promise( ( resolve, reject ) => {
		new mw.Api()
			.get( payload )
			.done( ( thisRes ) => {
				if ( 'error' in thisRes[ payload.action ] ) {
					reject( thisRes[ payload.action ].error );
				} else {
					let result = thisRes[ payload.action ].result;
					const schema = JSON.parse( result );
					this._schemaCache[ schemaName ] = schema;
					resolve( schema );
				}
			} )
			.fail( ( error, errorCode ) => {
				console.error( 'API call failed - error:', error );
				console.error( 'Error code:', errorCode );
				reject( error );
			} ).always( () => {
				delete this._pendingRequests[ schemaName ];
			} );
	} );

	return this._pendingRequests[ schemaName ].then( returnClone );
};

JsonForms.prototype.getEditor = function () {
	return this.editor;
};

JsonForms.prototype.createEditor = function ( el, config ) {
	// eslint-disable-next-line no-undef
	JFEditor.defaults.options = this.defaultOptions;

	config = { ...config, jsonFormsInstance: this };

	this.initialConfig = JsonForms.Utilities.clone( config, {
		cyclicObjectValues: [ 'jsonFormsInstance', 'dialog' ],
		// @ATTENTION, remove startval and schema manually where needed
		exclude: [ 'display_path' ]
	} );

	// eslint-disable-next-line no-undef
	this.editor = new JFEditor( el, config );

	if ( typeof this.defaultOptions.onInit === 'function' ) {
		this.defaultOptions.onInit( this, this.editor );
	}

	return this.editor;
};

JsonForms.prototype.processTemplate = function ( str, vars, options = {} ) {
	// Match patterns like <user.name> or <count>
	const regex = /<([^>]+)>/g;

	return str.replace( regex, ( match, path ) => {
		const trimmedPath = path.trim();
		return vars[ trimmedPath ] !== undefined ? vars[ trimmedPath ] : '';
	} );
};

// static hooks
JsonForms.hooks = {};

// or use mw.hook
JsonForms.emitter = new OO.EventEmitter();
window.JsonForms = JsonForms;

( function ( $ ) {
	$( () => {
		function resizeTreeSidePanel() {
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
		}

		$( window ).on( 'scroll resize', resizeTreeSidePanel );
		resizeTreeSidePanel();
	} );

// eslint-disable-next-line no-undef
}( jQuery ) );
