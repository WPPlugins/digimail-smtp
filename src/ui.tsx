/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, Fragment, createContext, useCallback, useContext, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';

type Tone = 'ok' | 'wait' | 'bad' | 'muted' | 'info';

export function Badge( { tone = 'muted', children }: { tone?: Tone; children: ReactNode } ) {
	return <span className={ `dms-badge dms-${ tone }` }>{ children }</span>;
}

export function Card( { title, aside, children, className = '' }: { title?: ReactNode; aside?: ReactNode; children: ReactNode; className?: string } ) {
	return (
		<section className={ `dms-card ${ className }` }>
			{ ( title || aside ) && (
				<header className="dms-card-head">
					{ title && <h2>{ title }</h2> }
					{ aside }
				</header>
			) }
			{ children }
		</section>
	);
}

export function Button( {
	children,
	variant = 'primary',
	busy,
	size,
	className = '',
	disabled,
	...rest
}: { children: ReactNode; variant?: 'primary' | 'secondary' | 'ghost' | 'danger'; busy?: boolean; size?: 'sm' | 'lg' | 'block' } & React.ButtonHTMLAttributes< HTMLButtonElement > ) {
	return (
		<button type="button" { ...rest } className={ `dms-btn dms-btn-${ variant } ${ size ? `dms-btn-${ size }` : '' } ${ className }` } disabled={ busy || disabled } aria-busy={ busy || undefined }>
			{ busy && <span className="dms-spin" aria-hidden /> }
			{ children }
		</button>
	);
}

export function Toggle( { checked, onChange, label, hint, disabled }: { checked: boolean; onChange: ( v: boolean ) => void; label: ReactNode; hint?: ReactNode; disabled?: boolean } ) {
	return (
		<label className={ `dms-toggle ${ disabled ? 'is-disabled' : '' }` }>
			<input type="checkbox" role="switch" checked={ checked } disabled={ disabled } onChange={ ( e ) => onChange( e.target.checked ) } />
			<span className="dms-switch" aria-hidden />
			<span className="dms-toggle-text">
				<span>{ label }</span>
				{ hint && <small>{ hint }</small> }
			</span>
		</label>
	);
}

export function Field( { label, hint, children, htmlFor }: { label: ReactNode; hint?: ReactNode; children: ReactNode; htmlFor?: string } ) {
	return (
		<div className="dms-field">
			<label htmlFor={ htmlFor }>{ label }</label>
			{ children }
			{ hint && <small className="dms-hint">{ hint }</small> }
		</div>
	);
}

export function Notice( { tone = 'info', title, children, action }: { tone?: Tone; title?: ReactNode; children?: ReactNode; action?: ReactNode } ) {
	return (
		<div className={ `dms-notice dms-notice-${ tone }` } role={ tone === 'bad' ? 'alert' : undefined }>
			<div>
				{ title && <strong>{ title }</strong> }
				{ children && <div>{ children }</div> }
			</div>
			{ action && <div className="dms-notice-action">{ action }</div> }
		</div>
	);
}

export function Empty( { icon, title, children }: { icon?: ReactNode; title: ReactNode; children?: ReactNode } ) {
	return (
		<div className="dms-empty">
			{ icon && <div className="dms-empty-icon">{ icon }</div> }
			<strong>{ title }</strong>
			{ children && <p>{ children }</p> }
		</div>
	);
}

