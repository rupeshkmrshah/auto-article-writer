(function ($) {
	'use strict';

	$(document).ready(function () {
		// Auto-dismiss success notices after a few seconds.
		setTimeout(function () {
			$('.notice.is-dismissible').fadeOut();
		}, 6000);

		// Live topic count in the bulk textarea.
		var $textarea = $('#aaw_topics_bulk');
		if ($textarea.length) {
			var $counter = $('<p class="description aaw-topic-counter"></p>').insertAfter($textarea);
			function updateCount() {
				var lines = $textarea.val().split('\n').filter(function (l) { return l.trim().length > 0; });
				$counter.text(lines.length + ' topic(s) ready to add.');
			}
			$textarea.on('input', updateCount);
			updateCount();
		}
	});
})(jQuery);