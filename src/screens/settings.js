import {
	Button,
	Card,
	CardBody,
	CheckboxControl,
	ExternalLink,
	Notice,
	RadioControl,
	SelectControl,
	Spinner,
	TextControl,
	__experimentalConfirmDialog as ConfirmDialog, // eslint-disable-line @wordpress/no-unsafe-wp-apis
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api, errorText, site } from '../shared/data';
import { useDragSelect } from '../shared/drag-select';
import { PlacementsSection } from './placements';

const results = {
	connected: {
		status: 'success',
		text: __( 'This site is connected to Podgagement.', 'podgagement' ),
	},
	cancelled: {
		status: 'info',
		text: __( 'You cancelled connecting. Nothing changed.', 'podgagement' ),
	},
	expired: {
		status: 'error',
		text: __(
			'That connection attempt expired. Please try again.',
			'podgagement'
		),
	},
	failed: {
		status: 'error',
		text: __(
			'Podgagement couldn’t finish connecting this site. Please try again.',
			'podgagement'
		),
	},
	unavailable: {
		status: 'error',
		text: __(
			'Podgagement didn’t answer. Try again in a few minutes, or paste an API key.',
			'podgagement'
		),
	},
};

export function Section( { title, description, children } ) {
	return (
		<Card>
			<CardBody>
				<div className="podgagement-stack">
					<div>
						<h2>{ title }</h2>
						{ description && <p>{ description }</p> }
					</div>
					{ children }
				</div>
			</CardBody>
		</Card>
	);
}

function KeyForm( { onSave, busy } ) {
	const [ key, setKey ] = useState( '' );
	return (
		<form
			className="podgagement-stack"
			onSubmit={ ( event ) => {
				event.preventDefault();
				onSave( key );
			} }
		>
			<p>
				{ __(
					'Create a key in Podgagement with read-only access, then paste it here.',
					'podgagement'
				) }{ ' ' }
				<ExternalLink href={ `${ site.appUrl }/account/api` }>
					{ __( 'Create an API key', 'podgagement' ) }
				</ExternalLink>
			</p>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'API key', 'podgagement' ) }
				type="password"
				autoComplete="off"
				placeholder="pgk_…"
				value={ key }
				onChange={ setKey }
			/>
			<div>
				<Button
					__next40pxDefaultSize
					variant="primary"
					type="submit"
					isBusy={ busy }
					disabled={ busy || ! key.trim() }
					accessibleWhenDisabled
				>
					{ __( 'Connect', 'podgagement' ) }
				</Button>
			</div>
		</form>
	);
}

function ConnectionSection( { state, busy, run } ) {
	const { connected, connection, connectUrl } = state;
	// The other way in, when Podgagement couldn't be reached for the first.
	const [ pasting, setPasting ] = useState(
		! connected && site.result === 'unavailable'
	);
	const [ confirming, setConfirming ] = useState( false );
	const connect = ( key ) =>
		run(
			() => api( '/connection', {}, { method: 'POST', data: { key } } ),
			__( 'Connected.', 'podgagement' )
		).then( ( ok ) => ok && setPasting( false ) );

	if ( connected && ! pasting ) {
		return (
			<Section title={ __( 'Connection', 'podgagement' ) }>
				{ connection.invalid && (
					<Notice status="error" isDismissible={ false }>
						{ __(
							'Podgagement no longer accepts this site’s connection, so your reviews and ratings have stopped updating. Connect again to fix it.',
							'podgagement'
						) }
					</Notice>
				) }
				{ connection.canWrite && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'This key can change things in your Podgagement account, but this plugin only needs to read. A read-only key is safer.',
							'podgagement'
						) }
					</Notice>
				) }
				{ ! connection.invalid && (
					<p>
						{ connection.account
							? sprintf(
									/* translators: %s: person's name. */
									__( 'Connected as %s.', 'podgagement' ),
									connection.account
								)
							: __( 'Connected.', 'podgagement' ) }{ ' ' }
						{ connection.hint && <code>{ connection.hint }</code> }
					</p>
				) }
				{ connection.source === 'constant' ? (
					<p>
						{ __(
							'The key is set by PODGAGEMENT_API_KEY in wp-config.php.',
							'podgagement'
						) }
					</p>
				) : (
					<div className="podgagement-actions">
						{ connectUrl && (
							<Button
								__next40pxDefaultSize
								variant={
									connection.invalid ? 'primary' : 'secondary'
								}
								href={ connectUrl }
							>
								{ connection.invalid
									? __( 'Connect again', 'podgagement' )
									: __(
											'Change account or podcasts',
											'podgagement'
										) }
							</Button>
						) }
						<Button
							__next40pxDefaultSize
							variant={ connectUrl ? 'tertiary' : 'secondary' }
							onClick={ () => setPasting( true ) }
						>
							{ __( 'Paste a different key', 'podgagement' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							isDestructive
							disabled={ busy }
							onClick={ () => setConfirming( true ) }
						>
							{ __( 'Disconnect', 'podgagement' ) }
						</Button>
					</div>
				) }
				<ConfirmDialog
					isOpen={ confirming }
					confirmButtonText={ __( 'Disconnect', 'podgagement' ) }
					onCancel={ () => setConfirming( false ) }
					onConfirm={ () => {
						setConfirming( false );
						run(
							() =>
								api( '/connection', {}, { method: 'DELETE' } ),
							__( 'Disconnected.', 'podgagement' )
						);
					} }
				>
					{ __(
						'Reviews, ratings, and buttons from this plugin will disappear from your site. Podgagement widgets you’ve already placed keep working.',
						'podgagement'
					) }
				</ConfirmDialog>
			</Section>
		);
	}

	return (
		<Section title={ __( 'Connect to Podgagement', 'podgagement' ) }>
			{ connection.unreadable && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The saved connection can’t be read anymore, which happens when a site is moved or its security keys change. Connect again to fix it.',
						'podgagement'
					) }
				</Notice>
			) }
			{ connectUrl && ! pasting ? (
				<>
					<p>
						{ __(
							'This tells Podgagement your site’s name and address. You’ll sign in there, choose which podcasts this site can show, and come right back.',
							'podgagement'
						) }
					</p>
					<div className="podgagement-actions">
						<Button
							__next40pxDefaultSize
							variant="primary"
							href={ connectUrl }
						>
							{ __( 'Connect to Podgagement', 'podgagement' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => setPasting( true ) }
						>
							{ __( 'Paste an API key instead', 'podgagement' ) }
						</Button>
					</div>
				</>
			) : (
				<>
					<KeyForm onSave={ connect } busy={ busy } />
					{ pasting && (
						<div>
							<Button
								variant="link"
								onClick={ () => setPasting( false ) }
							>
								{ __( 'Cancel', 'podgagement' ) }
							</Button>
						</div>
					) }
				</>
			) }
		</Section>
	);
}

