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
 * @ingroup extensions
 * @author thomas-topway-it <support@topway.it>
 * @copyright Copyright ©2025-2026, https://wikisphere.org
 */

namespace MediaWiki\Extension\JsonForms;

use MediaWiki\Extension\JsonForms\Aliases\Title as TitleClass;

/**
 * QueryLink-specific parameter processor
 */
class QueryLinkParameters extends ParametersProcessor {

	protected ?object $titleObject = null;
	protected string $text = '';
	protected array $options = [];
	protected array $attributes = [];
	protected bool $isButtonLink = false;
	protected array $values = [];

	protected array $defaultParameters = [
		'class-attr-name' => [
			'label' => 'jsonforms-parserfunction-querylink-class-attr-name-label',
			'description' => 'jsonforms-parserfunction-querylink-class-attr-name-description',
			'type' => 'string',
			'required' => false,
			'default' => 'class',
			'example' => 'jsonforms-parserfunction-querylink-class-attr-name-example'
		],
		'target-attr-name' => [
			'label' => 'jsonforms-parserfunction-querylink-target-attr-name-label',
			'description' => 'jsonforms-parserfunction-querylink-target-attr-name-description',
			'type' => 'string',
			'required' => false,
			'default' => 'target',
			'example' => 'jsonforms-parserfunction-querylink-target-attr-name-example'
		],
	];

	public function __construct( array $argv = [], bool $isButtonLink = false ) {
		$this->isButtonLink = $isButtonLink;
		parent::__construct( $argv );

		$this->buildOptionsSchema();

		$this->values = $this->getValues();
		$this->options = $this->getOptions();

		$this->resolveLinkInfo();
		$this->applyExtraAttributes();
	}

	protected function resolveLinkInfo(): void {
		if ( empty( $this->values ) ) {
			return;
		}

		$this->titleObject = TitleClass::newFromText( $this->values[0] );

		if ( !empty( $this->values[1] ) ) {
			$this->text = $this->values[1];
		} elseif ( $this->titleObject ) {
			$this->text = $this->titleObject->getText();
		} else {
			$this->text = $this->values[0];
		}

		$this->attributes = array_filter( [
			'class' => $this->options[$this->options['class-attr-name']] ?? null,
			'target' => $this->options[$this->options['target-attr-name']] ?? null,
		], static fn ( $value ) => $value !== null );

		unset( $this->options['class-attr-name'], $this->options['target-attr-name'] );
	}

	protected function applyExtraAttributes(): void {
		if ( $this->isButtonLink && empty( $this->attributes['class'] ) ) {
			$this->attributes['class'] = 'mw-ui-button mw-ui-progressive mw-ui-small';
		}

		if (
			!$this->isButtonLink &&
			!empty( $this->attributes['target'] ) &&
			$this->attributes['target'] === '_blank'
		) {
			$existing = $this->attributes['class'] ?? '';
			$this->attributes['class'] = trim( $existing . ' external text' );
		}
	}

	public function getTitle(): ?object {
		return $this->titleObject;
	}

	public function getText(): string {
		return $this->text;
	}

	public function getAttributes(): array {
		return $this->attributes;
	}
}
