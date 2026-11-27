/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, createInterpolateElement, Fragment, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call, type State } from './api';
import { Button, Card, Field, Icon, Notice } from './ui';

type Result = { ok: boolean; via: 'digimail' | 'backup'; queued: boolean; took_ms: number; from: { email?: string; name?: string } };

export function TestSend( { state, go }: { state: State; go: ( t: string ) => void } ) {
	const [ to, setTo ] = useState( state.site.user_email );
	const [ format, setFormat ] = useState< 'html' | 'text' >( 'html' );
	const [ busy, setBusy ] = useState( false );
	const [ res, setRes ] = useState< Result | null >( null );
	const [ err, setErr ] = useState( '' );

	const send = async () => {
		setBusy( true );
		setErr( '' );
		setRes( null );
		try {
			setRes( await call< Result >( 'test', { to, format } ) );
		} catch ( e ) {
			setErr( ( e as Error ).message );
		} finally {
			setBusy( false );
		}
	};

	return (
		<div className="dms-grid-main">
			<Card title={ __( 'Send a test email', 'digimail-smtp' ) }>
				{ state.interceptors.length > 0 && (
					<Notice tone="bad" title={ sprintf( /* translators: %s: plugin names. */ __( '%s is taking over wp_mail()', 'digimail-smtp' ), state.interceptors.join( ', ' ) ) }>
						{ __( 'Your website’s emails stop at that plugin and never reach DigiMail. Deactivate it on the Plugins page.', 'digimail-smtp' ) }
					</Notice>
				) }
				<form className="dms-form" onSubmit={ ( e ) => { e.preventDefault(); send(); } }>
					<p className="dms-muted">{ __( 'The test goes through the same wp_mail() function your website and plugins use, so if it works, order emails and contact forms work too.', 'digimail-smtp' ) }</p>
					<Field label={ __( 'Send to', 'digimail-smtp' ) } htmlFor="dms-to">
						<input id="dms-to" type="email" required value={ to } onChange={ ( e ) => setTo( e.target.value ) } />
					</Field>
					<div className="dms-field">
						<span className="dms-label">{ __( 'Format', 'digimail-smtp' ) }</span>
						<div className="dms-seg">
							<button type="button" className={ format === 'html' ? 'is-on' : '' } onClick={ () => setFormat( 'html' ) }>HTML</button>
							<button type="button" className={ format === 'text' ? 'is-on' : '' } onClick={ () => setFormat( 'text' ) }>{ __( 'Plain text', 'digimail-smtp' ) }</button>
						</div>
					</div>
					<div><Button type="submit" busy={ busy }><Icon name="send" size={ 16 } /> { __( 'Send test email', 'digimail-smtp' ) }</Button></div>
				</form>
				{ res && (
					<Notice tone="ok" title={ res.via === 'backup' ? __( 'Sent through the backup server', 'digimail-smtp' ) : __( 'Sent. Check your inbox.', 'digimail-smtp' ) }
						action={ res.via === 'digimail' && <Button variant="secondary" size="sm" onClick={ () => go( 'logs' ) }>{ __( 'See status', 'digimail-smtp' ) }</Button> }>
						{ sprintf(
							/* translators: 1: sender name, 2: sender email, 3: seconds taken. */
							__( 'Sent from %1$s <%2$s> in %3$s seconds. The Delivered status shows in the email log a few seconds later.', 'digimail-smtp' ),
							res.from?.name ?? '', res.from?.email ?? '', ( res.took_ms / 1000 ).toFixed( 1 )
						) }
					</Notice>
				) }
				{ err && (
					<Notice tone="bad" title={ __( 'The email was not sent', 'digimail-smtp' ) }>
						{ err }
					</Notice>
				) }
			</Card>
			<Card title={ __( 'No email?', 'digimail-smtp' ) }>
				<ul className="dms-checklist">
					<li>{ createInterpolateElement( __( 'Check the <strong>Spam</strong> folder and the Gmail <strong>Promotions</strong> tab.', 'digimail-smtp' ), { strong: <strong /> } ) }</li>
					<li>{ createInterpolateElement( __( 'Open the <a>email log</a> and click the email to see whether the receiving server accepted or bounced it, and why.', 'digimail-smtp' ), { a: <button type="button" className="dms-link" onClick={ () => go( 'logs' ) } /> } ) }</li>
					<li>{ __( 'Sending from the shared address? Verify your own domain so Gmail and Outlook trust your email more.', 'digimail-smtp' ) }</li>
					<li>{ __( 'Some company networks block outside email: try a Gmail address.', 'digimail-smtp' ) }</li>
				</ul>
			</Card>
		</div>
	);
}
