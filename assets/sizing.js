/*
 * WashProWizard: adds up the chosen sizes on the sizing page as the owner taps.
 * Prices are re-read on the server when the quote is sent, so this is only a preview.
 */
(function () {
	var totalEl = document.querySelector('.pwiz-total strong');
	if (!totalEl) {
		return;
	}
	var box = totalEl.parentNode;
	var form = box.closest('form');

	function sum() {
		var total = parseFloat(box.getAttribute('data-extras')) || 0;
		Array.prototype.forEach.call(form.querySelectorAll('.pwiz-chips'), function (group) {
			var chosen = group.querySelector('input[name^=size]:checked');
			if (!chosen) {
				return;
			}
			if (chosen.value === 'custom') {
				total += parseFloat(group.querySelector('input[name^=amount]').value) || 0;
			} else {
				total += parseFloat(chosen.getAttribute('data-price')) || 0;
			}
		});
		total = Math.max(total, parseFloat(box.getAttribute('data-min')) || 0);
		totalEl.textContent = '$' + Math.round(total).toLocaleString('en-US');
	}

	form.addEventListener('input', sum);
	form.addEventListener('change', sum);
	sum();
})();
