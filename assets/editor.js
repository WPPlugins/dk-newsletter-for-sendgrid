( function ( wp ) {
	if ( ! wp || ! wp.element || ! wp.blockEditor || ! wp.blocks ) {
		return;
	}
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var BlockEditorProvider = wp.blockEditor.BlockEditorProvider;
	var BlockTools = wp.blockEditor.BlockTools;
	var WritingFlow = wp.blockEditor.WritingFlow;
	var ObserveTyping = wp.blockEditor.ObserveTyping;
	var BlockList = wp.blockEditor.BlockList;
	var BlockToolbar = wp.blockEditor.BlockToolbar;
	var BlockInspector = wp.blockEditor.BlockInspector;
	var BlockCanvas = wp.blockEditor.BlockCanvas;
	var Inserter = wp.blockEditor.Inserter;
	var ListView = wp.blockEditor.ListView || wp.blockEditor.__experimentalListView;
	var SlotFillProvider = wp.components.SlotFillProvider;
	var Popover = wp.components.Popover;
	var Button = wp.components.Button;
	var __ = wp.i18n.__;

	var allowed = [
		'dknm-nlsg/group', 'dknm-nlsg/columns', 'dknm-nlsg/column', 'dknm-nlsg/card', 'dknm-nlsg/heading',
		'dknm-nlsg/paragraph', 'dknm-nlsg/image', 'dknm-nlsg/button', 'dknm-nlsg/divider', 'dknm-nlsg/byline',
		'dknm-nlsg/posts', 'dknm-nlsg/content', 'dknm-nlsg/feed', 'dknm-nlsg/footer'
	];
	( window.dknm_nlsgExtraBlocks || [] ).forEach( function ( block ) {
		if ( block && block.name && allowed.indexOf( block.name ) === -1 ) {
			allowed.push( block.name );
		}
	} );
	var addable = allowed.filter( function ( name ) { return name !== 'dknm-nlsg/column'; } );
	var initial = ( window.dknm_nlsgEmail && window.dknm_nlsgEmail.initial ) || '';
	var start = wp.blocks.parse( initial );
	var dirty = false;
	var canvasCss = [
		'.editor-styles-wrapper { padding: 24px 16px 48px; }',
		'.editor-styles-wrapper .is-root-container,',
		'.editor-styles-wrapper .block-editor-block-list__layout.is-root-container {',
		'margin: 0 auto; background: #fff; padding: 8px 0; }',
		'.dknm-nlsg-section, .dknm-nlsg-card-edit, .dknm-nlsg-column { padding: 8px; }',
		'.dknm-nlsg-image-edit img { display: block; max-width: 100%; height: auto; }',
		'.dknm-nlsg-image-edit .components-button { margin-top: 8px; }',
		'.dknm-nlsg-card-edit { background: #f1f7fd; border-radius: 12px; }',
		'.dknm-nlsg-button-edit { display: inline-block; background: #1880ba; color: #fff; padding: 8px 14px; border-radius: 8px; }',
		'.dknm-nlsg-marker { margin: 0; padding: 12px; border: 1px dashed #1880ba; color: #1d2327; background: #f6f7f7; }'
	].join( '' );

	function writeField( blocks ) {
		var field = document.getElementById( 'dknm-nlsg-body-field' );
		if ( field ) {
			field.value = wp.blocks.serialize( blocks );
		}
	}

	function useBlocks() {
		var pair = useState( start );
		var blocks = pair[0];
		var setBlocks = pair[1];

		function commit( next ) {
			dirty = true;
			window.dknm_nlsgEmailDirty = true;
			setBlocks( next );
			writeField( next );
			window.dknm_nlsgSerializeEmail = function () { return wp.blocks.serialize( next ); };
		}

		window.dknm_nlsgSerializeEmail = function () {
			return dirty ? wp.blocks.serialize( blocks ) : initial;
		};

		return { blocks: blocks, commit: commit };
	}

	var fontStacks = {
		sans: 'Arial, Helvetica, sans-serif',
		serif: "Georgia, 'Times New Roman', Times, serif",
		verdana: 'Verdana, Geneva, sans-serif'
	};

	function themeValue( id, fallback ) {
		var field = document.getElementById( id );
		if ( field && field.value ) {
			return field.value;
		}
		return fallback;
	}

	function themeCss() {
		var theme = ( window.dknm_nlsgEmail && window.dknm_nlsgEmail.theme ) || {};
		var font = themeValue( 'dknm-nlsg-email-font', theme.font || 'sans' );
		var family = fontStacks[ font ] || fontStacks.sans;
		var text = themeValue( 'dknm-nlsg-email-text', theme.text || '#334155' );
		var link = themeValue( 'dknm-nlsg-email-link', theme.link || '#1880BA' );
		var background = themeValue( 'dknm-nlsg-email-background', theme.background || '#eef2f7' );
		var width = themeValue( 'dknm-nlsg-email-width', String( theme.width || 660 ) );
		return [
			'.editor-styles-wrapper { background:' + background + '; }',
			'.editor-styles-wrapper .is-root-container,',
			'.editor-styles-wrapper .block-editor-block-list__layout.is-root-container {',
			'max-width:' + width + 'px; color:' + text + '; font-family:' + family + '; }',
			'.editor-styles-wrapper .is-root-container a { color:' + link + '; }',
			'.block-editor-button-block-appender, .block-list-appender__toggle, .block-editor-inserter__toggle.components-button.has-icon {',
			'width:24px; min-width:24px; height:24px; padding:0; border:0; border-radius:2px; background:#1e1e1e; color:#fff; }',
			'.block-editor-block-list__block .block-list-appender { position:absolute; right:0; bottom:0; width:auto; margin:0; }',
			'.block-editor-block-list__block:not(.is-selected):not(.has-child-selected) .block-list-appender { display:none; }',
			'.block-editor-block-list__block.is-selected .block-list-appender, .block-editor-block-list__block.has-child-selected .block-list-appender { display:block; }',
			'.block-editor-block-list__block.is-selected .block-list-appender .components-button, .block-editor-block-list__block.has-child-selected .block-list-appender .components-button { display:inline-flex; }'
		].join( '' );
	}

	function attachCanvasUi() {
		var iframe = document.querySelector( '#dknm-nlsg-block-editor iframe' );
		if ( ! iframe || ! iframe.contentDocument || ! iframe.contentDocument.head ) {
			return;
		}
		var doc = iframe.contentDocument;
		if ( ! doc.getElementById( 'dknm-nlsg-canvas-ui' ) ) {
			var editorCss = document.getElementById( 'wp-block-editor-css' );
			if ( editorCss && editorCss.href ) {
				var content = doc.createElement( 'link' );
				content.rel = 'stylesheet';
				content.href = editorCss.href.replace( 'style.min.css', 'content.min.css' ).replace( 'style.css', 'content.css' );
				doc.head.appendChild( content );
			}
			var components = document.getElementById( 'wp-components-css' );
			if ( components && components.href ) {
				var link = doc.createElement( 'link' );
				link.rel = 'stylesheet';
				link.href = components.href;
				doc.head.appendChild( link );
			}
			var extra = doc.createElement( 'style' );
			extra.id = 'dknm-nlsg-canvas-ui';
			doc.head.appendChild( extra );
		}
		var style = doc.getElementById( 'dknm-nlsg-canvas-ui' );
		if ( style ) {
			style.textContent = themeCss();
			if ( style.parentNode ) {
				style.parentNode.appendChild( style );
			}
		}
	}

	function providerSettings() {
		return {
			allowedBlockTypes: allowed,
			hasFixedToolbar: false,
			bodyPlaceholder: __( 'Type / to choose a block', 'dk-newsletter-for-sendgrid' ),
			__experimentalBlockPatterns: [],
			blockPatterns: []
		};
	}

	function plusIcon() {
		return el( 'svg', { xmlns: 'http://www.w3.org/2000/svg', width: 24, height: 24, viewBox: '0 0 24 24', 'aria-hidden': 'true' },
			el( 'path', { fill: 'currentColor', d: 'M18 11.2h-5.2V6h-1.6v5.2H6v1.6h5.2V18h1.6v-5.2H18z' } )
		);
	}

	function listIcon() {
		return el( 'svg', { xmlns: 'http://www.w3.org/2000/svg', width: 24, height: 24, viewBox: '0 0 24 24', 'aria-hidden': 'true' },
			el( 'path', { fill: 'currentColor', d: 'M4 5h2v2H4V5zm4 0h12v2H8V5zM4 11h2v2H4v-2zm4 0h12v2H8v-2zM4 17h2v2H4v-2zm4 0h12v2H8v-2z' } )
		);
	}

	function settingsIcon() {
		var icons = wp.icons || {};
		var rtl = wp.i18n.isRTL && wp.i18n.isRTL();
		if ( rtl && icons.drawerLeft ) {
			return icons.drawerLeft;
		}
		if ( ! rtl && icons.drawerRight ) {
			return icons.drawerRight;
		}
		return el( 'svg', { xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', 'aria-hidden': 'true' },
			el( 'path', {
				fill: 'currentColor',
				fillRule: 'evenodd',
				clipRule: 'evenodd',
				d: rtl
					? 'M18 4H6c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zM8.5 18.5H6c-.3 0-.5-.2-.5-.5V6c0-.3.2-.5.5-.5h2.5v13zm10-.5c0 .3-.2.5-.5.5h-8v-13h8c.3 0 .5.2.5.5v12z'
					: 'M18 4H6c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm-4 14.5H6c-.3 0-.5-.2-.5-.5V6c0-.3.2-.5.5-.5h8v13zm4.5-.5c0 .3-.2.5-.5.5h-2.5v-13H18c.3 0 .5.2.5.5v12z'
			} )
		);
	}

	function settingsShortcut() {
		var keys = wp.keycodes;
		if ( keys && keys.displayShortcut && keys.displayShortcut.primaryShift ) {
			return keys.displayShortcut.primaryShift( ',' );
		}
		return '';
	}

	function DocumentSlot() {
		var ref = wp.element.useRef( null );
		wp.element.useEffect( function () {
			var fields = document.getElementById( 'dknm-nlsg-document-fields' );
			var park = document.getElementById( 'dknm-nlsg-document-park' );
			if ( ref.current && fields ) {
				ref.current.appendChild( fields );
			}
			return function () {
				if ( park && fields && fields.parentNode !== park ) {
					park.appendChild( fields );
				}
			};
		}, [] );
		return el( 'div', { ref: ref } );
	}

	function GutenbergEditor() {
		var state = useBlocks();
		var listPair = useState( false );
		var settingsPair = useState( true );
		var tabPair = useState( 'email' );
		var listOpen = listPair[0];
		var settingsOpen = settingsPair[0];
		var tab = tabPair[0];
		var previewUrl = ( window.dknm_nlsgEmail && window.dknm_nlsgEmail.preview ) || '';
		var selected = wp.data.useSelect( function ( select ) {
			var editor = select( 'core/block-editor' );
			return editor ? editor.getSelectedBlockClientId() : null;
		}, [] );
		var previous = wp.element.useRef( null );

		wp.element.useEffect( function () {
			if ( selected && selected !== previous.current ) {
				tabPair[1]( 'block' );
			}
			previous.current = selected;
		}, [ selected ] );

		wp.element.useEffect( function () {
			function onKey( event ) {
				var keys = wp.keycodes;
				if ( ! keys || ! keys.isKeyboardEvent || ! keys.isKeyboardEvent.primaryShift( event, ',' ) ) {
					return;
				}
				event.preventDefault();
				settingsPair[1]( function ( open ) {
					return ! open;
				} );
			}
			document.addEventListener( 'keydown', onKey );
			return function () {
				document.removeEventListener( 'keydown', onKey );
			};
		}, [] );

		wp.element.useEffect( function () {
			document.body.classList.add( 'dknm-nlsg-gutenberg-ready' );
			attachCanvasUi();
			var timer = window.setInterval( attachCanvasUi, 400 );
			function onTheme( event ) {
				var target = event.target;
				if ( ! target || ! target.id || target.id.indexOf( 'dknm-nlsg-email-' ) !== 0 ) {
					return;
				}
				attachCanvasUi();
			}
			document.addEventListener( 'input', onTheme );
			document.addEventListener( 'change', onTheme );
			return function () {
				window.clearInterval( timer );
				document.removeEventListener( 'input', onTheme );
				document.removeEventListener( 'change', onTheme );
			};
		}, [] );

		return el( SlotFillProvider, null,
			el( BlockEditorProvider, {
				value: state.blocks,
				onInput: state.commit,
				onChange: state.commit,
				settings: providerSettings()
			},
				el( 'div', { className: 'dknm-nlsg-gutenberg' },
					el( 'div', { className: 'dknm-nlsg-editor-header' },
						Inserter ? el( Inserter, {
							__experimentalIsQuick: false,
							renderToggle: function ( toggle ) {
								return el( Button, {
									className: 'dknm-nlsg-inserter-toggle',
									isPressed: !! toggle.isOpen,
									disabled: !! toggle.disabled,
									onClick: toggle.onToggle,
									label: __( 'Toggle block inserter', 'dk-newsletter-for-sendgrid' ),
									showTooltip: true,
									icon: plusIcon()
								} );
							}
						} ) : null,
						ListView ? el( Button, {
							className: 'dknm-nlsg-list-toggle',
							isPressed: listOpen,
							onClick: function () { listPair[1]( ! listOpen ); },
							label: __( 'Document Overview', 'dk-newsletter-for-sendgrid' ),
							showTooltip: true,
							icon: listIcon()
						} ) : null,
						el( 'div', { className: 'dknm-nlsg-header-fill' } ),
						el( 'button', { type: 'submit', className: 'button dknm-nlsg-header-save' }, __( 'Save', 'dk-newsletter-for-sendgrid' ) ),
						previewUrl ? el( 'a', {
							className: 'button button-primary dknm-nlsg-header-preview',
							href: previewUrl,
							target: '_blank',
							rel: 'noopener'
						}, __( 'Preview', 'dk-newsletter-for-sendgrid' ) ) : null,
						el( Button, {
							className: 'dknm-nlsg-settings-toggle',
							__next40pxDefaultSize: true,
							size: 'compact',
							isPressed: settingsOpen,
							'aria-expanded': settingsOpen,
							onClick: function () {
								settingsPair[1]( ! settingsOpen );
							},
							label: wp.i18n._x( 'Settings', 'panel button label', 'dk-newsletter-for-sendgrid' ),
							shortcut: settingsShortcut(),
							showTooltip: true,
							icon: settingsIcon()
						} )
					),
					el( 'div', { className: 'dknm-nlsg-editor-body' },
						listOpen && ListView ? el( 'div', { className: 'dknm-nlsg-list-view' },
							el( 'div', { className: 'dknm-nlsg-list-view__header' }, __( 'List view', 'dk-newsletter-for-sendgrid' ) ),
							el( ListView, null )
						) : null,
						el( 'div', { className: 'dknm-nlsg-canvas' },
							el( BlockCanvas, {
								height: '100%',
								styles: [ { css: canvasCss } ]
							} )
						),
						settingsOpen ? el( 'div', { className: 'dknm-nlsg-inspector' },
							el( 'div', { className: 'dknm-nlsg-inspector-main' },
								el( 'div', { className: 'dknm-nlsg-side-tabs', role: 'tablist' },
									el( 'button', {
										type: 'button',
										className: tab === 'email' ? 'is-active' : '',
										onClick: function () { tabPair[1]( 'email' ); }
									}, __( 'Email', 'dk-newsletter-for-sendgrid' ) ),
									el( 'button', {
										type: 'button',
										className: tab === 'block' ? 'is-active' : '',
										onClick: function () { tabPair[1]( 'block' ); }
									}, __( 'Block', 'dk-newsletter-for-sendgrid' ) )
								),
								el( 'div', { className: 'dknm-nlsg-side-panel', hidden: tab !== 'email' }, el( DocumentSlot, null ) ),
								el( 'div', { className: 'dknm-nlsg-side-panel', hidden: tab !== 'block' }, el( BlockInspector, null ) )
							)
						) : null
					)
				),
				el( Popover.Slot, null )
			)
		);
	}

	function LegacyEditor() {
		var state = useBlocks();

		function insert( name ) {
			var block = wp.blocks.createBlock( name );
			state.commit( state.blocks.concat( [ block ] ) );
		}

		return el( SlotFillProvider, null,
			el( BlockEditorProvider, {
				value: state.blocks,
				onInput: state.commit,
				onChange: state.commit,
				settings: {
					allowedBlockTypes: allowed,
					hasFixedToolbar: true,
					bodyPlaceholder: __( 'Add a section', 'dk-newsletter-for-sendgrid' )
				}
			},
				el( 'div', { className: 'dknm-nlsg-editor-layout' },
					el( 'div', { className: 'dknm-nlsg-canvas' },
						el( 'div', { className: 'dknm-nlsg-editor-toolbar' },
							el( BlockToolbar, null ),
							el( 'div', { className: 'dknm-nlsg-add-row' },
								addable.map( function ( name ) {
									var type = wp.blocks.getBlockType( name );
									return el( Button, {
										key: name,
										variant: 'secondary',
										onClick: function () { insert( name ); }
									}, type ? type.title : name );
								} )
							)
						),
						el( BlockTools, null,
							el( WritingFlow, null,
								el( ObserveTyping, null, el( BlockList, null ) )
							)
						)
					),
					el( 'div', { className: 'dknm-nlsg-inspector' }, el( BlockInspector, null ) )
				),
				el( Popover.Slot, null )
			)
		);
	}

	class CanvasBoundary extends wp.element.Component {
		constructor( props ) {
			super( props );
			this.state = { failed: false };
		}

		componentDidCatch() {
			this.setState( { failed: true } );
		}

		render() {
			if ( this.state.failed || ! BlockCanvas || ! Inserter ) {
				return el( LegacyEditor, null );
			}
			return el( GutenbergEditor, null );
		}
	}

	function mount() {
		var root = document.getElementById( 'dknm-nlsg-block-editor' );
		if ( ! root || ! wp.element.createRoot ) {
			return;
		}
		if ( window.dknm_nlsgEmailOnly ) {
			window.dknm_nlsgEmailOnly();
		}
		window.dknm_nlsgSerializeEmail = function () { return initial; };
		wp.element.createRoot( root ).render( el( CanvasBoundary ) );
	}
	if ( wp.domReady ) {
		wp.domReady( mount );
	} else if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', mount );
	} else {
		mount();
	}
}( window.wp ) );
