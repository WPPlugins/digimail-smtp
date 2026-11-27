/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, Fragment, useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { call, LOCALE, num, sourceName, STATUS, when, type LogDetail, type LogItem, type QueueItem } from './api';
import { Badge, Button, Card, Drawer, Empty, Icon, useToast } from './ui';

const FILTERS = [
	{ key: '', label: __( 'All', 'digimail-smtp' ) },
	{ key: 'delivered', label: __( 'Delivered', 'digimail-smtp' ) },
	{ key: 'sent', label: __( 'In transit', 'digimail-smtp' ) },
	{ key: 'failed', label: __( 'Failed', 'digimail-smtp' ) },
	{ key: 'opened', label: __( 'Opened', 'digimail-smtp' ) },
];

const EVENT: Record< string, string > = {
	send: __( 'DigiMail sent it', 'digimail-smtp' ),
	delivery: __( 'The receiving server accepted it', 'digimail-smtp' ),
	bounce_permanent: __( 'Bounced permanently', 'digimail-smtp' ),
	bounce_transient: __( 'Bounced temporarily', 'digimail-smtp' ),
	complaint: __( 'The recipient marked it as spam', 'digimail-smtp' ),
	reject: __( 'Rejected', 'digimail-smtp' ),
	open: __( 'The recipient opened it', 'digimail-smtp' ),
	click: __( 'The recipient clicked a link', 'digimail-smtp' ),
	deliverydelay: __( 'Delivery delayed, retrying', 'digimail-smtp' ),
};

