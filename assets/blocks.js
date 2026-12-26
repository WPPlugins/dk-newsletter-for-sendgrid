( function ( wp ) {
	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.data || ! wp.blockEditor ) {
		return;
	}
	var el = wp.element.createElement;
	var RichText = wp.blockEditor.RichText;
	var InnerBlocks = wp.blockEditor.InnerBlocks;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var useInnerBlocksProps = wp.blockEditor.useInnerBlocksProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var Button = wp.components.Button;
	var __ = wp.i18n.__;

	var leaves = [
		'dknm-nlsg/heading',
		'dknm-nlsg/paragraph',
		'dknm-nlsg/image',
		'dknm-nlsg/button',
		'dknm-nlsg/divider',
		'dknm-nlsg/byline',
		'dknm-nlsg/posts',
		'dknm-nlsg/content',
		'dknm-nlsg/feed',
		'dknm-nlsg/footer',
		'dknm-nlsg/card',
		'dknm-nlsg/columns'
	];
	( window.dknm_nlsgExtraBlocks || [] ).forEach( function ( block ) {
		if ( block && block.name && leaves.indexOf( block.name ) === -1 && ! ( block.parent && block.parent.length ) ) {
			leaves.push( block.name );
		}
	} );

	function inspector( title, children ) {
		return el( InspectorControls, null, el( PanelBody, { title: title, initialOpen: true }, children ) );
	}

	function field( label, value, onChange ) {
		return el( TextControl, { label: label, value: value || '', onChange: onChange } );
	}

	// A click on a draggable block does not focus it, and this editor only
	// selects a block on focus. Select from the block's own registry.
	// Sidebar controls are portaled out of the canvas, but the event still
	// bubbles through this block to its parent. Stop that so a click in a
	// field such as Address does not select the section and hide the field.
	function useEmailBlockProps( props, extra ) {
		var dispatch = wp.data.useDispatch( 'core/block-editor' );
		var passed = extra || {};
		var prior = passed.onMouseDown;
		passed.onMouseDown = function ( event ) {
			if ( prior ) {
				prior( event );
			}
			if ( event.stopPropagation ) {
				event.stopPropagation();
			}
			var target = event.target;
			if ( target && target.closest && target.closest( '.block-editor-inserter, .block-list-appender, .block-editor-block-toolbar, button, input, textarea, select, [contenteditable="true"]' ) ) {
				return;
			}
			dispatch.selectBlock( props.clientId );
		};
		return useBlockProps( passed );
	}

	// Schemas are printed from each block.json before this file runs.
	function attrs( name ) {
		var map = window.dknm_nlsgBlockAttributes || {};
		return map[ name ] || {};
	}

	function isRaster( media ) {
		var mime = media && ( media.mime || '' );
		return mime === 'image/jpeg' || mime === 'image/png' || mime === 'image/gif';
	}

	function openLibrary( onSelect ) {
		if ( ! wp.media ) {
			return;
		}
		var frame = wp.media( {
			title: __( 'Choose image', 'dk-newsletter-for-sendgrid' ),
			button: { text: __( 'Use this image', 'dk-newsletter-for-sendgrid' ) },
			multiple: false,
			library: { type: 'image/jpeg,image/png,image/gif' }
		} );
		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first();
			if ( ! attachment ) {
				return;
			}
			var media = attachment.toJSON();
			if ( ! isRaster( media ) ) {
				window.alert( __( 'Email images must be a PNG, GIF, or JPEG.', 'dk-newsletter-for-sendgrid' ) );
				return;
			}
			onSelect( media );
		} );
		frame.open();
	}

	function imageButton( label, onSelect ) {
		return el( Button, {
			variant: 'secondary',
			onClick: function ( event ) {
				event.preventDefault();
				openLibrary( onSelect );
			}
		}, label );
	}

	wp.blocks.registerBlockType( 'dknm-nlsg/group', {
		apiVersion: 3,
		title: __( 'Email Section', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'align-wide',
		attributes: attrs( 'group' ),
		edit: function ( props ) {
			var a = props.attributes;
			var blockProps = useEmailBlockProps( props, { className: 'dknm-nlsg-section' } );
			var innerProps = useInnerBlocksProps( { className: 'dknm-nlsg-section-inner' }, { allowedBlocks: leaves } );
			return el( 'div', blockProps,
				inspector( __( 'Email Section', 'dk-newsletter-for-sendgrid' ), [
					el( SelectControl, {
						key: 'pad',
						label: __( 'Padding', 'dk-newsletter-for-sendgrid' ),
						value: a.padding,
						options: [
							{ label: __( 'Header', 'dk-newsletter-for-sendgrid' ), value: '32px 40px 16px 40px' },
							{ label: __( 'Intro', 'dk-newsletter-for-sendgrid' ), value: '28px 40px 8px 40px' },
							{ label: __( 'Normal', 'dk-newsletter-for-sendgrid' ), value: '24px 40px' },
							{ label: __( 'Tight', 'dk-newsletter-for-sendgrid' ), value: '8px 40px 0 40px' },
							{ label: __( 'Footer', 'dk-newsletter-for-sendgrid' ), value: '8px 40px 32px 40px' }
						],
						onChange: function ( value ) { props.setAttributes( { padding: value } ); }
					} ),
					el( SelectControl, {
						key: 'align',
						label: __( 'Align', 'dk-newsletter-for-sendgrid' ),
						value: a.align,
						options: [
							{ label: __( 'Left', 'dk-newsletter-for-sendgrid' ), value: 'left' },
							{ label: __( 'Center', 'dk-newsletter-for-sendgrid' ), value: 'center' }
						],
						onChange: function ( value ) { props.setAttributes( { align: value } ); }
					} ),
					el( SelectControl, {
						key: 'radius',
						label: __( 'Corners', 'dk-newsletter-for-sendgrid' ),
						value: a.radius,
						options: [
							{ label: __( 'Square', 'dk-newsletter-for-sendgrid' ), value: 'none' },
							{ label: __( 'Round top', 'dk-newsletter-for-sendgrid' ), value: 'top' },
							{ label: __( 'Round bottom', 'dk-newsletter-for-sendgrid' ), value: 'bottom' }
						],
						onChange: function ( value ) { props.setAttributes( { radius: value } ); }
					} )
				] ),
				el( 'div', innerProps )
			);
		},
		save: function () { return el( InnerBlocks.Content ); }
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/columns', {
		apiVersion: 3,
		title: __( 'Email Columns', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'columns',
		attributes: attrs( 'columns' ),
		edit: function ( props ) {
			var blockProps = useEmailBlockProps( props, { className: 'dknm-nlsg-columns' } );
			var innerProps = useInnerBlocksProps( { className: 'dknm-nlsg-columns-inner' }, {
				allowedBlocks: [ 'dknm-nlsg/column' ],
				orientation: 'horizontal'
			} );
			return el( 'div', blockProps, el( 'div', innerProps ) );
		},
		save: function () { return el( InnerBlocks.Content ); }
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/column', {
		apiVersion: 3,
		title: __( 'Email Column', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		parent: [ 'dknm-nlsg/columns' ],
		icon: 'columns',
		attributes: attrs( 'column' ),
		edit: function ( props ) {
			var blockProps = useEmailBlockProps( props, { className: 'dknm-nlsg-column' } );
			var innerProps = useInnerBlocksProps( { className: 'dknm-nlsg-column-inner' }, { allowedBlocks: leaves } );
			return el( 'div', blockProps,
				inspector( __( 'Email Column', 'dk-newsletter-for-sendgrid' ), field( __( 'Width', 'dk-newsletter-for-sendgrid' ), props.attributes.width, function ( value ) {
					props.setAttributes( { width: value } );
				} ) ),
				el( 'div', innerProps )
			);
		},
		save: function () { return el( InnerBlocks.Content ); }
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/card', {
		apiVersion: 3,
		title: __( 'Email Card', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'index-card',
		attributes: attrs( 'card' ),
		edit: function ( props ) {
			var blockProps = useEmailBlockProps( props, { className: 'dknm-nlsg-card-edit' } );
			var innerProps = useInnerBlocksProps( { className: 'dknm-nlsg-card-inner' }, { allowedBlocks: leaves } );
			return el( 'div', blockProps, el( 'div', innerProps ) );
		},
		save: function () { return el( InnerBlocks.Content ); }
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/heading', {
		apiVersion: 3,
		title: __( 'Email Heading', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'heading',
		attributes: attrs( 'heading' ),
		edit: function ( props ) {
			var level = props.attributes.level || 2;
			return el( 'div', useEmailBlockProps( props ),
				inspector( __( 'Email Heading', 'dk-newsletter-for-sendgrid' ), el( SelectControl, {
					label: __( 'Level', 'dk-newsletter-for-sendgrid' ),
					value: String( level ),
					options: [
						{ label: '1', value: '1' },
						{ label: '2', value: '2' },
						{ label: '3', value: '3' }
					],
					onChange: function ( value ) { props.setAttributes( { level: parseInt( value, 10 ) } ); }
				} ) ),
				el( RichText, {
					tagName: 'h' + level,
					value: props.attributes.content,
					allowedFormats: [ 'core/bold', 'core/italic' ],
					placeholder: __( 'Heading', 'dk-newsletter-for-sendgrid' ),
					onChange: function ( value ) { props.setAttributes( { content: value } ); }
				} )
			);
		},
		save: function () { return null; }
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/paragraph', {
		apiVersion: 3,
		title: __( 'Email Text', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'editor-paragraph',
		attributes: attrs( 'paragraph' ),
		edit: function ( props ) {
			return el( 'div', useEmailBlockProps( props ),
				inspector( __( 'Email Text', 'dk-newsletter-for-sendgrid' ), el( SelectControl, {
					label: __( 'Style', 'dk-newsletter-for-sendgrid' ),
					value: props.attributes.variant || 'body',
					options: [
						{ label: __( 'Body', 'dk-newsletter-for-sendgrid' ), value: 'body' },
						{ label: __( 'Small', 'dk-newsletter-for-sendgrid' ), value: 'small' },
						{ label: __( 'Eyebrow', 'dk-newsletter-for-sendgrid' ), value: 'eyebrow' },
						{ label: __( 'Pill', 'dk-newsletter-for-sendgrid' ), value: 'pill' },
						{ label: __( 'Muted', 'dk-newsletter-for-sendgrid' ), value: 'muted' }
					],
					onChange: function ( value ) { props.setAttributes( { variant: value } ); }
				} ) ),
				el( RichText, {
					tagName: 'p',
					value: props.attributes.content,
					allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
					placeholder: __( 'Text', 'dk-newsletter-for-sendgrid' ),
					onChange: function ( value ) { props.setAttributes( { content: value } ); }
				} )
			);
		},
		save: function () { return null; }
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/image', {
		apiVersion: 3,
		title: __( 'Email Image', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'format-image',
		attributes: attrs( 'image' ),
		edit: function ( props ) {
			var a = props.attributes;
			function apply( media ) {
				props.setAttributes( { url: media.url, alt: media.alt || a.alt, width: media.width || a.width } );
			}
			var label = a.url ? __( 'Replace image', 'dk-newsletter-for-sendgrid' ) : __( 'Choose image', 'dk-newsletter-for-sendgrid' );
			return el( 'div', useEmailBlockProps( props, { className: 'dknm-nlsg-image-edit' } ),
				inspector( __( 'Email Image', 'dk-newsletter-for-sendgrid' ), [
					imageButton( label, apply ),
					field( __( 'Address', 'dk-newsletter-for-sendgrid' ), a.url, function ( value ) { props.setAttributes( { url: value } ); } ),
					field( __( 'Alt text', 'dk-newsletter-for-sendgrid' ), a.alt, function ( value ) { props.setAttributes( { alt: value } ); } ),
					field( __( 'Link', 'dk-newsletter-for-sendgrid' ), a.href, function ( value ) { props.setAttributes( { href: value } ); } ),
					field( __( 'Width', 'dk-newsletter-for-sendgrid' ), String( a.width || 200 ), function ( value ) { props.setAttributes( { width: parseInt( value, 10 ) || 200 } ); } ),
					el( ToggleControl, {
						label: __( 'Round', 'dk-newsletter-for-sendgrid' ),
						checked: !! a.round,
						onChange: function ( value ) { props.setAttributes( { round: value } ); }
					} )
				] ),
				a.url ? el( 'img', { src: a.url, alt: a.alt || '' } ) : el( 'p', { className: 'dknm-nlsg-marker' }, __( 'No image yet. Choose a PNG, GIF, or JPEG.', 'dk-newsletter-for-sendgrid' ) ),
				imageButton( label, apply )
			);
		},
		save: function () { return null; }
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/button', {
		apiVersion: 3,
		title: __( 'Email Button', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'button',
		attributes: attrs( 'button' ),
		edit: function ( props ) {
			return el( 'div', useEmailBlockProps( props ),
				inspector( __( 'Email Button', 'dk-newsletter-for-sendgrid' ), field( __( 'Link', 'dk-newsletter-for-sendgrid' ), props.attributes.url, function ( value ) {
					props.setAttributes( { url: value } );
				} ) ),
				el( RichText, {
					tagName: 'span',
					className: 'dknm-nlsg-button-edit',
					value: props.attributes.text,
					allowedFormats: [],
					placeholder: __( 'Button label', 'dk-newsletter-for-sendgrid' ),
					onChange: function ( value ) { props.setAttributes( { text: value } ); }
				} )
			);
		},
		save: function () { return null; }
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/divider', {
		apiVersion: 3,
		title: __( 'Email Divider', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'minus',
		attributes: attrs( 'divider' ),
		edit: function ( props ) { return el( 'hr', useEmailBlockProps( props ) ); },
		save: function () { return null; }
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/byline', {
		apiVersion: 3,
		title: __( 'Email Byline', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'admin-users',
		attributes: attrs( 'byline' ),
		edit: function ( props ) {
			var a = props.attributes;
			return el( 'div', useEmailBlockProps( props ),
				inspector( __( 'Email Byline', 'dk-newsletter-for-sendgrid' ), [
					imageButton( __( 'Photo', 'dk-newsletter-for-sendgrid' ), function ( media ) { props.setAttributes( { url: media.url } ); } ),
					field( __( 'Name', 'dk-newsletter-for-sendgrid' ), a.name, function ( value ) { props.setAttributes( { name: value } ); } ),
					field( __( 'Role', 'dk-newsletter-for-sendgrid' ), a.role, function ( value ) { props.setAttributes( { role: value } ); } )
				] ),
				el( 'p', null, ( a.name || __( 'Name', 'dk-newsletter-for-sendgrid' ) ) + ( a.role ? ' — ' + a.role : '' ) )
			);
		},
		save: function () { return null; }
	} );

	function marker( title, help ) {
		wp.blocks.registerBlockType( 'dknm-nlsg/' + title.slug, {
			apiVersion: 3,
			title: title.label,
			category: 'dknm-nlsg',
			icon: title.icon,
			attributes: title.attributes || attrs( title.slug ),
			edit: title.edit || function ( props ) { return el( 'p', useEmailBlockProps( props, { className: 'dknm-nlsg-marker' } ), help ); },
			save: function () { return null; }
		} );
	}

	marker( {
		slug: 'posts',
		label: __( 'Email Articles', 'dk-newsletter-for-sendgrid' ),
		icon: 'list-view'
	}, __( 'Articles for this reader, newest first. Someone with no matching topic is skipped.', 'dk-newsletter-for-sendgrid' ) );

	marker( {
		slug: 'content',
		label: __( 'Email Message', 'dk-newsletter-for-sendgrid' ),
		icon: 'email'
	}, __( 'The message body. A campaign’s text, or the WordPress system email, lands here.', 'dk-newsletter-for-sendgrid' ) );

	wp.blocks.registerBlockType( 'dknm-nlsg/feed', {
		apiVersion: 3,
		title: __( 'Email List', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'editor-ul',
		attributes: attrs( 'feed' ),
		edit: function ( props ) {
			var labels = window.dknm_nlsgFeedSources || { tools: __( 'Tools', 'dk-newsletter-for-sendgrid' ) };
			var value = props.attributes.source || 'tools';
			if ( ! labels[ value ] ) {
				labels = Object.assign( {}, labels );
				labels[ value ] = value;
			}
			var options = Object.keys( labels ).map( function ( key ) {
				return { label: labels[ key ], value: key };
			} );
			return el( 'div', useEmailBlockProps( props ),
				inspector( __( 'Email List', 'dk-newsletter-for-sendgrid' ), el( SelectControl, {
					label: __( 'Source', 'dk-newsletter-for-sendgrid' ),
					value: value,
					options: options,
					onChange: function ( next ) { props.setAttributes( { source: next } ); }
				} ) ),
				el( 'p', { className: 'dknm-nlsg-marker' }, labels[ value ] || __( 'Email List', 'dk-newsletter-for-sendgrid' ) )
			);
		},
		save: function () { return null; }
	} );

	( window.dknm_nlsgExtraBlocks || [] ).forEach( function ( block ) {
		if ( ! block || ! block.name || wp.blocks.getBlockType( block.name ) ) {
			return;
		}
		wp.blocks.registerBlockType( block.name, {
			apiVersion: 3,
			title: block.title || block.name,
			category: block.category || 'dknm-nlsg',
			icon: block.icon || 'block-default',
			description: block.description || '',
			attributes: block.attributes || {},
			parent: ( block.parent && block.parent.length ) ? block.parent : undefined,
			edit: function ( props ) {
				var fields = ( block.fields || [] ).map( function ( field ) {
					var current = props.attributes[ field.name ];
					if ( null === current || 'undefined' === typeof current ) {
						current = '';
					}
					function set( next ) {
						var patch = {};
						patch[ field.name ] = next;
						props.setAttributes( patch );
					}
					if ( 'select' === field.type ) {
						return el( SelectControl, {
							key: field.name,
							label: field.label || field.name,
							value: String( current || field['default'] || '' ),
							options: field.options || [],
							onChange: set
						} );
					}
					return el( TextControl, {
						key: field.name,
						label: field.label || field.name,
						value: String( current ),
						onChange: set
					} );
				} );
				return el( 'div', useEmailBlockProps( props ),
					fields.length ? inspector( block.title || block.name, fields ) : null,
					el( 'p', { className: 'dknm-nlsg-marker' }, block.description || block.title || block.name )
				);
			},
			save: function () { return null; }
		} );
	} );

	wp.blocks.registerBlockType( 'dknm-nlsg/footer', {
		apiVersion: 3,
		title: __( 'Email Footer', 'dk-newsletter-for-sendgrid' ),
		category: 'dknm-nlsg',
		icon: 'editor-insertmore',
		attributes: attrs( 'footer' ),
		edit: function ( props ) {
			return el( 'div', useEmailBlockProps( props ),
				inspector( __( 'Email Footer', 'dk-newsletter-for-sendgrid' ), field( __( 'Note', 'dk-newsletter-for-sendgrid' ), props.attributes.note, function ( value ) {
					props.setAttributes( { note: value } );
				} ) ),
				el( 'p', { className: 'dknm-nlsg-marker' }, props.attributes.note || __( 'Address, unsubscribe, preferences, and privacy policy', 'dk-newsletter-for-sendgrid' ) )
			);
		},
		save: function () { return null; }
	} );

	function emailOnly() {
		var keep = { };
		( window.dknm_nlsgExtraBlocks || [] ).forEach( function ( block ) {
			if ( block && block.name ) {
				keep[ block.name ] = true;
			}
		} );
		wp.blocks.getBlockTypes().forEach( function ( block ) {
			if ( 0 === block.name.indexOf( 'dknm-nlsg/' ) || keep[ block.name ] ) {
				return;
			}
			wp.blocks.unregisterBlockType( block.name );
		} );
		if ( wp.blocks.getBlockType( 'dknm-nlsg/paragraph' ) && wp.blocks.setDefaultBlockName ) {
			wp.blocks.setDefaultBlockName( 'dknm-nlsg/paragraph' );
		}
		if ( wp.blocks.getBlockType( 'dknm-nlsg/group' ) && wp.blocks.setGroupingBlockName ) {
			wp.blocks.setGroupingBlockName( 'dknm-nlsg/group' );
		}
	}
	emailOnly();
	window.dknm_nlsgEmailOnly = emailOnly;
}( window.wp ) );
