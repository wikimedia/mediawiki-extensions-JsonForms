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

namespace MediaWiki\Extension\JsonForms\SubmitProcessors;

use MediaWiki\Extension\JsonForms\ResultWrapper;
use MediaWiki\Extension\JsonForms\SubmitForm;
use MediaWiki\MediaWikiServices;
use MediaWiki\Revision\SlotRecord;
use stdClass;

class PageForms extends SubmitForm {

	/**
	 * @param array &$data
	 * @param string $path
	 * @param array $value
	 */
	protected function setDataAtPath( ?array &$data, string $path, $value ): void {
		if ( !is_array( $data ) ) {
			$data = [];
		}

		$keys = explode( '.', $path );
		$current = &$data;

		foreach ( $keys as $index => $key ) {
			if ( $index === count( $keys ) - 1 ) {
				if (
					is_array( $current ) &&
					isset( $current[$key] ) &&
					is_array( $current[$key] ) &&
					is_array( $value )
				) {
					$current[$key] = array_replace_recursive(
						$current[$key],
						$value,
					);
				} else {
					$current[$key] = $value;
				}
				return;
			}

			// Create path if it doesn't exist or isn't an array
			if ( !isset( $current[$key] ) || !is_array( $current[$key] ) ) {
				$current[$key] = [];
			}

			$current = &$current[$key];
		}
	}

	/**
	 * @param array $data
	 * @return array
	 */
	public function processData( $data ) {
		$errors = [];
		$services = MediaWikiServices::getInstance();

		$groups = $data->formDescriptor->ugroups ?? [ 'user' ];
		if ( !\JsonForms::isAuthorized( $this->user, $groups ) ) {
			return ResultWrapper::failure(
				$this->context->msg( 'jsonforms-special-submit-no-permissions' )->text()
			);
		}

		if (
			$data->formDescriptor->action === 'delete' &&
			!empty( $data->formDescriptor->edit )
		) {
			[ $targetTitle, $targetSlot, $slots ] = $this->handleDeleteData( $data, $errors );
			if ( count( $errors ) ) {
				return ResultWrapper::failure( $errors[0] );
			}
			$processedData = [
				'slots' => $slots,
				'targetTitle' => $targetTitle,
				'targetSlot' => $targetSlot,
			];
			$returnData = [
				'targetTitle' => $targetTitle->getFullText(),
				'returnUrl' => $targetTitle->getLocalURL(),
			];
			return ResultWrapper::success( [ $processedData, $returnData ] );
		}

		if ( !isset( $data->options ) ) {
			$data->options = new stdClass();
		}

		// Validate CAPTCHA
		if ( !$this->validateCaptcha( $data, $errors ) ) {
			return ResultWrapper::failure( $errors[0] );
		}

		$targetTitle = $this->getTargetTitleFromData( $data, $errors );
		if ( !$targetTitle ) {
			return ResultWrapper::failure( $errors[0] );
		}

		if ( !$this->validatePageAccess( $targetTitle, $data, $errors ) ) {
			return ResultWrapper::failure( $errors[0] );
		}

		$referenceTitle = $this->getReferenceTitle( $data );
		$referenceTargetTitle = $referenceTitle ?: $targetTitle;

		$isNewPage = !$targetTitle->isKnown() && !$referenceTitle;

		$mainSlotContent = $this->getMainContent( $data, $targetTitle, $isNewPage );

		$referenceWikiPage = \JsonForms::getWikiPage( $referenceTargetTitle );
		$targetSlot = $this->determineTargetSlot( $data, $isNewPage, $mainSlotContent, $referenceWikiPage );

		if (
			$targetTitle->getFullText() === $data->config->currentTitle &&
			$targetSlot === SlotRecord::MAIN
		) {
			return ResultWrapper::failure(
				$this->context->msg( 'jsonforms-special-submit-target-source-slot-conflict' )->text()
			);
		}

		$contentModelMainSlot = $this->getMainSlotContentModel( $data, $referenceTargetTitle );

		$movePage = $this->handlePageMove( $referenceTitle, $targetTitle );

		$wikiPage = \JsonForms::getWikiPage( $targetTitle );

		if ( !$wikiPage ) {
			return ResultWrapper::failure(
				$this->context->msg( 'jsonforms-special-submit-cannot-create-wikipage' )->text()
			);
		}

		$this->context->setTitle( $targetTitle );
		$this->setOutput( $this->context->getOutput() );

		$returnData = $this->processReturnUrl( $data, $targetTitle, $isNewPage, $errors );
		if ( !$returnData ) {
			return ResultWrapper::failure( $errors[0] );
		}

		if (
			!$isNewPage &&
			$contentModelMainSlot &&
			$referenceTargetTitle &&
			$referenceTargetTitle->getContentModel() !== $contentModelMainSlot
		) {
			$this->updateContentModel( $referenceTargetTitle, $wikiPage, $contentModelMainSlot, $errors );
		}

		if ( count( $errors ) ) {
			return ResultWrapper::failure( $errors[0] );
		}

		$previousMetadata = \JsonForms::getMetadata( $referenceWikiPage );

		$metadata = $this->buildMetadata( $data, $targetSlot, $contentModelMainSlot, $previousMetadata );
		$slotMetadata = &$metadata->slots->{$targetSlot};

		$this->processStructuredValue( $data, $slotMetadata, $targetSlot, $referenceWikiPage, $errors );

		if ( count( $errors ) ) {
			return ResultWrapper::failure( $errors[0] );
		}

		$dataToSave = $this->postProcessJsonData(
			$data->value,
			$data->structuredValue,
			$slotMetadata,
			$targetSlot,
			$referenceWikiPage,
			$errors
		);

		if ( count( $errors ) ) {
			return ResultWrapper::failure( $errors[0] );
		}

		$dataToSave = $this->handlePartialEdit( $data, $referenceWikiPage, $targetSlot, $dataToSave, $errors );

		if ( count( $errors ) ) {
			return ResultWrapper::failure( $errors[0] );
		}

		$slots = $this->buildSlots( $targetSlot, $dataToSave, $mainSlotContent, $contentModelMainSlot, $metadata );

		$processedData = [
			'slots' => $slots,
			'targetTitle' => $targetTitle,
			'targetSlot' => $targetSlot,
			'isNewPag' => $isNewPage,
			'contentModel' => $contentModelMainSlot,
			'main_slot_content' => $mainSlotContent,
			'metadata' => $metadata,
			'movePage' => $movePage,
			'updateStrategy' => 'merge',
		];

		return ResultWrapper::success( [ $processedData, $returnData ] );
	}
}
