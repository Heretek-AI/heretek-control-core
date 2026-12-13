import { __ } from '@wordpress/i18n';
import { Card, Icon, PageHeader } from '@emcp/ui';

/**
 * Locked-Pro screen (spec 8.25): what the feature does.
 *
 * @param {Object} props      Props.
 * @param {Object} props.data Feature card from EMCP_Tools_Admin_Locked::feature().
 */
export function LockedScreen( { data } ) {
	return (
		<>
			<PageHeader
				title={ data.title }
				tier="pro"
				description={ data.description }
			/>
			<Card title={ __( 'Included features', 'emcp-tools' ) }>
				<ul className="eui-locked__list">
					{ ( data.bullets || [] ).map( ( b ) => (
						<li key={ b } className="eui-locked__item">
							<Icon name="check" />
							<span>{ b }</span>
						</li>
					) ) }
				</ul>
			</Card>
		</>
	);
}
