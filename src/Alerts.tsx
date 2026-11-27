/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, Fragment, useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { call, num, when } from './api';
import { Badge, Button, Card, Icon, Toggle, useToast } from './ui';

type Chat = { id: string; title: string; kind: string; created_at: string };
type Recent = { kind: string; level: 'bad' | 'warn' | 'good'; title: string; body: string; link: string | null; created_at: string };
type AlertsInfo = {
	telegram: { available: boolean; bot: string | null; chats: Chat[] };
	prefs: { email: boolean; telegram: boolean; weekly?: boolean };
	emails: string[];
	recent: Recent[];
};
type Link = { bot: string; start_url: string; group_url: string; expires_at: string };

const LEVEL: Record< Recent[ 'level' ], 'bad' | 'wait' | 'ok' > = { bad: 'bad', warn: 'wait', good: 'ok' };

/** Settings card: alerts by Telegram and email. */
export function AlertsCard() {
	const toast = useToast();
	const [ info, setInfo ] = useState< AlertsInfo | null >( null );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const [ link, setLink ] = useState< Link | null >( null );
	const watch = useRef< ReturnType< typeof setInterval > | null >( null );

	const load = useCallback( () => call< AlertsInfo >( 'alerts' ).then( ( r ) => {
		setInfo( r );
		setErr( '' );
		return r;
	} ).catch( ( e ) => {
		setErr( e.message );
		return null;
	} ), [] );
	useEffect( () => {
		load();
		return () => {
			if ( watch.current ) {
				clearInterval( watch.current );
			}
		};
	}, [ load ] );

	const prefs = async ( p: AlertsInfo[ 'prefs' ] ) => {
		setBusy( 'prefs' );
		try {
			setInfo( await call< AlertsInfo >( 'alerts/prefs', p ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( '' );
		}
	};

	const connect = async () => {
		setBusy( 'link' );
		try {
			const l = await call< Link >( 'alerts/telegram', {} );
			setLink( l );
			window.open( l.start_url, '_blank', 'noopener' );
			// Watch for the new chat for two minutes.
			const before = info?.telegram.chats.length ?? 0;
			let n = 0;
			if ( watch.current ) {
				clearInterval( watch.current );
			}
			watch.current = setInterval( async () => {
				n++;
				const r = await load();
				if ( ( r && r.telegram.chats.length > before ) || n > 40 ) {
					if ( watch.current ) {
						clearInterval( watch.current );
					}
					if ( r && r.telegram.chats.length > before ) {
						setLink( null );
						toast( __( 'Telegram connected.', 'digimail-smtp' ) );
					}
				}
			}, 3000 );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( '' );
		}
	};

	const remove = async ( c: Chat ) => {
		setBusy( c.id );
		try {
			setInfo( await call< AlertsInfo >( 'alerts/telegram/remove', { id: c.id } ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( '' );
		}
	};

	const test = async () => {
		setBusy( 'test' );
		try {
			const r = await call< { telegram: number; email: number } >( 'alerts/test', {} );
			toast( r.telegram + r.email > 0
				? sprintf( /* translators: 1: Telegram chats, 2: email addresses. */ __( 'Test alert sent: %1$s Telegram, %2$s email.', 'digimail-smtp' ), num( r.telegram ), num( r.email ) )
				: __( 'Nothing was sent: turn on email or connect Telegram first.', 'digimail-smtp' ), r.telegram + r.email > 0 ? 'ok' : 'bad' );
			load();
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( '' );
		}
	};

	const chats = info?.telegram.chats ?? [];
	const on = !! info && ( ( info.prefs.telegram && chats.length > 0 ) || ( info.prefs.email && info.emails.length > 0 ) );

	return (
		<Card title={ __( 'Alerts', 'digimail-smtp' ) } aside={ info ? ( on ? <Badge tone="ok">{ __( 'On', 'digimail-smtp' ) }</Badge> : <Badge tone="wait">{ __( 'Off', 'digimail-smtp' ) }</Badge> ) : null }>
			{ err && <p className="dms-error">{ err }</p> }
			{ ! info && ! err && <div className="dms-skel" style={ { height: 120 } } /> }
			{ info && (
				<div className="dms-form">
					<p className="dms-small dms-muted">{ __( 'DigiMail tells you when emails fail, the quota is nearly used up, bounces or spam reports rise, the plugin stops reporting, forms are hit by bots, or something changes with your domain. The same problem is repeated at most once a day.', 'digimail-smtp' ) }</p>

					<Toggle checked={ info.prefs.telegram } disabled={ busy === 'prefs' || ! info.telegram.available } onChange={ ( v ) => prefs( { ...info.prefs, telegram: v } ) }
						label={ __( 'Telegram', 'digimail-smtp' ) }
						hint={ ! info.telegram.available
							? __( 'Telegram alerts are not available yet.', 'digimail-smtp' )
							: chats.length
								? sprintf( /* translators: %s: number of chats. */ _n( 'Sent to %s connected chat.', 'Sent to %s connected chats.', chats.length, 'digimail-smtp' ), num( chats.length ) )
								: sprintf( /* translators: %s: bot username. */ __( 'Connect your Telegram (or a group) to the %s bot.', 'digimail-smtp' ), info.telegram.bot ?? '' ) } />

					{ info.telegram.available && (
						<div className="dms-chats">
							{ chats.map( ( c ) => (
								<div key={ c.id } className="dms-chat">
									<Icon name={ c.kind === 'private' ? 'send' : 'users' } size={ 15 } />
									<span className="dms-grow">{ c.title }{ c.kind !== 'private' && <span className="dms-muted dms-small"> · { __( 'group', 'digimail-smtp' ) }</span> }</span>
									<Button size="sm" variant="ghost" busy={ busy === c.id } onClick={ () => remove( c ) }>{ __( 'Remove', 'digimail-smtp' ) }</Button>
								</div>
							) ) }
							<div className="dms-actions">
								<Button size="sm" busy={ busy === 'link' } onClick={ connect }>{ chats.length ? __( 'Connect another Telegram', 'digimail-smtp' ) : __( 'Connect Telegram', 'digimail-smtp' ) }</Button>
							</div>
							{ link && (
								<div className="dms-cf">
									<strong>{ __( 'Finish in Telegram', 'digimail-smtp' ) }</strong>
									<span className="dms-small">{ sprintf( /* translators: %s: bot username. */ __( 'Telegram opens a chat with %s: press Start. This page updates by itself once it is connected.', 'digimail-smtp' ), link.bot ) }</span>
									<div className="dms-actions">
										<a className="dms-btn dms-btn-secondary dms-btn-sm" href={ link.start_url } target="_blank" rel="noreferrer">{ __( 'Open Telegram', 'digimail-smtp' ) } <Icon name="external" size={ 13 } /></a>
										<a className="dms-btn dms-btn-ghost dms-btn-sm" href={ link.group_url } target="_blank" rel="noreferrer">{ __( 'Add to a group instead', 'digimail-smtp' ) } <Icon name="external" size={ 13 } /></a>
									</div>
									<span className="dms-small dms-muted">{ __( 'The link works once and expires in 30 minutes.', 'digimail-smtp' ) }</span>
								</div>
							) }
						</div>
					) }

					<Toggle checked={ info.prefs.email } disabled={ busy === 'prefs' } onChange={ ( v ) => prefs( { ...info.prefs, email: v } ) }
						label={ __( 'Email', 'digimail-smtp' ) }
						hint={ sprintf( /* translators: %s: email addresses. */ __( 'To %s (the users of your DigiMail account).', 'digimail-smtp' ), info.emails.join( ', ' ) ) } />

					{ info.prefs.weekly !== undefined && (
						<Toggle checked={ info.prefs.weekly } disabled={ busy === 'prefs' } onChange={ ( v ) => prefs( { ...info.prefs, weekly: v } ) }
							label={ __( 'Weekly summary by email', 'digimail-smtp' ) }
							hint={ __( 'Every Monday morning: emails sent last week, delivery rate, spam blocked on each website and the month’s quota. Nothing is sent after a quiet week.', 'digimail-smtp' ) } />
					) }

					<div><Button variant="secondary" size="sm" busy={ busy === 'test' } disabled={ ! on } onClick={ test }><Icon name="bell" size={ 14 } /> { __( 'Send a test alert', 'digimail-smtp' ) }</Button></div>

					{ info.recent.length > 0 && (
						<div className="dms-recent">
							<strong className="dms-small">{ __( 'Recent alerts', 'digimail-smtp' ) }</strong>
							<ul>
								{ info.recent.slice( 0, 5 ).map( ( r ) => (
									<li key={ r.created_at + r.kind } title={ r.body }>
										<Badge tone={ LEVEL[ r.level ] }>{ when( r.created_at ) }</Badge> { r.title }
									</li>
								) ) }
							</ul>
						</div>
					) }
				</div>
			) }
		</Card>
	);
}
