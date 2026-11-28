import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';

export type Sender = {
	mode: 'shared' | 'domain';
	email: string;
	name: string;
	reply_to: string | null;
	shared_email: string;
	verified_domains: string[];
};

export type Status = {
	site?: { id: string; name: string; url: string; status: string };
	account?: {
		name: string;
		status: 'review' | 'active' | 'suspended';
		plan: string | null;
		daily_limit: number;
		monthly_limit: number;
		sent_today: number;
		sent_month: number;
	};
	sender?: Sender;
	shared?: { daily_limit: number; sent_today: number };
	site_domain?: { domain: string; id: string | null; status: 'none' | 'pending' | 'verified' | 'failed' };
	links?: { dashboard: string; domains: string; logs: string; billing: string };
	fetched_at?: number;
};

export type Backup = {
	enabled: boolean;
	host: string;
	port: number;
	encryption: 'none' | 'ssl' | 'tls';
	username: string;
	password: string;
	from_email: string;
};

export type Settings = {
	from_name: string;
	force_from_name: boolean;
	queue: boolean;
	backup: Backup;
	controls: Record< string, boolean >;
	capture: { enabled: boolean; forms: boolean; woocommerce: boolean };
	guard: { enabled: boolean; akismet: boolean; core: boolean; badge: boolean };
	keep_data: boolean;
	diagnostics: boolean;
	debug: boolean;
};

export type State = {
	connected: boolean;
	revoked: boolean;
	token_constant: boolean;
	status: Status;
	settings: Settings;
	controls: Record< string, { group: string; label: string; hint: string } >;
	queue: { queued: number; failed: number; backup: number };
	last_failure: { at: number; error: string; subject: string } | null;
	conflicts: { file: string; name: string }[];
	interceptors: string[];
	capture: { forms: string[]; woocommerce: boolean; pending: number; last: CaptureLast | null };
	guard: GuardSummary;
	importable: { key: string; name: string; smtp: boolean }[];
	pending: string | null;
	site: { url: string; name: string; admin_email: string; user_email: string };
	env: { plugin: string; wordpress: string; php: string; cron: boolean; app: string };
};

export type GuardSummary = {
	enabled: boolean;
	akismet: boolean;
	checked: number;
	blocked: number;
	reasons: Record< string, number >;
	blocked_7d: number;
	checked_7d: number;
};

export type GuardItem = {
	id: string;
	at: number;
	source: string;
	form: string;
	page: string;
	email: string;
	name: string;
	phone: string;
	company: string;
	text: string;
	reasons: string[];
	score: number;
	ip: string;
};

/** Why the spam guard blocked a submission, in words. */
export const GUARD_REASON: Record< string, string > = {
	honeypot: __( 'Filled in the hidden trap field', 'digimail-smtp' ),
	no_js: __( 'Sent without the page script (posted straight by a bot)', 'digimail-smtp' ),
	no_token: __( 'No protection token', 'digimail-smtp' ),
	forged: __( 'Fake protection token', 'digimail-smtp' ),
	bad_pow: __( 'Wrong answer to the browser check', 'digimail-smtp' ),
	no_pow: __( 'Browser check not done', 'digimail-smtp' ),
	reused: __( 'Same token used many times', 'digimail-smtp' ),
	too_fast: __( 'Sent less than 2 seconds after the page opened', 'digimail-smtp' ),
	fast: __( 'Sent very quickly', 'digimail-smtp' ),
	no_interaction: __( 'No typing, click or touch in the form', 'digimail-smtp' ),
	flood: __( '15 or more submissions in an hour from the same address', 'digimail-smtp' ),
	too_many: __( '5 or more submissions in 10 minutes from the same address', 'digimail-smtp' ),
	link_in_name: __( 'Link in the name, company or phone field', 'digimail-smtp' ),
	html_links: __( 'HTML or BBCode links in the message', 'digimail-smtp' ),
	many_links: __( '3 or more links in the message', 'digimail-smtp' ),
	foreign_script: __( 'Mostly written in another alphabet (Cyrillic, Chinese…)', 'digimail-smtp' ),
	gibberish_name: __( 'Name looks random', 'digimail-smtp' ),
	bad_phone: __( 'Letters in the phone field', 'digimail-smtp' ),
	spam_words: __( 'Typical spam words (casino, crypto, backlinks…)', 'digimail-smtp' ),
	repeated: __( 'Same message from several visitors', 'digimail-smtp' ),
	disposable_email: __( 'Throwaway email address', 'digimail-smtp' ),
	dotted_gmail: __( 'Gmail address with random dots (bi.f.ewoy…@gmail.com)', 'digimail-smtp' ),
	gmail_variants: __( 'Same Gmail mailbox sent with different dots', 'digimail-smtp' ),
	tor: __( 'Sent through the Tor network', 'digimail-smtp' ),
	blocklist: __( 'Matches the comment blocklist in Settings › Discussion', 'digimail-smtp' ),
	akismet: __( 'Akismet says spam', 'digimail-smtp' ),
};

export type CaptureLast = { at: number; total?: number; added?: number; skipped?: number; error?: string; list?: { id: string; name: string } | null };

export type ContactList = { id: string; name: string; subscribed: number };

export type LogItem = {
	id: string;
	to: string;
	subject: string;
	status: string;
	from: string;
	error: string | null;
	created_at: string;
	opened_at: string | null;
	clicked_at: string | null;
	source: string | null;
};

