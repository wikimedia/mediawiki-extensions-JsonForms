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

namespace MediaWiki\Extension\JsonForms;

use MediaWiki\Extension\JsonForms\Aliases\Title as TitleClass;
use MediaWiki\Extension\JsonForms\Utils\SafeJsonEncoder;
use MediaWiki\Extension\JsonForms\Utils\UploadFromLocalPath;
use MediaWiki\Extension\TemplateStyles\TemplateStylesContentHandler;
use MediaWiki\MediaWikiServices;

class Importer {

	/** @var User */
	private $user;

	/** @var string */
	private $prefix;

	/** @var array */
	private $pageSlots;

	/** @var array */
	private $errors = [];

	/** @var array */
	private $filenameMap = [];

	/** @var array */
	private $contentModels = [];

	/** @var callable */
	protected $callbackRefs;

	/** @var callable */
	protected $callbackPagename;

	/** @var callable */
	protected $callbackContent;

	/** @var array */
	private $fileUploads = [];

	/** @var array */
	private $filePages = [];

	private const KEEP_EXTENSIONS = [ 'css' ];

	/**
	 * @param string $path
	 */
	public function __construct( $user, $path, $prefix, $callbackRefs, $callbackPagename, $callbackContent = null ) {
		$this->user = $user;
		$this->prefix = $prefix;
		$this->callbackRefs = $callbackRefs;
		$this->callbackPagename = $callbackPagename;
		$this->callbackContent = $callbackContent;

		$services = MediaWikiServices::getInstance();

		$contentHandlerFactory = $services->getContentHandlerFactory();
		$this->contentModels = $contentHandlerFactory->getContentModels();

		$this->groupSlotContents( $path, '' );
	}

	/**
	 * @param string $path
	 * @param string $relPath
	 */
	private function groupSlotContents( $path, $relPath ) {
		$files = scandir( $path );
		foreach ( $files as $filename ) {
			if ( $filename === '.' || $filename === '..' || strpos( $filename, '.' ) === 0 ) {
				continue;
			}
			$filePath_ = "$path/$filename";

			if ( is_dir( $filePath_ ) ) {
				$this->groupSlotContents( $filePath_, ( $relPath ? "$relPath/$filename" : $filename ) );

			} elseif ( is_file( $filePath_ ) ) {
				if ( $this->isBinaryAssetFile( $filename, $relPath ) ) {
					$pageName = $this->extractPageName( $filename, $relPath, true );
					if ( $pageName === null ) {
						echo "Skipping invalid file binary: $filename" . PHP_EOL;
						continue;
					}
					$this->filePages[$pageName] = true;
					$this->fileUploads[$pageName] = $filePath_;
					echo "Found binary file: $filename -> File page: $pageName" . PHP_EOL;
					continue;
				}

				$pageName = $this->extractPageName( $filename, $relPath );
				if ( $pageName === null ) {
					echo "Skipping invalid page name for: $filename" . PHP_EOL;
					continue;
				}
				$slotData = $this->extractSlotData( $filename, $filePath_ );

				if ( $pageName && $slotData ) {
					$this->pageSlots[$pageName][] = $slotData;
					echo "Found file: $filename -> Page: $pageName, Slot: " . $slotData['role'] . PHP_EOL;
				} else {
					echo "Skipping file: $filename (pageName: " . ( $pageName ?: 'null' ) . ", slotData: " . ( $slotData ? 'valid' : 'null' ) . ")" . PHP_EOL;
				}
			}
		}
	}

	/**
	 * @param string $filename
	 * @param string $relPath
	 * @return bool
	 */
	private function isBinaryAssetFile( $filename, $relPath ) {
		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

		// file description
		if ( $ext === 'wikitext' ) {
			return false;
		}

		$parts = explode( '/', $relPath );
		$namespace = array_shift( $parts );
		if ( strtolower( $namespace ) !== 'file' ) {
			return false;
		}

		// ex: baseName.slot_type.contentModel
		return strpos( $filename, '.slot_' ) === false;
	}

	/**
	 * @param string $str
	 * @return string
	 */
	private function toCamelCase( $str ) {
		$str = str_replace( [ '-', '_' ], ' ', $str );
		$str = str_replace( ' ', '', ucwords( $str ) );
		return lcfirst( $str );
	}

	/**
	 * @param string $pagename
	 * @return string
	 */
	private function makeSafeArticleName( $pagename ) {
		$safe = str_replace( '/', '-', $pagename );
		$safe = preg_replace( '/-+/', '-', $safe );
		$safe = trim( $safe, '-' );
		return $safe;
	}

