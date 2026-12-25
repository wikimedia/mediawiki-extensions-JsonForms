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
 * @copyright Copyright ©2026, https://wikisphere.org
 */

namespace MediaWiki\Extension\JsonForms;

use MediaWiki\Extension\JsonForms\Aliases\Linker as LinkerClass;
use MediaWiki\Extension\JsonForms\Aliases\Title as TitleClass;
use MediaWiki\Extension\JsonForms\Utils\TreeBuilder;
use User;

class InfoboxRender extends BaseRender {

	public static array $formatToIconOOUI = [
		'email' => 'message',
		'idn-email' => 'message',
		'url' => 'link',
		'uri-reference' => 'link',
		'uri' => 'linkExternal',
		'iri' => 'linkExternal',
		'ipv4' => 'network',
		'ipv6' => 'network',
		'json-pointer' => 'article',
		'relative-json-pointer' => 'article',
		'autocomplete' => 'search',
		'captcha' => 'lock',
		'color' => 'palette',
		'json' => 'code',
		'uri-template' => 'code',
		'hidden' => 'eyeClosed',
		'file' => 'attachment',
		'date' => 'calendar',
		'month' => 'calendar',
		'pagename' => 'article',
		'rating' => 'star',
		'user' => 'userAvatarOutline',
		'wikitext' => 'wikiText',
		'category' => 'tag',
		'uniqueItems' => 'key',
	];

	public static array $formatToIconUnicode = [
		'textarea' => '📄',
		'html' => '📄',
		'html' => '📄',
		'string' => '🔤',
		'text' => '🔤',
		'email' => '✉️',
		'idn-email' => '✉️',
		'hostname' => '🖥️',
		'idn-hostname' => '🖥️',
		'ipv4' => '🌐',
		'ipv6' => '🌐',
		'url' => '🔗',
		'uri' => '🔗',
		'iri' => '🔗',
		'uri-reference' => '↗️',
		'uri-template' => '⚙️',
		'json-pointer' => '👉',
		'relative-json-pointer' => '↪️',
		'tel' => '📞',
		// or 🔢
		'number' => '#️⃣',
		'integer' => '#️⃣',
		'autocomplete' => '🔍',
		'captcha' => '🤖',
		'color' => '🎨',
		'json' => '📋',
		'hidden' => '🙈',
		'file' => '📎',
		'month' => '📅',
		'pagename' => '📄',
		'rating' => '⭐',
		'user' => '👤',
		'uuid' => '🆔',
		'wikitext' => '📝',
		'uniqueItems' => '🔑',
	];

	/**
	 * @param array $node
	 * @param string $path
	 * @param string $pathNoIndex
	 * @param int $level
	 * @return string
	 */
	public function renderNode( $node, $path, $pathNoIndex, $level = 0 ) {
		$ret = '';
		$nextLevel = $level + 1;

		// Handle both objects and arrays
		if ( is_object( $node ) ) {
			$nodeArray = get_object_vars( $node );
		} elseif ( is_array( $node ) ) {
			$nodeArray = $node;
		} else {
			return $ret;
		}

		foreach ( $nodeArray as $key => $value ) {
			$newPath = $path;
			$newPathNoIndex = $pathNoIndex;

			$newPath[] = $key;
			if ( !is_numeric( $key ) && is_string( $key ) ) {
				$newPathNoIndex[] = $key;
			}

			$pathStr = implode( '.', $newPath );

			if ( is_array( $value ) || is_object( $value ) ) {
				$childrenHtml = $this->renderNode(
					$value,
					$newPath,
					$newPathNoIndex,
					$nextLevel,
				);
				$ret .= $this->renderContainer(
					$key,
					$value,
					$childrenHtml,
					$level,
					$pathStr,
					$path,
				);
			} else {
				$ret .= $this->renderLeaf(
					$key,
					$value,
					gettype( $value ),
					$pathStr,
					$path,
					is_array( $node )
				);
			}
		}

		return $ret;
	}

