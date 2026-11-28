/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, createInterpolateElement, Fragment, createRoot, render, useCallback, useEffect, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { call, type State } from './api';
import { Onboarding } from './Onboarding';
import { Overview } from './Overview';
import { Logs } from './Logs';
import { Entries } from './Entries';
import { TestSend } from './TestSend';
import { Settings } from './Settings';
import { Tools } from './Tools';
import { Design } from './Design';
import { Shop } from './Shop';
import { Forms } from './Forms';
import { Badge, Button, Icon, Notice, ToastProvider, useToast } from './ui';
import './style.css';

declare global {
	interface Window {
		digimailSmtp?: { flash: { ok: boolean; message: string } | null; logo: string; version: string; locale: string };
	}
}

const TABS = [
	{ key: 'overview', label: __( 'Overview', 'digimail-smtp' ), icon: 'chart' },
	{ key: 'logs', label: __( 'Email log', 'digimail-smtp' ), icon: 'list' },
	{ key: 'contacts', label: __( 'Customers', 'digimail-smtp' ), icon: 'users' },
	{ key: 'forms', label: __( 'Signup forms', 'digimail-smtp' ), icon: 'form' },
	{ key: 'test', label: __( 'Test email', 'digimail-smtp' ), icon: 'send' },
	{ key: 'design', label: __( 'Email design', 'digimail-smtp' ), icon: 'palette' },
	{ key: 'shop', label: __( 'Shop', 'digimail-smtp' ), icon: 'cart' },
	{ key: 'settings', label: __( 'Settings', 'digimail-smtp' ), icon: 'settings' },
	{ key: 'tools', label: __( 'Tools', 'digimail-smtp' ), icon: 'tools' },
];

const tabFromHash = () => {
	const h = window.location.hash.replace( '#', '' );
	return TABS.some( ( t ) => t.key === h ) ? h : 'overview';
};

function App() {
	const toast = useToast();
	const [ state, setState ] = useState< State | null >( null );
	const [ err, setErr ] = useState( '' );
	const [ tab, setTab ] = useState( tabFromHash );
	const [ welcome, setWelcome ] = useState( false );

	const load = useCallback( async ( refresh = false ) => {
		try {
			setState( await call< State >( `state${ refresh ? '?refresh=1' : '' }` ) );
			setErr( '' );
		} catch ( e ) {
			setErr( ( e as Error ).message );
		}
	}, [] );
	useEffect( () => {
		load();
		const f = window.digimailSmtp?.flash;
		if ( f ) {
			toast( f.message, f.ok ? 'ok' : 'bad' );
		}
	}, [ load, toast ] );
	useEffect( () => {
		const on = () => setTab( tabFromHash() );
		window.addEventListener( 'hashchange', on );
		return () => window.removeEventListener( 'hashchange', on );
	}, [] );
	const go = ( t: string ) => {
		window.location.hash = t;
		setTab( t );
		window.scrollTo( { top: 0 } );
	};

	if ( err && ! state ) {
		return <div className="dms"><Notice tone="bad" title={ __( 'DigiMail SMTP could not load', 'digimail-smtp' ) }>{ err }</Notice></div>;
	}
	if ( ! state ) {
		return <div className="dms"><div className="dms-skel" style={ { height: 420 } } /></div>;
	}
	if ( ! state.connected ) {
		return (
			<div className="dms">
				<Onboarding state={ state } reload={ async () => { await load( true ); setWelcome( true ); go( 'overview' ); } } />
			</div>
		);
	}
	const sender = state.status.sender;
	return (
		<div className="dms">
			<header className="dms-top">
				<div className="dms-brand">
					<img src={ window.digimailSmtp?.logo } alt="" width={ 30 } height={ 30 } />
					<div>
						<strong>DigiMail SMTP</strong>
						<span>{ state.revoked ? <Badge tone="bad">{ __( 'Disconnected', 'digimail-smtp' ) }</Badge> : <Badge tone="ok">{ _x( 'Active', 'connection status', 'digimail-smtp' ) }</Badge> }</span>
					</div>
				</div>
				<nav className="dms-tabs" aria-label="DigiMail SMTP">
					{ TABS.filter( ( t ) => t.key !== 'shop' || state.capture.woocommerce ).map( ( t ) => (
						<a key={ t.key } href={ `#${ t.key }` } className={ tab === t.key ? 'is-on' : '' } aria-current={ tab === t.key ? 'page' : undefined } onClick={ ( e ) => { e.preventDefault(); go( t.key ); } }>
							<Icon name={ t.icon } size={ 16 } />{ t.label }
							{ t.key === 'logs' && state.queue.failed > 0 && <span className="dms-count">{ state.queue.failed }</span> }
						</a>
					) ) }
				</nav>
			</header>
			{ state.revoked && (
				<Notice tone="bad" title={ __( 'This website was disconnected on digimail.vn', 'digimail-smtp' ) } action={ <Button onClick={ async () => { await call( 'disconnect', {} ); load( true ); } }>{ __( 'Reconnect', 'digimail-smtp' ) }</Button> }>
					{ state.settings.backup.enabled ? __( 'Email is not going through DigiMail. The backup server is sending it.', 'digimail-smtp' ) : __( 'Email is not going through DigiMail.', 'digimail-smtp' ) }
				</Notice>
			) }
			{ welcome && sender && (
				<div className="dms-welcome">
					<div className="dms-welcome-icon"><Icon name="check" size={ 28 } /></div>
					<div>
						<h2>{ __( 'Done! This website can send email now.', 'digimail-smtp' ) }</h2>
						<p>{ createInterpolateElement(
							sprintf( /* translators: %s: sender email address. */ __( 'Email will be sent from <strong>%s</strong>. Send a test email to make sure everything works.', 'digimail-smtp' ), sender.email ),
							{ strong: <strong /> }
						) }</p>
					</div>
					<Button onClick={ () => { setWelcome( false ); go( 'test' ); } }><Icon name="send" size={ 16 } /> { __( 'Send a test email', 'digimail-smtp' ) }</Button>
					<button type="button" className="dms-icon-btn" aria-label={ __( 'Close', 'digimail-smtp' ) } onClick={ () => setWelcome( false ) }><Icon name="x" /></button>
				</div>
			) }
			<main>
				{ tab === 'overview' && <Overview state={ state } go={ go } /> }
				{ tab === 'logs' && <Logs reload={ () => load() } /> }
				{ tab === 'contacts' && <Entries state={ state } go={ go } /> }
				{ tab === 'test' && <TestSend state={ state } go={ go } /> }
				{ tab === 'design' && <Design /> }
				{ tab === 'shop' && <Shop /> }
				{ tab === 'forms' && <Forms /> }
				{ tab === 'settings' && <Settings state={ state } setState={ setState } /> }
				{ tab === 'tools' && <Tools state={ state } setState={ setState } /> }
			</main>
			<footer className="dms-foot">DigiMail SMTP { state.env.plugin } · <a href={ state.env.app } target="_blank" rel="noreferrer">digimail.vn</a></footer>
		</div>
	);
}

const el = document.getElementById( 'digimail-smtp-app' );
if ( el ) {
	const app = (
		<ToastProvider>
			<App />
		</ToastProvider>
	);
	// createRoot exists from WordPress 6.2; older versions use render.
	if ( typeof createRoot === 'function' ) {
		createRoot( el ).render( app );
	} else {
		render( app, el );
	}
}
