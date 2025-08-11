/**
 * Admin UI Script
 * Author: SiberMimar 'Güray Avcı'
 */
(function($){
	'use strict';

	function insertIntoEditor(html){
		if (typeof tinymce !== 'undefined') {
			var ed = tinymce.get('sm_manual_content_editor');
			if (ed && !ed.isHidden()) {
				ed.execCommand('mceInsertContent', false, html);
				return true;
			}
		}
		var $ta = $('textarea[name="content"]');
		if ($ta.length){
			$ta.val($ta.val() + "\n" + html);
			return true;
		}
		return false;
	}

	function ajaxCall($btn, action, payload){
		if($btn.data('busy')) return;
		$btn.data('busy', true).addClass('is-busy');

		var $box = $btn.closest('.sm-card, .wrap').find('.sm-ajax-result').first();
		if(!$box.length){ $box = $('<div class="sm-ajax-result"></div>').insertAfter($btn); }
		$box.removeClass('ok err').text('İşlem yapılıyor...');

		$.post(SM_SUITE_AJAX.url, {
			action: action,
			_ajax_nonce: SM_SUITE_AJAX.nonce,
			payload: payload || ''
		}).done(function(res){
			if(res && res.success){
				var msg = (res.data && res.data.message) ? res.data.message : 'Tamam.';
				$box.addClass('ok').text(msg);

				if (res.data && res.data.html) {
					// TestBench raporları veya görsel figure HTML'leri
					$box.append(res.data.html);
				}
				if (res.data && res.data.html_to_editor) {
					insertIntoEditor(res.data.html_to_editor);
				}
			}else{
				var msg = (res && res.data) ? res.data : 'Hata.';
				$box.addClass('err').text(msg);
			}
		}).fail(function(){
			$box.addClass('err').text('İstek başarısız.');
		}).always(function(){
			$btn.data('busy', false).removeClass('is-busy');
		});
	}

	$(document).on('click', '.sm-ajax', function(e){
		e.preventDefault();
		var $btn = $(this);
		var action = $btn.data('action');
		var sourceSel = $btn.data('source');
		var payload = '';

		if(sourceSel){
			var $src = $(sourceSel);
			if($src.length){ payload = $src.val(); }
		}

		if (action === 'sm_suite_manual_make_image') {
			var focus = $('#focus_kw').val() || '';
			payload = JSON.stringify({ prompt: payload || '', focus_kw: focus });
		}

		ajaxCall($btn, action, payload);
	});

})(jQuery);
