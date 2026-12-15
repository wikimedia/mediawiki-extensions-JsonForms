<?php

/**
 * This file is part of the MediaWiki extension JsonForms.
 *
 * @license GPL-2.0-or-later
 */

namespace MediaWiki\Extension\JsonForms\Utils;

use MediaWiki\Content\Content;
use MediaWiki\Request\WebResponse;

/**
 * Serves a content slot's raw text over HTTP with the correct MIME type,
 * CORS headers, and Content-Disposition.
 */
class ServeContent {

	/** @var array<string,string> Content model → MIME type. */
	private const MODEL_MIME = [
		'html'                    => 'text/html',
		CONTENT_MODEL_WIKITEXT    => 'text/x-wiki',
		CONTENT_MODEL_JAVASCRIPT  => 'application/javascript',
		CONTENT_MODEL_CSS         => 'text/css',
		'sanitized-css'           => 'text/css',
		CONTENT_MODEL_JSON        => 'application/json',
		CONTENT_MODEL_TEXT        => 'text/plain',
		'svg'                     => 'image/svg+xml',
	];

	/** Resolve the MIME type for a content model, or application/octet-stream. */
	public static function mimeFor( string $contentModel ): string {
		return self::MODEL_MIME[ $contentModel ] ?? 'application/octet-stream';
	}

	/**
	 * Send $content as a 200 response: MIME type, Content-Disposition, length,
	 * CORS headers, then the text. The caller must terminate the request.
	 *
	 * @param string $filename Filename for Content-Disposition.
	 * @param Content $content
	 * @param WebResponse $response
	 */
	public static function emit( string $filename, Content $content, WebResponse $response ): void {
		$text = $content->getText();
		$mime = self::mimeFor( $content->getModel() );

		$response->statusHeader( 200 );
		$response->header( 'Content-Type: ' . $mime );
		$response->header(
			'Content-Disposition: inline; filename="' . $filename . '"'
		);
		$response->header( 'Content-Length: ' . strlen( $text ) );

		self::sendCorsHeaders( $response );

		echo $text;
	}

	/** Send a 404 response with a plain-text "slot not found" body. */
	public static function emitNotFound( string $slot, WebResponse $response ): void {
		$response->statusHeader( 404 );
		$response->header( 'Content-Type: text/plain; charset=utf-8' );
		self::sendCorsHeaders( $response );
		echo 'Slot not found: ' . htmlspecialchars( $slot, ENT_QUOTES );
	}

	/** Send permissive CORS headers (for cross-origin fetching). */
	public static function sendCorsHeaders( WebResponse $response ): void {
		$response->header( 'Access-Control-Allow-Origin: *' );
		$response->header( 'Access-Control-Allow-Headers: *' );
		$response->header( 'Access-Control-Allow-Methods: GET, HEAD, OPTIONS' );
	}
}
