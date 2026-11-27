/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, createInterpolateElement, Fragment, useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call, num, type State } from './api';
import { Badge, Button, Card, copyText, Field, Icon, Notice, useToast } from './ui';

type Provider = { key: string; name: string; guide: string; url: string | null };
type Zone = { apex: string; nameservers: string[]; provider: Provider } | null;
type Rec = {
	purpose: 'dkim' | 'mail_from_mx' | 'mail_from_spf' | 'dmarc';
	type: string;
	name: string;
	host: string;
	value: string;
	priority: number | null;
	required: boolean;
	state: 'ok' | 'missing' | 'wrong' | 'unknown';
	found: string[];
	note: string | null;
};
type Dns = {
	domain: string;
	status: string;
	zone: Zone;
	records: Rec[];
	summary: { ok: number; total: number; required: number; ok_required: number; dns_ready: boolean };
	cloudflare: { connections: number; can_apply: boolean; token_url: string };
};
type Applied = { zone: string; created: number; problems: number; outcomes: { type: string; name: string; action: string; message: string | null }[] };
export type DomainInfo = {
	domain: string;
	eligible: boolean;
	state: 'none' | 'taken' | 'pending' | 'verified' | 'failed';
	id?: string;
	dns?: Dns;
	zone?: Zone;
	can_apply?: boolean;
	token_url?: string;
	sender?: { mode: 'shared' | 'domain'; email: string };
	applied?: Applied;
};

const RECORD_STATE: Record< Rec[ 'state' ], { label: string; tone: 'ok' | 'wait' | 'bad' | 'muted' } > = {
	ok: { label: __( 'Correct', 'digimail-smtp' ), tone: 'ok' },
	missing: { label: __( 'Not added yet', 'digimail-smtp' ), tone: 'wait' },
	wrong: { label: __( 'Wrong value', 'digimail-smtp' ), tone: 'bad' },
	unknown: { label: __( 'Could not check', 'digimail-smtp' ), tone: 'muted' },
};

/** Value with a copy button. */
function Copy( { text, label }: { text: string; label: string } ) {
	const toast = useToast();
	return (
		<button type="button" className="dms-copy" title={ __( 'Copy', 'digimail-smtp' ) } aria-label={ sprintf( /* translators: %s: what is copied. */ __( 'Copy %s', 'digimail-smtp' ), label ) }
			onClick={ async () => toast( ( await copyText( text ) ) ? __( 'Copied.', 'digimail-smtp' ) : __( 'Could not copy. Select the text and copy it by hand.', 'digimail-smtp' ) ) }>
			<code>{ text }</code><Icon name="copy" size={ 14 } />
		</button>
	);
}