/** Simple line icons (Lucide shapes, ISC license). */
export function Icon( { name, size = 18 }: { name: string; size?: number } ) {
	const paths: Record< string, ReactNode > = {
		check: <path d="M20 6 9 17l-5-5" />,
		plus: <path d="M12 5v14M5 12h14" />,
		trash: <path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14" />,
		back: <path d="M15 18l-6-6 6-6" />,
		form: (
			<>
				<rect x="3" y="4" width="18" height="16" rx="2" />
				<path d="M7 9h10M7 13h6" />
				<rect x="13" y="12" width="5" height="3" rx="1" />
			</>
		),
		cart: (
			<>
				<circle cx="8" cy="21" r="1" />
				<circle cx="19" cy="21" r="1" />
				<path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12" />
			</>
		),
		mail: (
			<>
				<rect x="2" y="4" width="20" height="16" rx="2" />
				<path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
			</>
		),
		send: (
			<>
				<path d="M14.54 21.69a.5.5 0 0 0 .93-.03l6.5-19a.5.5 0 0 0-.63-.63l-19 6.5a.5.5 0 0 0-.03.93l7.93 3.18a2 2 0 0 1 1.11 1.11z" />
				<path d="m21.85 2.15-10.94 10.94" />
			</>
		),
		list: <path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01" />,
		users: (
			<>
				<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
				<circle cx="9" cy="7" r="4" />
				<path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
			</>
		),
		settings: (
			<>
				<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
				<circle cx="12" cy="12" r="3" />
			</>
		),
		chart: <path d="M3 3v16a2 2 0 0 0 2 2h16M7 16V9M12 16v-5M17 16V6" />,
		tools: <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z" />,
		alert: (
			<>
				<circle cx="12" cy="12" r="10" />
				<path d="M12 8v4M12 16h.01" />
			</>
		),
		x: <path d="M18 6 6 18M6 6l12 12" />,
		external: <path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />,
		refresh: <path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8M21 3v5h-5M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16M8 16H3v5" />,
		shield: <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" />,
		globe: (
			<>
				<circle cx="12" cy="12" r="10" />
				<path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20M2 12h20" />
			</>
		),
		zap: <path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z" />,
		eye: (
			<>
				<path d="M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0" />
				<circle cx="12" cy="12" r="3" />
			</>
		),
		clock: (
			<>
				<circle cx="12" cy="12" r="10" />
				<path d="M12 6v6l4 2" />
			</>
		),
		search: (
			<>
				<circle cx="11" cy="11" r="8" />
				<path d="m21 21-4.3-4.3" />
			</>
		),
		paperclip: <path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48" />,
		copy: (
			<>
				<rect x="8" y="8" width="14" height="14" rx="2" />
				<path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2" />
			</>
		),
		bell: <path d="M10.27 21a2 2 0 0 0 3.46 0M3.26 15.33A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.67C19.41 13.96 18 12.5 18 8A6 6 0 0 0 6 8c0 4.5-1.41 5.96-2.74 7.33" />,
		download: <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3" />,
		palette: (
			<>
				<path d="M12 22a10 10 0 1 1 10-10c0 2.2-1.8 3.5-4 3.5h-1.6a1.9 1.9 0 0 0-1.4 3.2A2 2 0 0 1 13.6 22z" />
				<circle cx="7.5" cy="10.5" r="1" fill="currentColor" />
				<circle cx="11" cy="6.5" r="1" fill="currentColor" />
				<circle cx="16" cy="8" r="1" fill="currentColor" />
			</>
		),
	};
	return (
		<svg className="dms-icon" width={ size } height={ size } viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
			{ paths[ name ] }
		</svg>
	);
}

/** Right-side panel. */
export function Drawer( { open, onClose, title, children }: { open: boolean; onClose: () => void; title: ReactNode; children: ReactNode } ) {
	const ref = useRef< HTMLDivElement >( null );
	useEffect( () => {
		if ( ! open ) {
			return;
		}
		const k = ( e: KeyboardEvent ) => e.key === 'Escape' && onClose();
		document.addEventListener( 'keydown', k );
		ref.current?.focus();
		return () => document.removeEventListener( 'keydown', k );
	}, [ open, onClose ] );
	if ( ! open ) {
		return null;
	}
	return (
		<div className="dms-drawer-back" onClick={ ( e ) => e.target === e.currentTarget && onClose() }>
			<div className="dms-drawer" role="dialog" aria-modal="true" tabIndex={ -1 } ref={ ref }>
				<header>
					<h2>{ title }</h2>
					<button type="button" className="dms-icon-btn" onClick={ onClose } aria-label={ __( 'Close', 'digimail-smtp' ) }>
						<Icon name="x" />
					</button>
				</header>
				<div className="dms-drawer-body">{ children }</div>
			</div>
		</div>
	);
}

type ToastFn = ( msg: string, tone?: 'ok' | 'bad' ) => void;
const ToastCtx = createContext< ToastFn >( () => {} );
export const useToast = () => useContext( ToastCtx );

export function ToastProvider( { children }: { children: ReactNode } ) {
	const [ items, setItems ] = useState< { id: number; msg: string; tone: 'ok' | 'bad' }[] >( [] );
	const show = useCallback< ToastFn >( ( msg, tone = 'ok' ) => {
		const id = Date.now() + Math.random();
		setItems( ( x ) => [ ...x, { id, msg, tone } ] );
		setTimeout( () => setItems( ( x ) => x.filter( ( t ) => t.id !== id ) ), 4500 );
	}, [] );
	return (
		<ToastCtx.Provider value={ show }>
			{ children }
			<div className="dms-toasts" role="status" aria-live="polite">
				{ items.map( ( t ) => (
					<div key={ t.id } className={ `dms-toast dms-toast-${ t.tone }` }>
						<Icon name={ t.tone === 'ok' ? 'check' : 'alert' } size={ 16 } />
						{ t.msg }
					</div>
				) ) }
			</div>
		</ToastCtx.Provider>
	);
}

/** Copies text; works without the async clipboard API (plain HTTP admin). */
export async function copyText( text: string ) {
	try {
		await navigator.clipboard.writeText( text );
		return true;
	} catch {
		const t = document.createElement( 'textarea' );
		t.value = text;
		t.style.position = 'fixed';
		t.style.opacity = '0';
		document.body.appendChild( t );
		t.select();
		const ok = document.execCommand( 'copy' );
		t.remove();
		return ok;
	}
}