	/**
	 * @param string $filename
	 * @param string $relPath
	 * @param bool $preserveExtension
	 * @return string|null
	 */
	private function extractPageName( $filename, $relPath, $preserveExtension = false ) {
		$parts = explode( '/', $relPath );
		$namespace = array_shift( $parts );

		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		$keepExt = $preserveExtension || in_array( $ext, self::KEEP_EXTENSIONS, true );

		$pos = strpos( $filename, '.slot_' );
		if ( strtolower( $namespace ) === 'file' && $pos !== false ) {
			// Content-slot file for a File: description page
			$baseName = substr( $filename, 0, $pos );
		} elseif ( $keepExt ) {
			$baseName = $filename;
		} else {
			// Strip only the trailing extension
			$lastDot = strrpos( $filename, '.' );
			$baseName = ( $lastDot !== false )
				? substr( $filename, 0, $lastDot )
				: $filename;
		}

		$parts[] = $baseName;

		$pagename = implode( '/', $parts );
		$pagename = ( $this->callbackPagename )( $pagename );

		$ret = $namespace . ':' . $pagename;

		$title = TitleClass::newFromText( $ret );

		$this->filenameMap[$pagename] = $this->makeTitle( $title );

		if ( $title && $title->getNamespace() === NS_FILE ) {
			$safePagename = $this->makeSafeArticleName( $pagename );
			$this->filePages[$ret] = true;

			$ret = $namespace . ':' . $safePagename;
			$title = TitleClass::newFromText( $ret );

			if ( $title === null || !$title->isValid() ) {
				return null;
			}
			$this->filenameMap[$pagename] = $this->makeTitle( $title );
		}

		return $ret;
	}

	/**
	 * @param Title $title
	 * @return string
	 */
	private function makeTitle( $title ) {
		if ( $title->getNamespace() === NS_FILE ) {
			return \JsonForms::getFormattedNamespace( $title->getNamespace() ) .
				':' . $title->getText();
		}
		return \JsonForms::getFormattedNamespace( $title->getNamespace() ) .
			':' . $this->prefix . $title->getText();
	}

	/**
	 * @param string $currentPath
	 * @param string $value
	 * @return string
	 */
	private function resolvePath( $currentPath, $value ) {
		$currentParts = $currentPath === '.' ? [] : explode( '/', rtrim( $currentPath, '/' ) );
		$valueParts = explode( '/', $value );

		foreach ( $valueParts as $part ) {
			if ( $part === '..' ) {
				if ( !empty( $currentParts ) ) {
					array_pop( $currentParts );
				}
			} elseif ( $part !== '' && $part !== '.' ) {
				$dotPos = strrpos( $part, '.' );
				if ( $dotPos !== false ) {
					$part = substr( $part, 0, $dotPos );
				}
				$currentParts[] = $part;
			}
		}

		return implode( '/', $currentParts );
	}

	/**
	 * @param string $filename
	 * @param string $filePath
	 * @return array
	 */
	private function extractSlotData( $filename, $filePath ) {
		// filename:   Item.slot_main.wikitext
		// lastDot:    before "wikitext"
		// rest:       "Item.slot_main"
		// secondLastDot: before "slot_main"
		// slotLabel:  "slot_main"
		// contentModel: wikitext
		$lastDot = strrpos( $filename, '.' );
		if ( $lastDot === false ) {
			return null;
		}

		$contentModel = substr( $filename, $lastDot + 1 );
		$rest = substr( $filename, 0, $lastDot );

		$slot = '';
		$secondLastDot = strrpos( $rest, '.' );
		if ( $secondLastDot !== false ) {
			$slotLabel = substr( $rest, $secondLastDot + 1 );
			if ( strpos( $slotLabel, 'slot_' ) === 0 || $slotLabel === 'schema' ) {
				$slot = $slotLabel;
			}
		}

		$contentModel = strtolower( $contentModel );

		// exceptions
		switch ( $contentModel ) {
			case 'js':
				$contentModel = 'javascript';
				break;
			case 'lua':
				$contentModel = 'Scribunto';
				break;
		}

		if ( $contentModel !== '' && !in_array( $contentModel, $this->contentModels ) ) {
			$contentModel = 'wikitext';
		}
		if ( $contentModel === '' ) {
			$contentModel = 'wikitext';
		}

		// slots defined using $wgWSSlotsDefinedSlots
		if ( strpos( $slot, 'slot_' ) === 0 ) {
			$slotRole = str_replace( 'slot_', '', $slot );

		// exceptions
		} else {
			switch ( $slot ) {
				case 'schema':
				default:
					$slotRole = 'main';
					break;
			}
		}

		$content = file_get_contents( $filePath );

		if ( $this->callbackContent ) {
			$content = ( $this->callbackContent )( $content, $contentModel );
		}

		return [
			'role' => $slotRole,
			'model' => $contentModel,
			'text' => $content
		];
	}