/** Settings card: verify the website's own domain so it stops sending from the shared address. */
export function DomainCard( { state, setState }: { state: State; setState: ( s: State ) => void } ) {
	const toast = useToast();
	const [ info, setInfo ] = useState< DomainInfo | null >( null );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const [ token, setToken ] = useState( '' );
	const [ pick, setPick ] = useState( '' );

	const load = useCallback( () => call< DomainInfo >( 'domain' ).then( ( r ) => {
		setInfo( r );
		setErr( '' );
		return r;
	} ).catch( ( e ) => {
		setErr( e.message );
		return null;
	} ), [] );
	useEffect( () => {
		load();
	}, [ load ] );

	// While waiting for DNS, look again every 30 seconds for 10 minutes.
	const waiting = info?.state === 'pending';
	useEffect( () => {
		if ( ! waiting ) {
			return;
		}
		let n = 0;
		const t = setInterval( () => {
			n++;
			if ( n > 20 || document.hidden ) {
				if ( n > 20 ) {
					clearInterval( t );
				}
				return;
			}
			load();
		}, 30000 );
		return () => clearInterval( t );
	}, [ waiting, load ] );

	// Verified: the sender changes, so the whole screen needs fresh state.
	const verified = info?.state === 'verified';
	useEffect( () => {
		if ( verified && state.status.sender?.mode === 'shared' ) {
			call< State >( 'state?refresh=1' ).then( setState ).catch( () => {} );
		}
	}, [ verified, state.status.sender?.mode, setState ] );

	const act = async ( key: string, path: string, body: object = {} ) => {
		setBusy( key );
		try {
			const r = await call< DomainInfo >( path, body );
			setInfo( r );
			return r;
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
			return null;
		} finally {
			setBusy( '' );
		}
	};

	const cloudflare = async () => {
		const r = await act( 'cf', 'domain/cloudflare', { token } );
		if ( r?.applied ) {
			setToken( '' );
			toast( r.applied.problems > 0
				? sprintf( /* translators: %s: number of records. */ __( 'Added what could be added. %s records need a look: see the list.', 'digimail-smtp' ), num( r.applied.problems ) )
				: __( 'Records added in Cloudflare. Verification usually finishes within a few minutes.', 'digimail-smtp' ) );
		}
	};

	const zoneFile = async () => {
		setBusy( 'zone' );
		try {
			const r = await call< { text: string } >( 'domain/zonefile' );
			const url = URL.createObjectURL( new Blob( [ r.text ], { type: 'text/plain;charset=utf-8' } ) );
			const a = document.createElement( 'a' );
			a.href = url;
			a.download = `digimail-${ info?.dns?.domain ?? 'dns' }.txt`;
			a.click();
			URL.revokeObjectURL( url );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( '' );
		}
	};

	const badge = ! info ? null : info.state === 'verified'
		? <Badge tone="ok">{ __( 'Verified', 'digimail-smtp' ) }</Badge>
		: info.state === 'pending'
			? <Badge tone="wait">{ __( 'Waiting for DNS', 'digimail-smtp' ) }</Badge>
			: info.state === 'failed'
				? <Badge tone="bad">{ __( 'Not verified', 'digimail-smtp' ) }</Badge>
				: <Badge>{ __( 'Shared address', 'digimail-smtp' ) }</Badge>;

	const zone = info?.dns?.zone ?? info?.zone ?? null;
	const isCf = zone?.provider.key === 'cloudflare' || ( info?.dns?.cloudflare.can_apply ?? info?.can_apply ?? false );
	const canApply = info?.dns?.cloudflare.can_apply ?? info?.can_apply ?? false;
	const tokenUrl = info?.dns?.cloudflare.token_url ?? info?.token_url ?? '';
	const choices = info && zone && zone.apex !== info.domain && info.domain.endsWith( `.${ zone.apex }` ) ? [ info.domain, zone.apex ] : null;

	return (
		<Card title={ <span id="dms-domain">{ __( 'Sending domain', 'digimail-smtp' ) }</span> } aside={ badge }>
			{ err && <p className="dms-error">{ err }</p> }
			{ ! info && ! err && <div className="dms-skel" style={ { height: 120 } } /> }

			{ info && ! info.eligible && (
				<p className="dms-muted dms-small">{ __( 'This website runs on an IP address or localhost, so it has no domain to verify. It keeps sending from the shared address.', 'digimail-smtp' ) }</p>
			) }

			{ info?.eligible && info.state === 'taken' && (
				<Notice tone="wait" title={ sprintf( /* translators: %s: domain. */ __( '%s is already in another DigiMail account', 'digimail-smtp' ), info.domain ) }>
					{ __( 'Log in to that account on digimail.vn, or contact DigiMail if you own this domain.', 'digimail-smtp' ) }
				</Notice>
			) }

			{ info?.eligible && info.state === 'none' && (
				<div className="dms-form">
					<p>{ createInterpolateElement(
						sprintf(
							/* translators: 1: shared address, 2: example address on the site's domain. */
							__( 'The website sends from <code>%1$s</code>. Verify your domain to send from an address like <code>%2$s</code>: Gmail and Outlook trust it more, emails land in the inbox more often, and the shared address’s daily limit no longer applies.', 'digimail-smtp' ),
							info.sender?.email ?? '', `noreply@${ pick || info.domain }`
						),
						{ code: <code /> }
					) }</p>
					{ choices && (
						<Field label={ __( 'Domain to verify', 'digimail-smtp' ) } htmlFor="dms-domain-pick" hint={ __( 'Verifying the main domain covers every subdomain of it.', 'digimail-smtp' ) }>
							<select id="dms-domain-pick" value={ pick || choices[ 0 ] } onChange={ ( e ) => setPick( e.target.value ) }>
								{ choices.map( ( c ) => <option key={ c } value={ c }>{ c }</option> ) }
							</select>
						</Field>
					) }
					{ zone && <p className="dms-small dms-muted">{ createInterpolateElement(
						sprintf( /* translators: 1: domain, 2: DNS provider. */ __( 'DNS of <strong>%1$s</strong> is managed at <strong>%2$s</strong>.', 'digimail-smtp' ), zone.apex, zone.provider.name ),
						{ strong: <strong /> }
					) }{ isCf && <> { __( 'You can add the records with one click through Cloudflare.', 'digimail-smtp' ) }</> }</p> }
					<div>
						<Button busy={ busy === 'add' } onClick={ () => act( 'add', 'domain/add', pick ? { domain: pick } : {} ) }>
							{ sprintf( /* translators: %s: domain name. */ __( 'Verify %s', 'digimail-smtp' ), pick || info.domain ) }
						</Button>
					</div>
				</div>
			) }

			{ info?.eligible && info.state === 'verified' && (
				<Notice tone="ok" title={ sprintf( /* translators: %s: domain. */ __( '%s is verified', 'digimail-smtp' ), info.dns?.domain ?? info.domain ) }>
					{ info.sender?.mode === 'domain'
						? createInterpolateElement( sprintf( /* translators: %s: sender address. */ __( 'The website sends from <code>%s</code>.', 'digimail-smtp' ), info.sender.email ), { code: <code /> } )
						: __( 'The website switches to your domain within a minute.', 'digimail-smtp' ) }
				</Notice>
			) }

			{ info?.eligible && ( info.state === 'pending' || info.state === 'failed' ) && info.dns && (
				<div className="dms-form">
					<p className="dms-small">
						{ sprintf(
							/* translators: 1: correct records, 2: required records. */
							__( '%1$s of %2$s required DNS records are correct.', 'digimail-smtp' ),
							num( info.dns.summary.ok_required ), num( info.dns.summary.required )
						) }{ ' ' }
						{ info.dns.summary.dns_ready
							? __( 'DNS is ready: DigiMail confirms the domain within a few minutes, then the website switches to it by itself.', 'digimail-smtp' )
							: __( 'Add the records below where your domain’s DNS is managed. Changes usually show within minutes, sometimes a few hours.', 'digimail-smtp' ) }
					</p>

					{ isCf && ! info.dns.summary.dns_ready && (
						<div className="dms-cf">
							<strong>{ __( 'Add them automatically through Cloudflare', 'digimail-smtp' ) }</strong>
							{ canApply ? (
								<div><Button busy={ busy === 'cf' } onClick={ cloudflare }>{ __( 'Add records in Cloudflare', 'digimail-smtp' ) }</Button></div>
							) : (
								<>
									<span className="dms-small dms-muted">{ createInterpolateElement(
										__( '<a>Create a Cloudflare API token</a> (the link fills in the right permissions: Zone Read, DNS Edit), then paste it here. DigiMail stores it encrypted and only uses it to add these records.', 'digimail-smtp' ),
										{ a: <a href={ tokenUrl } target="_blank" rel="noreferrer" /> }
									) }</span>
									<div className="dms-row">
										<input type="password" autoComplete="off" value={ token } onChange={ ( e ) => setToken( e.target.value ) } placeholder={ __( 'Cloudflare API token', 'digimail-smtp' ) } aria-label={ __( 'Cloudflare API token', 'digimail-smtp' ) } />
										<Button busy={ busy === 'cf' } disabled={ token.trim().length < 20 } onClick={ cloudflare }>{ __( 'Connect and add records', 'digimail-smtp' ) }</Button>
									</div>
								</>
							) }
						</div>
					) }

					{ zone && ! isCf && (
						<p className="dms-small dms-muted">{ createInterpolateElement(
							sprintf( /* translators: 1: DNS provider, 2: how to add records there. */ __( 'DNS is at <strong>%1$s</strong>. %2$s', 'digimail-smtp' ), zone.provider.name, zone.provider.guide ),
							{ strong: <strong /> }
						) }{ zone.provider.url && <> <a href={ zone.provider.url } target="_blank" rel="noreferrer">{ __( 'Open', 'digimail-smtp' ) } <Icon name="external" size={ 12 } /></a></> }</p>
					) }

					{ info.applied && info.applied.problems > 0 && (
						<Notice tone="wait" title={ __( 'Some records were left alone in Cloudflare', 'digimail-smtp' ) }>
							<ul className="dms-reasons">{ info.applied.outcomes.filter( ( o ) => o.action === 'conflict' || o.action === 'failed' ).map( ( o ) => <li key={ o.name + o.type }>{ o.type } { o.name }: { o.message }</li> ) }</ul>
						</Notice>
					) }

					<div className="dms-table-wrap">
						<table className="dms-table dms-dns">
							<thead><tr>
								<th>{ __( 'Type', 'digimail-smtp' ) }</th>
								<th>{ __( 'Name (host)', 'digimail-smtp' ) }</th>
								<th>{ __( 'Value', 'digimail-smtp' ) }</th>
								<th>{ __( 'Status', 'digimail-smtp' ) }</th>
							</tr></thead>
							<tbody>
								{ info.dns.records.map( ( r ) => (
									<tr key={ r.type + r.name + r.value }>
										<td><strong>{ r.type }</strong>{ ! r.required && <div className="dms-small dms-muted">{ __( 'recommended', 'digimail-smtp' ) }</div> }</td>
										<td><Copy text={ r.host || '@' } label={ __( 'name', 'digimail-smtp' ) } /></td>
										<td>
											<Copy text={ r.value } label={ __( 'value', 'digimail-smtp' ) } />
											{ r.priority !== null && <div className="dms-small dms-muted">{ sprintf( /* translators: %s: MX priority. */ __( 'Priority: %s', 'digimail-smtp' ), r.priority ) }</div> }
											{ r.type === 'CNAME' && isCf && <div className="dms-small dms-muted">{ __( 'Proxy off (DNS only)', 'digimail-smtp' ) }</div> }
										</td>
										<td>
											<Badge tone={ RECORD_STATE[ r.state ].tone }>{ RECORD_STATE[ r.state ].label }</Badge>
											{ r.state !== 'ok' && r.note && <div className="dms-small dms-muted">{ r.note }</div> }
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</div>
					<div className="dms-actions">
						<Button busy={ busy === 'check' } onClick={ () => act( 'check', 'domain/check' ) }><Icon name="refresh" size={ 15 } /> { __( 'Check again', 'digimail-smtp' ) }</Button>
						<Button variant="secondary" busy={ busy === 'zone' } onClick={ zoneFile }><Icon name="download" size={ 15 } /> { __( 'Download zone file', 'digimail-smtp' ) }</Button>
					</div>
					<p className="dms-small dms-muted">{ __( 'When the domain is verified, DigiMail tells you by Telegram or email (see Alerts).', 'digimail-smtp' ) }</p>
				</div>
			) }
		</Card>
	);
}
