<?php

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
 * along with JsonForms.  If not, see <http://www.gnu.org/licenses/>.
 *
 * @file
 * @author thomas-topway-it <support@topway.it>
 * @copyright Copyright ©2025-2026, https://wikisphere.org
 */

use MediaWiki\Content\JsonContent;
use MediaWiki\Exception\ErrorPageError;
use MediaWiki\Extension\JsonForms\Aliases\Html as HtmlClass;
use MediaWiki\Extension\JsonForms\Aliases\Linker as LinkerClass;
use MediaWiki\Extension\JsonForms\Aliases\Title as TitleClass;
use MediaWiki\Extension\JsonForms\BaseRender;
use MediaWiki\Extension\JsonForms\FormBuilder;
use MediaWiki\Extension\JsonForms\ParametersProcessor;
use MediaWiki\Extension\JsonForms\QueryLinkParameters;
use MediaWiki\Extension\JsonForms\ResultWrapper;
use MediaWiki\Extension\JsonForms\SchemaProcessor;
use MediaWiki\Extension\JsonForms\SchemaUtils;
use MediaWiki\Extension\JsonForms\SlotEditor;
use MediaWiki\Extension\JsonForms\SlotHelper;
use MediaWiki\Extension\JsonForms\TemplateRender;
use MediaWiki\Extension\JsonForms\Utils\JsonValidator;
use MediaWiki\MediaWikiServices;
use MediaWiki\Revision\SlotRecord;

if ( is_readable( __DIR__ . '/../vendor/autoload.php' ) ) {
	include_once __DIR__ . '/../vendor/autoload.php';
}

class JsonForms {
	/** @var array */
	private static $slotsCache = [];

	/** @var array */
	private static $slotContentRuntime = [];

	/** @var int */
	public static $queryLimit = 500;

	/** @var array */
	public static $UserGroupsCache = [];

	/** @var UserGroupManager */
	public static $userGroupManager;

	public static function initialize() {
		self::$userGroupManager = MediaWikiServices::getInstance()->getUserGroupManager();
	}

	/**
	 * @return string
	 */
	public static function getUploadsFolder() {
		return ( !empty( $GLOBALS['wgJsonFormsUploadsFolder'] )
			? str_replace( '$IP', MW_INSTALL_PATH, $GLOBALS['wgJsonFormsUploadsFolder'] )
			: MW_INSTALL_PATH . '/JsonFormsUploadsFolder' );
	}

	/**
	 * @param Parser $parser
	 * @param mixed ...$argv
	 * @return array
	 */
	public static function parserFunctionViewSlot( Parser $parser, ...$argv ) {
		$parserOutput = $parser->getOutput();
		$context = RequestContext::getMain();
		$user = $context->getUser();

		$formSchema = (object)[
			'type' => 'object',
			'properties' => (object)[
				'mode' => (object)[
					'type' => 'string',
					// button, inline
					'default' => 'button'
				],
				'role' => (object)[
					'type' => 'string'
				],
				'slot' => (object)[
					'type' => 'string'
				],
				'path' => (object)[
					'type' => 'string'
				],
				'label' => (object)[
					'type' => 'string',
				],
				'format' => (object)[
					'type' => 'string',
					// render, raw
					'default' => 'render'
				],
				'query' => (object)[
					'type' => 'object',
				],
				'icon' => (object)[
					'type' => 'string',
				],
				'indicator' => (object)[
					'type' => 'string',
				],
				'title' => (object)[
					'type' => 'string',
				],
				// 'primary, progressive, destructive, safe',
				'flags' => (object)[
					'type' => 'string-array',
				],
				'framed' => (object)[
					'type' => 'boolean',
					'default' => true,
				],
				'active' => (object)[
					'type' => 'boolean',
					'default' => false,
				],
				'disabled' => (object)[
					'type' => 'boolean',
					'default' => false,
				],
				'invisibleLabel' => (object)[
					'type' => 'boolean',
					'default' => false,
				],
				'tabIndex' => (object)[
					'type' => 'integer',
				],
				'accessKey' => (object)[
					'type' => 'string',
				],
				'href' => (object)[
					'type' => 'string',
				],
				'target' => (object)[
					'type' => 'string',
				],
				'noFollow' => (object)[
					'type' => 'boolean',
					'default' => true,
				],
				'rel' => (object)[
					'type' => 'string-array',
				],
				'id' => (object)[
					'type' => 'string',
				],
				'classes' => (object)[
					'type' => 'string-array',
				],
			],
		];

		$titleText = $argv[0] ?? '';
		$parametersProcessor = new ParametersProcessor( $argv, $formSchema );
		$parametersProcessor->buildOptionsSchema();
		$allParameters = $parametersProcessor->getOptions();

		$role = $allParameters['role'] ?? $allParameters['slot'] ?? 'main';
		$mode = $allParameters['mode'] ?? 'button';

		$title = TitleClass::newFromText( $titleText );
		if ( !$title ) {
			return [ self::printError( $parserOutput, 'jsonforms-parserfunction-error-invalid-title' ), 'noparse' => true, 'isHTML' => true ];
		}

		$wikiPage = self::getWikiPage( $title );
		$content = $wikiPage ? self::getSlotContent( $wikiPage, $role ) : null;
		if ( $content === null ) {
			return [ self::printError( $parserOutput, 'jsonforms-parserfunction-error-no-slot' ), 'noparse' => true, 'isHTML' => true ];
		}

		$text = $content->getText();
		if ( $text === '' ) {
			return [ self::printError( $parserOutput, 'jsonforms-parserfunction-error-no-data' ), 'noparse' => true, 'isHTML' => true ];
		}

		if ( $mode === 'inline' ) {
			switch ( $content->getModel() ) {
				case 'json':
					$json = json_decode( $text, false );
					if ( json_last_error() !== JSON_ERROR_NONE ) {
						return [ self::printError( $parserOutput, 'jsonforms-parserfunction-error-invalid-json' ), 'noparse' => true, 'isHTML' => true ];
					}
					if ( !empty( $allParameters['path'] ) ) {
						$json = SchemaUtils::getValueByPath( $json, $allParameters['path'] );
					}
					$jsonContent = new \JsonContent( '' );
					$text = $jsonContent->rootValueTable( $json );
					break;

				default:
					// Non-JSON content
					$text = htmlspecialchars( $text, ENT_QUOTES );
					break;
			}

			$html = HtmlClass::rawElement(
				'div',
				[ 'class' => 'jsonforms-slot-view-container' ],
				HtmlClass::rawElement(
					'details',
					[ 'class' => 'jsonforms-slot-view-details' ],
					HtmlClass::element( 'summary', [ 'class' => 'mw-slot-details-summary' ], $role ) .
						$text
				)
			);

			$parserOutput->addModules( [ 'mediawiki.content.json' ] );

			return [ $html, 'noparse' => true, 'isHTML' => true ];
		}

		$href = $title->getFullUrl();
		$query = [ 'slot' => $role, 'format' => $allParameters['format'] ];
		$href = wfAppendQuery( $href, $query );

		$allParameters['label'] = htmlspecialchars( $allParameters['label'] ?? wfMessage( 'jsonforms-slot-view-button-label', $role )->text(), ENT_QUOTES );

		$allParameters['href'] = $href;

		$parserOutput->setEnableOOUI();
		\OOUI\Theme::setSingleton( new \OOUI\WikimediaUITheme() );

		$ret = (string)new OOUI\ButtonWidget( $allParameters );

		return [ $ret, 'noparse' => true, 'isHTML' => true ];
	}

