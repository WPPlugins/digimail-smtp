/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, createInterpolateElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call, LOCALE, num, sourceName, type State } from './api';
import { Badge, Button, Card, Icon, Notice } from './ui';

type Day = { day: string; sent: number; delivered: number; failed: number; opened: number };
type Stats = { days: Day[]; sources: { source: string | null; sent: number; failed: number }[] };

const pct = ( a: number, b: number ) => ( b > 0 ? Math.round( ( a / b ) * 1000 ) / 10 : 0 );

/** Daily bars: delivered, still in transit, failed. */
function Chart( { days }: { days: Day[] } ) {
	const [ hover, setHover ] = useState< number | null >( null );
	const max = Math.max( 4, ...days.map( ( d ) => d.sent ) );
	const W = 640;
	const H = 170;
	const gap = 6;
	const bw = ( W - gap * ( days.length - 1 ) ) / days.length;
	const y = ( v: number ) => ( v / max ) * ( H - 18 );
	const h = hover !== null ? days[ hover ] : null;
	return (
		<div className="dms-chart">
			<svg viewBox={ `0 0 ${ W } ${ H + 22 }` } role="img" aria-label={ __( 'Emails per day', 'digimail-smtp' ) }>
				{ [ 0.5, 1 ].map( ( f ) => (
					<line key={ f } x1={ 0 } x2={ W } y1={ H - y( max * f ) } y2={ H - y( max * f ) } className="dms-grid" />
				) ) }
				{ days.map( ( d, i ) => {
					const x = i * ( bw + gap );
					const transit = Math.max( 0, d.sent - d.delivered - d.failed );
					let top = H;
					const seg = ( v: number, cls: string ) => {
						if ( v <= 0 ) {
							return null;
						}
						const hh = Math.max( 2, y( v ) );
						top -= hh;
						return <rect x={ x } y={ top } width={ bw } height={ Math.max( 0, hh - 1.5 ) } rx={ 3 } className={ cls } />;
					};
					return (
						<g key={ d.day } onMouseEnter={ () => setHover( i ) } onMouseLeave={ () => setHover( null ) }>
							<rect x={ x - gap / 2 } y={ 0 } width={ bw + gap } height={ H + 22 } fill="transparent" />
							{ seg( d.delivered, 'dms-bar-ok' ) }
							{ seg( transit, 'dms-bar-transit' ) }
							{ seg( d.failed, 'dms-bar-bad' ) }
							{ d.sent === 0 && <rect x={ x } y={ H - 2 } width={ bw } height={ 2 } rx={ 1 } className="dms-bar-zero" /> }
							{ ( i % Math.ceil( days.length / 7 ) === 0 || i === days.length - 1 ) && (
								<text x={ x + bw / 2 } y={ H + 16 } textAnchor="middle" className="dms-axis">
									{ new Date( d.day ).toLocaleDateString( LOCALE, { day: '2-digit', month: '2-digit' } ) }
								</text>
							) }
						</g>
					);
				} ) }
			</svg>
			{ h && (
				<div className="dms-tip" style={ { left: `${ ( ( hover! + 0.5 ) / days.length ) * 100 }%` } }>
					<strong>{ new Date( h.day ).toLocaleDateString( LOCALE, { weekday: 'short', day: '2-digit', month: '2-digit' } ) }</strong>
					<span><i className="dms-dot dms-bar-ok" /> { __( 'Delivered', 'digimail-smtp' ) } <b>{ num( h.delivered ) }</b></span>
					<span><i className="dms-dot dms-bar-transit" /> { __( 'In transit', 'digimail-smtp' ) } <b>{ num( Math.max( 0, h.sent - h.delivered - h.failed ) ) }</b></span>
					<span><i className="dms-dot dms-bar-bad" /> { __( 'Failed', 'digimail-smtp' ) } <b>{ num( h.failed ) }</b></span>
					<span>{ __( 'Opened', 'digimail-smtp' ) } <b>{ num( h.opened ) }</b></span>
				</div>
			) }
			<div className="dms-legend">
				<span><i className="dms-dot dms-bar-ok" /> { __( 'Delivered', 'digimail-smtp' ) }</span>
				<span><i className="dms-dot dms-bar-transit" /> { __( 'In transit', 'digimail-smtp' ) }</span>
				<span><i className="dms-dot dms-bar-bad" /> { __( 'Failed or bounced', 'digimail-smtp' ) }</span>
			</div>
		</div>
	);
}

