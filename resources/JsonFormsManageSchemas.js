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
/* eslint-disable prefer-arrow-callback */

function JsonFormsManageSchemas( el, data ) {
	JsonFormsManageSchemas.super.call( this, el, data );

	this.formDescriptor = data.formDescriptor;
	this.debug = this.formDescriptor.editor_options.debug;
}

OO.inheritClass( JsonFormsManageSchemas, JsonForms );

// ***redefine enum provider and callbacks
JsonFormsManageSchemas.prototype.initialize = async function () {
	await JsonFormsManageSchemas.super.prototype.initialize.call( this );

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
			},
			cancelButton: ( editor ) => {
				this.onFormButton( 'cancel', editor );
			},
			deleteButton: ( editor ) => {
				this.onFormButton( 'delete', editor );
			}
		}
	);

	this.schema = this.adjustFormSchema();
};

JsonFormsManageSchemas.prototype.createDefaultEditor = async function ( config = {} ) {
	const editor = JsonFormsManageSchemas.super.prototype.createDefaultEditor.call( this );

	editor.on( 'ready', ( editor ) => {
		this.initButtons( editor );
	} );
};

JsonFormsManageSchemas.prototype.initButtons = function ( jsonEditor ) {
	const deleteButton = jsonEditor.getEditor( 'root.footer.buttons.delete' );

	// @ATTENTION or adjust outer form schema
	if ( this.formDescriptor.action === 'none' ) {
		const footerEditor = jsonEditor.getEditor( 'root.footer' );
		footerEditor.theme.toggle( footerEditor.container, false );
	}

	if ( !this.formDescriptor.edit ) {
		deleteButton.theme.toggle( deleteButton.container, false );
	}
};

JsonFormsManageSchemas.prototype.onFormButton = function ( action, buttonEditor ) {
	const innerformEditor = this.editor.getEditor( 'root.editor' );
	const innerEditor = innerformEditor.input.editor;

	switch ( action ) {
		case 'submit': {
			buttonEditor.disable();
			const innerEditorValidationResults = innerEditor.validate();

			if ( innerEditorValidationResults.length ) {
				if ( this.debug ) {
					console.log( 'innerEditorValidationResults', innerEditorValidationResults );
				}
				JsonForms.Alert( this.getMsg( 'there-are-errors' ) );
				buttonEditor.enable();
				return;
			}

			const normalizeSchemaName = ( value ) => String( value || '' ).replace( / /g, '_' );

			const initialschemaName = ( innerEditor.initialData || {} )[ 'x-name' ];
			const currentSchemaName = innerEditor.getValue()[ 'x-name' ];
			if (
				initialschemaName &&
				normalizeSchemaName( initialschemaName ) !== normalizeSchemaName( currentSchemaName )
			) {
				// @TODO rename or create with new name
				JsonForms.Alert(
					this.getMsg( 'rename-schema' ),
					{ size: 'small' },
					() => {
						this.submitForm( innerEditor )
							.then( () => buttonEditor.enable() )
							.catch( ( err ) => {
								console.error( 'API error:', err );
								buttonEditor.enable();
							} );
					}
				).then( ( accepted ) => {
					if ( !accepted ) {
						buttonEditor.enable();
					}
				} );
				return;
			}

			buttonEditor.disable();
			this.submitForm( innerEditor )
				.then( () => buttonEditor.enable() )
				.catch( ( err ) => {
					console.error( 'API error:', err );
					buttonEditor.enable();
				} );

			break;
		}
		case 'cancel': {
			const url = mw.config
				.get( 'wgArticlePath' )
				.replace( '$1', mw.config.get( 'wgPageName' ) );

			window.location.href = url; }
			break;

		case 'delete':
			JsonForms.Alert(
				this.getMsg( 'delete-article' ),
				{ size: 'small' },
				() => {
					this.deleteArticle()
						.catch( ( err ) => console.error( 'API error:', err ) );
				}
			);
	}
};

JsonFormsManageSchemas.prototype.deleteArticle = function () {
	const data = {
		title: this.formDescriptor.edit
	};

	const payload = {
		data: JSON.stringify( data ),
		action: 'jsonforms-delete-article'
	};

	return new Promise( ( resolve, reject ) => {
		new mw.Api()
			.postWithToken( 'csrf', payload )
			.done( ( thisRes ) => {
				if ( this.debug ) {
					console.log( 'thisRes', thisRes );
				}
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
					const url = mw.config
						.get( 'wgArticlePath' )
						.replace( '$1', mw.config.get( 'wgPageName' ) );

					window.location.href = url;
				}
			} )
			.fail( ( thisRes ) => {
				// eslint-disable-next-line no-console
				console.error( 'jsonforms-delete-article', thisRes );
				reject( thisRes );
			} );
	} );
};

// adjust form schema based on form descriptor
JsonFormsManageSchemas.prototype.adjustFormSchema = function () {
	const ret = structuredClone( this.schema );

	delete ret.properties.footer.properties.minor;
	delete ret.properties.footer.properties.summary;

	return ret;
};

