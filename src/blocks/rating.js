import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import metadata from '../../blocks/rating/block.json';
import { icon } from '../shared/icon';
import { PodcastPanel, ServerBlock, withConnection } from './common';

function Edit( { name, attributes, setAttributes } ) {
	const toggles = {
		showStars: __( 'Stars', 'podgagement' ),
		showCount: __( 'Number of ratings', 'podgagement' ),
		showCountries: __( 'Number of countries', 'podgagement' ),
	};
	return (
		<div { ...useBlockProps() }>
			<PodcastPanel
				attributes={ attributes }
				setAttributes={ setAttributes }
			/>
			<InspectorControls>
				<PanelBody title={ __( 'Show', 'podgagement' ) }>
					{ Object.entries( toggles ).map( ( [ key, label ] ) => (
						<ToggleControl
							__nextHasNoMarginBottom
							key={ key }
							label={ label }
							checked={ attributes[ key ] }
							onChange={ ( value ) =>
								setAttributes( { [ key ]: value } )
							}
						/>
					) ) }
				</PanelBody>
			</InspectorControls>
			<ServerBlock name={ name } attributes={ attributes } />
		</div>
	);
}

registerBlockType( metadata, {
	icon,
	edit: withConnection( metadata.title, Edit, 'rating' ),
} );
