import { TabPanel } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { PodcastControl } from '../shared/controls';
import { CopyButton } from '../shared/copy';
import { api, errorText, site } from '../shared/data';
import { Picture } from '../shared/pictures';

/** Examples already loaded, so going back to one is instant. */
const loaded = new Map();

/**
 * An example filled in with this site's own podcast, review, or widget.
 *
 * @param {string}        tag     Shortcode.
 * @param {number|string} index   Which example.
 * @param {string}        podcast Podcast ID, or empty for the default.
 * @return {Object|undefined} What the server sent, or undefined while loading.
 */
function useExample( tag, index, podcast ) {
	const key = `/shortcodes/${ tag }/${ index }`;
	const id = `${ key } ${ podcast }`;
	const [ , refresh ] = useState();
	useEffect( () => {
		if ( ! site.podcasts.length || loaded.has( id ) ) {
			return;
		}
		let current = true;
		api( key, { podcast } )
			.then(
				( data ) => loaded.set( id, data ),
				( error ) => loaded.set( id, { error: errorText( error ) } )
			)
			.then( () => current && refresh( id ) );
		return () => {
			current = false;
		};
	}, [ key, id, podcast ] );
	return loaded.get( id );
}

/** Shortcode text with its option names picked out. */
function Code( { children } ) {
	return (
		<code dir="ltr">
			{ children
				.split( /(\b[a-z_]+)(?==")/ )
				.map( ( part, index ) =>
					index % 2 ? <b key={ index }>{ part }</b> : part
				) }
		</code>
	);
}

/** The options an example sets. */
const optionsIn = ( code ) =>
	[ ...code.matchAll( /\b([a-z_]+)="/g ) ].map( ( match ) => match[ 1 ] );

function Example( { shortcode, example, index, podcast } ) {
	const data = useExample( shortcode.tag, index, podcast );
	const loading = ! data && site.podcasts.length > 0;
	const code = data?.code || example.code;
	const note =
		data?.error || ( data?.missing ? shortcode.finder.none : undefined );
	return (
		<>
			<div className="podgagement-code" aria-busy={ loading }>
				<Code>{ code }</Code>
				<CopyButton
					text={ code }
					disabled={ loading }
					accessibleWhenDisabled
				>
					{ __( 'Copy shortcode', 'podgagement' ) }
				</CopyButton>
			</div>
			{ note && <p className="podgagement-code__note">{ note }</p> }
		</>
	);
}

function Options( { title, options, used } ) {
	return (
		<table className="widefat podgagement-options">
			<caption className="screen-reader-text">
				{ sprintf(
					/* translators: %s: shortcode title. */
					__( 'Options for %s', 'podgagement' ),
					title
				) }
			</caption>
			<thead>
				<tr>
					<th scope="col">{ __( 'Option', 'podgagement' ) }</th>
					<th scope="col">{ __( 'What it does', 'podgagement' ) }</th>
					<th scope="col">{ __( 'Default', 'podgagement' ) }</th>
				</tr>
			</thead>
			<tbody>
				{ options.map( ( option ) => {
					const inUse = used.includes( option.name );
					const all = option.values.join( ',' ) === option.default;
					return (
						<tr
							key={ option.name }
							className={ inUse ? 'is-used' : undefined }
						>
							<th scope="row">
								<code>{ option.name }</code>
								{ inUse && (
									<span className="screen-reader-text">
										{ __(
											'(used in this example)',
											'podgagement'
										) }
									</span>
								) }
							</th>
							<td>
								{ option.description }
								{ option.values.length > 0 && (
									<ul>
										{ option.values.map( ( value ) => (
											<li key={ value }>
												<code>{ value }</code>
											</li>
										) ) }
									</ul>
								) }
							</td>
							<td data-label={ __( 'Default:', 'podgagement' ) }>
								{ option.default !== '' && ! all && (
									<code>{ option.default }</code>
								) }
								{ option.default !== '' &&
									all &&
									__( 'All of them', 'podgagement' ) }
								{ option.default === '' && option.fallback }
							</td>
						</tr>
					);
				} ) }
			</tbody>
		</table>
	);
}

function Shortcode( { shortcode, podcast } ) {
	const { tag, title, description, finder, options, examples } = shortcode;
	const [ chosen, setChosen ] = useState( 0 );
	const used = optionsIn( examples[ chosen ].code );
	if ( podcast && options.some( ( { name } ) => name === 'podcast' ) ) {
		used.push( 'podcast' );
	}
	return (
		<section id={ tag } aria-labelledby={ `${ tag }-title` }>
			<header>
				<h2 id={ `${ tag }-title` }>{ title }</h2>
				<code>[{ tag }]</code>
			</header>
			<p>{ description }</p>
			<TabPanel
				className="podgagement-specimen"
				tabs={ examples.map( ( example, index ) => ( {
					name: String( index ),
					className: 'podgagement-choice',
					title: (
						<>
							<Picture name={ example.picture } />
							{ example.title }
						</>
					),
				} ) ) }
				onSelect={ ( name ) => setChosen( Number( name ) ) }
			>
				{ ( { name } ) => (
					<Example
						key={ name }
						shortcode={ shortcode }
						example={ examples[ name ] }
						index={ name }
						podcast={ podcast }
					/>
				) }
			</TabPanel>
			{ finder && (
				<p>
					{ finder.text }{ ' ' }
					<a href={ `admin.php?page=${ finder.page }` }>
						{ finder.link }
					</a>
				</p>
			) }
			<Options title={ title } options={ options } used={ used } />
		</section>
	);
}

/** Links to each section, marking the one being read. */
function Index() {
	const [ current, setCurrent ] = useState( site.shortcodes[ 0 ].tag );
	useEffect( () => {
		const observer = new window.IntersectionObserver(
			( entries ) =>
				entries.forEach(
					( { isIntersecting, target } ) =>
						isIntersecting && setCurrent( target.id )
				),
			// A line a third of the way down the window.
			{ rootMargin: '-33% 0px -66% 0px' }
		);
		site.shortcodes.forEach( ( { tag } ) =>
			observer.observe( document.getElementById( tag ) )
		);
		return () => observer.disconnect();
	}, [] );
	return (
		<nav
			className="podgagement-index"
			aria-label={ __( 'Shortcodes', 'podgagement' ) }
		>
			<ul>
				{ site.shortcodes.map( ( { tag, title } ) => (
					<li key={ tag }>
						<a
							href={ `#${ tag }` }
							aria-current={
								tag === current ? 'location' : undefined
							}
						>
							{ title }
						</a>
					</li>
				) ) }
			</ul>
		</nav>
	);
}

export function ShortcodesScreen() {
	const [ podcast, setPodcast ] = useState( '' );
	// The page loads before its sections exist, so links to one need a hand.
	useEffect( () => {
		const id = window.location.hash.slice( 1 );
		if ( id ) {
			document.getElementById( id )?.scrollIntoView();
		}
	}, [] );
	return (
		<div className="podgagement-shortcodes">
			<div className="podgagement-shortcodes__intro">
				<p>
					{ __(
						'Choose an example, copy it, and paste it where you want it to appear. The pictures show the general idea; on your site, reviews and buttons use your theme’s style. In the block editor, the Podgagement blocks do most of this without any code.',
						'podgagement'
					) }
				</p>
				{ ! site.podcasts.length && site.settingsUrl && (
					<p>
						<a href={ site.settingsUrl }>
							{ __( 'Set up Podgagement', 'podgagement' ) }
						</a>
					</p>
				) }
				<PodcastControl
					value={ podcast }
					onChange={ setPodcast }
					help={ __( 'Fills in the examples below.', 'podgagement' ) }
				/>
			</div>
			<Index />
			<div className="podgagement-shortcodes__list">
				{ site.shortcodes.map( ( shortcode ) => (
					<Shortcode
						key={ shortcode.tag }
						shortcode={ shortcode }
						podcast={ podcast }
					/>
				) ) }
			</div>
		</div>
	);
}
