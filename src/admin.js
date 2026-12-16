import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { site } from './shared/data';
import { ReviewsScreen } from './screens/reviews';
import { SettingsScreen } from './screens/settings';
import { ShortcodesScreen } from './screens/shortcodes';
import { WidgetsScreen } from './screens/widgets';

const screens = {
	reviews: ReviewsScreen,
	widgets: WidgetsScreen,
	shortcodes: ShortcodesScreen,
	settings: SettingsScreen,
};

/** Reviews and widgets have nothing to show until there's a podcast. */
function NotReady() {
	return (
		<Notice status="info" isDismissible={ false }>
			{ site.connected
				? __( 'Choose which podcasts this site uses.', 'podgagement' )
				: __(
						'This site isn’t connected to Podgagement yet.',
						'podgagement'
					) }{ ' ' }
			{ site.settingsUrl ? (
				<a href={ site.settingsUrl }>
					{ __( 'Open settings', 'podgagement' ) }
				</a>
			) : (
				__( 'Ask an administrator to set it up.', 'podgagement' )
			) }
		</Notice>
	);
}

const container = document.getElementById( 'podgagement-admin' );
if ( container ) {
	const Screen =
		[ 'settings', 'shortcodes' ].includes( site.screen ) ||
		site.podcasts.length
			? screens[ site.screen ]
			: NotReady;
	createRoot( container ).render( <Screen /> );
}
