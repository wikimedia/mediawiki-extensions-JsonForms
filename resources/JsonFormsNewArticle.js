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
/* eslint-disable no-console */
/* eslint-disable no-unused-vars */

function JsonFormsNewArticle( el, data ) {
	JsonFormsNewArticle.super.call( this, el, data );

	this.jsonformsConfig = mw.config.get( 'jsonforms' );
	this.editPage = data.editPage;
}

OO.inheritClass( JsonFormsNewArticle, JsonForms );

JsonFormsNewArticle.prototype.onFormButton = function ( action, editor ) {
	switch ( action ) {
		case 'submit': {
			const validationResults = this.editor.validate();
			console.log( 'validationResults', validationResults );

			if ( validationResults.length ) {
				JsonForms.Alert( this.getMsg( 'there-are-errors' ) );
				return;
			} else {
				editor.disable();
				this.submitForm()
					.then( () => editor.enable() )
					.catch( ( err ) => {
						console.error( 'API error:', err );
						editor.enable();
					} );
			} }
			break;
	}
};

// ***redefine enum provider and callbacks
JsonFormsNewArticle.prototype.initialize = async function () {
	await JsonFormsNewArticle.super.prototype.initialize.call( this );

	if ( !this.defaultOptions ) {
		this.defaultOptions = {};
	}
	if ( !this.defaultOptions.callbacks ) {
		this.defaultOptions.callbacks = {};
	}

	this.defaultOptions.callbacks.actions = Object.assign(
		{},
		this.defaultOptions.callbacks.actions || {},
		{
			submitButton: ( editor ) => {
				this.onFormButton( 'submit', editor );
			}
		}
	);
};

JsonFormsNewArticle.prototype.createDefaultEditor = async function ( config = {} ) {
	const editor = JsonFormsNewArticle.super.prototype.createDefaultEditor.call( this );

	editor.on( 'ready', ( editor ) => {
		this.initButtons( editor );
	} );
};

JsonFormsNewArticle.prototype.initButtons = function ( jsonEditor ) {
	// https://wikisphere.org/wiki/JsonSchema:Core/NewArticleDataOnly
	const parsedId = this.parseSchemaId( jsonEditor.schema.$id );
	switch ( parsedId ) {
		case 'NewArticleDataOnly':
			{
				const summaryInput = jsonEditor.getEditor( 'root.footer.summary' );

				if ( summaryInput ) {
					summaryInput.theme.toggle( summaryInput.container, false );
				}

				const minorInput = jsonEditor.getEditor( 'root.footer.minor' );
				if ( minorInput ) {
					minorInput.theme.toggle( minorInput.container, false );
				}
			}
			break;
		default: {
			const minorInput = jsonEditor.getEditor( 'root.footer.minor' );

			if ( minorInput ) {
				minorInput.theme.toggle( minorInput.container, false );
			}
		}
	}
};

JsonFormsNewArticle.prototype.submitForm = function () {
	let options,
		value,
		metadata = {};

	const editorValue = this.editor.getValue();
	let structuredValue;

	// https://wikisphere.org/wiki/JsonSchema:Core/NewArticleDataOnly
	const parsedId = this.parseSchemaId( this.data.schema.$id );
	switch ( parsedId ) {
		case 'NewArticleCombined':
			{
				const mainEditor = this.editor.getEditor( 'root.form.main' );
				const footerEditor = this.editor.getEditor( 'root.footer' );

				options = {
					...mainEditor.getValue(),
					...footerEditor.getValue()
				};

				metadata = { ... editorValue.form.options };

				const schemaEditor = this.editor.getEditor(
					'root.form.schema.editor'
				);

				if ( schemaEditor ) {
					value = schemaEditor.getValue();
					structuredValue = schemaEditor.getStructuredValue();
				}

				const schemaNameEditor = this.editor.getEditor(
					'root.form.schema.schemaName'
				);

				if ( schemaNameEditor ) {
					metadata.schemaName = schemaNameEditor.getValue();
				}

				if ( !metadata.schemaName ) {
					JsonForms.Alert( this.getMsg( 'schema-required' ) );
					return;
				}
			}
			break;
		case 'NewArticleDataOnly':
			{
				const formEditor = this.editor.getEditor( 'root.form' );

				options = {
					...formEditor.getValue()
				};
				delete options.schema;
				delete options.editor;

				const schemaEditor = this.editor.getEditor(
					'root.form.editor'
				);

				if ( schemaEditor ) {
					value = schemaEditor.getValue();
					structuredValue = schemaEditor.getStructuredValue();
				}

				const schemaNameEditor = this.editor.getEditor(
					'root.form.schema'
				);

				if ( schemaNameEditor ) {
					metadata.schemaName = schemaNameEditor.getValue();
				}

				if ( !metadata.schemaName ) {
					JsonForms.Alert( this.getMsg( 'schema-required' ) );
					return;
				}
			}
			break;
		case 'NewArticleRegular':
		default:
			{
				const formEditor = this.editor.getEditor( 'root.form' );
				const footerEditor = this.editor.getEditor( 'root.footer' );

				options = {
					...formEditor.getValue(),
					...footerEditor.getValue()
				};
			}
			break;
	}

	// *** submission data are arbitrary and depend on the
	// SubmitProcessorprocessedsche
	const data = {
		options,
		value,
		metadata,
		config: mw.config.get( 'jsonforms' ),
		structuredValue,

		schemaId: this.editor.schema.$id,

		// submit processor
		processor: 'NewArticle'
	};

	const payload = {
		data: JSON.stringify( data ),
		action: 'jsonforms-submit-form'
	};

	// console.log('payload', payload);
	return new Promise( ( resolve, reject ) => {
		new mw.Api()
			.postWithToken( 'csrf', payload )
			.done( ( thisRes ) => {
				// console.log( 'thisRes', thisRes );
				let result = thisRes[ payload.action ].result;
				result = JSON.parse( result );
				if ( result.errors && result.errors.length ) {
					const config = {
						htmlMessage: mw.msg(
							'jsonforms-jsmodule-return-errors',
							result.errors.join( ', ' )
						),
						type: 'error'
					};
					resolve( false );
					const nonModalDialog = new JsonForms.NonModalDialog();
					nonModalDialog.open( config );
				} else {
					if ( result.returnUrl === window.location.href ) {
						window.location.reload();
					} else {
						window.location.href = result.returnUrl;
					}
					resolve( result );
				}
			} )
			.fail( ( thisRes ) => {

				console.error( 'jsonforms-submit-form', thisRes );
				reject( thisRes );
			} );
	} );
};

( function ( $ ) {
	$( () => {
		$( '.jsonforms-form-wrapper' ).each( async function ( index, el ) {
			this.el = el;
			const data = $( el ).data().formData;

			const jsonFormsNewArticle = new JsonFormsNewArticle( el, data );
			await jsonFormsNewArticle.initialize();
			const editor = jsonFormsNewArticle.createDefaultEditor();

		} );
	} );
// eslint-disable-next-line no-undef
}( jQuery ) );