/**
 * The chosen podcasts, shown right away and saved in the background. Changes
 * made during a save are saved together after it.
 */
function useChosenPodcasts( settings, save ) {
	const [ draft, setDraft ] = useState( null );
	const waiting = useRef( null );
	const saving = useRef( false );
	// Comes back if its podcast is turned off and on again.
	const favorite = useRef( settings.default_podcast );

	const choose = async ( podcasts ) => {
		favorite.current = favorite.current || settings.default_podcast;
		setDraft( podcasts );
		waiting.current = podcasts;
		if ( saving.current ) {
			return;
		}
		saving.current = true;
		while ( waiting.current ) {
			const next = waiting.current;
			waiting.current = null;
			const saved = await save( {
				podcasts: next,
				...( next.includes( favorite.current ) && {
					default_podcast: favorite.current,
				} ),
			} );
			if ( ! saved ) {
				waiting.current = null;
			}
		}
		saving.current = false;
		setDraft( null );
	};
	const setDefault = ( id ) => {
		favorite.current = id;
		save( { default_podcast: id } );
	};
	return {
		chosen: draft || settings.podcasts,
		saving: !! draft,
		choose,
		setDefault,
	};
}

function PodcastsSection( { state, busy, save, run } ) {
	const { podcasts, settings } = state;
	const ids = podcasts.map( ( { id } ) => id );
	const { chosen, saving, choose, setDefault } = useChosenPodcasts(
		settings,
		save
	);
	const locked = busy && ! saving;
	const { selected, listProps } = useDragSelect( {
		ids,
		selected: chosen,
		disabled: locked,
		onChange: choose,
	} );
	const count = ids.filter( ( id ) => selected.includes( id ) ).length;
	return (
		<Section
			title={ __( 'Podcasts', 'podgagement' ) }
			description={ __(
				'Choose the podcasts this site can show. Anyone who can write posts here can use their reviews and widgets.',
				'podgagement'
			) }
		>
			{ state.error && (
				<Notice status="error" isDismissible={ false }>
					{ state.error }
				</Notice>
			) }
			{ ! state.error && ! podcasts.length && (
				<p>
					{ __(
						'This account has no podcasts yet. Add one in Podgagement, then refresh.',
						'podgagement'
					) }
				</p>
			) }
			{ podcasts.length > 1 && (
				<div className="podgagement-actions">
					<Button
						variant="secondary"
						size="compact"
						disabled={ locked || count === ids.length }
						accessibleWhenDisabled
						onClick={ () =>
							choose( [ ...new Set( [ ...chosen, ...ids ] ) ] )
						}
					>
						{ __( 'Select all', 'podgagement' ) }
					</Button>
					<Button
						variant="secondary"
						size="compact"
						disabled={ locked || ! selected.length }
						accessibleWhenDisabled
						onClick={ () => choose( [] ) }
					>
						{ __( 'Select none', 'podgagement' ) }
					</Button>
					<span className="podgagement-count">
						{ sprintf(
							/* translators: 1: selected podcasts, 2: all podcasts. */
							__(
								'%1$d of %2$d selected. Drag across podcasts to change several at once.',
								'podgagement'
							),
							count,
							ids.length
						) }
					</span>
				</div>
			) }
			<ul className="podgagement-podcasts" { ...listProps }>
				{ podcasts.map( ( podcast ) => (
					<li key={ podcast.id }>
						{ podcast.artwork ? (
							<img
								src={ podcast.artwork }
								alt=""
								width="48"
								height="48"
								loading="lazy"
								draggable={ false }
							/>
						) : (
							<span className="podgagement-podcasts__blank" />
						) }
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ podcast.title }
							help={
								podcast.status === 'inactive'
									? __(
											'Inactive in Podgagement, so its widgets don’t show.',
											'podgagement'
										)
									: undefined
							}
							checked={ selected.includes( podcast.id ) }
							disabled={ locked }
							onChange={ ( on ) =>
								choose(
									on
										? [ ...chosen, podcast.id ]
										: chosen.filter(
												( id ) => id !== podcast.id
											)
								)
							}
						/>
					</li>
				) ) }
			</ul>
			{ chosen.length > 1 && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Default podcast', 'podgagement' ) }
					help={ __(
						'Used by blocks and shortcodes that don’t name a podcast.',
						'podgagement'
					) }
					value={ settings.default_podcast }
					disabled={ busy }
					onChange={ setDefault }
					options={ podcasts
						.filter( ( { id } ) => chosen.includes( id ) )
						.map( ( { id, title } ) => ( {
							value: id,
							label: title,
						} ) ) }
				/>
			) }
			<div className="podgagement-actions">
				<Button
					__next40pxDefaultSize
					variant="secondary"
					disabled={ busy }
					onClick={ () =>
						run(
							() =>
								api( '/refresh', {}, { method: 'POST' } ).then(
									() => api( '/settings' )
								),
							__(
								'Everything was refreshed from Podgagement.',
								'podgagement'
							)
						)
					}
				>
					{ __( 'Refresh from Podgagement', 'podgagement' ) }
				</Button>
				<span className="podgagement-review-row__meta">
					{ __(
						'Reviews and ratings also refresh on their own every hour.',
						'podgagement'
					) }
				</span>
			</div>
		</Section>
	);
}

