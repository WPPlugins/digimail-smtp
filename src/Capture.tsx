/** @jsxRuntime classic */
/** @jsx createElement */
/** @jsxFrag Fragment */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { call, num, when, type ContactList, type Settings as S, type State } from './api';
import { Badge, Button, Card, Field, Toggle, useToast } from './ui';

type Lists = { list_id: string | null; default_name: string; lists: ContactList[] };

/** Settings card: form submissions and WooCommerce buyers go to a DigiMail list. */
export function Capture( { state, s, setS }: { state: State; s: S; setS: ( s: S ) => void } ) {
	const toast = useToast();
	const c = s.capture;
	const info = state.capture;
	const [ lists, setLists ] = useState< Lists | null >( null );
	const [ busy, setBusy ] = useState< string | null >( null );
	const [ last, setLast ] = useState( info.last );
	const [ pending, setPending ] = useState( info.pending );
	const set = ( patch: Partial< S[ 'capture' ] > ) => setS( { ...s, capture: { ...c, ...patch } } );

	useEffect( () => {
		if ( c.enabled && ! lists ) {
			call< Lists >( 'lists' ).then( setLists ).catch( () => {} );
		}
	}, [ c.enabled, lists ] );

	const pick = async ( id: string ) => {
		setBusy( 'list' );
		try {
			setLists( await call< Lists >( 'list', { list_id: id } ) );
			toast( __( 'Contact list saved.', 'digimail-smtp' ) );
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};
	const sync = async () => {
		setBusy( 'sync' );
		try {
			const r = await call< { pending: number; last: State[ 'capture' ][ 'last' ] } >( 'contacts/sync', {} );
			setPending( r.pending );
			setLast( r.last );
			if ( r.last?.error ) {
				toast( r.last.error, 'bad' );
			} else {
				toast( __( 'Contacts sent to DigiMail.', 'digimail-smtp' ) );
			}
		} catch ( e ) {
			toast( ( e as Error ).message, 'bad' );
		} finally {
			setBusy( null );
		}
	};

	return (
		<Card title={ __( 'Save form contacts to DigiMail', 'digimail-smtp' ) } aside={ c.enabled ? <Badge tone="ok">{ __( 'On', 'digimail-smtp' ) }</Badge> : <Badge>{ __( 'Off', 'digimail-smtp' ) }</Badge> }>
			<div className="dms-form">
				<Toggle checked={ c.enabled } onChange={ ( v ) => set( { enabled: v } ) } label={ __( 'Add people who fill in forms to a DigiMail contact list', 'digimail-smtp' ) }
					hint={ __( 'Email, name and phone from contact, signup and order forms go straight into a list on digimail.vn, ready for your campaigns.', 'digimail-smtp' ) } />
				{ c.enabled && (
					<>
						<Toggle checked={ c.forms } onChange={ ( v ) => set( { forms: v } ) } label={ __( 'Forms on the website', 'digimail-smtp' ) }
							hint={ info.forms.length
								/* translators: %s: names of form plugins found on the site. */
								? sprintf( /* translators: %s: list of form plugins. */ __( 'Found: %s.', 'digimail-smtp' ), info.forms.join( ', ' ) )
								: __( 'No supported form plugin is active. Supported: Contact Form 7, WPForms, Elementor Pro, Fluent Forms, Gravity Forms, Ninja Forms, Formidable, Bricks.', 'digimail-smtp' ) } />
						<Toggle checked={ c.woocommerce && info.woocommerce } onChange={ ( v ) => set( { woocommerce: v } ) } label={ __( 'WooCommerce buyers', 'digimail-smtp' ) }
							hint={ info.woocommerce ? __( 'Billing email, name and phone of each new order.', 'digimail-smtp' ) : __( 'WooCommerce is not active.', 'digimail-smtp' ) } />
						<Field label={ __( 'Contact list', 'digimail-smtp' ) } htmlFor="dms-list" hint={ __( 'Saved right away. New contacts go to this list.', 'digimail-smtp' ) }>
							<select id="dms-list" disabled={ ! lists || busy === 'list' } value={ lists?.list_id ?? '' } onChange={ ( e ) => pick( e.target.value ) }>
								{ ! lists && <option value="">{ __( 'Loading…', 'digimail-smtp' ) }</option> }
								{ lists && ! lists.list_id && (
									<option value="">{ sprintf(
										/* translators: %s: list name. */
										__( '%s (created automatically)', 'digimail-smtp' ),
										lists.default_name
									) }</option>
								) }
								{ lists?.lists.map( ( l ) => (
									<option key={ l.id } value={ l.id }>{ sprintf(
										/* translators: 1: list name, 2: number of subscribers. */
										__( '%1$s (%2$s subscribers)', 'digimail-smtp' ), l.name, num( l.subscribed )
									) }</option>
								) ) }
							</select>
						</Field>
						<div className="dms-row-between">
							<span className="dms-small dms-muted">
								{ last?.error
									/* translators: %s: error message. */
									? sprintf( /* translators: %s: error message. */ __( 'Last sync failed: %s', 'digimail-smtp' ), last.error )
									: last
										? sprintf(
											/* translators: 1: number of contacts, 2: time. */
											__( '%1$s contacts added so far, last sync %2$s.', 'digimail-smtp' ),
											num( last.total ?? 0 ), when( new Date( last.at * 1000 ).toISOString() )
										)
										: __( 'No contacts yet. They show up a few seconds after someone submits a form.', 'digimail-smtp' ) }
								{ pending > 0 && <> { sprintf( /* translators: %s: number of items waiting. */ __( '%s waiting to be sent.', 'digimail-smtp' ), num( pending ) ) }</> }
							</span>
							{ pending > 0 && <Button size="sm" variant="secondary" busy={ busy === 'sync' } onClick={ sync }>{ __( 'Send now', 'digimail-smtp' ) }</Button> }
						</div>
						<p className="dms-small dms-muted">{ __( 'Send marketing email only to people who agreed to receive it. Add an “I agree to receive news” checkbox to your forms.', 'digimail-smtp' ) }</p>
					</>
				) }
			</div>
		</Card>
	);
}
