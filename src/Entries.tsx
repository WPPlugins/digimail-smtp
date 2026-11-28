/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, Fragment, useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { call, LOCALE, num, sourceName, when, type State } from './api';
import { GuardLog } from './Guard';
import { Badge, Button, Card, Empty, Icon, Notice, useToast } from './ui';

type Entry = {
	id: string;
	email: string;
	name: string | null;
	phone: string | null;
	company: string | null;
	source: string | null;
	form: string | null;
	page: string | null;
	outcome: 'added' | 'existing' | 'blocked' | 'invalid' | 'pending';
	list: string | null;
	submitted_at: string;
};
type FormStat = { key: string; source: string | null; form: string | null; count: number; added: number; last_at: string };
type Data = { entries: Entry[]; total: number; per_page: number; forms: FormStat[] };

const OUTCOME: Record< Entry[ 'outcome' ], { label: string; tone: 'ok' | 'info' | 'wait' | 'bad' | 'muted'; hint: string } > = {
	added: { label: __( 'New', 'digimail-smtp' ), tone: 'ok', hint: __( 'Added to the contact list.', 'digimail-smtp' ) },
	existing: { label: __( 'Already in list', 'digimail-smtp' ), tone: 'info', hint: __( 'This address was already in the list.', 'digimail-smtp' ) },
	blocked: { label: __( 'Blocked', 'digimail-smtp' ), tone: 'wait', hint: __( 'Unsubscribed, bounced or reported spam before, so it is not added back.', 'digimail-smtp' ) },
	invalid: { label: __( 'Invalid email', 'digimail-smtp' ), tone: 'bad', hint: __( 'The address cannot receive email.', 'digimail-smtp' ) },
	pending: { label: __( 'Awaiting confirmation', 'digimail-smtp' ), tone: 'wait', hint: __( 'A confirmation email was sent. They join the list after clicking it.', 'digimail-smtp' ) },
};

/** Where a form lives, as "Plugin · Form". */
const formLabel = ( f: { source: string | null; form: string | null } ) =>
	[ sourceName( f.source ?? '' ) || f.source, f.form ].filter( Boolean ).join( ' · ' ) || __( 'Other', 'digimail-smtp' );

/** Path of a page URL, short enough for a table cell. */
const pagePath = ( url: string ) => {
	try {
		const u = new URL( url );
		return decodeURIComponent( u.pathname ) || '/';
	} catch {
		return url;
	}
};

