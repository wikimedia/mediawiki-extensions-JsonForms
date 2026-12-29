export default {
	validation: 'onsubmit', // onsubmit, always, never
	template: 'default',
	max_depth: 16,
	path_separator: '.',
	default_additional_properties: false,
	use_lazy_properties: 'threshold', // never, always, threshold
	lazy_properties_threshold: 6,
	lazy_properties_layout: 'search+buttons', // search, buttons, search+buttons, sidebar
	remove_empty_scalar_properties: true,
	remove_false_properties: false,
	debug: false,

	// after the editor has been initialized and
	// before is ready
	onInit: function (jsonFormsInstance, jsoneditor) {
		jsoneditor.on('ready', () => {
			// update editor with new config
			// const config = {}
			// jsonFormsInstance.createEditor( jsonFormsInstance.el, { ...jsonFormsInstance.config, ...config } );
		});

		jsoneditor.on('change', () => {});

		// subeditor access
		const editorAB = jsoneditor.watch('root.a.b', (editor) => {
			// do something when the value changes
			// console.log('editorAB', editor.getValue());
		});

		// another way to register an event, this will fire
		// for each editor in the page, including nested editors
		// in the same form
		const context = this;
		const handleEvent = function (
			thisJsonFormsInstance,
			jsoneditor,
			eventData,
		) {
			eventData = eventData || {};
			switch (eventData.type) {
				case 'change':
				case 'buildComplete':
				case 'ready':
				case 'fancyTreeClickItem':
				case 'fancyTreeSelectItem':
				case 'pagedLayoutSetPage':
					break;
			}
		};

		// available events:
		// * change
		// * buildComplete
		// * ready
		// * fancyTreeClickItem
		// * fancyTreeSelectItem
		// * pagedLayoutSetPage
		jsonFormsInstance.registerEvent(context, 'change', handleEvent);
		jsonFormsInstance.registerEvent(context, 'buildComplete', handleEvent);
		jsonFormsInstance.registerEvent(context, 'ready', handleEvent);
		jsonFormsInstance.registerEvent(context, 'fancyTreeClickItem', handleEvent);
		jsonFormsInstance.registerEvent(
			context,
			'fancyTreeSelectItem',
			handleEvent,
		);
		jsonFormsInstance.registerEvent(context, 'pagedLayoutSetPage', handleEvent);

		const onBeforeSubEditorConstructor = function (editor) {};

		const onAfterSubEditorConstructor = function (editor) {};

		const onGetRegularInputWidget = function (
			inputName,
			inputConfig,
			options,
		) {};

		const onMetaSchemaFormatToInput = function (editor, { item, watched }) {};

		const onDescribedByFetchSchema = function (ref, editor) {};
		// available hooks
		JsonForms.registerHook(
			'beforeSubEditorConstructor',
			onBeforeSubEditorConstructor,
		);
		JsonForms.registerHook(
			'afterSubEditorConstructor',
			onAfterSubEditorConstructor,
		);
		JsonForms.registerHook('getRegularInputWidget', onGetRegularInputWidget);
		JsonForms.registerHook(
			'metaSchemaFormatToInput',
			onMetaSchemaFormatToInput,
		);
		JsonForms.registerHook(
			'onDescribedByFetchSchema',
			onDescribedByFetchSchema,
		);
	},
	callbacks: {
		enum_providers: {
			wikiList: function () {
				const cache = {};

				function parseBulletList(content) {
					const regex = /^\*\s*(.+)$/gm;
					const items = [];
					let match;

					while ((match = regex.exec(content)) !== null) {
						items.push(match[1]);
					}

					return items;
				}

				return {
					source: (editor, { item, watched }) => {
						const jsonForm = editor.jsoneditor.jsonFormsInstance;

						if (
							!editor.schema['x-enum-provider-config'] ||
							!editor.schema['x-enum-provider-config'].article
						) {
							console.log(
								'A key "article" must be specified in an object with key "x-enum-provider-config" in the enum schema',
							);

							return [];
						}

						const pageTitle = editor.schema['x-enum-provider-config'].article;
						if (cache[pageTitle]) {
							return cache[pageTitle];
						}

						return jsonForm.fetchArticleContent(pageTitle).then((content) => {
							cache[pageTitle] = parseBulletList(content);
							return cache[pageTitle];
						});
					},
					filter: (editor, { item, watched }) => {
						return true;
					},
					title: (editor, { item, watched }) => item.text,
					value: (editor, { item, watched }) => item.value,
				};
			},

			jsonList: function () {
				const cache = {};

				function parseJsonItems(content) {
					let data;
					try {
						data = JSON.parse(content);
					} catch (e) {
						console.log('jsonList: invalid JSON in article content', e);
						return [];
					}

					 // Supported:
					 // * { "k": "v" } map
					 // * [{ value, text }]
					 // * [{ key, label }]
					 // * [{ key, value }]
					 // * [{ value, label }]
					 // * [{ value }] value=value, text=value
					if (Array.isArray(data)) {
						return data.map((entry) => ({
							value: entry.value ?? entry.key ?? '',
							text: entry.text ?? entry.label ?? entry.value ?? '',
						}));
					}

					if (data && typeof data === 'object') {
						return Object.entries(data).map(([key, value]) => ({
							value: key,
							text: typeof value === 'string' ? value : String(value),
						}));
					}

					console.log(
						'jsonList: article content is not a JSON object or array',
					);
					return [];
				}

				return {
					source: (editor, { item, watched }) => {
						const jsonForm = editor.jsoneditor.jsonFormsInstance;

						if (
							!editor.schema['x-enum-provider-config'] ||
							!editor.schema['x-enum-provider-config'].article
						) {
							console.log(
								'A key "article" must be specified in an object with key "x-enum-provider-config" in the enum schema',
							);

							return [];
						}

						const pageTitle = editor.schema['x-enum-provider-config'].article;
						if (cache[pageTitle]) {
							return cache[pageTitle];
						}

						return jsonForm.fetchArticleContent(pageTitle).then((content) => {
							cache[pageTitle] = parseJsonItems(content);
							return cache[pageTitle];
						});
					},
					filter: (editor, { item, watched }) => {
						return true;
					},
					title: (editor, { item, watched }) => item.text,
					value: (editor, { item, watched }) => item.value,
				};
			},

			jsonSchemas: function () {
				let cache = null;
				let pending = null;

				return {
					source: (editor, { item, watched }) => {
						if (cache) return cache;
						if (pending) return pending;

						const api = new mw.Api();

						pending = api
							.get({
								action: 'query',
								list: 'allpages',
								apnamespace: 2100,
								aplimit: 'max',
								formatversion: 2,
							})
							.then((res) => {
								cache = res.query.allpages.map((page) => {
									const titleObj = new mw.Title(page.title);
									const baseTitle = titleObj.getMainText();
									return {
										text: baseTitle,
										value: baseTitle,
									};
								});
								pending = null;
								return cache;
							});

						return pending;
					},
					filter: (editor, { item, watched }) => {
						return true;
					},
					title: (editor, { item, watched }) => item.text,
					value: (editor, { item, watched }) => item.value,
				};
			},
		},
		autocomplete_providers: {
			jsonSchemas: function () {
				let cache = null;
				let pending = null;

				return {
					search: async (editor, input) => {
						// If we have cached results, filter them based on input
						if (cache) {
							if (!input) return cache;
							const lowerInput = input.toLowerCase();
							return cache.filter((item) =>
								item.text.toLowerCase().includes(lowerInput),
							);
						}

						if (pending) {
							return pending;
						}

						const api = new mw.Api();
						pending = api
							.get({
								action: 'query',
								list: 'allpages',
								apnamespace: 2100,
								aplimit: 'max',
								formatversion: 2,
							})
							.then((res) => {
								cache = res.query.allpages.map((page) => {
									const titleObj = new mw.Title(page.title);
									const baseTitle = titleObj.getMainText();
									return {
										text: baseTitle,
										value: baseTitle,
									};
								});
								pending = null;

								// Filter after caching if input exists
								if (input) {
									const lowerInput = input.toLowerCase();
									return cache.filter((item) =>
										item.text.toLowerCase().includes(lowerInput),
									);
								}
								return cache;
							});

						return pending;
					},
					getResultValue: (editor, result) => result.value,
					renderResult: (editor, result, props) => result.text,
				};
			},
		},

		// must be a function with a "compile" method
		template: {},

		actions: {
			submit: function (editor) {
				const jsonEditor = editor.jsoneditor;
				const jsonForm = jsonEditor.jsonFormsInstance;
				const validation = jsonEditor.validate();
				if (!validation.length) {
					const optionsEditor = jsonForm.getEditor('root.form.options');
					if (!jsonForm.submitForm) {
						// out of context
						return;
					}
					editor.disable();
					jsonForm
						.submitForm(jsonEditor, optionsEditor)
						.then(() => editor.enable())
						.catch((err) => {
							console.error('API error:', err);
							editor.enable();
						});
				} else {
					JsonForms.Alert('there are errors');
				}
			},
		},

		// currently not used
		upload: {},

		// an object of converter names returning a convertTo and convertFrom functions
		// the converter name must then be used in the schema using x-value-converter: [converter name]
		converters: {},

		preprocessSchema: function (jsoneditor, schema) {
			return schema;
		},

		preprocessData: function (jsoneditor, data) {
			return data;
		},

		postprocessData: function (jsoneditor, data) {
			return data;
		},

		events: {
			initialized: function (jsoneditor, eventData) {
				// console.log('event initialized via options', editor, eventData);
			},
			ready: function (jsoneditor, eventData) {
				// console.log('event ready via options', editor, eventData);
			},
			change: function (jsoneditor, eventData) {
				// console.log('event change via options', editor, eventData);
			},
			buildComplete: function (jsoneditor, eventData) {
				// console.log('event buildComplete via options', editor, eventData);
			},
			pagedLayoutSetPage: function (jsoneditor, eventData) {
				// console.log('event pagedLayoutSetPage via options', editor, eventData);
			},
			fancyTreeSelectItem: function (jsoneditor, eventData) {
				// console.log('event fancyTreeSelectItem via options', editor, eventData);
			},
			fancyTreeClickItem: function (jsoneditor, eventData) {
				// console.log('event fancyTreeClickItem via options', editor, eventData);
			},
		},
	},
};