	public function doImport() {
		$allPages = array_unique( array_merge(
			array_keys( $this->pageSlots ),
			array_keys( $this->filePages )
		) );

		$failed = [];
		foreach ( $allPages as $titleStr ) {
			$slots = $this->pageSlots[$titleStr] ?? [];
			echo "importing $titleStr";

			foreach ( $slots as &$value ) {
				if ( $value['model'] === 'json' ) {
					$value['text'] = $this->updateRefs( $titleStr, $value['text'] );
				}

				if ( $value['model'] === 'css' ) {
					$isSanitized = $this->validateTemplateStylesCss( $value['text'] );
					if ( $isSanitized ) {
						$value['model'] = 'sanitized-css';
						echo ' - updated css content model to sanitized-css - ';
					}
				}
			}

			try {
				if ( isset( $this->filePages[$titleStr] ) ) {
					$this->importFilePage( $titleStr, $slots );
					if ( !count( $this->errors ) ) {
						echo ' (success)' . PHP_EOL;
					} else {
						echo ' errors:' . implode( PHP_EOL, $this->errors ) . PHP_EOL;
					}
					continue;
				}

				if ( !count( $slots ) ) {
					continue;
				}

				$title_ = TitleClass::newFromText( $titleStr );

				// use importRevision only if the article does not exist,
				// otherwise the slot metadata if present will be lost
				if ( $title_->isKnown() ) {
					$res_ = \JsonForms::saveRevision( $this->user, $title_, $slots, $this->errors );

				} else {
					$timestamp = $value['timestamp'] ?? wfTimestampNow();
					\JsonForms::importRevision( $title_, $slots, $timestamp, $this->errors );
				}

				if ( !count( $this->errors ) ) {
					echo ' (success)' . PHP_EOL;
				} else {
					echo ' errors:' . implode( PHP_EOL, $this->errors ) . PHP_EOL;
				}

			} catch ( \Exception $e ) {
				echo '***error ' . $e->getMessage();
				$failed[$titleStr] = $e->getMessage();
			}
		}

		if ( count( $failed ) ) {
			echo '(JsonForms) ***error importing ' . count( $failed ) . ' articles' . PHP_EOL;
			foreach ( $failed as $titleStr => $message ) {
				echo "Failed to import: $titleStr - Error: $message" . PHP_EOL;
			}
		}
	}

	/**
	 * @param string $titleStr
	 * @param string $text
	 * @return array
	 */
	private function updateRefs( $titleStr, $text ) {
		$schema = json_decode( $text, false );

		if ( $schema === false ) {
			$this->errors[] = "cannot decode '$titleStr'";
			return $text;
		}

		$parts = explode( ':', $titleStr, 2 );
		$titleStr = isset( $parts[1] ) ? $parts[1] : '';
		$currentPath = dirname( $titleStr );

		$thisClass = $this;
		$callback = static function ( &$parent, $key, $value, $pathArr ) use ( $thisClass, $currentPath ) {
			if ( $key !== '$ref' || !is_string( $value ) ) {
				return;
			}

			$value = ( $thisClass->callbackRefs )( $value );
			$mapKey = $thisClass->resolvePath( $currentPath, $value );

			if ( !empty( $value ) &&
				array_key_exists( $mapKey, $thisClass->filenameMap )
			) {
				$parent->{'$ref'} = $thisClass->filenameMap[$mapKey];
			}
		};

		$obj = SchemaUtils::traverseSchema( $schema, $callback );

		$showMsg = static function ( $msg ) {
			echo '(SafeJsonEncoder) ' . $msg . PHP_EOL;
		};

		$encoder = new SafeJsonEncoder( $showMsg, JSON_PRETTY_PRINT );

		try {
			return $encoder->encode( $obj );

		} catch ( \Exception $e ) {
			$this->errors[] = 'error, json_encode failed: ' . $e->getMessage();
			return false;
		}
	}

