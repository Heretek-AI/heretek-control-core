import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Badge,
	Button,
	Card,
	Drawer,
	EmptyState,
	Field,
	FilterChip,
	PageHeader,
	Select,
	TextInput,
	errorMessage,
	request,
	useConfirm,
	useToast,
} from '@emcp/ui';

const API = '/emcp-tools/v1/admin/backup';

const BACKUP_TYPES = [
	{ value: 'full', label: __( 'Full Site (DB + Files)', 'emcp-tools' ) },
	{ value: 'db', label: __( 'Database Only', 'emcp-tools' ) },
	{ value: 'files', label: __( 'Files Only', 'emcp-tools' ) },
	{ value: 'content', label: __( 'Content & Uploads', 'emcp-tools' ) },
];

/**
 * Format byte size into human-readable units.
 *
 * @param {number} bytes Byte count.
 * @return {string} Formatted size.
 */
function formatBytes( bytes ) {
	const value = Number( bytes || 0 );
	if ( value < 1024 ) {
		return `${ value } B`;
	}
	if ( value < 1024 * 1024 ) {
		return `${ ( value / 1024 ).toFixed( 1 ) } KB`;
	}
	return `${ ( value / ( 1024 * 1024 ) ).toFixed( 1 ) } MB`;
}

/**
 * Backup & Migrate screen.
 *
 * @param {Object} props      Props.
 * @param {Object} props.data Boot payload from EMCP_Tools_Admin_Backup_Data.
 */
