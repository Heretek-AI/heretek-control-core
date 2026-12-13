import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Badge,
	Button,
	Card,
	Checkbox,
	EmptyState,
	Field,
	PageHeader,
	TextInput,
	errorMessage,
	request,
	useToast,
} from '@emcp/ui';

const API = '/emcp-tools/v1/admin/sandbox/export';

/**
 * Sandbox Export as Plugin screen (`widgets:export`).
 *
 * @param {Object} props      Props.
 * @param {Object} props.data Boot payload from EMCP_Tools_Admin_Sandbox_Export_Data.
 */
export function SandboxExportScreen( { data } ) {
	const items = data.items || [];
	const [ selectedIds, setSelectedIds ] = useState( () =>
		items.filter( ( i ) => i.active ).map( ( i ) => i.id )
	);
	const [ name, setName ] = useState(
		data.defaultName || 'Exported Sandbox Suite'
	);
	const [ slug, setSlug ] = useState(
		data.defaultSlug || 'emcp-exported-sandbox'
	);
	const [ includeSecrets, setIncludeSecrets ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ exported, setExported ] = useState( null );
	const toast = useToast();

	const toggleItem = ( id, checked ) => {
		setSelectedIds( ( prev ) =>
			checked
				? Array.from( new Set( [ ...prev, id ] ) )
				: prev.filter( ( x ) => x !== id )
		);
	};

	const buildZip = async ( event ) => {
		event.preventDefault();
		setExported( null );
		setBusy( true );
		try {
			const res = await request( API, {
				method: 'POST',
				data: {
					name,
					slug,
					itemIds: selectedIds,
					includeSecrets,
				},
			} );
			setExported( res );
			toast.success( __( 'Plugin ZIP generated.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<div className="eui-screen">
			<PageHeader
				title={ __( 'Export as Plugin', 'emcp-tools' ) }
				description={ __(
					'Package active sandbox widgets, blocks, and PHP snippets into a standalone WordPress plugin ZIP.',
					'emcp-tools'
				) }
			/>

			<div className="eui-export-layout">
				<Card>
					<h2 className="eui-export-section-title">
						{ __( 'Sandbox Artifacts', 'emcp-tools' ) }
					</h2>
					{ 0 === items.length ? (
						<EmptyState
							title={ __(
								'No sandbox items found',
								'emcp-tools'
							) }
						>
							{ __(
								'Create widgets, blocks, or PHP snippets in the Sandbox first.',
								'emcp-tools'
							) }
						</EmptyState>
					) : (
						<div className="eui-export-items">
							{ items.map( ( item ) => (
								<div key={ item.id } className="eui-export-row">
									<Checkbox
										label={ item.title || item.slug }
										checked={ selectedIds.includes(
											item.id
										) }
										onChange={ ( checked ) =>
											toggleItem( item.id, checked )
										}
									/>
									<Badge tone="neutral">{ item.kind }</Badge>
								</div>
							) ) }
						</div>
					) }
				</Card>

				<Card>
					<h2 className="eui-export-section-title">
						{ __( 'Package Settings', 'emcp-tools' ) }
					</h2>
					<form className="eui-export-form" onSubmit={ buildZip }>
						<Field label={ __( 'Plugin Name', 'emcp-tools' ) }>
							{ ( fieldProps ) => (
								<TextInput
									{ ...fieldProps }
									value={ name }
									onChange={ ( event ) =>
										setName( event.target.value )
									}
									required
								/>
							) }
						</Field>
						<Field label={ __( 'Plugin Slug', 'emcp-tools' ) }>
							{ ( fieldProps ) => (
								<TextInput
									{ ...fieldProps }
									value={ slug }
									onChange={ ( event ) =>
										setSlug( event.target.value )
									}
									required
								/>
							) }
						</Field>
						<Checkbox
							label={ __(
								'Include raw API keys (not recommended)',
								'emcp-tools'
							) }
							checked={ includeSecrets }
							onChange={ setIncludeSecrets }
						/>
						<Button
							type="submit"
							variant="primary"
							disabled={
								busy ||
								false === data.zipAvailable ||
								0 === selectedIds.length
							}
						>
							{ __( 'Build Plugin ZIP', 'emcp-tools' ) }
						</Button>
					</form>

					{ exported && exported.downloadUrl ? (
						<div className="eui-export-result">
							<div>{ exported.filename }</div>
							<a
								className="eui-btn eui-btn--secondary eui-btn--sm"
								href={ exported.downloadUrl }
							>
								{ __( 'Download ZIP', 'emcp-tools' ) }
							</a>
						</div>
					) : null }
				</Card>
			</div>
		</div>
	);
}
