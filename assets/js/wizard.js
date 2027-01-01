/**
 * Wbcom Assistant wizard.
 *
 * Set up: site check, starting point, products, home page, review, build, ready.
 * Finish: choose, confirm, run, report. Every write goes through /wbcom-demo/v1 and the same
 * step engine WP-CLI uses, so closing the tab never loses progress.
 */
( function () {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const api = ( path, data, method = data ? 'POST' : 'GET' ) => wp.apiFetch( { path: '/wbcom-demo/v1' + path, method, data } );
	const cfg = window.wbcomDemo || {};
	// A product's brand mark (decorative: its name is always written next to it), or '' when it has none.
	const mark = ( id, cls = 'wdi-mark' ) => ( cfg.marks || {} )[ id ] ? `<img class="${ cls }" src="${ esc( cfg.marks[ id ] ) }" alt="" width="20" height="20">` : '';
	const app = document.getElementById( 'wdi-app' );

	const esc = ( s ) => String( s ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );
	// Arrows point the way you read, so they get wdi-i--dir and flip in the RTL stylesheet.
	const ic = ( id, cls = '' ) => `<svg class="wdi-i ${ 'left' === id || 'right' === id ? 'wdi-i--dir ' : '' }${ cls }" aria-hidden="true" focusable="false"><use href="#i-${ id }"></use></svg>`;
	const fmt = ( n ) => Number( n ).toLocaleString();

	const S = {
		ask: { text: '', turns: [], busy: false, state: {}, out: {} },
		site: null,
		status: null,
		view: 'check',
		recipe: '',
		include: new Set(),
		look: 'demo',
		style: '', // The look on Reign ("colour+type"); '' is the starting point's default.
		mode: 'keep',
		custom: {},
		preview: null,
		ack: false,
		error: '',
		running: false,
		pick: null, // Catalog ids ticked to install; filled from the site check.
		describe: '', // The owner's sentence for the AI.
		ideas: null, // Ideas the AI suggested.
		heard: null, // What the AI understood: request, questions, understood, notes.
		answers: {}, // The owner's answers to those questions.
		brief: null, // The idea the owner picked; the build writes its text from it.
		thinking: false,
		photos: '', // Photo source for an AI build: '' (installer photos), 'openverse' or 'pixabay'.
		installing: {}, // id => 'busy' | 'done' | error message.
	};

	const SETUP = [ __( 'Site check', 'wbcom-demo-installer' ), __( 'Starting point', 'wbcom-demo-installer' ), __( 'Products', 'wbcom-demo-installer' ), __( 'Home page', 'wbcom-demo-installer' ), __( 'Review', 'wbcom-demo-installer' ), __( 'Build', 'wbcom-demo-installer' ) ];
	const FINISH = [ __( 'Choose', 'wbcom-demo-installer' ), __( 'Confirm', 'wbcom-demo-installer' ), __( 'Finish', 'wbcom-demo-installer' ) ];

	function stepper( flow, i ) {
		return `<ol class="wdi-stepper">${ flow.map( ( s, k ) => `<li class="${ k < i ? 'is-done' : k === i ? 'is-now' : '' }"><span class="wdi-stepper__dot">${ k < i ? ic( 'check' ) : k + 1 }</span>${ esc( s ) }</li>` ).join( '' ) }</ol>
			<p class="wdi-stepper-mini">${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ __( 'Step %1$d of %2$d: %3$s', 'wbcom-demo-installer' ), i + 1, flow.length, flow[ i ] ) ) }</p>`;
	}

	function card( title, lede, body, foot ) {
		return `<section class="wdi-card"><div class="wdi-card__head"><h1>${ esc( title ) }</h1>${ lede ? `<p>${ esc( lede ) }</p>` : '' }</div><div class="wdi-card__body">${ body }</div>${ foot || '' }</section>`;
	}

	function foot( back, next, opts = {} ) {
		return `<div class="wdi-card__foot">${ opts.skip ? `<a class="wdi-link wdi-small" href="${ esc( cfg.dashboard ) }">${ esc( opts.skip ) }</a>` : '' }<span class="wdi-spacer"></span>${ back ? `<button type="button" class="wdi-btn" data-go="${ back }">${ ic( 'left' ) }${ esc( __( 'Back', 'wbcom-demo-installer' ) ) }</button>` : '' }${ next ? `<button type="button" class="wdi-btn ${ opts.danger ? 'wdi-btn--danger' : ( opts.quiet ? '' : 'wdi-btn--primary' ) }" data-go="${ next }" ${ opts.disabled ? 'disabled' : '' }>${ esc( opts.label || __( 'Continue', 'wbcom-demo-installer' ) ) }${ opts.danger ? '' : ic( 'right' ) }</button>` : '' }</div>`;
	}

	const thumb = ( shape ) => `<div class="wdi-thumb" aria-hidden="true"><div class="wdi-thumb__bar"></div><div class="wdi-thumb__body"><div class="wdi-thumb__col"><div class="wdi-thumb__blk ${ shape[ 0 ] }"></div><div class="wdi-thumb__blk"></div></div><div class="wdi-thumb__col"><div class="wdi-thumb__blk ${ shape[ 1 ] }"></div><div class="wdi-thumb__blk ${ shape[ 2 ] }"></div></div></div></div>`;
	const SHAPES = { community: [ 'is-acc', '', '' ], learning: [ '', 'is-acc', 'is-acc' ], events: [ 'is-acc', 'is-acc', '' ], jobs: [ '', '', 'is-acc' ], directory: [ 'is-acc', '', 'is-acc' ], services: [ '', 'is-acc', '' ], everything: [ 'is-acc', 'is-acc', 'is-acc' ] };

	const products = () => ( S.site ? S.site.products : [] );
	const product = ( id ) => products().find( ( p ) => p.id === id );

	function totals() {
		const t = {};
		t[ __( 'sample people', 'wbcom-demo-installer' ) ] = S.site.people;
		products().filter( ( p ) => S.include.has( p.id ) ).forEach( ( p ) => {
			Object.values( p.plan ).forEach( ( [ n, , label ] ) => {
				if ( n > 0 ) {
					t[ label ] = ( t[ label ] || 0 ) + n;
				}
			} );
		} );
		return t;
	}

	/* ---------- Set up ---------- */

	const SPARK = '<svg class="wdi-i" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3v3M12 18v3M3 12h3M18 12h3M6 6l2 2M16 16l2 2M6 18l2-2M16 8l2-2"></path><circle cx="12" cy="12" r="3"></circle></svg>';

	// The one-line AI entry: on the site check (connector set up) it leads to Starting point with the box open.
	function aiBar( where ) {
		const lead = 'check' === where ? __( 'Describe it and get three ready ideas, or continue and pick a starting point.', 'wbcom-demo-installer' ) : __( 'Describe it and get three ready ideas, or pick a starting point below.', 'wbcom-demo-installer' );
		return `<div class="wdi-ai-bar">${ SPARK }<span><b>${ esc( __( 'Have a site in mind?', 'wbcom-demo-installer' ) ) }</b> ${ esc( lead ) }</span><button type="button" class="wdi-btn" data-go="ai-open">${ esc( __( 'Describe my site', 'wbcom-demo-installer' ) ) }</button></div>`;
	}

	// The "Describe your site" box is open: Ask is hidden, so there is one box to type in, and errors show inside it.
	const describing = () => 'start' === S.view && S.aiOpen && ( S.site.ai || {} ).available && ! S.brief && ! S.focus;
	const errorHere = () => S.error && ! S.stalled && describing();

	// AI through WordPress core connectors: describe the site and get three ideas, or a pointer to Connectors.
	function aiPanel() {
		const ai = S.site.ai || {};
		if ( ! ai.available ) {
			// Optional extra: one quiet line for admins, nothing for everyone else (below the gallery on Starting point).
			return ai.url && ai.manage ? `<p class="wdi-ai-tip wdi-muted wdi-small">${ SPARK }<span>${ esc( __( 'Tip: connect Anthropic, Google or OpenAI in Settings > Connectors to describe your site in your own words and get three ready ideas.', 'wbcom-demo-installer' ) ) } <a class="wdi-link" href="${ esc( ai.url ) }">${ esc( __( 'Open Connectors', 'wbcom-demo-installer' ) ) }</a></span></p>` : '';
		}
		if ( ! S.aiOpen ) {
			return aiBar( 'start' );
		}
		const tries = [ __( 'A yoga studio with weekly classes, an online beginners course and a members forum', 'wbcom-demo-installer' ), __( 'A directory of local farmers and food stalls with reviews and weekend market days', 'wbcom-demo-installer' ), __( 'A customer community for our app with support forums, tutorials and a public roadmap', 'wbcom-demo-installer' ) ];
		return `<div class="wdi-ai">
			${ errorHere() ? `<div class="wdi-callout wdi-callout--danger wdi-error" role="alert">${ ic( 'alert' ) }<div>${ esc( S.error ) }</div></div>` : '' }
			<div class="wdi-ai__head"><b>${ esc( __( 'Describe your site', 'wbcom-demo-installer' ) ) }</b><span class="wdi-spacer"></span><button type="button" class="wdi-link wdi-small" data-go="ai-close">${ esc( __( 'Close', 'wbcom-demo-installer' ) ) }</button></div>
			<label for="wdi-describe" class="wdi-muted wdi-small">${ esc( __( 'Who is it for and what do people do there? One or two sentences is enough.', 'wbcom-demo-installer' ) ) }</label>
			<textarea id="wdi-describe" class="wdi-ai__text" rows="3" maxlength="600">${ esc( S.describe ) }</textarea>
			<div class="wdi-ai__tries"><span class="wdi-muted wdi-small">${ esc( __( 'Try:', 'wbcom-demo-installer' ) ) }</span>${ tries.map( ( t, i ) => `<button type="button" class="wdi-chip" data-try="${ i }">${ esc( t ) }</button>` ).join( '' ) }</div>
			<div class="wdi-ai__foot"><span class="wdi-muted wdi-small">${ esc( sprintf( /* translators: %s: AI connector names, e.g. "Anthropic". */ __( 'Your description, your site language and the list of Wbcom products are sent through your AI connector (%s). Nothing is built yet.', 'wbcom-demo-installer' ), ( ai.connectors || [] ).join( ', ' ) ) ) }</span><button type="button" class="wdi-btn wdi-btn--primary" data-go="ideas" ${ S.thinking ? 'disabled' : '' }>${ S.thinking ? `<span class="wdi-spin" aria-hidden="true"></span>${ esc( __( 'Thinking of ideas…', 'wbcom-demo-installer' ) ) }` : SPARK + esc( __( 'Suggest 3 site ideas', 'wbcom-demo-installer' ) ) }</button></div>
		</div>`;
	}

	// What was understood from the description, and what cannot come from here.
	function heardLines() {
		const h = S.heard;
		if ( ! h || ! h.understood ) {
			return '';
		}
		return `<div class="wdi-callout wdi-callout--info">${ SPARK }<div><b>${ esc( __( 'We understood:', 'wbcom-demo-installer' ) ) }</b> ${ esc( h.understood ) }${ h.notes.map( ( n ) => `<br>${ esc( n ) }` ).join( '' ) }</div></div>`;
	}

	// At most three questions, only about what the description left open; leaving one alone keeps our guess.
	function viewQuestions() {
		const qs = S.heard.questions.map( ( q ) => `<fieldset class="wdi-q"><legend>${ esc( q.text ) }</legend>${ q.options.map( ( o ) => `<label class="wdi-q__opt"><input type="radio" name="wdi-q-${ q.id }" value="${ esc( o.id ) }" ${ ( S.answers[ q.id ] ?? q.guess ) === o.id ? 'checked' : '' }><span>${ esc( o.label ) }</span></label>${ o.city ? `<input type="text" class="wdi-q__city" id="wdi-q-city" maxlength="60" value="${ esc( S.answers.city || '' ) }" aria-label="${ esc( __( 'Town or city', 'wbcom-demo-installer' ) ) }" placeholder="${ esc( __( 'Town or city', 'wbcom-demo-installer' ) ) }">` : '' }${ o.write ? `<input type="text" class="wdi-q__city" id="wdi-q-subject" maxlength="60" value="${ esc( S.answers.subject || '' ) }" aria-label="${ esc( q.text ) }" placeholder="${ esc( o.write ) }">` : '' }` ).join( '' ) }</fieldset>` ).join( '' );
		return stepper( SETUP, 0 ) + card(
			_n( 'One quick question', 'A few quick questions', S.heard.questions.length, 'wbcom-demo-installer' ),
			sprintf( /* translators: %s: the owner's description. */ __( 'For "%s"', 'wbcom-demo-installer' ), S.describe ),
			`${ heardLines() }<div class="wdi-qs">${ qs }</div>`,
			`<div class="wdi-card__foot"><button type="button" class="wdi-link wdi-small" data-go="ai-open">${ esc( __( 'Change the description', 'wbcom-demo-installer' ) ) }</button><span class="wdi-spacer"></span><button type="button" class="wdi-btn wdi-btn--primary" data-go="ideas" data-answered="1" ${ S.thinking ? 'disabled' : '' }>${ S.thinking ? `<span class="wdi-spin" aria-hidden="true"></span>${ esc( __( 'Thinking of ideas…', 'wbcom-demo-installer' ) ) }` : SPARK + esc( __( 'Show 3 sites', 'wbcom-demo-installer' ) ) }</button></div>`
		);
	}

	function viewIdeas() {
		const names = Object.fromEntries( ( S.site.catalog || [] ).map( ( c ) => [ c.id, c.label ] ) );
		const recipes = S.site.all_recipes || S.site.recipes;
		const label = ( id ) => names[ id ] || ( S.site.products.find( ( p ) => p.id === id ) || {} ).label || id;
		const cards = ( S.ideas || [] ).map( ( idea, i ) => `<article class="wdi-idea">
			<div class="wdi-idea__head"><div><h2>${ esc( idea.name ) }</h2><p class="wdi-muted">${ esc( idea.tagline ) }</p></div><span class="wdi-badge wdi-badge--accent">${ esc( ( recipes[ idea.recipe ] || {} ).name || idea.recipe ) }</span></div>
			<div class="wdi-idea__prods">${ idea.products.map( ( id ) => `<span class="wdi-idea__p">${ mark( id ) }${ esc( label( id ) ) }${ idea.missing.includes( id ) ? ` <i>${ esc( __( 'will install', 'wbcom-demo-installer' ) ) }</i>` : '' }</span>` ).join( '' ) }</div>
			<div class="wdi-idea__cols"><div><h3>${ esc( __( 'Your site will have', 'wbcom-demo-installer' ) ) }</h3><ul>${ idea.highlights.map( ( h ) => `<li>${ esc( h ) }</li>` ).join( '' ) }</ul></div>${ Object.keys( idea.why ).length ? `<div><h3>${ esc( __( 'Why these products', 'wbcom-demo-installer' ) ) }</h3><ul>${ Object.entries( idea.why ).map( ( [ id, w ] ) => `<li><b>${ esc( label( id ) ) }:</b> ${ esc( w ) }</li>` ).join( '' ) }</ul></div>` : '' }</div>
			${ planBits( idea ) }
			<div class="wdi-idea__foot"><span class="wdi-muted wdi-small">${ esc( idea.audience ) }</span><span class="wdi-spacer"></span><button type="button" class="wdi-btn ${ 0 === i ? 'wdi-btn--primary' : '' }" data-idea="${ i }">${ esc( __( 'Use this idea', 'wbcom-demo-installer' ) ) }</button></div>
		</article>` ).join( '' );
		return stepper( SETUP, 0 ) + card(
			__( 'Sites you could launch', 'wbcom-demo-installer' ),
			sprintf( /* translators: %s: the owner's description. */ __( 'For "%s"', 'wbcom-demo-installer' ), S.describe ),
			`${ heardLines() }<div class="wdi-ideas">${ cards }</div>`,
			`<div class="wdi-card__foot"><button type="button" class="wdi-link wdi-small" data-go="ai-open">${ esc( __( 'Change the description', 'wbcom-demo-installer' ) ) }</button><button type="button" class="wdi-link wdi-small" data-go="ideas">${ esc( __( 'Suggest 3 more', 'wbcom-demo-installer' ) ) }</button><span class="wdi-spacer"></span><button type="button" class="wdi-btn" data-go="start">${ esc( __( 'Choose a starting point myself', 'wbcom-demo-installer' ) ) }</button></div>`
		);
	}

	// The picked idea fills the wizard: starting point, products, name and tagline; missing products are ticked to install.
	function applyIdea( idea ) {
		S.showAllRecipes = false;
		S.brief = Object.assign( { description: S.describe }, idea );
		S.name = idea.name;
		S.tagline = idea.tagline;
		S.style = idea.style || S.style;
		const active = products().map( ( p ) => p.id );
		S.include = new Set( idea.products.filter( ( id ) => active.includes( id ) ) );
		S.recipe = S.site.recipes[ idea.recipe ] ? idea.recipe : S.recipe;
		const missing = idea.products.filter( ( id ) => ! active.includes( id ) );
		if ( missing.length ) {
			S.pick = new Set( missing );
			go( 'check' );
			return;
		}
		go( 'start' );
	}

	// Wbcom products the wizard can install and activate (free only; Pro needs a licence and stays manual).
	function installPanel() {
		const cat = S.site.catalog || [];
		if ( ! cat.length ) {
			return '';
		}
		if ( ! S.pick ) {
			// The community set is ticked by default when part of it is missing; extras are the owner's choice.
			// A site that already runs BuddyPress, BuddyBoss or PeepSo has its community: nothing is ticked for it.
			// A Reign add-on's owner came for that add-on: its plugin is ticked and the community set stays their choice.
			const community = products().some( ( p ) => [ 'buddypress', 'peepso' ].includes( p.id ) );
			const addon = cat.some( ( c ) => ( c.needed_by || [] ).length && 'active' !== c.state );
			// Wbcom Essential is always ticked: its blocks make the designed home page and the regular pages.
			S.pick = new Set( cat.filter( ( c ) => 'active' !== c.state && c.can && ( 'pages' === c.id || 'outdated' === c.state || ( c.core && ! community && ! addon ) || ( c.needed_by || [] ).length ) ).map( ( c ) => c.id ) );
		}
		const busy = Object.values( S.installing ).includes( 'busy' );
		const label = { active: __( 'Active', 'wbcom-demo-installer' ), inactive: __( 'Installed, not active', 'wbcom-demo-installer' ), not_installed: __( 'Not installed', 'wbcom-demo-installer' ), outdated: __( 'Older version', 'wbcom-demo-installer' ) };
		// Only a Pro add-on that is on the site gets a line: on a free setup nothing is missing, so nothing is said.
		const pro = { active: __( 'Pro add-on active', 'wbcom-demo-installer' ), inactive: __( 'Pro add-on installed, not active', 'wbcom-demo-installer' ) };
		const row = ( c ) => {
			const st = S.installing[ c.id ];
			const badge = 'busy' === st
				? `<span class="wdi-badge"><span class="wdi-spin" aria-hidden="true"></span>${ esc( { inactive: __( 'Activating', 'wbcom-demo-installer' ), outdated: __( 'Updating', 'wbcom-demo-installer' ) }[ c.state ] || __( 'Installing', 'wbcom-demo-installer' ) ) }</span>`
				: `<span class="wdi-badge ${ 'active' === c.state ? 'wdi-badge--success' : [ 'inactive', 'outdated' ].includes( c.state ) ? 'wdi-badge--warning' : '' }">${ 'active' === c.state ? ic( 'check' ) : '' }${ esc( label[ c.state ] ) }</span>`;
			const box = 'active' === c.state
				? `<span class="wdi-checks__ic">${ ic( 'check' ) }</span>`
				: `<span class="wdi-checks__ic"><input type="checkbox" data-pick="${ esc( c.id ) }" ${ S.pick.has( c.id ) ? 'checked' : '' } ${ c.can && ! busy ? '' : 'disabled' } aria-label="${ esc( sprintf( installVerb( [ c ] ), c.label ) ) }"></span>`;
			const needs = ( c.needed_by || [] ).join( ', ' );
			const source = ! needs ? '' : ( c.url
				? sprintf( /* translators: 1: where to get it, 2: Reign add-on names. */ __( 'Not on WordPress.org: get it from %1$s and upload it under Plugins. Needed by %2$s.', 'wbcom-demo-installer' ), c.url, needs )
				: ( c.community
					? sprintf( /* translators: %s: Reign add-on names. */ __( 'Free from WordPress.org. Gives %s its members: profiles, groups and an activity feed.', 'wbcom-demo-installer' ), needs )
					: sprintf( /* translators: %s: Reign add-on names. */ __( 'Free from WordPress.org. Needed by %s.', 'wbcom-demo-installer' ), needs ) ) );
			const note = [ 'theme' === c.type && 'active' !== c.state && ! c.update ? __( 'Free theme. Switches your theme; removing the demo does not switch it back.', 'wbcom-demo-installer' ) : '', 'pages' === c.id && 'active' !== c.state ? __( 'Free. Its blocks build your home page and the About, Blog and FAQ pages, and you edit them like any block.', 'wbcom-demo-installer' ) : '', 'outdated' === c.state && ! c.update ? sprintf( /* translators: %s: installed version. */ __( 'Version %s is older than the demo needs. Updates it to the latest release; your settings stay.', 'wbcom-demo-installer' ), c.version ) : '', c.update ? ( c.licence ? sprintf( /* translators: 1: installed version, 2: latest version. */ __( 'Version %1$s installed, %2$s is the latest. Updates with your licence, as Dashboard > Updates does; your settings stay.', 'wbcom-demo-installer' ), c.version, c.latest ) : sprintf( /* translators: %s: latest version. */ __( '%s is available. Activate your licence so WordPress can download it, then update under Dashboard > Updates.', 'wbcom-demo-installer' ), c.latest ) ) : '', pro[ c.pro ] && 'not_installed' !== c.state ? pro[ c.pro ] : '', source, ! c.can && ! c.url && 'active' !== c.state && ! ( c.update && ! c.licence ) ? __( 'Your account or this site does not allow installing here.', 'wbcom-demo-installer' ) : '', st && ! [ 'busy', 'done' ].includes( st ) ? st : '' ].filter( Boolean );
			return `<li>${ box }<div>${ esc( c.label ) }${ note.map( ( n ) => `<small${ n === st ? ' class="wdi-install__error" role="alert"' : '' }>${ esc( n ) }</small>` ).join( '' ) }</div>${ badge }</li>`;
		};
		const group = ( title, rows ) => rows.length ? `${ title ? `<h2 class="wdi-install__title">${ esc( title ) }</h2>` : '' }<ul class="wdi-checks">${ rows.map( row ).join( '' ) }</ul>` : '';
		const todo = cat.filter( ( c ) => S.pick.has( c.id ) && 'active' !== c.state );
		// The one install action; it leads while nothing supported is active or a Reign add-on still needs its plugin.
		const lead = todo.length && ( ! Object.keys( S.site.recipes || {} ).length || todo.some( ( c ) => ( c.needed_by || [] ).length ) );
		if ( cat.every( ( c ) => 'active' === c.state ) && ! busy ) {
			// Nothing to install: one line, the list on request.
			return `<details class="wdi-details wdi-install"><summary>${ ic( 'check' ) }${ esc( sprintf( /* translators: %d: number of products. */ _n( 'All %d product is active', 'All %d products are active', cat.length, 'wbcom-demo-installer' ), cat.length ) ) }</summary>${ group( '', cat ) }</details>`;
		}
		return `<div class="wdi-install">
			${ group( __( 'Updates for Reign and your Reign add-ons', 'wbcom-demo-installer' ), cat.filter( ( c ) => c.update ) ) }
			${ group( __( 'Community set, used by every Wbcom starting point', 'wbcom-demo-installer' ), cat.filter( ( c ) => c.core ) ) }
			${ group( __( 'Plugins your Reign add-ons are built for', 'wbcom-demo-installer' ), cat.filter( ( c ) => ( c.needed_by || [] ).length ) ) }
			${ group( __( 'Add more products', 'wbcom-demo-installer' ), cat.filter( ( c ) => ! c.core && ! c.update && 'plugin' === c.type && ! ( c.needed_by || [] ).length ) ) }
			${ group( __( 'Theme', 'wbcom-demo-installer' ), cat.filter( ( c ) => 'theme' === c.type && ! c.update ) ) }
			<div class="wdi-install__foot"><span class="wdi-muted wdi-small">${ esc( __( 'Always the latest release: free products from their official release, paid ones through your licence.', 'wbcom-demo-installer' ) ) }</span><span class="wdi-spacer"></span>${ installButton( lead && ! S.brief ) }</div>
		</div>`;
	}

	// The one install action for the ticked products.
	function installButton( primary ) {
		const todo = ( S.site.catalog || [] ).filter( ( c ) => S.pick.has( c.id ) && 'active' !== c.state );
		const busy = Object.values( S.installing ).includes( 'busy' );
		return `<button type="button" class="wdi-btn${ primary ? ' wdi-btn--primary' : '' }" data-go="install" ${ todo.length && ! busy ? '' : 'disabled' }>${ esc( todo.length ? sprintf( todo.some( ( c ) => 'outdated' === c.state ) ? /* translators: %d: number of products. */ _n( 'Install and update %d product', 'Install and update %d products', todo.length, 'wbcom-demo-installer' ) : ( todo.every( ( c ) => 'inactive' === c.state ) ? /* translators: %d: number of products. */ _n( 'Activate %d product', 'Activate %d products', todo.length, 'wbcom-demo-installer' ) : /* translators: %d: number of products. */ _n( 'Install and activate %d product', 'Install and activate %d products', todo.length, 'wbcom-demo-installer' ) ), todo.length ) : __( 'Install selected', 'wbcom-demo-installer' ) ) }</button>`;
	}

	// The verb for a set of products: installed but switched off only needs Activate, never "Install".
	function installVerb( list ) {
		if ( list.some( ( c ) => 'outdated' === c.state ) ) {
			return /* translators: %s: product names. */ __( 'Install and update %s', 'wbcom-demo-installer' );
		}
		if ( list.length && list.every( ( c ) => 'inactive' === c.state ) ) {
			return /* translators: %s: product names. */ __( 'Activate %s', 'wbcom-demo-installer' );
		}
		return list.some( ( c ) => 'inactive' === c.state )
			? /* translators: %s: product names. */ __( 'Install and activate %s', 'wbcom-demo-installer' )
			: /* translators: %s: product names. */ __( 'Install %s', 'wbcom-demo-installer' );
	}

	// One product per request: each activation runs in its own request and boots on the next one.
	async function installPicked() {
		const todo = ( S.site.catalog || [] ).filter( ( c ) => S.pick.has( c.id ) && 'active' !== c.state && c.can );
		// The community set goes first so products that build on BuddyNext find it active.
		todo.sort( ( a, b ) => ( b.core ? 1 : 0 ) - ( a.core ? 1 : 0 ) );
		todo.forEach( ( c ) => ( S.installing[ c.id ] = 'busy' ) );
		render();
		for ( const c of todo ) {
			try {
				await api( '/install', { id: c.id } );
				S.installing[ c.id ] = 'done';
				S.pick.delete( c.id );
			} catch ( e ) {
				S.installing[ c.id ] = ( e && e.message ) || __( 'It could not be installed.', 'wbcom-demo-installer' );
			}
			// Re-read the site after each one, so the list and the starting points show what is active now.
			try {
				const res = await api( '/site' );
				S.site = res.site;
			} catch ( e ) {}
			render();
		}
		// Some plugins finish their first-run setup (tables, roles, pages) only on a wp-admin page load, which the
		// wizard's REST calls never make: load this page once in the background, then read the site again.
		if ( todo.length ) {
			try {
				await fetch( window.location.href, { credentials: 'same-origin' } );
				const res = await api( '/site' );
				S.site = res.site;
			} catch ( e ) {}
		}
		S.recipe = '';
		route();
		if ( S.wantRecipe && S.site.recipes[ S.wantRecipe ] ) {
			S.recipe = S.wantRecipe;
			S.include = new Set( S.site.recipes[ S.recipe ].use );
			S.wantRecipe = '';
			go( 'start' );
			return;
		}
		if ( S.brief ) {
			applyIdea( S.brief ); // The idea's products are active now: fill the wizard from it again.
		}
	}

	// How the picked idea shapes the step the owner is on: everything stays preselected and changeable.
	function ideaNote( step ) {
		const b = S.brief;
		if ( ! b ) {
			return '';
		}
		const recipes = S.site.all_recipes || S.site.recipes;
		const text = {
			start: sprintf( /* translators: 1: starting point, 2: audience. */ __( 'Preselected: %1$s. %2$s', 'wbcom-demo-installer' ), ( recipes[ b.recipe ] || {} ).name || b.recipe, b.audience ),
			products: __( 'Preselected: the products this idea uses, with the reason for each. Switch any of them off or on.', 'wbcom-demo-installer' ),
			look: sprintf( hasLogo()
				? /* translators: 1: site name, 2: tagline. */ __( 'The header shows "%1$s" and the tagline "%2$s" in place of the sample logo; the menu links every product you chose.', 'wbcom-demo-installer' )
				: /* translators: 1: site name, 2: tagline. */ __( 'The header shows "%1$s" and the tagline "%2$s"; the menu links every product you chose.', 'wbcom-demo-installer' ), S.name ?? b.name, S.tagline ?? b.tagline ),
		}[ step ] || '';
		return `<div class="wdi-ideanote">${ SPARK }<div><b>${ esc( sprintf( /* translators: %s: site name. */ __( 'From your idea: %s', 'wbcom-demo-installer' ), b.name ) ) }</b> ${ esc( text ) } <button type="button" class="wdi-link wdi-small" data-go="forget-idea">${ esc( __( 'Use no idea', 'wbcom-demo-installer' ) ) }</button></div></div>`;
	}

	// The set-up part of an idea: look, how much of each kind, where to set each product up.
	function planBits( idea ) {
		const label = ( id ) => ( ( S.site.products || [] ).find( ( p ) => p.id === id ) || {} ).label || id;
		const pal = ( ( S.site.looks || {} ).all || {} )[ idea.style ];
		const kind = ( id, k ) => ( ( S.site.kinds || {} )[ id ] || {} )[ k ] || k.replace( /[_-]/g, ' ' );
		const amounts = Object.entries( idea.amounts || {} ).map( ( [ id, kinds ] ) => `${ label( id ) }: ${ Object.entries( kinds ).map( ( [ k, n ] ) => `${ n } ${ kind( id, k ).toLowerCase() }` ).join( ', ' ) }` );
		const tips = Object.entries( idea.setup || {} ).flatMap( ( [ id, list ] ) => list.map( ( t ) => `<li><b>${ esc( label( id ) ) }, ${ esc( t.label ) }:</b> ${ esc( t.tip ) }</li>` ) );
		return `${ pal ? `<p class="wdi-plan__pal"><span class="wdi-plan__sw" style="--sw:${ esc( pal[ 1 ] ) };--bg:${ esc( pal[ 2 ] ) }" aria-hidden="true"></span>${ esc( sprintf( /* translators: %s: look name, e.g. "Sky, Clean sans". */ __( 'Look: %s', 'wbcom-demo-installer' ), pal[ 0 ] ) ) }</p>` : '' }
			${ amounts.length ? `<p class="wdi-small">${ esc( __( 'Sample content:', 'wbcom-demo-installer' ) ) } ${ esc( amounts.join( '; ' ) ) }</p>` : '' }
			${ tips.length ? `<details class="wdi-details"><summary>${ esc( __( 'Set it up for your site', 'wbcom-demo-installer' ) ) }</summary><ul>${ tips.join( '' ) }</ul></details>` : '' }`;
	}

	// The Pixabay key field: saved once, never shown again.
	function keyField( pix ) {
		return `<div class="wdi-photos__key"><label for="wdi-pixabay">${ esc( __( 'Pixabay API key', 'wbcom-demo-installer' ) ) }</label><input id="wdi-pixabay" type="password" autocomplete="off" spellcheck="false"><button type="button" class="wdi-btn" data-go="photo-key">${ esc( __( 'Save key', 'wbcom-demo-installer' ) ) }</button><span class="wdi-small wdi-muted">${ esc( __( 'No key yet?', 'wbcom-demo-installer' ) ) } <a class="wdi-link" href="${ esc( pix.signup ) }" target="_blank" rel="noopener">${ esc( __( 'Create a free Pixabay account', 'wbcom-demo-installer' ) ) }</a>, ${ esc( __( 'then copy your key from', 'wbcom-demo-installer' ) ) } <a class="wdi-link" href="${ esc( pix.url ) }" target="_blank" rel="noopener">${ esc( __( 'the API documentation page', 'wbcom-demo-installer' ) ) }</a>.</span></div>`;
	}

	// Where the photos come from; Pixabay needs the owner's own free key, saved here and never shown again.
	function photoChoice() {
		const src = S.site.photos || [];
		const pix = src.find( ( p ) => 'pixabay' === p.id ) || {};
		return `<fieldset class="wdi-photos"><legend>${ esc( __( 'Photos', 'wbcom-demo-installer' ) ) }</legend>
			${ src.map( ( p ) => `<label class="wdi-choice-row"><input type="radio" name="photos" value="${ esc( p.id ) }" ${ S.photos === p.id ? 'checked' : '' } ${ p.ready ? '' : 'disabled' }><span><b>${ esc( p.label ) }</b><span class="wdi-muted wdi-small">${ esc( p.about ) }</span></span></label>` ).join( '' ) }
			${ pix.id && ! pix.ready ? keyField( pix ) : '' }
			${ S.photos ? `<p class="wdi-small wdi-muted">${ esc( __( 'The AI picks search words for each photo; up to 30 photos are downloaded into your Media Library with the photographer\'s credit in the caption, and go with Remove everything. A photo not found keeps the installer photo. Member portraits always stay the installer\'s own.', 'wbcom-demo-installer' ) ) }</p>` : '' }
		</fieldset>`;
	}

	// Review: what the idea becomes when Build runs.
	function ideaPlan() {
		const b = S.brief;
		if ( ! b ) {
			return '';
		}
		return `<div class="wdi-ideaplan"><div class="wdi-ideaplan__head">${ SPARK }<div><b>${ esc( S.name ?? b.name ) }</b><span class="wdi-muted">${ esc( S.tagline ?? b.tagline ) }</span></div></div>
			${ b.highlights.length ? `<h3>${ esc( __( 'Your site will have', 'wbcom-demo-installer' ) ) }</h3><ul>${ b.highlights.map( ( h ) => `<li>${ esc( h ) }</li>` ).join( '' ) }</ul>` : '' }
			${ 'members' === b.access ? `<p class="wdi-small"><b>${ esc( __( 'Members only:', 'wbcom-demo-installer' ) ) }</b> ${ esc( __( 'visitors see your home page and the sign-in page; everything inside needs an account.', 'wbcom-demo-installer' ) ) }</p>` : '' }
			${ planBits( b ) }
			${ photoChoice() }
			<h3>${ esc( __( 'When you choose Build', 'wbcom-demo-installer' ) ) }</h3>
			<ol><li>${ esc( sprintf( /* translators: %s: AI connector names. */ __( 'Your AI connector (%s) writes the text for this site, product by product: people\'s bios, spaces, posts, discussions, courses, events, pages and blog posts. Each product shows on the progress screen as it is written.', 'wbcom-demo-installer' ), ( S.site.ai.connectors || [] ).join( ', ' ) ) ) }</li><li>${ esc( S.photos ? __( 'Matching photos are found and downloaded, then the demo is built with that text and those photos, in the amounts listed above.', 'wbcom-demo-installer' ) : __( 'The demo is built with that text and photos from the installer\'s library, in the amounts listed above.', 'wbcom-demo-installer' ) ) }</li><li>${ esc( __( 'A product whose text does not pass our check uses the sample text, and the build carries on. Finish demo removes everything, as with any demo.', 'wbcom-demo-installer' ) ) }</li></ol>
		</div>`;
	}

	function ideaBanner() {
		if ( ! S.brief ) {
			return '';
		}
		const active = products().map( ( p ) => p.id );
		const missing = S.brief.products.filter( ( id ) => ! active.includes( id ) );
		return `<div class="wdi-callout wdi-callout--success">${ ic( 'check' ) }<div><b>${ esc( S.brief.name ) }</b>: ${ esc( missing.length ? sprintf( /* translators: %d: number of products. */ _n( 'this idea needs %d more product. It is ticked below: install it, then continue.', 'this idea needs %d more products. They are ticked below: install them, then continue.', missing.length, 'wbcom-demo-installer' ), missing.length ) : __( 'everything this idea needs is active.', 'wbcom-demo-installer' ) ) } ${ missing.length ? installButton( true ) : `<button type="button" class="wdi-btn wdi-btn--primary" data-go="start">${ esc( __( 'Continue with this idea', 'wbcom-demo-installer' ) ) }${ ic( 'right' ) }</button>` } <button type="button" class="wdi-link" data-go="forget-idea">${ esc( __( 'Use no idea', 'wbcom-demo-installer' ) ) }</button></div></div>`;
	}

	function viewCheck() {
		const s = S.site;
		const supported = products().filter( ( p ) => p.supported );
		const rows = [
			`<li><span class="wdi-checks__ic">${ ic( 'palette' ) }</span><div>${ esc( s.theme.name + ' ' + s.theme.version ) }<small>${ esc( s.brand ? __( 'Theme. The home page, menu and logo can be set up for you.', 'wbcom-demo-installer' ) : __( 'Theme. The home page and menu can be set up for you.', 'wbcom-demo-installer' ) ) }</small></div><span class="wdi-badge wdi-badge--success">${ ic( 'check' ) }${ esc( __( 'Ready', 'wbcom-demo-installer' ) ) }</span></li>`,
			`<li><span class="wdi-checks__ic">${ ic( 'plug' ) }</span><div>${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ _n( '%d supported product ready', '%d supported products ready', supported.length, 'wbcom-demo-installer' ), supported.length ) ) }<small>${ esc( supported.map( ( p ) => p.label ).join( ', ' ) ) }</small></div>${ supported.length ? `<span class="wdi-badge wdi-badge--success">${ ic( 'check' ) }${ esc( __( 'Supported', 'wbcom-demo-installer' ) ) }</span>` : `<span class="wdi-badge">${ esc( __( 'None yet', 'wbcom-demo-installer' ) ) }</span>` }</li>`,
			...products().filter( ( p ) => ! p.supported ).map( ( p ) => `<li><span class="wdi-checks__ic">${ ic( 'alert' ) }</span><div>${ esc( p.label + ' ' + p.version ) }<small>${ esc( ( s.catalog || [] ).some( ( c ) => c.id === p.id && 'outdated' === c.state && c.can ) ? __( 'Ticked below: it is updated to the latest release, then included in the demo.', 'wbcom-demo-installer' ) : __( 'Update this product to include it in the demo.', 'wbcom-demo-installer' ) ) }</small></div><span class="wdi-badge wdi-badge--warning">${ esc( __( 'Not supported yet', 'wbcom-demo-installer' ) ) }</span></li>` ),
			`<li><span class="wdi-checks__ic">${ ic( 'users' ) }</span><div>${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ _n( '%1$s user, %2$s posts and pages', '%1$s users, %2$s posts and pages', s.users, 'wbcom-demo-installer' ), fmt( s.users ), fmt( s.posts ) ) ) }<small>${ esc( __( 'Yours, with the pages your plugins made. They are not changed or removed.', 'wbcom-demo-installer' ) ) }</small></div><span class="wdi-badge">${ esc( __( 'Untouched', 'wbcom-demo-installer' ) ) }</span></li>`,
		];
		const other = s.leftovers.length ? `<div class="wdi-callout wdi-callout--warning">${ ic( 'alert' ) }<div>${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ __( 'Demo content from %s is still on this site. Remove it from that product first so the two demos do not mix.', 'wbcom-demo-installer' ), s.leftovers.join( ', ' ) ) ) }</div></div>` : '';
		const live = s.live && s.live.length ? `<div class="wdi-callout wdi-callout--warning">${ ic( 'alert' ) }<div><b>${ esc( sprintf( /* translators: %s: what the site already has, e.g. "3 other members, 12 blog posts". */ __( 'This site already has %s.', 'wbcom-demo-installer' ), s.live.join( ', ' ) ) ) }</b> ${ esc( __( 'The demo is made for a fresh site you use to show or try the products. On a site people use, sample people appear next to your real members until you finish the demo. Use a staging copy or a fresh install.', 'wbcom-demo-installer' ) ) }</div></div>` : '';
		const mem = s.memory && s.memory.low ? `<div class="wdi-callout wdi-callout--warning">${ ic( 'alert' ) }<div><b>${ esc( sprintf( /* translators: %d: memory limit in MB. */ __( 'PHP memory is limited to %d MB.', 'wbcom-demo-installer' ), Math.round( s.memory.limit / 1048576 ) ) ) }</b> ${ esc( __( 'The installer needs 256 MB: with all products active, WordPress uses most of it before the demo adds anything, so a build step can stop. Ask your host to raise memory_limit to 256 MB, or add define( \'WP_MEMORY_LIMIT\', \'256M\' ); to wp-config.php.', 'wbcom-demo-installer' ) ) }</div></div>` : '';
		const files = s.uploads ? `<div class="wdi-callout wdi-callout--danger" role="alert">${ ic( 'alert' ) }<div><b>${ esc( __( 'WordPress cannot save pictures on this site.', 'wbcom-demo-installer' ) ) }</b> ${ esc( s.uploads ) }</div></div>` : '';
		const addonMissing = ( s.catalog || [] ).some( ( c ) => ( c.needed_by || [] ).length && 'active' !== c.state );
		const panel = installPanel(); // Sets the default ticks (S.pick) the warning reads.
		const ticked = ( s.catalog || [] ).filter( ( c ) => S.pick && S.pick.has( c.id ) && 'active' !== c.state );
		const none = ! Object.keys( s.recipes ).length ? `<div class="wdi-callout wdi-callout--warning">${ ic( 'alert' ) }<div>${ esc( addonMissing ? __( 'No supported product is active yet. Install the plugins your Reign add-ons are built for, ticked below, to start.', 'wbcom-demo-installer' ) : ( ticked.length && ticked.every( ( c ) => 'inactive' === c.state ) ? __( 'No supported product is active yet. The community set is installed: activate it below, or activate a supported plugin such as BuddyPress, WooCommerce or LearnDash.', 'wbcom-demo-installer' ) : __( 'No supported product is active yet. Install the community set below, or activate a supported plugin such as BuddyPress, WooCommerce or LearnDash.', 'wbcom-demo-installer' ) ) ) }</div></div>` : '';
		// Something is supported already (say Wbcom Essential), but a Reign add-on still lacks its plugin: say so, or the
		// owner continues and builds a demo without the product they bought the add-on for.
		const addonTicked = ticked.filter( ( c ) => ( c.needed_by || [] ).length );
		const addonNote = Object.keys( s.recipes ).length && addonMissing && addonTicked.length ? `<div class="wdi-callout wdi-callout--warning">${ ic( 'plug' ) }<div>${ esc( sprintf( /* translators: %s: Reign add-on names. */ __( '%s needs its plugin before the demo can show it. It is ticked below.', 'wbcom-demo-installer' ), [ ...new Set( addonTicked.flatMap( ( c ) => c.needed_by ) ) ].join( ', ' ) ) ) }</div></div>` : '';
		const wanted = S.wantRecipe && ( S.site.all_recipes || {} )[ S.wantRecipe ];
		const want = wanted ? `<div class="wdi-callout">${ ic( 'plug' ) }<div>${ esc( sprintf( /* translators: %s: starting point name. */ __( 'The products the %s starting point needs are ticked below. Install them, then the wizard returns to Starting point with it chosen.', 'wbcom-demo-installer' ), wanted.name ) ) }</div></div>` : '';
		return stepper( SETUP, 0 ) + card(
			__( "Let's see what you have", 'wbcom-demo-installer' ),
			__( 'We only read your site on this step. Nothing changes until you click Build.', 'wbcom-demo-installer' ),
			`<ul class="wdi-checks">${ rows.join( '' ) }</ul>${ files }${ mem }${ linksCallout() }${ live }${ other }${ none }${ addonNote }${ want }${ ideaBanner() }${ ! S.brief && ( S.site.ai || {} ).available ? aiBar( 'check' ) : '' }${ panel }`,
			foot( null, 'start', { skip: __( 'Skip, I will add my own content', 'wbcom-demo-installer' ), disabled: !! s.uploads || ( ! Object.keys( s.recipes ).length && ! ( s.demos || [] ).length ), quiet: ! Object.keys( s.recipes ).length ? ticked.length > 0 : addonTicked.length > 0 || ( !! S.brief && ticked.length > 0 ) } ) // Continue stays quiet while Install leads.
		);
	}

	// Starting points that need a Wbcom product this site does not have active yet, and that the wizard can install.
	function unlockable() {
		const cat = Object.fromEntries( ( S.site.catalog || [] ).map( ( c ) => [ c.id, c ] ) );
		return Object.entries( S.site.all_recipes || {} ).filter( ( [ id, r ] ) => ! S.site.recipes[ id ] && ( r.needs || [] ).length && r.needs.every( ( n ) => cat[ n ] && ( 'active' === cat[ n ].state || cat[ n ].can ) ) )
			.map( ( [ id, r ] ) => [ id, r, r.needs.filter( ( n ) => 'active' !== cat[ n ].state ).map( ( n ) => cat[ n ] ) ] );
	}

	const PURPOSE = {
		community: __( 'Community', 'wbcom-demo-installer' ),
		learning: __( 'Learning', 'wbcom-demo-installer' ),
		events: __( 'Events', 'wbcom-demo-installer' ),
		jobs: __( 'Jobs', 'wbcom-demo-installer' ),
		directory: __( 'Directory', 'wbcom-demo-installer' ),
		services: __( 'Services', 'wbcom-demo-installer' ),
		shop: __( 'Shop', 'wbcom-demo-installer' ),
	};

	// Demo gallery: one card per purpose (our product, or the third-party demo for a plugin the site already has),
	// and every other demo for "See every combination".
	function demoGallery() {
		const demos = S.site.demos || [];
		if ( ! demos.length ) {
			return { top: '', more: '' };
		}
		const note = ( r ) => {
			if ( 'active' === r.state ) {
				return r.required ? '' : __( 'Active: the demo uses it.', 'wbcom-demo-installer' );
			}
			if ( ! r.required ) {
				return __( 'Optional: improves this demo.', 'wbcom-demo-installer' );
			}
			if ( 'theme' === r.kind ) {
				return 'inactive' === r.state
					? __( 'Installed: it becomes your theme, and Remove everything keeps it.', 'wbcom-demo-installer' )
					: __( 'Free theme from WordPress.org: it becomes your theme, and Remove everything keeps it.', 'wbcom-demo-installer' );
			}
			if ( 'outdated' === r.state ) {
				return __( 'Updated to its latest release for you.', 'wbcom-demo-installer' );
			}
			if ( 'inactive' === r.state ) {
				return r.can ? __( 'Installed: switched on for you.', 'wbcom-demo-installer' ) : __( 'Installed, not active.', 'wbcom-demo-installer' );
			}
			if ( r.can ) {
				return __( 'Free: installed for you.', 'wbcom-demo-installer' );
			}
			if ( 'upload' !== r.how ) {
				return __( 'This account or host cannot add plugins here: ask an administrator to add it.', 'wbcom-demo-installer' );
			}
			return 'addon' === r.kind
				? __( 'Paid add-on: download it from your Wbcom account.', 'wbcom-demo-installer' )
				: __( 'Paid: get it from its maker.', 'wbcom-demo-installer' );
		};
		const busy = Object.values( S.installing ).includes( 'busy' );
		const card = ( d ) => {
			const row = ( r ) => {
				const cls = 'active' === r.state ? 'is-active' : ( r.can || ! r.required ? 'is-todo' : 'is-missing' );
				const link = ! r.can && r.url && 'active' !== r.state ? ` <a class="wdi-link" href="${ esc( r.url ) }" target="_blank" rel="noopener">${ esc( __( 'Get it', 'wbcom-demo-installer' ) ) }</a>` : '';
				const st = S.installing[ r.id ];
				const err = st && ! [ 'busy', 'done' ].includes( st ) ? `<small class="wdi-demo__err" role="alert">${ esc( st ) }</small>` : '';
				return `<li class="${ cls }">${ ic( 'active' === r.state ? 'check' : ( r.can || ! r.required ? 'plug' : 'alert' ) ) }<div>${ esc( r.label ) }${ link }${ note( r ) ? `<small>${ esc( note( r ) ) }</small>` : '' }${ err }</div></li>`;
			};
			// On the card: only what the owner must do (upload a paid item) and the optional add-ons; the rest is
			// a one-line summary, with the full list one click away.
			const upload = d.rows.filter( ( r ) => r.required && 'active' !== r.state && ! r.can );
			const auto = d.rows.filter( ( r ) => r.required && 'active' !== r.state && r.can && 'theme' !== r.kind );
			const theme = d.rows.find( ( r ) => 'theme' === r.kind && 'active' !== r.state );
			const better = d.rows.filter( ( r ) => ! r.required && 'active' !== r.state );
			const failed = d.rows.filter( ( r ) => S.installing[ r.id ] && ! [ 'busy', 'done' ].includes( S.installing[ r.id ] ) );
			let summary = auto.length
				? sprintf( /* translators: %d: number of plugins. */ _n( 'Sets up %d plugin for you in one click.', 'Sets up %d plugins for you in one click.', auto.length, 'wbcom-demo-installer' ), auto.length )
				: ( upload.length ? '' : __( 'Everything it needs is active.', 'wbcom-demo-installer' ) );
			if ( 'conflict' === d.state ) {
				summary = ''; // Another plugin does this job here: nothing to set up.
			} else if ( 'blocked' === d.state ) {
				// Nothing happens in one click until the paid part is uploaded: say what follows the upload.
				summary = auto.length ? sprintf( /* translators: %d: number of plugins. */ _n( 'After that, it sets up %d free plugin for you.', 'After that, it sets up %d free plugins for you.', auto.length, 'wbcom-demo-installer' ), auto.length ) : '';
			} else if ( theme && 'inactive' === theme.state ) {
				summary = auto.length
					? sprintf( /* translators: 1: theme name, 2: number of plugins. */ _n( 'Switches on the %1$s theme and sets up %2$d plugin in one click.', 'Switches on the %1$s theme and sets up %2$d plugins in one click.', auto.length, 'wbcom-demo-installer' ), theme.label, auto.length )
					: sprintf( /* translators: %s: theme name. */ __( 'Switches on the %s theme in one click.', 'wbcom-demo-installer' ), theme.label );
			} else if ( theme ) {
				summary = auto.length
					? sprintf( /* translators: 1: theme name, 2: number of plugins. */ _n( 'Installs the free %1$s theme and sets up %2$d plugin in one click.', 'Installs the free %1$s theme and sets up %2$d plugins in one click.', auto.length, 'wbcom-demo-installer' ), theme.label, auto.length )
					: sprintf( /* translators: %s: theme name. */ __( 'Installs the free %s theme in one click.', 'wbcom-demo-installer' ), theme.label );
			}
			let action = '';
			if ( 'conflict' === d.state ) {
				action = `<span class="wdi-muted wdi-small">${ esc( sprintf( /* translators: %1$s: plugin name. */ __( 'This demo does not run beside %1$s. Choose a demo built for %1$s, or deactivate it under Plugins first.', 'wbcom-demo-installer' ), d.conflict ) ) }</span>`;
			} else if ( 'ready' === d.state ) {
				action = `<button type="button" class="wdi-btn wdi-btn--primary" data-demo="${ esc( d.id ) }" ${ busy ? 'disabled' : '' }>${ esc( __( 'Use this demo', 'wbcom-demo-installer' ) ) }</button>`;
			} else if ( 'fixable' === d.state ) {
				action = `<button type="button" class="wdi-btn wdi-btn--primary" data-demo-fix="${ esc( d.id ) }" ${ busy ? 'disabled' : '' }>${ esc( busy && S.demoBusy === d.id ? sprintf( /* translators: 1: plugin being set up, 2: how many in all. */ __( 'Setting up %1$d of %2$d...', 'wbcom-demo-installer' ), ...( S.demoStep || [ 1, 1 ] ) ) : __( 'Set up and use this demo', 'wbcom-demo-installer' ) ) }</button>`;
			} else {
				// Blocked: the owner uploads the paid part (or asks an administrator), then checks again here.
				const canUpload = upload.some( ( r ) => 'upload' === r.how );
				action = `${ canUpload ? `<a class="wdi-btn wdi-btn--primary" href="${ esc( cfg.upload ) }" target="_blank" rel="noopener">${ esc( __( 'Upload plugin', 'wbcom-demo-installer' ) ) }</a>` : `<span class="wdi-muted wdi-small">${ esc( __( 'Ask an administrator to add what is marked.', 'wbcom-demo-installer' ) ) }</span>` }<button type="button" class="wdi-btn" data-go="recheck">${ esc( __( 'Check again', 'wbcom-demo-installer' ) ) }</button>`;
			}
			const preview = ( d.preview ? `<a class="wdi-link" href="${ esc( d.preview ) }" target="_blank" rel="noopener">${ esc( __( 'Live preview', 'wbcom-demo-installer' ) ) }</a>` : '' ) + filmLink( d.film, d.name );
			const img = d.image ? `<img class="wdi-demo__img" src="${ esc( d.image ) }" alt="" loading="lazy" width="720" height="450">` : `<div class="wdi-demo__img wdi-demo__img--none">${ ic( 'palette', 'wdi-i--lg' ) }</div>`;
			const short = [ ...upload, ...failed.filter( ( r ) => ! upload.includes( r ) ), ...better ];
			// Every card says what it is: its purpose, else a whole-site combination or a Reign add-on demo.
			const kind = PURPOSE[ d.purpose ] || ( 'addon' === d.group ? __( 'Reign add-on', 'wbcom-demo-installer' ) : __( 'Whole site', 'wbcom-demo-installer' ) );
			const eyebrow = kind ? `<span class="wdi-demo__purpose">${ esc( kind ) }${ d.featured && d.yours ? ` <span class="wdi-badge${ 'addon' === d.yours ? ' wdi-badge--accent' : '' }">${ esc( 'addon' === d.yours ? __( 'Your add-on', 'wbcom-demo-installer' ) : __( 'On your site', 'wbcom-demo-installer' ) ) }</span>` : '' }</span>` : '';
			return `<article class="wdi-demo${ S.demo === d.id || S.focus === d.id ? ' is-on' : '' }${ 'addon' === d.yours ? ' is-yours' : '' }" aria-label="${ esc( d.name ) }">${ img }<div class="wdi-demo__body">${ eyebrow }<b>${ esc( d.name ) }</b><span class="wdi-muted">${ esc( d.desc ) }</span>${ short.length ? `<ul class="wdi-demo__needs">${ short.map( row ).join( '' ) }</ul>` : '' }${ summary ? `<span class="wdi-small">${ esc( summary ) }</span>` : '' }<details class="wdi-demo__all"><summary class="wdi-small">${ esc( __( 'What this demo uses', 'wbcom-demo-installer' ) ) }</summary><ul class="wdi-demo__needs">${ d.rows.map( row ).join( '' ) }</ul></details></div><div class="wdi-demo__foot">${ action }${ preview }</div></article>`;
		};
		// Ready first, then the ones set up in one click, then the ones waiting for an upload.
		const rank = { ready: 0, fixable: 1, blocked: 2, conflict: 3 };
		// Opened from a theme's link on one demo: that card alone on top, everything else folded away.
		const focus = S.focus && demos.find( ( d ) => d.id === S.focus );
		const featured = focus ? [ focus ] : demos.filter( ( d ) => d.featured );
		// On a theme that is not ours, the demos that bring the free BuddyX theme come first among the rest.
		const bx = ( d ) => ( ourTheme() ? 0 : ( d.rows.some( ( r ) => 'theme' === r.kind ) ? -1 : 0 ) );
		const rest = demos.filter( ( d ) => ( focus ? d !== focus : ! d.featured ) ).sort( ( x, y ) => bx( x ) - bx( y ) || ( rank[ x.state ] ?? 9 ) - ( rank[ y.state ] ?? 9 ) );
		return {
			top: featured.length ? `<div class="wdi-demos">${ featured.map( card ).join( '' ) }</div>` : '',
			more: rest.length ? `<h2 class="wdi-install__title">${ esc( __( 'Other demos', 'wbcom-demo-installer' ) ) }</h2><div class="wdi-demos">${ rest.map( card ).join( '' ) }</div>` : '',
		};
	}

	// "Watch how" on a demo: its setup film, recorded on this theme. Nothing loads from YouTube until it is clicked.
	function filmLink( film, name, text = '' ) {
		if ( ! film || ! film[ 0 ] ) {
			return '';
		}
		const label = sprintf( /* translators: 1: film length (m:ss), 2: demo name. */ __( 'Watch how (%1$s): %2$s', 'wbcom-demo-installer' ), film[ 1 ], name );
		return `<button type="button" class="wdi-link wdi-film-link" data-film="${ esc( film[ 0 ] ) }" data-film-title="${ esc( name ) }" aria-label="${ esc( label ) }">${ ic( 'play' ) }${ esc( text || sprintf( /* translators: %s: film length (m:ss). */ __( 'Watch how (%s)', 'wbcom-demo-installer' ), film[ 1 ] ) ) }</button>`;
	}

	// The film plays in a dialog outside the wizard, so a re-render never restarts it; closing it stops playback.
	function playFilm( id, title ) {
		let dlg = document.getElementById( 'wdi-film' );
		if ( ! dlg ) {
			dlg = document.createElement( 'dialog' );
			dlg.id = 'wdi-film';
			dlg.className = 'wdi-film';
			dlg.addEventListener( 'close', () => ( dlg.innerHTML = '' ) );
			dlg.addEventListener( 'click', ( e ) => ( e.target === dlg || e.target.closest( '[data-film-close]' ) ) && dlg.close() );
			document.body.appendChild( dlg );
		}
		dlg.setAttribute( 'aria-label', title );
		const from = document.activeElement; // Focus goes back to the link that opened the film.
		dlg.onclose = () => from && from.isConnected && from.focus();
		dlg.innerHTML = `<h2 class="wdi-film__title">${ esc( title ) }</h2><div class="wdi-film__frame"><iframe src="https://www.youtube-nocookie.com/embed/${ encodeURIComponent( id ) }?autoplay=1&rel=0" title="${ esc( title ) }" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe></div><button type="button" class="wdi-btn" data-film-close>${ esc( __( 'Close', 'wbcom-demo-installer' ) ) }</button>`;
		dlg.showModal();
	}

	// A demo named in the page link (&demo=): a purpose opens that purpose's top card, else a gallery demo id;
	// "everything" is the theme's all-in-one BuddyNext demo. Unknown ids are ignored.
	function linkedDemo( want ) {
		const demos = S.site.demos || [];
		return demos.find( ( d ) => d.featured && d.purpose === want ) ||
			demos.find( ( d ) => d.id === want ) ||
			( 'everything' === want ? demos.find( ( d ) => 'theme' === d.group && d.id.endsWith( '-buddynext' ) && ! d.rows.some( ( r ) => 'theme' === r.kind ) ) || demos.find( ( d ) => d.id.endsWith( '-buddynext' ) ) : null );
	}

	// Browser storage for small conveniences (the step to come back to after a reload); never required.
	function store( key, value ) {
		try {
			if ( undefined === value ) {
				return window.sessionStorage.getItem( key );
			}
			if ( null === value ) {
				window.sessionStorage.removeItem( key );
			} else {
				window.sessionStorage.setItem( key, value );
			}
		} catch ( e ) {}
		return null;
	}

	// Whether the active theme is one of ours (the demo pictures show these).
	function ourTheme() {
		return [ 'Reign', 'BuddyX', 'BuddyX Pro' ].includes( ( S.site.theme || {} ).family );
	}

	// The site name and tagline the build uses: what the owner typed, else those of the demo's brand, else the current ones.
	function identity() {
		const d = 'demo' === S.look && S.demo && ( S.site.demos || [] ).find( ( x ) => x.id === S.demo );
		const brand = ( d && d.brand ) || {};
		return { brand: brand.name || '', name: S.name ?? ( brand.name || S.site.identity.name ), tagline: S.tagline ?? ( brand.tagline || S.site.identity.tagline ) };
	}

	// Whether the build sets the demo's logo: only with the demo's own name.
	function hasLogo() {
		const id = identity();
		return !! id.brand && id.name.trim() === id.brand;
	}

	// Pick a demo: build exactly its products.
	function useDemo( id ) {
		const d = ( S.site.demos || [] ).find( ( x ) => x.id === id );
		const have = new Set( products().filter( ( p ) => p.supported ).map( ( p ) => p.id ) );
		if ( ! d || ! S.site.recipes.everything ) {
			return false;
		}
		S.demo = d.id;
		S.recipe = 'everything';
		S.include = new Set( d.products.filter( ( p ) => have.has( p ) ) );
		return S.include.size > 0;
	}

	// Install, update or switch on what a demo still needs (plugins first, then the Reign add-ons that wait for
	// them), then pick it.
	async function installDemo( id ) {
		const d = ( S.site.demos || [] ).find( ( x ) => x.id === id );
		if ( ! d ) {
			return;
		}
		// The theme switches last, once its plugins are in.
		const late = ( t ) => ( 'buddyx' === t ? 2 : ( t.startsWith( 'addon:' ) ? 1 : 0 ) );
		const todo = [ ...d.fix ].sort( ( a, b ) => late( a ) - late( b ) );
		S.demoBusy = id;
		S.demoStep = [ 1, todo.length ];
		S.showMore = S.showMore || ! d.featured; // The card stays in sight while it sets up.
		todo.forEach( ( t ) => ( S.installing[ t ] = 'busy' ) );
		render();
		for ( const [ i, t ] of todo.entries() ) {
			S.demoStep = [ i + 1, todo.length ];
			render(); // "Setting up 3 of 8" on the card, so a minute of downloads never looks stuck.
			try {
				await api( '/install', { id: t } );
				S.installing[ t ] = 'done';
			} catch ( e ) {
				S.installing[ t ] = ( e && e.message ) || __( 'It could not be installed.', 'wbcom-demo-installer' );
			}
		}
		// Plugins that finish their setup only on an admin page load (see installPicked()).
		try {
			await fetch( window.location.href, { credentials: 'same-origin' } );
			const res = await api( '/site' );
			S.site = res.site;
		} catch ( e ) {}
		S.demoBusy = '';
		const now = ( S.site.demos || [] ).find( ( x ) => x.id === id );
		if ( now && 'ready' === now.state && useDemo( id ) ) {
			go( 'products' );
			return;
		}
		render();
	}

	function viewStart() {
		const all = S.site.recipes;
		// With a picked idea the choice is made: show only that starting point, the full list on request.
		const locked = S.brief && ! S.showAllRecipes && all[ S.recipe ];
		const recipes = locked ? { [ S.recipe ]: all[ S.recipe ] } : all;
		const gallery = locked ? { top: '', more: '' } : demoGallery();
		const list = `${ locked ? `<p class="wdi-small"><button type="button" class="wdi-link" data-go="all-recipes">${ esc( __( 'Choose a different starting point', 'wbcom-demo-installer' ) ) }</button></p>` : '' }${ Object.keys( recipes ).length ? `${ gallery.top ? `<h2 class="wdi-install__title">${ esc( __( 'Starting points from your products', 'wbcom-demo-installer' ) ) }</h2>` : '' }<div class="wdi-recipes${ locked ? ' wdi-recipes--one' : '' }" role="radiogroup" aria-label="${ esc( __( 'Starting point', 'wbcom-demo-installer' ) ) }">${ Object.entries( recipes ).map( ( [ id, r ] ) => `<button type="button" class="wdi-opt" role="radio" aria-checked="${ S.recipe === id }" data-recipe="${ esc( id ) }"><span class="wdi-opt__tick">${ ic( 'check' ) }</span>${ thumb( SHAPES[ id ] || SHAPES.everything ) }<b>${ esc( r.name ) }</b><span class="wdi-muted">${ esc( r.desc ) }</span><span class="wdi-opt__meta">${ 'everything' === id ? `<span class="wdi-badge wdi-badge--accent">${ esc( __( 'Best for evaluating', 'wbcom-demo-installer' ) ) }</span>` : '' }<span class="wdi-badge">${ esc( sprintf( /* translators: %d: number of products. */ _n( '%d product', '%d products', r.use.length, 'wbcom-demo-installer' ), r.use.length ) ) }</span></span></button>` ).join( '' ) }</div>` : '' }
			${ ! locked && ! gallery.top && unlockable().length ? `<h2 class="wdi-install__title">${ esc( __( 'More starting points, installed for you', 'wbcom-demo-installer' ) ) }</h2><div class="wdi-recipes">${ unlockable().map( ( [ id, r, missing ] ) => `<button type="button" class="wdi-opt" data-unlock="${ esc( id ) }">${ thumb( SHAPES[ id ] || SHAPES.everything ) }<b>${ esc( r.name ) }</b><span class="wdi-muted">${ esc( r.desc ) }</span><span class="wdi-opt__meta"><span class="wdi-badge">${ esc( sprintf( /* translators: %s: product names. */ __( 'Installs %s', 'wbcom-demo-installer' ), missing.map( ( c ) => c.label ).join( ', ' ) ) ) }</span></span></button>` ).join( '' ) }</div>` : '' }`;
		// With the gallery: one card per purpose on top; other demos and the product starting points for whoever
		// wants a specific combination (agencies, comparing plugins), folded away.
		const focus = ! locked && S.focus && ( S.site.demos || [] ).find( ( d ) => d.id === S.focus );
		// Not one of our themes: say the pictures show our themes, and point to the demos that install free BuddyX.
		const offersTheme = ! focus && ! ourTheme() && ( S.site.demos || [] ).some( ( d ) => d.rows.some( ( r ) => 'theme' === r.kind ) );
		const themeNote = offersTheme && gallery.top ? `<div class="wdi-callout wdi-callout--info">${ ic( 'palette' ) }<div>${ esc( sprintf( /* translators: %s: the active theme's name. */ __( 'These demos build on %s too. The pictures show them on our themes; for that look, the BuddyX demos install the free BuddyX theme.', 'wbcom-demo-installer' ), S.site.theme.name ) ) } <button type="button" class="wdi-link" data-go="show-buddyx">${ esc( __( 'Show the BuddyX demos', 'wbcom-demo-installer' ) ) }</button></div></div>` : '';
		const more = `${ gallery.more }${ list }`.trim();
		const body = gallery.top
			? `${ themeNote }${ gallery.top }${ more ? `<details class="wdi-more"${ S.showMore ? ' open' : '' }><summary>${ esc( focus ? __( 'Choose a different demo', 'wbcom-demo-installer' ) : __( 'See every combination', 'wbcom-demo-installer' ) ) }</summary>${ more }</details>` : '' }`
			: list;
		return stepper( SETUP, 1 ) + card(
			focus ? sprintf( /* translators: %s: demo name. */ __( 'Set up %s', 'wbcom-demo-installer' ), focus.name ) : ( locked ? __( 'Your starting point', 'wbcom-demo-installer' ) : ( gallery.top ? __( 'What is your site for?', 'wbcom-demo-installer' ) : __( 'What kind of site are you building?', 'wbcom-demo-installer' ) ) ),
			focus ? ( {
				blocked: __( 'The demo you picked needs a paid plugin. Upload it, then check again.', 'wbcom-demo-installer' ),
				conflict: sprintf( /* translators: %s: plugin name. */ __( 'The demo you picked does not run beside %s, which is active on this site.', 'wbcom-demo-installer' ), focus.conflict ),
				fixable: __( 'The demo you picked. One click installs the free plugins it needs, then you choose what to include.', 'wbcom-demo-installer' ),
			}[ focus.state ] || __( 'The demo you picked. Use it to choose what to include.', 'wbcom-demo-installer' ) ) : locked ? __( 'Chosen by your idea. Continue to see the products it uses.', 'wbcom-demo-installer' ) : ( gallery.top ? __( 'Pick one. It installs the free plugins it needs, and you can change every product on the next step.', 'wbcom-demo-installer' ) : __( 'Pick the closest one. You can change every product on the next step.', 'wbcom-demo-installer' ) ),
			// The AI ideas bar leads when a connector is set up; the tip about setting one up sits below the demos.
			`${ S.brief || focus || ! ( S.site.ai || {} ).available ? '' : aiPanel() }${ ideaNote( 'start' ) }${ body }${ S.brief || focus || ( S.site.ai || {} ).available ? '' : aiPanel() }`,
			// Each card has its own button: Continue only for a starting point, and not beside a demo the link opened.
			foot( 'check', S.recipe && ! focus ? 'products' : null )
		);
	}

	function viewProducts() {
		const t = totals();
		const rows = products().filter( ( p ) => p.supported ).map( ( p ) => {
			const on = S.include.has( p.id );
			const dep = 'buddynext' === p.id && on && product( 'mediaverse' ) && ! S.include.has( 'mediaverse' );
			return `<div class="wdi-prod ${ on ? '' : 'is-off' }"><span class="wdi-prod__pic">${ mark( p.id, 'wdi-mark wdi-mark--lg' ) || ic( p.icon || 'plug', 'wdi-i--lg' ) }</span><div><div class="wdi-prod__title">${ esc( p.label ) }${ p.pro ? `<span class="wdi-badge wdi-badge--info">${ esc( p.pro ) }</span>` : '' }</div><div class="wdi-prod__adds">${ esc( p.summary ) }</div>${ S.brief && S.brief.why && S.brief.why[ p.id ] ? `<div class="wdi-prod__why">${ SPARK }${ esc( S.brief.why[ p.id ] ) }</div>` : '' }${ dep ? `<div class="wdi-prod__dep">${ ic( 'alert' ) }${ esc( __( 'Without MediaVerse: no photo posts, albums or messages', 'wbcom-demo-installer' ) ) }</div>` : '' }</div><label class="wdi-switch"><input type="checkbox" data-prod="${ esc( p.id ) }" ${ on ? 'checked' : '' } aria-label="${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ __( 'Include %s', 'wbcom-demo-installer' ), p.label ) ) }"><span></span></label></div>`;
		} ).join( '' );
		return stepper( SETUP, 2 ) + card(
			__( 'Choose what to include', 'wbcom-demo-installer' ),
			sprintf( /* translators: placeholders are counts, product names or theme names. */ __( 'The same %d sample people appear across every product you include, so the site feels like one place.', 'wbcom-demo-installer' ), S.site.people ),
			`${ ideaNote( 'products' ) }<div class="wdi-products">${ rows }</div><div class="wdi-sumbar" aria-live="polite"><b>${ esc( __( 'Will create', 'wbcom-demo-installer' ) ) }</b>${ Object.entries( t ).map( ( [ k, n ] ) => `<span class="wdi-chip">${ fmt( n ) } ${ esc( k ) }</span>` ).join( '' ) }</div>`,
			foot( 'start', 'look', { disabled: ! S.include.size } )
		);
	}

	// The looks the starting point offers on Reign, its default first.
	function lookChoices() {
		const looks = S.site.looks || {};
		const sets = looks.sets || {};
		const ids = [ ...( sets[ S.demo ] || sets[ S.recipe ] || sets.community || [] ) ];
		if ( 'demo' !== S.look || ! ids.length ) {
			return '';
		}
		if ( ( looks.all || {} )[ S.style ] && ! ids.includes( S.style ) ) {
			ids.push( S.style ); // The look an AI idea picked from the whole list.
		}
		const pick = ids.includes( S.style ) ? S.style : ids[ 0 ];
		S.style = pick;
		return `<fieldset class="wdi-looks"><legend><b>${ esc( __( 'Colours and fonts', 'wbcom-demo-installer' ) ) }</b> <span class="wdi-muted">${ esc( __( 'Change them any time in Customize.', 'wbcom-demo-installer' ) ) }</span></legend><div class="wdi-choices">${ ids.map( ( id, n ) => `<label class="wdi-choice"><input type="radio" name="style" value="${ esc( id ) }" ${ pick === id ? 'checked' : '' }><span class="wdi-plan__sw" style="--sw:${ esc( looks.all[ id ][ 1 ] ) };--bg:${ esc( looks.all[ id ][ 2 ] ) }" aria-hidden="true"></span><span><b>${ esc( looks.all[ id ][ 0 ] ) }</b>${ n ? '' : ` <span class="wdi-badge wdi-badge--accent">${ esc( __( 'Made for this site', 'wbcom-demo-installer' ) ) }</span>` }</span></label>` ).join( '' ) }</div></fieldset>`;
	}

	function viewLook() {
		return stepper( SETUP, 3 ) + card(
			__( 'Home page and menu', 'wbcom-demo-installer' ),
			sprintf( /* translators: placeholders are counts, product names or theme names. */ __( '%s can open on your demo from the first visit.', 'wbcom-demo-installer' ), S.site.theme.name ),
			`${ ideaNote( 'look' ) }<div class="wdi-choices" role="radiogroup">
				<label class="wdi-choice"><input type="radio" name="look" value="demo" ${ 'demo' === S.look ? 'checked' : '' }><span class="wdi-choice__ic">${ ic( 'home' ) }</span><span><b>${ esc( hasLogo() ? __( 'Use the demo home page, menu and logo', 'wbcom-demo-installer' ) : __( 'Use the demo home page and menu', 'wbcom-demo-installer' ) ) }</b><span class="wdi-muted">${ esc( __( 'The home page opens on the main product you chose, and the menu links every product.', 'wbcom-demo-installer' ) ) }</span> <span class="wdi-badge wdi-badge--accent">${ esc( __( 'Recommended for a new site', 'wbcom-demo-installer' ) ) }</span></span></label>
				<label class="wdi-choice"><input type="radio" name="look" value="keep" ${ 'keep' === S.look ? 'checked' : '' }><span class="wdi-choice__ic">${ ic( 'palette' ) }</span><span><b>${ esc( __( 'Keep my home page, menu and logo', 'wbcom-demo-installer' ) ) }</b><span class="wdi-muted">${ esc( __( 'Sample content is added. Your home page, menu and theme settings stay exactly as they are.', 'wbcom-demo-installer' ) ) }</span></span></label>
			</div>
			${ lookChoices() }
			<div class="wdi-callout wdi-callout--info">${ ic( 'undo' ) }<div>${ esc( __( 'We save your current home page, menu and logo first, so you can put them back when you finish the demo. A menu you already have is never edited: the demo adds its own.', 'wbcom-demo-installer' ) ) }</div></div>`,
			foot( 'products', 'review' )
		);
	}

	function viewReview() {
		const t = totals();
		const n = Object.values( t ).reduce( ( a, b ) => a + b, 0 );
		// An AI build also waits for the text: about a minute for each product and one for the whole site.
		const minutes = Math.max( 1, Math.round( n / 300 ) ) + ( S.brief ? S.include.size + 1 : 0 );
		const rows = [ `<tr><td>${ esc( __( 'Whole site', 'wbcom-demo-installer' ) ) }</td><td class="wdi-num">${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ __( '%d sample people', 'wbcom-demo-installer' ), S.site.people ) ) }${ 'demo' === S.look ? esc( ', ' + ( hasLogo() ? __( 'home page, menu and logo', 'wbcom-demo-installer' ) : __( 'home page and menu', 'wbcom-demo-installer' ) ) ) : '' }</td></tr>` ]
			.concat( products().filter( ( p ) => S.include.has( p.id ) ).map( ( p ) => {
				// The amounts the AI plan set win over the product's default dry run, so this matches what is built.
				const set = ( S.brief && S.brief.amounts && S.brief.amounts[ p.id ] ) || null;
				const text = set
					? sprintf( /* translators: %s: amounts, e.g. "3 courses". */ __( '%s, with what comes with them', 'wbcom-demo-installer' ), Object.entries( set ).map( ( [ k, v ] ) => fmt( v ) + ' ' + k.replace( /[_-]/g, ' ' ) ).join( ', ' ) )
					: Object.values( p.plan ).filter( ( r ) => r[ 0 ] > 0 ).map( ( r ) => fmt( r[ 0 ] ) + ' ' + r[ 2 ] ).join( ', ' ) || p.summary;
				return `<tr><td>${ esc( p.label ) }</td><td class="wdi-num">${ esc( text ) }</td></tr>`;
			} ) );
		return stepper( SETUP, 4 ) + card(
			__( 'Ready to build', 'wbcom-demo-installer' ),
			__( 'This is what will be created.', 'wbcom-demo-installer' ),
			`<div class="wdi-table-wrap"><table class="wdi-table"><thead><tr><th>${ esc( __( 'Product', 'wbcom-demo-installer' ) ) }</th><th>${ esc( __( 'Creates', 'wbcom-demo-installer' ) ) }</th></tr></thead><tbody>${ rows.join( '' ) }</tbody></table></div>
			${ ideaPlan() }
			<div class="wdi-fields">
				<label class="wdi-field"><span>${ esc( __( 'Site name', 'wbcom-demo-installer' ) ) }</span><input type="text" id="wdi-name" maxlength="80" value="${ esc( identity().name ) }"></label>
				<label class="wdi-field"><span>${ esc( __( 'Tagline', 'wbcom-demo-installer' ) ) }</span><input type="text" id="wdi-tagline" maxlength="140" value="${ esc( identity().tagline ) }"></label>
				<p class="wdi-muted wdi-small">${ esc( identity().brand ? __( 'The header shows the logo of this demo. Type your own site name to show that instead. Your current name, tagline and logo come back when you finish the demo.', 'wbcom-demo-installer' ) : __( 'The header shows this name. Remove everything puts your current name and tagline back.', 'wbcom-demo-installer' ) ) }</p>
			</div>
			<div class="wdi-assure"><div>${ ic( 'mail' ) }<span><b>${ esc( __( 'Nothing is emailed.', 'wbcom-demo-installer' ) ) }</b> ${ esc( __( 'Sample people never get mail, now or later.', 'wbcom-demo-installer' ) ) }</span></div><div>${ ic( 'shield' ) }<span><b>${ esc( __( 'Your own users and content', 'wbcom-demo-installer' ) ) }</b> ${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ _n( '(%1$s user, %2$s posts and pages, with the pages your plugins made) are not changed.', '(%1$s users, %2$s posts and pages, with the pages your plugins made) are not changed.', S.site.users, 'wbcom-demo-installer' ), fmt( S.site.users ), fmt( S.site.posts ) ) ) }</span></div><div>${ ic( 'clock' ) }<span><b>${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ _n( 'About %d minute.', 'About %d minutes.', minutes, 'wbcom-demo-installer' ), minutes ) ) }</b> ${ esc( __( 'Dates are spread over the last two months.', 'wbcom-demo-installer' ) ) }</span></div></div>`,
			( S.site.live && S.site.live.length ? `<label class="wdi-consent"><input type="checkbox" id="wdi-consent" ${ S.consent ? 'checked' : '' }> <span>${ esc( sprintf( /* translators: %s: what the site already has. */ __( 'This site already has %s. I understand the demo is made for a fresh site, and I want sample content added here.', 'wbcom-demo-installer' ), S.site.live.join( ', ' ) ) ) }</span></label>` : '' ) +
			foot( 'look', 'build', { label: __( 'Build my demo', 'wbcom-demo-installer' ), disabled: S.site.live && S.site.live.length && ! S.consent } )
		);
	}

	function progressCard( title, flow, idx, label ) {
		const st = S.status || {};
		const done = st.done || 0;
		const total = Math.max( 1, st.total || 1 );
		const pct = Math.round( ( done / total ) * 100 );
		return stepper( flow, idx ) + card(
			label,
			__( 'Keep this page open until it is done. If you leave, it goes on from the same place when you come back.', 'wbcom-demo-installer' ),
			`<div class="wdi-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${ pct }"><i style="width:${ pct }%"></i></div>
			${ 'building' === S.view && ( st.order || [] ).length > 1 ? `<ul class="wdi-steps-list">${ st.order.map( ( p ) => {
				const left = ( st.remaining || [] ).includes( p.id );
				const now = p.id === st.current_provider;
				return `<li class="${ now ? 'is-now' : ( left ? 'is-next' : 'is-done' ) }">${ now ? '<span class="wdi-spin" aria-hidden="true"></span>' : ic( left ? 'clock' : 'check' ) }<span>${ esc( 'theme' === p.id ? __( 'Home page and menu', 'wbcom-demo-installer' ) : p.label ) }</span></li>`;
			} ).join( '' ) }</ul>` : '' }
			<ul class="wdi-log"><li>${ st.current ? `<span class="wdi-spin" aria-hidden="true"></span>${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ __( 'Working on %s', 'wbcom-demo-installer' ), st.current ) ) }` : esc( __( 'Finishing up…', 'wbcom-demo-installer' ) ) }</li><li class="wdi-muted wdi-num">${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ __( '%1$d of %2$d steps', 'wbcom-demo-installer' ), done, total ) ) }</li></ul>`
		);
	}

	function ledgerTiles() {
		const groups = {};
		( S.status.ledger || [] ).forEach( ( r ) => {
			( groups[ r.product ] = groups[ r.product ] || [] ).push( r );
		} );
		return Object.entries( groups ).map( ( [ prod, rows ] ) => `<li><b>${ esc( prod ) }:</b> <span class="wdi-num">${ esc( rows.map( ( r ) => fmt( r.count ) + ' ' + r.label ).join( ', ' ) ) }</span></li>` ).join( '' );
	}

	// What a finish left: waiting for an inactive product, or failed. Offered again on the Ready and Report screens.
	function waitingCallout( r ) {
		if ( ! r || ! r.left ) {
			return '';
		}
		const who = ( r.waiting_for || [] ).join( ', ' );
		return `<div class="wdi-callout wdi-callout--warning">${ ic( 'clock' ) }<div>${ esc( who
			? sprintf( /* translators: 1: number of items, 2: product names. */ _n( '%1$s item is waiting for %2$s. Activate it, then continue removing.', '%1$s items are waiting for %2$s. Activate them, then continue removing.', r.left, 'wbcom-demo-installer' ), fmt( r.left ), who )
			: sprintf( /* translators: %s: number of items. */ _n( '%s item could not be removed.', '%s items could not be removed.', r.left, 'wbcom-demo-installer' ), fmt( r.left ) ) ) } <button type="button" class="wdi-btn" data-go="resume">${ esc( __( 'Continue removing', 'wbcom-demo-installer' ) ) }</button></div></div>`;
	}

	// A store demo with no payment method: checkout would end in an error. Cash on delivery is offered, never switched on quietly.
	function payCallout( st ) {
		const link = `<a class="wdi-link" href="${ esc( cfg.payments ) }">${ esc( __( 'WooCommerce > Settings > Payments', 'wbcom-demo-installer' ) ) }</a>`;
		if ( 'done' === S.cod ) {
			return `<div class="wdi-callout wdi-callout--info" role="status">${ ic( 'check' ) }<div><b>${ esc( __( 'Cash on delivery is on. It was off.', 'wbcom-demo-installer' ) ) }</b><br>${ link }. ${ esc( __( 'Remove everything switches it off again; Start my real site keeps it on.', 'wbcom-demo-installer' ) ) }</div></div>`;
		}
		if ( ! st.cannot_pay ) {
			return '';
		}
		return `<div class="wdi-callout wdi-callout--warning wdi-pay" role="status">${ ic( 'alert' ) }<div><b>${ esc( __( 'Choose how customers pay', 'wbcom-demo-installer' ) ) }</b><br>${ S.cod ? esc( __( 'Visitors will be able to place orders without paying online. Switch on Cash on delivery now?', 'wbcom-demo-installer' ) ) : `${ esc( __( 'No payment method is switched on, so checkout ends in an error. Choose your own, or use Cash on delivery to try an order.', 'wbcom-demo-installer' ) ) } ${ link }` }<div class="wdi-pay__foot">${ S.cod ? `<button type="button" class="wdi-btn" data-go="cod-no">${ esc( __( 'Cancel', 'wbcom-demo-installer' ) ) }</button><button type="button" class="wdi-btn wdi-btn--primary" data-go="cod-yes" ${ 'busy' === S.cod ? 'disabled' : '' }>${ esc( __( 'Yes, switch it on', 'wbcom-demo-installer' ) ) }</button>` : `<button type="button" class="wdi-btn" data-go="cod">${ esc( __( 'Use Cash on delivery', 'wbcom-demo-installer' ) ) }</button>` }</div></div></div>`;
	}

	// Plain permalinks: community, forum and event pages would answer "not found". Said before the build and on Ready.
	function linksCallout() {
		if ( 'done' === S.links ) {
			return `<div class="wdi-callout wdi-callout--info" role="status">${ ic( 'check' ) }<div><b>${ esc( __( 'Your site uses Post name links now.', 'wbcom-demo-installer' ) ) }</b> ${ esc( __( 'It keeps them when you finish the demo. You can change this in Settings > Permalinks.', 'wbcom-demo-installer' ) ) }</div></div>`;
		}
		if ( ! S.site.plain_links ) {
			return '';
		}
		if ( 'no' === S.links ) {
			return `<div class="wdi-callout wdi-callout--warning" role="alert">${ ic( 'alert' ) }<div><b>${ esc( __( 'Your links were not changed.', 'wbcom-demo-installer' ) ) }</b><br>${ esc( __( 'Pages did not open with Post name links on this server. Go to Settings > Permalinks, choose Post name and save. If WordPress shows lines to add to a file there, add them, or ask your host to.', 'wbcom-demo-installer' ) ) }<div class="wdi-pay__foot"><a class="wdi-btn" href="${ esc( `${ cfg.dashboard }options-permalink.php` ) }">${ esc( __( 'Open Settings > Permalinks', 'wbcom-demo-installer' ) ) }</a></div></div></div>`;
		}
		return `<div class="wdi-callout wdi-callout--warning" role="status">${ ic( 'alert' ) }<div><b>${ esc( __( 'Some pages will not open yet.', 'wbcom-demo-installer' ) ) }</b><br>${ esc( __( 'WordPress uses Plain links here, so member, space, forum and event pages show "not found". Post name links, such as yoursite.com/members, fix that. On a site that is already live, its page addresses change too.', 'wbcom-demo-installer' ) ) }<div class="wdi-pay__foot"><button type="button" class="wdi-btn" data-go="links" ${ 'busy' === S.links ? 'disabled' : '' }>${ esc( __( 'Use Post name links', 'wbcom-demo-installer' ) ) }</button></div></div></div>`;
	}

	function viewReady() {
		const st = S.status;
		const sum = ( kind ) => ( st.ledger || [] ).filter( ( r ) => ! kind || kind === r.kind ).reduce( ( a, r ) => a + r.count, 0 );
		const total = sum();
		const errors = st.errors || [];
		const warn = errors.concat( st.warnings || [] );
		const problems = warn.length ? `<details class="wdi-details" ${ errors.length ? 'open' : '' }><summary>${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ _n( '%d item could not be created', '%d items could not be created', warn.length, 'wbcom-demo-installer' ), warn.length ) ) }</summary><ul>${ warn.map( ( w ) => `<li>${ esc( w ) }</li>` ).join( '' ) }</ul></details>` : '';
		const pages = ( S.site.guide ? [ [ S.site.guide.title, S.site.guide.url ] ] : [] ).concat( [ [ __( 'Home page', 'wbcom-demo-installer' ), cfg.home ] ], ( S.site.links || [] ).map( ( l ) => [ l.title, l.url ] ) );
		const edit = st.front_page ? `${ cfg.dashboard }post.php?post=${ st.front_page }&action=edit` : '';
		const done = ( id, title, text, badge = '' ) => `<li class="wdi-done__opt"><span class="wdi-small">${ badge ? `<span class="wdi-badge wdi-badge--accent">${ esc( badge ) }</span> ` : '' }${ esc( text ) }</span><button type="button" class="wdi-btn" data-go="${ id }">${ esc( title ) }</button></li>`;
		return card(
			errors.length ? __( 'Your demo is built, with problems', 'wbcom-demo-installer' ) : ( st.demo ? sprintf( /* translators: %s: demo name, e.g. Reign LearnDash. */ __( 'Your %s demo is ready', 'wbcom-demo-installer' ), st.demo ) : __( 'Your site is ready', 'wbcom-demo-installer' ) ),
			errors.length ? __( 'Some products could not finish their part. The list below says which and why.', 'wbcom-demo-installer' ) : sprintf( /* translators: %s: number of items. */ __( '%s sample items, set up and ready to explore. Nothing was sent to anyone.', 'wbcom-demo-installer' ), fmt( total ) ),
			`${ st.ai_note ? `<div class="wdi-callout wdi-callout--warning" role="status">${ ic( 'alert' ) }<div>${ esc( st.ai_note ) }</div></div>` : '' }${ waitingCallout( st.report ) }${ errors.length ? problems : '' }${ linksCallout() }${ payCallout( st ) }
			${ ( st.asked || [] ).length ? `<div class="wdi-asked"><h2>${ esc( __( 'What you asked for', 'wbcom-demo-installer' ) ) }</h2><ul class="wdi-checks">${ st.asked.map( ( a ) => `<li><span class="wdi-checks__ic">${ ic( a.url ? 'check' : 'alert' ) }</span><div>${ a.url ? `<a class="wdi-link" href="${ esc( a.url ) }" target="_blank" rel="noopener">${ esc( a.label ) }</a>` : esc( sprintf( /* translators: %s: a part of the site, e.g. "Courses". */ __( '%s: not on the site', 'wbcom-demo-installer' ), a.label ) ) }</div></li>` ).join( '' ) }</ul></div>` : '' }
			<div class="wdi-tiles">
				<div class="wdi-tile"><h2>${ ic( 'eye' ) }${ esc( __( 'Look around', 'wbcom-demo-installer' ) ) }</h2><ul>${ pages.map( ( [ t, u ] ) => `<li><a class="wdi-link" href="${ esc( u ) }" target="_blank" rel="noopener">${ esc( t ) }</a></li>` ).join( '' ) }</ul></div>
				<div class="wdi-tile"><h2>${ ic( 'palette' ) }${ esc( __( 'Make it yours', 'wbcom-demo-installer' ) ) }</h2><ul>${ edit ? `<li><a class="wdi-link" href="${ esc( edit ) }">${ esc( __( 'Edit the home page', 'wbcom-demo-installer' ) ) }</a></li>` : '' }<li><a class="wdi-link" href="${ esc( cfg.customize ) }">${ esc( __( 'Logo, colours and site name', 'wbcom-demo-installer' ) ) }</a></li>${ ( S.site.manage || [] ).map( ( m ) => `<li><a class="wdi-link" href="${ esc( m.url ) }">${ esc( sprintf( /* translators: %s: product name. */ __( 'Manage %s', 'wbcom-demo-installer' ), m.title ) ) }</a></li>` ).join( '' ) }<li><a class="wdi-link" href="${ esc( cfg.plugins ) }">${ esc( __( 'All plugins', 'wbcom-demo-installer' ) ) }</a></li></ul></div>
			</div>
			<section class="wdi-done" aria-labelledby="wdi-done-h"><h2 id="wdi-done-h">${ ic( 'undo' ) }${ esc( __( 'Done exploring?', 'wbcom-demo-installer' ) ) }</h2><ul>
				${ done( 'finish-keep', __( 'Start my real site', 'wbcom-demo-installer' ), __( 'Removes the sample people, their content and the Try the demo page. Your own name and logo come back. The pages, menu, categories and settings become yours, and the demo is over.', 'wbcom-demo-installer' ), __( 'Recommended', 'wbcom-demo-installer' ) ) }
				${ done( 'finish-all', __( 'Remove everything', 'wbcom-demo-installer' ), __( 'Puts the site back as it was before the demo: your home page, menu and settings return.', 'wbcom-demo-installer' ) ) }
				${ done( 'finish-again', __( 'Try a different demo', 'wbcom-demo-installer' ), __( 'Removes everything, then takes you back to pick another demo.', 'wbcom-demo-installer' ) ) }
			</ul><p class="wdi-muted wdi-small">${ esc( __( 'You see what will be removed and confirm twice before anything changes.', 'wbcom-demo-installer' ) ) }</p><p class="wdi-small">${ filmLink( cfg.goLive, __( 'Take your demo site live', 'wbcom-demo-installer' ), sprintf( /* translators: %s: film length (m:ss). */ __( 'Watch how to take it live (%s)', 'wbcom-demo-installer' ), ( cfg.goLive || [] )[ 1 ] ) ) }</p></section>
			${ ( st.setup || [] ).length ? `<details class="wdi-details" open><summary>${ esc( __( 'Set it up for your site', 'wbcom-demo-installer' ) ) }</summary><ul>${ st.setup.flatMap( ( p ) => p.tips.map( ( t ) => `<li><b>${ esc( p.product ) }, ${ esc( t.label ) }:</b> ${ esc( t.tip ) }</li>` ) ).join( '' ) }</ul></details>` : '' }
			<details class="wdi-details"><summary>${ esc( __( 'What the demo added', 'wbcom-demo-installer' ) ) }</summary><ul>${ ledgerTiles() }</ul></details>
			${ ( st.notes || [] ).map( ( n ) => `<p class="wdi-muted wdi-small">${ esc( n ) }</p>` ).join( '' ) }
			${ ( st.reused || [] ).length ? `<p class="wdi-muted wdi-small">${ esc( sprintf( /* translators: %s: comma-separated page and menu names. */ __( 'Reused from an earlier demo, as they are: %s.', 'wbcom-demo-installer' ), st.reused.join( ', ' ) ) ) }</p>` : '' }
			${ errors.length ? '' : problems }`,
			`<div class="wdi-card__foot"><span class="wdi-spacer"></span><a class="wdi-btn wdi-btn--primary" href="${ esc( cfg.home ) }" target="_blank" rel="noopener">${ esc( __( 'Visit your site', 'wbcom-demo-installer' ) ) }${ ic( 'right' ) }</a></div>`
		);
	}

	function viewNoData() {
		return card(
			__( 'No demo data on this site', 'wbcom-demo-installer' ),
			__( 'The installer is not tracking any sample content or setup here. Your own users and content are never listed.', 'wbcom-demo-installer' ),
			`<p class="wdi-muted">${ esc( __( 'When you build a demo, this screen lets you remove all of it or choose what to remove, until you start your real site.', 'wbcom-demo-installer' ) ) }</p>`,
			`<div class="wdi-card__foot"><a class="wdi-link wdi-small" href="${ esc( cfg.back ) }">${ esc( cfg.backLabel ) }</a><span class="wdi-spacer"></span><button type="button" class="wdi-btn wdi-btn--primary" data-go="check">${ esc( __( 'Set up a demo', 'wbcom-demo-installer' ) ) }${ ic( 'right' ) }</button></div>`
		);
	}

	/* ---------- Ask the Assistant ---------- */

	// The AI's links, in text that is already escaped: only this site's own admin becomes a link; any other address stays text.
	function adminLinks( html ) {
		const base = esc( cfg.admin );
		const link = ( url, label ) => {
			const path = url.startsWith( base ) ? url.slice( base.length ) : ( url.match( /^\/(?:[\w-]+\/)*wp-admin\/(.*)$/ ) || [] )[ 1 ];
			return undefined === path ? '' : `<a class="wdi-link" href="${ base }${ path }">${ label || esc( __( 'Open the screen', 'wbcom-demo-installer' ) ) }</a>`;
		};
		return html
			.replace( /\[([^\]\n]+)\]\(([^()\s]+)\)/g, ( all, label, url ) => link( url, label ) || `${ label } (${ url })` )
			.replace( /\(([^()\s"<>]*wp-admin\/[^()\s"<>]*)\)/g, ( all, url ) => link( url ) ? `(${ link( url ) })` : all );
	}

	// The AI's answer as safe HTML: escaped first, then links to this site's admin, **bold**, numbered and bulleted lines.
	function prose( text ) {
		const lines = adminLinks( esc( text ) ).replace( /\*\*(.+?)\*\*/g, '<b>$1</b>' ).split( /\n/ );
		let html = '';
		let list = '';
		for ( const line of lines ) {
			const m = line.match( /^\s*(?:(\d+)\.|[-*])\s+(.*)$/ );
			const kind = m ? ( m[ 1 ] ? 'ol' : 'ul' ) : '';
			if ( list && kind !== list ) {
				html += `</${ list }>`;
				list = '';
			}
			if ( kind ) {
				html += ( list ? '' : `<${ kind }>` ) + `<li>${ m[ 2 ] }</li>`;
				list = kind;
			} else if ( line.trim() ) {
				html += `<p>${ line }</p>`;
			}
		}
		return html + ( list ? `</${ list }>` : '' );
	}

	// What a product answered, as name and value in plain words: every value is shown, never JSON.
	function flat( obj, pre = '' ) {
		const show = ( v ) => {
			if ( 'boolean' === typeof v ) {
				return v ? __( 'On', 'wbcom-demo-installer' ) : __( 'Off', 'wbcom-demo-installer' );
			}
			if ( null === v || '' === v || undefined === v || 'object' === typeof v ) { // Lists and objects with values are walked below.
				return Array.isArray( v ) && v.length ? v.map( show ).join( ', ' ) : __( '(empty)', 'wbcom-demo-installer' );
			}
			return String( v );
		};
		const deep = ( v ) => v && 'object' === typeof v && ( Array.isArray( v ) ? v.some( ( x ) => x && 'object' === typeof x ) : Object.keys( v ).length );
		return Object.entries( obj || {} ).flatMap( ( [ k, v ] ) => {
			if ( ! deep( v ) ) {
				return [ [ pre + k, show( v ) ] ];
			}
			// A changed setting: its name, old and new value (BuddyNext, Learnomy, MediaVerse name the parts differently).
			const from = [ 'old', 'previous', 'from' ].find( ( p ) => p in v );
			const to = [ 'new', 'to' ].find( ( p ) => p in v );
			const name = v.label || v.title || v.name || v.id || v.key || ( Array.isArray( obj ) ? Number( k ) + 1 : k );
			if ( from && to ) {
				return [ [ String( name ), deep( v[ from ] ) || deep( v[ to ] ) ? __( 'changed', 'wbcom-demo-installer' ) : sprintf( /* translators: 1: old value, 2: new value. */ __( '%1$s to %2$s', 'wbcom-demo-installer' ), show( v[ from ] ), show( v[ to ] ) ) ] ];
			}
			return flat( v, Array.isArray( v ) ? pre : ( /^\d+$/.test( k ) ? String( name ) : pre + k ) + ' › ' );
		} );
	}

	const pair = ( [ k, v ] ) => {
		const name = String( k ).replace( /_/g, ' ' ).replace( /^./, ( c ) => c.toUpperCase() );
		return `<li><span class="wdi-muted">${ esc( name ) }:</span> <b>${ /^https?:\/\/\S+$/.test( v ) ? `<a class="wdi-link" href="${ esc( v ) }" target="_blank" rel="noopener">${ esc( v ) }</a>` : esc( v ) }</b></li>`;
	};

	// Where a setting is, linked when it has its own screen, then its old and new value.
	function changeRows( changes ) {
		return changes.map( ( c ) => {
			const place = c.where || ( c.url ? __( 'Open the setting', 'wbcom-demo-installer' ) : '' );
			return `<li><b>${ esc( c.label ) }</b><br><span class="wdi-muted">${ esc( __( 'Old:', 'wbcom-demo-installer' ) ) }</span> ${ esc( c.old ) }<br><span class="wdi-muted">${ esc( __( 'New:', 'wbcom-demo-installer' ) ) }</span> ${ esc( c.new ) }${ place ? `<br><span class="wdi-small wdi-muted">${ c.url ? `<a class="wdi-link" href="${ esc( c.url ) }">${ esc( place ) }</a>` : esc( place ) }</span>` : '' }</li>`;
		} ).join( '' );
	}

	function askCard() {
		const ai = S.site.ai || {};
		if ( ! ai.available ) {
			// One quiet line, so the demo steps below stay first; Ask needs an AI service the owner connects in core.
			return `<div class="wdi-callout wdi-callout--info wdi-ask-off">${ SPARK }<span><b>${ esc( __( 'Ask the Assistant', 'wbcom-demo-installer' ) ) }</b> ${ esc( __( 'answers setup questions in your own words once an AI service (Anthropic, Google or OpenAI) is connected.', 'wbcom-demo-installer' ) ) }</span>${ ai.url ? `<a class="wdi-link" href="${ esc( ai.url ) }">${ esc( __( 'Connect one', 'wbcom-demo-installer' ) ) }</a>` : `<span class="wdi-muted">${ esc( __( 'Needs WordPress 7.0 or later.', 'wbcom-demo-installer' ) ) }</span>` }</div>`;
		}
		const A = S.ask;
		const tries = [ __( 'What is left to set up on my site?', 'wbcom-demo-installer' ), __( 'Who can create events, and how do I change it?', 'wbcom-demo-installer' ), __( 'Change the site colours to something calm', 'wbcom-demo-installer' ) ];
		const prop = ( p, t, i ) => {
			const key = `${ t }:${ i }`;
			const st = A.state[ key ] || '';
			// Once applied, what the product answered (its own names) takes the place of what was asked.
			const rows = A.out[ key ] || ( p.changes.length ? changeRows( p.changes ) : flat( p.shown || p.input ).map( pair ).join( '' ) );
			let foot;
			if ( 'done' === st ) {
				foot = `<span class="wdi-badge wdi-badge--success">${ ic( 'check' ) }${ esc( __( 'Applied', 'wbcom-demo-installer' ) ) }</span>`;
			} else if ( 'confirm' === st ) {
				foot = `<span class="wdi-small" role="status">${ esc( ( p.why ? p.why + ' ' : '' ) + __( 'Make this change now?', 'wbcom-demo-installer' ) ) }</span><span class="wdi-spacer"></span><button type="button" class="wdi-btn" data-go="apply-no" data-p="${ key }">${ esc( __( 'Cancel', 'wbcom-demo-installer' ) ) }</button><button type="button" class="wdi-btn wdi-btn--primary" data-go="apply-yes" data-p="${ key }">${ esc( __( 'Yes, apply', 'wbcom-demo-installer' ) ) }</button>`;
			} else if ( 'busy' === st ) {
				foot = `<span class="wdi-small" aria-busy="true"><span class="wdi-spin" aria-hidden="true"></span> ${ esc( __( 'Applying…', 'wbcom-demo-installer' ) ) }</span>`;
			} else {
				foot = `<span class="wdi-spacer"></span><button type="button" class="wdi-btn wdi-btn--primary" data-go="apply" data-p="${ key }">${ esc( __( 'Apply', 'wbcom-demo-installer' ) ) }</button>`;
			}
			return `<div class="wdi-ask__prop"><div class="wdi-ask__prop-head"><b>${ esc( p.label ) }</b>${ 'done' === st ? '' : `<span class="wdi-badge wdi-badge--warning">${ esc( __( 'Needs your confirmation', 'wbcom-demo-installer' ) ) }</span>` }</div>${ rows ? `<ul class="wdi-ask__vals">${ rows }</ul>` : '' }<div class="wdi-ask__prop-foot">${ foot }</div></div>`;
		};
		const turns = A.turns.map( ( t, ti ) => `<div class="wdi-ask__turn"><p class="wdi-ask__q">${ esc( t.q ) }</p><div class="wdi-ask__a">${ prose( t.a ) }</div>${ t.changed.map( ( c ) => `<div class="wdi-ask__prop"><div class="wdi-ask__prop-head"><span class="wdi-badge wdi-badge--success">${ ic( 'check' ) }${ esc( __( 'Changed', 'wbcom-demo-installer' ) ) }</span></div><ul class="wdi-ask__vals">${ changeRows( c.changes ) }</ul></div>` ).join( '' ) }${ t.proposals.length ? `<div class="wdi-ask__props">${ t.proposals.some( ( p, i ) => 'done' !== A.state[ `${ ti }:${ i }` ] ) ? `<p class="wdi-small wdi-muted">${ esc( __( 'Not changed yet: read it, then apply it.', 'wbcom-demo-installer' ) ) }</p>` : '' }${ t.proposals.map( ( p, i ) => prop( p, ti, i ) ).join( '' ) }</div>` : '' }${ t.read.length ? `<p class="wdi-small wdi-muted">${ esc( sprintf( /* translators: %s: list of things the assistant looked up. */ __( 'Looked up: %s', 'wbcom-demo-installer' ), t.read.join( ', ' ) ) ) }</p>` : '' }</div>` ).join( '' );
		return `<section class="wdi-card wdi-ask"><div class="wdi-card__head"><h1>${ SPARK }${ esc( __( 'Ask the Assistant', 'wbcom-demo-installer' ) ) }</h1><p>${ esc( __( 'Ask what is left to set up, how something works, or to change a setting. It reads each product\'s own settings to answer. A display setting, such as items per page or a color, is changed at once; every other change waits for you to confirm it.', 'wbcom-demo-installer' ) ) }</p></div><div class="wdi-card__body">
			${ turns ? `<div class="wdi-ask__turns" aria-live="polite">${ turns }</div>` : '' }
			<label for="wdi-ask" class="screen-reader-text">${ esc( __( 'Your question', 'wbcom-demo-installer' ) ) }</label>
			<textarea id="wdi-ask" class="wdi-ai__text" rows="3" maxlength="1000" placeholder="${ esc( A.turns.length ? __( 'Ask a follow-up…', 'wbcom-demo-installer' ) : __( 'For example: what do I still need to set up before members join?', 'wbcom-demo-installer' ) ) }">${ esc( A.text ) }</textarea>
			${ A.turns.length ? '' : `<div class="wdi-ai__tries"><span class="wdi-muted wdi-small">${ esc( __( 'Try:', 'wbcom-demo-installer' ) ) }</span>${ tries.map( ( t ) => `<button type="button" class="wdi-chip" data-ask-try>${ esc( t ) }</button>` ).join( '' ) }</div>` }
			<div class="wdi-ai__foot"><span class="wdi-muted wdi-small">${ esc( sprintf( /* translators: %s: AI connector names, e.g. "Anthropic". */ __( 'Your question and the product settings it needs are sent through %s.', 'wbcom-demo-installer' ), ( ai.connectors || [] ).join( ', ' ) ) ) }</span>${ A.turns.length ? `<button type="button" class="wdi-link wdi-small" data-go="ask-clear">${ esc( __( 'New conversation', 'wbcom-demo-installer' ) ) }</button>` : '' }<button type="button" class="wdi-btn wdi-btn--primary" data-go="ask" ${ A.busy ? 'disabled' : '' }>${ A.busy ? `<span class="wdi-spin" aria-hidden="true"></span>${ esc( __( 'Looking into it…', 'wbcom-demo-installer' ) ) }` : SPARK + esc( __( 'Ask', 'wbcom-demo-installer' ) ) }</button></div>
		</div></section>`;
	}

	/* ---------- Set up products and Settings ---------- */

	async function openSetup() {
		S.setup = null;
		go( 'setup' );
		try {
			S.setup = await api( '/setup' );
		} catch ( err ) {
			S.setup = [];
			S.error = err.message;
		}
		if ( 'setup' === S.view ) {
			render();
		}
	}

	function viewSetup() {
		const all = S.setup;
		const left = ( p ) => p.steps.filter( ( s ) => ! s.done && ! s.optional ).length + p.tips.filter( ( t ) => ! t.done ).length;
		const filters = [ [ 'all', __( 'All', 'wbcom-demo-installer' ) ], [ 'todo', __( 'Needs setup', 'wbcom-demo-installer' ) ], [ 'done', __( 'Done', 'wbcom-demo-installer' ) ] ];
		const want = S.setupFilter || 'all';
		const shown = ( all || [] ).filter( ( p ) => 'all' === want || ( 'done' === want ) === ! left( p ) );
		const step = ( s ) => `<li class="wdi-setup__step ${ s.done ? 'is-done' : '' }">${ ic( s.done ? 'check' : 'clock' ) }<span><span><b>${ esc( s.label ) }</b>${ s.optional ? ` <span class="wdi-badge">${ esc( __( 'Optional', 'wbcom-demo-installer' ) ) }</span>` : '' }</span>${ ! s.done && s.missing ? `<span class="wdi-muted wdi-small">${ esc( s.missing ) }</span>` : '' }${ ! s.done && s.where ? `<span class="wdi-muted wdi-small">${ esc( sprintf( /* translators: %s: where in the admin, e.g. "Learnomy > Setup". */ __( 'Where: %s', 'wbcom-demo-installer' ), s.where ) ) }</span>` : '' }</span>${ ! s.done && s.url ? `<a class="wdi-btn wdi-btn--sm" href="${ esc( s.url ) }">${ esc( __( 'Open', 'wbcom-demo-installer' ) ) }</a>` : '' }</li>`;
		const tip = ( t ) => `<li><label class="wdi-setup__tip"><input type="checkbox" data-tip="${ esc( t.product ) }:${ t.index }" ${ t.done ? 'checked' : '' }><span><b>${ esc( t.label ) }:</b> ${ esc( t.tip ) }</span></label></li>`;
		const product = ( p ) => {
			const req = p.steps.filter( ( s ) => ! s.optional );
			const done = req.filter( ( s ) => s.done ).length;
			const n = left( p );
			return `<section class="wdi-setup__p" aria-label="${ esc( p.name ) }">
				<div class="wdi-setup__head"><h2>${ esc( p.name ) }</h2>${ n ? `<span class="wdi-badge wdi-badge--warning">${ esc( sprintf( /* translators: %d: number of things left to do. */ _n( '%d to do', '%d to do', n, 'wbcom-demo-installer' ), n ) ) }</span>` : `<span class="wdi-badge wdi-badge--success">${ esc( __( 'Done', 'wbcom-demo-installer' ) ) }</span>` }</div>
				${ req.length ? `<div class="wdi-setup__bar" role="img" aria-label="${ esc( sprintf( /* translators: 1: steps done, 2: steps in all. */ __( '%1$d of %2$d steps done', 'wbcom-demo-installer' ), done, req.length ) ) }"><span style="width:${ Math.round( 100 * done / req.length ) }%"></span></div>` : '' }
				${ p.steps.length ? `<ul class="wdi-setup__steps">${ p.steps.map( step ).join( '' ) }</ul>` : '' }
				${ p.tips.length ? `<div class="wdi-setup__tips"><span class="wdi-badge wdi-badge--accent">${ esc( __( 'From your AI plan', 'wbcom-demo-installer' ) ) }</span><ul>${ p.tips.map( tip ).join( '' ) }</ul></div>` : '' }
			</section>`;
		};
		let body;
		if ( null === all ) {
			body = `<p class="wdi-muted" aria-busy="true"><span class="wdi-spin" aria-hidden="true"></span> ${ esc( __( 'Asking each product how far its setup is…', 'wbcom-demo-installer' ) ) }</p>`;
		} else if ( ! all.length ) {
			body = `<p class="wdi-muted">${ esc( __( 'None of the active products reports its setup steps yet. Each product\'s own settings are in its menu.', 'wbcom-demo-installer' ) ) }</p>`;
		} else {
			body = `<div class="wdi-setup__filter" role="group" aria-label="${ esc( __( 'Show', 'wbcom-demo-installer' ) ) }">${ filters.map( ( [ id, l ] ) => `<button type="button" class="wdi-btn wdi-btn--sm" data-go="setup-filter" data-f="${ id }" aria-pressed="${ want === id }">${ esc( l ) }</button>` ).join( '' ) }</div>
				${ shown.length ? shown.map( product ).join( '' ) : `<p class="wdi-muted">${ esc( __( 'Nothing here.', 'wbcom-demo-installer' ) ) }</p>` }`;
		}
		return card(
			__( 'Set up products', 'wbcom-demo-installer' ),
			__( 'Each product\'s own setup steps, read from the product itself. None of them needs a demo or AI. When you build from an AI idea, its tips for your kind of site sit beside the product they belong to.', 'wbcom-demo-installer' ),
			body
		);
	}

	function viewSettings() {
		const ai = S.site.ai || {};
		const src = S.site.photos || [];
		const pix = src.find( ( p ) => 'pixabay' === p.id ) || {};
		const def = S.site.photo_def || '';
		// One card per settings section, as in the Wbcom Essential panel: title, help line and status in the head.
		const sect = ( title, lede, badge, body ) => `<section class="wdi-card"><div class="wdi-card__head wdi-card__head--row"><div><h2>${ esc( title ) }</h2><p>${ esc( lede ) }</p></div>${ badge }</div><div class="wdi-card__body">${ body }</div></section>`;
		return sect(
			__( 'AI service', 'wbcom-demo-installer' ),
			__( 'The assistant uses the AI service you connect in WordPress: Anthropic, Google or OpenAI. Your key stays there; the assistant never stores or shows it.', 'wbcom-demo-installer' ),
			ai.available ? `<span class="wdi-badge wdi-badge--success">${ esc( sprintf( /* translators: %s: AI connector names. */ __( '%s connected', 'wbcom-demo-installer' ), ( ai.connectors || [] ).join( ', ' ) ) ) }</span>` : `<span class="wdi-badge">${ esc( __( 'Not connected', 'wbcom-demo-installer' ) ) }</span>`,
			`<p class="wdi-muted">${ esc( __( 'With no service connected, demos and every setup step still work; only the AI ideas, tips and Ask the Assistant need one.', 'wbcom-demo-installer' ) ) }</p>
			${ ai.url ? `<a class="wdi-btn" href="${ esc( ai.url ) }">${ esc( __( 'Open Settings > Connectors', 'wbcom-demo-installer' ) ) }</a>` : `<p class="wdi-muted wdi-small">${ esc( __( 'Connectors need WordPress 7.0 or later.', 'wbcom-demo-installer' ) ) }</p>` }`
		) + sect(
			__( 'Photos for AI-planned sites', 'wbcom-demo-installer' ),
			__( 'The choice Review starts with. You can still change it there for each build.', 'wbcom-demo-installer' ),
			'',
			`<fieldset class="wdi-choice-list"><legend class="screen-reader-text">${ esc( __( 'Photo source', 'wbcom-demo-installer' ) ) }</legend>
				${ src.map( ( p ) => `<label class="wdi-choice-row"><input type="radio" name="photo-default" value="${ esc( p.id ) }" ${ def === p.id ? 'checked' : '' } ${ p.ready ? '' : 'disabled' }><span><b>${ esc( p.label ) }</b><span class="wdi-muted wdi-small">${ esc( p.about ) }</span></span></label>` ).join( '' ) }
			</fieldset>
			${ pix.id && pix.ready ? `<div class="wdi-photos__key"><span class="wdi-badge wdi-badge--success">${ esc( __( 'Pixabay key saved', 'wbcom-demo-installer' ) ) }</span><button type="button" class="wdi-btn wdi-btn--danger-ghost" data-go="photo-key-remove">${ esc( __( 'Remove key', 'wbcom-demo-installer' ) ) }</button></div>` : '' }
			${ pix.id && ! pix.ready ? keyField( pix ) : '' }`
		);
	}

	/* ---------- Finish ---------- */

	function viewFinish() {
		const p = S.preview;
		const list = ( rows ) => rows.length ? rows.map( ( r ) => `<li><span>${ esc( r.product + ': ' + r.label ) }</span><b class="wdi-num">${ fmt( r.count ) }</b></li>` ).join( '' ) : `<li class="wdi-muted">${ esc( __( 'Nothing', 'wbcom-demo-installer' ) ) }</li>`;
		const yours = p ? Object.entries( p.yours || {} ) : []; // Used by the owner or a member, so it stays.
		const all = p ? p.remove.concat( p.keep ).filter( ( r ) => 'people:user' !== r.key ) : [];
		const custom = 'custom' === S.mode && p ? `<div class="wdi-table-wrap"><table class="wdi-table"><thead><tr><th>${ esc( __( 'Product', 'wbcom-demo-installer' ) ) }</th><th>${ esc( __( 'Remove', 'wbcom-demo-installer' ) ) }</th></tr></thead><tbody>${ Object.entries( all.reduce( ( g, r ) => ( ( g[ r.product ] = g[ r.product ] || [] ).push( r ), g ), {} ) ).map( ( [ prod, rows ] ) => `<tr><td>${ esc( prod ) }</td><td>${ rows.map( ( r ) => `<label class="wdi-ck"><input type="checkbox" data-custom="${ esc( r.key ) }" ${ S.custom[ r.key ] ? 'checked' : '' }> <span class="wdi-num">${ fmt( r.count ) }</span> ${ esc( r.label ) } ${ 'setup' === r.kind ? `<span class="wdi-badge">${ esc( __( 'setup', 'wbcom-demo-installer' ) ) }</span>` : '' }</label>` ).join( '' ) }</td></tr>` ).join( '' ) }</tbody></table></div>` : '';
		return stepper( FINISH, 0 ) + card(
			__( 'What should stay?', 'wbcom-demo-installer' ),
			staysText(),
			`<div class="wdi-choices" role="radiogroup">
				<label class="wdi-choice"><input type="radio" name="mode" value="keep" ${ 'keep' === S.mode ? 'checked' : '' }><span class="wdi-choice__ic">${ ic( 'shield' ) }</span><span><b>${ esc( __( 'Start my real site', 'wbcom-demo-installer' ) ) }</b><span class="wdi-muted">${ esc( __( 'Removes the sample people, everything they made and the Try the demo page. Settings, pages, menus and categories become yours, and the demo can no longer be removed; the home page sections fill as you add your own.', 'wbcom-demo-installer' ) ) }</span> <span class="wdi-badge wdi-badge--accent">${ esc( __( 'Recommended', 'wbcom-demo-installer' ) ) }</span></span></label>
				<label class="wdi-choice"><input type="radio" name="mode" value="custom" ${ 'custom' === S.mode ? 'checked' : '' }><span class="wdi-choice__ic">${ ic( 'check' ) }</span><span><b>${ esc( __( 'Let me choose', 'wbcom-demo-installer' ) ) }</b><span class="wdi-muted">${ esc( __( 'Pick per product what goes and what stays.', 'wbcom-demo-installer' ) ) }</span></span></label>
				<label class="wdi-choice"><input type="radio" name="mode" value="all" ${ 'all' === S.mode ? 'checked' : '' }><span class="wdi-choice__ic">${ ic( 'undo' ) }</span><span><b>${ esc( __( 'Remove everything', 'wbcom-demo-installer' ) ) }</b><span class="wdi-muted">${ esc( __( 'Removes all the demo added, its categories, pages and setup too, and puts back your previous home page, menu and logo.', 'wbcom-demo-installer' ) ) }</span></span></label>
			</div>${ custom }
			${ p && ! p.people ? `<div class="wdi-callout wdi-callout--info">${ ic( 'users' ) }<div>${ esc( __( 'Some sample content stays, so the sample people who made it stay too.', 'wbcom-demo-installer' ) ) }</div></div>` : '' }
			${ endsCallout( p ) }
			${ p ? `<div class="wdi-split"><div class="wdi-split__col"><h2>${ ic( 'trash' ) }${ esc( __( 'Will remove', 'wbcom-demo-installer' ) ) }</h2><ul>${ list( p.remove ) }</ul></div><div class="wdi-split__col"><h2>${ ic( 'shield' ) }${ esc( __( 'Will keep', 'wbcom-demo-installer' ) ) }</h2><ul>${ p.keep.length || ! yours.length ? list( p.keep ) : '' }${ yours.map( ( [ product, names ] ) => `<li><span>${ esc( product + ': ' + names.join( ', ' ) ) }</span><b class="wdi-num">${ fmt( names.length ) }</b></li>` ).join( '' ) }</ul></div></div>` : `<p class="wdi-muted">${ esc( __( 'Counting…', 'wbcom-demo-installer' ) ) }</p>` }`,
			`<div class="wdi-card__foot"><a class="wdi-link wdi-small" href="${ esc( location.pathname + '?page=wbcom-demo' ) }">${ esc( __( 'Cancel', 'wbcom-demo-installer' ) ) }</a><span class="wdi-spacer"></span><button type="button" class="wdi-btn wdi-btn--primary" data-go="confirm" ${ p && ( 'custom' !== S.mode || p.remove.length ) ? '' : 'disabled' }>${ esc( __( 'Continue', 'wbcom-demo-installer' ) ) }${ ic( 'right' ) }</button></div>`
		);
	}

	// The promise both removal screens make.
	const staysText = () => __( 'What you and your members made stays: posts, pages, accounts and uploads. So does a sample space, forum, event, page or menu one of you added to. Comments, replies, enrollments and orders on sample items go with them.', 'wbcom-demo-installer' );

	// Start my real site says this on its own card; a choice that leaves no sample content ends the demo too.
	const endsCallout = ( p ) => p && p.ends && p.remove.length && 'custom' === S.mode ? `<div class="wdi-callout wdi-callout--warning">${ ic( 'alert' ) }<div>${ esc( __( 'No sample content stays, so this ends the demo. The settings, pages, menus and categories you keep become yours, and the demo can no longer be removed.', 'wbcom-demo-installer' ) ) }</div></div>` : '';

	// What the two confirmations delete, in the same words and number.
	const removeCount = () => S.preview.remove.reduce( ( a, r ) => a + r.count, 0 );
	const removeLabel = () => sprintf( /* translators: %s: number of items. */ _n( 'Remove %s item', 'Remove %s items', removeCount(), 'wbcom-demo-installer' ), fmt( removeCount() ) );

	// The second confirmation: a permanent bulk delete is never one click. Cancel has the focus.
	function askFinish() {
		const dlg = document.createElement( 'dialog' );
		dlg.className = 'wdi-film wdi-sure';
		dlg.setAttribute( 'aria-labelledby', 'wdi-sure-h' );
		dlg.innerHTML = `<h2 class="wdi-film__title" id="wdi-sure-h">${ esc( __( 'Remove for good?', 'wbcom-demo-installer' ) ) }</h2><p>${ esc( sprintf( /* translators: %s: number of items. */ _n( '%s demo item will be deleted. This cannot be undone.', '%s demo items will be deleted. This cannot be undone.', removeCount(), 'wbcom-demo-installer' ), fmt( removeCount() ) ) ) } ${ 'keep' === S.mode || S.preview.ends ? esc( __( 'What stays becomes yours.', 'wbcom-demo-installer' ) ) : '' }</p><div class="wdi-sure__foot"><button type="button" class="wdi-btn" data-sure="no" autofocus>${ esc( __( 'Cancel', 'wbcom-demo-installer' ) ) }</button><button type="button" class="wdi-btn wdi-btn--danger" data-sure="yes">${ esc( removeLabel() ) }</button></div>`;
		dlg.addEventListener( 'click', ( e ) => {
			const sure = e.target.closest( '[data-sure]' );
			if ( sure ) {
				dlg.close( sure.dataset.sure );
			}
		} );
		dlg.addEventListener( 'close', () => {
			dlg.remove();
			if ( 'yes' === dlg.returnValue ) {
				runFinish();
			} else {
				app.querySelector( '[data-go="ask-finish"]' )?.focus();
			}
		} );
		document.body.appendChild( dlg );
		dlg.showModal();
	}

	async function runFinish() {
		try {
			S.status = await api( '/finish', { mode: S.mode, custom: S.custom } );
			S.view = 'finishing';
			render();
			loop( [ 'finishing' ] );
		} catch ( err ) {
			S.error = err.message;
			render();
		}
	}

	function viewConfirm() {
		const p = S.preview;
		const n = removeCount();
		const stays = p.keep.map( ( r ) => r.product + ' ' + r.label ).concat( Object.entries( p.yours || {} ).map( ( [ product, names ] ) => product + ' ' + names.join( ', ' ) ) );
		const waiting = p.remove.filter( ( r ) => ! r.available );
		return stepper( FINISH, 1 ) + card(
			sprintf( /* translators: placeholders are counts, product names or theme names. */ _n( 'Remove %s demo item?', 'Remove %s demo items?', n, 'wbcom-demo-installer' ), fmt( n ) ),
			__( 'This cannot be undone.', 'wbcom-demo-installer' ),
			// The acknowledgement first: on a long list it stayed below the fold while Finish sat greyed out.
			`<label class="wdi-ack"><input type="checkbox" id="wdi-ack" ${ S.ack ? 'checked' : '' }><span>${ esc( __( 'I understand these items are deleted permanently.', 'wbcom-demo-installer' ) ) }</span></label>
			<div class="wdi-table-wrap"><table class="wdi-table"><tbody>${ p.remove.map( ( r ) => `<tr><td>${ esc( r.product ) }</td><td>${ esc( r.label ) }</td><td class="wdi-num">${ fmt( r.count ) }</td></tr>` ).join( '' ) }</tbody></table></div>
			<div class="wdi-callout wdi-callout--info">${ ic( 'shield' ) }<div>${ esc( staysText() ) }</div></div>
			${ endsCallout( p ) }
			${ stays.length ? `<p class="wdi-muted wdi-small">${ esc( sprintf( /* translators: %s: comma-separated list of what is kept. */ __( 'Stays: %s.', 'wbcom-demo-installer' ), stays.join( ', ' ) ) ) }</p>` : '' }
			${ p.restore ? `<div class="wdi-callout wdi-callout--info">${ ic( 'undo' ) }<div>${ esc( __( 'Your previous home page, menu and logo will be put back. If you changed them after the build, your changes are kept.', 'wbcom-demo-installer' ) ) }</div></div>` : '' }
			${ waiting.length ? `<div class="wdi-callout wdi-callout--warning">${ ic( 'alert' ) }<div>${ esc( sprintf( /* translators: placeholders are counts, product names or theme names. */ __( '%s is not active, so its sample content waits until you activate it again. Everything else is removed now.', 'wbcom-demo-installer' ), [ ...new Set( waiting.map( ( r ) => r.product ) ) ].join( ', ' ) ) ) }</div></div>` : '' }
`,
			foot( 'finish', 'ask-finish', { danger: true, disabled: ! S.ack, label: removeLabel() } )
		);
	}

	function viewReport() {
		const r = ( S.status && S.status.report ) || {};
		const kept = ( r.kept_sample || 0 ) + ( r.kept_setup || 0 );
		const clean = ! r.left && ! r.failed && ! ( r.issues || [] ).length;
		const live = clean && 'all' !== r.mode && ! r.kept_sample; // Start my real site: what stays is the owner's.
		const empty = clean && ( live || ! kept );
		const yours = Object.entries( r.yours || {} );
		const ok = ( n ) => n ? `<span class="wdi-badge wdi-badge--warning">${ fmt( n ) }</span>` : `<span class="wdi-badge wdi-badge--success">${ ic( 'check' ) }0</span>`;
		const keptText = [ r.kept_sample ? sprintf( /* translators: %s: number. */ _n( '%s sample item', '%s sample items', r.kept_sample, 'wbcom-demo-installer' ), fmt( r.kept_sample ) ) : '', r.kept_setup ? sprintf( /* translators: %s: number. */ _n( '%s setup item', '%s setup items', r.kept_setup, 'wbcom-demo-installer' ), fmt( r.kept_setup ) ) : '' ].filter( Boolean ).join( ', ' );
		return stepper( FINISH, 2 ) + card(
			empty ? __( 'Your site is ready for real members', 'wbcom-demo-installer' ) : ( clean ? __( 'Done: everything you chose was removed', 'wbcom-demo-installer' ) : __( 'Almost done', 'wbcom-demo-installer' ) ),
			empty ? ( live && kept ? sprintf( /* translators: %s: number of items. */ _n( 'The sample people and their content are gone. %s page, menu, category or setting from the demo is yours now.', 'The sample people and their content are gone. %s pages, menus, categories and settings from the demo are yours now.', kept, 'wbcom-demo-installer' ), fmt( kept ) ) : yours.length ? __( 'The rest of the demo is gone.', 'wbcom-demo-installer' ) : __( 'We checked: no sample content was left behind.', 'wbcom-demo-installer' ) ) : __( 'Here is what is still on the site from the demo.', 'wbcom-demo-installer' ),
			`<ul class="wdi-checks">
				<li><span class="wdi-checks__ic">${ ic( 'trash' ) }</span><div>${ esc( __( 'Items removed', 'wbcom-demo-installer' ) ) }</div><span class="wdi-badge wdi-badge--success wdi-num">${ fmt( r.removed || 0 ) }</span></li>
				${ kept && ! live ? `<li><span class="wdi-checks__ic">${ ic( 'shield' ) }</span><div>${ esc( __( 'Kept by your choice', 'wbcom-demo-installer' ) ) }<small>${ esc( keptText ) }</small></div><span class="wdi-badge wdi-badge--info wdi-num">${ fmt( kept ) }</span></li>` : '' }
				<li><span class="wdi-checks__ic">${ ic( 'users' ) }</span><div>${ esc( __( 'Sample people left', 'wbcom-demo-installer' ) ) }${ r.people_left && kept ? `<small>${ esc( __( 'They stay while content they made is kept.', 'wbcom-demo-installer' ) ) }</small>` : '' }</div>${ kept && r.people_left ? `<span class="wdi-badge wdi-badge--info wdi-num">${ fmt( r.people_left ) }</span>` : ok( r.people_left || 0 ) }</li>
				<li><span class="wdi-checks__ic">${ ic( 'alert' ) }</span><div>${ esc( __( 'Chosen items not removed yet', 'wbcom-demo-installer' ) ) }</div>${ ok( r.left || 0 ) }</li>
			</ul>
			${ waitingCallout( r ) }
			${ yours.length ? `<div class="wdi-callout wdi-callout--info">${ ic( 'shield' ) }<div><b>${ esc( __( 'Kept, because you or your members use it now', 'wbcom-demo-installer' ) ) }</b><br>${ yours.map( ( [ product, names ] ) => esc( `${ product }: ${ names.join( ', ' ) }` ) ).join( '<br>' ) }</div></div>` : '' }
			${ ( r.kept_options || [] ).length ? `<div class="wdi-callout wdi-callout--info">${ ic( 'palette' ) }<div>${ esc( __( 'You changed your home page, menu or logo after the build, so we kept your version.', 'wbcom-demo-installer' ) ) }</div></div>` : '' }
			${ ( r.issues || [] ).map( ( i ) => `<div class="wdi-callout wdi-callout--warning">${ ic( 'alert' ) }<div>${ esc( i ) }</div></div>` ).join( '' ) }
			${ ( r.leftovers || [] ).length ? `<details class="wdi-details"><summary>${ esc( __( 'Records the products keep on purpose', 'wbcom-demo-installer' ) ) }</summary><p class="wdi-muted wdi-small">${ ( r.leftovers || [] ).map( esc ).join( ' ' ) } ${ esc( __( 'They are not sample content and are not shown on the site.', 'wbcom-demo-installer' ) ) }</p></details>` : '' }
			<div class="wdi-tiles"><div class="wdi-tile"><h2>${ ic( 'users' ) }${ esc( __( 'Next', 'wbcom-demo-installer' ) ) }</h2><ul><li><a class="wdi-link" href="${ esc( cfg.users ) }">${ esc( __( 'Invite your first members', 'wbcom-demo-installer' ) ) }</a></li><li><a class="wdi-link" href="${ esc( cfg.home ) }">${ esc( __( 'Visit your site', 'wbcom-demo-installer' ) ) }</a></li></ul></div></div>`,
			`<div class="wdi-card__foot">${ ! live && ( kept || r.left ) ? `<button type="button" class="wdi-btn" data-go="finish">${ esc( __( 'Remove more', 'wbcom-demo-installer' ) ) }</button>` : '' }${ empty && ! live && ! S.again ? `<button type="button" class="wdi-btn" data-go="again">${ esc( __( 'Try a different demo', 'wbcom-demo-installer' ) ) }</button>` : '' }<span class="wdi-spacer"></span>${ empty && S.again ? `<a class="wdi-link wdi-small" href="${ esc( cfg.back ) }">${ esc( cfg.backLabel ) }</a><button type="button" class="wdi-btn wdi-btn--primary" data-go="again">${ esc( __( 'Pick another demo', 'wbcom-demo-installer' ) ) }${ ic( 'right' ) }</button>` : `<a class="wdi-btn wdi-btn--primary" href="${ esc( cfg.back ) }">${ esc( cfg.backLabel ) }</a>` }</div>`
		);
	}

	/* ---------- Render + flow ---------- */

	function render() {
		const views = {
			check: viewCheck,
			start: viewStart,
			products: viewProducts,
			look: viewLook,
			review: viewReview,
			building: () => progressCard( __( 'Set up your site', 'wbcom-demo-installer' ), SETUP, 5, __( 'Building your demo', 'wbcom-demo-installer' ) ),
			ready: viewReady,
			finish: viewFinish,
			confirm: viewConfirm,
			finishing: () => progressCard( __( 'Removing demo items', 'wbcom-demo-installer' ), FINISH, 2, __( 'Removing sample content', 'wbcom-demo-installer' ) ),
			report: viewReport,
			nodata: viewNoData,
			ideas: viewIdeas,
			questions: viewQuestions,
			setup: viewSetup,
			settings: viewSettings,
		};
		const focusKey = document.activeElement && ( document.activeElement.dataset.prod || document.activeElement.dataset.custom || ( document.activeElement.name && document.activeElement.name + ':' + document.activeElement.value ) );
		// The Assistant's sections; hidden while a build or removal runs, so it is never left half way.
		const sec = { setup: 'setup', settings: 'settings', finish: 'data', confirm: 'data', report: 'data', nodata: 'data' }[ S.view ] || 'home';
		const busy = [ 'building', 'finishing' ].includes( S.view );
		const nav = busy ? '' : `<nav class="wdi-sec" aria-label="${ esc( __( 'Assistant', 'wbcom-demo-installer' ) ) }">${ [ [ 'home', 'home', __( 'Home', 'wbcom-demo-installer' ) ], [ 'setup', 'check', __( 'Set up products', 'wbcom-demo-installer' ) ], [ 'data', 'trash', __( 'Demo data', 'wbcom-demo-installer' ) ], [ 'settings', 'gear', __( 'Settings', 'wbcom-demo-installer' ) ] ].map( ( [ id, icon, label ] ) => `<button type="button" class="wdi-sec__a" data-go="sec-${ id }" ${ sec === id ? 'aria-current="page"' : '' }>${ ic( icon ) }${ esc( label ) }</button>` ).join( '' ) }</nav>`;
		app.classList.toggle( 'has-sec', ! busy );
		app.innerHTML = nav + '<div class="wdi-main">' + ( S.error && ! errorHere() ? `<div class="wdi-callout wdi-callout--danger wdi-error" role="alert">${ ic( 'alert' ) }<div>${ esc( S.error ) }${ S.stalled ? ` <button type="button" class="wdi-btn" data-go="retry">${ esc( __( 'Try again', 'wbcom-demo-installer' ) ) }</button>` : '' }</div></div>` : '' ) + ( [ 'start', 'ready' ].includes( S.view ) && ! describing() ? askCard() : '' ) + ( views[ S.view ] || viewCheck )() + '</div>';
		// On a phone the sections are one scrolling row: bring the open one into view.
		const row = app.querySelector( '.wdi-sec' );
		if ( row && row.scrollWidth > row.clientWidth ) {
			row.querySelector( '[aria-current]' )?.scrollIntoView( { block: 'nearest', inline: 'center' } );
		}
		if ( focusKey ) {
			const el = app.querySelector( `[data-prod="${ focusKey }"], [data-custom="${ focusKey }"]` ) || ( focusKey.includes( ':' ) && app.querySelector( `input[name="${ focusKey.split( ':' )[ 0 ] }"][value="${ focusKey.split( ':' )[ 1 ] }"]` ) );
			if ( el ) {
				el.focus();
			}
		}
	}

	function go( view ) {
		S.error = '';
		S.view = view;
		// A reload on a setup step comes back to it with the same choices (this tab only).
		if ( [ 'start', 'products', 'look', 'review' ].includes( view ) ) {
			// The picked AI idea comes back too: without it a reload on Review would build without the plan.
			store( 'wdi-flow', JSON.stringify( { view, recipe: S.recipe, include: [ ...S.include ], look: S.look, style: S.style, demo: S.demo, focus: S.focus || '', brief: S.brief, name: S.name, tagline: S.tagline, photos: S.photos } ) );
		} else if ( [ 'check', 'building', 'ready', 'report' ].includes( view ) ) {
			store( 'wdi-flow', null );
		}
		render();
		const h = app.querySelector( 'h1' );
		if ( h ) {
			h.setAttribute( 'tabindex', '-1' );
			h.focus( { preventScroll: false } );
		}
	}

	const wait = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

	// A failed request usually means the server stopped inside a step. Progress is saved and the engine skips a
	// step that keeps stopping the server, so the wizard retries a few times, then offers Try again.
	function stalled( e ) {
		S.stalled = true;
		S.error = __( 'The server stopped answering. Your progress is saved: click Try again to continue where it stopped.', 'wbcom-demo-installer' ) + ( e && e.message ? ' (' + e.message + ')' : '' );
		render();
	}

	async function loop( until ) {
		if ( S.running ) {
			return;
		}
		S.running = true;
		S.stalled = false;
		let fails = 0;
		try {
			for ( let guard = 0; guard < 5000; guard++ ) {
				try {
					S.status = await api( '/step', {} );
					fails = 0;
					S.error = '';
				} catch ( e ) {
					if ( ++fails > 3 ) {
						stalled( e );
						return;
					}
					await wait( 2000 * fails );
					continue;
				}
				render();
				if ( ! until.includes( S.status.status ) ) {
					break;
				}
				if ( S.status.busy ) {
					await wait( 1500 );
				}
			}
		} finally {
			S.running = false;
		}
		try {
			await refresh();
		} catch ( e ) {
			stalled( e );
		}
	}

	async function refresh() {
		const res = await api( '/site' );
		S.site = res.site;
		S.photos = S.photos || S.site.photo_def || ''; // The owner's default from Settings.
		S.status = res.status;
		route();
	}

	function route() {
		const st = S.status.status;
		const want = cfg.demo; // A theme's link on one demo: read once, whatever state the site is in.
		cfg.demo = '';
		if ( [ 'setup', 'settings' ].includes( cfg.view ) && ! [ 'building', 'finishing' ].includes( st ) ) {
			const v = cfg.view;
			cfg.view = '';
			'setup' === v ? openSetup() : go( 'settings' );
			return;
		}
		if ( 'building' === st ) {
			S.view = 'building';
			render();
			loop( [ 'building' ] );
		} else if ( 'finishing' === st ) {
			S.view = 'finishing';
			render();
			loop( [ 'finishing' ] );
		} else if ( 'built' === st ) {
			if ( 'finishing' === S.view && S.status.report && S.status.report.finished_at ) {
				go( 'report' );
			} else if ( [ 'finish', 'data' ].includes( cfg.view ) || [ 'finish', 'confirm' ].includes( S.view ) ) {
				cfg.view = '';
				openFinish();
			} else {
				go( 'ready' );
			}
		} else if ( 'finishing' === S.view || 'report' === S.view ) {
			go( 'report' );
		} else {
			if ( ! S.recipe ) {
				S.recipe = S.site.recipes.community ? 'community' : ( S.site.recipes.everything ? 'everything' : Object.keys( S.site.recipes )[ 0 ] || '' );
				S.include = new Set( S.recipe ? S.site.recipes[ S.recipe ].use : [] );
			}
			if ( 'data' === cfg.view ) {
				cfg.view = '';
				go( 'nodata' ); // Tools > Demo data with nothing tracked.
				return;
			}
			const linked = want ? linkedDemo( want ) : null;
			if ( linked ) {
				// Ready: straight to the review of what it builds. Otherwise its card, marked, with its set-up button.
				if ( 'ready' === linked.state && useDemo( linked.id ) ) {
					go( 'review' );
					return;
				}
				// Highlighted and on top, but not chosen: S.demo is set only once its set-up runs (useDemo), so a build
				// from another starting point is never tagged with this demo.
				S.focus = linked.id; // One card on top; the rest of the gallery behind "Choose a different demo".
				go( 'start' );
				const card = app.querySelector( '.wdi-demo.is-on' );
				if ( card ) {
					card.scrollIntoView( { block: 'center' } );
					( card.querySelector( '[data-demo-fix], [data-demo]' ) || card ).focus( { preventScroll: true } );
				}
				return;
			}
			const back = ! want && 'check' === S.view && JSON.parse( store( 'wdi-flow' ) || 'null' );
			if ( back && ( S.site.recipes || {} )[ back.recipe ] ) {
				Object.assign( S, { recipe: back.recipe, include: new Set( back.include ), look: back.look, style: back.style || '', demo: back.demo, focus: back.focus, brief: back.brief || null, name: back.name, tagline: back.tagline, photos: back.photos || '' } );
				go( back.view );
				return;
			}
			go( [ 'start', 'products', 'look', 'review' ].includes( S.view ) ? S.view : 'check' );
		}
	}

	// direct: the owner already chose on the ready screen, so go straight to Confirm (Back leads to the choices).
	async function openFinish( direct = false ) {
		S.preview = null;
		S.ack = false;
		go( 'finish' );
		await loadPreview();
		if ( direct && S.preview && 'finish' === S.view ) {
			go( 'confirm' );
		}
	}

	async function loadPreview() {
		try {
			S.preview = await api( '/finish/preview', { mode: S.mode, custom: S.custom } );
			if ( 'custom' === S.mode && ! Object.keys( S.custom ).length ) {
				S.preview.remove.forEach( ( r ) => ( S.custom[ r.key ] = true ) );
				S.preview.keep.forEach( ( r ) => ( S.custom[ r.key ] = false ) );
				delete S.custom[ 'people:user' ]; // Has no box: they go once nothing they made stays.
			}
		} catch ( e ) {
			S.error = e.message;
		}
		render();
	}

	app.addEventListener( 'input', ( e ) => {
		if ( 'wdi-describe' === e.target.id ) {
			S.describe = e.target.value;
		} else if ( 'wdi-ask' === e.target.id ) {
			S.ask.text = e.target.value;
		} else if ( 'wdi-name' === e.target.id ) {
			S.name = e.target.value;
		} else if ( 'wdi-tagline' === e.target.id ) {
			S.tagline = e.target.value;
		}
	} );

	// "See every combination" stays as the owner left it when the screen redraws (an install redraws it often).
	app.addEventListener(
		'toggle',
		( e ) => {
			if ( e.target.matches && e.target.matches( 'details.wdi-more' ) ) {
				S.showMore = e.target.open;
			}
		},
		true
	);

	app.addEventListener( 'change', ( e ) => {
		if ( 'wdi-consent' === e.target.id ) {
			S.consent = e.target.checked;
			const build = app.querySelector( '[data-go="build"]' );
			if ( build ) {
				build.disabled = ! S.consent;
			}
		}
	} );

	// A demo picture that does not load (no sandbox screenshot yet) shows the drawn placeholder, not a blank box.
	app.addEventListener( 'error', ( e ) => {
		const img = e.target;
		if ( img instanceof HTMLImageElement && img.classList.contains( 'wdi-demo__img' ) ) {
			const box = document.createElement( 'div' );
			box.className = 'wdi-demo__img wdi-demo__img--none';
			box.innerHTML = ic( 'palette', 'wdi-i--lg' );
			img.replaceWith( box );
		}
	}, true );

	app.addEventListener( 'click', async ( e ) => {
		const film = e.target.closest( '[data-film]' );
		if ( film ) {
			playFilm( film.dataset.film, film.dataset.filmTitle );
			return;
		}
		const demo = e.target.closest( '[data-demo]' );
		if ( demo ) {
			S.focus = '';
			if ( useDemo( demo.dataset.demo ) ) {
				go( 'products' );
			}
			return;
		}
		const demoFix = e.target.closest( '[data-demo-fix]' );
		if ( demoFix ) {
			S.focus = demoFix.dataset.demoFix === S.focus ? S.focus : '';
			installDemo( demoFix.dataset.demoFix );
			return;
		}
		const recipe = e.target.closest( '[data-recipe]' );
		if ( recipe ) {
			S.demo = '';
			S.focus = '';
			S.recipe = recipe.dataset.recipe;
			S.include = new Set( S.site.recipes[ S.recipe ].use );
			render();
			app.querySelector( `[data-recipe="${ S.recipe }"]` ).focus();
			return;
		}
		const unlock = e.target.closest( '[data-unlock]' );
		if ( unlock ) {
			const r = S.site.all_recipes[ unlock.dataset.unlock ];
			const cat = S.site.catalog || [];
			S.pick = new Set( cat.filter( ( c ) => r.needs.includes( c.id ) && 'active' !== c.state && c.can ).map( ( c ) => c.id ) );
			S.wantRecipe = unlock.dataset.unlock;
			go( 'check' );
			return;
		}
		const idea = e.target.closest( '[data-idea]' );
		if ( idea ) {
			applyIdea( S.ideas[ Number( idea.dataset.idea ) ] );
			return;
		}
		const askChip = e.target.closest( '[data-ask-try]' );
		if ( askChip ) {
			S.ask.text = askChip.textContent;
			render();
			app.querySelector( '#wdi-ask' )?.focus();
			return;
		}
		const tryChip = e.target.closest( '[data-try]' );
		if ( tryChip ) {
			S.describe = tryChip.textContent;
			render();
			app.querySelector( '#wdi-describe' )?.focus();
			return;
		}
		const btn = e.target.closest( '[data-go]' );
		if ( ! btn || btn.disabled ) {
			return;
		}
		const to = btn.dataset.go;
		if ( 'build' === to ) {
			btn.disabled = true;
			S.cod = '';
			try {
				const id = identity();
				S.status = await api( '/build', {
					recipe: S.recipe,
					include: [ ...S.include ],
					look: S.look,
					consent: !! S.consent,
					// As the Review step shows them.
					name: id.name.trim(),
					tagline: id.tagline.trim(),
					brief: Object.assign( {}, S.brief || {}, S.brief ? { photos: S.photos } : {}, S.style ? { style: S.style } : {} ),
					demo: S.demo || '',
				} );
				S.view = 'building';
				render();
				loop( [ 'building' ] );
			} catch ( err ) {
				S.error = err.message;
				render();
			}
		} else if ( 'ideas' === to ) {
			const box = app.querySelector( '#wdi-describe' );
			S.describe = box ? box.value : S.describe;
			if ( btn.dataset.answered ) {
				S.answers = Object.fromEntries( S.heard.questions.map( ( q ) => [ q.id, ( app.querySelector( `input[name="wdi-q-${ q.id }"]:checked` ) || {} ).value || '' ] ) );
				S.answers.city = ( app.querySelector( '#wdi-q-city' ) || {} ).value || '';
				S.answers.subject = ( app.querySelector( '#wdi-q-subject' ) || {} ).value || '';
			}
			S.thinking = true;
			S.error = '';
			render();
			try {
				if ( box ) {
					// A description sent from the box is read again; "Suggest 3 more" and the answers keep what was read.
					S.answers = {};
					S.heard = await api( '/understand', { description: S.describe } );
					if ( S.heard.questions.length ) {
						S.thinking = false;
						go( 'questions' );
						return;
					}
				}
				const res = await api( '/ideas', Object.assign( { description: S.describe }, S.heard ? { request: S.heard.request, answers: S.answers } : {} ) );
				S.ideas = res.ideas;
				Object.assign( S.heard || {}, { understood: res.understood || '', notes: res.notes || [] } );
				S.thinking = false;
				go( 'ideas' );
			} catch ( err ) {
				S.thinking = false;
				S.error = err.message;
				S.view = 'start';
				S.aiOpen = true;
				render();
				app.querySelector( '#wdi-describe' )?.focus();
			}
		} else if ( 'ask' === to ) {
			const A = S.ask;
			const q = A.text.trim();
			if ( q.length < 2 || A.busy ) {
				app.querySelector( '#wdi-ask' )?.focus();
				return;
			}
			A.busy = true;
			S.error = '';
			render();
			try {
				const res = await api( '/ask', { question: q, history: A.turns.slice( -3 ).map( ( t ) => ( { q: t.q, a: t.a.slice( 0, 4000 ) } ) ) } );
				A.turns.push( { q, a: res.answer || '', changed: res.changed || [], proposals: res.proposals || [], read: res.read || [] } );
				A.text = '';
			} catch ( err ) {
				S.error = err.message;
			}
			A.busy = false;
			render();
			app.querySelector( '.wdi-ask__turn:last-child .wdi-ask__q' )?.scrollIntoView( { block: 'start', behavior: 'smooth' } );
		} else if ( 'ask-clear' === to ) {
			S.ask = { text: '', turns: [], busy: false, state: {}, out: {} };
			render();
			app.querySelector( '#wdi-ask' )?.focus();
		} else if ( 'links' === to ) {
			S.links = 'busy';
			S.error = '';
			render();
			try {
				S.site = await api( '/post-name-links', { confirm: true } );
				// Does a page really open? A server that could not take the rules answers "not found" for every one.
				const page = await fetch( cfg.json, { cache: 'no-store', credentials: 'omit' } ).catch( () => null );
				if ( page?.headers.get( 'content-type' )?.includes( 'json' ) ) {
					S.links = 'done';
				} else {
					S.site = await api( '/post-name-links', undefined, 'DELETE' );
					S.links = 'no';
				}
			} catch ( err ) {
				S.links = '';
				S.error = err.message;
			}
			render();
		} else if ( 'cod' === to || 'cod-no' === to ) {
			S.cod = 'cod' === to ? 'confirm' : '';
			render();
			app.querySelector( '.wdi-pay .wdi-btn' )?.focus();
		} else if ( 'cod-yes' === to ) {
			S.cod = 'busy';
			render();
			try {
				S.status = await api( '/cash-on-delivery', { confirm: true } );
				S.cod = 'done';
			} catch ( err ) {
				S.cod = '';
				S.error = err.message;
			}
			render();
		} else if ( [ 'apply', 'apply-no', 'apply-yes' ].includes( to ) ) {
			const key = btn.dataset.p;
			const [ t, i ] = key.split( ':' ).map( Number );
			const p = S.ask.turns[ t ].proposals[ i ];
			if ( 'apply-yes' !== to ) {
				S.ask.state[ key ] = 'apply' === to ? 'confirm' : '';
				render();
				app.querySelector( `[data-p="${ key }"]` )?.focus();
				return;
			}
			S.ask.state[ key ] = 'busy';
			render();
			try {
				const res = await api( '/apply', { ability: p.ability, input: p.input, confirm: true } );
				S.ask.state[ key ] = 'done';
				const r = res.result;
				// The setting rows above already say what changed; other changes report what the product answered.
				S.ask.out[ key ] = ! p.changes.length && r && 'object' === typeof r ? flat( r ).filter( ( [ k, v ] ) => ! /^\(empty/.test( v ) && ! /^dry_run$/.test( k ) ).slice( 0, 8 ).map( pair ).join( '' ) : '';
			} catch ( err ) {
				S.ask.state[ key ] = '';
				S.error = err.message;
			}
			render();
		} else if ( to.startsWith( 'sec-' ) ) {
			const built = 'built' === S.status.status;
			if ( 'sec-home' === to ) {
				go( built ? 'ready' : 'start' );
			} else if ( 'sec-setup' === to ) {
				openSetup();
			} else if ( 'sec-data' === to ) {
				built ? openFinish() : go( 'nodata' );
			} else {
				go( 'settings' );
			}
			app.querySelector( '.wdi-sec [aria-current]' )?.focus();
		} else if ( 'setup-filter' === to ) {
			S.setupFilter = btn.dataset.f;
			render();
			app.querySelector( `[data-f="${ S.setupFilter }"]` )?.focus();
		} else if ( 'photo-key-remove' === to ) {
			btn.disabled = true;
			try {
				S.site.photos = ( await api( '/photo-key', { key: '' } ) ).photos;
				S.site.photo_def = 'pixabay' === S.site.photo_def ? '' : S.site.photo_def;
				S.photos = 'pixabay' === S.photos ? '' : S.photos;
			} catch ( err ) {
				S.error = err.message;
			}
			render();
		} else if ( 'photo-key' === to ) {
			const field = app.querySelector( '#wdi-pixabay' );
			if ( ! field || ! field.value.trim() ) {
				// An empty key would clear the saved one, so ask for the key instead.
				S.error = __( 'Paste your Pixabay API key first.', 'wbcom-demo-installer' );
				render();
				app.querySelector( '#wdi-pixabay' )?.focus();
				return;
			}
			btn.disabled = true;
			try {
				S.site.photos = ( await api( '/photo-key', { key: field.value } ) ).photos;
				S.photos = 'pixabay';
				S.error = '';
			} catch ( err ) {
				S.error = err.message;
			}
			render();
		} else if ( 'ai-open' === to || 'ai-close' === to ) {
			S.aiOpen = 'ai-open' === to;
			go( 'start' );
			if ( S.aiOpen ) {
				app.querySelector( '#wdi-describe' )?.focus();
			}
		} else if ( 'all-recipes' === to ) {
			S.showAllRecipes = true;
			render();
		} else if ( 'forget-idea' === to ) {
			S.showAllRecipes = false;
			S.brief = null;
			S.name = undefined;
			S.tagline = undefined;
			render();
		} else if ( 'again' === to ) {
			// Everything from the last demo is gone: back to the site check to pick another starting point.
			S.again = false;
			S.demo = '';
			S.recipe = '';
			S.view = 'check';
			refresh().catch( stalled );
		} else if ( 'install' === to ) {
			installPicked();
		} else if ( 'retry' === to ) {
			S.stalled = false;
			S.error = '';
			refresh().catch( stalled );
		} else if ( 'resume' === to ) {
			btn.disabled = true;
			try {
				S.status = await api( '/finish/resume', {} );
				S.view = 'finishing';
				render();
				loop( [ 'finishing' ] );
			} catch ( err ) {
				S.error = err.message;
				render();
			}
		} else if ( 'finish' === to ) {
			openFinish();
		} else if ( 'show-buddyx' === to ) {
			S.showMore = true;
			render();
			const first = [ ...app.querySelectorAll( '.wdi-more .wdi-demo' ) ].find( ( c ) => c.querySelector( '.wdi-demo__needs' ) && /BuddyX/.test( c.getAttribute( 'aria-label' ) ) );
			if ( first ) {
				first.scrollIntoView( { block: 'center' } );
			}
		} else if ( 'recheck' === to ) {
			// After uploading a paid plugin in another tab: read the site again, so the card shows what is ready.
			btn.disabled = true;
			try {
				S.site = ( await api( '/site' ) ).site;
			} catch ( err ) {
				S.error = err.message;
			}
			render();
		} else if ( [ 'finish-keep', 'finish-all', 'finish-again' ].includes( to ) ) {
			// The ready screen's three choices: that choice made, straight to Confirm.
			S.mode = 'finish-keep' === to ? 'keep' : 'all';
			S.again = 'finish-again' === to;
			openFinish( true );
		} else if ( 'ask-finish' === to ) {
			askFinish();
		} else {
			go( to );
		}
	} );

	app.addEventListener( 'change', ( e ) => {
		const t = e.target;
		if ( t.dataset.pick ) {
			t.checked ? S.pick.add( t.dataset.pick ) : S.pick.delete( t.dataset.pick );
			render();
			app.querySelector( `[data-pick="${ t.dataset.pick }"]` )?.focus();
		} else if ( t.dataset.prod ) {
			t.checked ? S.include.add( t.dataset.prod ) : S.include.delete( t.dataset.prod );
			render();
		} else if ( 'look' === t.name ) {
			S.look = t.value;
			render(); // The looks show only for the demo home page.
			app.querySelector( `[name="look"][value="${ t.value }"]` )?.focus();
		} else if ( 'style' === t.name ) {
			S.style = t.value;
		} else if ( 'photos' === t.name ) {
			S.photos = t.value;
			render();
		} else if ( 'photo-default' === t.name ) {
			api( '/settings', { photos: t.value } ).then( ( r ) => {
				S.site.photo_def = r.photo_def;
				S.photos = S.brief ? S.photos : r.photo_def;
			} ).catch( ( err ) => {
				S.error = err.message;
				render();
			} );
		} else if ( t.dataset.tip ) {
			const [ product, index ] = t.dataset.tip.split( ':' );
			api( '/tip', { product, index: Number( index ), done: t.checked } ).then( () => {
				const tip = ( S.setup || [] ).flatMap( ( p ) => p.tips ).find( ( x ) => x.product === product && x.index === Number( index ) );
				if ( tip ) {
					tip.done = t.checked;
				}
				render();
				app.querySelector( `[data-tip="${ t.dataset.tip }"]` )?.focus();
			} ).catch( ( err ) => {
				t.checked = ! t.checked;
				S.error = err.message;
				render();
			} );
		} else if ( 'mode' === t.name ) {
			S.mode = t.value;
			S.preview = null;
			render();
			loadPreview();
		} else if ( t.dataset.custom ) {
			S.custom[ t.dataset.custom ] = t.checked;
			loadPreview();
		} else if ( 'wdi-ack' === t.id ) {
			S.ack = t.checked;
			render();
		}
	} );

	refresh().catch( ( e ) => {
		app.innerHTML = `<div class="wdi-callout wdi-callout--danger wdi-error" role="alert">${ ic( 'alert' ) }<div>${ esc( ( e && e.message ) || __( 'The wizard could not load. Reload the page.', 'wbcom-demo-installer' ) ) }</div></div>`;
	} );
}() );
