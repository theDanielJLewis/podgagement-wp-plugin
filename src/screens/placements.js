import {
	Button,
	Notice,
	SelectControl,
	ComboboxControl,
	Spinner,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { useDebounce } from '@wordpress/compose';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { errorText, useApi, widgetName } from '../shared/data';
import { Picture, WidgetPicker } from '../shared/pictures';
import { Section } from './settings';

const modern = { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true };

const positions = {
	before: __( 'Before the content', 'podgagement' ),
	after: __( 'After the content', 'podgagement' ),
	footer: __( 'At the end of the page', 'podgagement' ),
};

/** Finds a category, tag, or any other public term. */
function TermControl( { value, onChange } ) {
	const [ options, setOptions ] = useState( [] );
	const search = useCallback(
		( text ) =>
			apiFetch( {
				path: addQueryArgs( '/wp/v2/search', {
					type: 'term',
					search: text,
					per_page: 50,
				} ),
			} ).then( ( terms ) =>
				setOptions(
					terms.map( ( { id, title, type } ) => ( {
						value: String( id ),
						label: `${ decodeEntities( title ) } (${ type })`,
					} ) )
				)
			),
		[]
	);
	const searchSoon = useDebounce( search, 300 );
	useEffect( () => {
		search( '' );
	}, [ search ] );
	return (
		<ComboboxControl
			{ ...modern }
			label={ __( 'Category, tag, or series', 'podgagement' ) }
			value={ value }
			options={ options }
			onFilterValueChange={ searchSoon }
			onChange={ ( id ) =>
				onChange(
					id,
					options.find( ( option ) => option.value === id )?.label
				)
			}
		/>
	);
}

function NewPlacement( { state, busy, onAdd, onCancel } ) {
	const podcasts = state.podcasts.filter( ( { id } ) =>
		state.settings.podcasts.includes( id )
	);
	const [ picked, setPodcast ] = useState( state.settings.default_podcast );
	// It may have been turned off above while this was open.
	const podcast = podcasts.some( ( { id } ) => id === picked )
		? picked
		: state.settings.default_podcast;
	const [ widgetId, setWidgetId ] = useState( '' );
	const [ position, setPosition ] = useState( 'after' );
	const [ scope, setScope ] = useState( 'type:post' );
	const [ term, setTerm ] = useState( {} );
	const [ { loading, data: widgets, error } ] = useApi( '/widgets', {
		podcast,
	} );
	const widget = widgets?.find( ( { id } ) => id === widgetId );
	const floating = widget?.mode === 'floating';

	const scopes = [
		{ value: 'all', label: __( 'The whole site', 'podgagement' ) },
		{ value: 'front', label: __( 'The home page', 'podgagement' ) },
		...state.postTypes.map( ( { name, label } ) => ( {
			value: `type:${ name }`,
			/* translators: %s: post type, such as "Posts". */
			label: sprintf( __( 'All %s', 'podgagement' ), label ),
		} ) ),
		{
			value: 'term',
			label: __( 'A category, tag, or series', 'podgagement' ),
		},
	];

	const add = () =>
		onAdd( {
			id: widget.id,
			type: widget.type,
			mode: widget.mode,
			template: widget.template,
			podcast: widget.podcast,
			label: widget.label,
			title: widgetName( widget ),
			position: floating ? 'footer' : position,
			scope: scope === 'term' ? `term:${ term.id }` : scope,
			scopeLabel:
				scope === 'term'
					? term.label
					: scopes.find( ( { value } ) => value === scope ).label,
		} );

	return (
		<div className="podgagement-stack podgagement-new-placement">
			{ podcasts.length > 1 && (
				<SelectControl
					{ ...modern }
					label={ __( 'Podcast', 'podgagement' ) }
					value={ podcast }
					onChange={ ( id ) => {
						setPodcast( id );
						setWidgetId( '' );
					} }
					options={ podcasts.map( ( { id, title } ) => ( {
						value: id,
						label: title,
					} ) ) }
				/>
			) }
			{ loading && <Spinner /> }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ errorText( error ) }
				</Notice>
			) }
			{ widgets?.length > 0 && (
				<WidgetPicker
					widgets={ widgets }
					value={ widgetId }
					onChange={ setWidgetId }
				/>
			) }
			{ widgets?.length === 0 && (
				<p>
					{ __( 'This podcast has no widgets yet.', 'podgagement' ) }
				</p>
			) }
			<SelectControl
				{ ...modern }
				label={ __( 'Pages', 'podgagement' ) }
				value={ scope }
				onChange={ setScope }
				options={ scopes }
			/>
			{ scope === 'term' && (
				<TermControl
					value={ term.id }
					onChange={ ( id, label ) => setTerm( { id, label } ) }
				/>
			) }
			{ floating ? (
				<p>
					{ __(
						'This widget floats in the corner of the page.',
						'podgagement'
					) }
				</p>
			) : (
				<SelectControl
					{ ...modern }
					label={ __( 'Position', 'podgagement' ) }
					help={
						position !== 'footer'
							? __(
									'Shows on single posts and pages, not in lists of posts.',
									'podgagement'
								)
							: undefined
					}
					value={ position }
					onChange={ setPosition }
					options={ Object.entries( positions ).map(
						( [ value, label ] ) => ( { value, label } )
					) }
				/>
			) }
			<div className="podgagement-actions">
				<Button
					__next40pxDefaultSize
					variant="primary"
					disabled={
						busy || ! widget || ( scope === 'term' && ! term.id )
					}
					accessibleWhenDisabled
					onClick={ add }
				>
					{ __( 'Add placement', 'podgagement' ) }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					onClick={ onCancel }
				>
					{ __( 'Cancel', 'podgagement' ) }
				</Button>
			</div>
		</div>
	);
}

export function PlacementsSection( { state, busy, save } ) {
	const [ adding, setAdding ] = useState( false );
	const { placements } = state.settings;
	return (
		<Section
			title={ __( 'Automatic placement', 'podgagement' ) }
			description={ __(
				'Put a widget on many pages at once: a floating feedback button across the site, or a review form after every episode. With several podcasts, give each category its own.',
				'podgagement'
			) }
		>
			{ placements.length > 0 && (
				<ul className="podgagement-placements">
					{ placements.map( ( placement, index ) => (
						<li key={ index }>
							<Picture name={ placement.picture } />
							<span>
								<strong>{ placement.title }</strong>
								<br />
								{ [
									placement.scopeLabel,
									placement.mode === 'floating'
										? __( 'Floating button', 'podgagement' )
										: positions[ placement.position ],
								].join( ' · ' ) }
							</span>
							<Button
								variant="tertiary"
								isDestructive
								disabled={ busy }
								aria-label={ sprintf(
									/* translators: %s: widget name. */
									__( 'Remove %s', 'podgagement' ),
									placement.title
								) }
								onClick={ () =>
									save( {
										placements: placements.filter(
											( _, i ) => i !== index
										),
									} )
								}
							>
								{ __( 'Remove', 'podgagement' ) }
							</Button>
						</li>
					) ) }
				</ul>
			) }
			{ adding ? (
				<NewPlacement
					state={ state }
					busy={ busy }
					onCancel={ () => setAdding( false ) }
					onAdd={ ( placement ) =>
						save( {
							placements: [ ...placements, placement ],
						} ).then( ( ok ) => ok && setAdding( false ) )
					}
				/>
			) : (
				<div>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ () => setAdding( true ) }
					>
						{ __( 'Add a placement', 'podgagement' ) }
					</Button>
				</div>
			) }
		</Section>
	);
}