	/**
	 * Get display label for a key (unified logic)
	 *
	 * @param string $path
	 * @param string $key
	 * @param array $parentPathArr
	 * @return string
	 */
	private function getDisplayKey( $path, $key, $parentPathArr ) {
		$schemaInfo = $this->getSchemaInfo( $path, $key, $parentPathArr );

		if ( is_numeric( $key ) ) {
			$title = !empty( $schemaInfo['title'] ) ? $schemaInfo['title'] :
				wfMessage( 'jsonforms-editor-item' )->text();

			return $title . " " . ( $key + 1 );
		}

		// $schemaInfo are already escaped
		if ( !empty( $schemaInfo['title'] ) ) {
			return $schemaInfo['title'];
		}

		return htmlspecialchars( $key );
	}

	/**
	 * @param array $processedData
	 * @return string
	 */
	public function render( $processedData ) {
		$this->checkMetadataConsistency( $processedData );

		$childrenHtml = $this->renderNode( $processedData, [], [], 0 );
		return $this->rootContainer( $processedData, $childrenHtml );
	}

	/**
	 * @param stdClass $value
	 * @param string $childrenHtml
	 * @return string
	 */
	private function rootContainer( $value, $childrenHtml ) {
		$type = gettype( $value );
		$isArray = $type === 'array';
		$schemaName = $this->parameters['schema'];

		$schema = \JsonForms::getSourceSchema( $schemaName, 'JsonSchema' );
		$count = is_array( $value ) ? count( $value ) : null;

		$countDisplay = '';
		if ( $count !== null ) {
			$countDisplay = '<span class="infobox-count">(' . $count . ')</span>';
		}

		if ( $this->user->isAllowed( 'jsonforms-caneditdata' ) ) {
			$editUrl = $this->title->getLocalURL( 'action=jsonedit' );
			$edit = (string)new \OOUI\ButtonWidget( [
				'icon' => 'edit',
				'flags' => [ 'progressive' ],
				'framed' => false,
				'href' => $editUrl
			] );
		}

		$title = TitleClass::newFromText( 'JsonSchema:' . $schemaName );
		$link = LinkerClass::link( $title, $schema->title ?? $schemaName );

		if ( $isArray ) {
			$ret =
			'<div class="toccolours infobox-array">
<div class="infobox-array-header infobox-root"><span class="infobox-header-left">' .
'<span class="infobox-key">' .
				$link .
			'</span>' .
			'<span class="infobox-meta"><span class="infobox-type">array</span>' .
				$countDisplay .
			'</span></span><span class="infobox-header-right"><span class="infobox-edit">' .
				$edit .
			'</span>
</span></div><div class="infobox-array-content">' .
				$childrenHtml .
			'</div></div>';

		} else {
			$ret =
			'<div class="toccolours infobox-object">
<div class="infobox-object-header infobox-root"><span class="infobox-header-left">' .
	'<span class="infobox-key">' .
					$link .
				'</span>' .
			'<span class="infobox-meta"><span class="infobox-type">object</span>' .
				$countDisplay .
			'</span></span><span class="infobox-header-right"><span class="infobox-edit">' .
				$edit .
			'</span>
</span></div><div class="infobox-object-content">' .
				$childrenHtml .
			'</div></div>';
		}

		return $ret;
	}

