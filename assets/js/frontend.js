(function () {
	function parseDate(value) {
		if (!value) return null;
		const date = new Date(value.replace(' ', 'T'));
		if (Number.isNaN(date.getTime())) return null;
		return Math.floor(date.getTime() / 1000);
	}

	function state(rule, now) {
		const start = parseDate(rule.start);
		const end = parseDate(rule.end);
		if (rule.showBetween) {
			if (start && now < start) return 'scheduled_hidden';
			if (end && now > end) return 'expired';
			return 'visible';
		}
		if (start && now < start) return 'scheduled_hidden';
		if (end && now > end) return 'expired';
		return 'visible';
	}

	document.querySelectorAll('.scem-scheduled[data-scem-rule]').forEach(function (el) {
		let rule = {};
		try {
			rule = JSON.parse(el.getAttribute('data-scem-rule'));
		} catch (e) {
			return;
		}

		const current = Math.floor(Date.now() / 1000);
		const s = state(rule, current);
		if (s === 'expired' && (rule.action || 'hide') === 'hide') {
			el.style.display = 'none';
		}
	});
})();
