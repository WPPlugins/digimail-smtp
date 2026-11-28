/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call, num, when } from './api';
import { Badge, Button, Card, Field, Icon, Notice, Toggle, useToast } from './ui';

type Settings = { enabled: boolean; optin: boolean; optin_label: string; carts: boolean };
type Auto = { id: string; name: string; kind: string; status: 'draft' | 'active' | 'paused'; sent: number; orders: number; revenue: number; url: string };
type ShopState = {
	settings: Settings;
	default_label: string;
	woocommerce: boolean;
	blocks: boolean;
	pending: number;
	last: { at: number; ok?: number; error?: string } | null;
	summary: { automations: Auto[]; email_orders_30d: number; email_revenue_30d: number; manage_url: string } | null;
	error: string;
	app: string;
};

const money = ( v: number ) => `${ Math.round( v ).toLocaleString( 'vi-VN' ) }₫`;

const KIND: Record< string, string > = {
	welcome: __( 'Welcome new subscribers', 'digimail-smtp' ),
	order_followup: __( 'Thank-you after purchase', 'digimail-smtp' ),
	abandoned_cart: __( 'Abandoned cart reminder', 'digimail-smtp' ),
	review_request: __( 'Review request', 'digimail-smtp' ),
};

/** WooCommerce tab: the checkout checkbox, order and cart reporting, and the shop emails. */
export function Shop() {
	const toast = useToast();
	const [ st, setSt ] = useState< ShopState | null >( null );
	const [ form, setForm ] = useState< Settings | null >( null );
	const [ busy, setBusy ] = useState< string | null >( null );
	const [ err, setErr ] = useState( '' );

	const take = ( r: ShopState ) => {
		setSt( r );
		setForm( { ...r.settings } );
	};
	useEffect( () => {
		call< ShopState >( 'shop' ).then( take ).catch( ( e ) => setErr( ( e as Error ).message ) );
	}, [] );

	if ( err && ! st ) {
		return <Notice tone="bad">{ err }</Notice>;
	}
	if ( ! st || ! form ) {
		return <div className="dms-skel" style={ { height: 360 } } />;
	}
	if ( ! st.woocommerce ) {
		return <Notice tone="info" title={ __( 'WooCommerce is not active', 'digimail-smtp' ) }>{ __( 'Turn on WooCommerce to use the shop emails.', 'digimail-smtp' ) }</Notice>;
	}

	const save = async ( next: Settings ) => {
		setBusy( 'save' );
		try {
			take( await call< ShopState >( 'shop/save', next ) );
			toast( next.enabled ? __( 'Shop settings saved.', 'digimail-smtp' ) : __( 'Shop emails are off.', 'digimail-smtp' ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};
	const sync = async () => {
		setBusy( 'sync' );
		try {
			take( await call< ShopState >( 'shop/sync', {} ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};
	const set = ( patch: Partial< Settings > ) => setForm( { ...form, ...patch } );
	const dirty = JSON.stringify( form ) !== JSON.stringify( st.settings );
	const autos = st.summary?.automations.filter( ( a ) => a.kind !== 'welcome' ) ?? [];
	const manage = st.summary?.manage_url ?? `${ st.app }/app/tu-dong`;

	if ( ! st.settings.enabled ) {
		return (
			<div className="dms-shop-intro">
				<Card>
					<div className="dms-shop-hero">
						<div className="dms-shop-icon"><Icon name="cart" size={ 22 } /></div>
						<div>
							<h2>{ __( 'Emails that sell for your shop', 'digimail-smtp' ) }</h2>
							<p>{ __( 'DigiMail sends these by itself, from your own domain, with the products of each order:', 'digimail-smtp' ) }</p>
							<ul className="dms-checks">
								<li><Icon name="check" size={ 16 } /> { __( 'A thank-you after payment, and a check-in 7 days later.', 'digimail-smtp' ) }</li>
								<li><Icon name="check" size={ 16 } /> { __( 'A reminder when a shopper leaves checkout, with a button that brings their cart back.', 'digimail-smtp' ) }</li>
								<li><Icon name="check" size={ 16 } /> { __( 'A review request a few days after the order is completed.', 'digimail-smtp' ) }</li>
								<li><Icon name="check" size={ 16 } /> { __( 'An unticked “Email me news and offers” checkbox at checkout, so you only email people who agreed.', 'digimail-smtp' ) }</li>
								<li><Icon name="check" size={ 16 } /> { __( 'A report of the revenue that came from your emails.', 'digimail-smtp' ) }</li>
							</ul>
							<Button busy={ busy === 'save' } onClick={ () => save( { ...form, enabled: true } ) }>{ __( 'Turn on shop emails', 'digimail-smtp' ) }</Button>
							<p className="dms-small dms-muted">{ __( 'This sends each order and saved cart (email, name, products, total) to your DigiMail account. Nothing is emailed until you turn on an email series on digimail.vn.', 'digimail-smtp' ) }</p>
						</div>
					</div>
				</Card>
			</div>
		);
	}

	return (
		<div className="dms-grid-main">
			<div className="dms-col">
				<Card title={ __( 'Shop emails', 'digimail-smtp' ) } aside={ <a className="dms-btn dms-btn-secondary dms-btn-sm" href={ manage } target="_blank" rel="noreferrer">{ __( 'Edit on digimail.vn', 'digimail-smtp' ) } <Icon name="external" size={ 14 } /></a> }>
					{ st.error && <p className="dms-error">{ st.error }</p> }
					{ st.summary && (
						<div className="dms-kpis dms-kpis-2">
							<div><span>{ __( 'Revenue from email, 30 days', 'digimail-smtp' ) }</span><strong>{ money( st.summary.email_revenue_30d ) }</strong></div>
							<div><span>{ __( 'Orders from email, 30 days', 'digimail-smtp' ) }</span><strong>{ num( st.summary.email_orders_30d ) }</strong><em>{ __( 'Clicked an email in the 7 days before paying', 'digimail-smtp' ) }</em></div>
						</div>
					) }
					{ st.summary && autos.length === 0 && (
						<div className="dms-empty-inline">
							<p>{ __( 'No email series yet. Pick one on digimail.vn: the text is ready, you only turn it on.', 'digimail-smtp' ) }</p>
							<a className="dms-btn dms-btn-primary" href={ manage } target="_blank" rel="noreferrer">{ __( 'Set up shop emails', 'digimail-smtp' ) } <Icon name="external" size={ 14 } /></a>
						</div>
					) }
					{ autos.length > 0 && (
						<table className="dms-table">
							<thead><tr><th>{ __( 'Email series', 'digimail-smtp' ) }</th><th>{ __( 'Status', 'digimail-smtp' ) }</th><th className="num">{ __( 'Sent', 'digimail-smtp' ) }</th><th className="num">{ __( 'Orders', 'digimail-smtp' ) }</th><th className="num">{ __( 'Revenue', 'digimail-smtp' ) }</th></tr></thead>
							<tbody>
								{ autos.map( ( a ) => (
									<tr key={ a.id }>
										<td><a href={ a.url } target="_blank" rel="noreferrer">{ a.name }</a><div className="dms-small dms-muted">{ KIND[ a.kind ] ?? '' }</div></td>
										<td>{ a.status === 'active' ? <Badge tone="ok">{ __( 'Running', 'digimail-smtp' ) }</Badge> : a.status === 'paused' ? <Badge tone="wait">{ __( 'Paused', 'digimail-smtp' ) }</Badge> : <Badge>{ __( 'Draft', 'digimail-smtp' ) }</Badge> }</td>
										<td className="num">{ num( a.sent ) }</td>
										<td className="num">{ num( a.orders ) }</td>
										<td className="num">{ a.orders ? money( a.revenue ) : '–' }</td>
									</tr>
								) ) }
							</tbody>
						</table>
					) }
					<div className="dms-row-between">
						<span className="dms-small dms-muted">
							{ st.last?.error
								? sprintf( /* translators: %s: error message. */ __( 'Last sync failed: %s', 'digimail-smtp' ), st.last.error )
								: st.last
									? sprintf( /* translators: %s: time. */ __( 'Orders and carts last sent %s.', 'digimail-smtp' ), when( new Date( st.last.at * 1000 ).toISOString() ) )
									: __( 'Orders show up on digimail.vn a few seconds after they are placed.', 'digimail-smtp' ) }
							{ st.pending > 0 && <> { sprintf( /* translators: %s: number of items waiting. */ __( '%s waiting to be sent.', 'digimail-smtp' ), num( st.pending ) ) }</> }
						</span>
						{ st.pending > 0 && <Button size="sm" variant="secondary" busy={ busy === 'sync' } onClick={ sync }>{ __( 'Send now', 'digimail-smtp' ) }</Button> }
					</div>
				</Card>
			</div>
			<div className="dms-col">
				<Card title={ __( 'Checkout', 'digimail-smtp' ) }>
					<div className="dms-form">
						<Toggle checked={ form.optin } onChange={ ( v ) => set( { optin: v } ) } label={ __( 'Show an “email me news” checkbox', 'digimail-smtp' ) }
							hint={ __( 'Unticked by default. Shoppers who tick it join your contact list, and shop emails go to them.', 'digimail-smtp' ) } />
						{ form.optin && (
							<Field label={ __( 'Checkbox text', 'digimail-smtp' ) } htmlFor="dms-optin-label">
								<input id="dms-optin-label" type="text" maxLength={ 200 } value={ form.optin_label } onChange={ ( e ) => set( { optin_label: e.target.value } ) } placeholder={ st.default_label } />
							</Field>
						) }
						<Toggle checked={ form.carts } onChange={ ( v ) => set( { carts: v } ) } label={ __( 'Save carts for the reminder email', 'digimail-smtp' ) }
							hint={ __( 'When a shopper types their email at checkout, the cart is kept for 30 days. A short note under the email field tells them.', 'digimail-smtp' ) } />
						<div className="dms-row-between">
							<Button variant="ghost" size="sm" onClick={ () => save( { ...form, enabled: false } ) }>{ __( 'Turn off shop emails', 'digimail-smtp' ) }</Button>
							<Button disabled={ ! dirty } busy={ busy === 'save' } onClick={ () => save( form ) }>{ __( 'Save', 'digimail-smtp' ) }</Button>
						</div>
						{ ! st.blocks && <p className="dms-small dms-muted">{ __( 'Your WooCommerce shows the checkbox on the classic checkout only. Update WooCommerce to show it on the block checkout too.', 'digimail-smtp' ) }</p> }
					</div>
				</Card>
			</div>
		</div>
	);
}
