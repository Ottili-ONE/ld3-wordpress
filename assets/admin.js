/**
 * The LD3 page in wp-admin. Plain JavaScript on the React and components WordPress ships, so there is no build step:
 * this file is what runs. Texts come from src/Admin/Texts.php.
 */
( function ( wp, boot ) {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useCallback = wp.element.useCallback;
	var C = wp.components;

	function t( key ) {
		return Object.prototype.hasOwnProperty.call( boot.t, key ) ? boot.t[ key ] : key;
	}
	function known( key, fallback ) {
		return Object.prototype.hasOwnProperty.call( boot.t, key ) ? boot.t[ key ] : fallback;
	}
	function api( method, path, data ) {
		return wp.apiFetch( { path: '/ld3/v1/admin' + path, method: method, data: data } );
	}
	function messageOf( error ) {
		return ( error && error.message ) || t( 'error' );
	}
	function when( iso ) {
		var date = new Date( iso );
		return isNaN( date ) ? '' : date.toLocaleString( boot.locale, { dateStyle: 'medium', timeStyle: 'short' } );
	}
	// The current look of form fields; older WordPress versions ignore these.
	var FIELD = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

	function Card( props ) {
		return el( 'section', { className: 'ld3-card' + ( props.className ? ' ' + props.className : '' ) },
			props.title ? el( 'header', { className: 'ld3-card__head' }, el( 'h2', null, props.title ), props.aside || null ) : null,
			props.children
		);
	}
	function Badge( props ) {
		return el( 'span', { className: 'ld3-badge is-' + props.tone }, props.children );
	}
	function Out( props ) {
		return el( 'a', { className: props.className, href: props.href, target: '_blank', rel: 'noopener' }, props.children );
	}
	function Message( props ) {
		return props.text ? el( C.Notice, { status: props.status || 'error', isDismissible: Boolean( props.onClose ), onRemove: props.onClose, className: 'ld3-notice' }, props.text, props.children ) : null;
	}

	/** Runs one request at a time and keeps what came of it. */
	function useAction() {
		var state = useState( { busy: false, error: '', done: '' } );
		var set = state[ 1 ];
		var run = useCallback( function ( work, done ) {
			set( { busy: true, error: '', done: '' } );
			return work().then( function ( answer ) {
				set( { busy: false, error: '', done: done || '' } );
				return answer;
			}, function ( error ) {
				set( { busy: false, error: messageOf( error ), done: '' } );
				return null;
			} );
		}, [] );
		return { busy: state[ 0 ].busy, error: state[ 0 ].error, done: state[ 0 ].done, run: run };
	}

	function Confirm( props ) {
		return el( C.Modal, { title: props.title, onRequestClose: props.onCancel, className: 'ld3-confirm' },
			el( 'p', null, props.text ),
			el( 'div', { className: 'ld3-actions is-end' },
				el( C.Button, { variant: 'tertiary', onClick: props.onCancel, disabled: props.busy }, t( 'cancel' ) ),
				el( C.Button, { variant: 'primary', isDestructive: true, onClick: props.onConfirm, isBusy: props.busy, disabled: props.busy }, props.button )
			)
		);
	}

	/** LD3 Sites has its own key, next to the connection with LD3. */
	function SitesAccess( props ) {
		var action = useAction();
		var asking = useState( '' );
		var issued = useState( null );
		var now = props.state.sites;
		function run( path ) {
			action.run( function () { return api( 'POST', path ); } ).then( function ( answer ) {
				asking[ 1 ]( '' );
				if ( answer ) { issued[ 1 ]( answer.key ? answer : null ); props.setState( answer.state ); }
			} );
		}
		return el( Card, { title: t( 'sites.title' ), className: 'ld3-sites', aside: now ? el( Badge, { tone: 'ok' }, t( 'sites.active' ) ) : null },
			el( 'p', null, t( 'sites.intro' ) ),
			el( Message, { text: action.error } ),
			issued[ 0 ] ? el( 'div', null,
				el( CopyRow, { id: 'ld3-sites-site', label: t( 'key.site' ), value: issued[ 0 ].site_url } ),
				el( CopyRow, { id: 'ld3-sites-key', label: t( 'sites.key' ), value: issued[ 0 ].key } ),
				el( 'p', { className: 'ld3-muted' }, t( 'key.once' ) )
			) : null,
			now && now.last_used_at ? el( 'p', { className: 'ld3-muted' }, t( 'sites.used' ) + ' ' + when( now.last_used_at ) ) : null,
			el( 'div', { className: 'ld3-actions' },
				el( C.Button, { variant: 'secondary', isBusy: action.busy, disabled: action.busy, onClick: function () { if ( now ) { asking[ 1 ]( 'replace' ); } else { run( '/sites-key' ); } }, __next40pxDefaultSize: true }, t( 'key.create' ) ),
				now ? el( C.Button, { variant: 'tertiary', isDestructive: true, disabled: action.busy, onClick: function () { asking[ 1 ]( 'end' ); } }, t( 'sites.end' ) ) : null
			),
			asking[ 0 ] ? el( Confirm, {
				title: t( 'replace' === asking[ 0 ] ? 'key.replace.title' : 'sites.end' ), text: t( 'sites.end.text' ), button: t( 'replace' === asking[ 0 ] ? 'key.create' : 'sites.end' ), busy: action.busy,
				onCancel: function () { asking[ 1 ]( '' ); }, onConfirm: function () { run( 'replace' === asking[ 0 ] ? '/sites-key' : '/sites-key/end' ); }
			} ) : null
		);
	}

	function ConnectButton( props ) {
		var action = useAction();
		var origin = useState( props.state.origin );
		function start( event ) {
			event.preventDefault();
			action.run( function () {
				return api( 'POST', '/connect', { origin: origin[ 0 ] } ).then( function ( answer ) {
					var progress = props.onboarding ? api( 'POST', '/onboarding/progress', { step: 2 } ).catch( function () { return null; } ) : Promise.resolve();
					return progress.then( function () {
						window.location.assign( answer.url );
						// Stay busy until the browser has left.
						return new Promise( function () {} );
					} );
				} );
			} );
		}
		return el( 'form', { onSubmit: start, className: 'ld3-form' },
			el( C.TextControl, Object.assign( {}, FIELD, {
				label: t( 'connect.address' ), help: t( 'connect.address.help' ), type: 'text', inputMode: 'url', placeholder: 'https://', autoComplete: 'url', spellCheck: false, required: true,
				value: origin[ 0 ], onChange: origin[ 1 ], disabled: props.state.origin_fixed || action.busy
			} ) ),
			el( Message, { text: action.error } ),
			el( 'div', { className: 'ld3-actions' },
				el( C.Button, { variant: 'primary', type: 'submit', isBusy: action.busy, disabled: action.busy || ! origin[ 0 ].trim() || Boolean( props.state.address ), __next40pxDefaultSize: true }, props.label || t( 'connect.button' ) )
			),
			el( 'p', { className: 'ld3-muted' }, t( 'connect.next' ) )
		);
	}

	function CopyRow( props ) {
		var copied = useState( false );
		function copy() {
			var input = document.getElementById( props.id );
			input.select();
			var done = function () { copied[ 1 ]( true ); window.setTimeout( function () { copied[ 1 ]( false ); }, 2000 ); };
			if ( window.navigator.clipboard ) {
				window.navigator.clipboard.writeText( props.value ).then( done, function () {} );
			} else if ( document.execCommand( 'copy' ) ) {
				done();
			}
		}
		return el( 'div', { className: 'ld3-copy' },
			el( 'label', { htmlFor: props.id }, props.label ),
			el( 'input', { id: props.id, type: 'text', readOnly: true, value: props.value, className: 'code', onFocus: function ( event ) { event.target.select(); } } ),
			el( C.Button, { variant: 'secondary', onClick: copy, 'aria-live': 'polite', __next40pxDefaultSize: true }, copied[ 0 ] ? t( 'copied' ) : t( 'copy' ) )
		);
	}

	function KeySetup( props ) {
		var action = useAction();
		var asking = useState( false );
		var issued = props.issued;
		function create() {
			action.run( function () { return api( 'POST', '/key' ); } ).then( function ( answer ) {
				asking[ 1 ]( false );
				if ( answer ) { props.onIssued( answer ); }
			} );
		}
		if ( issued ) {
			return el( 'div', null,
				el( 'p', null, t( 'key.steps' ) ),
				el( CopyRow, { id: 'ld3-key-site', label: t( 'key.site' ), value: issued.site_url } ),
				el( CopyRow, { id: 'ld3-key-user', label: t( 'key.user' ), value: issued.user } ),
				el( CopyRow, { id: 'ld3-key-key', label: t( 'key.key' ), value: issued.key } ),
				el( 'p', { className: 'ld3-muted' }, t( 'key.once' ) )
			);
		}
		return el( 'div', null,
			el( 'p', null, t( 'key.intro' ) ),
			el( Message, { text: action.error } ),
			el( C.Button, { variant: 'secondary', isBusy: action.busy, disabled: action.busy, onClick: function () { if ( props.state.key ) { asking[ 1 ]( true ); } else { create(); } }, __next40pxDefaultSize: true }, t( 'key.create' ) ),
			asking[ 0 ] ? el( Confirm, { title: t( 'key.replace.title' ), text: t( 'key.replace.text' ), button: t( 'key.create' ), busy: action.busy, onCancel: function () { asking[ 1 ]( false ); }, onConfirm: create } ) : null
		);
	}

	function Disconnect( props ) {
		var action = useAction();
		var asking = useState( false );
		function go() {
			action.run( function () { return api( 'POST', '/disconnect' ); } ).then( function ( answer ) {
				asking[ 1 ]( false );
				if ( answer ) { props.onDone( answer.state, answer.was_linked && ! answer.told_ld3 ? 'disconnect.untold' : 'disconnect.done' ); }
			} );
		}
		return el( 'div', null,
			el( Message, { text: action.error } ),
			el( C.Button, { variant: 'secondary', isDestructive: true, onClick: function () { asking[ 1 ]( true ); }, __next40pxDefaultSize: true }, t( 'disconnect' ) ),
			asking[ 0 ] ? el( Confirm, { title: t( 'disconnect.title' ), text: t( 'disconnect.text' ), button: t( 'disconnect' ), busy: action.busy, onCancel: function () { asking[ 1 ]( false ); }, onConfirm: go } ) : null
		);
	}

	/* ---- the tabs ---- */

	function NewArticle( props ) {
		var action = useAction();
		var topic = useState( '' );
		var sources = useState( '' );
		var project = useState( props.projects[ 0 ].id );
		var started = useState( '' );
		function start( event ) {
			event.preventDefault();
			action.run( function () {
				return api( 'POST', '/articles', { project_id: project[ 0 ], topic: topic[ 0 ].trim(), sources: sources[ 0 ].trim() } );
			}, t( 'article.started' ) ).then( function ( answer ) {
				if ( answer ) { topic[ 1 ]( '' ); sources[ 1 ]( '' ); started[ 1 ]( answer.url || '' ); props.onStarted(); }
			} );
		}
		return el( Card, { title: t( 'article.title' ) },
			el( 'form', { className: 'ld3-form', onSubmit: start },
				el( C.TextControl, Object.assign( {}, FIELD, { label: t( 'article.topic' ), value: topic[ 0 ], onChange: topic[ 1 ], maxLength: 300, required: true } ) ),
				el( C.TextareaControl, { __nextHasNoMarginBottom: true, label: t( 'article.sources' ), help: t( 'article.sources.help' ), placeholder: 'https://', value: sources[ 0 ], onChange: sources[ 1 ], rows: 3 } ),
				props.projects.length > 1 ? el( C.SelectControl, Object.assign( {}, FIELD, { label: t( 'article.project' ), value: project[ 0 ], onChange: project[ 1 ], options: props.projects.map( function ( row ) { return { value: row.id, label: row.name }; } ) } ) ) : null,
				el( Message, { text: action.error } ),
				el( Message, { status: 'success', text: action.done }, started[ 0 ] ? el( Out, { href: started[ 0 ], className: 'ld3-notice__link' }, t( 'article.open' ) ) : null ),
				el( 'div', { className: 'ld3-actions' }, el( C.Button, { variant: 'primary', type: 'submit', isBusy: action.busy, disabled: action.busy || topic[ 0 ].trim().length < 3, __next40pxDefaultSize: true }, t( 'article.start' ) ) )
			)
		);
	}

	var RUN_TONE = { waiting: 'warning', failed: 'error', completed: 'ok' };

	function Runs( props ) {
		var rows = [];
		var unavailable = false;
		props.projects.forEach( function ( project ) {
			if ( ! project.runs ) { unavailable = true; return; }
			project.runs.forEach( function ( run ) { rows.push( Object.assign( { project: project.name }, run ) ); } );
		} );
		rows.sort( function ( a, b ) { return String( b.updated_at ).localeCompare( String( a.updated_at ) ); } );
		return el( Card, { title: t( 'runs.title' ), aside: el( C.Button, { variant: 'tertiary', onClick: props.onRefresh, isBusy: props.busy, disabled: props.busy }, t( 'refresh' ) ) },
			unavailable ? el( 'p', { className: 'ld3-muted' }, t( 'runs.unavailable' ) ) : null,
			! rows.length && ! unavailable ? el( 'p', { className: 'ld3-muted' }, t( 'runs.none' ) ) : null,
			rows.length ? el( 'ul', { className: 'ld3-list' }, rows.map( function ( run ) {
				var details = [ props.projects.length > 1 ? run.project : '', run.stage && ( run.status === 'running' || run.status === 'waiting' ) ? known( 'stage.' + run.stage, '' ) : '' ].filter( Boolean ).join( ' · ' );
				return el( 'li', { key: run.id },
					el( 'div', { className: 'ld3-list__main' }, el( Out, { href: run.url }, run.topic ), details ? el( 'span', { className: 'ld3-muted' }, details ) : null ),
					el( Badge, { tone: RUN_TONE[ run.status ] || 'info' }, known( 'run.' + run.status, run.status ) )
				);
			} ) ) : null
		);
	}

	function Posts( props ) {
		return el( Card, { title: t( 'posts.title' ) },
			props.posts.length ? el( 'ul', { className: 'ld3-list' }, props.posts.map( function ( post ) {
				return el( 'li', { key: post.id },
					el( 'div', { className: 'ld3-list__main' },
						el( 'a', { href: post.edit_url }, post.title ),
						el( 'span', { className: 'ld3-muted' }, when( post.modified ) )
					),
					post.view_url ? el( Out, { href: post.view_url, className: 'ld3-list__link' }, t( 'posts.view' ) ) : null,
					el( Badge, { tone: post.status === 'publish' ? 'ok' : 'info' }, post.status_label )
				);
			} ) ) : el( 'p', { className: 'ld3-muted' }, t( 'posts.none' ) )
		);
	}

	function SignIn( props ) {
		return el( Card, { title: t( 'signin.title' ), className: 'is-warning' },
			el( 'p', null, t( 'signin.text' ) ),
			el( 'div', { className: 'ld3-actions' },
				el( C.Button, { variant: 'primary', href: props.overview.sign_in_url, target: '_blank', rel: 'noopener', __next40pxDefaultSize: true }, t( 'signin.button' ) ),
				el( C.Button, { variant: 'secondary', onClick: props.onRefresh, isBusy: props.busy, disabled: props.busy, __next40pxDefaultSize: true }, t( 'refresh' ) )
			)
		);
	}

	/** Everything that needs LD3's answer waits, fails and asks for a sign-in the same way. */
	function NeedsLd3( props ) {
		var live = props.live;
		if ( live.error ) {
			return el( Card, null, el( Message, { text: live.error } ), el( C.Button, { variant: 'secondary', onClick: live.refresh, isBusy: live.busy, disabled: live.busy, __next40pxDefaultSize: true }, t( 'retry' ) ) );
		}
		if ( ! live.data ) {
			return el( Card, null, el( 'p', { className: 'ld3-loading', role: 'status' }, el( C.Spinner ), ' ', t( 'loading' ) ) );
		}
		if ( live.data.state === 'sign_in_required' ) {
			return el( SignIn, { overview: live.data, onRefresh: live.refresh, busy: live.busy } );
		}
		return props.children( live.data );
	}

	function Overview( props ) {
		return el( 'div', { className: 'ld3-grid' },
			el( 'div', { className: 'ld3-column' }, el( NeedsLd3, { live: props.live }, function ( data ) {
				if ( ! data.projects ) {
					return el( Card, { title: t( 'article.title' ) }, el( 'p', { className: 'ld3-muted' }, t( 'runs.unavailable' ) ) );
				}
				if ( ! data.projects.length ) {
					return el( Card, { title: t( 'article.title' ) }, el( 'p', null, t( 'projects.none' ) ), el( Out, { href: data.ld3_url }, t( 'open' ) ) );
				}
				return el( wp.element.Fragment, null,
					el( NewArticle, { projects: data.projects, onStarted: props.live.refresh } ),
					el( Runs, { projects: data.projects, onRefresh: props.live.refresh, busy: props.live.busy } )
				);
			} ) ),
			el( 'div', { className: 'ld3-column' }, el( Posts, { posts: props.state.posts } ) )
		);
	}

	function PublishingForm( props ) {
		var saved = props.connection;
		var action = useAction();
		var mode = useState( saved.mode );
		var status = useState( saved.default_status );
		var category = useState( String( saved.default_category_id || 0 ) );
		function save( event ) {
			event.preventDefault();
			action.run( function () {
				return api( 'POST', '/settings', { mode: mode[ 0 ], default_status: status[ 0 ], default_category_id: Number( category[ 0 ] ) } );
			}, t( 'saved' ) ).then( function ( answer ) { if ( answer ) { props.onSaved(); } } );
		}
		return el( Card, { title: t( 'publishing.title' ) },
			el( 'form', { className: 'ld3-form', onSubmit: save },
				el( C.RadioControl, { label: t( 'publishing.mode' ), selected: mode[ 0 ], onChange: mode[ 1 ], options: [ { value: 'draft_first', label: t( 'publishing.draft' ) }, { value: 'direct', label: t( 'publishing.direct' ) } ] } ),
				mode[ 0 ] === 'direct' ? el( C.SelectControl, Object.assign( {}, FIELD, { label: t( 'publishing.status' ), value: status[ 0 ], onChange: status[ 1 ], options: [ { value: 'publish', label: t( 'publishing.publish' ) }, { value: 'pending', label: t( 'publishing.pending' ) }, { value: 'private', label: t( 'publishing.private' ) }, { value: 'draft', label: t( 'publishing.status.draft' ) } ] } ) ) : null,
				el( C.SelectControl, Object.assign( {}, FIELD, { label: t( 'publishing.category' ), value: category[ 0 ], onChange: category[ 1 ], options: [ { value: '0', label: t( 'publishing.category.none' ) } ].concat( boot.categories.map( function ( row ) { return { value: String( row.id ), label: row.name }; } ) ) } ) ),
				el( Message, { text: action.error } ),
				el( Message, { status: 'success', text: action.done } ),
				el( 'div', { className: 'ld3-actions' }, el( C.Button, { variant: 'primary', type: 'submit', isBusy: action.busy, disabled: action.busy, __next40pxDefaultSize: true }, t( 'save' ) ) )
			)
		);
	}

	function Publishing( props ) {
		return el( NeedsLd3, { live: props.live }, function ( data ) {
			return data.connection
				? el( PublishingForm, { key: JSON.stringify( data.connection ), connection: data.connection, onSaved: props.live.refresh } )
				: el( Card, { title: t( 'publishing.title' ) }, el( 'p', { className: 'ld3-muted' }, t( 'runs.unavailable' ) ) );
		} );
	}

	function AutopilotRow( props ) {
		var project = props.project;
		var pilot = project.autopilot;
		var action = useAction();
		var facts = pilot && pilot.set_up ? [ t( 'autopilot.per_day' ).replace( '%d', pilot.per_day ), pilot.auto_publish ? t( 'autopilot.publishes' ) : '', pilot.paused ? t( 'autopilot.paused' ) : '' ].filter( Boolean ).join( ' · ' ) : '';
		function change( enabled ) {
			action.run( function () { return api( 'POST', '/autopilot', { project_id: project.id, enabled: enabled } ); } ).then( function ( answer ) { if ( answer ) { props.onChanged(); } } );
		}
		return el( 'li', null,
			el( 'div', { className: 'ld3-list__main' },
				el( 'strong', null, project.name ),
				pilot && pilot.set_up && pilot.theme ? el( 'span', null, pilot.theme ) : null,
				el( 'span', { className: 'ld3-muted' }, ! pilot ? t( 'runs.unavailable' ) : pilot.set_up ? facts : t( 'autopilot.setup' ) ),
				pilot && pilot.set_up && ! pilot.can_change ? el( 'span', { className: 'ld3-muted' }, t( 'autopilot.readonly' ) ) : null,
				el( Message, { text: action.error } )
			),
			pilot && pilot.set_up
				? el( C.ToggleControl, { __nextHasNoMarginBottom: true, label: el( C.VisuallyHidden, null, t( 'autopilot.title' ) + ': ' + project.name ), checked: pilot.enabled, disabled: action.busy || ! pilot.can_change, onChange: change } )
				: el( Out, { href: props.ld3Url + '/automation' }, t( 'autopilot.open' ) )
		);
	}

	function Autopilot( props ) {
		return el( NeedsLd3, { live: props.live }, function ( data ) {
			return el( Card, { title: t( 'autopilot.title' ) },
				el( 'p', null, t( 'autopilot.intro' ) ),
				! data.projects ? el( 'p', { className: 'ld3-muted' }, t( 'runs.unavailable' ) )
					: ! data.projects.length ? el( 'p', { className: 'ld3-muted' }, t( 'projects.none' ) )
						: el( 'ul', { className: 'ld3-list' }, data.projects.map( function ( project ) {
							return el( AutopilotRow, { key: project.id, project: project, ld3Url: data.ld3_url, onChanged: props.live.refresh } );
						} ) )
			);
		} );
	}

	function Bridges( props ) {
		var action = useAction();
		function change( bridge, enabled ) {
			action.run( function () { return api( 'POST', '/bridges/' + bridge.id, { enabled: enabled } ); } ).then( function ( answer ) {
				if ( answer ) { props.setState( Object.assign( {}, props.state, { bridges: answer.bridges } ) ); }
			} );
		}
		return el( Card, { title: t( 'bridges.title' ) },
			el( 'p', null, t( 'bridges.intro' ) ),
			el( Message, { text: action.error } ),
			el( 'ul', { className: 'ld3-list' }, props.state.bridges.map( function ( bridge ) {
				return el( 'li', { key: bridge.id },
					el( 'div', { className: 'ld3-list__main' }, el( 'strong', null, bridge.label ), bridge.description ? el( 'span', null, bridge.description ) : null, bridge.problem ? el( 'span', { className: 'ld3-warn' }, bridge.problem ) : null, bridge.version ? el( 'span', { className: 'ld3-muted' }, bridge.version ) : null ),
					bridge.active
						? el( C.ToggleControl, { __nextHasNoMarginBottom: true, label: el( C.VisuallyHidden, null, bridge.label ), checked: bridge.enabled, disabled: action.busy, onChange: function ( on ) { change( bridge, on ); } } )
						: el( Badge, { tone: 'off' }, t( 'bridges.missing' ) )
				);
			} ) )
		);
	}

	var CHECK_TONE = { ok: 'ok', warning: 'warning', error: 'error' };

	function Connection( props ) {
		var data = useState( null );
		var action = useAction();
		var load = useCallback( function () { action.run( function () { return api( 'GET', '/diagnostics' ); } ).then( function ( answer ) { if ( answer ) { data[ 1 ]( answer ); } } ); }, [] );
		useEffect( load, [] );
		var facts = data[ 0 ] && data[ 0 ].facts;
		return el( 'div', { className: 'ld3-grid' },
			el( 'div', { className: 'ld3-column' },
				el( Card, { title: t( 'connection.checks' ), aside: el( C.Button, { variant: 'tertiary', onClick: load, isBusy: action.busy, disabled: action.busy }, t( 'refresh' ) ) },
					el( Message, { text: action.error } ),
					data[ 0 ] ? el( 'ul', { className: 'ld3-list' }, data[ 0 ].checks.map( function ( check ) {
						return el( 'li', { key: check.id }, el( 'div', { className: 'ld3-list__main' }, el( 'strong', null, check.label ), el( 'span', null, check.text ) ), el( Badge, { tone: CHECK_TONE[ check.state ] }, t( 'check.' + check.state ) ) );
					} ) ) : action.error ? null : el( 'p', { className: 'ld3-loading', role: 'status' }, el( C.Spinner ), ' ', t( 'loading' ) ),
					facts ? el( 'p', { className: 'ld3-muted' }, 'LD3 Connector ' + facts.plugin_version + ' · WordPress ' + facts.wordpress_version + ' · PHP ' + facts.php_version ) : null
				),
				el( Card, { title: t( 'connection.activity' ) },
					data[ 0 ] && data[ 0 ].activity.length ? el( 'ul', { className: 'ld3-list' }, data[ 0 ].activity.map( function ( row, index ) {
						return el( 'li', { key: index }, el( 'div', { className: 'ld3-list__main' }, el( 'span', null, row.label + ( row.detail ? ': ' + row.detail : '' ) ), el( 'span', { className: 'ld3-muted' }, when( row.time ) ) ) );
					} ) ) : el( 'p', { className: 'ld3-muted' }, t( 'connection.activity.none' ) )
				)
			),
			el( 'div', { className: 'ld3-column' },
				el( Card, { title: t( 'reconnect' ) }, el( ConnectButton, { state: props.state, label: t( 'reconnect' ) } ) ),
				el( Card, { title: t( 'key.title' ) }, el( KeySetup, { state: props.state, issued: props.issued, onIssued: props.onIssued } ) ),
				el( Card, { title: t( 'connection.end' ) }, el( Disconnect, { onDone: props.onDisconnected } ) )
			)
		);
	}


	/* ---- first-run onboarding ---- */

	var ONBOARDING_COPY = {
		en: {
			eyebrow: 'FIRST-TIME SETUP · 5 STEPS',
			heading: 'Get your website ready for LD3',
			intro: 'We will connect your website, choose safe publishing defaults, check integrations and verify that everything is ready.',
			step0: 'Website',
			step1: 'Connect',
			step2: 'Publishing',
			step3: 'Integrations',
			step4: 'Check',
			siteTitle: 'Prepare your website',
			siteText: 'LD3 needs to reach this website over HTTPS. The connection check also verifies that your server passes the sign-in header to WordPress.',
			siteAddress: 'WordPress website',
			siteChecksTitle: 'Website readiness',
			siteChecksIntro: 'Check that this website uses HTTPS and that WordPress receives authentication headers.',
			siteChecksLoading: 'Checking your website…',
			connectText: 'Connect with your LD3 account. You will approve this website in LD3 and return here automatically.',
			connectedText: 'This website is already connected to LD3. Continue to choose how content should arrive in WordPress.',
			manualTitle: 'Connect with an access key instead',
			manualText: 'Use this option only when your LD3 instance does not offer one-click connection. It enables publishing to WordPress, but does not enable LD3 controls from here.',
			manualReady: 'An access key is already active for this website. You can continue to the remaining setup steps.',
			manualVerifyNeeded: 'After entering the values in LD3, check whether LD3 has used this access key.',
			manualVerify: 'Check connection',
			manualUsed: 'LD3 has used this access key. You can continue.',
			manualChecked: 'Connection status refreshed.',
			publishingTitle: 'Choose publishing defaults',
			publishingText: 'Start with drafts so that nothing goes live before you review it. You can change these settings later.',
			publishingManual: 'This website uses the access-key connection. Publishing preferences are managed in LD3 because this connection does not allow WordPress to control LD3.',
			publishingUnavailable: 'LD3 did not provide publishing settings. You can continue and change them later from the Publishing tab.',
			integrationsTitle: 'Choose your integrations',
			integrationsText: 'Enable the integrations that LD3 should use. Only active and compatible WordPress plugins can be enabled.',
			verifyTitle: 'Verify your setup',
			verifyText: 'Run the checks once more. Warnings are shown with a suggested action; you can finish setup and fix non-blocking items later.',
			continue: 'Continue',
			back: 'Back',
			finish: 'Finish setup',
			working: 'Checking…',
			finished: 'Setup complete. Your LD3 workspace is ready to use from WordPress.',
			openLd3: 'Open LD3',
			retry: 'Try again',
			continueAnyway: 'Continue anyway',
			failed: 'Could not save your onboarding progress. Please reload this page and try again.',
			connected: 'Connected successfully',
			connectionMissing: 'Connect this website before continuing.',
			siteWarning: 'This website currently has a configuration issue. The final checks will explain what needs attention.',
			verifyLoading: 'Running the connection and compatibility checks…',
			verifyNone: 'No checks were returned.',
			copyHint: 'Copy the values above into LD3 under Channels → WordPress. Once LD3 uses the key, you can continue.',
			stepLabel: 'Setup progress'
		},
		de: {
			eyebrow: 'ERSTEINRICHTUNG · 5 SCHRITTE',
			heading: 'Deine Website für LD3 einrichten',
			intro: 'Wir verbinden deine Website, legen sichere Veröffentlichungsstandards fest, prüfen Integrationen und testen die Einrichtung.',
			step0: 'Website',
			step1: 'Verbinden',
			step2: 'Veröffentlichung',
			step3: 'Integrationen',
			step4: 'Prüfen',
			siteTitle: 'Website vorbereiten',
			siteText: 'LD3 muss diese Website über HTTPS erreichen können. Der Verbindungstest prüft außerdem, ob dein Server den Anmelde-Header an WordPress weitergibt.',
			siteAddress: 'WordPress-Website',
			siteChecksTitle: 'Website-Voraussetzungen',
			siteChecksIntro: 'Prüfe, ob diese Website HTTPS verwendet und WordPress die Authentifizierungs-Header erhält.',
			siteChecksLoading: 'Website wird geprüft…',
			connectText: 'Verbinde dich mit deinem LD3-Konto. Du bestätigst die Website in LD3 und wirst anschließend automatisch hierher zurückgeleitet.',
			connectedText: 'Diese Website ist bereits mit LD3 verbunden. Lege als Nächstes fest, wie Inhalte in WordPress ankommen sollen.',
			manualTitle: 'Stattdessen mit einem Zugriffsschlüssel verbinden',
			manualText: 'Nutze diese Möglichkeit nur, wenn deine LD3-Instanz keine Ein-Klick-Verbindung anbietet. Damit kann LD3 in WordPress veröffentlichen, aber nicht von hier aus gesteuert werden.',
			manualReady: 'Für diese Website ist bereits ein Zugriffsschlüssel aktiv. Du kannst mit den weiteren Einrichtungsschritten fortfahren.',
			manualVerifyNeeded: 'Prüfe nach dem Eintragen der Werte in LD3, ob LD3 diesen Zugriffsschlüssel bereits verwendet hat.',
			manualVerify: 'Verbindung prüfen',
			manualUsed: 'LD3 hat diesen Zugriffsschlüssel verwendet. Du kannst fortfahren.',
			manualChecked: 'Verbindungsstatus aktualisiert.',
			publishingTitle: 'Veröffentlichungsstandards festlegen',
			publishingText: 'Beginne mit Entwürfen, damit nichts ohne deine Prüfung online geht. Du kannst diese Einstellungen später jederzeit ändern.',
			publishingManual: 'Diese Website nutzt die Verbindung per Zugriffsschlüssel. Die Veröffentlichungseinstellungen verwaltest du in LD3, da diese Verbindungsart keine LD3-Steuerung aus WordPress erlaubt.',
			publishingUnavailable: 'LD3 hat keine Veröffentlichungseinstellungen bereitgestellt. Du kannst fortfahren und sie später im Tab „Veröffentlichung“ ändern.',
			integrationsTitle: 'Integrationen auswählen',
			integrationsText: 'Aktiviere die Integrationen, die LD3 verwenden soll. Aktivierbar sind nur installierte und kompatible WordPress-Plugins.',
			verifyTitle: 'Einrichtung überprüfen',
			verifyText: 'Führe die Prüfungen noch einmal aus. Warnungen enthalten einen Hinweis zur Behebung. Nicht blockierende Punkte kannst du auch nach Abschluss korrigieren.',
			continue: 'Weiter',
			back: 'Zurück',
			finish: 'Einrichtung abschließen',
			working: 'Prüfe…',
			finished: 'Einrichtung abgeschlossen. Dein LD3-Arbeitsbereich ist jetzt in WordPress einsatzbereit.',
			openLd3: 'LD3 öffnen',
			retry: 'Erneut versuchen',
			continueAnyway: 'Trotzdem fortfahren',
			failed: 'Der Einrichtungsfortschritt konnte nicht gespeichert werden. Lade die Seite neu und versuche es erneut.',
			connected: 'Erfolgreich verbunden',
			connectionMissing: 'Verbinde diese Website, bevor du fortfährst.',
			siteWarning: 'Diese Website hat derzeit ein Konfigurationsproblem. Die Abschlussprüfung zeigt dir, was zu tun ist.',
			verifyLoading: 'Verbindungs- und Kompatibilitätsprüfungen laufen…',
			verifyNone: 'Es wurden keine Prüfungen zurückgegeben.',
			copyHint: 'Kopiere die Werte oben in LD3 unter Channels → WordPress. Sobald LD3 den Schlüssel verwendet, kannst du fortfahren.',
			stepLabel: 'Einrichtungsfortschritt'
		}
	};

	function onboardingText( key ) {
		var language = boot.locale && boot.locale.toLowerCase().indexOf( 'de' ) === 0 ? 'de' : 'en';
		return ONBOARDING_COPY[ language ][ key ] || ONBOARDING_COPY.en[ key ] || key;
	}

	function WebsitePreflight() {
		var data = useState( null );
		var action = useAction();
		var load = useCallback( function () {
			action.run( function () { return api( 'GET', '/preflight' ); } ).then( function ( answer ) {
				if ( answer ) { data[ 1 ]( answer ); }
			} );
		}, [] );
		useEffect( load, [] );
		return el( Card, {
			title: onboardingText( 'siteChecksTitle' ),
			aside: el( C.Button, { variant: 'tertiary', onClick: load, isBusy: action.busy, disabled: action.busy }, t( 'refresh' ) )
		},
			el( 'p', null, onboardingText( 'siteChecksIntro' ) ),
			el( Message, { text: action.error } ),
			! data[ 0 ] && ! action.error ? el( 'p', { className: 'ld3-loading', role: 'status' }, el( C.Spinner ), ' ', onboardingText( 'siteChecksLoading' ) ) : null,
			data[ 0 ] ? el( 'ul', { className: 'ld3-list' }, data[ 0 ].checks.map( function ( check ) {
				return el( 'li', { key: check.id },
					el( 'div', { className: 'ld3-list__main' }, el( 'strong', null, check.label ), el( 'span', null, check.text ) ),
					el( Badge, { tone: CHECK_TONE[ check.state ] || 'info' }, t( 'check.' + check.state ) )
				);
			} ) ) : null
		);
	}

	function SetupChecks() {
		var data = useState( null );
		var action = useAction();
		var load = useCallback( function () {
			action.run( function () { return api( 'GET', '/diagnostics' ); } ).then( function ( answer ) {
				if ( answer ) { data[ 1 ]( answer ); }
			} );
		}, [] );
		useEffect( load, [] );
		return el( Card, {
			title: onboardingText( 'verifyTitle' ),
			aside: el( C.Button, { variant: 'tertiary', onClick: load, isBusy: action.busy, disabled: action.busy }, t( 'refresh' ) )
		},
			el( 'p', null, onboardingText( 'verifyText' ) ),
			el( Message, { text: action.error } ),
			! data[ 0 ] && ! action.error ? el( 'p', { className: 'ld3-loading', role: 'status' }, el( C.Spinner ), ' ', onboardingText( 'verifyLoading' ) ) : null,
			data[ 0 ] && data[ 0 ].checks && data[ 0 ].checks.length ? el( 'ul', { className: 'ld3-list' }, data[ 0 ].checks.map( function ( check ) {
				return el( 'li', { key: check.id },
					el( 'div', { className: 'ld3-list__main' }, el( 'strong', null, check.label ), el( 'span', null, check.text ) ),
					el( Badge, { tone: CHECK_TONE[ check.state ] || 'info' }, t( 'check.' + check.state ) )
				);
			} ) ) : data[ 0 ] ? el( 'p', { className: 'ld3-muted' }, onboardingText( 'verifyNone' ) ) : null
		);
	}

	function OnboardingPublishing( props ) {
		if ( ! props.state.link ) {
			return el( Card, { title: onboardingText( 'publishingTitle' ) },
				el( 'p', null, onboardingText( 'publishingManual' ) ),
				el( 'p', { className: 'ld3-muted' }, onboardingText( 'publishingUnavailable' ) )
			);
		}
		if ( ! props.state.link.readable ) {
			return el( Card, { title: onboardingText( 'publishingTitle' ) },
				el( Message, { text: t( 'status.unreadable' ) } ),
				el( C.Button, { variant: 'secondary', href: props.state.link.origin, target: '_blank', rel: 'noopener' }, onboardingText( 'openLd3' ) )
			);
		}
		if ( props.live.error ) {
			return el( Card, { title: onboardingText( 'publishingTitle' ) },
				el( Message, { text: props.live.error } ),
				el( 'div', { className: 'ld3-actions' },
					el( C.Button, { variant: 'secondary', onClick: props.live.refresh, isBusy: props.live.busy, disabled: props.live.busy }, onboardingText( 'retry' ) ),
					el( C.Button, { variant: 'tertiary', onClick: props.onContinue, disabled: props.live.busy }, onboardingText( 'continueAnyway' ) )
				)
			);
		}
		if ( ! props.live.data ) {
			return el( Card, { title: onboardingText( 'publishingTitle' ) },
				el( 'p', { className: 'ld3-loading', role: 'status' }, el( C.Spinner ), ' ', t( 'loading' ) )
			);
		}
		if ( props.live.data.state === 'sign_in_required' ) {
			return el( Card, { title: onboardingText( 'publishingTitle' ) },
				el( SignIn, { overview: props.live.data, onRefresh: props.live.refresh, busy: props.live.busy } ),
				el( C.Button, { variant: 'tertiary', onClick: props.onContinue }, onboardingText( 'continueAnyway' ) )
			);
		}
		if ( props.live.data.connection ) {
			return el( 'div', null,
				el( 'p', null, onboardingText( 'publishingText' ) ),
				el( PublishingForm, { key: JSON.stringify( props.live.data.connection ), connection: props.live.data.connection, onSaved: props.onContinue } )
			);
		}
		return el( Card, { title: onboardingText( 'publishingTitle' ) },
			el( 'p', null, onboardingText( 'publishingUnavailable' ) ),
			el( C.Button, { variant: 'secondary', href: props.live.data.ld3_url || props.state.link.origin, target: '_blank', rel: 'noopener' }, onboardingText( 'openLd3' ) )
		);
	}

	function Onboarding( props ) {
		var action = useAction();
		var steps = [ 'step0', 'step1', 'step2', 'step3', 'step4' ];
		var current = Math.max( 0, Math.min( 4, props.step ) );
		var manualKeyUsed = Boolean( props.state.key && props.state.key.last_used_at );
		var linkReady = Boolean( props.state.link && props.state.link.readable );
		var canContinue = current !== 1 || Boolean( linkReady || manualKeyUsed );
		function refreshManualKey() {
			action.run( function () {
				return api( 'GET', '/state' ).then( function ( next ) { props.setState( next ); return next; } );
			}, onboardingText( 'manualChecked' ) );
		}
		function finish() {
			action.run( function () { return api( 'POST', '/onboarding/complete' ); }, onboardingText( 'finished' ) ).then( function ( answer ) {
				if ( answer ) { props.onCompleted( answer.onboarding ); }
			} );
		}
		var body;
		if ( current === 0 ) {
			body = el( Card, { title: onboardingText( 'siteTitle' ) },
				el( 'p', null, onboardingText( 'siteText' ) ),
				el( 'div', { className: 'ld3-onboarding__site' }, el( 'strong', null, onboardingText( 'siteAddress' ) ), el( 'a', { href: props.state.site_url, target: '_blank', rel: 'noopener' }, props.state.site_url ) ),
				props.state.address ? el( Message, { status: 'warning', text: props.state.address } ) : null
			);
			body = el( wp.element.Fragment, null, body, el( WebsitePreflight, null ) );
		} else if ( current === 1 ) {
			body = el( 'div', { className: 'ld3-column' },
				el( Card, { title: t( 'connect.title' ) },
					el( 'p', null, onboardingText( 'connectText' ) ),
					props.state.link && props.state.link.readable ? el( Message, { status: 'success', text: onboardingText( 'connected' ) } ) : null,
					props.state.link && ! props.state.link.readable ? el( Message, { status: 'warning', text: t( 'status.unreadable' ) } ) : null,
					! ( props.state.link && props.state.link.readable ) ? el( ConnectButton, { state: props.state, onboarding: true } ) : null
				),
				! props.state.link ? el( Card, { title: onboardingText( 'manualTitle' ) },
					el( 'p', null, onboardingText( 'manualText' ) ),
					el( KeySetup, { state: props.state, issued: props.issued, onIssued: props.onIssued } ),
					props.issued ? el( 'p', { className: 'ld3-muted' }, onboardingText( 'copyHint' ) ) : null,
					props.state.key && props.state.key.last_used_at
						? el( Message, { status: 'success', text: onboardingText( 'manualUsed' ) } )
						: props.state.key ? el( 'div', null,
							el( Message, { status: 'warning', text: onboardingText( 'manualVerifyNeeded' ) } ),
							el( C.Button, { variant: 'secondary', onClick: refreshManualKey, isBusy: action.busy, disabled: action.busy }, onboardingText( 'manualVerify' ) )
						) : null
				) : null
			);
		} else if ( current === 2 ) {
			body = el( OnboardingPublishing, { state: props.state, live: props.live, onContinue: function () { props.onStep( 3 ); } } );
		} else if ( current === 3 ) {
			body = el( 'div', null,
				el( Card, { title: onboardingText( 'integrationsTitle' ) }, el( 'p', null, onboardingText( 'integrationsText' ) ) ),
				el( Bridges, { state: props.state, setState: props.setState } )
			);
		} else {
			body = el( SetupChecks, null );
		}
		return el( 'div', { className: 'ld3-onboarding' },
			el( 'div', { className: 'ld3-onboarding__hero' },
				el( 'span', { className: 'ld3-onboarding__eyebrow' }, onboardingText( 'eyebrow' ) ),
				el( 'h2', null, onboardingText( 'heading' ) ),
				el( 'p', null, onboardingText( 'intro' ) )
			),
			el( 'ol', { className: 'ld3-onboarding__steps', 'aria-label': onboardingText( 'stepLabel' ) }, steps.map( function ( label, index ) {
				return el( 'li', {
					key: label,
					className: index === current ? 'is-current' : index < current ? 'is-done' : '',
					'aria-current': index === current ? 'step' : undefined
				}, el( 'span', { className: 'ld3-onboarding__number' }, index < current ? '✓' : String( index + 1 ) ), el( 'span', null, onboardingText( label ) ) );
			} ) ),
			el( 'div', { className: 'ld3-onboarding__body' }, body,
				el( Message, { text: action.error } ),
				el( Message, { status: 'success', text: action.done } )
			),
			el( 'div', { className: 'ld3-onboarding__footer' },
				current > 0 ? el( C.Button, { variant: 'tertiary', onClick: function () { props.onStep( current - 1 ); } }, onboardingText( 'back' ) ) : el( 'span', null ),
				current < 4
					? el( C.Button, { variant: 'primary', onClick: function () { props.onStep( current + 1 ); }, disabled: ! canContinue }, onboardingText( 'continue' ) )
					: el( C.Button, { variant: 'primary', onClick: finish, isBusy: action.busy, disabled: action.busy || ! ( linkReady || manualKeyUsed ) }, onboardingText( 'finish' ) )
			)
		);
	}

	/* ---- the page ---- */

	function Header( props ) {
		var link = props.state.link;
		var key = props.state.key;
		if ( link ) {
			return el( 'div', { className: 'ld3-header' },
				el( Badge, { tone: link.readable ? 'ok' : 'error' }, t( 'status.connected' ) ),
				el( 'div', { className: 'ld3-header__text' },
					el( 'strong', null, link.company_name ? t( 'status.connected.with' ) + ' ' + link.company_name : link.origin ),
					el( 'span', { className: 'ld3-muted' }, ( link.person_name ? t( 'status.by' ) + ' ' + link.person_name + ', ' : '' ) + when( link.linked_at ) )
				),
				el( C.Button, { variant: 'secondary', href: link.origin, target: '_blank', rel: 'noopener', __next40pxDefaultSize: true }, t( 'open' ) )
			);
		}
		return el( 'div', { className: 'ld3-header' },
			el( Badge, { tone: 'ok' }, t( 'status.key' ) ),
			el( 'div', { className: 'ld3-header__text' }, el( 'span', { className: 'ld3-muted' }, key.last_used_at ? t( 'status.key.used' ) + ' ' + when( key.last_used_at ) : t( 'status.key.unused' ) ) )
		);
	}

	function Welcome( props ) {
		var open = useState( Boolean( props.issued ) );
		return el( 'div', { className: 'ld3-welcome' },
			el( Card, { title: t( 'connect.title' ) },
				el( 'p', null, t( 'connect.intro' ) ),
				props.state.address ? el( Message, { status: 'warning', text: props.state.address } ) : null,
				el( ConnectButton, { state: props.state } )
			),
			el( Card, null,
				el( C.Button, { variant: 'link', 'aria-expanded': open[ 0 ], onClick: function () { open[ 1 ]( ! open[ 0 ] ); } }, t( 'key.title' ) ),
				open[ 0 ] ? el( 'div', { className: 'ld3-more' }, el( KeySetup, { state: props.state, issued: props.issued, onIssued: props.onIssued } ) ) : null
			)
		);
	}

	function useLive( linked ) {
		var state = useState( { data: null, error: '', busy: false } );
		var refresh = useCallback( function ( event, first ) {
			state[ 1 ]( function ( now ) { return { data: now.data, error: now.error, busy: true }; } );
			api( 'GET', '/overview' + ( first ? '' : '?fresh=1' ) ).then( function ( data ) {
				state[ 1 ]( { data: data, error: '', busy: false } );
			}, function ( error ) {
				state[ 1 ]( { data: null, error: messageOf( error ), busy: false } );
			} );
		}, [] );
		useEffect( function () { if ( linked ) { refresh( null, true ); } }, [ linked ] );
		return { data: state[ 0 ].data, error: state[ 0 ].error, busy: state[ 0 ].busy, refresh: refresh };
	}

	function App() {
		var state = useState( boot.state );
		var notice = useState( boot.returned ? { status: boot.returned === 'connected' ? 'success' : 'warning', key: 'returned.' + boot.returned } : null );
		var issued = useState( null );
		var initialStep = boot.state && boot.state.onboarding ? Number( boot.state.onboarding.step || 0 ) : 0;
		var hasUsableConnection = Boolean( boot.state && ( boot.state.link && boot.state.link.readable || boot.state.key && boot.state.key.last_used_at ) );
		if ( ! hasUsableConnection && initialStep > 1 ) { initialStep = 1; }
		var wizardStep = useState( initialStep );
		var now = state[ 0 ];
		var linked = Boolean( now && now.link );
		var live = useLive( linked && now.link.readable );

		// OAuth returns to this page once. Advance the wizard only after the handshake succeeds.
		useEffect( function () {
			if ( boot.returned ) {
				window.history.replaceState( null, '', boot.pageUrl );
				if ( ! ( boot.state && boot.state.onboarding && boot.state.onboarding.completed ) ) {
					var next = 'connected' === boot.returned ? 2 : 1;
					wizardStep[ 1 ]( next );
					api( 'POST', '/onboarding/progress', { step: next } ).catch( function () {} );
				}
			}
		}, [] );

		if ( ! now ) { return el( Message, { text: t( 'error' ) } ); }

		function onIssued( answer ) { issued[ 1 ]( answer ); state[ 1 ]( answer.state ); }
		function onDisconnected( next, key ) { issued[ 1 ]( null ); state[ 1 ]( next ); notice[ 1 ]( { status: key === 'disconnect.done' ? 'success' : 'warning', key: key } ); }
		function onStep( step ) {
			wizardStep[ 1 ]( step );
			state[ 1 ]( function ( current ) {
				return Object.assign( {}, current, { onboarding: Object.assign( {}, current.onboarding || {}, { step: step, completed: false } ) } );
			} );
			api( 'POST', '/onboarding/progress', { step: step } ).catch( function () {} );
		}
		function onCompleted( onboarding ) {
			state[ 1 ]( function ( current ) { return Object.assign( {}, current, { onboarding: onboarding } ); } );
		}
		function onBridgeState( next ) { state[ 1 ]( next ); }

		var top = notice[ 0 ] ? el( Message, { status: notice[ 0 ].status, text: t( notice[ 0 ].key ), onClose: function () { notice[ 1 ]( null ); } } ) : null;
		if ( ! now.onboarding || ! now.onboarding.completed ) {
			return el( 'div', null, top, el( Onboarding, {
				state: now,
				step: wizardStep[ 0 ],
				issued: issued[ 0 ],
				onIssued: onIssued,
				onStep: onStep,
				setState: onBridgeState,
				live: live,
				onCompleted: onCompleted
			} ), el( SitesAccess, { state: now, setState: state[ 1 ] } ) );
		}
		var views = {
			overview: function () { return el( Overview, { state: now, live: live } ); },
			publishing: function () { return el( Publishing, { live: live } ); },
			autopilot: function () { return el( Autopilot, { live: live } ); },
			bridges: function () { return el( Bridges, { state: now, setState: state[ 1 ] } ); },
			connection: function () { return el( Connection, { state: now, issued: issued[ 0 ], onIssued: onIssued, onDisconnected: onDisconnected } ); },
			posts: function () { return el( 'div', { className: 'ld3-grid' }, el( 'div', { className: 'ld3-column' }, el( Posts, { posts: now.posts } ) ), el( 'div', { className: 'ld3-column' }, el( Card, { title: t( 'connect.button' ) }, el( 'p', null, t( 'status.key.more' ) ), el( ConnectButton, { state: now } ) ) ) ); }
		};
		var tabs = linked ? [ 'overview', 'publishing', 'autopilot', 'bridges', 'connection' ] : [ 'posts', 'bridges', 'connection' ];
		return el( 'div', null, top,
			linked && ! now.link.readable ? el( Message, { text: t( 'status.unreadable' ) } ) : null,
			el( Header, { state: now } ),
			el( C.TabPanel, { key: linked ? 'linked' : 'key', className: 'ld3-tabs', initialTabName: linked && ! now.link.readable ? 'connection' : tabs[ 0 ], tabs: tabs.map( function ( name ) { return { name: name, title: t( 'tab.' + ( name === 'posts' ? 'overview' : name ) ) }; } ) }, function ( tab ) { return views[ tab.name ](); } ),
			el( SitesAccess, { state: now, setState: state[ 1 ] } )
		);
	}
	wp.element.createRoot( document.getElementById( 'ld3-app' ) ).render( el( App ) );
}( window.wp, window.ld3Connector ) );
