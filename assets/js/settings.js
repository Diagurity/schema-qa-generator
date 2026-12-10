/* Schema Q&A Generator 設定画面: コピーボタン */
( function () {
	'use strict';

	// 文言は PHP から（英語・日本語の訳は languages/ の .po）
	var i18n = window.SQG_SETTINGS || {};
	var copiedText = i18n.copied || 'Copied';
	var failedText = i18n.copy_failed || 'Could not copy';

	// http のローカル環境では navigator.clipboard が使えないので execCommand に切り替える
	function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text );
		}
		return new Promise( function ( resolve, reject ) {
			var ta = document.createElement( 'textarea' );
			ta.value = text;
			ta.setAttribute( 'readonly', '' );
			ta.style.position = 'fixed';
			ta.style.opacity = '0';
			document.body.appendChild( ta );
			ta.select();
			var ok = false;
			try {
				ok = document.execCommand( 'copy' );
			} catch ( e ) {}
			document.body.removeChild( ta );
			if ( ok ) {
				resolve();
			} else {
				reject();
			}
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.sqg-settings .sqg-copy' );
		if ( ! btn ) {
			return;
		}
		var text = btn.getAttribute( 'data-copy' );
		if ( text === null ) {
			var block = btn.closest( '.sqg-codeblock' );
			var code = block ? block.querySelector( 'code' ) : null;
			text = code ? code.textContent : '';
		}
		var label = btn.querySelector( '.sqg-copy-label' );
		var original = label ? label.getAttribute( 'data-label' ) || label.textContent : '';
		if ( label ) {
			label.setAttribute( 'data-label', original );
		}

		copyText( text ).then(
			function () {
				btn.classList.add( 'is-copied' );
				if ( label ) {
					label.textContent = copiedText;
				}
				setTimeout( function () {
					btn.classList.remove( 'is-copied' );
					if ( label ) {
						label.textContent = original;
					}
				}, 1600 );
			},
			function () {
				if ( label ) {
					label.textContent = failedText;
				}
			}
		);
	} );
} )();
