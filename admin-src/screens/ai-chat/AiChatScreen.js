import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Badge,
	Button,
	Card,
	EmptyState,
	Field,
	PageHeader,
	Select,
	Textarea,
	TextInput,
	errorMessage,
	request,
	useToast,
} from '@emcp/ui';

const SETTINGS_API = '/emcp-tools/v1/admin/ai-chat/settings';
const CHAT_API = '/emcp/v1/chat';

/**
 * AI Chat admin screen.
 *
 * @param {Object} props      Props.
 * @param {Object} props.data Boot payload from EMCP_Tools_Admin_AI_Chat_Data.
 */
export function AiChatScreen( { data } ) {
	const [ state, setState ] = useState( data );
	const [ messages, setMessages ] = useState( [] );
	const [ prompt, setPrompt ] = useState( '' );
	const [ sending, setSending ] = useState( false );
	const [ saving, setSaving ] = useState( false );
	const [ form, setForm ] = useState( {
		provider: data.provider || 'openai',
		model: data.model || 'gpt-4o',
		customEndpoint: data.customEndpoint || '',
		apiKey: '',
	} );
	const toast = useToast();

	const providers = useMemo(
		() => state.providers || {},
		[ state.providers ]
	);

	const providerOptions = useMemo(
		() =>
			Object.entries( providers ).map( ( [ key, info ] ) => ( {
				value: key,
				label: info.name || key,
			} ) ),
		[ providers ]
	);

	const modelOptions = useMemo( () => {
		const active = providers[ form.provider ];
		const list = active && active.models ? active.models : [ form.model ];
		return list.map( ( m ) => ( { value: m, label: m } ) );
	}, [ providers, form.provider, form.model ] );

	const handleProviderChange = ( nextProvider ) => {
		const nextModels =
			providers[ nextProvider ] && providers[ nextProvider ].models
				? providers[ nextProvider ].models
				: [];
		setForm( ( f ) => ( {
			...f,
			provider: nextProvider,
			model: nextModels[ 0 ] || f.model,
		} ) );
	};

	const saveSettings = async ( event ) => {
		event.preventDefault();
		setSaving( true );
		try {
			const res = await request( SETTINGS_API, {
				method: 'POST',
				data: form,
			} );
			setState( res );
			setForm( ( f ) => ( { ...f, apiKey: '' } ) );
			toast.success( __( 'AI Chat settings saved.', 'emcp-tools' ) );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setSaving( false );
		}
	};

	const sendMessage = async ( event ) => {
		event.preventDefault();
		const text = prompt.trim();
		if ( ! text ) {
			return;
		}
		const previousMessages = messages;
		const nextMessages = [
			...previousMessages,
			{ role: 'user', content: text },
		];
		setMessages( nextMessages );
		setPrompt( '' );
		setSending( true );
		try {
			const res = await request( state.chatEndpoint || CHAT_API, {
				method: 'POST',
				data: { messages: nextMessages },
			} );
			const anthropicText =
				Array.isArray( res.content ) &&
				res.content[ 0 ] &&
				res.content[ 0 ].text
					? res.content[ 0 ].text
					: '';
			const reply =
				res.reply ||
				( 'string' === typeof res.content ? res.content : '' ) ||
				anthropicText ||
				( res.choices &&
					res.choices[ 0 ] &&
					res.choices[ 0 ].message &&
					res.choices[ 0 ].message.content ) ||
				'';
			setMessages( [
				...nextMessages,
				{
					role: 'assistant',
					content: reply || __( 'No response.', 'emcp-tools' ),
				},
			] );
		} catch ( e ) {
			setMessages( previousMessages );
			setPrompt( text );
			toast.error( errorMessage( e ) );
		} finally {
			setSending( false );
		}
	};

	return (
		<div className="eui-screen">
			<PageHeader
				title={ __( 'AI Chat', 'emcp-tools' ) }
				description={ __(
					'Chat with your WordPress site using your configured LLM provider.',
					'emcp-tools'
				) }
				actions={
					<Badge tone={ state.hasKey ? 'accent' : 'neutral' }>
						{ state.hasKey
							? __( 'API Key Configured', 'emcp-tools' )
							: __( 'No API Key Saved', 'emcp-tools' ) }
					</Badge>
				}
			/>

			<div className="eui-chat-layout">
				<Card>
					{ ( state.suggestions || [] ).length > 0 ? (
						<div className="eui-chat-suggestions">
							{ state.suggestions.map( ( s ) => (
								<Button
									key={ s.id }
									size="sm"
									variant="secondary"
									onClick={ () => setPrompt( s.prompt ) }
								>
									{ s.label }
								</Button>
							) ) }
						</div>
					) : null }

					<div className="eui-chat-thread">
						{ 0 === messages.length ? (
							<EmptyState
								title={ __(
									'Start a conversation',
									'emcp-tools'
								) }
							>
								{ __(
									'Pick a starter suggestion above or ask a question about your WordPress site.',
									'emcp-tools'
								) }
							</EmptyState>
						) : (
							messages.map( ( msg, idx ) => (
								<div
									key={ idx }
									className={
										'user' === msg.role
											? 'eui-chat-bubble eui-chat-bubble--user'
											: 'eui-chat-bubble'
									}
								>
									<div className="eui-chat-role">
										{ 'user' === msg.role
											? __( 'You', 'emcp-tools' )
											: __( 'Assistant', 'emcp-tools' ) }
									</div>
									<p className="eui-chat-content">
										{ msg.content }
									</p>
								</div>
							) )
						) }
					</div>

					<form
						className="eui-chat-composer"
						onSubmit={ sendMessage }
					>
						<Field label={ __( 'Message', 'emcp-tools' ) }>
							{ ( fieldProps ) => (
								<Textarea
									{ ...fieldProps }
									rows={ 3 }
									value={ prompt }
									onChange={ ( event ) =>
										setPrompt( event.target.value )
									}
									placeholder={ __(
										'Ask anything about your site, pages, or widgets…',
										'emcp-tools'
									) }
								/>
							) }
						</Field>
						<div>
							<Button
								type="submit"
								variant="primary"
								disabled={ sending || ! prompt.trim() }
							>
								{ sending
									? __( 'Sending…', 'emcp-tools' )
									: __( 'Send Message', 'emcp-tools' ) }
							</Button>
						</div>
					</form>
				</Card>

				<Card>
					<h2 className="eui-chat-section-title">
						{ __( 'Provider Settings', 'emcp-tools' ) }
					</h2>
					<form
						className="eui-chat-settings"
						onSubmit={ saveSettings }
					>
						<Field label={ __( 'Provider', 'emcp-tools' ) }>
							{ ( fieldProps ) => (
								<Select
									{ ...fieldProps }
									value={ form.provider }
									options={ providerOptions }
									onChange={ handleProviderChange }
								/>
							) }
						</Field>
						<Field label={ __( 'Model', 'emcp-tools' ) }>
							{ ( fieldProps ) => (
								<>
									<TextInput
										{ ...fieldProps }
										list="emcp-ai-chat-models"
										value={ form.model }
										onChange={ ( event ) =>
											setForm( ( f ) => ( {
												...f,
												model: event.target.value,
											} ) )
										}
										placeholder="gpt-4o"
									/>
									<datalist id="emcp-ai-chat-models">
										{ modelOptions.map( ( opt ) => (
											<option
												key={ opt.value }
												value={ opt.value }
											/>
										) ) }
									</datalist>
								</>
							) }
						</Field>
						{ 'custom' === form.provider ? (
							<Field label={ __( 'Endpoint URL', 'emcp-tools' ) }>
								{ ( fieldProps ) => (
									<TextInput
										{ ...fieldProps }
										value={ form.customEndpoint }
										onChange={ ( event ) =>
											setForm( ( f ) => ( {
												...f,
												customEndpoint:
													event.target.value,
											} ) )
										}
										placeholder="http://localhost:11434/v1/chat/completions"
									/>
								) }
							</Field>
						) : null }
						<Field label={ __( 'API Key', 'emcp-tools' ) }>
							{ ( fieldProps ) => (
								<TextInput
									{ ...fieldProps }
									type="password"
									value={ form.apiKey }
									onChange={ ( event ) =>
										setForm( ( f ) => ( {
											...f,
											apiKey: event.target.value,
										} ) )
									}
									placeholder={
										state.hasKey
											? __(
													'Saved (enter to replace)',
													'emcp-tools'
												)
											: __(
													'Enter provider API key',
													'emcp-tools'
												)
									}
								/>
							) }
						</Field>
						<Button
							type="submit"
							variant="secondary"
							disabled={ saving }
						>
							{ __( 'Save Settings', 'emcp-tools' ) }
						</Button>
					</form>
				</Card>
			</div>
		</div>
	);
}