/** Sends a logged email again, to its recipient or to another address. */
function Resend( { d, onSent }: { d: LogDetail; onSent: () => void } ) {
	const toast = useToast();
	const [ other, setOther ] = useState( false );
	const [ to, setTo ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const send = async () => {
		setBusy( true );
		try {
			const r = await call< { to: string } >( `logs/${ d.id }/resend`, other ? { to } : {} );
			toast( sprintf( /* translators: %s: email address. */ __( 'Sent again to %s.', 'digimail-smtp' ), r.to ), 'ok' );
			setOther( false );
			setTo( '' );
			onSent();
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( false );
		}
	};
	if ( ! d.resendable ) {
		return null;
	}
	return (
		<form className="dms-resend" onSubmit={ ( e ) => { e.preventDefault(); send(); } }>
			<div className="dms-seg">
				<button type="button" className={ ! other ? 'is-on' : '' } onClick={ () => setOther( false ) }>{ sprintf( /* translators: %s: email address. */ __( 'To %s', 'digimail-smtp' ), d.to ) }</button>
				<button type="button" className={ other ? 'is-on' : '' } onClick={ () => setOther( true ) }>{ __( 'To another address', 'digimail-smtp' ) }</button>
			</div>
			{ other && <input type="email" required placeholder="email@example.com" aria-label={ __( 'Send to', 'digimail-smtp' ) } value={ to } onChange={ ( e ) => setTo( e.target.value ) } /> }
			<Button type="submit" size="sm" busy={ busy }><Icon name="refresh" size={ 14 } /> { __( 'Send again', 'digimail-smtp' ) }</Button>
		</form>
	);
}

function Detail( { id, onClose }: { id: string | null; onClose: () => void } ) {
	const [ d, setD ] = useState< LogDetail | null >( null );
	const [ err, setErr ] = useState( '' );
	const [ view, setView ] = useState< 'html' | 'text' >( 'html' );
	useEffect( () => {
		setD( null );
		setErr( '' );
		if ( id ) {
			call< LogDetail >( `logs/${ id }` ).then( setD ).catch( ( e ) => setErr( e.message ) );
		}
	}, [ id ] );
	const st = d ? STATUS[ d.status ] ?? { label: d.status, tone: 'muted' as const } : null;
	return (
		<Drawer open={ !! id } onClose={ onClose } title={ d?.subject ?? __( 'Email details', 'digimail-smtp' ) }>
			{ err && <p className="dms-error">{ err }</p> }
			{ ! d && ! err && <div className="dms-skel" style={ { height: 300 } } /> }
			{ d && st && (
				<div className="dms-detail">
					<div className="dms-detail-head">
						<Badge tone={ st.tone }>{ st.label }</Badge>
						{ d.opened_at && <Badge tone="info">{ __( 'Opened', 'digimail-smtp' ) }</Badge> }
						{ d.clicked_at && <Badge tone="info">{ __( 'Clicked', 'digimail-smtp' ) }</Badge> }
					</div>
					<dl className="dms-dl">
						<dt>{ __( 'To', 'digimail-smtp' ) }</dt><dd>{ d.to }</dd>
						<dt>{ __( 'From', 'digimail-smtp' ) }</dt><dd>{ d.from }</dd>
						{ d.reply_to && <><dt>{ __( 'Reply to', 'digimail-smtp' ) }</dt><dd>{ d.reply_to }</dd></> }
						{ d.source && <><dt>{ __( 'Source', 'digimail-smtp' ) }</dt><dd>{ sourceName( d.source ) }</dd></> }
						<dt>{ __( 'Created', 'digimail-smtp' ) }</dt><dd>{ new Date( d.created_at ).toLocaleString( LOCALE ) }</dd>
					</dl>
					{ d.error && <div className="dms-errbox"><strong>{ __( 'Reason', 'digimail-smtp' ) }</strong><code>{ d.error }</code></div> }
					{ d.resend_of && <p className="dms-muted">{ __( 'This is a copy sent again from the log.', 'digimail-smtp' ) }</p> }
					<Resend d={ d } onSent={ () => {} } />
					<h3>{ __( 'Timeline', 'digimail-smtp' ) }</h3>
					<ol className="dms-timeline">
						<li className="is-ok"><span>{ __( 'The website handed it to DigiMail', 'digimail-smtp' ) }</span><time>{ when( d.created_at ) }</time></li>
						{ d.events.map( ( e, i ) => (
							<li key={ i } className={ /bounce|complaint|reject/.test( e.kind ) ? 'is-bad' : 'is-ok' }>
								<span>{ EVENT[ e.kind ] ?? e.kind }</span>
								<time>{ when( e.at ) }</time>
								{ e.detail && <code>{ e.detail }</code> }
							</li>
						) ) }
						{ ! d.events.some( ( e ) => e.kind === 'delivery' || e.kind.startsWith( 'bounce' ) ) && ! [ 'bounced', 'failed', 'rejected', 'suppressed' ].includes( d.status ) && (
							<li className="is-wait"><span>{ __( 'Waiting for the receiving server to confirm', 'digimail-smtp' ) }</span></li>
						) }
					</ol>
					{ d.attachments.length > 0 && (
						<>
							<h3>{ __( 'Attachments', 'digimail-smtp' ) }</h3>
							<ul className="dms-files">
								{ d.attachments.map( ( a, i ) => <li key={ i }><Icon name="paperclip" size={ 14 } /> { a.name } <span className="dms-muted">{ Math.max( 1, Math.round( a.size / 1024 ) ) } KB</span></li> ) }
							</ul>
						</>
					) }
					<div className="dms-row-between">
						<h3>{ __( 'Content', 'digimail-smtp' ) }</h3>
						{ d.html && d.text && (
							<div className="dms-seg">
								<button type="button" className={ view === 'html' ? 'is-on' : '' } onClick={ () => setView( 'html' ) }>{ __( 'Rendered', 'digimail-smtp' ) }</button>
								<button type="button" className={ view === 'text' ? 'is-on' : '' } onClick={ () => setView( 'text' ) }>{ __( 'Plain text', 'digimail-smtp' ) }</button>
							</div>
						) }
					</div>
					{ d.html && view === 'html' ? (
						<iframe className="dms-preview" title={ __( 'Email content', 'digimail-smtp' ) } sandbox="" srcDoc={ d.html } />
					) : (
						<pre className="dms-pre">{ d.text ?? ( d.html ? __( '(no plain-text version)', 'digimail-smtp' ) : __( '(content no longer stored)', 'digimail-smtp' ) ) }</pre>
					) }
				</div>
			) }
		</Drawer>
	);
}

function LocalQueue( { onChange }: { onChange: () => void } ) {
	const [ items, setItems ] = useState< QueueItem[] >( [] );
	const [ busy, setBusy ] = useState< string | null >( null );
	const toast = useToast();
	const load = useCallback( () => call< { items: QueueItem[] } >( 'queue' ).then( ( r ) => setItems( r.items ) ), [] );
	useEffect( () => { load().catch( () => {} ); }, [ load ] );
	const act = async ( what: string, path: string, body: object = {} ) => {
		setBusy( what );
		try {
			const r = await call< { items: QueueItem[]; sent?: number; failed?: number } >( path, body );
			setItems( r.items );
			if ( r.sent !== undefined ) {
				toast( r.failed
					? sprintf( /* translators: 1: emails sent, 2: emails still failing. */ __( 'Sent %1$d, %2$d still failing.', 'digimail-smtp' ), r.sent, r.failed )
					: sprintf( /* translators: %d: number of emails sent. */ _n( 'Sent %d email.', 'Sent %d emails.', r.sent, 'digimail-smtp' ), r.sent ), r.failed ? 'bad' : 'ok' );
			}
			onChange();
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};
	const pending = items.filter( ( i ) => i.status !== 'backup' && i.status !== 'blocked' );
	if ( items.length === 0 ) {
		return null;
	}
	return (
		<Card title={ <>{ __( 'Not yet at DigiMail', 'digimail-smtp' ) } <Badge tone={ pending.some( ( i ) => i.status === 'failed' ) ? 'bad' : 'muted' }>{ num( items.length ) }</Badge></> }
			aside={
				<div className="dms-actions">
					{ pending.length > 0 && <Button size="sm" busy={ busy === 'all' } onClick={ () => act( 'all', 'queue/retry' ) }><Icon name="refresh" size={ 14 } /> { __( 'Resend all', 'digimail-smtp' ) }</Button> }
					<Button size="sm" variant="ghost" busy={ busy === 'clear' } onClick={ () => act( 'clear', 'queue/delete' ) }>{ __( 'Clear handled items', 'digimail-smtp' ) }</Button>
				</div>
			}>
			<p className="dms-muted dms-small">{ __( 'Emails that failed before reaching DigiMail (network down, quota used up…), went out through the backup server, or were not sent because DigiMail found the recipient suspicious (most likely typed into a form by a bot). The plugin keeps them for 30 days.', 'digimail-smtp' ) }</p>
			<table className="dms-table">
				<thead><tr><th>{ __( 'Status', 'digimail-smtp' ) }</th><th>{ __( 'Recipient', 'digimail-smtp' ) }</th><th>{ __( 'Subject', 'digimail-smtp' ) }</th><th>{ __( 'Reason', 'digimail-smtp' ) }</th><th /></tr></thead>
				<tbody>
					{ items.map( ( i ) => {
						const s = STATUS[ i.status ];
						return (
							<tr key={ i.id }>
								<td><Badge tone={ s.tone }>{ i.status === 'queued'
									? ( i.attempts
										? sprintf( /* translators: %d: attempt number. */ __( 'Retrying (attempt %d)', 'digimail-smtp' ), i.attempts + 1 )
										: __( 'Waiting to retry', 'digimail-smtp' ) )
									: s.label }</Badge><div className="dms-muted dms-small">{ when( i.created_at ) }</div></td>
								<td className="dms-ellipsis">{ i.recipients }</td>
								<td className="dms-ellipsis">{ i.subject }<div className="dms-muted dms-small">{ sourceName( i.source ) }</div></td>
								<td className="dms-small">{ i.error }</td>
								<td className="dms-actions">
									{ i.status !== 'backup' && i.status !== 'blocked' && <Button size="sm" variant="secondary" busy={ busy === `r${ i.id }` } onClick={ () => act( `r${ i.id }`, 'queue/retry', { id: i.id } ) }>{ __( 'Resend', 'digimail-smtp' ) }</Button> }
									<button type="button" className="dms-icon-btn" aria-label={ __( 'Delete', 'digimail-smtp' ) } onClick={ () => act( `d${ i.id }`, 'queue/delete', { id: i.id } ) }><Icon name="x" size={ 15 } /></button>
								</td>
							</tr>
						);
					} ) }
				</tbody>
			</table>
		</Card>
	);
}

export function Logs( { reload }: { reload: () => void } ) {
	const [ status, setStatus ] = useState( '' );
	const [ q, setQ ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState< { items: LogItem[]; total: number; per_page: number } | null >( null );
	const [ err, setErr ] = useState( '' );
	const [ open, setOpen ] = useState< string | null >( null );

	const load = useCallback( () => {
		const qs = new URLSearchParams( { page: String( page ) } );
		if ( status ) {
			qs.set( 'status', status );
		}
		if ( q.trim() ) {
			qs.set( 'q', q.trim() );
		}
		return call< { items: LogItem[]; total: number; per_page: number } >( `logs?${ qs }` ).then( ( r ) => { setData( r ); setErr( '' ); } ).catch( ( e ) => setErr( e.message ) );
	}, [ page, status, q ] );
	useEffect( () => {
		const t = setTimeout( load, q ? 300 : 0 );
		return () => clearTimeout( t );
	}, [ load, q ] );
	// New sends show up without reloading.
	useEffect( () => {
		const t = setInterval( () => { if ( ! open && document.visibilityState === 'visible' ) { load(); } }, 15000 );
		return () => clearInterval( t );
	}, [ load, open ] );
	const pages = data ? Math.max( 1, Math.ceil( data.total / data.per_page ) ) : 1;

	return (
		<div className="dms-stack">
			<LocalQueue onChange={ reload } />
			<Card>
				<div className="dms-toolbar">
					<div className="dms-seg" role="group" aria-label={ __( 'Filter by status', 'digimail-smtp' ) }>
						{ FILTERS.map( ( f ) => (
							<button key={ f.key } type="button" className={ status === f.key ? 'is-on' : '' } onClick={ () => { setStatus( f.key ); setPage( 1 ); } }>{ f.label }</button>
						) ) }
					</div>
					<div className="dms-search">
						<Icon name="search" size={ 16 } />
						<input value={ q } onChange={ ( e ) => { setQ( e.target.value ); setPage( 1 ); } } placeholder={ __( 'Search recipient or subject', 'digimail-smtp' ) } aria-label={ __( 'Search', 'digimail-smtp' ) } />
					</div>
					<Button variant="ghost" size="sm" onClick={ () => load() } aria-label={ __( 'Reload', 'digimail-smtp' ) }><Icon name="refresh" size={ 15 } /></Button>
				</div>
				{ err && <p className="dms-error">{ err }</p> }
				{ ! data && ! err && <div className="dms-skel" style={ { height: 320 } } /> }
				{ data && data.items.length === 0 && (
					<Empty icon={ <Icon name="mail" size={ 26 } /> } title={ q || status ? __( 'No matching emails', 'digimail-smtp' ) : __( 'No emails yet', 'digimail-smtp' ) }>
						{ q || status ? __( 'Try another filter.', 'digimail-smtp' ) : __( 'Email your website sends through DigiMail shows up here, with its real delivery status.', 'digimail-smtp' ) }
					</Empty>
				) }
				{ data && data.items.length > 0 && (
					<table className="dms-table dms-table-click">
						<thead><tr><th>{ __( 'Status', 'digimail-smtp' ) }</th><th>{ __( 'Recipient', 'digimail-smtp' ) }</th><th>{ __( 'Subject', 'digimail-smtp' ) }</th><th>{ __( 'Source', 'digimail-smtp' ) }</th><th>{ __( 'Time', 'digimail-smtp' ) }</th></tr></thead>
						<tbody>
							{ data.items.map( ( m ) => {
								const s = STATUS[ m.status ] ?? { label: m.status, tone: 'muted' as const };
								return (
									<tr key={ m.id } tabIndex={ 0 } onClick={ () => setOpen( m.id ) } onKeyDown={ ( e ) => e.key === 'Enter' && setOpen( m.id ) }>
										<td>
											<Badge tone={ s.tone }>{ s.label }</Badge>
											{ m.opened_at && <span className="dms-opened" title={ sprintf(
												/* translators: %s: date and time. */
												__( 'Opened %s', 'digimail-smtp' ),
												new Date( m.opened_at ).toLocaleString( LOCALE )
											) }><Icon name="eye" size={ 14 } /></span> }
										</td>
										<td className="dms-ellipsis">{ m.to }</td>
										<td className="dms-ellipsis">
											{ m.subject }
											{ m.error && <div className="dms-small is-bad dms-ellipsis">{ m.error }</div> }
										</td>
										<td className="dms-small dms-muted">{ sourceName( m.source ) }</td>
										<td className="dms-small dms-muted" title={ new Date( m.created_at ).toLocaleString( LOCALE ) }>{ when( m.created_at ) }</td>
									</tr>
								);
							} ) }
						</tbody>
					</table>
				) }
				{ data && pages > 1 && (
					<div className="dms-pager">
						<span className="dms-muted dms-small">{ sprintf(
							/* translators: %s: number of emails. */
							_n( '%s email', '%s emails', data.total, 'digimail-smtp' ),
							num( data.total )
						) }</span>
						<Button variant="secondary" size="sm" disabled={ page <= 1 } onClick={ () => setPage( page - 1 ) }>{ __( 'Previous', 'digimail-smtp' ) }</Button>
						<span className="dms-small">{ sprintf(
							/* translators: 1: current page, 2: number of pages. */
							__( 'Page %1$d of %2$d', 'digimail-smtp' ),
							page,
							pages
						) }</span>
						<Button variant="secondary" size="sm" disabled={ page >= pages } onClick={ () => setPage( page + 1 ) }>{ __( 'Next', 'digimail-smtp' ) }</Button>
					</div>
				) }
			</Card>
			<Detail id={ open } onClose={ () => setOpen( null ) } />
		</div>
	);
}