	/**
	 * Check whether a CSS string is valid TemplateStyles CSS.
	 *
	 * @param string $css
	 * @return bool|null
	 */
	public static function validateTemplateStylesCss( string $css ): ?bool {
		$services = MediaWikiServices::getInstance();
		$modelId = 'sanitized-css';
		$handler = null;

		if ( class_exists( TemplateStylesContentHandler::class ) ) {
			$ref = new \ReflectionClass( TemplateStylesContentHandler::class );
			$constructor = $ref->getConstructor();
			$numberOfParams = $constructor ? $constructor->getNumberOfParameters() : 0;

			switch ( $numberOfParams ) {
				case 4:
					$handler = new TemplateStylesContentHandler(
						$modelId,
						$services->getTrackingCategories(),
						$services->getMainConfig(),
						$services->getCodeHighlighter()
					);
					break;
				case 3:
					$handler = new TemplateStylesContentHandler(
						$modelId,
						$services->getTrackingCategories(),
						$services->getConfigFactory(),
					);
					break;
				case 1:
					$handler = new TemplateStylesContentHandler( $modelId );
			}

		}

		if ( !$handler ) {
			return null;
		}

		$contentClass = class_exists( \MediaWiki\Extension\TemplateStyles\TemplateStylesContent::class )
			? \MediaWiki\Extension\TemplateStyles\TemplateStylesContent::class
			: 'TemplateStylesContent';

		$status = $handler->sanitize(
			new $contentClass( $css ),
			[
				'novalue'  => true,
				'severity' => 'fatal',
			]
		);

		return $status->isGood();
	}

	/**
	 * @param string $titleStr
	 * @param array $slots
	 */
	private function importFilePage( $titleStr, $slots ) {
		$title_ = TitleClass::newFromText( $titleStr );
		$prefixed = $this->makeTitle( $title_ );
		echo $prefixed . "\n";
		$title_ = TitleClass::newFromText( $prefixed );

		if ( $title_ === null || !$title_->isValid() ) {
			$this->errors[] = "invalid File title: $prefixed";
			return;
		}

		$uploadPath = $this->fileUploads[$prefixed]
			?? $this->fileUploads[$titleStr]
			?? null;

		if ( $uploadPath === null || !is_file( $uploadPath ) ) {
			$this->errors[] = "no binary source file found for '$prefixed'";
			return;
		}

		// upload from a copy since performUpload will always delete the source file
		$tmpCopy = tempnam( sys_get_temp_dir(), 'pm-upload-' );
		if ( $tmpCopy === false || !copy( $uploadPath, $tmpCopy ) ) {
			$this->errors[] = "could not create temp copy of '$uploadPath'";
			return;
		}

		$upload = new UploadFromLocalPath();
		$upload->initializePathInfo(
			basename( $uploadPath ),
			$tmpCopy,
			filesize( $tmpCopy ),
			true
		);

		$verify = $upload->verifyUpload();
		$contentLang = MediaWikiServices::getInstance()->getContentLanguage()->getCode();
		$formatter = MediaWikiServices::getInstance()
			->getMessageFormatterFactory()
			->getTextFormatter( $contentLang );

		if ( ( $verify['status'] ?? \UploadBase::OK ) !== \UploadBase::OK ) {
			$status = $upload->convertVerifyErrorToStatus( $verify );

			$msgs = [];
			foreach ( $status->getMessages() as $msg ) {
				$msgs[] = $formatter->format( $msg );
			}
			$this->errors[] = 'verify failed: ' . implode( '; ', $msgs );

			// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			@unlink( $tmpCopy );
			return;
		}

		$status = $upload->performUpload(
			'imported from file system',
			'',
			false,
			$this->user
		);

		// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		@unlink( $tmpCopy );

		if ( !$status->isGood() ) {
			$this->errors[] = 'upload failed: ' . $status->getWikiText();
			return;
		}

		if ( !count( $slots ) ) {
			return;
		}

		try {
			if ( $title_->isKnown() ) {
				\JsonForms::saveRevision( $this->user, $title_, $slots, $this->errors );
			} else {
				$timestamp = $slots[0]['timestamp'] ?? wfTimestampNow();
				\JsonForms::importRevision( $title_, $slots, $timestamp, $this->errors );
			}
		} catch ( \Exception $e ) {
			$this->errors[] = 'description page save failed: ' . $e->getMessage();
		}
	}

}
