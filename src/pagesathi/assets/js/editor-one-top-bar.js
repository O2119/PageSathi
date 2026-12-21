(() => {
	'use strict';
	const header = document.querySelector('#editor-one-top-bar > .ps-bar');
	if (!header) return;
	const menu = document.getElementById('adminmenuwrap');
	const content = document.getElementById('wpcontent');
	const toolbar = document.getElementById('wpadminbar');
	const footer = document.getElementById('wpfooter');
	const body = document.getElementById('wpbody-content');
	if (footer && body && !body.contains(footer)) body.insertBefore(footer, body.querySelector(':scope > .clear'));
	function align() {
		if (!content || !menu) return;
		const rect = menu.getBoundingClientRect();
		const offset = document.dir === 'rtl' ? document.documentElement.clientWidth - rect.left : rect.right;
		content.style.setProperty('--editor-one-sidebar-left-offset', Math.max(0, offset) + 'px');
		content.style.setProperty('--e-admin-bar-height', (toolbar ? toolbar.clientHeight : 0) + 'px');
		content.style.setProperty('--e-top-bar-header-height', header.clientHeight + 'px');
	}
	align();
	window.addEventListener('resize', align);
	if ('ResizeObserver' in window) {
		const observer = new ResizeObserver(align);
		[menu, toolbar, header].filter(Boolean).forEach(item => observer.observe(item));
	}
	const sidebar = document.getElementById('editor-one-sidebar-navigation');
	const trigger = header.querySelector('.ps-nav-toggle');
	if (sidebar && trigger) {
		trigger.hidden = false;
		const show = open => {
			sidebar.classList.toggle('ps-nav-open', open);
			trigger.setAttribute('aria-expanded', String(open));
		};
		trigger.addEventListener('click', () => show(!sidebar.classList.contains('ps-nav-open')));
		document.addEventListener('keydown', event => {
			if (event.key === 'Escape' && sidebar.classList.contains('ps-nav-open')) {
				show(false);
				trigger.focus();
			}
		});
		document.addEventListener('click', event => {
			if (!trigger.contains(event.target) && !sidebar.contains(event.target)) show(false);
		});
		window.matchMedia('(max-width:782px)').addEventListener('change', () => show(false));
	}
	const news = header.querySelector('details');
	const toggle = news.querySelector('summary');
	const key = 'pagesathi.release.read.' + location.pathname;
	try {
		news.classList.toggle('ps-unread', localStorage.getItem(key) !== news.dataset.version);
	} catch (error) {}
	news.addEventListener('toggle', () => {
		if (!news.open) return;
		news.classList.remove('ps-unread');
		try {
			localStorage.setItem(key, news.dataset.version);
		} catch (error) {}
	});
	function close() {
		news.open = false;
		toggle.focus();
	}
	news.querySelector('.ps-close').addEventListener('click', close);
	document.addEventListener('keydown', event => {
		if (event.key === 'Escape' && news.open) close();
	});
	function dismiss(event) {
		if (news.open && !news.contains(event.target)) news.open = false;
	}
	document.addEventListener('click', dismiss);
	document.addEventListener('focusin', dismiss);
})();
