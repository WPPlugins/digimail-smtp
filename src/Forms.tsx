/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call, num } from './api';
import { Color } from './Design';
import { Badge, Button, Card, Field, Icon, Notice, Toggle, useToast } from './ui';

type FormType = 'popup' | 'slide' | 'bar' | 'inline';
type Template = 'card' | 'split' | 'minimal' | 'bold';
export type SignupForm = {
	id: string;
	name: string;
	status: 'on' | 'off';
	type: FormType;
	template: Template;
	title: string;
	text: string;
	button: string;
	email_ph: string;
	ask_name: boolean;
	ask_phone: boolean;
	consent: string;
	success: string;
	pending: string;
	color: string;
	image: string;
	trigger: 'delay' | 'scroll' | 'exit';
	delay: number;
	scroll: number;
	position: 'left' | 'right' | 'top' | 'bottom';
	pages: 'all' | 'home' | 'posts' | 'pages' | 'shop';
	devices: 'all' | 'desktop' | 'mobile';
	logged: boolean;
	again: number;
	placement: 'shortcode' | 'after_post';
	list_id: string;
	confirm: boolean;
	created: number;
	views?: number;
	signups?: number;
};
type Screen = {
	forms: SignupForm[];
	lists: { id: string; name: string; subscribed: number }[];
	site_list: string;
	guard: boolean;
	defaults: Record< FormType, SignupForm >;
	form?: SignupForm;
};

const TYPES: { key: FormType; label: string; hint: string }[] = [
	{ key: 'popup', label: __( 'Popup', 'digimail-smtp' ), hint: __( 'In the middle of the screen, after a few seconds, a scroll or when the visitor is about to leave.', 'digimail-smtp' ) },
	{ key: 'slide', label: __( 'Slide-in', 'digimail-smtp' ), hint: __( 'A small box in the corner. Noticed without getting in the way.', 'digimail-smtp' ) },
	{ key: 'bar', label: __( 'Bar', 'digimail-smtp' ), hint: __( 'A thin strip across the top or bottom of every page.', 'digimail-smtp' ) },
	{ key: 'inline', label: __( 'In the page', 'digimail-smtp' ), hint: __( 'Inside a page or after each blog post, with a shortcode.', 'digimail-smtp' ) },
];
const TEMPLATES: { key: Template; label: string }[] = [
	{ key: 'card', label: __( 'Card', 'digimail-smtp' ) },
	{ key: 'split', label: __( 'With picture', 'digimail-smtp' ) },
	{ key: 'minimal', label: __( 'Simple', 'digimail-smtp' ) },
	{ key: 'bold', label: __( 'Colour block', 'digimail-smtp' ) },
];
const typeLabel = ( t: FormType ) => TYPES.find( ( x ) => x.key === t )?.label ?? t;

/** A small drawing of each form type. */
function TypeArt( { type, color }: { type: FormType; color: string } ) {
	return (
		<svg viewBox="0 0 120 76" width="100%" aria-hidden="true">
			<rect x="1" y="1" width="118" height="74" rx="6" fill="#fff" stroke="#e1e4ea" />
			<rect x="10" y="12" width="56" height="5" rx="2.5" fill="#e6e8ed" />
			<rect x="10" y="22" width="90" height="4" rx="2" fill="#eef0f3" />
			<rect x="10" y="30" width="80" height="4" rx="2" fill="#eef0f3" />
			<rect x="10" y="38" width="86" height="4" rx="2" fill="#eef0f3" />
			{ type === 'popup' && (
				<>
					<rect x="1" y="1" width="118" height="74" rx="6" fill="#14182b" opacity=".35" />
					<rect x="30" y="16" width="60" height="44" rx="5" fill="#fff" />
					<rect x="38" y="24" width="36" height="4" rx="2" fill="#14182b" />
					<rect x="38" y="36" width="44" height="7" rx="2" fill="#eef0f3" />
					<rect x="38" y="46" width="44" height="7" rx="2" fill={ color } />
				</>
			) }
			{ type === 'slide' && (
				<>
					<rect x="70" y="40" width="44" height="31" rx="4" fill="#fff" stroke="#e1e4ea" />
					<rect x="76" y="46" width="24" height="3" rx="1.5" fill="#14182b" />
					<rect x="76" y="54" width="32" height="5" rx="1.5" fill="#eef0f3" />
					<rect x="76" y="61" width="32" height="5" rx="1.5" fill={ color } />
				</>
			) }
			{ type === 'bar' && (
				<>
					<rect x="1" y="1" width="118" height="9" fill={ color } />
					<rect x="30" y="4" width="34" height="3" rx="1.5" fill="#fff" opacity=".9" />
					<rect x="68" y="3.5" width="20" height="4" rx="1" fill="#fff" />
				</>
			) }
			{ type === 'inline' && (
				<>
					<rect x="10" y="48" width="100" height="20" rx="4" fill="#f6f7f9" stroke="#e1e4ea" />
					<rect x="16" y="54" width="54" height="8" rx="2" fill="#fff" stroke="#e1e4ea" />
					<rect x="74" y="54" width="30" height="8" rx="2" fill={ color } />
				</>
			) }
		</svg>
	);
}

