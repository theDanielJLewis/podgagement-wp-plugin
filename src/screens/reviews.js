import {
	Button,
	Card,
	CardBody,
	Notice,
	SearchControl,
	SelectControl,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	platformOptions,
	PodcastControl,
	reviewCredit,
	Stars,
	tagOptions,
} from '../shared/controls';
import { CopyReview } from '../shared/copy';
import { api, errorText, site } from '../shared/data';

const modern = { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true };

export function ReviewsScreen() {
	const [ filters, setFilters ] = useState( {
		podcast: site.defaultPodcast,
		search: '',
		rating: 0,
		platform: '',
		tag: '',
		written: true,
		sort: 'newest',
	} );
	const [ typed, setTyped ] = useState( '' );
	const [ list, setList ] = useState( { reviews: [], loading: true } );
	// Ignores answers to a search the person has already changed.
	const request = useRef( 0 );

	const set = ( key ) => ( value ) =>
		setFilters( ( current ) => ( { ...current, [ key ]: value } ) );
	// useDebounce starts over whenever its callback changes, so keep one.
	const searchSoon = useDebounce(
		useCallback( ( value ) => set( 'search' )( value ), [] ),
		350
	);

	const load = ( cursor ) => {
		const id = ++request.current;
		setList( ( current ) => ( {
			...current,
			error: null,
			loading: true,
			reviews: cursor ? current.reviews : [],
		} ) );
		api( '/reviews', { ...filters, cursor } ).then(
			( data ) =>
				id === request.current &&
				setList( ( current ) => ( {
					loading: false,
					total: data.total,
					cursor: data.cursor,
					reviews: [ ...current.reviews, ...data.reviews ],
				} ) ),
			( error ) =>
				id === request.current &&
				setList( ( current ) => ( {
					...current,
					loading: false,
					error,
				} ) )
		);
	};
	useEffect( () => load(), [ filters ] ); // eslint-disable-line react-hooks/exhaustive-deps

	return (
		<div className="podgagement-stack">
			<p className="podgagement-intro">
				{ __(
					'Find a review, then copy it into a post, an email, or your show notes. “Copy review” keeps its formatting; “Copy as…” has more choices.',
					'podgagement'
				) }
			</p>
			<div className="podgagement-filters">
				<PodcastControl
					value={ filters.podcast }
					onChange={ set( 'podcast' ) }
					allowDefault={ false }
				/>
				<SearchControl
					__nextHasNoMarginBottom
					className="podgagement-filters__search"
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
				<SelectControl
					{ ...modern }
					label={ __( 'Rating', 'podgagement' ) }
					value={ filters.rating }
					onChange={ set( 'rating' ) }
					options={ [
						{ value: 0, label: __( 'Any rating', 'podgagement' ) },
						...[ 5, 4, 3, 2, 1 ].map( ( stars ) => ( {
							value: stars,
							label: sprintf(
								/* translators: %d: number of stars. */
								_n(
									'%d star',
									'%d stars',
									stars,
									'podgagement'
								),
								stars
							),
						} ) ),
					] }
				/>
				<SelectControl
					{ ...modern }
					label={ __( 'Platform', 'podgagement' ) }
					value={ filters.platform }
					onChange={ set( 'platform' ) }
					options={ platformOptions }
				/>
				<SelectControl
					{ ...modern }
					label={ __( 'Tag', 'podgagement' ) }
					value={ filters.tag }
					onChange={ set( 'tag' ) }
					options={ tagOptions }
				/>
				<SelectControl
					{ ...modern }
					label={ __( 'Order', 'podgagement' ) }
					value={ filters.sort }
					onChange={ set( 'sort' ) }
					options={ [
						{
							value: 'newest',
							label: __( 'Newest first', 'podgagement' ),
						},
						{
							value: 'highest',
							label: __( 'Highest rated first', 'podgagement' ),
						},
					] }
				/>
			</div>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Include ratings without text', 'podgagement' ) }
				checked={ ! filters.written }
				onChange={ ( value ) => set( 'written' )( ! value ) }
			/>

			{ list.total > 0 && (
				<p className="podgagement-count">
					{ sprintf(
						/* translators: %s: number of reviews. */
						_n(
							'%s review',
							'%s reviews',
							list.total,
							'podgagement'
						),
						list.total.toLocaleString()
					) }
				</p>
			) }
			{ list.reviews.map( ( review ) => (
				<Card key={ review.id } size="small">
					<CardBody>
						<article className="podgagement-review-row">
							<div className="podgagement-review-row__text">
								<p className="podgagement-review-row__title">
									<Stars rating={ review.rating } />{ ' ' }
									<strong>{ review.title }</strong>
								</p>
								{ review.content && (
									<p className="podgagement-review-row__content">
										{ review.content }
									</p>
								) }
								<p className="podgagement-review-row__meta">
									{ reviewCredit( review ) }
								</p>
							</div>
							<CopyReview review={ review } />
						</article>
					</CardBody>
				</Card>
			) ) }
			{ list.loading && <Spinner /> }
			{ list.error && (
				<Notice status="error" isDismissible={ false }>
					{ errorText( list.error ) }
				</Notice>
			) }
			{ ! list.loading && ! list.error && ! list.reviews.length && (
				<p>
					{ __(
						'No reviews found. Try changing the filters.',
						'podgagement'
					) }
				</p>
			) }
			{ list.cursor && ! list.loading && (
				<div>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ () => load( list.cursor ) }
					>
						{ __( 'Show more reviews', 'podgagement' ) }
					</Button>
				</div>
			) }
		</div>
	);
}
