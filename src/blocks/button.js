import { registerBlockType } from '@wordpress/blocks';
import {
	InspectorControls,
	RichText,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Notice,
	PanelBody,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import metadata from '../../blocks/button/block.json';
import { useApi } from '../shared/data';
import { icon } from '../shared/icon';
import { PodcastPanel, withConnection } from './common';

const pages = {
	love: {
		name: __( 'Love (ratings and reviews)', 'podgagement' ),
		label: __( 'Rate and review', 'podgagement' ),
		popup: true,
	},
	follow: {
		name: __( 'Follow', 'podgagement' ),
		label: __( 'Follow the podcast', 'podgagement' ),
	},
	feedback: {
		name: __( 'Feedback', 'podgagement' ),
		label: __( 'Send feedback', 'podgagement' ),
		popup: true,
	},
	sponsor: {
		name: __( 'Sponsor kit', 'podgagement' ),
		label: __( 'Sponsor the podcast', 'podgagement' ),
	},
};

function Edit( { attributes, setAttributes } ) {
	const { podcastId, page, label, popup } = attributes;
	const [ { data: available } ] = useApi( '/pages', { podcast: podcastId } );
	const blockProps = useBlockProps( {
		className: 'wp-block-button__link wp-element-button',
	} );
	return (
		<div className="wp-block-button">
			<PodcastPanel
				attributes={ attributes }
				setAttributes={ setAttributes }
			/>
			<InspectorControls>
				<PanelBody title={ __( 'Link', 'podgagement' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Page', 'podgagement' ) }
						value={ page }
						onChange={ ( value ) =>
							setAttributes( { page: value } )
						}
						options={ Object.entries( pages ).map(
							( [ value, { name } ] ) => ( {
								value,
								label: name,
							} )
						) }
					/>
					{ available && ! available[ page ] && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'This page isn’t open to visitors, so the button won’t show. Check the page in Podgagement; some pages need the Constellation plan.',
								'podgagement'
							) }
						</Notice>
					) }
					{ pages[ page ].popup && (
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Open in a popup', 'podgagement' ) }
							help={ __(
								'Visitors stay on your site.',
								'podgagement'
							) }
							checked={ popup }
							onChange={ ( value ) =>
								setAttributes( { popup: value } )
							}
						/>
					) }
				</PanelBody>
			</InspectorControls>
			<RichText
				{ ...blockProps }
				tagName="div"
				aria-label={ __( 'Button text', 'podgagement' ) }
				placeholder={ pages[ page ].label }
				value={ label }
				onChange={ ( value ) => setAttributes( { label: value } ) }
				allowedFormats={ [] }
				withoutInteractiveFormatting
				disableLineBreaks
			/>
		</div>
	);
}

registerBlockType( metadata, {
	icon,
	edit: withConnection( metadata.title, Edit, 'love-button' ),
} );
