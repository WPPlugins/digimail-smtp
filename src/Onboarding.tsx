/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, createInterpolateElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call, type State } from './api';
import { Button, Icon, Notice } from './ui';

/** Six boxes for the code, with paste and auto-advance. */
function CodeInput( { value, onChange, onDone, disabled }: { value: string; onChange: ( v: string ) => void; onDone: ( v: string ) => void; disabled?: boolean } ) {
	const refs = useRef< ( HTMLInputElement | null )[] >( [] );
	useEffect( () => refs.current[ 0 ]?.focus(), [] );
	const set = ( i: number, ch: string ) => {
		const digits = ch.replace( /\D/g, '' );
		if ( digits.length > 1 ) {
			const v = ( value.slice( 0, i ) + digits ).slice( 0, 6 );
			onChange( v );
			refs.current[ Math.min( v.length, 5 ) ]?.focus();
			if ( v.length === 6 ) {
				onDone( v );
			}
			return;
		}
		const arr = value.padEnd( 6, ' ' ).split( '' );
		arr[ i ] = digits || ' ';
		const v = arr.join( '' ).replace( /\s+$/, '' );
		onChange( v );
		if ( digits && i < 5 ) {
			refs.current[ i + 1 ]?.focus();
		}
		if ( v.replace( /\s/g, '' ).length === 6 ) {
			onDone( v.replace( /\s/g, '' ) );
		}
	};
	return (
		<div className="dms-code" role="group" aria-label={ __( '6-digit code', 'digimail-smtp' ) }>
			{ [ 0, 1, 2, 3, 4, 5 ].map( ( i ) => (
				<input
					key={ i }
					ref={ ( el ) => ( refs.current[ i ] = el ) }
					inputMode="numeric"
					autoComplete={ i === 0 ? 'one-time-code' : 'off' }
					maxLength={ 6 }
					aria-label={ sprintf( /* translators: %d: position of the digit, 1 to 6. */ __( 'Digit %d', 'digimail-smtp' ), i + 1 ) }
					value={ ( value[ i ] ?? '' ).trim() }
					disabled={ disabled }
					onChange={ ( e ) => set( i, e.target.value ) }
					onKeyDown={ ( e ) => {
						if ( e.key === 'Backspace' && ! ( value[ i ] ?? '' ).trim() && i > 0 ) {
							refs.current[ i - 1 ]?.focus();
						}
					} }
				/>
			) ) }
		</div>
	);
}

