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
 * @copyright Copyright ©2026, https://wikisphere.org
 */

use MediaWiki\Extension\JsonForms\Aliases\Title as TitleClass;
use MediaWiki\Revision\SlotRecord;

class SpecialJsonFormsEdit extends SpecialPage {

	/**
	 * @inheritDoc
	 */
	public function __construct() {
		$listed = false;

		// https://www.mediawiki.org/wiki/Manual:Special_pages
		parent::__construct( 'JsonFormsEdit', '', $listed );
	}

	/**
	 * @inheritDoc
	 */
	public function execute( $par ) {
		$this->setHeaders();
		$this->outputHeader();

		$out = $this->getOutput();

		$out->addModuleStyles( 'mediawiki.special' );
		$this->addHelpLink( 'Extension:JsonForms' );

		$out->enableOOUI();

		if ( !$par ) {
			return $this->printError( $out, 'jsonforms-special-edit-notitle' );
		}

		$editTitle = TitleClass::newFromText( $par );

		// title can be empty (new article)
		if ( !$editTitle ) {
			return $this->printError(
				$out,
				'jsonforms-special-submit-title-not-valid',
			);
		}

		$out->addWikiMsg( 'jsonforms-special-edit-message' );

		$jsonForm = \JsonForms::getSourceSchema(
			'EditSchemaUI',
			'JsonSchema/Core',
		);

		if ( !$jsonForm ) {
			throw new MWException( 'Cannot load core schema' );
		}

		$startVal = new stdClass();
		$startVal->form = new stdClass();
		$startVal->form->schema = new stdClass();
		$startVal->form->schema->selectedSchema = new stdClass();

		$wikiPage = \JsonForms::getWikiPage( $editTitle );
		$metadata = \JsonForms::getMetadata( $wikiPage );

		if ( isset( $metadata->categories ) ) {
			$startVal->categories = (array)$metadata->categories;
		}

		if (
			$metadata &&
			isset( $metadata->slots ) &&
			is_object( $metadata->slots )
		) {
			$metadataSlots = $metadata->slots;

			if ( property_exists( $metadataSlots, SLOT_ROLE_JSONFORMS_DATA ) ) {
				$targetSlot = SLOT_ROLE_JSONFORMS_DATA;

			} elseif (
				property_exists( $metadataSlots, SlotRecord::MAIN ) &&
				( $metadataSlots->{SlotRecord::MAIN}->schema ?? null ) !== null
			) {
				$targetSlot = SlotRecord::MAIN;

			} else {
				$targetSlot = null;
			}

			if ( $targetSlot ) {
				$slotMetadata = $metadataSlots->$targetSlot;
				$text = \JsonForms::getSlotText( $wikiPage, $targetSlot );

				if ( isset( $slotMetadata->schema ) ) {
					$startVal->form->schema->selectedSchema->schemaName = $slotMetadata->schema;
				}

				if ( $text ) {
					$json = \JsonForms::processFormData( $text, $slotMetadata );
					$startVal->form->schema->selectedSchema->editor = $json;
				}

				$metadataKeys = [
					'show_infobox' => 'showInfobox',
					'infobox_template' => 'infoboxTemplate',
					'infobox_position' => 'infoboxPosition',
					'template_print_scalar' => 'templatePrintScalar',
				];

				foreach ( $metadataKeys as $k => $v ) {
					if ( property_exists( $slotMetadata, $v ) ) {
						if ( !isset( $startVal->form->options ) ) {
							$startVal->form->options = new stdClass();
						}
						$startVal->form->options->$k = $slotMetadata->$v;
					}
				}
			}

		} elseif ( $wikiPage && $editTitle->getContentModel() === 'json' ) {
			$startVal->form->schema->selectedSchema->editor = \JsonForms::getJsonArticle( $editTitle );
		}

		if ( empty( (array)$startVal->form->schema->selectedSchema ) ) {
			unset( $startVal->form->schema->selectedSchema );
		}

		$formData = new stdClass();
		$formData->schema = $jsonForm;

		$formDescriptor = \JsonForms::getSourceSchema( 'Default', 'JsonForm' );
		$formDescriptor->name = 'Default';
		unset( $formDescriptor->inline_css );

/*
		$formData->formDescriptor = (object)[
			'edit' => $editTitle->getFullText(),
			'editor_options' => (object)[
				'base_options' => 'MediaWiki:JsonFormsOptions',
				// 'debug' => true
			],
			'width' => 'auto'
		];
*/
		$formData->formDescriptor = $formDescriptor;
		$formData->edit = $editTitle->getFullText();
		$formData->width = 'auto';

		$formData->metadata = $metadata;

		if ( !empty( (array)$startVal->form ) ) {
			$formData->startval = $startVal;
		}

		$formData = \JsonForms::prepareFormData( $out, $formData );
		$res_ = \JsonForms::getJsonFormHtml( $formData );

		if ( !$res_->ok ) {
			return $this->printError( $out, $res_->error );
		}

		$html = $res_->value;

		$out->addModules( 'ext.JsonForms.editSchema' );
		\JsonForms::addJsConfigVars( $out );
		$out->addHTML( $html );
	}

	/**
	 * @param Output $out
	 * @param string $msg
	 */
	private function printError( $out, $msg ) {
		$out->addHTML(
			new \OOUI\MessageWidget( [
				'type' => 'error',
				'label' => new \OOUI\HtmlSnippet( $this->msg( $msg )->parse() ),
			] ),
		);
	}

	/**
	 * @return string
	 */
	protected function getGroupName() {
		return 'jsonforms';
	}
}