export function SettingsScreen() {
	const [ state, setState ] = useState();
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( results[ site.result ] );

	/** Runs a change, shows how it went, and keeps the newest settings. */
	const run = async ( action, success ) => {
		setBusy( true );
		try {
			setState( await action() );
			setNotice( { status: 'success', text: success } );
			return true;
		} catch ( error ) {
			setNotice( { status: 'error', text: errorText( error ) } );
			// The message is at the top, and what was clicked may be far below.
			window.scrollTo( { top: 0, behavior: 'smooth' } );
			return false;
		} finally {
			setBusy( false );
		}
	};
	const save = ( data ) =>
		run(
			() => api( '/settings', {}, { method: 'POST', data } ),
			__( 'Saved.', 'podgagement' )
		);

	useEffect( () => {
		api( '/settings' ).then( setState, ( error ) =>
			setNotice( { status: 'error', text: errorText( error ) } )
		);
	}, [] );

	return (
		<div className="podgagement-stack podgagement-settings">
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			{ ! state && ! notice && <Spinner /> }
			{ state && (
				<>
					<ConnectionSection
						state={ state }
						busy={ busy }
						run={ run }
					/>
					{ state.connected && (
						<PodcastsSection
							state={ state }
							busy={ busy }
							save={ save }
							run={ run }
						/>
					) }
					{ state.connected && state.settings.podcasts.length > 0 && (
						<PlacementsSection
							state={ state }
							busy={ busy }
							save={ save }
						/>
					) }
					{ state.connected && (
						<Section title={ __( 'Widget script', 'podgagement' ) }>
							<RadioControl
								label={ __(
									'Where to load it',
									'podgagement'
								) }
								selected={ state.settings.load }
								onChange={ ( load ) => save( { load } ) }
								options={ [
									{
										value: 'everywhere',
										label: __(
											'On every page',
											'podgagement'
										),
										description: __(
											'Code you paste from Podgagement works anywhere, and links to your Love and Feedback pages can open in a popup.',
											'podgagement'
										),
									},
									{
										value: 'needed',
										label: __(
											'Only where this plugin adds a widget',
											'podgagement'
										),
										description: __(
											'Other pages don’t contact Podgagement. Code you paste yourself won’t work unless you add the script too.',
											'podgagement'
										),
									},
								] }
							/>
						</Section>
					) }
				</>
			) }
		</div>
	);
}
