import { parse, registerBlockType } from '@wordpress/blocks';
import {
	BlockControls,
	InspectorControls,
	store as blockEditorStore,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Button,
	Notice,
	PanelBody,
	Placeholder,
	RangeControl,
	SearchControl,
	Spinner,
	ToolbarButton,
	ToolbarGroup,
} from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import metadata from '../../blocks/review/block.json';
import { PodcastControl, reviewCredit, Stars } from '../shared/controls';
import { api, errorText, site, useApi } from '../shared/data';
import { icon } from '../shared/icon';
import { ReviewParts, ServerBlock, withConnection } from './common';

function ReviewPicker( { podcast, onPodcast, onChoose } ) {
	const [ typed, setTyped ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const searchSoon = useDebounce( setSearch, 350 );
	const [ { loading, data, error } ] = useApi( '/reviews', {
		podcast,
		search,
		per_page: 20,
	} );
	return (
		<div className="podgagement-picker">
			<PodcastControl
				value={ podcast }
				allowDefault={ false }
				onChange={ onPodcast }
			/>
			<SearchControl
				__nextHasNoMarginBottom
				label={ __( 'Search reviews', 'podgagement' ) }
				placeholder={ __(
					'Search by text, title, or author',
					'podgagement'
				) }
				value={ typed }
				onChange={ ( value ) => {
					setTyped( value );
					searchSoon( value );
				} }
			/>
			{ loading && <Spinner /> }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ errorText( error ) }
				</Notice>
			) }
			{ data?.reviews.length === 0 && (
				<p>{ __( 'No reviews found.', 'podgagement' ) }</p>
			) }
			{ data?.reviews.length > 0 && (
				<ul className="podgagement-picker__list">
					{ data.reviews.map( ( review ) => (
						<li key={ review.id }>
							<Button onClick={ () => onChoose( review ) }>
								<span>
									<Stars rating={ review.rating } />{ ' ' }
									<strong>{ review.title }</strong>
								</span>
								<span className="podgagement-picker__text">
									{ review.content }
								</span>
								<small>{ reviewCredit( review ) }</small>
							</Button>
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
}

function Edit( { name, clientId, attributes, setAttributes } ) {
	const { podcastId, reviewId, maxWords } = attributes;
	const [ choosing, setChoosing ] = useState( false );
	const { replaceBlocks } = useDispatch( blockEditorStore );
	const { createErrorNotice } = useDispatch( noticesStore );
	const blockProps = useBlockProps();

	if ( ! reviewId || choosing ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon={ icon }
					label={ metadata.title }
					isColumnLayout
					instructions={ __(
						'Choose a review to show.',
						'podgagement'
					) }
				>
					<ReviewPicker
						podcast={ podcastId || site.defaultPodcast }
						onPodcast={ ( id ) =>
							setAttributes( { podcastId: id } )
						}
						onChoose={ ( review ) => {
							setAttributes( {
								reviewId: review.id,
								podcastId: review.podcast,
							} );
							setChoosing( false );
						} }
					/>
				</Placeholder>
			</div>
		);
	}

	const convert = () =>
		api( `/reviews/${ reviewId }`, { podcast: podcastId } ).then(
			( review ) =>
				replaceBlocks( clientId, parse( review.formats.block ) ),
			( error ) =>
				createErrorNotice( errorText( error ), { type: 'snackbar' } )
		);

	return (
		<div { ...blockProps }>
			<BlockControls>
				<ToolbarGroup>
					<ToolbarButton onClick={ () => setChoosing( true ) }>
						{ __( 'Replace', 'podgagement' ) }
					</ToolbarButton>
					<ToolbarButton onClick={ convert }>
						{ __( 'Convert to quote', 'podgagement' ) }
					</ToolbarButton>
				</ToolbarGroup>
			</BlockControls>
			<InspectorControls>
				<PanelBody>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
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
						value={ maxWords }
						onChange={ ( value ) =>
							setAttributes( { maxWords: value } )
						}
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
	edit: withConnection( metadata.title, Edit, 'review' ),
} );