function Meter( { label, used, total }: { label: string; used: number; total: number } ) {
	const p = total > 0 ? Math.min( 100, ( used / total ) * 100 ) : 0;
	return (
		<div className="dms-meter">
			<div className="dms-meter-head">
				<span>{ label }</span>
				<span><b>{ num( used ) }</b> / { num( total ) }</span>
			</div>
			<div className="dms-meter-bar"><span style={ { width: `${ p }%` } } className={ p > 90 ? 'is-bad' : p > 70 ? 'is-wait' : '' } /></div>
		</div>
	);
}

export function Overview( { state, go }: { state: State; go: ( tab: string ) => void } ) {
	const [ stats, setStats ] = useState< Stats | null >( null );
	const [ err, setErr ] = useState( '' );
	useEffect( () => {
		call< Stats >( 'stats?days=14' ).then( setStats ).catch( ( e ) => setErr( e.message ) );
	}, [] );
	const st = state.status;
	const sender = st.sender;
	const acc = st.account;
	const total = stats?.days.reduce( ( n, d ) => n + d.sent, 0 ) ?? 0;
	const delivered = stats?.days.reduce( ( n, d ) => n + d.delivered, 0 ) ?? 0;
	const failed = stats?.days.reduce( ( n, d ) => n + d.failed, 0 ) ?? 0;
	const opened = stats?.days.reduce( ( n, d ) => n + d.opened, 0 ) ?? 0;
	const shared = sender?.mode === 'shared';
	const raw = st.site_domain;
	// A site on an IP or localhost has no domain to verify.
	const domain = raw && ! /^(localhost|[\d.]+|\[?[\da-f:]+\]?)$/i.test( raw.domain ) && raw.domain.includes( '.' ) ? raw : null;

	return (
		<div className="dms-grid-main">
			<div className="dms-col">
				<div className="dms-hero">
					<div className="dms-hero-icon"><Icon name="check" size={ 26 } /></div>
					<div>
						<h2>{ __( 'This website sends email through DigiMail', 'digimail-smtp' ) }</h2>
						{ sender && (
							<p>
								{ createInterpolateElement(
									sprintf( /* translators: 1: sender name, 2: sender email. */ __( 'From <strong>%1$s</strong> (%2$s)', 'digimail-smtp' ), sender.name, sender.email ),
									{ strong: <strong /> }
								) }{ ' ' }
								{ shared ? <Badge tone="wait">{ __( 'Shared address', 'digimail-smtp' ) }</Badge> : <Badge tone="ok">{ __( 'Own domain', 'digimail-smtp' ) }</Badge> }
							</p>
						) }
					</div>
					<Button variant="secondary" size="sm" onClick={ () => go( 'test' ) }><Icon name="send" size={ 15 } /> { __( 'Send test email', 'digimail-smtp' ) }</Button>
				</div>

				{ state.interceptors.length > 0 && (
					<Notice tone="bad" title={ sprintf( /* translators: %s: plugin names. */ __( '%s is taking over wp_mail()', 'digimail-smtp' ), state.interceptors.join( ', ' ) ) }>
						{ __( 'Your website’s emails stop at that plugin and never reach DigiMail. Deactivate it on the Plugins page.', 'digimail-smtp' ) }
					</Notice>
				) }
				{ ! state.settings.capture.enabled && ( state.capture.forms.length > 0 || state.capture.woocommerce ) && (
					<Notice tone="info" title={ __( 'Save form contacts to DigiMail', 'digimail-smtp' ) }
						action={ <Button variant="secondary" size="sm" onClick={ () => go( 'settings' ) }>{ __( 'Turn on', 'digimail-smtp' ) }</Button> }>
						{ sprintf(
							/* translators: %s: form plugins or WooCommerce found on the site. */
							__( 'People who fill in %s can go straight into a DigiMail contact list for your campaigns.', 'digimail-smtp' ),
							[ ...state.capture.forms, ...( state.capture.woocommerce ? [ 'WooCommerce' ] : [] ) ].join( ', ' )
						) }
					</Notice>
				) }
				{ state.conflicts.length > 0 && (
					/* translators: %s: names of other active SMTP plugins. */
					<Notice tone="wait" title={ sprintf( __( '%s is also active', 'digimail-smtp' ), state.conflicts.map( ( c ) => c.name ).join( ', ' ) ) } action={ <Button variant="secondary" size="sm" onClick={ () => go( 'tools' ) }>{ __( 'Import settings', 'digimail-smtp' ) }</Button> }>
						{ __( 'Two plugins sending email will get in each other’s way. Import the old settings (the old SMTP server becomes the backup connection), then deactivate the other plugin on the Plugins page.', 'digimail-smtp' ) }
					</Notice>
				) }
				{ ( state.queue.failed > 0 || state.queue.queued > 0 ) && (
					<Notice tone={ state.queue.failed ? 'bad' : 'info' } title={ state.queue.failed
						? sprintf( /* translators: %s: number of emails. */ __( '%s emails not sent yet', 'digimail-smtp' ), num( state.queue.failed ) )
						: sprintf( /* translators: %s: number of emails. */ __( '%s emails waiting to send', 'digimail-smtp' ), num( state.queue.queued ) ) } action={ <Button variant="secondary" size="sm" onClick={ () => go( 'logs' ) }>{ __( 'View', 'digimail-smtp' ) }</Button> }>
						{ state.last_failure?.error ?? __( 'The plugin resends them once DigiMail can be reached.', 'digimail-smtp' ) }
					</Notice>
				) }
				{ acc?.status === 'review' && (
					<Notice tone="info" title={ __( 'Your DigiMail account is not active yet', 'digimail-smtp' ) }>
						{ sprintf(
							/* translators: %s: daily email limit. */
							__( 'Click the confirmation link DigiMail sent to your account email to activate it. Until then, the website can send up to %s emails a day from the shared address.', 'digimail-smtp' ),
							num( st.shared?.daily_limit ?? 50 )
						) }
					</Notice>
				) }

				<Card title={ __( 'Last 14 days', 'digimail-smtp' ) } aside={ <Button variant="ghost" size="sm" onClick={ () => go( 'logs' ) }>{ __( 'Email log', 'digimail-smtp' ) } <Icon name="list" size={ 15 } /></Button> }>
					<div className="dms-kpis">
						<div><span>{ __( 'Sent', 'digimail-smtp' ) }</span><strong>{ num( total ) }</strong></div>
						<div><span>{ __( 'Delivered', 'digimail-smtp' ) }</span><strong>{ pct( delivered, total ) }%</strong><em>{ sprintf( /* translators: %s: number of emails. */ __( '%s emails', 'digimail-smtp' ), num( delivered ) ) }</em></div>
						<div><span>{ __( 'Failed or bounced', 'digimail-smtp' ) }</span><strong className={ failed > 0 ? 'is-bad' : '' }>{ num( failed ) }</strong><em>{ pct( failed, total ) }%</em></div>
						<div><span>{ __( 'Opened', 'digimail-smtp' ) }</span><strong>{ num( opened ) }</strong><em>{ pct( opened, total ) }%</em></div>
					</div>
					{ err && <p className="dms-error">{ err }</p> }
					{ stats ? <Chart days={ stats.days } /> : ! err && <div className="dms-skel" style={ { height: 190 } } /> }
				</Card>

				{ stats && stats.sources.length > 0 && (
					<Card title={ __( 'Email by sending plugin', 'digimail-smtp' ) }>
						<table className="dms-table">
							<thead><tr><th>{ __( 'Source', 'digimail-smtp' ) }</th><th className="num">{ __( 'Emails', 'digimail-smtp' ) }</th><th className="num">{ __( 'Failed', 'digimail-smtp' ) }</th></tr></thead>
							<tbody>
								{ stats.sources.map( ( s ) => (
									<tr key={ s.source ?? '-' }>
										<td>{ sourceName( s.source ) || __( 'Other', 'digimail-smtp' ) }</td>
										<td className="num">{ num( s.sent ) }</td>
										<td className={ `num ${ s.failed ? 'is-bad' : 'dms-muted' }` }>{ num( s.failed ) }</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</Card>
				) }
			</div>

			<div className="dms-col">
				{ shared && (
					<Card className="dms-upgrade">
						<div className="dms-upgrade-icon"><Icon name="globe" size={ 22 } /></div>
						<h3>{ __( 'Send from your own domain', 'digimail-smtp' ) }</h3>
						<p>{ createInterpolateElement(
							sprintf( /* translators: 1: shared sender address, 2: reply-to address. */ __( 'Sending from <code>%1$s</code>; replies go to <strong>%2$s</strong>.', 'digimail-smtp' ), sender?.shared_email ?? '', sender?.reply_to ?? state.site.admin_email ),
							{ code: <code />, strong: <strong /> }
						) }{ ' ' }{ domain
							? createInterpolateElement(
								sprintf( /* translators: 1: domain, 2: example address on the domain, 3: daily limit of the shared address. */ __( 'Verify <strong>%1$s</strong> to send from an address like <code>%2$s</code>: more trusted by Gmail and Outlook, and no %3$s emails/day limit of the shared address.', 'digimail-smtp' ), domain.domain, `noreply@${ domain.domain }`, num( st.shared?.daily_limit ?? 0 ) ),
								{ code: <code />, strong: <strong /> }
							)
							: sprintf(
								/* translators: %s: daily limit of the shared address. */
								__( 'Verify your domain on digimail.vn to send from your company email: more trusted, and no %s emails/day limit of the shared address.', 'digimail-smtp' ),
								num( st.shared?.daily_limit ?? 0 )
							) }</p>
						{ domain?.status === 'pending' && <p><Badge tone="wait">{ __( 'Waiting for DNS records', 'digimail-smtp' ) }</Badge></p> }
						{ domain ? (
							<Button className="dms-btn-block" onClick={ () => {
								go( 'settings' );
								setTimeout( () => document.getElementById( 'dms-domain' )?.scrollIntoView( { behavior: 'smooth', block: 'start' } ), 400 );
							} }>
								{ domain.status === 'pending'
									? __( 'See the DNS records to add', 'digimail-smtp' )
									: sprintf( /* translators: %s: domain name. */ __( 'Verify %s', 'digimail-smtp' ), domain.domain ) }
							</Button>
						) : (
							<a className="dms-btn dms-btn-primary dms-btn-block" href={ st.links?.domains } target="_blank" rel="noreferrer">
								{ __( 'Verify your domain', 'digimail-smtp' ) } <Icon name="external" size={ 15 } />
							</a>
						) }
						<small className="dms-muted">{ __( 'Once verified, the plugin switches to your domain automatically.', 'digimail-smtp' ) }</small>
					</Card>
				) }
				{ acc && (
					<Card title={ __( 'Quota', 'digimail-smtp' ) } aside={ acc.plan ? <Badge tone="info">{ acc.plan }</Badge> : <Badge>{ __( 'Free', 'digimail-smtp' ) }</Badge> }>
						<div className="dms-meters">
							<Meter label={ __( 'Today', 'digimail-smtp' ) } used={ acc.sent_today } total={ acc.daily_limit } />
							<Meter label={ __( 'This month', 'digimail-smtp' ) } used={ acc.sent_month } total={ acc.monthly_limit } />
							{ shared && st.shared && <Meter label={ __( 'Shared address, today', 'digimail-smtp' ) } used={ st.shared.sent_today } total={ st.shared.daily_limit } /> }
						</div>
						<a className="dms-link" href={ st.links?.billing } target="_blank" rel="noreferrer">{ __( 'Upgrade plan', 'digimail-smtp' ) } <Icon name="external" size={ 13 } /></a>
					</Card>
				) }
				<Card title={ __( 'DigiMail account', 'digimail-smtp' ) }>
					<dl className="dms-dl">
						<dt>{ __( 'Account', 'digimail-smtp' ) }</dt><dd>{ acc?.name }</dd>
						<dt>{ __( 'Website', 'digimail-smtp' ) }</dt><dd>{ st.site?.name }</dd>
						<dt>{ __( 'Background sending', 'digimail-smtp' ) }</dt><dd>{ state.settings.queue ? __( 'On', 'digimail-smtp' ) : __( 'Off', 'digimail-smtp' ) }</dd>
						<dt>{ __( 'Backup', 'digimail-smtp' ) }</dt><dd>{ state.settings.backup.enabled ? state.settings.backup.host : __( 'Off', 'digimail-smtp' ) }</dd>
					</dl>
					<a className="dms-btn dms-btn-secondary dms-btn-block" href={ st.links?.dashboard } target="_blank" rel="noreferrer">
						{ __( 'Manage on digimail.vn', 'digimail-smtp' ) } <Icon name="external" size={ 15 } />
					</a>
				</Card>
			</div>
		</div>
	);
}