export function BackupScreen( { data } ) {
	const [ state, setState ] = useState( data );
	const [ tab, setTab ] = useState( 'archives' );
	const [ busy, setBusy ] = useState( false );
	const [ createOpen, setCreateOpen ] = useState( false );
	const [ pairOpen, setPairOpen ] = useState( false );
	const [ pushArchive, setPushArchive ] = useState( '' );
	const [ pushTargetId, setPushTargetId ] = useState( '' );
	const [ createForm, setCreateForm ] = useState( {
		name: '',
		type: 'full',
	} );
	const [ pairForm, setPairForm ] = useState( {
		url: '',
		code: '',
		label: '',
	} );
	const toast = useToast();
	const confirm = useConfirm();

	const archives = state.archives || [];
	const targets = state.targets || [];
	const restoreLog = state.restoreLog || [];

	const createBackup = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		try {
			const res = await request( `${ API }/create`, {
				method: 'POST',
				data: createForm,
			} );
			setState( res );
			setCreateOpen( false );
			setCreateForm( { name: '', type: 'full' } );
			toast.success( __( 'Backup archive created.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const restoreBackup = async ( archive ) => {
		const filename = archive.filename || archive.name;
		const ok = await confirm( {
			title: __( 'Restore backup archive?', 'emcp-tools' ),
			message: filename,
			confirmLabel: __( 'Restore', 'emcp-tools' ),
			tone: 'danger',
		} );
		if ( ! ok ) {
			return;
		}
		setBusy( true );
		try {
			const res = await request( `${ API }/restore`, {
				method: 'POST',
				data: { filename },
			} );
			setState( res );
			toast.success( __( 'Backup restored.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const deleteArchive = async ( archive ) => {
		const filename = archive.filename || archive.name;
		const ok = await confirm( {
			title: __( 'Delete backup archive?', 'emcp-tools' ),
			message: filename,
			confirmLabel: __( 'Delete', 'emcp-tools' ),
			tone: 'danger',
		} );
		if ( ! ok ) {
			return;
		}
		setBusy( true );
		try {
			const res = await request(
				`${ API }/archive/${ encodeURIComponent( filename ) }`,
				{ method: 'DELETE' }
			);
			setState( res );
			toast.success( __( 'Archive deleted.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const pairTarget = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		try {
			const res = await request( `${ API }/targets/redeem`, {
				method: 'POST',
				data: pairForm,
			} );
			setState( res );
			setPairOpen( false );
			setPairForm( { url: '', code: '', label: '' } );
			toast.success( __( 'Remote target paired.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const deleteTarget = async ( target ) => {
		const ok = await confirm( {
			title: __( 'Remove remote target?', 'emcp-tools' ),
			message: target.label || target.url,
			confirmLabel: __( 'Remove', 'emcp-tools' ),
			tone: 'danger',
		} );
		if ( ! ok ) {
			return;
		}
		setBusy( true );
		try {
			const res = await request( `${ API }/targets/${ target.id }`, {
				method: 'DELETE',
			} );
			setState( res );
			toast.success( __( 'Remote target removed.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const openPush = ( archive ) => {
		setPushArchive( archive.filename || archive.name );
		setPushTargetId( targets[ 0 ] ? String( targets[ 0 ].id ) : '' );
	};

	const submitPush = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		try {
			const res = await request( `${ API }/push`, {
				method: 'POST',
				data: {
					target_id: Number( pushTargetId ),
					archive: pushArchive,
				},
			} );
			setState( res );
			setPushArchive( '' );
			toast.success( __( 'Archive pushed to target.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<div className="eui-screen">
			<PageHeader
				title={ __( 'Backup & Migrate', 'emcp-tools' ) }
				subtitle={ __(
					'Create site archives, restore snapshots, and push migrations to paired WordPress targets.',
					'emcp-tools'
				) }
				actions={
					<>
						<Button
							variant="secondary"
							onClick={ () => setPairOpen( true ) }
						>
							{ __( 'Pair Remote Target', 'emcp-tools' ) }
						</Button>
						<Button
							variant="primary"
							onClick={ () => setCreateOpen( true ) }
						>
							{ __( 'Create Backup', 'emcp-tools' ) }
						</Button>
					</>
				}
			/>

			<div
				className="eui-backup-actions"
				style={ { marginBlockEnd: '16px' } }
			>
				<FilterChip
					label={ __( 'Archives', 'emcp-tools' ) }
					count={ archives.length }
					active={ 'archives' === tab }
					onClick={ () => setTab( 'archives' ) }
				/>
				<FilterChip
					label={ __( 'Remote Targets', 'emcp-tools' ) }
					count={ targets.length }
					active={ 'targets' === tab }
					onClick={ () => setTab( 'targets' ) }
				/>
				<FilterChip
					label={ __( 'Restore Log', 'emcp-tools' ) }
					count={ restoreLog.length }
					active={ 'log' === tab }
					onClick={ () => setTab( 'log' ) }
				/>
			</div>

			{ 'archives' === tab ? (
				<div className="eui-backup-list">
					{ state.backupDir ? (
						<div className="eui-backup-dir">
							{ `${ __( 'Archive Directory:', 'emcp-tools' ) } ${ state.backupDir }` }
						</div>
					) : null }
					{ 0 === archives.length ? (
						<EmptyState
							title={ __(
								'No backup archives yet',
								'emcp-tools'
							) }
							body={ __(
								'Create a full, database, files, or content archive to get started.',
								'emcp-tools'
							) }
						/>
					) : (
						archives.map( ( archive ) => {
							const filename = archive.filename || archive.name;
							return (
								<Card key={ filename }>
									<div className="eui-backup-row">
										<div>
											<h2 className="eui-backup-item-title">
												{ filename }
											</h2>
											<div className="eui-backup-meta">
												{ archive.type ? (
													<Badge tone="neutral">
														{ archive.type }
													</Badge>
												) : null }
												<span>
													{ formatBytes(
														archive.size
													) }
												</span>
												{ archive.created_at ? (
													<span>
														{ archive.created_at }
													</span>
												) : null }
											</div>
										</div>
										<div className="eui-backup-actions">
											{ targets.length > 0 ? (
												<Button
													size="sm"
													variant="secondary"
													disabled={ busy }
													onClick={ () =>
														openPush( archive )
													}
												>
													{ __(
														'Push',
														'emcp-tools'
													) }
												</Button>
											) : null }
											<Button
												size="sm"
												variant="secondary"
												disabled={ busy }
												onClick={ () =>
													restoreBackup( archive )
												}
											>
												{ __(
													'Restore',
													'emcp-tools'
												) }
											</Button>
											<Button
												size="sm"
												variant="ghost"
												disabled={ busy }
												onClick={ () =>
													deleteArchive( archive )
												}
											>
												{ __( 'Delete', 'emcp-tools' ) }
											</Button>
										</div>
									</div>
								</Card>
							);
						} )
					) }
				</div>
			) : null }

			{ 'targets' === tab ? (
				<div className="eui-backup-list">
					{ 0 === targets.length ? (
						<EmptyState
							title={ __( 'No paired targets', 'emcp-tools' ) }
							body={ __(
								'Redeem a pairing code from another WordPress site to push backups directly.',
								'emcp-tools'
							) }
						/>
					) : (
						targets.map( ( target ) => (
							<Card key={ target.id }>
								<div className="eui-backup-row">
									<div>
										<h2 className="eui-backup-item-title">
											{ target.label || target.url }
										</h2>
										<div className="eui-backup-meta">
											<span>{ target.url }</span>
										</div>
									</div>
									<div className="eui-backup-actions">
										<Button
											size="sm"
											variant="ghost"
											disabled={ busy }
											onClick={ () =>
												deleteTarget( target )
											}
										>
											{ __( 'Remove', 'emcp-tools' ) }
										</Button>
									</div>
								</div>
							</Card>
						) )
					) }
				</div>
			) : null }

			{ 'log' === tab ? (
				<div className="eui-backup-list">
					{ 0 === restoreLog.length ? (
						<EmptyState
							title={ __(
								'No restore events yet',
								'emcp-tools'
							) }
							body={ __(
								'Restore operations will be logged here.',
								'emcp-tools'
							) }
						/>
					) : (
						restoreLog.map( ( entry, index ) => (
							<Card key={ entry.id || index }>
								<div className="eui-backup-row">
									<div>
										<h2 className="eui-backup-item-title">
											{ entry.archive ||
												entry.message ||
												__( 'Restore', 'emcp-tools' ) }
										</h2>
										<div className="eui-backup-meta">
											{ entry.status ? (
												<Badge tone="neutral">
													{ entry.status }
												</Badge>
											) : null }
											{ entry.timestamp ? (
												<span>{ entry.timestamp }</span>
											) : null }
										</div>
									</div>
								</div>
							</Card>
						) )
					) }
				</div>
			) : null }

			<Drawer
				open={ createOpen }
				onClose={ () => setCreateOpen( false ) }
				title={ __( 'Create Backup', 'emcp-tools' ) }
			>
				<form className="eui-backup-form" onSubmit={ createBackup }>
					<Field
						label={ __( 'Archive Name (Optional)', 'emcp-tools' ) }
					>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ createForm.name }
								onChange={ ( val ) =>
									setCreateForm( ( f ) => ( {
										...f,
										name: val,
									} ) )
								}
								placeholder="pre-deploy-snapshot"
							/>
						) }
					</Field>
					<Field label={ __( 'Backup Type', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<Select
								{ ...fieldProps }
								value={ createForm.type }
								options={ BACKUP_TYPES }
								onChange={ ( val ) =>
									setCreateForm( ( f ) => ( {
										...f,
										type: val,
									} ) )
								}
							/>
						) }
					</Field>
					<div className="eui-drawer-actions">
						<Button
							variant="secondary"
							onClick={ () => setCreateOpen( false ) }
						>
							{ __( 'Cancel', 'emcp-tools' ) }
						</Button>
						<Button
							type="submit"
							variant="primary"
							disabled={ busy }
						>
							{ __( 'Start Backup', 'emcp-tools' ) }
						</Button>
					</div>
				</form>
			</Drawer>

			<Drawer
				open={ pairOpen }
				onClose={ () => setPairOpen( false ) }
				title={ __( 'Pair Remote Target', 'emcp-tools' ) }
			>
				<form className="eui-backup-form" onSubmit={ pairTarget }>
					<Field label={ __( 'Target Site URL', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ pairForm.url }
								onChange={ ( val ) =>
									setPairForm( ( f ) => ( {
										...f,
										url: val,
									} ) )
								}
								placeholder="https://staging.example.com"
								required
							/>
						) }
					</Field>
					<Field label={ __( 'Pairing Code', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ pairForm.code }
								onChange={ ( val ) =>
									setPairForm( ( f ) => ( {
										...f,
										code: val,
									} ) )
								}
								required
							/>
						) }
					</Field>
					<Field label={ __( 'Label (Optional)', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ pairForm.label }
								onChange={ ( val ) =>
									setPairForm( ( f ) => ( {
										...f,
										label: val,
									} ) )
								}
								placeholder={ __(
									'Staging Site',
									'emcp-tools'
								) }
							/>
						) }
					</Field>
					<div className="eui-drawer-actions">
						<Button
							variant="secondary"
							onClick={ () => setPairOpen( false ) }
						>
							{ __( 'Cancel', 'emcp-tools' ) }
						</Button>
						<Button
							type="submit"
							variant="primary"
							disabled={ busy }
						>
							{ __( 'Pair Target', 'emcp-tools' ) }
						</Button>
					</div>
				</form>
			</Drawer>

			<Drawer
				open={ Boolean( pushArchive ) }
				onClose={ () => setPushArchive( '' ) }
				title={ __( 'Push Archive to Target', 'emcp-tools' ) }
			>
				<form className="eui-backup-form" onSubmit={ submitPush }>
					<Field label={ __( 'Archive', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ pushArchive }
								disabled
							/>
						) }
					</Field>
					<Field label={ __( 'Destination Target', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<Select
								{ ...fieldProps }
								value={ pushTargetId }
								options={ targets.map( ( t ) => ( {
									value: String( t.id ),
									label: t.label || t.url,
								} ) ) }
								onChange={ setPushTargetId }
							/>
						) }
					</Field>
					<div className="eui-drawer-actions">
						<Button
							variant="secondary"
							onClick={ () => setPushArchive( '' ) }
						>
							{ __( 'Cancel', 'emcp-tools' ) }
						</Button>
						<Button
							type="submit"
							variant="primary"
							disabled={ busy || ! pushTargetId }
						>
							{ __( 'Push Archive', 'emcp-tools' ) }
						</Button>
					</div>
				</form>
			</Drawer>
		</div>
	);
}