/** Picks an image from the media library. */
function ImagePicker( { value, onChange }: { value: string; onChange: ( v: string ) => void } ) {
	const pick = () => {
		const media = ( window as unknown as { wp?: { media?: ( o: object ) => { on: ( e: string, f: () => void ) => void; open: () => void; state: () => { get: ( k: string ) => { first: () => { toJSON: () => { url: string; sizes?: Record< string, { url: string } > } } } } } } } ).wp?.media;
		if ( ! media ) {
			return;
		}
		const frame = media( { title: __( 'Choose a picture', 'digimail-smtp' ), library: { type: 'image' }, multiple: false, button: { text: __( 'Use this image', 'digimail-smtp' ) } } );
		frame.on( 'select', () => {
			const a = frame.state().get( 'selection' ).first().toJSON();
			onChange( a.sizes?.large?.url ?? a.url );
		} );
		frame.open();
	};
	return (
		<div className="dms-row">
			{ value && <img src={ value } alt="" className="dms-form-thumb" /> }
			<Button size="sm" variant="secondary" onClick={ pick }>{ value ? __( 'Change picture', 'digimail-smtp' ) : __( 'Choose a picture', 'digimail-smtp' ) }</Button>
			{ value && <Button size="sm" variant="ghost" onClick={ () => onChange( '' ) }>{ __( 'Remove', 'digimail-smtp' ) }</Button> }
		</div>
	);
}

/** Copies the shortcode. */
function Shortcode( { id }: { id: string } ) {
	const toast = useToast();
	const code = `[digimail_form id="${ id }"]`;
	return (
		<button type="button" className="dms-code-btn" onClick={ () => navigator.clipboard?.writeText( code ).then( () => toast( __( 'Shortcode copied.', 'digimail-smtp' ) ) ) } title={ __( 'Copy', 'digimail-smtp' ) }>
			<code>{ code }</code> <Icon name="copy" size={ 14 } />
		</button>
	);
}