JsonFormsManageSchemas.prototype.submitForm = function ( innerEditor ) {
	// Create a shallow copy to avoid mutating the original
	const formDescriptor = { ...this.formDescriptor };

	if ( !formDescriptor.pagename_formula ) {
		console.error(
			'JsonFormsManageSchemas formDescriptor.pagename_formula not set'
		);
		return;
	}

	const editorValue = innerEditor.getValue();
	const flatten = JsonForms.Utilities.flattenNested( editorValue );
	const title = this.processTemplate( formDescriptor.pagename_formula, flatten, {
		replaceAngularBrackets: true
	} );

	const structuredValue = innerEditor.getStructuredValue();

	// *** submission data are arbitrary and depend on the
	// SubmitProcessor
	const data = {
		value: editorValue,
		// edit_page is set via $formDescriptor['edit_page']
		// so on move 'edit_page' will be the source and options.tite
		// the target
		options: {
			title
		},
		structuredValue,
		formDescriptor,
		config: mw.config.get( 'jsonforms' ),

		// used to redirect to the current schema or form
		schemaId: innerEditor.schema.$id,

		// submit processor
		processor: 'ManageSchemas'
	};

	if ( this.debug ) {
		console.log( 'data', data );
	}

	/*
return new Promise( ( resolve, reject ) => {
resolve()
})
*/
	const payload = {
		data: JSON.stringify( data ),
		action: 'jsonforms-submit-form'
	};

	return new Promise( ( resolve, reject ) => {
		new mw.Api()
			.postWithToken( 'csrf', payload )
			.done( ( thisRes ) => {
				if ( this.debug ) {
					console.log( 'thisRes', thisRes );
				}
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
				} else if ( result.returnUrl ) {
					if ( result.returnUrl === window.location.href ) {
						window.location.reload();
					} else {
						window.location.href = result.returnUrl;
					}
					resolve( result );
				} else {
					resolve( result );
					const config = {
						htmlMessage: result.message,
						type: 'success'
					};
					const nonModalDialog = new JsonForms.NonModalDialog();
					nonModalDialog.open( config );
					this.editor.destroy();
					this.createDefaultEditor().then( ( editor ) => {} );
				}
			} )
			.fail( ( thisRes ) => {
				// eslint-disable-next-line no-console
				console.error( 'jsonforms-submit-form', thisRes );
				reject( thisRes );
			} );
	} );
};

$( () => {
	const OOUIRelatedWidgets = [
		'OO.ui.ButtonMenuSelectWidget',
		'OO.ui.ButtonSelectWidget',
		'OO.ui.RadioSelectInputWidget',
		'OO.ui.DropdownInputWidget',
		'OO.ui.TagMultiselectWidget',
		'OO.ui.MenuTagMultiselectWidget',
		'OO.ui.CheckboxMultiselectInputWidget',
		'ButtonMultiselectWidget',
		'LookupMultiselect',
		'mw.widgets.TitlesMultiselectWidget',
		'mw.widgets.UsersMultiselectWidget',
		'mw.widgets.CategoryMultiselectWidget',
		'OO.ui.NumberInputWidget',
		'OO.ui.TagMultiselectWidget',
		'OO.ui.NumberInputWidget',
		'OO.ui.CheckboxInputWidget',
		'OO.ui.ToggleSwitchWidget',
		'null',
		'info',
		'button',
		'mw.widgets.DateTimeInputWidget',
		'mw.widgets.DateInputWidget',
		'OO.ui.HiddenInputWidget',
		'OO.ui.SelectFileWidget',
		'month',
		'OO.ui.TextInputWidget',
		'OO.ui.DropdownInputWidget',
		'OO.ui.RadioSelectInputWidget',
		'OO.ui.ButtonSelectWidget',
		'OO.ui.ComboBoxInputWidget',
		'LookupElement',
		'OO.ui.TextInputWidget',
		'OO.ui.MultilineTextInputWidget',
		'OO.ui.TextInputWidget',
		'mw.widgets.TitleInputWidget',
		'mw.widgets.UserInputWidget',
		'uuid',
		'week'
	];

	JsonForms.registerHook( 'onDescribedByFetchSchema', function ( ref, jsonFormsInstance ) {
		// convert to JsonSchema:SchemaBuilder/InputOptions#/definitions/{{x-input}}"
		const baseName = ref.split( /[\\/]/ ).pop();
		if ( OOUIRelatedWidgets.includes( baseName ) ) {
			return 'JsonSchema:SchemaBuilder/InputOptions#/definitions/' + baseName;
		}
	} );

	$( '.jsonforms-form-wrapper' ).each( async function ( index, el ) {
		this.el = el;
		const data = $( el ).data().formData;
		const jsonFormsManageSchemas = new JsonFormsManageSchemas( el, data );
		await jsonFormsManageSchemas.initialize();
		const editor = await jsonFormsManageSchemas.createDefaultEditor();
	} );

} );
