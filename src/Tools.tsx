/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, createInterpolateElement, Fragment, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call, type State } from './api';
import { Badge, Button, Card, Empty, Icon, useToast } from './ui';

export function Tools( { state, setState }: { state: State; setState: ( s: State ) => void } ) {
	const toast = useToast();
	const [ busy, setBusy ] = useState< string | null >( null );
	const conflictNames = state.conflicts.map( ( c ) => c.name );

	const importFrom = async ( key: string, name: string ) => {
		setBusy( key );
		try {
			const next = await call< State >( 'import', { from: key } );
			setState( next );
			toast( next.settings.backup.host
				? sprintf( /* translators: %s: plugin name. */ __( 'Settings imported from %s. The old SMTP server is now the backup connection.', 'digimail-smtp' ), name )
				: sprintf( /* translators: %s: plugin name. */ __( 'Settings imported from %s.', 'digimail-smtp' ), name ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};

	const info = [
		`DigiMail SMTP ${ state.env.plugin }`,
		`WordPress ${ state.env.wordpress }, PHP ${ state.env.php }`,
		`Website: ${ state.site.url }`,
		// Read by DigiMail support, so it stays in English.
		`Connected: ${ state.connected ? 'yes' : 'no' }${ state.revoked ? ' (revoked)' : '' }`,
		`From: ${ state.status.sender?.email ?? '-' } (${ state.status.sender?.mode ?? '-' })`,
		`Background sending: ${ state.settings.queue ? 'on' : 'off' }, WP-Cron: ${ state.env.cron ? 'on' : 'off' }`,
		`Backup: ${ state.settings.backup.enabled ? state.settings.backup.host : 'off' }`,
		`Queue: ${ state.queue.queued } waiting, ${ state.queue.failed } failed`,
		`Other SMTP plugins: ${ conflictNames.join( ', ' ) || 'none' }`,
	].join( '\n' );

	return (
		<div className="dms-grid-main">
			<div className="dms-col">
				<Card title={ __( 'Switch from another SMTP plugin', 'digimail-smtp' ) }>
					<p className="dms-muted dms-small">{ __( 'Imports the sender name and the emails you turned off. The old SMTP server becomes the backup connection: DigiMail sends, and the old server is used only when DigiMail cannot.', 'digimail-smtp' ) }</p>
					{ state.importable.length === 0 ? (
						<Empty title={ __( 'No settings found to import', 'digimail-smtp' ) }>{ __( 'Supports WP Mail SMTP, Easy WP SMTP, Post SMTP, FluentSMTP and SMTP Mailer.', 'digimail-smtp' ) }</Empty>
					) : (
						<ul className="dms-list">
							{ state.importable.map( ( i ) => (
								<li key={ i.key }>
									<span>
										<strong>{ i.name }</strong>
										{ conflictNames.includes( i.name ) && <Badge tone="wait">{ __( 'Active', 'digimail-smtp' ) }</Badge> }
										<small>{ i.smtp ? __( 'Has an SMTP server to use as backup', 'digimail-smtp' ) : __( 'Sender name only', 'digimail-smtp' ) }</small>
									</span>
									<Button variant="secondary" size="sm" busy={ busy === i.key } onClick={ () => importFrom( i.key, i.name ) }>{ __( 'Import', 'digimail-smtp' ) }</Button>
								</li>
							) ) }
						</ul>
					) }
					{ conflictNames.length > 0 && (
						<p className="dms-small">{ createInterpolateElement(
							sprintf( /* translators: %s: plugin names. */ __( 'After importing, deactivate %s on the <a>Plugins page</a> so the two plugins do not both try to send email.', 'digimail-smtp' ), conflictNames.join( ', ' ) ),
							{ a: <a href="plugins.php" /> }
						) }</p>
					) }
				</Card>
				<Card title={ __( 'Command line (WP-CLI)', 'digimail-smtp' ) }>
					<pre className="dms-pre">{ [
						`wp digimail status               # ${ __( 'connection, sender, quota', 'digimail-smtp' ) }`,
						`wp digimail test you@company.com  # ${ __( 'send a test email', 'digimail-smtp' ) }`,
						`wp digimail queue --retry-failed  # ${ __( 'resend waiting and failed emails', 'digimail-smtp' ) }`,
						'wp digimail connect you@company.com',
						'wp digimail disconnect',
					].join( '\n' ) }</pre>
					<p className="dms-small dms-muted">{ __( 'Agencies can set the key in wp-config.php:', 'digimail-smtp' ) } <code>define( 'DIGIMAIL_SMTP_TOKEN', 'dm_…' );</code></p>
				</Card>
			</div>
			<div className="dms-col">
				<Card title={ __( 'Support information', 'digimail-smtp' ) } aside={ <Button variant="ghost" size="sm" onClick={ () => { navigator.clipboard?.writeText( info ); toast( __( 'Copied.', 'digimail-smtp' ) ); } }><Icon name="download" size={ 14 } /> { __( 'Copy', 'digimail-smtp' ) }</Button> }>
					<pre className="dms-pre">{ info }</pre>
					<p className="dms-small dms-muted">{ __( 'Send this when you contact DigiMail support. It contains no secret keys.', 'digimail-smtp' ) }</p>
				</Card>
			</div>
		</div>
	);
}
