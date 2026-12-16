import { BaseControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { site, widgetKind, widgetName } from './data';

/**
 * A drawing of a kind of widget or shortcode. The name next to it says the same
 * thing, so screen readers skip it.
 *
 * @param {Object} props
 * @param {string} props.name File name in assets/images/previews, without ".svg".
 */
export function Picture( { name } ) {
	return (
		<img
			className="podgagement-picture"
			src={ `${ site.picturesUrl }${ name }.svg` }
			alt=""
			width="288"
			height="192"
		/>
	);
}

/**
 * Chooses a saved widget by its picture and name.
 *
 * @param {Object}   props
 * @param {Object[]} props.widgets  Saved widgets.
 * @param {string}   props.value    ID of the chosen one.
 * @param {Function} props.onChange Called with the new ID.
 */
export function WidgetPicker( { widgets, value, onChange } ) {
	const label = __( 'Choose a widget', 'podgagement' );
	return (
		<div
			className="podgagement-widget-picker"
			role="group"
			aria-label={ label }
		>
			<BaseControl.VisualLabel
				className="podgagement-widget-picker__label"
				aria-hidden="true"
			>
				{ label }
			</BaseControl.VisualLabel>
			<div className="podgagement-widget-picker__choices">
				{ widgets.map( ( widget ) => (
					<button
						key={ widget.id }
						type="button"
						className="podgagement-choice"
						aria-pressed={ widget.id === value }
						onClick={ () => onChange( widget.id ) }
					>
						<Picture name={ widget.picture } />
						<span className="podgagement-choice__name">
							{ widgetName( widget ) }
						</span>
						{ widgetKind( widget ) !== widgetName( widget ) && (
							<span className="podgagement-choice__kind">
								{ widgetKind( widget ) }
							</span>
						) }
					</button>
				) ) }
			</div>
		</div>
	);
}
