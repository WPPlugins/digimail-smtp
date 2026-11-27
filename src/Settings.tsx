/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, createInterpolateElement, Fragment, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call, type Settings as S, type State } from './api';
import { Badge, Button, Card, Field, Icon, Notice, Toggle, useToast } from './ui';
import { Capture } from './Capture';
import { GuardCard } from './Guard';
import { DomainCard } from './Domain';
import { AlertsCard } from './Alerts';

export function Settings( { state, setState }: { state: State; setState: ( s: State ) => void } ) {
	const toast = useToast();
	const [ s, setS ] = useState< S >( state.settings );
	const [ busy, setBusy ] = useState< string | null >( null );
	const sender = state.status.sender;
	const verified = sender?.verified_domains ?? [];
	const [ fromEmail, setFromEmail ] = useState( sender?.mode === 'domain' ? sender.email : '' );
	const [ testTo, setTestTo ] = useState( state.site.user_email );
	const dirty = JSON.stringify( s ) !== JSON.stringify( state.settings );

	const save = async ( patch?: Partial< S >, msg = __( 'Settings saved.', 'digimail-smtp' ) ) => {
		setBusy( 'save' );
		try {
			const next = await call< State >( 'settings', patch ?? s );
			setState( next );
			setS( next.settings );
			toast( msg );
			return true;
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
			return false;
		} finally {
			setBusy( null );
		}
	};
	const saveSender = async () => {
		setBusy( 'sender' );
		try {
			const next = await call< State >( 'sender', { from_email: fromEmail, from_name: s.from_name } );
			setState( next );
			await save( { from_name: s.from_name, force_from_name: s.force_from_name }, __( 'Sender saved.', 'digimail-smtp' ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};
	const testBackup = async () => {
		if ( dirty && ! ( await save() ) ) {
			return;
		}
		setBusy( 'backup' );
		try {
			await call( 'backup/test', { to: testTo } );
			toast( sprintf( /* translators: %s: email address. */ __( 'The backup server sent an email to %s.', 'digimail-smtp' ), testTo ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};
	const disconnect = async () => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( __( 'Disconnect DigiMail? The website will go back to sending email through your hosting server (or the backup server, if set).', 'digimail-smtp' ) ) ) {
			return;
		}
		setBusy( 'disconnect' );
		await call( 'disconnect', {} );
		window.location.reload();
	};

	const groups = Object.entries( state.controls ).reduce< Record< string, [ string, { label: string; hint: string } ][] > >( ( acc, [ k, v ] ) => {
		( acc[ v.group ] = acc[ v.group ] ?? [] ).push( [ k, v ] );
		return acc;
	}, {} );
	const b = s.backup;
	const setB = ( patch: Partial< S[ 'backup' ] > ) => setS( { ...s, backup: { ...b, ...patch } } );

	return (
		<div className="dms-grid-main">
			<div className="dms-col">
				<Card title={ __( 'Sender', 'digimail-smtp' ) }>
					<div className="dms-form">
						<Field label={ __( 'Sender name', 'digimail-smtp' ) } htmlFor="dms-name" hint={ __( 'Leave empty to use the website name. Recipients see this name in their inbox.', 'digimail-smtp' ) }>
							<input id="dms-name" value={ s.from_name } placeholder={ sender?.name ?? state.site.name } onChange={ ( e ) => setS( { ...s, from_name: e.target.value } ) } />
						</Field>
						<Toggle checked={ s.force_from_name } onChange={ ( v ) => setS( { ...s, force_from_name: v } ) } label={ __( 'Always use this name', 'digimail-smtp' ) } hint={ __( 'Even when another plugin (WooCommerce, a contact form) sets its own sender name.', 'digimail-smtp' ) } />
						<Field label={ __( 'Sender email', 'digimail-smtp' ) } htmlFor="dms-from" hint={ verified.length ? __( 'Only addresses on domains verified in DigiMail can be used.', 'digimail-smtp' ) : __( 'Verify your domain on digimail.vn to send from your company email.', 'digimail-smtp' ) }>
							{ verified.length ? (
								<select id="dms-from" value={ fromEmail } onChange={ ( e ) => setFromEmail( e.target.value ) }>
									<option value="">{ sprintf(
										/* translators: %s: email address chosen automatically. */
										__( 'Automatic (%s)', 'digimail-smtp' ),
										sender?.mode === 'domain' ? sender.email : `noreply@${ verified[ 0 ] }`
									) }</option>
									{ verified.flatMap( ( d ) => [ 'noreply', 'thongbao', 'lienhe', 'hotro', 'donhang' ].map( ( l ) => `${ l }@${ d }` ) ).map( ( e ) => <option key={ e } value={ e }>{ e }</option> ) }
									{ fromEmail && ! verified.flatMap( ( d ) => [ 'noreply', 'thongbao', 'lienhe', 'hotro', 'donhang' ].map( ( l ) => `${ l }@${ d }` ) ).includes( fromEmail ) && <option value={ fromEmail }>{ fromEmail }</option> }
								</select>
							) : (
								<div className="dms-readonly">{ sender?.email } <Badge tone="wait">{ __( 'Shared address', 'digimail-smtp' ) }</Badge></div>
							) }
						</Field>
						{ sender?.mode === 'shared' && <p className="dms-small dms-muted">{ createInterpolateElement(
							sprintf( /* translators: %s: reply-to email address. */ __( 'Replies go to <strong>%s</strong>.', 'digimail-smtp' ), sender.reply_to ?? state.site.admin_email ),
							{ strong: <strong /> }
						) }</p> }
						<div><Button busy={ busy === 'sender' } onClick={ saveSender }>{ __( 'Save sender', 'digimail-smtp' ) }</Button></div>
					</div>
				</Card>

				<DomainCard state={ state } setState={ setState } />

				<AlertsCard />

				<Card title={ __( 'Sending email', 'digimail-smtp' ) }>
					<div className="dms-form">
						<Toggle checked={ s.queue } onChange={ ( v ) => setS( { ...s, queue: v } ) } label={ __( 'Background sending', 'digimail-smtp' ) }
							hint={ __( 'Checkout and contact forms do not wait for email: messages are queued and sent right after. Recommended for online shops.', 'digimail-smtp' ) } />
						{ s.queue && ! state.env.cron && <Notice tone="wait">{ createInterpolateElement( __( 'WP-Cron is off (DISABLE_WP_CRON). A server cron job must call wp-cron.php every minute, or run <code>wp digimail queue</code>.', 'digimail-smtp' ), { code: <code /> } ) }</Notice> }
					</div>
				</Card>

				<GuardCard state={ state } s={ s } setS={ setS } />

				<Capture state={ state } s={ s } setS={ setS } />

				<Card title={ __( 'Backup connection', 'digimail-smtp' ) } aside={ b.enabled ? <Badge tone="ok">{ __( 'On', 'digimail-smtp' ) }</Badge> : <Badge>{ __( 'Off', 'digimail-smtp' ) }</Badge> }>
					<div className="dms-form">
						<p className="dms-muted dms-small">{ __( 'When DigiMail cannot send (network down, quota used up), the plugin sends through this SMTP server so no email is lost. Your hosting SMTP, Gmail or Microsoft 365 all work.', 'digimail-smtp' ) }</p>
						<Toggle checked={ b.enabled } onChange={ ( v ) => setB( { enabled: v } ) } label={ __( 'Turn on backup connection', 'digimail-smtp' ) } />
						{ b.enabled && (
							<>
								<div className="dms-two">
									<Field label={ __( 'SMTP server', 'digimail-smtp' ) } htmlFor="dms-bh"><input id="dms-bh" value={ b.host } onChange={ ( e ) => setB( { host: e.target.value } ) } placeholder="smtp.gmail.com" /></Field>
									<Field label={ __( 'Port', 'digimail-smtp' ) } htmlFor="dms-bp"><input id="dms-bp" type="number" value={ b.port } onChange={ ( e ) => setB( { port: Number( e.target.value ) } ) } /></Field>
								</div>
								<div className="dms-field">
									<span className="dms-label">{ __( 'Encryption', 'digimail-smtp' ) }</span>
									<div className="dms-seg">
										{ ( [ [ 'tls', 'TLS (587)' ], [ 'ssl', 'SSL (465)' ], [ 'none', __( 'None', 'digimail-smtp' ) ] ] as const ).map( ( [ k, l ] ) => (
											<button key={ k } type="button" className={ b.encryption === k ? 'is-on' : '' } onClick={ () => setB( { encryption: k, port: k === 'ssl' ? 465 : k === 'tls' ? 587 : 25 } ) }>{ l }</button>
										) ) }
									</div>
								</div>
								<div className="dms-two">
									<Field label={ __( 'Username', 'digimail-smtp' ) } htmlFor="dms-bu"><input id="dms-bu" value={ b.username } autoComplete="off" onChange={ ( e ) => setB( { username: e.target.value } ) } /></Field>
									<Field label={ __( 'Password', 'digimail-smtp' ) } htmlFor="dms-bpw" hint={ __( 'Encrypted when saved.', 'digimail-smtp' ) }><input id="dms-bpw" type="password" autoComplete="new-password" value={ b.password } onChange={ ( e ) => setB( { password: e.target.value } ) } /></Field>
								</div>
								<Field label={ __( 'From email on this server', 'digimail-smtp' ) } htmlFor="dms-bf" hint={ __( 'Leave empty to use the SMTP username.', 'digimail-smtp' ) }><input id="dms-bf" type="email" value={ b.from_email } onChange={ ( e ) => setB( { from_email: e.target.value } ) } /></Field>
								<div className="dms-inline">
									<input type="email" aria-label={ __( 'Send a test email to', 'digimail-smtp' ) } value={ testTo } onChange={ ( e ) => setTestTo( e.target.value ) } />
									<Button variant="secondary" busy={ busy === 'backup' } onClick={ testBackup }>{ __( 'Save and send test', 'digimail-smtp' ) }</Button>
								</div>
							</>
						) }
					</div>
				</Card>

				<Card title={ __( 'Turn off WordPress default emails', 'digimail-smtp' ) }>
					<p className="dms-muted dms-small">{ __( 'Fewer unneeded emails for administrators. Order emails, contact forms and password resets are not affected.', 'digimail-smtp' ) }</p>
					{ Object.entries( groups ).map( ( [ g, items ] ) => (
						<div key={ g } className="dms-group">
							<h3>{ g }</h3>
							{ items.map( ( [ k, v ] ) => (
								<Toggle key={ k } checked={ s.controls[ k ] !== false } onChange={ ( on ) => {
									const c = { ...s.controls };
									if ( on ) {
										delete c[ k ];
									} else {
										c[ k ] = false;
									}
									setS( { ...s, controls: c } );
								} } label={ v.label } hint={ v.hint || undefined } />
							) ) }
						</div>
					) ) }
				</Card>
			</div>

			<div className="dms-col">
				<div className="dms-sticky">
					<Card title={ __( 'Save changes', 'digimail-smtp' ) }>
						<p className="dms-muted dms-small">{ dirty ? __( 'You have unsaved changes.', 'digimail-smtp' ) : __( 'All changes are saved.', 'digimail-smtp' ) }</p>
						<Button size="block" busy={ busy === 'save' } disabled={ ! dirty } onClick={ () => save() }>{ __( 'Save settings', 'digimail-smtp' ) }</Button>
					</Card>
					<Card title={ __( 'Connection', 'digimail-smtp' ) }>
						<dl className="dms-dl">
							<dt>{ __( 'Website', 'digimail-smtp' ) }</dt><dd>{ state.status.site?.name }</dd>
							<dt>{ __( 'Account', 'digimail-smtp' ) }</dt><dd>{ state.status.account?.name }</dd>
							<dt>{ __( 'Key', 'digimail-smtp' ) }</dt><dd>{ state.token_constant ? __( 'Set in wp-config.php', 'digimail-smtp' ) : __( 'Stored in the database', 'digimail-smtp' ) }</dd>
						</dl>
						<Toggle checked={ s.keep_data } onChange={ ( v ) => setS( { ...s, keep_data: v } ) } label={ __( 'Keep settings when the plugin is deleted', 'digimail-smtp' ) } />
						<Toggle
							checked={ !! s.diagnostics }
							onChange={ ( v ) => setS( { ...s, diagnostics: v } ) }
							label={ __( 'Share diagnostics with DigiMail support', 'digimail-smtp' ) }
							hint={ __( 'Off by default. When on, the WordPress, PHP and WooCommerce versions, language, a few of this plugin\'s settings and the names of other active email plugins are sent with the twice-daily status check, so support can see problems on digimail.vn.', 'digimail-smtp' ) }
						/>
						{ ! state.token_constant && (
							<Button variant="danger" size="block" busy={ busy === 'disconnect' } onClick={ disconnect }><Icon name="x" size={ 15 } /> { __( 'Disconnect DigiMail', 'digimail-smtp' ) }</Button>
						) }
					</Card>
				</div>
			</div>
		</div>
	);
}
