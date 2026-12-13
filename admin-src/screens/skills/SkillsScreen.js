import { useMemo, useState } from '@wordpress/element';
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
	SearchInput,
	Textarea,
	TextInput,
	errorMessage,
	request,
	useConfirm,
	useToast,
} from '@emcp/ui';

const API = '/emcp-tools/v1/admin/skills';

const EMPTY_FORM = {
	slug: '',
	name: '',
	description: '',
	content: '',
};

/**
 * Agent Skills screen (Bundled & Custom Skills).
 *
 * @param {Object} props      Props.
 * @param {Object} props.data Boot payload from EMCP_Tools_Admin_Skills_Data.
 */
export function SkillsScreen( { data } ) {
	const [ state, setState ] = useState( data );
	const [ tab, setTab ] = useState( data.initialTab || 'bundled' );
	const [ search, setSearch ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ previewSkill, setPreviewSkill ] = useState( null );
	const [ editorOpen, setEditorOpen ] = useState( false );
	const [ editingSlug, setEditingSlug ] = useState( '' );
	const [ form, setForm ] = useState( EMPTY_FORM );
	const toast = useToast();
	const confirm = useConfirm();

	const bundled = useMemo( () => state.bundled || [], [ state.bundled ] );
	const custom = useMemo( () => state.custom || [], [ state.custom ] );

	const filtered = useMemo( () => {
		const list = 'custom' === tab ? custom : bundled;
		const q = search.trim().toLowerCase();
		if ( ! q ) {
			return list;
		}
		return list.filter(
			( skill ) =>
				( skill.name || '' ).toLowerCase().includes( q ) ||
				( skill.slug || '' ).toLowerCase().includes( q ) ||
				( skill.description || '' ).toLowerCase().includes( q )
		);
	}, [ tab, bundled, custom, search ] );

	const openPreview = async ( skill ) => {
		if ( skill.content ) {
			setPreviewSkill( skill );
			return;
		}
		setBusy( true );
		try {
			const res = await request(
				`${ API }/view/${ encodeURIComponent( skill.slug ) }`
			);
			setPreviewSkill( res );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const openCreate = () => {
		setEditingSlug( '' );
		setForm( EMPTY_FORM );
		setEditorOpen( true );
	};

	const openEdit = ( skill ) => {
		setEditingSlug( skill.slug );
		setForm( {
			slug: skill.slug || '',
			name: skill.name || '',
			description: skill.description || '',
			content: skill.content || '',
		} );
		setEditorOpen( true );
	};

	const saveCustom = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		try {
			const res = await request( `${ API }/custom`, {
				method: 'POST',
				data: form,
			} );
			setState( res );
			setEditorOpen( false );
			setTab( 'custom' );
			toast.success( __( 'Custom skill saved.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const deleteCustom = async ( skill ) => {
		const ok = await confirm( {
			title: __( 'Delete custom skill?', 'emcp-tools' ),
			message: skill.name || skill.slug,
			confirmLabel: __( 'Delete', 'emcp-tools' ),
			tone: 'danger',
		} );
		if ( ! ok ) {
			return;
		}
		setBusy( true );
		try {
			const res = await request(
				`${ API }/custom/${ encodeURIComponent( skill.slug ) }`,
				{ method: 'DELETE' }
			);
			setState( res );
			toast.success( __( 'Custom skill deleted.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<div className="eui-screen">
			<PageHeader
				title={ __( 'Agent Skills', 'emcp-tools' ) }
				subtitle={ __(
					'Browse bundled MCP workflow skills and manage custom site-specific skills.',
					'emcp-tools'
				) }
				actions={
					<>
						{ state.downloadUrl ? (
							<a
								className="eui-btn eui-btn-secondary"
								href={ state.downloadUrl }
							>
								{ __( 'Download ZIP', 'emcp-tools' ) }
							</a>
						) : null }
						<Button variant="primary" onClick={ openCreate }>
							{ __( 'New Custom Skill', 'emcp-tools' ) }
						</Button>
					</>
				}
			/>

			<div className="eui-skills-toolbar">
				<div className="eui-skills-tabs">
					<FilterChip
						label={ __( 'Bundled', 'emcp-tools' ) }
						count={ bundled.length }
						active={ 'bundled' === tab }
						onClick={ () => setTab( 'bundled' ) }
					/>
					<FilterChip
						label={ __( 'Custom', 'emcp-tools' ) }
						count={ custom.length }
						active={ 'custom' === tab }
						onClick={ () => setTab( 'custom' ) }
					/>
				</div>
				<SearchInput
					label={ __( 'Filter skills', 'emcp-tools' ) }
					value={ search }
					onChange={ setSearch }
					placeholder={ __( 'Filter skills…', 'emcp-tools' ) }
				/>
			</div>

			{ 0 === filtered.length ? (
				<EmptyState
					title={
						'custom' === tab
							? __( 'No custom skills yet', 'emcp-tools' )
							: __( 'No matching skills', 'emcp-tools' )
					}
					body={
						'custom' === tab
							? __(
									'Create a custom skill to expose site-specific instructions to connected AI clients.',
									'emcp-tools'
								)
							: __(
									'Try a different search query.',
									'emcp-tools'
								)
					}
				/>
			) : (
				<div className="eui-skills-grid">
					{ filtered.map( ( skill ) => (
						<Card key={ skill.slug } className="eui-skill-card">
							<div>
								<div className="eui-skill-head">
									<div>
										<h2 className="eui-skill-title">
											{ skill.name || skill.slug }
										</h2>
										<div className="eui-skill-slug">
											{ skill.slug }
										</div>
									</div>
									<Badge
										tone={
											'custom' === tab
												? 'accent'
												: 'neutral'
										}
									>
										{ 'custom' === tab
											? __( 'Custom', 'emcp-tools' )
											: __( 'Bundled', 'emcp-tools' ) }
									</Badge>
								</div>
								{ skill.description ? (
									<p className="eui-skill-desc">
										{ skill.description }
									</p>
								) : null }
							</div>

							<div className="eui-skill-actions">
								<Button
									size="sm"
									variant="secondary"
									disabled={ busy }
									onClick={ () => openPreview( skill ) }
								>
									{ __( 'Preview', 'emcp-tools' ) }
								</Button>
								{ 'custom' === tab ? (
									<>
										<Button
											size="sm"
											variant="secondary"
											disabled={ busy }
											onClick={ () => openEdit( skill ) }
										>
											{ __( 'Edit', 'emcp-tools' ) }
										</Button>
										<Button
											size="sm"
											variant="ghost"
											disabled={ busy }
											onClick={ () =>
												deleteCustom( skill )
											}
										>
											{ __( 'Delete', 'emcp-tools' ) }
										</Button>
									</>
								) : null }
							</div>
						</Card>
					) ) }
				</div>
			) }

			<Drawer
				open={ Boolean( previewSkill ) }
				onClose={ () => setPreviewSkill( null ) }
				title={
					previewSkill
						? previewSkill.name || previewSkill.slug
						: __( 'Skill Preview', 'emcp-tools' )
				}
			>
				{ previewSkill ? (
					<div className="eui-skill-form">
						{ previewSkill.description ? (
							<p className="eui-skill-desc">
								{ previewSkill.description }
							</p>
						) : null }
						<pre className="eui-skill-preview">
							{ previewSkill.content || '' }
						</pre>
					</div>
				) : null }
			</Drawer>

			<Drawer
				open={ editorOpen }
				onClose={ () => setEditorOpen( false ) }
				title={
					editingSlug
						? __( 'Edit Custom Skill', 'emcp-tools' )
						: __( 'New Custom Skill', 'emcp-tools' )
				}
			>
				<form className="eui-skill-form" onSubmit={ saveCustom }>
					<Field label={ __( 'Slug', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ form.slug }
								disabled={ Boolean( editingSlug ) }
								onChange={ ( val ) =>
									setForm( ( f ) => ( { ...f, slug: val } ) )
								}
								placeholder="site-brand-guide"
								required
							/>
						) }
					</Field>
					<Field label={ __( 'Name', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ form.name }
								onChange={ ( val ) =>
									setForm( ( f ) => ( { ...f, name: val } ) )
								}
								placeholder={ __(
									'Site Brand Guide',
									'emcp-tools'
								) }
								required
							/>
						) }
					</Field>
					<Field label={ __( 'Description', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ form.description }
								onChange={ ( val ) =>
									setForm( ( f ) => ( {
										...f,
										description: val,
									} ) )
								}
								placeholder={ __(
									'Short summary of when to use this skill',
									'emcp-tools'
								) }
							/>
						) }
					</Field>
					<Field
						label={ __( 'Instructions (Markdown)', 'emcp-tools' ) }
					>
						{ ( fieldProps ) => (
							<Textarea
								{ ...fieldProps }
								rows={ 10 }
								value={ form.content }
								onChange={ ( val ) =>
									setForm( ( f ) => ( {
										...f,
										content: val,
									} ) )
								}
								required
							/>
						) }
					</Field>
					<div className="eui-drawer-actions">
						<Button
							variant="secondary"
							onClick={ () => setEditorOpen( false ) }
						>
							{ __( 'Cancel', 'emcp-tools' ) }
						</Button>
						<Button
							type="submit"
							variant="primary"
							disabled={ busy }
						>
							{ __( 'Save Skill', 'emcp-tools' ) }
						</Button>
					</div>
				</form>
			</Drawer>
		</div>
	);
}
