(function (window) {
	'use strict';

	window.ukmiSendInsight = function ukmiSendInsight(name) {
		if (!name) return;
		const send = () => {
			fetch('/status?event=' + encodeURIComponent(name), {
				method: 'POST',
				keepalive: true,
			}).catch(() => {});
		};
		if ('requestIdleCallback' in window) {
			requestIdleCallback(send);
		} else {
			setTimeout(send, 100);
		}
	};
})(window);
