/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, Fragment, useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { call, GUARD_REASON, num, sourceName, when, type GuardItem, type GuardSummary, type Settings as S, type State } from './api';
import { Badge, Button, Card, Empty, Icon, Toggle, useToast } from './ui';

/** Settings card: the form spam guard. */
export function GuardCard( { state, s, setS }: { state: State; s: S; setS: ( s: S ) => void } ) {
	const g = s.guard;
	const sum = state.guard;
	const set = ( patch: Partial< S[ 'guard' ] > ) => setS( { ...s, guard: { ...g, ...patch } } );
	return (
		<Card title={ __( 'Block form spam', 'digimail-smtp' ) } aside={ g.enabled ? <Badge tone="ok">{ __( 'On', 'digimail-smtp' ) }</Badge> : <Badge tone="wait">{ __( 'Off', 'digimail-smtp' ) }</Badge> }>
			<div className="dms-form">
				<Toggle checked={ g.enabled } onChange={ ( v ) => set( { enabled: v } ) } label={ __( 'Stop bots before the form sends any email', 'digimail-smtp' ) }
					hint={ __( 'Invisible to visitors: no puzzle, nothing to click. Bot submissions are refused, so no notification or auto-reply goes out and nothing reaches your contact list. Works with Contact Form 7, WPForms, Elementor Pro, Fluent Forms, Gravity Forms, Ninja Forms, Formidable, Bricks and WooCommerce checkout.', 'digimail-smtp' ) } />
				{ g.enabled && (
					<Toggle checked={ g.core } onChange={ ( v ) => set( { core: v } ) } label={ __( 'Also protect WordPress registration, lost password and comment forms', 'digimail-smtp' ) }
						hint={ __( 'Bots use these forms to make your site email addresses they type in. Includes WooCommerce account registration. Logged-in users are never checked; spam comments go to the Spam folder.', 'digimail-smtp' ) } />
				) }
				{ g.enabled && (
					<Toggle checked={ g.badge } onChange={ ( v ) => set( { badge: v } ) } label={ __( 'Show admins a note under each form', 'digimail-smtp' ) }
						hint={ __( 'When you are logged in as an admin, each form on your site shows whether the spam guard protects it. Visitors never see it.', 'digimail-smtp' ) } />
				) }
				{ g.enabled && (
					<Toggle checked={ g.akismet && sum.akismet } disabled={ ! sum.akismet } onChange={ ( v ) => set( { akismet: v } ) } label={ __( 'Also ask Akismet', 'digimail-smtp' ) }
						hint={ sum.akismet
							? __( 'Off by default. When on, only submissions that already look doubtful are sent to Akismet (name, email, message, IP address and browser) for a second opinion.', 'digimail-smtp' )
							: __( 'Akismet is not set up on this site.', 'digimail-smtp' ) } />
				) }
				{ ! g.enabled && <p className="dms-small dms-error">{ __( 'Without it, bots can use your forms to send email to addresses they type in. Bounces and spam reports from those emails can get sending paused.', 'digimail-smtp' ) }</p> }
				{ g.enabled && (
					<p className="dms-small dms-muted">{ sprintf(
						/* translators: 1: blocked submissions, 2: checked submissions. */
						__( 'Last 30 days: %1$s of %2$s submissions blocked. See them in the Customers tab.', 'digimail-smtp' ),
						num( sum.blocked ), num( sum.checked )
					) }</p>
				) }
			</div>
		</Card>
	);
}

