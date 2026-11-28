/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, Fragment, useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call } from './api';
import { Badge, Button, Card, Field, Icon, Notice, Toggle, useToast } from './ui';

type Socials = Record< 'facebook' | 'zalo' | 'tiktok' | 'instagram' | 'youtube', string >;

export type DesignSettings = {
	enabled: boolean;
	template: 'modern' | 'minimal' | 'bold';
	logo: string;
	logo_width: number;
	color: string;
	bg: string;
	text: string;
	font: 'sans' | 'serif' | 'rounded';
	radius: number;
	company: string;
	address: string;
	phone: string;
	email: string;
	socials: Socials;
	note: string;
	woo: boolean;
	wp: boolean;
	tracker: boolean;
	cta: boolean;
	images: boolean;
};

type DesignInfo = {
	settings: DesignSettings;
	defaults: DesignSettings;
	detected: Partial< DesignSettings > & { palette?: string[] };
	types: { id: string; title: string; customer: boolean }[];
	woocommerce: boolean;
	conflicts: string[];
};

const TEMPLATES: { key: DesignSettings[ 'template' ]; label: string; hint: string }[] = [
	{ key: 'modern', label: __( 'Modern', 'digimail-smtp' ), hint: __( 'White card with a line in your colour', 'digimail-smtp' ) },
	{ key: 'minimal', label: __( 'Minimal', 'digimail-smtp' ), hint: __( 'All white, logo in the middle', 'digimail-smtp' ) },
	{ key: 'bold', label: __( 'Bold', 'digimail-smtp' ), hint: __( 'Your colour across the top', 'digimail-smtp' ) },
];

const FONTS: { key: DesignSettings[ 'font' ]; label: string }[] = [
	{ key: 'sans', label: __( 'Modern sans-serif', 'digimail-smtp' ) },
	{ key: 'serif', label: __( 'Classic serif', 'digimail-smtp' ) },
	{ key: 'rounded', label: __( 'Friendly', 'digimail-smtp' ) },
];

