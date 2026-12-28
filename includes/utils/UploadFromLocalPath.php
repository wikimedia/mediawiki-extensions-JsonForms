<?php

namespace MediaWiki\Extension\JsonForms\Utils;

/**
 * Concrete UploadBase subclass for importing files from a local path.
 */
class UploadFromLocalPath extends \UploadBase {

	/**
	 * @inheritDoc
	 */
	public function initializeFromRequest( &$request ) {
		throw new \LogicException(
			'UploadFromLocalPath is initialized via initializePathInfo(), not from a WebRequest'
		);
	}

	/**
	 * @inheritDoc
	 */
	public function getSourceType() {
		return 'file';
	}
}