/** Submissions the guard blocked, with "not spam" to put one back. */
export function GuardLog( { summary }: { summary: GuardSummary } ) {
	const toast = useToast();
	const [ items, setItems ] = useState< GuardItem[] | null >( null );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const [ open, setOpen ] = useState( '' );
	const load = useCallback( () => call< { items: GuardItem[] } >( 'guard/log' ).then( ( r ) => setItems( r.items ) ).catch( ( e ) => setErr( e.message ) ), [] );
	useEffect( () => {
		load();
	}, [ load ] );

	const restore = async ( id: string ) => {
		setBusy( id );
		try {
			await call( 'guard/restore', { id } );
			setItems( ( list ) => ( list ?? [] ).filter( ( i ) => i.id !== id ) );
			toast( __( 'Marked as not spam. This address will not be blocked again.', 'digimail-smtp' ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( '' );
		}
	};

	const top = Object.entries( summary.reasons ).slice( 0, 4 );

	return (
		<Card title={ __( 'Spam blocked', 'digimail-smtp' ) } aside={ <Button variant="ghost" size="sm" onClick={ load } aria-label={ __( 'Reload', 'digimail-smtp' ) }><Icon name="refresh" size={ 15 } /></Button> }>
			<p className="dms-small dms-muted">
				{ sprintf(
					/* translators: 1: blocked submissions, 2: checked submissions. */
					__( 'Last 30 days: %1$s of %2$s submissions blocked. No email was sent for them and they were not saved as contacts.', 'digimail-smtp' ),
					num( summary.blocked ), num( summary.checked )
				) }
				{ top.length > 0 && <> { __( 'Most common reasons:', 'digimail-smtp' ) } { top.map( ( [ r, n ] ) => `${ GUARD_REASON[ r ] ?? r } (${ num( n ) })` ).join( '; ' ) }.</> }
			</p>
			{ err && <p className="dms-error">{ err }</p> }
			{ ! items && ! err && <div className="dms-skel" style={ { height: 240 } } /> }
			{ items && items.length === 0 && (
				<Empty icon={ <Icon name="shield" size={ 26 } /> } title={ __( 'Nothing blocked yet', 'digimail-smtp' ) }>
					{ __( 'Bot submissions show up here. If a real customer says the form did not work, find them here and click “Not spam”.', 'digimail-smtp' ) }
				</Empty>
			) }
			{ items && items.length > 0 && (
				<table className="dms-table">
					<thead><tr>
						<th>{ __( 'Sender', 'digimail-smtp' ) }</th>
						<th>{ __( 'Form', 'digimail-smtp' ) }</th>
						<th>{ __( 'Why', 'digimail-smtp' ) }</th>
						<th>{ __( 'Time', 'digimail-smtp' ) }</th>
						<th />
					</tr></thead>
					<tbody>
						{ items.map( ( i ) => (
							<Fragment key={ i.id }>
								<tr>
									<td className="dms-ellipsis">
										<strong>{ i.name || i.email || '—' }</strong>
										{ i.name && i.email && <div className="dms-muted dms-small">{ i.email }</div> }
										{ i.phone && <div className="dms-muted dms-small">{ i.phone }</div> }
									</td>
									<td className="dms-small">{ [ sourceName( i.source ), i.form ].filter( Boolean ).join( ' · ' ) }<div className="dms-muted">{ i.ip }</div></td>
									<td className="dms-small">
										<ul className="dms-reasons">{ i.reasons.map( ( r ) => <li key={ r }>{ GUARD_REASON[ r ] ?? r }</li> ) }</ul>
										{ i.text && <button type="button" className="dms-link" onClick={ () => setOpen( open === i.id ? '' : i.id ) }>{ open === i.id ? __( 'Hide message', 'digimail-smtp' ) : __( 'Show message', 'digimail-smtp' ) }</button> }
									</td>
									<td className="dms-small dms-muted" title={ new Date( i.at * 1000 ).toLocaleString() }>{ when( new Date( i.at * 1000 ).toISOString() ) }</td>
									<td className="dms-actions"><Button size="sm" variant="secondary" busy={ busy === i.id } onClick={ () => restore( i.id ) }>{ __( 'Not spam', 'digimail-smtp' ) }</Button></td>
								</tr>
								{ open === i.id && <tr className="dms-subrow"><td colSpan={ 5 }><pre className="dms-message">{ i.text }</pre></td></tr> }
							</Fragment>
						) ) }
					</tbody>
				</table>
			) }
			{ items && items.length > 0 && (
				<p className="dms-small dms-muted">{ sprintf(
					/* translators: %s: number of entries kept. */
					_n( 'The latest %s blocked submission is kept on this website.', 'The latest %s blocked submissions are kept on this website.', items.length, 'digimail-smtp' ),
					num( items.length )
				) }</p>
			) }
		</Card>
	);
}
