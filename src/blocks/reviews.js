import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	__experimentalToggleGroupControl as ToggleGroupControl, // eslint-disable-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControlOption as ToggleGroupControlOption, // eslint-disable-line @wordpress/no-unsafe-wp-apis
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import metadata from '../../blocks/reviews/block.json';
import { platformOptions, tagOptions } from '../shared/controls';
import { icon } from '../shared/icon';
import {
	PodcastPanel,
	ReviewParts,
	ServerBlock,
	withConnection,
} from './common';

const modern = { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true };

function Edit( { name, attributes, setAttributes } ) {
	const set = ( key ) => ( value ) => setAttributes( { [ key ]: value } );
	return (
		<div { ...useBlockProps() }>
			<PodcastPanel
				attributes={ attributes }
				setAttributes={ setAttributes }
				allowAll
			/>
			<InspectorControls>
				<PanelBody title={ __( 'Layout', 'podgagement' ) }>
					<ToggleGroupControl
						{ ...modern }
						isBlock
						label={ __( 'Arrange as', 'podgagement' ) }
						value={ attributes.layout }
						onChange={ set( 'layout' ) }
					>
						<ToggleGroupControlOption
							value="grid"
							label={ __( 'Grid', 'podgagement' ) }
						/>
						<ToggleGroupControlOption
							value="list"
							label={ __( 'List', 'podgagement' ) }
						/>
					</ToggleGroupControl>
					{ attributes.layout === 'grid' && (
						<RangeControl
							{ ...modern }
							label={ __( 'Most columns', 'podgagement' ) }
							help={ __(
								'Narrow screens show fewer.',
								'podgagement'
							) }
							min={ 1 }
							max={ 6 }
							value={ attributes.columns }
							onChange={ set( 'columns' ) }
						/>
					) }
					<RangeControl
						{ ...modern }
						label={ __(
							'Longest review, in words',
							'podgagement'
						) }
						help={ __(
							'Longer reviews get a “Read more” link. 0 shows them in full.',
							'podgagement'
						) }
						min={ 0 }
						max={ 300 }
						step={ 10 }
						value={ attributes.maxWords }
						onChange={ set( 'maxWords' ) }
					/>
				</PanelBody>
				<PanelBody title={ __( 'Which reviews', 'podgagement' ) }>
					<RangeControl
						{ ...modern }
						label={ __( 'Number of reviews', 'podgagement' ) }
						min={ 1 }
						max={ 50 }
						value={ attributes.count }
						onChange={ set( 'count' ) }
					/>
					<SelectControl
						{ ...modern }
						label={ __( 'Lowest rating', 'podgagement' ) }
						value={ attributes.minRating }
						onChange={ ( value ) =>
							setAttributes( { minRating: Number( value ) } )
						}
						options={ [
							{ value: 0, label: __( 'Any', 'podgagement' ) },
							{ value: 3, label: __( '3 stars', 'podgagement' ) },
							{ value: 4, label: __( '4 stars', 'podgagement' ) },
							{ value: 5, label: __( '5 stars', 'podgagement' ) },
						] }
					/>
					<SelectControl
						{ ...modern }
						label={ __( 'Order', 'podgagement' ) }
						value={ attributes.sort }
						onChange={ set( 'sort' ) }
						options={ [
							{
								value: 'newest',
								label: __( 'Newest first', 'podgagement' ),
							},
							{
								value: 'highest',
								label: __(
									'Highest rated first',
									'podgagement'
								),
							},
						] }
					/>
					<SelectControl
						{ ...modern }
						label={ __( 'Tag', 'podgagement' ) }
						help={ __(
							'Tag reviews in Podgagement to pick the ones shown here.',
							'podgagement'
						) }
						value={ attributes.tag }
						onChange={ set( 'tag' ) }
						options={ tagOptions }
					/>
					<SelectControl
						{ ...modern }
						label={ __( 'Platform', 'podgagement' ) }
						value={ attributes.platform }
						onChange={ set( 'platform' ) }
						options={ platformOptions }
					/>
					<TextControl
						{ ...modern }
						label={ __( 'Countries', 'podgagement' ) }
						help={ __(
							'Two-letter codes separated by commas, like us, ca. Leave empty for all.',
							'podgagement'
						) }
						value={ attributes.country }
						onChange={ set( 'country' ) }
					/>
				</PanelBody>
				<ReviewParts
					attributes={ attributes }
					setAttributes={ setAttributes }
				/>
			</InspectorControls>
			<ServerBlock name={ name } attributes={ attributes } />
		</div>
	);
}

registerBlockType( metadata, {
	icon,
	edit: withConnection( metadata.title, Edit, 'reviews-list' ),
} );