const SWATCHES = [ '#1b2550', '#0f766e', '#2563eb', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#111827' ];

/** A small drawing of each template, in the chosen colour. */
function Thumb( { t, color }: { t: DesignSettings[ 'template' ]; color: string } ) {
	return (
		<svg viewBox="0 0 120 84" width="100%" aria-hidden="true">
			<rect width="120" height="84" rx="6" fill={ t === 'minimal' ? '#ffffff' : '#eef0f3' } />
			{ t === 'modern' && <rect x="16" y="8" width="26" height="5" rx="2" fill="#9aa1ad" /> }
			<rect x="14" y={ t === 'modern' ? 18 : 10 } width="92" height={ t === 'modern' ? 60 : 68 } rx="5" fill="#ffffff" stroke={ t === 'minimal' ? '#e3e5e9' : 'none' } />
			{ t === 'modern' && <rect x="14" y="18" width="92" height="3" rx="1.5" fill={ color } /> }
			{ t === 'bold' && <path d="M14 15a5 5 0 0 1 5-5h82a5 5 0 0 1 5 5v19H14z" fill={ color } /> }
			{ t === 'minimal' && <rect x="48" y="17" width="24" height="5" rx="2" fill="#9aa1ad" /> }
			<rect x={ t === 'minimal' ? 34 : 22 } y={ t === 'bold' ? 22 : t === 'modern' ? 28 : 28 } width="52" height="6" rx="2" fill={ t === 'bold' ? '#ffffff' : '#2b3040' } />
			{ [ 0, 1, 2 ].map( ( i ) => <rect key={ i } x={ 22 + i * 26 } y={ t === 'bold' ? 41 : 39 } width="23" height="3" rx="1.5" fill={ i < 2 ? color : '#dfe2e7' } /> ) }
			<rect x="22" y="50" width="76" height="3" rx="1.5" fill="#e3e5e9" />
			<rect x="22" y="57" width="64" height="3" rx="1.5" fill="#e3e5e9" />
			<rect x="22" y="66" width="28" height="7" rx="2.5" fill={ color } />
		</svg>
	);
}

/** Picks an image from the media library (or a URL typed in). */
function LogoPicker( { value, onChange }: { value: string; onChange: ( v: string ) => void } ) {
	const pick = () => {
		const media = ( window as unknown as { wp?: { media?: ( o: object ) => { on: ( e: string, f: () => void ) => void; open: () => void; state: () => { get: ( k: string ) => { first: () => { toJSON: () => { url: string; sizes?: Record< string, { url: string } > } } } } } } } ).wp?.media;
		if ( ! media ) {
			return;
		}
		const frame = media( { title: __( 'Choose a logo', 'digimail-smtp' ), library: { type: 'image' }, multiple: false, button: { text: __( 'Use this image', 'digimail-smtp' ) } } );
		frame.on( 'select', () => {
			const a = frame.state().get( 'selection' ).first().toJSON();
			onChange( a.sizes?.medium?.url ?? a.url );
		} );
		frame.open();
	};
	return (
		<div className="dms-logo-pick">
			<div className="dms-logo-box">{ value ? <img src={ value } alt="" /> : <span className="dms-muted dms-small">{ __( 'No logo: the shop name is shown', 'digimail-smtp' ) }</span> }</div>
			<div className="dms-row">
				<Button size="sm" variant="secondary" onClick={ pick }>{ value ? __( 'Change logo', 'digimail-smtp' ) : __( 'Choose a logo', 'digimail-smtp' ) }</Button>
				{ value && <Button size="sm" variant="ghost" onClick={ () => onChange( '' ) }>{ __( 'Remove', 'digimail-smtp' ) }</Button> }
			</div>
		</div>
	);
}

export function Color( { label, value, onChange, swatches }: { label: string; value: string; onChange: ( v: string ) => void; swatches?: string[] } ) {
	return (
		<div className="dms-field">
			<span className="dms-label">{ label }</span>
			<div className="dms-color">
				<input type="color" value={ value } onChange={ ( e ) => onChange( e.target.value ) } aria-label={ label } />
				<input type="text" value={ value } maxLength={ 7 } onChange={ ( e ) => onChange( e.target.value ) } aria-label={ label } />
				{ swatches && swatches.map( ( c ) => (
					<button key={ c } type="button" className={ `dms-swatch ${ c === value ? 'is-on' : '' }` } style={ { background: c } } aria-label={ c } onClick={ () => onChange( c ) } />
				) ) }
			</div>
		</div>
	);
}

export function Design() {
	const toast = useToast();
	const [ info, setInfo ] = useState< DesignInfo | null >( null );
	const [ s, setS ] = useState< DesignSettings | null >( null );
	const [ saved, setSaved ] = useState( '' );
	const [ err, setErr ] = useState( '' );
	const [ type, setType ] = useState( '' );
	const [ device, setDevice ] = useState< 'desktop' | 'mobile' >( 'desktop' );
	const [ before, setBefore ] = useState( false );
	const [ html, setHtml ] = useState( '' );
	const [ subject, setSubject ] = useState( '' );
	const [ perr, setPerr ] = useState( '' );
	const [ loading, setLoading ] = useState( false );
	const [ busy, setBusy ] = useState< string | null >( null );
	const [ to, setTo ] = useState( '' );
	const seq = useRef( 0 );

	useEffect( () => {
		call< DesignInfo >( 'design' ).then( ( r ) => {
			setInfo( r );
			setS( r.settings );
			setSaved( JSON.stringify( r.settings ) );
			setType( r.types.find( ( t ) => t.id === 'WC_Email_Customer_Processing_Order' )?.id ?? r.types[ 0 ]?.id ?? '' );
		} ).catch( ( e ) => setErr( ( e as Error ).message ) );
		call< { site: { admin_email: string } } >( 'state' ).then( ( r ) => setTo( r.site.admin_email ) ).catch( () => {} );
	}, [] );

	const render = useCallback( async ( settings: DesignSettings, t: string, orig: boolean ) => {
		const n = ++seq.current;
		setLoading( true );
		try {
			const r = await call< { html: string; subject: string } >( 'design/preview', { type: t, settings: { ...settings, enabled: ! orig } } );
			if ( n === seq.current ) {
				setHtml( r.html );
				setSubject( r.subject );
				setPerr( '' );
			}
		} catch ( e ) {
			if ( n === seq.current ) {
				setPerr( ( e as Error ).message );
			}
		} finally {
			if ( n === seq.current ) {
				setLoading( false );
			}
		}
	}, [] );

	useEffect( () => {
		if ( ! s || ! type ) {
			return;
		}
		const h = window.setTimeout( () => render( s, type, before ), 350 );
		return () => window.clearTimeout( h );
	}, [ s, type, before, render ] );

	if ( err ) {
		return <Notice tone="bad">{ err }</Notice>;
	}
	if ( ! info || ! s ) {
		return <div className="dms-skel" style={ { height: 520 } } />;
	}
	const set = < K extends keyof DesignSettings >( k: K, v: DesignSettings[ K ] ) => setS( { ...s, [ k ]: v } );
	const dirty = JSON.stringify( s ) !== saved;
	const palette = Array.from( new Set( [ ...( info.detected.palette ?? [] ), ...SWATCHES ] ) ).slice( 0, 8 );

	const save = async ( next = s ) => {
		setBusy( 'save' );
		try {
			const r = await call< { settings: DesignSettings } >( 'design/save', { settings: next } );
			setS( r.settings );
			setSaved( JSON.stringify( r.settings ) );
			toast( r.settings.enabled ? __( 'Saved. New emails use this design.', 'digimail-smtp' ) : __( 'Saved. The design is off.', 'digimail-smtp' ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};
	const detect = () => {
		const d = info.detected;
		setS( {
			...s,
			logo: d.logo ?? s.logo,
			color: d.color ?? s.color,
			company: d.company ?? s.company,
			email: d.email ?? s.email,
			address: d.address ?? s.address,
		} );
		toast( __( 'Filled in from the website. Check the preview, then save.', 'digimail-smtp' ) );
	};
	const test = async () => {
		setBusy( 'test' );
		try {
			await call( 'design/test', { type, to, settings: { ...s, enabled: true } } );
			toast( __( 'Test email sent. Check the inbox.', 'digimail-smtp' ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};
	const social = ( k: keyof Socials, label: string, ph: string ) => (
		<Field label={ label } htmlFor={ `dms-so-${ k }` }>
			<input id={ `dms-so-${ k }` } type="text" inputMode="url" placeholder={ ph } value={ s.socials[ k ] } onChange={ ( e ) => set( 'socials', { ...s.socials, [ k ]: e.target.value } ) } />
		</Field>
	);

	return (
		<div className="dms-design">
			<div className="dms-design-side">
				<Card>
					<div className="dms-design-on">
						<Toggle checked={ s.enabled } onChange={ ( v ) => save( { ...s, enabled: v } ) } disabled={ busy === 'save' }
							label={ __( 'Use this design for emails', 'digimail-smtp' ) }
							hint={ s.enabled ? __( 'On: new emails go out in this design.', 'digimail-smtp' ) : __( 'Off: emails look as they do now. Design and preview freely, nothing changes until you turn it on.', 'digimail-smtp' ) } />
					</div>
					{ info.conflicts.length > 0 && (
						<Notice tone="wait" title={ sprintf( /* translators: %s: plugin names. */ __( '%s also changes how emails look', 'digimail-smtp' ), info.conflicts.join( ', ' ) ) }>
							{ __( 'Use one email designer at a time: deactivate the other plugin, or leave this design off.', 'digimail-smtp' ) }
						</Notice>
					) }
					{ ! info.woocommerce && <p className="dms-small dms-muted">{ __( 'WooCommerce is not active, so only the other WordPress emails can use the design.', 'digimail-smtp' ) }</p> }
				</Card>

				<Card title={ __( 'Template', 'digimail-smtp' ) }>
					<div className="dms-templates">
						{ TEMPLATES.map( ( t ) => (
							<button key={ t.key } type="button" className={ `dms-tpl ${ s.template === t.key ? 'is-on' : '' }` } onClick={ () => set( 'template', t.key ) } aria-pressed={ s.template === t.key }>
								<Thumb t={ t.key } color={ s.color } />
								<strong>{ t.label }</strong>
								<span>{ t.hint }</span>
							</button>
						) ) }
					</div>
				</Card>

				<Card title={ __( 'Brand', 'digimail-smtp' ) } aside={ <Button size="sm" variant="ghost" onClick={ detect }><Icon name="zap" size={ 14 } /> { __( 'Fill in from the website', 'digimail-smtp' ) }</Button> }>
					<div className="dms-form">
						<div className="dms-field">
							<span className="dms-label">{ __( 'Logo', 'digimail-smtp' ) }</span>
							<LogoPicker value={ s.logo } onChange={ ( v ) => set( 'logo', v ) } />
							{ s.logo && (
								<label className="dms-range">
									<span className="dms-small dms-muted">{ __( 'Width', 'digimail-smtp' ) }</span>
									<input type="range" min={ 60 } max={ 260 } step={ 5 } value={ s.logo_width } onChange={ ( e ) => set( 'logo_width', Number( e.target.value ) ) } />
									<span className="dms-small">{ s.logo_width }px</span>
								</label>
							) }
						</div>
						<Color label={ __( 'Brand colour', 'digimail-smtp' ) } value={ s.color } onChange={ ( v ) => set( 'color', v ) } swatches={ palette } />
						<div className="dms-grid-2">
							<Color label={ __( 'Background', 'digimail-smtp' ) } value={ s.bg } onChange={ ( v ) => set( 'bg', v ) } />
							<Color label={ __( 'Text', 'digimail-smtp' ) } value={ s.text } onChange={ ( v ) => set( 'text', v ) } />
						</div>
						<div className="dms-grid-2">
							<Field label={ __( 'Font', 'digimail-smtp' ) } htmlFor="dms-font">
								<select id="dms-font" value={ s.font } onChange={ ( e ) => set( 'font', e.target.value as DesignSettings[ 'font' ] ) }>
									{ FONTS.map( ( f ) => <option key={ f.key } value={ f.key }>{ f.label }</option> ) }
								</select>
							</Field>
							<div className="dms-field">
								<span className="dms-label">{ __( 'Corners', 'digimail-smtp' ) }</span>
								<label className="dms-range">
									<input type="range" min={ 0 } max={ 24 } value={ s.radius } onChange={ ( e ) => set( 'radius', Number( e.target.value ) ) } aria-label={ __( 'Corners', 'digimail-smtp' ) } />
									<span className="dms-small">{ s.radius }px</span>
								</label>
							</div>
						</div>
					</div>
				</Card>

				<Card title={ __( 'Order emails', 'digimail-smtp' ) }>
					<div className="dms-form">
						<Toggle checked={ s.tracker } onChange={ ( v ) => set( 'tracker', v ) } label={ __( 'Progress bar', 'digimail-smtp' ) } hint={ __( 'Order placed → Processing → Completed, in the customer’s order emails.', 'digimail-smtp' ) } />
						<Toggle checked={ s.cta } onChange={ ( v ) => set( 'cta', v ) } label={ __( 'Button under the order', 'digimail-smtp' ) } hint={ __( 'View your order, Pay for this order, or Open the order in emails to the shop.', 'digimail-smtp' ) } />
						<Toggle checked={ s.images } onChange={ ( v ) => set( 'images', v ) } label={ __( 'Product pictures', 'digimail-smtp' ) } />
					</div>
				</Card>

				<Card title={ __( 'Footer', 'digimail-smtp' ) }>
					<div className="dms-form">
						<Field label={ __( 'Company or shop name', 'digimail-smtp' ) } htmlFor="dms-company"><input id="dms-company" type="text" value={ s.company } onChange={ ( e ) => set( 'company', e.target.value ) } /></Field>
						<Field label={ __( 'Address', 'digimail-smtp' ) } htmlFor="dms-address"><input id="dms-address" type="text" value={ s.address } onChange={ ( e ) => set( 'address', e.target.value ) } /></Field>
						<div className="dms-grid-2">
							<Field label={ __( 'Phone', 'digimail-smtp' ) } htmlFor="dms-phone"><input id="dms-phone" type="text" inputMode="tel" value={ s.phone } onChange={ ( e ) => set( 'phone', e.target.value ) } /></Field>
							<Field label={ __( 'Email', 'digimail-smtp' ) } htmlFor="dms-email"><input id="dms-email" type="email" value={ s.email } onChange={ ( e ) => set( 'email', e.target.value ) } /></Field>
						</div>
						<div className="dms-grid-2">
							{ social( 'facebook', 'Facebook', 'https://facebook.com/…' ) }
							{ social( 'zalo', 'Zalo', 'https://zalo.me/…' ) }
							{ social( 'tiktok', 'TikTok', 'https://tiktok.com/@…' ) }
							{ social( 'instagram', 'Instagram', 'https://instagram.com/…' ) }
						</div>
						{ social( 'youtube', 'YouTube', 'https://youtube.com/@…' ) }
						<Field label={ __( 'Note at the bottom', 'digimail-smtp' ) } hint={ __( 'For example your return policy or opening hours.', 'digimail-smtp' ) } htmlFor="dms-note">
							<textarea id="dms-note" rows={ 2 } value={ s.note } onChange={ ( e ) => set( 'note', e.target.value ) } />
						</Field>
					</div>
				</Card>

				<Card title={ __( 'Which emails', 'digimail-smtp' ) }>
					<div className="dms-form">
						<Toggle checked={ s.woo } onChange={ ( v ) => set( 'woo', v ) } disabled={ ! info.woocommerce } label={ __( 'WooCommerce emails', 'digimail-smtp' ) } hint={ __( 'Orders, invoices, accounts and refunds.', 'digimail-smtp' ) } />
						<Toggle checked={ s.wp } onChange={ ( v ) => set( 'wp', v ) } label={ __( 'Other plain-text WordPress emails', 'digimail-smtp' ) } hint={ __( 'Password resets, new users, form notifications that have no design of their own. Emails other plugins already design are left alone.', 'digimail-smtp' ) } />
					</div>
				</Card>
			</div>

			<div className="dms-design-main">
				<div className="dms-preview-bar">
					<select value={ type } onChange={ ( e ) => setType( e.target.value ) } aria-label={ __( 'Email to preview', 'digimail-smtp' ) }>
						{ info.types.map( ( t ) => <option key={ t.id } value={ t.id }>{ t.title }</option> ) }
					</select>
					<div className="dms-seg">
						<button type="button" className={ device === 'desktop' ? 'is-on' : '' } onClick={ () => setDevice( 'desktop' ) }>{ __( 'Computer', 'digimail-smtp' ) }</button>
						<button type="button" className={ device === 'mobile' ? 'is-on' : '' } onClick={ () => setDevice( 'mobile' ) }>{ __( 'Phone', 'digimail-smtp' ) }</button>
					</div>
					<div className="dms-seg">
						<button type="button" className={ ! before ? 'is-on' : '' } onClick={ () => setBefore( false ) }>{ __( 'New design', 'digimail-smtp' ) }</button>
						<button type="button" className={ before ? 'is-on' : '' } onClick={ () => setBefore( true ) }>{ __( 'As it is now', 'digimail-smtp' ) }</button>
					</div>
					{ loading && <span className="dms-spin" aria-label={ __( 'Loading', 'digimail-smtp' ) } /> }
				</div>
				<div className={ `dms-inbox is-${ device }` }>
					<div className="dms-inbox-head">
						<span className="dms-avatar" style={ { background: s.color } }>{ ( s.company || 'S' ).trim().charAt( 0 ).toUpperCase() }</span>
						<div>
							<strong>{ s.company || __( 'Your shop', 'digimail-smtp' ) }</strong>
							<span>{ subject }</span>
						</div>
					</div>
					{ perr ? <div className="dms-preview-err"><Notice tone="bad">{ perr }</Notice></div> : <iframe title={ __( 'Email preview', 'digimail-smtp' ) } sandbox="allow-popups" srcDoc={ html } /> }
				</div>
				<div className="dms-design-actions">
					<form className="dms-row" onSubmit={ ( e ) => { e.preventDefault(); test(); } }>
						<input type="email" required value={ to } onChange={ ( e ) => setTo( e.target.value ) } aria-label={ __( 'Send to', 'digimail-smtp' ) } />
						<Button type="submit" variant="secondary" busy={ busy === 'test' }><Icon name="send" size={ 14 } /> { __( 'Send a test', 'digimail-smtp' ) }</Button>
					</form>
					<div className="dms-row">
						{ dirty && <Badge tone="wait">{ __( 'Not saved', 'digimail-smtp' ) }</Badge> }
						<Button busy={ busy === 'save' } disabled={ ! dirty } onClick={ () => save() }>{ __( 'Save design', 'digimail-smtp' ) }</Button>
					</div>
				</div>
			</div>
		</div>
	);
}