export function Forms() {
	const toast = useToast();
	const [ data, setData ] = useState< Screen | null >( null );
	const [ err, setErr ] = useState( '' );
	const [ edit, setEdit ] = useState< SignupForm | null >( null );
	const [ busy, setBusy ] = useState( '' );

	useEffect( () => {
		call< Screen >( 'forms' ).then( setData ).catch( ( e ) => setErr( ( e as Error ).message ) );
	}, [] );

	if ( err && ! data ) {
		return <Notice tone="bad">{ err }</Notice>;
	}
	if ( ! data ) {
		return <div className="dms-skel" style={ { height: 360 } } />;
	}

	const create = ( type: FormType ) => setEdit( { ...data.defaults[ type ], id: '', created: 0 } );
	const save = async ( f: SignupForm, quiet = false ) => {
		setBusy( 'save' );
		try {
			const r = await call< Screen >( 'forms/save', f );
			setData( r );
			if ( r.form ) {
				setEdit( r.form );
			}
			if ( ! quiet ) {
				toast( f.status === 'on' ? __( 'Saved. The form is live on your site.', 'digimail-smtp' ) : __( 'Saved. The form is off.', 'digimail-smtp' ) );
			}
			return r.form ?? null;
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
			return null;
		} finally {
			setBusy( '' );
		}
	};
	const remove = async ( f: SignupForm ) => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( sprintf( /* translators: %s: form name. */ __( 'Delete “%s”? Its numbers are deleted too. People who signed up stay in your DigiMail list.', 'digimail-smtp' ), f.name ) ) ) {
			return;
		}
		try {
			setData( await call< Screen >( 'forms/delete', { id: f.id } ) );
			setEdit( null );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		}
	};

	if ( edit ) {
		return <Editor form={ edit } screen={ data } busy={ busy === 'save' } onSave={ save } onBack={ () => setEdit( null ) } onDelete={ remove } />;
	}

	const picker = (
		<div className="dms-form-types">
			{ TYPES.map( ( t ) => (
				<button key={ t.key } type="button" className="dms-form-type" onClick={ () => create( t.key ) }>
					<TypeArt type={ t.key } color={ data.defaults.popup.color } />
					<strong>{ t.label }</strong>
					<span>{ t.hint }</span>
				</button>
			) ) }
		</div>
	);

	if ( data.forms.length === 0 ) {
		return (
			<Card>
				<div className="dms-forms-intro">
					<h2>{ __( 'Grow your email list from your website', 'digimail-smtp' ) }</h2>
					<p>{ __( 'Visitors who sign up go straight into your DigiMail contact list, ready for campaigns and the welcome email series. The spam guard keeps bots out. Pick a kind of form to start:', 'digimail-smtp' ) }</p>
					{ picker }
				</div>
			</Card>
		);
	}

	return (
		<div className="dms-col">
			<Card title={ __( 'Signup forms', 'digimail-smtp' ) }>
				<table className="dms-table">
					<thead>
						<tr>
							<th>{ __( 'Form', 'digimail-smtp' ) }</th>
							<th>{ __( 'Status', 'digimail-smtp' ) }</th>
							<th className="num">{ __( 'Views', 'digimail-smtp' ) }</th>
							<th className="num">{ __( 'Signups', 'digimail-smtp' ) }</th>
							<th className="num">{ __( 'Rate', 'digimail-smtp' ) }</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						{ data.forms.map( ( f ) => (
							<tr key={ f.id }>
								<td>
									<button type="button" className="dms-link-btn" onClick={ () => setEdit( f ) }>{ f.name }</button>
									<div className="dms-small dms-muted">{ typeLabel( f.type ) }</div>
									{ f.type === 'inline' && f.placement === 'shortcode' && <Shortcode id={ f.id } /> }
								</td>
								<td>
									<label className="dms-switch-inline">
										<input type="checkbox" checked={ f.status === 'on' } onChange={ ( e ) => save( { ...f, status: e.target.checked ? 'on' : 'off' } ) } />
										{ f.status === 'on' ? <Badge tone="ok">{ __( 'On', 'digimail-smtp' ) }</Badge> : <Badge>{ __( 'Off', 'digimail-smtp' ) }</Badge> }
									</label>
								</td>
								<td className="num">{ num( f.views ?? 0 ) }</td>
								<td className="num">{ num( f.signups ?? 0 ) }</td>
								<td className="num">{ f.views ? `${ ( ( ( f.signups ?? 0 ) / f.views ) * 100 ).toFixed( 1 ) }%` : '–' }</td>
								<td className="num">
									<Button size="sm" variant="secondary" onClick={ () => setEdit( f ) }>{ __( 'Edit', 'digimail-smtp' ) }</Button>{ ' ' }
									<Button size="sm" variant="ghost" onClick={ () => setEdit( { ...f, id: '', name: sprintf( /* translators: %s: form name. */ __( '%s (copy)', 'digimail-smtp' ), f.name ), status: 'off', created: 0 } ) } aria-label={ __( 'Duplicate', 'digimail-smtp' ) }><Icon name="copy" size={ 15 } /></Button>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</Card>
			<Card title={ __( 'New form', 'digimail-smtp' ) }>{ picker }</Card>
		</div>
	);
}

function Editor( { form, screen, busy, onSave, onBack, onDelete }: {
	form: SignupForm;
	screen: Screen;
	busy: boolean;
	onSave: ( f: SignupForm, quiet?: boolean ) => Promise< SignupForm | null >;
	onBack: () => void;
	onDelete: ( f: SignupForm ) => void;
} ) {
	const [ f, setF ] = useState< SignupForm >( form );
	const [ device, setDevice ] = useState< 'desktop' | 'mobile' >( 'desktop' );
	const [ html, setHtml ] = useState( '' );
	const [ loading, setLoading ] = useState( false );
	const timer = useRef< number | undefined >( undefined );
	const saved = useRef( JSON.stringify( form ) );
	const dirty = JSON.stringify( f ) !== saved.current;
	const set = < K extends keyof SignupForm >( k: K, v: SignupForm[ K ] ) => setF( ( x ) => ( { ...x, [ k ]: v } ) );

	useEffect( () => {
		window.clearTimeout( timer.current );
		timer.current = window.setTimeout( () => {
			setLoading( true );
			call< { html: string } >( 'forms/preview', { form: f, device } )
				.then( ( r ) => setHtml( r.html ) )
				.catch( () => undefined )
				.then( () => setLoading( false ) );
		}, 350 );
		return () => window.clearTimeout( timer.current );
	}, [ f, device ] );

	const submit = async ( status?: 'on' | 'off' ) => {
		const next = status ? { ...f, status } : f;
		const r = await onSave( next );
		if ( r ) {
			saved.current = JSON.stringify( r );
			setF( r );
		}
	};
	const floating = f.type !== 'inline';

	return (
		<div className="dms-col">
			<div className="dms-form-top">
				<Button variant="ghost" size="sm" onClick={ onBack }><Icon name="back" size={ 15 } /> { __( 'All forms', 'digimail-smtp' ) }</Button>
				<input className="dms-form-name" value={ f.name } onChange={ ( e ) => set( 'name', e.target.value ) } aria-label={ __( 'Form name (only you see it)', 'digimail-smtp' ) } maxLength={ 80 } />
				<Badge>{ typeLabel( f.type ) }</Badge>
				<span className="dms-grow" />
				{ dirty && <span className="dms-small dms-muted">{ __( 'Unsaved changes', 'digimail-smtp' ) }</span> }
				{ f.id && <Button variant="ghost" size="sm" onClick={ () => onDelete( f ) } aria-label={ __( 'Delete form', 'digimail-smtp' ) }><Icon name="trash" size={ 15 } /></Button> }
				{ f.status === 'on'
					? <><Button variant="secondary" busy={ busy } onClick={ () => submit( 'off' ) }>{ __( 'Turn off', 'digimail-smtp' ) }</Button><Button busy={ busy } disabled={ ! dirty } onClick={ () => submit() }>{ __( 'Save', 'digimail-smtp' ) }</Button></>
					: <><Button variant="secondary" busy={ busy } onClick={ () => submit( 'off' ) } disabled={ ! dirty && !! f.id }>{ __( 'Save as draft', 'digimail-smtp' ) }</Button><Button busy={ busy } onClick={ () => submit( 'on' ) }>{ __( 'Save and turn on', 'digimail-smtp' ) }</Button></> }
			</div>
			{ ! screen.guard && <Notice tone="wait">{ __( 'The spam guard is off, so bots can sign up through this form. Turn it on in Settings.', 'digimail-smtp' ) }</Notice> }
			<div className="dms-design">
				<div className="dms-design-side">
					<Card title={ __( 'Design', 'digimail-smtp' ) }>
						<div className="dms-templates dms-templates-4">
							{ TEMPLATES.filter( ( t ) => ! ( f.type === 'bar' && t.key === 'split' ) ).map( ( t ) => (
								<button key={ t.key } type="button" className={ `dms-tpl ${ f.template === t.key ? 'is-on' : '' }` } onClick={ () => set( 'template', t.key ) } aria-pressed={ f.template === t.key }>
									<span className={ `dms-tpl-art dms-tpl-${ t.key }` } style={ { '--c': f.color } as unknown as object }><i /><b /><em /></span>
									<strong>{ t.label }</strong>
								</button>
							) ) }
						</div>
						<div className="dms-form">
							<Color label={ __( 'Colour', 'digimail-smtp' ) } value={ f.color } onChange={ ( v ) => set( 'color', v ) } swatches={ [ '#1b2550', '#0f766e', '#c2410c', '#be123c', '#7c3aed', '#111827' ] } />
							{ f.template === 'split' && <Field label={ __( 'Picture', 'digimail-smtp' ) }><ImagePicker value={ f.image } onChange={ ( v ) => set( 'image', v ) } /></Field> }
						</div>
					</Card>
					<Card title={ __( 'Form text', 'digimail-smtp' ) }>
						<div className="dms-form">
							<Field label={ __( 'Title', 'digimail-smtp' ) } htmlFor="dmf-title"><input id="dmf-title" value={ f.title } maxLength={ 120 } onChange={ ( e ) => set( 'title', e.target.value ) } /></Field>
							{ f.type !== 'bar' && <Field label={ __( 'Description', 'digimail-smtp' ) } htmlFor="dmf-text"><textarea id="dmf-text" rows={ 3 } value={ f.text } maxLength={ 400 } onChange={ ( e ) => set( 'text', e.target.value ) } /></Field> }
							<div className="dms-grid-2">
								<Field label={ __( 'Button', 'digimail-smtp' ) } htmlFor="dmf-btn"><input id="dmf-btn" value={ f.button } maxLength={ 40 } onChange={ ( e ) => set( 'button', e.target.value ) } /></Field>
								<Field label={ __( 'Email box hint', 'digimail-smtp' ) } htmlFor="dmf-ph"><input id="dmf-ph" value={ f.email_ph } maxLength={ 60 } onChange={ ( e ) => set( 'email_ph', e.target.value ) } /></Field>
							</div>
							{ f.type !== 'bar' && (
								<>
									<Toggle checked={ f.ask_name } onChange={ ( v ) => set( 'ask_name', v ) } label={ __( 'Ask for a name', 'digimail-smtp' ) } hint={ __( 'Lets your emails greet people by name. Each extra field means a few fewer signups.', 'digimail-smtp' ) } />
									<Toggle checked={ f.ask_phone } onChange={ ( v ) => set( 'ask_phone', v ) } label={ __( 'Ask for a phone number (optional for the visitor)', 'digimail-smtp' ) } />
									<Field label={ __( 'Small print under the button', 'digimail-smtp' ) } htmlFor="dmf-consent"><input id="dmf-consent" value={ f.consent } maxLength={ 240 } onChange={ ( e ) => set( 'consent', e.target.value ) } /></Field>
								</>
							) }
						</div>
					</Card>
					<Card title={ floating ? __( 'When and where it shows', 'digimail-smtp' ) : __( 'Where it goes', 'digimail-smtp' ) }>
						<div className="dms-form">
							{ floating && f.type !== 'bar' && (
								<Field label={ __( 'Show it', 'digimail-smtp' ) } htmlFor="dmf-trigger">
									<div className="dms-row">
										<select id="dmf-trigger" value={ f.trigger } onChange={ ( e ) => set( 'trigger', e.target.value as SignupForm[ 'trigger' ] ) }>
											<option value="delay">{ __( 'After some seconds', 'digimail-smtp' ) }</option>
											<option value="scroll">{ __( 'After scrolling part of the page', 'digimail-smtp' ) }</option>
											<option value="exit">{ __( 'When the visitor is about to leave', 'digimail-smtp' ) }</option>
										</select>
										{ f.trigger === 'delay' && <label className="dms-inline-num"><input type="number" min={ 0 } max={ 300 } value={ f.delay } onChange={ ( e ) => set( 'delay', Number( e.target.value ) ) } /> { __( 'seconds', 'digimail-smtp' ) }</label> }
										{ f.trigger === 'scroll' && <label className="dms-inline-num"><input type="number" min={ 5 } max={ 100 } value={ f.scroll } onChange={ ( e ) => set( 'scroll', Number( e.target.value ) ) } /> %</label> }
									</div>
									{ f.trigger === 'exit' && <span className="dms-small dms-muted">{ __( 'On phones, which have no mouse, it shows after 20 seconds instead.', 'digimail-smtp' ) }</span> }
								</Field>
							) }
							{ f.type === 'slide' && (
								<Field label={ __( 'Corner', 'digimail-smtp' ) }>
									<div className="dms-seg">
										<button type="button" className={ f.position === 'left' ? 'is-on' : '' } onClick={ () => set( 'position', 'left' ) }>{ __( 'Bottom left', 'digimail-smtp' ) }</button>
										<button type="button" className={ f.position !== 'left' ? 'is-on' : '' } onClick={ () => set( 'position', 'right' ) }>{ __( 'Bottom right', 'digimail-smtp' ) }</button>
									</div>
								</Field>
							) }
							{ f.type === 'bar' && (
								<Field label={ __( 'Position', 'digimail-smtp' ) }>
									<div className="dms-seg">
										<button type="button" className={ f.position !== 'bottom' ? 'is-on' : '' } onClick={ () => set( 'position', 'top' ) }>{ __( 'Top of the page', 'digimail-smtp' ) }</button>
										<button type="button" className={ f.position === 'bottom' ? 'is-on' : '' } onClick={ () => set( 'position', 'bottom' ) }>{ __( 'Bottom of the screen', 'digimail-smtp' ) }</button>
									</div>
								</Field>
							) }
							{ f.type === 'inline' && (
								<Field label={ __( 'Place', 'digimail-smtp' ) }>
									<div className="dms-seg">
										<button type="button" className={ f.placement === 'shortcode' ? 'is-on' : '' } onClick={ () => set( 'placement', 'shortcode' ) }>{ __( 'Where I paste the shortcode', 'digimail-smtp' ) }</button>
										<button type="button" className={ f.placement === 'after_post' ? 'is-on' : '' } onClick={ () => set( 'placement', 'after_post' ) }>{ __( 'After every blog post', 'digimail-smtp' ) }</button>
									</div>
									{ f.placement === 'shortcode' && ( f.id ? <Shortcode id={ f.id } /> : <span className="dms-small dms-muted">{ __( 'Save the form to get its shortcode.', 'digimail-smtp' ) }</span> ) }
								</Field>
							) }
							{ ( floating || f.placement === 'after_post' ) && (
								<div className="dms-grid-2">
									{ floating && (
										<Field label={ __( 'Pages', 'digimail-smtp' ) } htmlFor="dmf-pages">
											<select id="dmf-pages" value={ f.pages } onChange={ ( e ) => set( 'pages', e.target.value as SignupForm[ 'pages' ] ) }>
												<option value="all">{ __( 'Every page', 'digimail-smtp' ) }</option>
												<option value="home">{ __( 'Home page only', 'digimail-smtp' ) }</option>
												<option value="posts">{ __( 'Blog posts', 'digimail-smtp' ) }</option>
												<option value="pages">{ __( 'Pages', 'digimail-smtp' ) }</option>
												<option value="shop">{ __( 'Shop and product pages', 'digimail-smtp' ) }</option>
											</select>
										</Field>
									) }
									<Field label={ __( 'Devices', 'digimail-smtp' ) } htmlFor="dmf-dev">
										<select id="dmf-dev" value={ f.devices } onChange={ ( e ) => set( 'devices', e.target.value as SignupForm[ 'devices' ] ) }>
											<option value="all">{ __( 'Computers and phones', 'digimail-smtp' ) }</option>
											<option value="desktop">{ __( 'Computers only', 'digimail-smtp' ) }</option>
											<option value="mobile">{ __( 'Phones only', 'digimail-smtp' ) }</option>
										</select>
									</Field>
								</div>
							) }
							{ floating && (
								<Field label={ __( 'After someone closes it', 'digimail-smtp' ) } htmlFor="dmf-again">
									<label className="dms-inline-num">{ __( 'Show again after', 'digimail-smtp' ) } <input id="dmf-again" type="number" min={ 0 } max={ 365 } value={ f.again } onChange={ ( e ) => set( 'again', Number( e.target.value ) ) } /> { __( 'days', 'digimail-smtp' ) }</label>
									<span className="dms-small dms-muted">{ __( 'People who sign up never see it again. Checkout, cart and account pages never show forms.', 'digimail-smtp' ) }</span>
								</Field>
							) }
							<Toggle checked={ f.logged } onChange={ ( v ) => set( 'logged', v ) } label={ __( 'Also show to logged-in users', 'digimail-smtp' ) } />
						</div>
					</Card>
					<Card title={ __( 'After signing up', 'digimail-smtp' ) }>
						<div className="dms-form">
							<Field label={ __( 'Add to the DigiMail list', 'digimail-smtp' ) } htmlFor="dmf-list">
								<select id="dmf-list" value={ f.list_id } onChange={ ( e ) => set( 'list_id', e.target.value ) }>
									<option value="">{ screen.site_list ? sprintf( /* translators: %s: list name. */ __( 'This website’s list (%s)', 'digimail-smtp' ), screen.site_list ) : __( 'This website’s list', 'digimail-smtp' ) }</option>
									{ screen.lists.map( ( l ) => <option key={ l.id } value={ l.id }>{ l.name } ({ num( l.subscribed ) })</option> ) }
								</select>
							</Field>
							<Toggle checked={ f.confirm } onChange={ ( v ) => set( 'confirm', v ) } label={ __( 'Ask people to confirm by email (double opt-in)', 'digimail-smtp' ) }
								hint={ __( 'They join the list only after clicking the link in a confirmation email. Fewer signups, but every address is real and wanted.', 'digimail-smtp' ) } />
							<Field label={ __( 'Message after signing up', 'digimail-smtp' ) } htmlFor="dmf-ok">
								<input id="dmf-ok" value={ f.confirm ? f.pending : f.success } maxLength={ 200 } onChange={ ( e ) => set( f.confirm ? 'pending' : 'success', e.target.value ) } />
							</Field>
							<p className="dms-small dms-muted">{ __( 'To send a welcome email, turn on the “Welcome new subscribers” series for this list on digimail.vn (Automation).', 'digimail-smtp' ) }</p>
						</div>
					</Card>
				</div>
				<div className="dms-design-main">
					<div className="dms-preview-bar">
						<div className="dms-seg">
							<button type="button" className={ device === 'desktop' ? 'is-on' : '' } onClick={ () => setDevice( 'desktop' ) }>{ __( 'Computer', 'digimail-smtp' ) }</button>
							<button type="button" className={ device === 'mobile' ? 'is-on' : '' } onClick={ () => setDevice( 'mobile' ) }>{ __( 'Phone', 'digimail-smtp' ) }</button>
						</div>
						{ loading && <span className="dms-spin" aria-label={ __( 'Loading', 'digimail-smtp' ) } /> }
						<span className="dms-small dms-muted">{ __( 'Preview: try the form, nothing is sent.', 'digimail-smtp' ) }</span>
					</div>
					<div className={ `dms-form-stage is-${ device }` }>
						<iframe title={ __( 'Form preview', 'digimail-smtp' ) } srcDoc={ html } sandbox="allow-scripts" />
					</div>
				</div>
			</div>
		</div>
	);
}