	/**
	 * @param string $key
	 * @param stdClass $value
	 * @param string $childrenHtml
	 * @param int $level
	 * @param string $path
	 * @param array $parentPathArr
	 * @return string
	 */
	private function renderContainer( $key, $value, $childrenHtml, $level, $path, $parentPathArr ) {
		$displayKey = $this->getDisplayKey( $path, $key, $parentPathArr );
		$count = is_array( $value ) ? count( $value ) : null;
		$type = gettype( $value );
		$isArray = $type === 'array';

		$schemaInfo = $this->getSchemaInfo( $path, $key, $parentPathArr );

		$uniqueHint = '';
		if ( $isArray && $schemaInfo['uniqueItems'] ) {
			// $uniqueHint = '<span class="infobox-unique-hint" title="Unique values only">🔑</span>';
			$uniqueHint = $formatHint = $this->getFormatHint( 'uniqueItems' );
		}

		$countDisplay = '';
		if ( $count !== null ) {
			$countDisplay = '<span class="infobox-count">(' . $count . ')</span>';
		}

		// Only add collapsible classes and toggle for level > 0
		$isCollapsible = $level > 0;
		$collapsibleClass = $isCollapsible ? 'mw-collapsible mw-collapsed' : '';
		$collapsibleContentClass = $isCollapsible ? 'mw-collapsible-content' : '';

		// Add expand/collapse toggle for collapsible sections
		$toggleHtml = '';
		if ( $isCollapsible ) {
			$toggleHtml = '';
		}

		if ( $isArray ) {
			$ret = '<div class="toccolours infobox-array ' . $collapsibleClass . '">' .
'<div class="infobox-array-header">' . $toggleHtml .
	'<span class="infobox-key">' .
					$displayKey .
				'</span>' .
				$uniqueHint .
				'<span class="infobox-meta"><span class="infobox-type">array</span>' .
					$countDisplay .
				'</span></div>' .
'<ul class="infobox-array-content ' . $collapsibleContentClass . '">' .
				$childrenHtml .
			'</ul></div>';

		} else {
			$ret = '<div class="toccolours infobox-object ' . $collapsibleClass . '">' .
'<div class="infobox-object-header">' . $toggleHtml .
	'<span class="infobox-key">' .
					$displayKey .
				'</span>' .
				'<span class="infobox-meta"><span class="infobox-type">object</span>' .
					$countDisplay .
				'</span></div>' .
'<div class="infobox-object-content ' . $collapsibleContentClass . '">' .
				$childrenHtml .
			'</div></div>';
		}

		return $ret;
	}

	/**
	 * @param string $format
	 * @return string
	 */
	private function getFormatHint( $format ) {
		$icon = $this->getFormatIcon( $format );

		if ( $icon ) {
			return (string)new \OOUI\IconWidget( [
				'icon' => $icon,
				'classes' => [ 'infobox-format-hint' ],
				'title' => 'Format: ' . htmlspecialchars( $format )
			] );
		}
		$icon = $this->getFormatIconHtml( $format );
		if ( !$icon ) {
			return '';
		}
		return '<span class="infobox-format-hint">' . $icon . '</span>';
	}

	/**
	 * @param string $key
	 * @param mixed $value
	 * @param string $type
	 * @param string $path
	 * @param array $parentPathArr
	 * @param bool $isArrayItem
	 * @return string
	 */
	private function renderLeaf( $key, $value, $type, $path, $parentPathArr, $isArrayItem ) {
		$displayKey = $this->getDisplayKey( $path, $key, $parentPathArr );
		$escapedType = htmlspecialchars( $type );

		$schemaInfo = $this->getSchemaInfo( $path, $key, $parentPathArr );
		if ( !$schemaInfo['type'] ) {
			$schemaInfo['type'] = strtolower( $type );
		}

		$format = $this->getComputedFormat( $schemaInfo );

		if ( !empty( $schemaInfo['x-hidden'] ) || $format === 'hidden' ) {
			return '';
		}

		$displayValue = $this->formatValue( $value, $schemaInfo );
		$descriptionAttr = '';

		// @TODO strip tags if format is html
		if ( !empty( $schemaInfo['description'] ) ) {
			$descriptionAttr = ' title="' . $schemaInfo['description'] . '" ';
		}

		$formatHint = '';
		if ( !empty( $schemaInfo['show-hint'] ) ) {
			$formatHint = $this->getFormatHint( $format );
		}

		if ( $isArrayItem ) {
			return '<li class="infobox-value" ' . $descriptionAttr . '>' .
			$formatHint .
			$displayValue .	'</li>';
		}

		return '<div class="infobox-row"' .
			$descriptionAttr .
			'><div class="infobox-label">' .
			$formatHint .
			'<span class="infobox-key-label">' .
			$displayKey .
			'</span>' .
			'</div><div class="infobox-value">' .
			$displayValue .
		'</div></div>';
	}