	/**
	 * @param Parser $parser
	 * @param mixed ...$argv
	 * @return array
	 */
	public static function parserFunctionButton( Parser $parser, ...$argv ) {
		$parserOutput = $parser->getOutput();
		$context = RequestContext::getMain();
		$user = $context->getUser();

/*
{{#jsonformsbutton: pagename
|label
|classes=
|icon=
}}
*/
		$formSchema = (object)[
			'type' => 'object',
			'properties' => (object)[
				'query' => (object)[
					'type' => 'object',
				],
				'primary' => (object)[
					'type' => 'boolean',
					'default' => false,
				],
				'label' => (object)[
					'type' => 'string',
				],
				'icon' => (object)[
					'type' => 'string',
				],
				'indicator' => (object)[
					'type' => 'string',
				],
				'title' => (object)[
					'type' => 'string',
				],
				// 'primary, progressive, destructive, safe',
				'flags' => (object)[
					'type' => 'string-array',
				],
				'framed' => (object)[
					'type' => 'boolean',
					'default' => true,
				],
				'active' => (object)[
					'type' => 'boolean',
					'default' => false,
				],
				'disabled' => (object)[
					'type' => 'boolean',
					'default' => false,
				],
				'invisibleLabel' => (object)[
					'type' => 'boolean',
					'default' => false,
				],
				'tabIndex' => (object)[
					'type' => 'integer',
				],
				'accessKey' => (object)[
					'type' => 'string',
				],
				'href' => (object)[
					'type' => 'string',
				],
				'target' => (object)[
					'type' => 'string',
				],
				'noFollow' => (object)[
					'type' => 'boolean',
					'default' => true,
				],
				'rel' => (object)[
					'type' => 'string-array',
				],
				'id' => (object)[
					'type' => 'string',
				],
				'classes' => (object)[
					'type' => 'string-array',
				],
			],
		];

		$href = $argv[0];

		$parametersProcessor = new ParametersProcessor( $argv, $formSchema );
		$parametersProcessor->buildOptionsSchema();
		$allParameters = $parametersProcessor->getOptions();

		if ( empty( $allParameters['primary'] ) && empty( $allParameters['flags'] ) ) {
			$allParameters['flags'] = [ 'progressive', 'primary' ];
		}

		if ( filter_var( $href, FILTER_VALIDATE_URL ) === false ) {
			$title = TitleClass::newFromText( $href );
			$href = $title->getFullUrl();

			if ( empty( $allParameters['label'] ) ) {
				$allParameters['label'] = $title->getText();
			}

			if ( $allParameters['query'] && is_array( $allParameters['query'] ) ) {
			// $href = wfAppendQuery( $href, $allParameters['query'] );
			}
		}

		if ( empty( $allParameters['label'] ) ) {
			return [ self::printError( $parserOutput, 'jsonforms-parserfunction-error-no-label' ), 'noparse' => true, 'isHTML' => true ];
		}

		$allParameters['href'] = $href;

		$parserOutput->setEnableOOUI();
		\OOUI\Theme::setSingleton( new \OOUI\WikimediaUITheme() );

		$ret = (string)new OOUI\ButtonWidget( $allParameters );

		return [ $ret, 'noparse' => true, 'isHTML' => true ];
	}

	/**
	 * @param Parser $parser
	 * @param mixed ...$argv
	 * @return array
	 */
	public static function parserFunctionRender( Parser $parser, ...$argv ) {
		$parserOutput = $parser->getOutput();
		$context = RequestContext::getMain();
		$user = $context->getUser();

		// @TODO, create separate schema
		$formSchema = (object)[
			'type' => 'object',
			'properties' => (object)[
				'isHTML' => (object)[
					'type' => 'boolean',
					'default' => false,
				],
				'noparse' => (object)[
					'type' => 'boolean',
					'default' => false,
				],
				'template' => (object)[
					'type' => 'string',
				],
				'path' => (object)[
					'type' => 'string',
				],
				'slot' => (object)[
					'type' => 'string',
					'default' => SLOT_ROLE_JSONFORMS_DATA,
				],
				'print_scalar' => (object)[
					'type' => 'bool',
					'default' => false,
				],
			],
		];

		$titleText = $argv[0];

		$parametersProcessor = new ParametersProcessor( $argv, $formSchema );
		$parametersProcessor->buildOptionsSchema();
		$allParameters = $parametersProcessor->getOptions();

		$title = TitleClass::newFromText( $titleText );
		$wikiPage = self::getWikiPage( $title );

		$slot = $allParameters['slot'];
		$originalNamed = $parametersProcessor->getOriginalNamed();
		if ( empty( $originalNamed['slot'] ) ) {
			$slot = self::getDataRole( $wikiPage );
		}

		$text = self::getSlotText( $wikiPage, $slot );
		$json = $text ? json_decode( $text, false ) : [];

		if ( !empty( $allParameters['path'] ) ) {
			$json = SchemaUtils::getValueByPath( $json, $allParameters['path'] );
		}

		if ( empty( $json ) ) {
			$ret = self::printError(
				$parserOutput,
				'jsonforms-parserfunction-error-no-data',
			);

			return [ $ret, 'noparse' => true, 'isHTML' => true ];
		}

		$slotMetadata = self::getMetadata( $wikiPage, $slot );

		if ( empty( (array)$slotMetadata ) || empty( $slotMetadata->schema ) ) {
			$ret = self::printError(
				$parserOutput,
				'jsonforms-parserfunction-error-no-metadata',
			);

			return [ $ret, 'noparse' => true, 'isHTML' => true ];
		}

		$allParameters['schema'] = $slotMetadata->schema;

		$templateRender = new TemplateRender( $user, $title, $allParameters, $slotMetadata );
		$templateRender->setParser( $parser );

		$ret = $templateRender->render( $json );

		if (
			$allParameters['isHTML'] === true &&
			$allParameters['noparse'] === false
		) {
			$ret = BaseRender::recursiveTagParseFully( $parser, $ret );
		}

		return [
			$ret,
			'noparse' => $allParameters['noparse'],
			'isHTML' => $allParameters['isHTML']
		];
	}

