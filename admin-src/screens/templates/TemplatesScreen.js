import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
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
	TextInput,
	errorMessage,
	request,
	useToast,
} from '@emcp/ui';

const API = '/emcp-tools/v1/admin/templates';

/**
 * Templates library screen.
 *
 * @param {Object} props      Props.
 * @param {Object} props.data Boot payload from EMCP_Tools_Admin_Templates_Data.
 */
export function TemplatesScreen( { data } ) {
	const initialParams =
		'undefined' !== typeof window
			? new URLSearchParams( window.location.search )
			: new URLSearchParams();
	const [ state, setState ] = useState( data );
	const [ category, setCategory ] = useState(
		initialParams.get( 'category' ) || ''
	);
	const [ search, setSearch ] = useState(
		initialParams.get( 'template' ) || ''
	);
	const [ page, setPage ] = useState( data.page || 1 );
	const [ busy, setBusy ] = useState( false );
	const [ applyTarget, setApplyTarget ] = useState( null );
	const [ pageTitle, setPageTitle ] = useState( '' );
	const didMount = useRef(
		Boolean(
			initialParams.get( 'category' ) || initialParams.get( 'template' )
		)
	);
	const toast = useToast();

	const categories = state.categories || [];
	const items = state.items || [];
	const totalPages = Math.max( 1, Number( state.pages || 1 ) );

	const fetchPage = useCallback(
		async ( nextCategory, nextSearch, nextPage ) => {
			setBusy( true );
			try {
				const params = new URLSearchParams();
				if ( nextCategory ) {
					params.set( 'category', nextCategory );
				}
				if ( nextSearch.trim() ) {
					params.set( 'search', nextSearch.trim() );
				}
				params.set( 'page', String( nextPage ) );
				const res = await request( `${ API }?${ params.toString() }` );
				setState( res );
			} catch ( e ) {
				toast.error( errorMessage( e ) );
			} finally {
				setBusy( false );
			}
		},
		[ toast ]
	);

	useEffect( () => {
		if ( ! didMount.current ) {
			didMount.current = true;
			return;
		}
		fetchPage( category, search, page );
	}, [ category, search, page, fetchPage ] );

	const selectCategory = ( nextCat ) => {
		setCategory( nextCat );
		setPage( 1 );
	};

	const handleSearch = ( nextSearch ) => {
		setSearch( nextSearch );
		setPage( 1 );
	};

	const openApply = ( tpl ) => {
		setApplyTarget( tpl );
		setPageTitle( tpl.title || tpl.slug );
	};

	const applyTemplate = async ( event ) => {
		event.preventDefault();
		if ( ! applyTarget ) {
			return;
		}
		setBusy( true );
		try {
			await request( `${ API }/apply`, {
				method: 'POST',
				data: {
					category: applyTarget.category,
					slug: applyTarget.slug,
					title: pageTitle,
				},
			} );
			setApplyTarget( null );
			toast.success(
				__( 'Draft page created from template.', 'emcp-tools' )
			);
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const importToLibrary = async ( tpl ) => {
		setBusy( true );
		try {
			await request( `${ API }/import`, {
				method: 'POST',
				data: {
					category: tpl.category,
					slug: tpl.slug,
				},
			} );
			toast.success(
				__( 'Template imported to Elementor library.', 'emcp-tools' )
			);
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<div className="eui-screen">
			<PageHeader
				title={ __( 'Templates', 'emcp-tools' ) }
				description={ __(
					'Self-hosted Elementor page templates ready to create draft pages or import into your library.',
					'emcp-tools'
				) }
			/>

			<div className="eui-templates-toolbar">
				<div className="eui-templates-cats">
					<FilterChip
						label={ __( 'All', 'emcp-tools' ) }
						count={ state.total || items.length }
						active={ '' === category }
						onClick={ () => selectCategory( '' ) }
					/>
					{ categories.map( ( cat ) => (
						<FilterChip
							key={ cat.slug }
							label={ cat.name }
							count={ cat.count }
							active={ cat.slug === category }
							onClick={ () => selectCategory( cat.slug ) }
						/>
					) ) }
				</div>
				<SearchInput
					label={ __( 'Filter templates', 'emcp-tools' ) }
					value={ search }
					onChange={ handleSearch }
					placeholder={ __( 'Filter templates…', 'emcp-tools' ) }
				/>
			</div>

			{ 0 === items.length ? (
				<EmptyState title={ __( 'No templates match', 'emcp-tools' ) }>
					{ __(
						'Try clearing the category filter or search query.',
						'emcp-tools'
					) }
				</EmptyState>
			) : (
				<>
					<div className="eui-templates-grid">
						{ items.map( ( tpl ) => (
							<Card
								key={ `${ tpl.category }/${ tpl.slug }` }
								className="eui-template-card"
							>
								<div>
									<div className="eui-template-head">
										<h2 className="eui-template-title">
											{ tpl.title }
										</h2>
										<Badge tone="neutral">
											{ tpl.categoryLabel ||
												tpl.category }
										</Badge>
									</div>
									{ tpl.description ? (
										<p className="eui-template-desc">
											{ tpl.description }
										</p>
									) : null }
								</div>
								<div className="eui-template-actions">
									<Button
										size="sm"
										variant="primary"
										disabled={ busy }
										onClick={ () => openApply( tpl ) }
									>
										{ __(
											'Create Draft Page',
											'emcp-tools'
										) }
									</Button>
									<Button
										size="sm"
										variant="secondary"
										disabled={ busy }
										onClick={ () => importToLibrary( tpl ) }
									>
										{ __(
											'Import to Library',
											'emcp-tools'
										) }
									</Button>
								</div>
							</Card>
						) ) }
					</div>

					{ totalPages > 1 ? (
						<div className="eui-templates-pager">
							<Button
								size="sm"
								variant="secondary"
								disabled={ busy || page <= 1 }
								onClick={ () =>
									setPage( ( p ) => Math.max( 1, p - 1 ) )
								}
							>
								{ __( 'Previous', 'emcp-tools' ) }
							</Button>
							<span>{ `${ page } / ${ totalPages }` }</span>
							<Button
								size="sm"
								variant="secondary"
								disabled={ busy || page >= totalPages }
								onClick={ () =>
									setPage( ( p ) =>
										Math.min( totalPages, p + 1 )
									)
								}
							>
								{ __( 'Next', 'emcp-tools' ) }
							</Button>
						</div>
					) : null }
				</>
			) }

			<Drawer
				open={ Boolean( applyTarget ) }
				onClose={ () => setApplyTarget( null ) }
				title={ __( 'Create Draft Page from Template', 'emcp-tools' ) }
			>
				<form className="eui-template-form" onSubmit={ applyTemplate }>
					<Field label={ __( 'Page Title', 'emcp-tools' ) }>
						{ ( fieldProps ) => (
							<TextInput
								{ ...fieldProps }
								value={ pageTitle }
								onChange={ ( event ) =>
									setPageTitle( event.target.value )
								}
								required
							/>
						) }
					</Field>
					<div className="eui-drawer-actions">
						<Button
							variant="secondary"
							onClick={ () => setApplyTarget( null ) }
						>
							{ __( 'Cancel', 'emcp-tools' ) }
						</Button>
						<Button
							type="submit"
							variant="primary"
							disabled={ busy }
						>
							{ __( 'Create Draft', 'emcp-tools' ) }
						</Button>
					</div>
				</form>
			</Drawer>
		</div>
	);
}