	/**
	 * Get OOUI icon for format https://doc.wikimedia.org/oojs-ui/master/demos/?page=icons&theme=wikimediaui&direction=ltr&platform=desktop
	 *
	 * @param string $format
	 * @return string|null
	 */
	private function getFormatIcon( $format ) {
		if ( array_key_exists( $format, self::$formatToIconOOUI ) ) {
			return self::$formatToIconOOUI[ $format ];
		}
		return null;
	}

	/**
	 * @param string $format
	 * @return string
	 */
	private function getFormatIconHtml( $format ) {
		if ( array_key_exists( $format, self::$formatToIconUnicode ) ) {
			return self::$formatToIconUnicode[ $format ];
		}

		return '▪️';
	}

	/**
	 * Format a value based on its type and schema format
	 *
	 * @param mixed $value
	 * @param array &$schemaInfo
	 * @return string
	 */
	public function formatValue( $value, &$schemaInfo ) {
		$format = $this->getComputedFormat( $schemaInfo );

		if ( is_string( $value ) && $value !== '' ) {
			switch ( $format ) {
				case 'file':
					return $this->renderFileThumbnail( $value, $schemaInfo );

				case 'user':
					return $this->renderUserLink( $value );

				case 'category':
					return $this->renderCategoryLink( $value );

				case 'pagename':
					return $this->renderPageLink( $value );

				case 'tree':
					return $this->renderTreeFormat( $value, $schemaInfo );

				case 'email':
					return $this->renderEmail( $value );

				case 'url':
				case 'uri':
					return $this->renderLink( $value );
			}
		}

		// Default formatting by type
		switch ( $schemaInfo['type'] ) {
			case 'boolean':
				return '<span class="value-boolean">' .
					( $value ? 'true' : 'false' ) .
					'</span>';

			case 'null':
				return '<span class="value-null">null</span>';

			case 'integer':
			case 'number':
			case 'double':
				return '<span class="value-number">' .
					htmlspecialchars( (string)$value ) .
					'</span>';

			case 'string':
				$value = (string)$value;
				if ( $this->isHtml( $value ) ) {
					$value = $this->truncateTextUtf8( $value, 260 );
					return '<div class="value-html">' . $value . '</div>';
				}
				if ( $format === 'textarea' ) {
					$value = $this->truncateTextUtf8( $value, 260 );
					return '<div class="value-textarea">' .
						nl2br( htmlspecialchars( $value ) ) .
						'</div>';
				}
				if ( $value === '' ) {
					return '<span class="value-empty"></span>';
				}

				$value = $this->truncateTextUtf8( $value );
				return '<span class="value-string">' .
					nl2br( htmlspecialchars( $value ) ) .
					'</span>';

			default:
				if ( is_object( $value ) ) {
					if ( method_exists( $value, '__toString' ) ) {
						return '<span class="value-object">' .
							htmlspecialchars( $value->__toString() ) .
							'</span>';
					}
					return '<span class="value-object">Object (' .
						htmlspecialchars( get_class( $value ) ) .
						')</span>';
				}
				return '<span class="value-default">' .
					htmlspecialchars( (string)$value ) .
					'</span>';
		}
	}

	/**
	 * Render a file thumbnail using OOUI
	 *
	 * @param string $filename
	 * @param array &$schemaInfo
	 * @return string
	 */
	private function renderFileThumbnail( string $filename, &$schemaInfo ): string {
		$title = TitleClass::newFromText( $filename, NS_FILE );

		if ( !$title || !$title->exists() ) {
			return (string)new \OOUI\LabelWidget( [
				'label' => $filename,
				'classes' => [ 'value-file' ]
			] );
		}

		$wikiFilePage = new \WikiFilePage( $title );
		$file = $wikiFilePage->getFile();

		if ( !$file ) {
			return (string)new \OOUI\LabelWidget( [
				'label' => $filename,
				'classes' => [ 'value-file' ]
			] );
		}

		$schemaInfo['show-hint'] = false;

		$frameParams = [
			'caption' => $filename,
			'align' => 'none'
		];

		$handlerParams = [
			'width' => 140,
		];

		return LinkerClass::makeThumbLink2( $title, $file, $frameParams, $handlerParams );
	}