export function Onboarding( { state, reload }: { state: State; reload: () => Promise< void > } ) {
	const [ step, setStep ] = useState< 'email' | 'code' >( state.pending ? 'code' : 'email' );
	const [ email, setEmail ] = useState( state.pending ?? state.site.user_email ?? '' );
	const [ code, setCode ] = useState( '' );
	const [ busy, setBusy ] = useState< string | null >( null );
	const [ err, setErr ] = useState( '' );
	const [ wait, setWait ] = useState( 0 );

	useEffect( () => {
		if ( wait <= 0 ) {
			return;
		}
		const t = setTimeout( () => setWait( wait - 1 ), 1000 );
		return () => clearTimeout( t );
	}, [ wait ] );

	const start = async () => {
		setBusy( 'start' );
		setErr( '' );
		try {
			await call( 'connect/start', { email } );
			setStep( 'code' );
			setCode( '' );
			setWait( 45 );
		} catch ( e ) {
			setErr( ( e as Error ).message );
		} finally {
			setBusy( null );
		}
	};
	const verify = async ( c: string ) => {
		setBusy( 'verify' );
		setErr( '' );
		try {
			await call( 'connect/verify', { code: c } );
			await reload();
		} catch ( e ) {
			setErr( ( e as Error ).message );
			setCode( '' );
		} finally {
			setBusy( null );
		}
	};
	const approve = async () => {
		setBusy( 'approve' );
		try {
			const r = await call< { url: string } >( 'connect/url' );
			window.location.href = r.url;
		} catch ( e ) {
			setErr( ( e as Error ).message );
			setBusy( null );
		}
	};

	const strong = { strong: <strong /> };
	return (
		<div className="dms-onboard">
			<div className="dms-onboard-pitch">
				<span className="dms-eyebrow">DigiMail SMTP</span>
				<h1>{ __( 'Send email from your website now, no SMTP setup', 'digimail-smtp' ) }</h1>
				<p className="dms-lead">{ __( 'Enter your email, type the 6-digit code, done. Order emails, contact forms and password resets go through DigiMail’s professional mail servers instead of the mail() function that often lands in spam.', 'digimail-smtp' ) }</p>
				<ul className="dms-points">
					<li><Icon name="zap" /><span>{ createInterpolateElement( __( '<strong>Working in 30 seconds.</strong> No host, port, app password or API key.', 'digimail-smtp' ), strong ) }</span></li>
					<li><Icon name="eye" /><span>{ createInterpolateElement( __( '<strong>Know whether email arrives.</strong> A log of every email: delivered, bounced, opened, with the reason for errors.', 'digimail-smtp' ), strong ) }</span></li>
					<li><Icon name="shield" /><span>{ createInterpolateElement( __( '<strong>No lost email.</strong> Automatic retries on network errors, with your old SMTP server as backup.', 'digimail-smtp' ), strong ) }</span></li>
					<li><Icon name="globe" /><span>{ createInterpolateElement( __( '<strong>Manage all your websites</strong> in one account on digimail.vn.', 'digimail-smtp' ), strong ) }</span></li>
				</ul>
				{ state.conflicts.length > 0 && (
					/* translators: %s: names of other active SMTP plugins. */
					<Notice tone="wait" title={ sprintf( __( '%s is active', 'digimail-smtp' ), state.conflicts.map( ( c ) => c.name ).join( ', ' ) ) }>
						{ __( 'After connecting, open Tools to import the old settings (the old SMTP server becomes the backup connection), then deactivate the other plugin.', 'digimail-smtp' ) }
					</Notice>
				) }
			</div>

			<div className="dms-card dms-onboard-card">
				{ step === 'email' ? (
					<form onSubmit={ ( e ) => { e.preventDefault(); start(); } }>
						<div className="dms-step"><span>1</span> { __( 'Enter your email', 'digimail-smtp' ) }</div>
						<h2>{ __( 'Start sending email', 'digimail-smtp' ) }</h2>
						<p className="dms-muted">{ __( 'We send a 6-digit code to this email to confirm it. If you have no DigiMail account yet, a free one is created for you.', 'digimail-smtp' ) }</p>
						<div className="dms-field">
							<label htmlFor="dms-email">{ __( 'Email', 'digimail-smtp' ) }</label>
							<input id="dms-email" type="email" required value={ email } onChange={ ( e ) => setEmail( e.target.value ) } placeholder={ __( 'you@company.com', 'digimail-smtp' ) } autoComplete="email" />
						</div>
						{ err && <p className="dms-error" role="alert">{ err }</p> }
						<Button type="submit" busy={ busy === 'start' } size="lg">
							{ __( 'Send confirmation code', 'digimail-smtp' ) }
						</Button>
						<div className="dms-or"><span>{ __( 'or', 'digimail-smtp' ) }</span></div>
						<Button variant="secondary" onClick={ approve } busy={ busy === 'approve' } size="block">
							{ __( 'Have a DigiMail account? Log in and connect', 'digimail-smtp' ) }
						</Button>
						<p className="dms-fine">{ createInterpolateElement(
							__( 'Once connected, your website’s email goes through DigiMail servers (api.digimail.vn) to reach recipients. By connecting you agree to the <terms>Terms of Service</terms> and <privacy>Privacy Policy</privacy>.', 'digimail-smtp' ),
							{
								terms: <a href={ `${ state.env.app }/dieu-khoan` } target="_blank" rel="noreferrer" />,
								privacy: <a href={ `${ state.env.app }/chinh-sach-bao-mat` } target="_blank" rel="noreferrer" />,
							}
						) }</p>
					</form>
				) : (
					<form onSubmit={ ( e ) => { e.preventDefault(); verify( code ); } }>
						<div className="dms-step"><span>2</span> { __( 'Enter the code', 'digimail-smtp' ) }</div>
						<h2>{ __( 'Check your inbox', 'digimail-smtp' ) }</h2>
						<p className="dms-muted">{ createInterpolateElement(
							sprintf( /* translators: %s: email address the code was sent to. */ __( 'The 6-digit code was sent to <strong>%s</strong>. Not there? Check Spam or Promotions.', 'digimail-smtp' ), email ),
							strong
						) }</p>
						<CodeInput value={ code } onChange={ setCode } onDone={ verify } disabled={ busy === 'verify' } />
						{ err && <p className="dms-error" role="alert">{ err }</p> }
						<Button type="submit" busy={ busy === 'verify' } disabled={ code.replace( /\s/g, '' ).length < 6 } size="lg">
							{ __( 'Confirm and connect', 'digimail-smtp' ) }
						</Button>
						<div className="dms-row-between">
							<button type="button" className="dms-link" onClick={ () => { setStep( 'email' ); setErr( '' ); } }>{ __( 'Change email', 'digimail-smtp' ) }</button>
							<button type="button" className="dms-link" disabled={ wait > 0 || busy !== null } onClick={ start }>
								{ wait > 0
									? sprintf( /* translators: %d: seconds until the code can be sent again. */ __( 'Resend code in %d s', 'digimail-smtp' ), wait )
									: __( 'Resend code', 'digimail-smtp' ) }
							</button>
						</div>
					</form>
				) }
			</div>
		</div>
	);
}
