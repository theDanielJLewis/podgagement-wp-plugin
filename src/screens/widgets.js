import {
	Button,
	Card,
	CardBody,
	ExternalLink,
	Notice,
	Spinner,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { PodcastControl } from '../shared/controls';
import { CopyButton } from '../shared/copy';
import {
	api,
	errorText,
	site,
	useApi,
	widgetEditorUrl,
	widgetKind,
	widgetName,
} from '../shared/data';
import { Picture } from '../shared/pictures';
import { WidgetPreview } from '../shared/widget-preview';

function WidgetCard( { widget } ) {
	const [ open, setOpen ] = useState( false );
	return (
		<Card size="small">
			<CardBody>
				<div className="podgagement-widget-row">
					<Picture name={ widget.picture } />
					<div className="podgagement-widget-row__text">
						<h2>{ widgetName( widget ) }</h2>
						<p className="podgagement-review-row__meta">
							{ widgetKind( widget ) }
						</p>
						{ widget.description && <p>{ widget.description }</p> }
					</div>
					<div className="podgagement-actions">
						<CopyButton text={ widget.shortcode } variant="primary">
							{ __( 'Copy shortcode', 'podgagement' ) }
						</CopyButton>
						<CopyButton text={ widget.embed }>
							{ __( 'Copy HTML', 'podgagement' ) }
						</CopyButton>
						<Button
							variant="secondary"
							size="compact"
							aria-expanded={ open }
							onClick={ () => setOpen( ! open ) }
						>
							{ open
								? __( 'Hide preview', 'podgagement' )
								: __( 'Preview', 'podgagement' ) }
						</Button>
						<ExternalLink
							href={ widgetEditorUrl(
								widget.podcast,
								widget.id
							) }
						>
							{ __( 'Edit', 'podgagement' ) }
						</ExternalLink>
					</div>
				</div>
				{ open && <WidgetPreview widget={ widget } /> }
			</CardBody>
		</Card>
	);
}

export function WidgetsScreen() {
	const [ podcast, setPodcast ] = useState( site.defaultPodcast );
	const [ { loading, data: widgets, error }, setState ] = useApi(
		'/widgets',
		{ podcast }
	);
	const reload = () => {
		setState( { loading: true } );
		api( '/widgets', { podcast, fresh: true } ).then(
			( data ) => setState( { loading: false, data } ),
			( problem ) => setState( { loading: false, error: problem } )
		);
	};
	return (
		<div className="podgagement-stack">
			<p className="podgagement-intro">
				{ __(
					'These are the widgets you made in Podgagement. Add them with the “Podgagement widget” block, the sidebar widget, or a shortcode. To put one on many pages at once, use automatic placement in Settings.',
					'podgagement'
				) }
			</p>
			<div className="podgagement-filters">
				<PodcastControl
					value={ podcast }
					onChange={ setPodcast }
					allowDefault={ false }
				/>
			</div>
			<div className="podgagement-actions">
				<Button
					__next40pxDefaultSize
					variant="secondary"
					href={ widgetEditorUrl( podcast ) }
					target="_blank"
				>
					{ __( 'Create a widget in Podgagement', 'podgagement' ) }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					onClick={ reload }
					disabled={ loading }
				>
					{ __( 'Refresh list', 'podgagement' ) }
				</Button>
			</div>
			{ loading && <Spinner /> }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ errorText( error ) }
				</Notice>
			) }
			{ widgets?.map( ( widget ) => (
				<WidgetCard key={ widget.id } widget={ widget } />
			) ) }
			{ widgets?.length === 0 && (
				<p>
					{ __( 'This podcast has no widgets yet.', 'podgagement' ) }
				</p>
			) }
		</div>
	);
}
