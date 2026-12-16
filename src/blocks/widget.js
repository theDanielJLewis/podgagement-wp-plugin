import { registerBlockType } from '@wordpress/blocks';
import {
	BlockControls,
	InspectorControls,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Button,
	ExternalLink,
	Notice,
	PanelBody,
	Placeholder,
	Spinner,
	ToolbarButton,
	ToolbarGroup,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import metadata from '../../blocks/widget/block.json';
import { PodcastControl } from '../shared/controls';
import { api, errorText, site, useApi, widgetEditorUrl } from '../shared/data';
import { icon } from '../shared/icon';
import { WidgetPicker } from '../shared/pictures';
import { WidgetPreview } from '../shared/widget-preview';
import { withConnection } from './common';

function Edit( { attributes, setAttributes } ) {
	const { podcastId, widgetId } = attributes;
	const podcast = podcastId || site.defaultPodcast;
	const [ { loading, data: widgets, error }, setState ] = useApi(
		'/widgets',
		{ podcast }
	);
	const [ choosing, setChoosing ] = useState( false );
	const blockProps = useBlockProps();
	const widget = widgets?.find( ( { id } ) => id === widgetId );

	const reload = () => {
		setState( { loading: true } );
		api( '/widgets', { podcast, fresh: true } ).then(
			( data ) => setState( { loading: false, data } ),
			( problem ) => setState( { loading: false, error: problem } )
		);
	};

	const choose = ( id ) => {
		const chosen = widgets.find( ( item ) => item.id === id );
		if ( ! chosen ) {
			return;
		}
		// Enough to show the widget without asking the API on each visit.
		setAttributes( {
			podcastId: chosen.podcast,
			widgetId: chosen.id,
			widgetType: chosen.type,
			mode: chosen.mode,
			label: chosen.label,
			title: chosen.title,
		} );
		setChoosing( false );
	};

	const picker = (
		<>
			<PodcastControl
				value={ podcast }
				allowDefault={ false }
				onChange={ ( id ) => setAttributes( { podcastId: id } ) }
			/>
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
					onChange={ choose }
				/>
			) }
			{ widgets?.length === 0 && (
				<p>
					{ __(
						'This podcast has no widgets yet. Make one in Podgagement, then refresh this list.',
						'podgagement'
					) }
				</p>
			) }
			<div className="podgagement-actions">
				<ExternalLink href={ widgetEditorUrl( podcast ) }>
					{ __( 'Create a widget', 'podgagement' ) }
				</ExternalLink>
				<Button variant="link" onClick={ reload } disabled={ loading }>
					{ __( 'Refresh list', 'podgagement' ) }
				</Button>
			</div>
		</>
	);

	if ( ! widgetId || choosing ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon={ icon }
					label={ metadata.title }
					isColumnLayout
					instructions={ __(
						'Choose a widget you made in Podgagement.',
						'podgagement'
					) }
				>
					{ picker }
				</Placeholder>
			</div>
		);
	}

	return (
		<div { ...blockProps }>
			<BlockControls>
				<ToolbarGroup>
					<ToolbarButton onClick={ () => setChoosing( true ) }>
						{ __( 'Replace', 'podgagement' ) }
					</ToolbarButton>
				</ToolbarGroup>
			</BlockControls>
			<InspectorControls>
				<PanelBody title={ __( 'Widget', 'podgagement' ) }>
					<div className="podgagement-stack">{ picker }</div>
				</PanelBody>
				<PanelBody>
					<p>
						{ __(
							'Colors, text, and what the widget shows are set in Podgagement. Changes there appear on your site right away.',
							'podgagement'
						) }
					</p>
					<ExternalLink href={ widgetEditorUrl( podcast, widgetId ) }>
						{ __( 'Edit this widget', 'podgagement' ) }
					</ExternalLink>
				</PanelBody>
			</InspectorControls>
			{ loading && <Spinner /> }
			{ error && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The preview can’t load right now, but the widget still works on your site.',
						'podgagement'
					) }
				</Notice>
			) }
			{ widget && <WidgetPreview widget={ widget } /> }
			{ widgets && ! widget && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'This widget was deleted in Podgagement, so visitors don’t see it. Choose another one.',
						'podgagement'
					) }
				</Notice>
			) }
		</div>
	);
}

registerBlockType( metadata, {
	icon,
	edit: withConnection( metadata.title, Edit, 'widget' ),
	// Shows the widget's name in the list view.
	__experimentalLabel: ( { title } ) => title || metadata.title,
} );
