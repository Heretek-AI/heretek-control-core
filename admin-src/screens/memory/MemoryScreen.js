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
	Select,
	Textarea,
	TextInput,
	errorMessage,
	request,
	useConfirm,
	useToast,
} from '@emcp/ui';

const API = '/emcp-tools/v1/admin/memory';

/**
 * Project Memory screen.
 *
 * @param {Object} props      Props.
 * @param {Object} props.data Boot payload from EMCP_Tools_Admin_Memory_Data.
 */
export function MemoryScreen( { data } ) {
	const [ state, setState ] = useState( data );
	const [ filter, setFilter ] = useState( 'all' );
	const [ search, setSearch ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ drawerOpen, setDrawerOpen ] = useState( false );
	const [ form, setForm ] = useState( {
		title: '',
		body: '',
		type: 'rule',
	} );
	const toast = useToast();
	const confirm = useConfirm();

	const items = useMemo( () => {
		const q = search.trim().toLowerCase();
		return ( state.items || [] ).filter( ( item ) => {
			if ( 'pending' === filter && 'pending' !== item.status ) {
				return false;
			}
			if ( 'approved' === filter && 'publish' !== item.status ) {
				return false;
			}
			if ( ! q ) {
				return true;
			}
			return (
				item.title.toLowerCase().includes( q ) ||
				item.body.toLowerCase().includes( q ) ||
				( item.type || '' ).toLowerCase().includes( q )
			);
		} );
	}, [ state.items, filter, search ] );

	const approve = async ( id ) => {
		setBusy( true );
		try {
			const res = await request( `${ API }/${ id }`, {
				method: 'POST',
				data: { status: 'publish' },
			} );
			setState( res );
			toast.success( __( 'Memory entry approved.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const remove = async ( item ) => {
		const ok = await confirm( {
			title: __( 'Delete memory entry?', 'emcp-tools' ),
			message: item.title,
			confirmLabel: __( 'Delete', 'emcp-tools' ),
			tone: 'danger',
		} );
		if ( ! ok ) {
			return;
		}
		setBusy( true );
		try {
			const res = await request( `${ API }/${ item.id }`, {
				method: 'DELETE',
			} );
			setState( res );
			toast.success( __( 'Memory entry deleted.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const create = async ( e ) => {
		e.preventDefault();
		setBusy( true );
		try {
			const res = await request( API, {
				method: 'POST',
				data: { ...form, status: 'publish' },
			} );
			setState( res );
			setDrawerOpen( false );
			setForm( { title: '', body: '', type: 'rule' } );
			toast.success( __( 'Guidance saved.', 'emcp-tools' ) );
		} catch ( err ) {
			toast.error( errorMessage( err ) );
		} finally {
			setBusy( false );
		}
	};

	const counts = state.counts || { approved: 0, pending: 0, total: 0 };

	return (
		<div>
			<PageHeader
				title={ __( 'Project Memory', 'emcp-tools' ) }
				description={ __(
					'Site facts, guardrails, and conventions shared with connected agents.',
					'emcp-tools'
				) }
				actions={
					<Button
						variant="primary"
						icon="plus"
						onClick={ () => setDrawerOpen( true ) }
					>
						{ __( 'Add guidance', 'emcp-tools' ) }
					</Button>
				}
			/>

			<div className="eui-mem__filters">
				<div
					className="eui-mem__chips"
					role="group"
					aria-label={ __( 'Status filter', 'emcp-tools' ) }
				>
					<FilterChip
						label={ __( 'All', 'emcp-tools' ) }
						count={ counts.total }
						active={ 'all' === filter }
						onClick={ () => setFilter( 'all' ) }
					/>
					<FilterChip
						label={ __( 'Pending review', 'emcp-tools' ) }
						count={ counts.pending }
						active={ 'pending' === filter }
						onClick={ () => setFilter( 'pending' ) }
					/>
					<FilterChip
						label={ __( 'Approved', 'emcp-tools' ) }
						count={ counts.approved }
						active={ 'approved' === filter }
						onClick={ () => setFilter( 'approved' ) }
					/>
				</div>
				<SearchInput
					label={ __( 'Search memory', 'emcp-tools' ) }
					placeholder={ __( 'Search memory…', 'emcp-tools' ) }
					value={ search }
					onChange={ setSearch }
				/>
			</div>

			<Card>
				{ 0 === items.length ? (
					<EmptyState
						icon="brain"
						title={ __( 'No memory entries yet', 'emcp-tools' ) }
						body={ __(
							'Add site guardrails here or let connected agents propose facts for your approval.',
							'emcp-tools'
						) }
					/>
				) : (
					<div className="eui-mem__list">
						{ items.map( ( item ) => (
							<div key={ item.id } className="eui-mem__row">
								<div className="eui-mem__main">
									<h2 className="eui-mem__title">
										{ item.title }
									</h2>
									<div className="eui-mem__meta">
										<Badge
											kind="status"
											value={
												'publish' === item.status
													? 'success'
													: 'warning'
											}
											dot
										>
											{ 'publish' === item.status
												? __( 'Approved', 'emcp-tools' )
												: __(
														'Pending',
														'emcp-tools'
													) }
										</Badge>
										<Badge kind="status" value="neutral">
											{ item.type }
										</Badge>
									</div>
									<p className="eui-mem__body">
										{ item.body }
									</p>
								</div>
								<div className="eui-mem__actions">
									{ 'pending' === item.status && (
										<Button
											size="sm"
											variant="primary"
											disabled={ busy }
											onClick={ () => approve( item.id ) }
										>
											{ __( 'Approve', 'emcp-tools' ) }
										</Button>
									) }
									<Button
										size="sm"
										variant="danger"
										disabled={ busy }
										onClick={ () => remove( item ) }
									>
										{ __( 'Delete', 'emcp-tools' ) }
									</Button>
								</div>
							</div>
						) ) }
					</div>
				) }
			</Card>

			<Drawer
				open={ drawerOpen }
				title={ __( 'Add guidance', 'emcp-tools' ) }
				onClose={ () => setDrawerOpen( false ) }
			>
				<form className="eui-mem__form" onSubmit={ create }>
					<Field label={ __( 'Title', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ form.title }
								onChange={ ( v ) =>
									setForm( ( f ) => ( { ...f, title: v } ) )
								}
								placeholder={ __(
									'Use flat colors only',
									'emcp-tools'
								) }
							/>
						) }
					</Field>
					<Field label={ __( 'Type', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<Select
								{ ...fieldProps }
								value={ form.type }
								onChange={ ( v ) =>
									setForm( ( f ) => ( { ...f, type: v } ) )
								}
								options={ ( state.types || [ 'rule' ] ).map(
									( t ) => ( {
										value: t,
										label: t,
									} )
								) }
							/>
						) }
					</Field>
					<Field label={ __( 'Guidance', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<Textarea
								{ ...fieldProps }
								rows={ 5 }
								value={ form.body }
								onChange={ ( v ) =>
									setForm( ( f ) => ( { ...f, body: v } ) )
								}
							/>
						) }
					</Field>
					<Button
						type="submit"
						variant="primary"
						disabled={ busy }
						loading={ busy }
					>
						{ __( 'Save guidance', 'emcp-tools' ) }
					</Button>
				</form>
			</Drawer>
		</div>
	);
}