	/**
	 * @param Parser $parser
	 * @param mixed ...$argv
	 * @return array
	 */
	public static function parserFunctionForm( Parser $parser, ...$argv ) {
		$parserOutput = $parser->getOutput();
		$parserOutput->setExtensionData( 'jsonforms', true );

		$context = RequestContext::getMain();
		$output = $context->getOutput();
		$user = $context->getUser();

		$functionReturn = static function ( $value ) {
			return [ $value, 'noparse' => true, 'isHTML' => true ];
		};

		if ( empty( $argv[0] ) ) {
			return $functionReturn(
				self::printError(
					$parserOutput,
					'jsonforms-parserfunction-error-no-form-name',
				),
			);
		}

		$formName = $argv[0];
		$data = [];
		$errorMessage = null;

		$formSchema = self::getSourceSchema(
			'CreatePageForm',
			'JsonSchema/Core',
		);

		if ( !$formSchema ) {
			throw new MWException( 'Cannot load core schema' );
		}

		$formSchemaPopupConfig = self::getSourceSchema(
			'ButtonWidgetSchema',
			'JsonSchema/Core',
		);

		SchemaUtils::setValueByPath( $formSchema, 'properties.popup_button_config', $formSchemaPopupConfig );

		$parametersProcessor = new ParametersProcessor( $argv, $formSchema );
		$parametersProcessor->buildOptionsSchema();

		// default options merged with inline options
		$allParameters = $parametersProcessor->getOptions();

		$formDescriptor = self::getSourceSchema( $formName, 'JsonForm' );

		if ( !$formDescriptor ) {
			return $functionReturn(
				self::printError(
					$parserOutput,
					'jsonforms-parserfunction-error-no-form',
				),
			);
		}

		$formDescriptor = $parametersProcessor->mergeFormDescriptor( $formDescriptor );

		if ( empty( $formDescriptor->schema ) ) {
			return $functionReturn(
				self::printError(
					$parserOutput,
					'jsonforms-parserfunction-error-no-schema',
				),
			);
		}

		if ( empty( $formDescriptor->name ) ) {
			$formDescriptor->name = $formName;
		}

		// Handle css_class
		$css_classes = [];
		if ( !empty( $formDescriptor->css_class ) ) {
			$css_classes[] = $formDescriptor->css_class;
		}

		if ( $formDescriptor->view !== 'popup' ) {
			if ( $formDescriptor->no_frame !== true ) {
				$css_classes[] = 'jsonforms-form-inline';
			} else {
				$css_classes[] = 'jsonforms-form-no-frame';
			}

		} else {
			$css_classes[] = 'jsonforms-form-popup';
		}

		$formDescriptor->css_class = implode( ' ', $css_classes );

		$result = self::getPageForm( $user, $output, $formDescriptor );

		return [ $result, 'noparse' => true, 'isHTML' => true ];

		/*
		$parser->addTrackingCategory( "jsonforms-trackingcategory-parserfunction-$function" );
		$title = $parser->getTitle();

		$spinner = HtmlClass::rawElement(
			'div',
			[ 'class' => 'mw-rcfilters-spinner mw-rcfilters-spinner-inline', 'style' => 'display:none' ],
			HtmlClass::element(
				'div',
				[ 'class' => 'mw-rcfilters-spinner-bounce' ]
			)
		);

		$errorMessage = '';
		return [
			$errorMessage . HtmlClass::rawElement(
				'div',
				[
					'class' => 'VisualDataFormItem VisualDataFormWrapper',
					'data-form-data' => json_encode( $formData )
				],
				wfMessage( "visualdata-parserfunction-$function-placeholder" )->text()
			),
			'noparse' => true,
			'isHTML' => true
		];
*/
	}

	/**
	 * @param User $user
	 * @param Output $output
	 * @param array $formDescriptor
	 * @return string
	 */
	public static function getPageForm( $user, $output, $formDescriptor ) {
		$builder = new FormBuilder( $user, $output, $formDescriptor );
		return $builder->build();
	}

	/**
	 * @param User $user
	 * @param Output $output
	 * @param array $formDescriptor
	 * @return array
	 */
	public static function getFormData( $user, $output, $formDescriptor ) {
		$builder = new FormBuilder( $user, $output, $formDescriptor );
		return $builder->buildJson();
	}

	/**
	 * @param mixed $content
	 * @param stdClass $titleStr
	 * @return mixed
	 */
	public static function processFormData( $content, $slotMetadata ) {
		$json = SlotEditor::parseMaybeJSON( $content );

		$callback = static function ( &$parent, $key, &$value, $pathArr ) use (
			$slotMetadata
		) {
			$path = implode( '.', $pathArr );
			if (
				$slotMetadata &&
				isset( $slotMetadata->originalValues )
			) {
				$originalValues = (array)$slotMetadata->originalValues;

				if ( isset( $originalValues[$path] ) ) {
					$parent->{$key} = $originalValues[$path];
				}
			}
		};

		return SchemaUtils::traverseSchema( $json, $callback );
	}

	/**
	 * @param Context $context
	 * @param string $titleStr
	 * @return mixed
	 */
	public static function getArticleMetadata( $context, $titleStr ) {
		$parserOptions = ParserOptions::newFromContext( $context );
		$title = TitleClass::newFromText( $titleStr );
		$wikiPage = self::getWikiPage( $title );
		$parserOutput = $wikiPage->getParserOutput( $parserOptions );
		return $parserOutput->getExtensionData( 'JsonForms' );
	}

	/**
	 * @param int $ns
	 * @return string|null
	 */
	public static function getFormattedNamespace( $ns ) {
		$formattedNamespaces = MediaWikiServices::getInstance()
			->getContentLanguage()
			->getFormattedNamespaces();

		if ( isset( $formattedNamespaces[$ns] ) ) {
			return $formattedNamespaces[$ns];
		}

		return '';
	}

	/**
	 * @param WikiPage $wikiPage
	 * @param string|null $slotKey
	 * @return mixed
	 */
	public static function getMetadata( $wikiPage, $slotKey = null ) {
		$text = self::getSlotText( $wikiPage, SLOT_ROLE_JSONFORMS_METADATA );
		if ( $text ) {
			$metadata = json_decode( $text, false );

			if ( !$slotKey ) {
				return $metadata;
			}

			if ( !$metadata ) {
				return null;
			}

			if ( !property_exists( $metadata, 'slots' ) || !is_object( $metadata->slots ) ) {
				return null;
			}

			if ( !property_exists( $metadata->slots, $slotKey ) || !is_object( $metadata->slots->$slotKey ) ) {
				return null;
			}

			return $metadata->slots->$slotKey;
		}

		return $metadata ?? new stdClass();
	}

	/**
	 * @see https://www.php.net/manual/en/function.array-merge-recursive.php
	 * @param array $arr1
	 * @param array $arr2
	 * @param bool $replaceLists false
	 * @return array
	 */
	public static function arrayMergeRecursive(
		$arr1,
		$arr2,
		$replaceLists = false,
	) {
		$ret = $arr1;

		if ( self::isList( $arr1 ) && self::isList( $arr2 ) ) {
			if ( $replaceLists ) {
				return $arr2;
			}

			// append values to list
			foreach ( $arr2 as $value ) {
				$ret[] = $value;
			}

			return $ret;
		}

		foreach ( $arr2 as $key => $value ) {
			if ( is_array( $value ) && isset( $ret[$key] ) && is_array( $ret[$key] ) ) {
				$ret[$key] = self::arrayMergeRecursive(
					$ret[$key],
					$value,
					$replaceLists,
				);
			} else {
				$ret[$key] = $value;
			}
		}

		return $ret;
	}

	/**
	 * @param array $arr
	 * @see https://stackoverflow.com/questions/173400/how-to-check-if-php-array-is-associative-or-sequential
	 * @return bool
	 */
	public static function isList( $arr ) {
		if ( function_exists( 'array_is_list' ) ) {
			return array_is_list( $arr );
		}
		if ( $arr === [] ) {
			return true;
		}
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}