	/**
	 * Render a user link using OOUI
	 *
	 * @param string $username
	 * @return string
	 */
	private function renderUserLink( string $username ): string {
		$userTitle = TitleClass::newFromText( $username, NS_USER );

		if ( !$userTitle ) {
			return (string)new \OOUI\LabelWidget( [
				'label' => $username,
				'classes' => [ 'value-user' ]
			] );
		}

		$user = User::newFromName( $username );
		$exists = $user && $user->getId() > 0;

		$link = (string)new \OOUI\ButtonWidget( [
			'label' => $username,
			'href' => $userTitle->getLocalURL(),
			'target' => '_blank',
			'framed' => false,
			'flags' => [ 'progressive' ],
			'classes' => [ 'infobox-user-link' ]
		] );

		return $link;
	}

	/**
	 * @param string $value
	 * @param array $schemaInfo
	 * @return string
	 */
	private function renderTreeFormat( string $value, $schemaInfo ): string {
		// @TODO store config and retrieve dataOutput, sourceArticle, keyPathSeparator
		$keyPathSeparator = '/';
		$paths = json_decode( $value, true );
		if ( $paths ) {
			return TreeBuilder::renderHtml( $paths, $keyPathSeparator, [] );
		}

		return '';
	}

	/**
	 * Render a category link using OOUI
	 *
	 * @param string $categoryName
	 * @return string
	 */
	private function renderCategoryLink( string $categoryName ): string {
		$categoryName = trim( $categoryName );
		$categoryTitle = TitleClass::newFromText( $categoryName, NS_CATEGORY );

		if ( !$categoryTitle ) {
			return (string)new \OOUI\LabelWidget( [
				'label' => $categoryName,
				'classes' => [ 'value-category' ]
			] );
		}

		$link = (string)new \OOUI\ButtonWidget( [
			'label' => $categoryName,
			'href' => $categoryTitle->getLocalURL(),
			'target' => '_blank',
			'framed' => false,
			'flags' => [ 'progressive' ],
			'classes' => [ 'infobox-category-link' ]
		] );

		return $link;
	}

	/**
	 * Render a page link using OOUI
	 *
	 * @param string $pageName
	 * @return string
	 */
	private function renderLink( string $url ): string {
		$link = new \OOUI\ButtonWidget( [
			'label' => $this->truncateTextUtf8( $url, 50 ),
			'href' => $url,
			'target' => '_blank',
			'framed' => false,
			'icon' => 'linkExternal',
			'flags' => [ 'progressive' ],
			'classes' => [ 'infobox-page-link' ]
		] );

		return (string)new \OOUI\FieldLayout( $link, [
			'align' => 'inline',
			'classes' => [ 'value-link' ]
		] );
	}

	/**
	 * Render a page link using OOUI
	 *
	 * @param string $value
	 * @return string
	 */
	private function renderEmail( $value ): string {
		return (string)new \OOUI\ButtonWidget( [
			'label' => $value,
			'target' => '_blank',
			'framed' => false,
			'icon' => 'copy',
			'flags' => [ 'progressive' ],
			'classes' => [ 'json-forms-copy-to-clipboard' ]
		] );
	}

	/**
	 * Render a page link using OOUI
	 *
	 * @param string $pageName
	 * @return string
	 */
	private function renderPageLink( string $pageName ): string {
		$pageTitle = TitleClass::newFromText( $pageName );

		if ( !$pageTitle ) {
			return (string)new \OOUI\LabelWidget( [
				'label' => $pageName,
				'classes' => [ 'value-page' ]
			] );
		}

		$link = new \OOUI\ButtonWidget( [
			'label' => $pageName,
			'href' => $pageTitle->getLocalURL(),
			'target' => '_blank',
			'framed' => false,
			'flags' => [ 'progressive' ],
			'classes' => [ 'infobox-page-link' ]
		] );

		return (string)new \OOUI\FieldLayout( $link, [
			'align' => 'inline',
			'classes' => [ 'value-page' ]
		] );
	}

}