/** People who filled in forms on this website, from DigiMail. */
export function Entries( { state, go }: { state: State; go: ( tab: string ) => void } ) {
	const toast = useToast();
	const [ form, setForm ] = useState( '' );
	const [ q, setQ ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState< Data | null >( null );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ spam, setSpam ] = useState( false );

	const qs = useCallback( ( withPage: boolean ) => {
		const p = new URLSearchParams();
		if ( withPage ) {
			p.set( 'page', String( page ) );
		}
		if ( form ) {
			p.set( 'form', form );
		}
		if ( q.trim() ) {
			p.set( 'q', q.trim() );
		}
		return p.toString();
	}, [ page, form, q ] );
	const load = useCallback( () => call< Data >( `entries?${ qs( true ) }` ).then( ( r ) => { setData( r ); setErr( '' ); } ).catch( ( e ) => setErr( e.message ) ), [ qs ] );
	useEffect( () => {
		const t = setTimeout( load, q ? 300 : 0 );
		return () => clearTimeout( t );
	}, [ load, q ] );

	const exportCsv = async () => {
		setBusy( true );
		try {
			const r = await call< { csv: string } >( `entries/export?${ qs( false ) }` );
			const url = URL.createObjectURL( new Blob( [ r.csv ], { type: 'text/csv;charset=utf-8' } ) );
			const a = document.createElement( 'a' );
			a.href = url;
			a.download = 'khach-dien-form.csv';
			a.click();
			URL.revokeObjectURL( url );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( false );
		}
	};

	const pages = data ? Math.max( 1, Math.ceil( data.total / data.per_page ) ) : 1;
	const total = data ? data.forms.reduce( ( n, f ) => n + f.count, 0 ) : 0;
	const enabled = state.settings.capture.enabled;
	const guard = state.guard;

	return (
		<div className="dms-stack">
			{ ! enabled && (
				<Notice tone="info" title={ __( 'Saving form contacts is off', 'digimail-smtp' ) }
					action={ <Button variant="secondary" size="sm" onClick={ () => go( 'settings' ) }>{ __( 'Turn on', 'digimail-smtp' ) }</Button> }>
					{ __( 'Turn it on in Settings and the people who fill in your forms show up here.', 'digimail-smtp' ) }
				</Notice>
			) }
			{ data && ( data.forms.length > 0 || guard.enabled ) && (
				<div className="dms-formcards">
					<button type="button" className={ ! spam && form === '' ? 'is-on' : '' } onClick={ () => { setSpam( false ); setForm( '' ); setPage( 1 ); } }>
						<span>{ __( 'All forms', 'digimail-smtp' ) }</span>
						<strong>{ num( total ) }</strong>
					</button>
					{ data.forms.map( ( f ) => (
						<button key={ f.key } type="button" className={ ! spam && form === f.key ? 'is-on' : '' } onClick={ () => { setSpam( false ); setForm( f.key ); setPage( 1 ); } }>
							<span className="dms-ellipsis" title={ formLabel( f ) }>{ f.form || sourceName( f.source ?? '' ) || f.source || __( 'Other', 'digimail-smtp' ) }</span>
							<strong>{ num( f.count ) }</strong>
							<small className="dms-ellipsis">{ f.form && f.source ? ( sourceName( f.source ) || f.source ) + ' · ' : '' }{ sprintf(
								/* translators: %s: time of the last entry. */
								__( 'last %s', 'digimail-smtp' ),
								when( f.last_at )
							) }</small>
						</button>
					) ) }
					{ guard.enabled && (
						<button type="button" className={ `is-spam ${ spam ? 'is-on' : '' }` } onClick={ () => setSpam( true ) }>
							<span><Icon name="shield" size={ 14 } /> { __( 'Spam blocked', 'digimail-smtp' ) }</span>
							<strong>{ num( guard.blocked ) }</strong>
							<small>{ __( 'last 30 days', 'digimail-smtp' ) }</small>
						</button>
					) }
				</div>
			) }
			{ spam && <GuardLog summary={ guard } /> }
			{ ! spam && <Card>
				<div className="dms-toolbar">
					<div className="dms-search">
						<Icon name="search" size={ 16 } />
						<input value={ q } onChange={ ( e ) => { setQ( e.target.value ); setPage( 1 ); } } placeholder={ __( 'Search name, email or phone', 'digimail-smtp' ) } aria-label={ __( 'Search', 'digimail-smtp' ) } />
					</div>
					<Button variant="ghost" size="sm" onClick={ () => load() } aria-label={ __( 'Reload', 'digimail-smtp' ) }><Icon name="refresh" size={ 15 } /></Button>
					<Button variant="secondary" size="sm" busy={ busy } disabled={ ! data || data.total === 0 } onClick={ exportCsv }><Icon name="download" size={ 15 } /> { __( 'Export CSV', 'digimail-smtp' ) }</Button>
				</div>
				{ state.capture.pending > 0 && (
					<p className="dms-small dms-muted">{ sprintf(
						/* translators: %s: number of contacts. */
						_n( '%s new entry is on its way to DigiMail.', '%s new entries are on their way to DigiMail.', state.capture.pending, 'digimail-smtp' ),
						num( state.capture.pending )
					) }</p>
				) }
				{ err && <p className="dms-error">{ err }</p> }
				{ ! data && ! err && <div className="dms-skel" style={ { height: 320 } } /> }
				{ data && data.entries.length === 0 && (
					<Empty icon={ <Icon name="users" size={ 26 } /> } title={ q || form ? __( 'No matching entries', 'digimail-smtp' ) : __( 'No form entries yet', 'digimail-smtp' ) }>
						{ q || form ? __( 'Try another filter.', 'digimail-smtp' ) : __( 'When someone fills in a form or places an order, they show up here with the form and page they used.', 'digimail-smtp' ) }
					</Empty>
				) }
				{ data && data.entries.length > 0 && (
					<table className="dms-table">
						<thead><tr>
							<th>{ __( 'Customer', 'digimail-smtp' ) }</th>
							<th>{ __( 'Phone', 'digimail-smtp' ) }</th>
							<th>{ __( 'Form', 'digimail-smtp' ) }</th>
							<th>{ __( 'Page', 'digimail-smtp' ) }</th>
							<th>{ __( 'Result', 'digimail-smtp' ) }</th>
							<th>{ __( 'Time', 'digimail-smtp' ) }</th>
						</tr></thead>
						<tbody>
							{ data.entries.map( ( e ) => {
								const o = OUTCOME[ e.outcome ];
								return (
									<tr key={ e.id }>
										<td className="dms-ellipsis">
											<strong>{ e.name || e.email }</strong>
											{ e.name && <div className="dms-small dms-muted dms-ellipsis">{ e.email }</div> }
											{ e.company && <div className="dms-small dms-muted dms-ellipsis">{ e.company }</div> }
										</td>
										<td className="dms-small">{ e.phone ? <a href={ `tel:${ e.phone.replace( /[^\d+]/g, '' ) }` }>{ e.phone }</a> : <span className="dms-muted">—</span> }</td>
										<td className="dms-small dms-ellipsis">{ formLabel( e ) }</td>
										<td className="dms-small dms-ellipsis">{ e.page ? <a href={ e.page } target="_blank" rel="noreferrer">{ pagePath( e.page ) }</a> : <span className="dms-muted">—</span> }</td>
										<td title={ o.hint }><Badge tone={ o.tone }>{ o.label }</Badge></td>
										<td className="dms-small dms-muted" title={ new Date( e.submitted_at ).toLocaleString( LOCALE ) }>{ when( e.submitted_at ) }</td>
									</tr>
								);
							} ) }
						</tbody>
					</table>
				) }
				{ data && pages > 1 && (
					<div className="dms-pager">
						<span className="dms-muted dms-small">{ sprintf(
							/* translators: %s: number of entries. */
							_n( '%s entry', '%s entries', data.total, 'digimail-smtp' ),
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
			</Card> }
		</div>
	);
}
