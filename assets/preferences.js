( function () {
	var form = document.querySelector( 'form.dknm-nlsg-preferences' );
	if ( ! form ) {
		return;
	}
	var allOff = form.querySelector( 'input[name="dknm_nlsg_unsubscribe_all"]' );
	if ( ! allOff ) {
		return;
	}
	var others = form.querySelectorAll( 'input[name="dknm_nlsg_all"], input[name="dknm_nlsg_categories[]"]' );
	var topics = form.querySelector( 'fieldset.dknm-nlsg-topics' );
	var topicMode = form.querySelector( 'input[name="dknm_nlsg_all"][value="0"]' );

	function syncTopics() {
		if ( ! topics ) {
			return;
		}
		topics.hidden = ! ( topicMode && topicMode.checked && ! allOff.checked );
	}

	function apply() {
		var off = allOff.checked;
		others.forEach( function ( input ) {
			if ( off ) {
				input.checked = false;
			}
			input.disabled = off;
		} );
		syncTopics();
	}

	allOff.addEventListener( 'change', apply );
	others.forEach( function ( input ) {
		input.addEventListener( 'change', function () {
			if ( ! input.checked ) {
				return;
			}
			allOff.checked = false;
			apply();
			input.checked = true;
			syncTopics();
		} );
	} );
	apply();
}() );