export type LogDetail = LogItem & {
	reply_to: string | null;
	sent_at: string | null;
	html: string | null;
	text: string | null;
	attachments: { name: string; size: number }[];
	events: { kind: string; at: string; detail: string | null }[];
	resendable?: boolean;
	resend_of?: string | null;
};

export type QueueItem = {
	id: number;
	created_at: string;
	status: 'queued' | 'failed' | 'backup' | 'blocked';
	attempts: number;
	next_try: string | null;
	recipients: string;
	subject: string;
	source: string;
	error: string | null;
};

export class ApiError extends Error {}

/** Calls the plugin's REST API; errors carry a readable message. */
export async function call< T >( path: string, body?: unknown, method?: string ): Promise< T > {
	try {
		return await apiFetch< T >( {
			path: `/digimail-smtp/v1/${ path }`,
			method: method ?? ( body === undefined ? 'GET' : 'POST' ),
			data: body as Record< string, unknown > | undefined,
		} );
	} catch ( e ) {
		const err = e as { error?: string; message?: string };
		throw new ApiError( err?.error || err?.message || __( 'That did not work. Try again later.', 'digimail-smtp' ) );
	}
}

/** The admin user's locale as a BCP 47 tag, for number and date formatting. */
export const LOCALE = ( ( window as unknown as { digimailSmtp?: { locale?: string } } ).digimailSmtp?.locale || 'en-US' ).replace( '_', '-' );

export const num = ( n: number ) => ( n ?? 0 ).toLocaleString( LOCALE );

export function when( iso?: string | null ) {
	if ( ! iso ) {
		return '';
	}
	const d = new Date( iso );
	const diff = ( Date.now() - d.getTime() ) / 1000;
	if ( diff < 60 ) {
		return __( 'just now', 'digimail-smtp' );
	}
	if ( diff < 3600 ) {
		return sprintf( /* translators: %d: number of minutes. */ __( '%d min ago', 'digimail-smtp' ), Math.floor( diff / 60 ) );
	}
	if ( diff < 86400 && d.getDate() === new Date().getDate() ) {
		return sprintf( /* translators: %s: time of day. */ __( '%s today', 'digimail-smtp' ), d.toLocaleTimeString( LOCALE, { hour: '2-digit', minute: '2-digit' } ) );
	}
	return d.toLocaleString( LOCALE, { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit' } );
}

export const STATUS: Record< string, { label: string; tone: 'ok' | 'wait' | 'bad' | 'muted' | 'info' } > = {
	queued: { label: __( 'Waiting to send', 'digimail-smtp' ), tone: 'muted' },
	claimed: { label: __( 'Sending', 'digimail-smtp' ), tone: 'muted' },
	sending: { label: __( 'Sending', 'digimail-smtp' ), tone: 'muted' },
	sent: { label: __( 'Sent', 'digimail-smtp' ), tone: 'info' },
	delivered: { label: __( 'Delivered', 'digimail-smtp' ), tone: 'ok' },
	bounced: { label: __( 'Bounced', 'digimail-smtp' ), tone: 'bad' },
	complained: { label: __( 'Marked as spam', 'digimail-smtp' ), tone: 'bad' },
	rejected: { label: __( 'Rejected', 'digimail-smtp' ), tone: 'bad' },
	failed: { label: __( 'Failed', 'digimail-smtp' ), tone: 'bad' },
	unknown: { label: __( 'Unknown', 'digimail-smtp' ), tone: 'muted' },
	suppressed: { label: __( 'Skipped (blocked)', 'digimail-smtp' ), tone: 'wait' },
	backup: { label: __( 'Sent via backup', 'digimail-smtp' ), tone: 'wait' },
	blocked: { label: __( 'Not sent (suspicious recipient)', 'digimail-smtp' ), tone: 'wait' },
};

/** Friendly name of the plugin that sent an email. */
export function sourceName( s: string | null ) {
	if ( ! s ) {
		return '';
	}
	const known: Record< string, string > = {
		wordpress: 'WordPress',
		woocommerce: 'WooCommerce',
		'contact-form-7': 'Contact Form 7',
		wpforms: 'WPForms',
		'wpforms-lite': 'WPForms',
		'gravityforms': 'Gravity Forms',
		'fluentform': 'Fluent Forms',
		elementor: 'Elementor',
		'elementor-pro': 'Elementor Pro',
		'digimail-smtp': 'DigiMail SMTP',
		digimail: 'DigiMail',
		'ninja-forms': 'Ninja Forms',
		formidable: 'Formidable',
		'learnpress': 'LearnPress',
		'ultimate-member': 'Ultimate Member',
		'bricks': 'Bricks',
		'wp-register': __( 'WordPress registration', 'digimail-smtp' ),
		'wp-lostpassword': __( 'WordPress lost password', 'digimail-smtp' ),
		'wp-comments': __( 'WordPress comments', 'digimail-smtp' ),
		'woo-register': __( 'WooCommerce registration', 'digimail-smtp' ),
	};
	if ( s.startsWith( 'theme:' ) ) {
		return sprintf( /* translators: %s: theme folder name. */ __( 'Theme %s', 'digimail-smtp' ), s.slice( 6 ) );
	}
	return known[ s ] ?? s.replace( /[-_]/g, ' ' ).replace( /\b\w/g, ( c ) => c.toUpperCase() );
}
