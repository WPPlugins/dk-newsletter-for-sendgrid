( function () {
	var routeBox = document.getElementById( 'dknm-nlsg-route_system_mail' );
	var systemRow = document.getElementById( 'dknm-nlsg-row-system_email_id' );
	var systemPick = document.getElementById( 'dknm-nlsg-system_email_id' );
	if ( routeBox && systemRow && systemPick ) {
		function syncSystemEmail() {
			var on = routeBox.checked;
			systemRow.hidden = ! on;
			systemPick.required = on;
		}
		routeBox.addEventListener( 'change', syncSystemEmail );
		syncSystemEmail();
	}

	var toggles = document.querySelectorAll( '.dknm-nlsg-secret-toggle' );
	Array.prototype.forEach.call( toggles, function ( button ) {
		button.addEventListener( 'click', function () {
			var input = document.getElementById( button.getAttribute( 'aria-controls' ) );
			if ( ! input ) {
				return;
			}
			var show = input.type === 'password';
			input.type = show ? 'text' : 'password';
			button.setAttribute( 'aria-pressed', show ? 'true' : 'false' );
			button.setAttribute( 'aria-label', show ? button.getAttribute( 'data-hide' ) : button.getAttribute( 'data-show' ) );
			var icon = button.querySelector( '.dashicons' );
			if ( icon ) {
				icon.classList.toggle( 'dashicons-visibility', ! show );
				icon.classList.toggle( 'dashicons-hidden', show );
			}
		} );
	} );

	if ( window.wp && wp.media && wp.media.editor && window.dknm_nlsgAdmin && dknm_nlsgAdmin.keepRaster ) {
		var addFrame = wp.media.editor.add;
		wp.media.editor.add = function ( id, options ) {
			options = options || {};
			var library = options.library || {};
			library.type = [ 'image/jpeg', 'image/png', 'image/gif' ];
			options.library = library;
			return addFrame.call( this, id, options );
		};
	}

	var editorTabs = document.querySelectorAll( '.dknm-nlsg-editor-tabs a' );
	if ( editorTabs.length ) {
		function showEditorTab( name ) {
			var edit = document.getElementById( 'dknm-nlsg-panel-edit' );
			var preview = document.getElementById( 'dknm-nlsg-panel-preview' );
			if ( edit ) {
				edit.hidden = name !== 'edit';
			}
			if ( preview ) {
				preview.hidden = name !== 'preview';
			}
			Array.prototype.forEach.call( editorTabs, function ( item ) {
				item.classList.toggle( 'nav-tab-active', item.getAttribute( 'data-dknm-nlsg-tab' ) === name );
			} );
			if ( name === 'edit' ) {
				window.dispatchEvent( new Event( 'resize' ) );
			}
		}
		Array.prototype.forEach.call( editorTabs, function ( tab ) {
			tab.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				var name = tab.getAttribute( 'data-dknm-nlsg-tab' );
				showEditorTab( name );
				if ( window.history && window.history.replaceState ) {
					window.history.replaceState( null, '', '#' + ( name === 'preview' ? 'dknm-nlsg-panel-preview' : 'dknm-nlsg-panel-edit' ) );
				}
			} );
		} );
		if ( window.location.hash === '#dknm-nlsg-panel-preview' ) {
			showEditorTab( 'preview' );
		}
	}

	var settingsTabs = document.querySelectorAll( '.dknm-nlsg-settings-tabs a' );
	var settingsPanels = document.querySelectorAll( '.dknm-nlsg-settings-panel' );
	if ( settingsTabs.length && settingsPanels.length ) {
		function showSettingsTab( name ) {
			Array.prototype.forEach.call( settingsPanels, function ( panel ) {
				panel.classList.toggle( 'is-active', panel.getAttribute( 'data-dknm-nlsg-settings-tab' ) === name );
			} );
			Array.prototype.forEach.call( settingsTabs, function ( item ) {
				item.classList.toggle( 'nav-tab-active', item.getAttribute( 'data-dknm-nlsg-settings-tab' ) === name );
			} );
		}
		function settingsTabForHash( hash ) {
			var id = ( hash || '' ).replace( /^#/, '' );
			if ( ! id ) {
				return '';
			}
			var node = document.getElementById( id );
			if ( ! node ) {
				return '';
			}
			if ( node.classList.contains( 'dknm-nlsg-settings-panel' ) ) {
				return node.getAttribute( 'data-dknm-nlsg-settings-tab' ) || '';
			}
			var panel = node.closest( '.dknm-nlsg-settings-panel' );
			return panel ? ( panel.getAttribute( 'data-dknm-nlsg-settings-tab' ) || '' ) : '';
		}
		Array.prototype.forEach.call( settingsTabs, function ( tab ) {
			tab.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				var name = tab.getAttribute( 'data-dknm-nlsg-settings-tab' );
				showSettingsTab( name );
				if ( window.history && window.history.replaceState ) {
					window.history.replaceState( null, '', '#dknm-nlsg-settings-' + name );
				}
			} );
		} );
		var settingsForm = document.getElementById( 'dknm-nlsg-settings-form' );
		if ( settingsForm ) {
			settingsForm.addEventListener( 'invalid', function ( event ) {
				var panel = event.target && event.target.closest ? event.target.closest( '.dknm-nlsg-settings-panel' ) : null;
				if ( panel ) {
					showSettingsTab( panel.getAttribute( 'data-dknm-nlsg-settings-tab' ) );
				}
			}, true );
		}
		function openHashedSetting() {
			var name = settingsTabForHash( window.location.hash );
			if ( ! name ) {
				return;
			}
			showSettingsTab( name );
			var hashed = document.getElementById( window.location.hash.replace( /^#/, '' ) );
			if ( hashed && hashed.closest && hashed.closest( '.dknm-nlsg-settings-panel' ) ) {
				hashed.scrollIntoView();
			}
		}
		window.addEventListener( 'hashchange', openHashedSetting );
		openHashedSetting();
	}

	var form = document.getElementById( 'dknm-nlsg-preview-form' );
	if ( form ) {
		form.addEventListener( 'submit', function () {
			var field = document.getElementById( 'dknm-nlsg-body-field' );
			var previewBody = document.getElementById( 'dknm-nlsg-preview-body' );
			if ( window.dknm_nlsgSerializeEmail && field ) {
				field.value = window.dknm_nlsgSerializeEmail();
			}
			if ( field && previewBody ) {
				previewBody.value = field.value;
			}
		} );
	}

	if ( form && document.body.classList.contains( 'dknm-nlsg-preview-screen' ) ) {
		var previewAll = document.getElementById( 'dknm-nlsg-preview-all' );
		var previewCats = document.getElementById( 'dknm-nlsg-preview-categories' );
		var previewTimer = null;
		var previewSeq = 0;
		var currentScheme = 'light';
		function submitPreview() {
			var frame = document.getElementById( 'dknm-nlsg-preview-frame' );
			if ( schemeField ) {
				schemeField.value = currentScheme;
			}
			var seq = ++previewSeq;
			window.fetch( form.getAttribute( 'action' ), {
				method: 'POST',
				body: new window.FormData( form ),
				credentials: 'same-origin'
			} ).then( function ( response ) {
				return response.text();
			} ).then( function ( html ) {
				if ( seq !== previewSeq || ! frame || html.indexOf( 'dknm-nlsg-page' ) === -1 ) {
					return;
				}
				frame.srcdoc = html;
			} );
		}
		function schedulePreview() {
			window.clearTimeout( previewTimer );
			previewTimer = window.setTimeout( submitPreview, 350 );
		}
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			submitPreview();
		} );
		if ( previewAll && previewCats ) {
			previewCats.addEventListener( 'change', function () {
				if ( previewCats.selectedOptions.length ) {
					previewAll.checked = false;
				}
			} );
			previewAll.addEventListener( 'change', function () {
				if ( previewAll.checked ) {
					Array.prototype.forEach.call( previewCats.options, function ( option ) {
						option.selected = false;
					} );
				}
			} );
		}
		form.addEventListener( 'input', schedulePreview );
		form.addEventListener( 'change', schedulePreview );
		var schemeField = document.getElementById( 'dknm-nlsg-color-scheme' );
		var schemeButtons = document.querySelectorAll( '.dknm-nlsg-scheme-choice' );
		var layout = document.querySelector( '.dknm-nlsg-preview-layout' );
		function preferredScheme() {
			return 'light';
		}
		function applyScheme( scheme, refresh ) {
			scheme = scheme === 'dark' ? 'dark' : 'light';
			currentScheme = scheme;
			if ( schemeField ) {
				schemeField.value = scheme;
			}
			if ( layout ) {
				layout.classList.toggle( 'is-dark', scheme === 'dark' );
			}
			var frame = document.getElementById( 'dknm-nlsg-preview-frame' );
			if ( frame ) {
				frame.style.colorScheme = scheme === 'dark' ? 'only dark' : 'only light';
			}
			Array.prototype.forEach.call( schemeButtons, function ( button ) {
				var on = button.getAttribute( 'data-scheme' ) === scheme;
				button.classList.toggle( 'is-current', on );
				button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			} );
			if ( refresh ) {
				submitPreview();
			}
		}
		Array.prototype.forEach.call( schemeButtons, function ( button ) {
			button.addEventListener( 'click', function () {
				applyScheme( button.getAttribute( 'data-scheme' ), true );
			} );
		} );
		applyScheme( preferredScheme(), false );
		submitPreview();
	}

	var docFields = document.getElementById( 'dknm-nlsg-document-fields' );
	if ( docFields ) {
		function markEmailDirty() {
			window.dknm_nlsgEmailDirty = true;
		}
		docFields.addEventListener( 'input', markEmailDirty );
		docFields.addEventListener( 'change', markEmailDirty );
	}

	var emailType = document.getElementById( 'dknm-nlsg-template-type' );
	if ( emailType ) {
		function syncEmailType() {
			var systemRow = document.getElementById( 'dknm-nlsg-system-key-field' );
			if ( systemRow ) {
				systemRow.hidden = emailType.value !== 'transactional';
			}
		}
		emailType.addEventListener( 'change', syncEmailType );
		syncEmailType();
	}

	var sendMode = document.getElementById( 'dknm-nlsg-send-mode' );
	var scheduleChecks = document.getElementById( 'dknm-nlsg-schedule-checks' );
	var campaignEmail = document.getElementById( 'dknm-nlsg-campaign-email' );
	if ( sendMode && scheduleChecks ) {
		function selectedEmail() {
			if ( ! campaignEmail || campaignEmail.selectedIndex < 0 ) {
				return null;
			}
			return campaignEmail.options[ campaignEmail.selectedIndex ];
		}
		function checkIsVisible( item ) {
			return ! item.closest( '[hidden]' );
		}
		function sendingMode() {
			return sendMode.value === 'now' || sendMode.value === 'scheduled' || sendMode.value === 'recurring';
		}
		function syncScheduleChecks() {
			var option = selectedEmail();
			var selected = option && option.value !== '0';
			var subjectOk = selected && option.getAttribute( 'data-subject-ok' ) === '1';
			var published = selected && option.getAttribute( 'data-published' ) === '1';
			var commercial = selected && option.getAttribute( 'data-commercial' ) === '1';
			var editLink = document.getElementById( 'dknm-nlsg-email-edit' );
			var recurrence = document.getElementById( 'dknm-nlsg-recurrence-row' );
			var sendAt = document.getElementById( 'dknm-nlsg-send-at-row' );
			Array.prototype.forEach.call( scheduleChecks.querySelectorAll( '.dknm-nlsg-commercial-check' ), function ( row ) {
				row.hidden = ! commercial;
			} );
			if ( recurrence ) {
				recurrence.hidden = sendMode.value !== 'recurring';
			}
			if ( sendAt ) {
				sendAt.hidden = sendMode.value !== 'scheduled';
			}
			if ( editLink && campaignEmail ) {
				editLink.hidden = ! selected;
				if ( selected ) {
					editLink.href = 'admin.php?page=dknm-nlsg-emails&action=edit&id=' + encodeURIComponent( option.value );
				}
			}
			var item = scheduleChecks.querySelector( '[data-dknm-nlsg-check="email"]' );
			var ok = !! subjectOk && !! published;
			var label = window.dknm_nlsgAdmin && dknm_nlsgAdmin.emailBad;
			if ( ok ) {
				label = window.dknm_nlsgAdmin && dknm_nlsgAdmin.emailOk;
			} else if ( selected && ! published ) {
				label = window.dknm_nlsgAdmin && dknm_nlsgAdmin.emailDraft;
			} else if ( selected ) {
				label = window.dknm_nlsgAdmin && dknm_nlsgAdmin.emailSubjectBad;
			}
			scheduleChecks.hidden = ! sendingMode();
			if ( item ) {
				item.classList.toggle( 'is-ok', ok );
				item.classList.toggle( 'is-bad', ! ok );
				item.textContent = '';
				var icon = document.createElement( 'span' );
				icon.className = 'dashicons ' + ( ok ? 'dashicons-yes' : 'dashicons-no' );
				icon.setAttribute( 'aria-hidden', 'true' );
				item.appendChild( icon );
				item.appendChild( document.createTextNode( ' ' + ( label || '' ) ) );
			}
		}
		function scheduleBlocked() {
			var bad = scheduleChecks.querySelectorAll( '.is-bad' );
			var index;
			for ( index = 0; index < bad.length; index++ ) {
				if ( checkIsVisible( bad[ index ] ) ) {
					return true;
				}
			}
			return false;
		}
		sendMode.addEventListener( 'change', syncScheduleChecks );
		if ( campaignEmail ) {
			campaignEmail.addEventListener( 'change', syncScheduleChecks );
		}
		if ( sendMode.form ) {
			sendMode.form.addEventListener( 'submit', function ( event ) {
				syncScheduleChecks();
				if ( sendingMode() && scheduleBlocked() ) {
					event.preventDefault();
					scheduleChecks.hidden = false;
				}
			} );
		}
		syncScheduleChecks();
	}

	function previewAddressOk( value ) {
		var at = value.indexOf( '@' );
		return at > 0 && value.indexOf( '.', at + 1 ) > at + 1 && value.indexOf( ' ' ) === -1;
	}

	function syncPreviewSend() {
		var checks = document.getElementById( 'dknm-nlsg-preview-checks' );
		var send = document.getElementById( 'dknm-nlsg-preview-send' );
		var email = document.getElementById( 'dknm-nlsg-preview-email' );
		var item = checks ? checks.querySelector( '[data-dknm-nlsg-check="test-address"]' ) : null;
		if ( item && email ) {
			var ok = previewAddressOk( email.value.trim() );
			item.classList.toggle( 'is-ok', ok );
			item.classList.toggle( 'is-bad', ! ok );
			var icon = item.querySelector( '.dashicons' );
			if ( icon ) {
				icon.classList.toggle( 'dashicons-yes', ok );
				icon.classList.toggle( 'dashicons-no', ! ok );
			}
			var label = item.querySelector( '.dknm-nlsg-check-text' );
			if ( label ) {
				label.textContent = ok ? ( item.getAttribute( 'data-ok' ) || '' ) : ( item.getAttribute( 'data-bad' ) || '' );
			}
		}
		if ( send && checks ) {
			send.disabled = !! checks.querySelector( '.is-bad' );
		}
	}

	if ( document.body.classList.contains( 'dknm-nlsg-preview-screen' ) ) {
		var previewEmail = document.getElementById( 'dknm-nlsg-preview-email' );
		if ( previewEmail ) {
			previewEmail.addEventListener( 'input', syncPreviewSend );
		}
		syncPreviewSend();
	}

	var test = document.getElementById( 'dknm-nlsg-test-form' );
	if ( test ) {
		test.addEventListener( 'submit', function ( event ) {
			if ( document.body.classList.contains( 'dknm-nlsg-preview-screen' ) ) {
				syncPreviewSend();
				var checks = document.getElementById( 'dknm-nlsg-preview-checks' );
				if ( checks && checks.querySelector( '.is-bad' ) ) {
					event.preventDefault();
					return;
				}
			}
			var name = document.getElementById( 'dknm-nlsg-preview-name' );
			var email = document.getElementById( 'dknm-nlsg-preview-email' );
			var all = document.getElementById( 'dknm-nlsg-preview-all' );
			var cats = document.getElementById( 'dknm-nlsg-preview-categories' );
			var testName = document.getElementById( 'dknm-nlsg-test-name' );
			var testEmail = document.getElementById( 'dknm-nlsg-test-email' );
			var testAll = document.getElementById( 'dknm-nlsg-test-all' );
			var testCats = document.getElementById( 'dknm-nlsg-test-categories' );
			var recipient = document.getElementById( 'dknm-nlsg-test-recipient' );
			if ( testName && name ) {
				testName.value = name.value;
			}
			if ( testEmail && email ) {
				testEmail.value = email.value;
			}
			if ( recipient && email && document.body.classList.contains( 'dknm-nlsg-preview-screen' ) ) {
				recipient.value = email.value;
			}
			if ( testAll ) {
				testAll.value = all && all.checked ? '1' : '0';
			}
			if ( testCats ) {
				testCats.innerHTML = '';
				if ( cats && ( ! all || ! all.checked ) ) {
					Array.prototype.forEach.call( cats.selectedOptions, function ( option ) {
						var input = document.createElement( 'input' );
						input.type = 'hidden';
						input.name = 'preview_categories[]';
						input.value = option.value;
						testCats.appendChild( input );
					} );
				}
			}
		} );
	}

	if ( document.getElementById( 'dashboard-widgets' ) && window.postboxes && window.pagenow ) {
		postboxes.add_postbox_toggles( window.pagenow );
	}

	if ( window.dknm_nlsgDash && document.querySelector( 'nav.dknm-nlsg-periods' ) ) {
		var periodRequest = null;
		document.addEventListener( 'click', function ( event ) {
			var node = event.target;
			if ( node && node.nodeType !== 1 ) {
				node = node.parentElement;
			}
			var link = node && node.closest ? node.closest( 'nav.dknm-nlsg-periods a.dknm-nlsg-period' ) : null;
			if ( ! link ) {
				return;
			}
			event.preventDefault();
			var period = link.getAttribute( 'data-period' );
			if ( ! period || link.getAttribute( 'aria-current' ) === 'page' || periodRequest ) {
				return;
			}
			var navs = document.querySelectorAll( 'nav.dknm-nlsg-periods' );
			Array.prototype.forEach.call( navs, function ( nav ) {
				nav.classList.add( 'is-loading' );
			} );
			var body = new window.FormData();
			body.append( 'action', 'dknm_nlsg_dashboard_period' );
			body.append( 'nonce', dknm_nlsgDash.nonce );
			body.append( 'period', period );
			body.append( 'screen', dknm_nlsgDash.screen );
			var scroll = window.scrollY;
			periodRequest = window.fetch( dknm_nlsgDash.ajax, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} ).then( function ( response ) {
				return response.json();
			} ).then( function ( payload ) {
				if ( ! payload || ! payload.success || ! payload.data || ! payload.data.widgets ) {
					window.location.href = link.href;
					return;
				}
				Object.keys( payload.data.widgets ).forEach( function ( id ) {
					var box = document.getElementById( id );
					var inside = box ? box.querySelector( '.inside' ) : null;
					if ( inside ) {
						inside.innerHTML = payload.data.widgets[ id ];
					}
				} );
				if ( window.history && window.history.replaceState ) {
					window.history.replaceState( null, '', link.href );
				}
				window.scrollTo( window.scrollX, scroll );
			} ).catch( function () {
				window.location.href = link.href;
			} ).then( function () {
				periodRequest = null;
				Array.prototype.forEach.call( document.querySelectorAll( 'nav.dknm-nlsg-periods' ), function ( nav ) {
					nav.classList.remove( 'is-loading' );
				} );
			} );
		} );
	}
}() );