	/**
	 * @return array
	 */
	public static function getDefaultTrackingCategories() {
		$services = MediaWikiServices::getInstance();
		$trackingCategories = $services->getTrackingCategories()->getTrackingCategories();

		$ret = [];
		foreach ( $trackingCategories as $value ) {
			foreach ( $value['cats'] as $title_ ) {
				$ret[] = $title_->getText();
			}
		}
		return $ret;
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @return array
	 */
	public static function getTrackingCategories( $title ) {
		$ret = self::getCategories( $title );

		$trackingCategories = self::getDefaultTrackingCategories();
		foreach ( $ret as $key => $category ) {
			if ( !in_array( $category, $trackingCategories ) ) {
				unset( $ret[$key] );
			}
		}

		return array_values( $ret );
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @return array
	 */
	public static function getNonAnnotatedCategories( $title ) {
		$ret = self::getCategories( $title );

		// remove tracking categories
		$trackingCategories = self::getTrackingCategories( $title );
		foreach ( $ret as $key => $category ) {
			if ( in_array( $category, $trackingCategories ) ) {
				unset( $ret[$key] );
			}
		}

		// remove categories annotated on the page,
		// since we will not tinker with wikitext
		// necessary only if content model is wikitext
		$wikiPage = self::getWikiPage( $title );
		if ( $wikiPage->getContentModel() === CONTENT_MODEL_WIKITEXT ) {
			$data = self::getMetadata( $wikiPage );
			if ( $data && !empty( $data->categories ) ) {
				foreach ( $ret as $key => $category ) {
					if ( !in_array( $category, $data->categories ) ) {
						unset( $ret[$key] );
					}
				}
			}
		}

		return array_values( $ret );
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @return array
	 */
	public static function getCategories( $title ) {
		if ( !$title || !$title->isKnown() ) {
			return [];
		}

		$wikiPage = self::getWikiPage( $title );

		// a special page
		if ( !$wikiPage ) {
			return [];
		}

		$arr = $wikiPage->getCategories();
		$ret = [];
		foreach ( $arr as $title_ ) {
			$ret[] = $title_->getText();
		}

		return $ret;
	}

	/**
	 * @param MediaWiki\Parser\ParserOutput $parserOutput
	 * @param string $msg
	 * @return string
	 */
	public static function printError( $parserOutput, $msg ) {
		$parserOutput->setEnableOOUI();
		\OOUI\Theme::setSingleton( new \OOUI\WikimediaUITheme() );

		return (string)new \OOUI\MessageWidget( [
			'type' => 'error',
			'label' => new \OOUI\HtmlSnippet( wfMessage( $msg )->parse() ),
		] );
	}

	/**
	 * @param Output $output
	 * @param mixed $value
	 * @return string
	 */
	public static function parseWikitext( $output, $value ) {
		// return $this->parser->recursiveTagParseFully( $str );
		return Parser::stripOuterParagraph( $output->parseAsContent( $value ) );
	}

	/**
	 * @param Output $output
	 * @param array $formData
	 * @return ResultWrapper
	 */
	public static function getJsonForm( $output, $formData = [] ) {
		$res = self::prepareFormData( $output, $formData );
		if ( !$res->ok ) {
			return ResultWrapper::failure( $res->error );
		}

		return self::getJsonFormHtml( $res->value );
	}

	/**
	 * @param Output $output
	 * @param stdClass $rawSchema
	 * @return ResultWrapper
	 */
	public static function processSchema( $output, $rawSchema ) {
		return SchemaProcessor::processSchema( $output, $rawSchema );
	}

	/**
	 * @param Output $output
	 * @param stdClass $data
	 * @return ResultWrapper
	 */
	public static function prepareFormData( $output, $data ) {
		if ( !empty( $data->schema ) ) {
			$data->schema = self::processSchema( $output, $data->schema );
		}

		if (
			property_exists( $data, 'formDescriptor' ) &&
			property_exists( $data->formDescriptor, 'editor_options' ) &&
			!empty( (array)$data->formDescriptor->editor_options )
		) {
			$options = $data->formDescriptor->editor_options;
			if ( !empty( (array)$options->base_options ) ) {
				$pathArr = explode( ':', $options->base_options );
				$filePath = __DIR__ . '/../data/MediaWiki/' . $pathArr[1] . '.js';
				$titleText = $options->base_options;
				$data->editorOptions = self::getLatestResource( $titleText, $filePath, );
			}
		}

		return $data;
	}

	/**
	 * @param array $config
	 * @return ResultWrapper
	 */
	public static function getJsonFormHtml( $config ) {
		$loadingContainer = HtmlClass::rawElement(
			'div',
			[
				'class' => 'rcfilters-head mw-rcfilters-head',
				'id' => 'mw-rcfilters-spinner-wrapper',
				'style' => 'position: relative',
			],
			HtmlClass::rawElement(
				'div',
				[
					'class' => 'initb mw-rcfilters-spinner',
					'style' => 'margin-top: auto; top: 25%',
				],
				HtmlClass::element( 'div', [
					'class' => 'inita mw-rcfilters-spinner-bounce',
				] ),
			),
		);

		$loadingPlaceholder = HtmlClass::rawElement(
			'div',
			[ 'class' => 'jsonforms-form-placeholder' ],
			// $this->msg( 'jsonforms-loading-placeholder' )->text()
			wfMessage( 'jsonforms-loading-placeholder' )->text(),
		);

		$ret = HtmlClass::rawElement(
			'div',
			[
				'data-form-data' => json_encode( $config ),
				'class' =>
					'jsonforms-form jsonforms-form-wrapper' .
					( !isset( $config->formDescriptor->css_class )
						? ''
						: ' ' . $config->formDescriptor->css_class ),
				'style' => !isset( $config->formDescriptor->inline_css )
					? ''
					: $config->formDescriptor->inline_css,
			],
			$loadingContainer . $loadingPlaceholder,
		);

		return ResultWrapper::success( $ret );
	}

	/**
	 * @param Parser $parser
	 * @param mixed ...$argv
	 * @return array
	 */
	public static function parserFunctionQueryLink( Parser $parser, ...$argv ) {
		$parserOutput = $parser->getOutput();

		/*
{{#jsonformsquerylink: pagename
|label
|class=
|class-attr-name=class
|target=
|target-attr-name=target
|a=b
|c=d
|...
}}
*/
		$queryLinkParameters = new QueryLinkParameters( $argv );
		// known named

		// unknown named
		$query = $queryLinkParameters->getQuery();
		$attr = $queryLinkParameters->getAttributes();
		$text = $queryLinkParameters->getText();
		$title = $queryLinkParameters->getTitle();

		if ( !empty( $attr['target'] ) && $attr['target'] === '_blank' ) {
			$attr['class'] = ( empty( $attr['class'] ) ? 'external text'
				: $attr['class'] . ' external text' );
		}

		$values = $queryLinkParameters->getValues();

		// *** alternatively use $linkRenderer->makePreloadedLink
		// or $GLOBALS['wgArticlePath'] and wfAppendQuery
		if ( filter_var( $values[0], FILTER_VALIDATE_URL ) === false ) {
			$ret = LinkerClass::link( $title, $text, $attr, $query );

		} else {
			$attr['href'] = $values[0];
			$ret = HtmlClass::Element( 'a', $attr, $text );
		}

		return [ $ret, 'noparse' => true, 'isHTML' => true ];
	}

	/**
	 * @param OutputPage $outputPage
	 * @param Title|MediaWiki\Title\Title $specialTitle
	 * @param Title|MediaWiki\Title\Title $title
	 * @param string $messageKey
	 * @return void
	 */
	public static function renderNamespaceMessage(
		OutputPage $outputPage,
		$specialTitle,
		$title,
		string $messageKey,
	): void {
		$outputPage->enableOOUI();

		$url = $specialTitle->getLinkURL( [
			'action' => 'edit',
			'pageid' => $title->getID()
		] );

		$html = new \OOUI\MessageWidget( [
			'type' => 'info',
			'icon' => 'edit',
			'label' => new \OOUI\HtmlSnippet(
				wfMessage( $messageKey, $url )->text()
			),
			'classes' => [ 'json-forms-namespace-message' ]
		] );

		// display OOUI icons
		$outputPage->addModuleStyles( [
			'oojs-ui.styles.icons-editing-core',
			'ext.JsonForms.Namespace.styles'
		] );

		$outputPage->prependHTML( (string)$html );
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @return bool
	 */
	public static function isKnownArticle( $title ) {
		// *** unfortunately we cannot always rely on $title->isContentPage()
		// @see https://github.com/debtcompliance/EmailPage/pull/4#discussion_r1191646022
		// or use $title->exists()
		return $title &&
			$title->canExist() &&
			$title->getArticleID() > 0 &&
			$title->isKnown();
	}

	/**
	 * @param OutputPage $outputPage
	 * @return void
	 */
	public static function printInfobox( $outputPage ) {
		BaseRender::printInfobox( $outputPage );
	}

	/**
	 * @param string $name
	 * @param string|null $path
	 * @return stdClass|false
	 */
	public static function getSourceSchema( $name, $path = null ) {
		$services = MediaWikiServices::getInstance();

		// JsonSchema:SchemaBuilder/EnumProvider
		// from the api
		if ( !$path ) {
			$title = TitleClass::newFromText( $name, $path ?? NS_JSONSCHEMA );
			if ( $title && $title->isKnown() ) {
				$name = $title->getText();
				$ns = $title->getNamespace();
				$formattedNamespaces = $services
					->getContentLanguage()
					->getFormattedNamespaces();
				$path = $formattedNamespaces[$ns];
			} else {
				// Fallback: extract path from the name or use default
				[ $path, $name ] = explode( ':', $name, 2 );
			}
		}

		$pathArr = explode( '/', $path );
		$namespace = array_shift( $pathArr );
		$titleText =
			$namespace .
			':' .
			( count( $pathArr ) ? implode( '/', $pathArr ) . '/' : '' ) .
			$name;

		$filePath = __DIR__ . '/../data/' . $path . '/' . $name . '.json';

		$services
			->getHookContainer()
			->run( 'JsonForms::GetLatestResource', [
				&$titleText,
				&$filePath,
		] );

		$content = self::getLatestResource( $titleText, $filePath );
		if ( $content ) {
			$ret = json_decode( $content, false );
			if ( is_object( $ret ) ) {
				return $ret;
			}
		}

		return false;
	}

	/**
	 * Get the last revision timestamp of a page
	 *
	 * @param string $titleText
	 * @param string $filePath
	 * @return string|null
	 */
	public static function getLatestResource( $titleText, $filePath ) {
		$title = TitleClass::newFromText( $titleText );

		if ( $title && $title->isKnown() ) {
			$pageTimestamp = (int)self::getPageLastRevisionTimestamp( $title, TS_UNIX );
		} else {
			$pageTimestamp = 0;
		}

		$fileTimestamp = ( file_exists( $filePath ) && is_readable( $filePath ) )
			? filemtime( $filePath )
			: 0;

		if ( !$pageTimestamp && !$fileTimestamp ) {
			return null;
		}

		if ( $pageTimestamp === 0 || $fileTimestamp > $pageTimestamp ) {
			$content = file_get_contents( $filePath );
			if ( !$content ) {
				return null;
			}

			$modelId = strtolower( pathinfo( $filePath, PATHINFO_EXTENSION ) );
			if ( $modelId === 'js' ) {
				$modelId = 'javascript';
			}

			$slots = [
				[
					'role' => SlotRecord::MAIN,
					'model' => $modelId,
					'text' => $content,
				]
			];

			$errors = [];
			if ( $title->isKnown() ) {
				$user = User::newSystemUser( 'Maintenance script', [ 'steal' => true ] );
				self::saveRevision( $user, $title, $slots, $errors );

			} else {
				$timestamp = wfTimestampNow();
				self::importRevision( $title, $slots, $timestamp, $errors );
			}

			if ( count( $errors ) ) {
			// "Invalid json:" . implode( PHP_EOL, $errors)
				throw new ErrorPageError( 'jsonforms-json-error-title', 'jsonforms-json-error', [ $errors[0], $title->getFullText() ] );
			}

			return $content;
		}

		return self::getArticleContent( $title );
	}

	/**
	 * Get the last revision timestamp of a page
	 *
	 * @param Title|MediaWiki\Title\Title $title
	 * @param string $format Output format
	 * @return string|null
	 */
	public static function getPageLastRevisionTimestamp( $title, $format = TS_MW ) {
		$wikiPage = MediaWikiServices::getInstance()
			->getWikiPageFactory()
			->newFromTitle( $title );

		$revisionRecord = $wikiPage->getRevisionRecord();
		if ( !$revisionRecord ) {
			return null;
		}

		$timestamp = $revisionRecord->getTimestamp();
		// convert format
		return wfTimestamp( $format, $timestamp );
	}

	/**
	 * @param OutputPage $output
	 * @param array $config
	 * @return void
	 */
	public static function addJsConfigVars( $output, $config = [] ) {
		$title = $output->getTitle();
		$user = $output->getUser();
		$context = $output->getContext();

		$schemaPath = self::getFullUrlOfNamespace( NS_JSONSCHEMA );
		$VEForAll = false;
		if (
			ExtensionRegistry::getInstance()->isLoaded( 'VEForAll' ) &&
			self::visualEditorIsEnabled( $user )
		) {
			$userOptionsManager = MediaWikiServices::getInstance()->getUserOptionsManager();
			$userOptionsManager->setOption( $user, 'visualeditor-enable', true );
			$VEForAll = true;
			$output->addModules( 'ext.veforall.main' );
		}

		$groups = [ 'sysop', 'bureaucrat', 'jsonforms-admin' ];
		$showOutdatedVersion =
			empty( $GLOBALS['wgJsonFormsDisableVersionCheck'] ) &&
			( $user->isAllowed( 'jsonforms-canmanageschema' ) ||
				count( array_intersect( $groups, self::getUserGroups( $user ) ) ) );

		$config = array_merge(
			[
				'schemaPath' => $schemaPath,
				'currentTitle' => $title->getFullText(),
				// 'actionUrl' => SpecialPage::getTitleFor( 'VisualDataSubmit', $title->getPrefixedDBkey() )->getLocalURL(),
				'isNewPage' =>
					$title->getArticleID() === 0 || !$title->isKnown(),
				// 'allowedMimeTypes' => $allowedMimeTypes,
				'caneditdata' => $user->isAllowed( 'jsonforms-caneditdata' ),
				'canmanageschemas' => $user->isAllowed(
					'jsonforms-canmanageschemas',
				),
				'canmanageforms' => $user->isAllowed(
					'jsonforms-canmanageforms',
				),
				'contentModels' => array_flip( self::getContentModels() ),
				'roleContentModelMap' => SlotHelper::getRoleContentModelMap(),
				'contentModel' => $title->getContentModel(),
				'VEForAll' => $VEForAll,
				'captchaSiteKey' => $GLOBALS['wgJsonFormsReCaptchaSiteKey'],

				// @TODO or move to api
				'jsonSlots' => SlotHelper::getJsonSlots(),
				'slotRoles' => SlotHelper::getSlotRoles(),
				'jsonContentModels' => SlotHelper::getJsonContentModels(),

				// 'maptiler-apikey' => $GLOBALS['wgJsonFormsMaptilerApiKey']
				'jsonforms-show-notice-outdated-version' => $showOutdatedVersion,
			],
			$config,
		);

		// @TODO alternatively load the outer form here, since can be shared
		$output->addJsConfigVars( [
			// @see VEForAll ext.veforall.target.js -> getPageName
			'wgPageFormsTargetName' => ( $title && $title->canExist()
				? $title
				: TitleClass::newMainPage()
			)->getFullText(),

			'jsonforms' => $config,
		] );
	}

	/**
	 * @see includes/api/ApiBase.php
	 * @param User $user
	 * @param Title|MediaWiki\Title\Title $title
	 * @param array &$errors
	 * @return bool
	 */
	public static function checkWritePermissions( $user, $title, &$errors ) {
		$services = MediaWikiServices::getInstance();

		$actions = [ 'edit' ];
		if ( !$title->isKnown() ) {
			$actions[] = 'create';
		}

		$status = new MediaWiki\Permissions\PermissionStatus();
		foreach ( $actions as $action ) {
			$user->authorizeWrite( $action, $title, $status );
		}
		return $status->isGood();
	}

	/**
	 * @param int $ns
	 * @return string
	 */
	public static function getFullUrlOfNamespace( $ns ) {
		global $wgArticlePath;

		$formattedNamespaces = MediaWikiServices::getInstance()
			->getContentLanguage()
			->getFormattedNamespaces();
		$namespace = $formattedNamespaces[$ns];

		$schemaUrl = str_replace( '$1', "$namespace:", $wgArticlePath );
		return MediaWikiServices::getInstance()
			->getUrlUtils()
			->expand( $schemaUrl );
	}

	/**
	 * @see \MediaWiki\Extension\VisualEditor\Services\VisualEditorAvailabilityLookup::isEnabledForUser
	 * @param User $user
	 * @return bool
	 */
	private static function visualEditorIsEnabled( $user ) {
		$services = MediaWikiServices::getInstance();
		$veConfig = $services->getConfigFactory()->makeConfig( 'visualeditor' );
		$userOptionsLookup = $services->getUserOptionsLookup();
		$isBeta =
			$veConfig->has( 'VisualEditorEnableBetaFeature' ) &&
			$veConfig->get( 'VisualEditorEnableBetaFeature' );

		return ( $isBeta
			? $userOptionsLookup->getOption( $user, 'visualeditor-enable' )
			: !$userOptionsLookup->getOption(
				$user,
				'visualeditor-betatempdisable',
			) ) &&
			!$userOptionsLookup->getOption( $user, 'visualeditor-autodisable' );
	}

	/**
	 * @see includes/specials/SpecialChangeContentModel.php
	 * @return array
	 */
	public static function getContentModels() {
		$services = MediaWiki\MediaWikiServices::getInstance();
		$contentHandlerFactory = $services->getContentHandlerFactory();
		$models = $contentHandlerFactory->getContentModels();
		$options = [];

		foreach ( $models as $model ) {
			$handler = $contentHandlerFactory->getContentHandler( $model );

			if ( !$handler->supportsDirectEditing() ) {
				continue;
			}

			$options[ContentHandler::getLocalizedName( $model )] = $model;
		}

		ksort( $options );

		return $options;
	}

	/**
	 * @param WikiPage $wikiPage
	 * @return string|null
	 */
	public static function getDataRole( WikiPage $wikiPage ): ?string {
		$revisionRecord = $wikiPage->getRevisionRecord();
		if ( !$revisionRecord ) {
			return null;
		}

		$slots = $revisionRecord->getSlots()->getSlots();
		foreach ( $slots as $role => $slot ) {
			if ( $role === SLOT_ROLE_JSONFORMS_DATA ) {
				return $role;
			}
		}

		foreach ( $slots as $role => $slot ) {
			if ( $slot->getContent() instanceof JsonContent ) {
				return $role;
			}
		}

		return null;
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @return MediaWiki\Revision\RevisionRecord|null
	 */
	public static function revisionRecordFromTitle( $title ) {
		$wikiPage = self::getWikiPage( $title );
		if ( !$wikiPage ) {
			return null;
		}
		return $wikiPage->getRevisionRecord();
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @param string $role
	 * @param string $content
	 * @return
	 */
	public static function setSlotContentRuntime( $title, $role, $content ) {
		$key = $title->getFullText() . $role;
		self::$slotContentRuntime[ $key ] = $content;
	}

	/**
	 * @param WikiPage $wikiPage
	 * @param string $role
	 * @return null|string
	 */
	public static function getSlotText( $wikiPage, $role = SlotRecord::MAIN ) {
		$key_ = $wikiPage->getTitle()->getFullText() . $role;
		if ( array_key_exists( $key_, self::$slotContentRuntime ) ) {
			$ret = self::$slotContentRuntime[ $key_ ];
			return $ret;
		}

		$slots = self::getSlots( $wikiPage );
		if ( !is_array( $slots ) || !isset( $slots[ $role ] ) ) {
			return null;
		}

		return $slots[ $role ]->getContent()->getText();
	}

	/**
	 * @param WikiPage $wikiPage
	 * @param string $role
	 * @return null|MediaWiki\Revision\Content
	 */
	public static function getSlotContent( $wikiPage, $role = SlotRecord::MAIN ) {
		$slots = self::getSlots( $wikiPage );
		if ( !is_array( $slots ) || !isset( $slots[ $role ] ) ) {
			return null;
		}

		return $slots[ $role ]->getContent();
	}

	/**
	 * @param WikiPage $wikiPage
	 * @return null|array
	 */
	public static function getSlots( $wikiPage ) {
		$title = $wikiPage->getTitle();
		$key = $title->getFullText();

		if ( array_key_exists( $key, self::$slotsCache ) ) {
			return self::$slotsCache[$key];
		}

		$revision = $wikiPage->getRevisionRecord();

		if ( !$revision ) {
			return null;
		}

		self::$slotsCache[$key] = $revision->getSlots()->getSlots();

		return self::$slotsCache[$key];
	}

	/**
	 * @param Title $titleText
	 * @return StdObj
	 */
	public static function getJsonArticle( $title ) {
		if ( !$title || !$title->isKnown() ) {
			return new stdClass();
		}

		$text = self::getArticleContent( $title );

		if ( !$text ) {
			return new stdClass();
		}

		return json_decode( $text, false );
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @param int $revId
	 * @param string|null $slot
	 * @return string|null
	 */
	public static function getRevisionContent( $title, $revId, $slot = SlotRecord::MAIN ) {
		$revision = MediaWikiServices::getInstance()
			->getRevisionLookup()
			->getRevisionByTitle( $title, $revId );

		if ( !$revision ) {
			return null;
		}

		$content = $revision->getContent( $slot );
		if ( !$content ) {
			return null;
		}
		return $content->getText();
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @return WikiPage|null
	 */
	public static function getWikiPage( $title ) {
		if ( !$title || !$title->canExist() ) {
			return null;
		}
		return MediaWikiServices::getInstance()
			->getWikiPageFactory()
			->newFromTitle( $title );
	}

	public static function createStdClass( array $data ): stdClass {
		$obj = new stdClass();
		foreach ( $data as $key => $value ) {
			// Handle hyphens in property names
			$obj->{$key} = $value;
		}
		return $obj;
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @return string|null
	 */
	public static function getArticleContent( $title ) {
		$wikiPage = self::getWikiPage( $title );
		if ( !$wikiPage ) {
			return null;
		}
		$content = $wikiPage->getContent(
			\MediaWiki\Revision\RevisionRecord::RAW,
		);
		if ( !$content ) {
			return null;
		}
		return $content->getText();
	}

	/**
	 * @see specials/SpecialPrefixindex.php -> showPrefixChunk
	 * @param string $prefix
	 * @param int $namespace
	 * @return array
	 */
	public static function getPagesWithPrefix( $prefix, $namespace = NS_MAIN ) {
		$dbr = self::getDB( DB_REPLICA );

		$conds = [
			'page_namespace' => $namespace,
			'page_is_redirect' => 0,
		];

		if ( !empty( $prefix ) ) {
			$conds[] =
				'page_title ' . $dbr->buildLike( $prefix, $dbr->anyString() );
		}

		$options = [
			'LIMIT' => self::$queryLimit,
			'ORDER BY' => 'page_title',
			'USE INDEX' => 'page_name_title',
		];

		$res = $dbr->select(
			'page',
			[ 'page_namespace', 'page_title', 'page_id' ],
			$conds,
			__METHOD__,
			$options,
		);

		if ( !$res->numRows() ) {
			return [];
		}

		$ret = [];
		foreach ( $res as $row ) {
			$title = TitleClass::newFromRow( $row );
			if ( $title && $title->isKnown() ) {
				$ret[] = $title;
			}
		}

		return $ret;
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @param User $user
	 * @param string $reason
	 * @return void
	 */
	public static function deleteArticle( $title, $user, $reason ) {
		$wikiPage = self::getWikiPage( $title );
		return self::deletePage( $wikiPage, $user, $reason );
	}

	/**
	 * @param WikiPage $wikiPage
	 * @param User $user
	 * @param string $reason
	 * @return MediaWiki\Status\Status
	 */
	public static function deletePage( $wikiPage, $user, $reason ) {
		if ( !( $wikiPage instanceof WikiPage ) ) {
			return;
		}
		return $wikiPage->doDeleteArticleReal( $reason, $user );
	}

	/**
	 * @param string &$titleStr
	 * @return null|Title
	 */
	public static function parseTitleCounter( &$titleStr ) {
		if ( !preg_match( '/#count\s*$/', $titleStr ) ) {
			return TitleClass::newFromText( $titleStr );
		}

		$titleStr = preg_replace( '/#count\s*$/', '', $titleStr );
		$nsIndex = self::getRegisteredNamespace( $titleStr );
		$title = TitleClass::newFromText( $titleStr, $nsIndex );

		if ( !$title || !$title->canExist() ) {
			return null;
		}

		$dbr = self::getDB( DB_REPLICA );

		$conds = [
			'page_title REGEXP ' . $dbr->addQuotes( $title->getDbKey() . '\d+' ),
			'page_namespace' => $nsIndex,
		];

		$options = [
			'USE INDEX' => 'page_name_title',
			'ORDER BY' => 'substr_count DESC',
			'LIMIT' => 1,
		];

		$row = $dbr->selectRow(
			'page',
			[
				'page_title',
				'SUBSTRING(page_title, ' .
				( strlen( $title->getDbKey() ) + 1 ) .
				') + 0 as substr_count',
			],
			$conds,
			__METHOD__,
			$options,
		);

		if ( $row !== false ) {
			$titleStr .= (string)( (int)$row->substr_count + 1 );
		} else {
			$titleStr .= '1';
		}

		return TitleClass::newFromText( $titleStr, $nsIndex );
	}

	/**
	 * @param string &$titleStr
	 * @return int
	 */
	public static function getRegisteredNamespace( &$titleStr ) {
		$arr = explode( ':', $titleStr, 2 );
		if ( count( $arr ) < 2 ) {
			return NS_MAIN;
		}
		$formattedNamespaces = MediaWikiServices::getInstance()
			->getContentLanguage()
			->getFormattedNamespaces();

		$nameSpace = array_shift( $arr );
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found
		$nsIndex = array_search( $nameSpace, $formattedNamespaces );
		if ( $nsIndex === false ) {
			return NS_MAIN;
		}
		$titleStr = implode( ':', $arr );
		return $nsIndex;
	}

	/**
	 * @param int $db
	 * @return \Wikimedia\Rdbms\DBConnRef
	 */
	public static function getDB( $db ) {
		if ( !method_exists( MediaWikiServices::class, 'getConnectionProvider' ) ) {
			// @see https://gerrit.wikimedia.org/r/c/mediawiki/extensions/PageEncryption/+/1038754/comment/4ccfc553_58a41db8/
			return MediaWikiServices::getInstance()
				->getDBLoadBalancer()
				->getConnection( $db );
		}
		$connectionProvider = MediaWikiServices::getInstance()->getConnectionProvider();
		switch ( $db ) {
			case DB_PRIMARY:
				return $connectionProvider->getPrimaryDatabase();
			case DB_REPLICA:
			default:
				return $connectionProvider->getReplicaDatabase();
		}
	}

	/**
	 * @param Title|MediaWiki\Title\Title $title
	 * @return string|null
	 */
	public static function getWikipageContent( $title ) {
		$wikiPage = self::getWikiPage( $title );
		if ( !$wikiPage ) {
			return null;
		}
		$content = $wikiPage->getContent(
			\MediaWiki\Revision\RevisionRecord::RAW,
		);
		if ( !$content ) {
			return null;
		}
		return $content->getText();
	}

	/**
	 * @param string $titletText
	 * @return Title|null
	 */
	public static function getTitleIfKnown( $titletText ) {
		$title = TitleClass::newFromText( $titletText );
		if ( $title && $title->isKnown() ) {
			return $title;
		}
		return null;
	}

	/**
	 * @return MediaWiki\User\UserGroupManager|null
	 */
	public static function getUserGroupManager() {
		if (
			self::$userGroupManager instanceof MediaWiki\User\UserGroupManager
		) {
			return self::$userGroupManager;
		}
		return MediaWikiServices::getInstance()->getUserGroupManager();
	}

	/**
	 * @param User $user
	 * @return array
	 */
	public static function getUserGroups( $user ) {
		$cacheKey = $user->getName();
		if ( array_key_exists( $cacheKey, self::$UserGroupsCache ) ) {
			return self::$UserGroupsCache[$cacheKey];
		}

		$userGroupManager = self::getUserGroupManager();

		$userGroups = array_unique(
			array_merge(
				$userGroupManager->getUserEffectiveGroups( $user ),
				$userGroupManager->getUserImplicitGroups( $user ),
			),
		);

		if ( !in_array( '*', $userGroups ) ) {
			$userGroups[] = '*';
		}

		self::$UserGroupsCache[$cacheKey] = $userGroups;
		return self::$UserGroupsCache[$cacheKey];
	}

	/**
	 * @param User $user
	 * @param array $refGroups
	 * @return bool
	 */
	public static function isAuthorized( $user, $refGroups ) {
		$userGroups = self::getUserGroups( $user );

		$groups = [ 'sysop', 'bureaucrat', 'jsonforms-admin' ];
		if ( count( array_intersect( $groups, $userGroups ) ) ) {
			return true;
		}

		return count( array_intersect( $refGroups, $userGroups ) ) > 0;
	}

	/**
	 * @param string $key
	 * @return mixed
	 */
	public static function getConfigValue( $key ) {
		return MediaWikiServices::getInstance()
			->getMainConfig()
			->get( $key );
	}

	/**
	 * @return array
	 */
	public static function slotManagerGroups() {
		return [ 'sysop', 'bureaucrat', 'jsonforms-admin', 'jsonforms-editor' ];
	}

	/**
	 * @see PageOwnership -> SpecialPageOwnershipPermissions
	 * @param Context context
	 * @return bool
	 */
	public static function groupsList( $context ) {
		$ret = [];

		$config = $context->getConfig();
		$groupPermissions = $config->get( 'GroupPermissions' );
		$revokePermissions = $config->get( 'RevokePermissions' );
		$addGroups = $config->get( 'AddGroups' );
		$removeGroups = $config->get( 'RemoveGroups' );
		$groupsAddToSelf = $config->get( 'GroupsAddToSelf' );
		$groupsRemoveFromSelf = $config->get( 'GroupsRemoveFromSelf' );
		$allGroups = array_unique(
			array_merge(
				array_keys( $groupPermissions ),
				array_keys( $revokePermissions ),
				array_keys( $addGroups ),
				array_keys( $removeGroups ),
				array_keys( $groupsAddToSelf ),
				array_keys( $groupsRemoveFromSelf ),
			),
		);
		asort( $allGroups );

		$lang = $context->getLanguage();

		foreach ( $allGroups as $groupname ) {
			// $permissions = $groupPermissions[$groupname] ?? [];
			// Replace * with a more descriptive groupname

			$groupnameLocalized = $lang->getGroupName( $groupname );

			$groupnameLocalized =
				$groupnameLocalized === '*' ? 'all' : $groupnameLocalized;

			$ret[$groupname] = $groupnameLocalized;
		}

		ksort( $ret );

		return $ret;
	}

	/**
	 * @see api/ApiMove.php => MovePage
	 * @param User $user
	 * @param Title|MediaWiki\Title\Title $from
	 * @param Title|MediaWiki\Title\Title $to
	 * @param string|null $reason
	 * @param bool $createRedirect
	 * @param array $changeTags
	 * @return bool
	 */
	public static function movePage(
		$user,
		$from,
		$to,
		$reason = null,
		$createRedirect = false,
		$changeTags = [],
	) {
		// Validate inputs
		if ( !$from || !$to ) {
			return false;
		}

		$services = MediaWikiServices::getInstance();
		$movePageFactory = $services->getMovePageFactory();
		$mp = $movePageFactory->newMovePage( $from, $to );

		$validStatus = $mp->isValidMove();
		if ( !$validStatus->isOK() ) {
			return false;
		}

		// Check permissions
		$permStatus = $mp->authorizeMove( $user, $reason ?? '' );
		if ( !$permStatus->isOK() ) {
			return false;
		}

		$status = $mp->move( $user, $reason ?? '', $createRedirect, $changeTags );

		return $status->isOK();
	}

	/**
	 * @param Title $title
	 * @param array $slotsData
	 * @param array &$errors []
	 * @return array
	 */
	public static function prepareSlotData( $title, $slotsData, &$errors = [] ) {
		$services = MediaWikiServices::getInstance();
		$wikiPage = self::getWikiPage( $title );

		if ( !$wikiPage ) {
			$errors[] = 'cannot create wikipage';
			return false;
		}

		if ( self::isList( $slotsData ) ) {
			$slotsData = array_column( $slotsData, null, 'role' );
		}

		if ( !array_key_exists( SlotRecord::MAIN, $slotsData ) ) {
			$slotsData[ SlotRecord::MAIN ] = [
				'model' => 'wikitext',
				'text' => '',
			];
		}

		$slotRoleRegistry = MediaWikiServices::getInstance()->getSlotRoleRegistry();
		$oldRevisionRecord = $wikiPage->getRevisionRecord();
		$contentHandlerFactory = $services->getContentHandlerFactory();
		$contentModels = $contentHandlerFactory->getContentModels();

		$ret = [];
		foreach ( $slotsData as $role => $value ) {
			if ( empty( $value['text'] ) && $role !== SlotRecord::MAIN ) {
				continue;
			}

			if (
				!empty( $value['model'] ) &&
				in_array( $value['model'], $contentModels )
			) {
				$modelId = $value['model'];

			} elseif ( $slotRoleRegistry->getRoleHandler( $role ) ) {
				$modelId = $slotRoleRegistry
					->getRoleHandler( $role )
					->getDefaultModel( $title );

			} elseif (
				$oldRevisionRecord !== null &&
				$oldRevisionRecord->hasSlot( $role )
			) {
				$modelId = $oldRevisionRecord
					->getSlot( $role )
					->getContent()
					->getContentHandler()
					->getModelID();
			} else {
				$modelId = CONTENT_MODEL_WIKITEXT;
			}

			if ( !isset( $modelId ) ) {
				$errors[] = 'cannot determine content model for role $role';
				continue;
			}

			if ( $modelId === 'json' ) {
				$validator = new JsonValidator();
				if ( !$validator->validate( $value['text'] ) ) {
					$errors[] = $validator->getError();
					if ( $role === SlotRecord::MAIN ) {
						return;
					}
					continue;
				}
			}

			$ret[$role] = ContentHandler::makeContent(
				$value['text'],
				$title,
				$modelId,
			);
		}

		return $ret;
	}

	/**
	 * @param User $user
	 * @param Title|MediaWiki\Title\Title $title
	 * @param array $slotsData
	 * @param array &$errors []
	 * @return bool
	 */
	public static function saveRevision( $user, $title, $slotsData, &$errors = [] ) {
		$wikiPage = self::getWikiPage( $title );
		$pageUpdater = $wikiPage->newPageUpdater( $user );
		$contents = self::prepareSlotData( $title, $slotsData, $errors );

		if ( count( $errors ) ) {
			return;
		}

		foreach ( $contents as $role => $content ) {
			$pageUpdater->setContent( $role, $content );
		}

		$summary = '';
		$flags = EDIT_INTERNAL | EDIT_AUTOSUMMARY;
		$comment = CommentStoreComment::newUnsavedComment( $summary );
		$newRevision = $pageUpdater->saveRevision( $comment, $flags );
		$status = $pageUpdater->getStatus();

		return $status->isOK();
	}

	/**
	 * @param Title $title
	 * @param array slotsData
	 * @param int|null $timestamp
	 * @param array &$errors []
	 * @return
	 */
	public static function importRevision( $title, $slotsData, $timestamp, &$errors = [] ) {
		$revision = new WikiRevision();
		$revision->setTitle( $title );
		$revision->setTimestamp( $timestamp ?? wfTimestampNow() );

		$contents = self::prepareSlotData( $title, $slotsData, $errors );

		if ( count( $errors ) ) {
			return;
		}

		foreach ( $contents as $role => $content ) {
			$revision->setContent( $role, $content );
		}

		return $revision->importOldRevision();
	}
}
