<?php
/** PageSathi settings navigation. Only rendered on the main Settings screen. */
defined( 'ABSPATH' ) || exit;
?>
<style>
#ps-preferences{max-width:1160px;margin:22px 20px 40px 0;color:#182b43}
#ps-preferences .ps-head{display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap;background:#152c49;padding:22px 24px;border-radius:14px 14px 0 0}
#ps-preferences .ps-head>div:first-child{flex:1 1 270px;min-width:0}
#ps-preferences .ps-head h1{font-size:23px;color:#fff;line-height:1.4;padding:0;margin:0;font-weight:650}
#ps-preferences .ps-head>div:first-child>p{margin:4px 0 0;color:#dae6f4;font-size:14px}
#ps-preferences :is(.notice,.updated,.error){background-color:#fff;color:#182b43;overflow-wrap:anywhere}
#ps-preferences .notice-warning{background-color:#fff8ef}
#ps-preferences :is(.notice-success,.updated){background-color:#effbf3}
#ps-preferences :is(.notice-error,.error){background-color:#fff3f3}
#ps-preferences .notice-info{background-color:#eff7ff}
#ps-preferences :is(.notice,.updated,.error) p{color:#182b43}
#ps-preferences :is(.notice,.updated,.error) a:not(.button,.button-primary,.button-secondary){color:#064e93;text-decoration:underline}
#ps-preferences :is(.notice,.updated,.error) a:not(.button,.button-primary,.button-secondary):is(:hover,:focus){color:#073763}
#ps-preferences .ps-find{width:min(100%,320px);position:relative}
#ps-preferences #ps-search{width:100%;min-height:42px;padding-inline:13px;border-radius:8px;border:1px solid #c3cfdc;font-size:15px}
#ps-hits:not(:empty){box-sizing:border-box;position:absolute;top:100%;margin-top:4px;background:#fff;box-shadow:0 10px 25px #10284a25;z-index:15;width:100%;border-radius:8px;max-height:42vh;overflow:auto;border:1px solid #bfccdb}
#ps-hits>*{display:block;background:white;text-align:start;padding:11px 14px;border:0;width:100%;color:#1b3554;box-sizing:border-box}
#ps-hits button{cursor:pointer;border-bottom:1px solid #edf1f6}
#ps-hits button:hover,#ps-hits button:focus{background:#e7f2ff;outline:2px solid #1760a2;outline-offset:-2px}
#ps-preferences #pagesathi-settings-tabs-wrapper{display:flex;gap:4px;flex-wrap:wrap;margin:0;padding:8px;border:1px solid #d8e1eb;border-radius:0 0 12px 12px;background:white}
#ps-preferences #pagesathi-settings-tabs-wrapper a{margin:0;background:none;color:#324961;font-size:14px;text-decoration:none;padding:9px 13px;border:0;border-radius:7px;line-height:1.4}
#ps-preferences #pagesathi-settings-tabs-wrapper a:hover{background:#f0f5fa}
#ps-preferences #pagesathi-settings-tabs-wrapper a.nav-tab-active{background:#ffdfc7;color:#743005;font-weight:650}
#ps-preferences .pagesathi-settings-form-page{box-sizing:border-box;margin-top:16px;padding:18px clamp(14px,2vw,26px);background:white;border-radius:12px;border:1px solid #d6e0ec;overflow-wrap:anywhere}
#ps-preferences .pagesathi-settings-form-page:not(.pagesathi-active){display:none}
#ps-preferences .pagesathi-settings-form-page h2{font-size:18px;margin:12px 0;color:#182c47;line-height:1.45}
#ps-preferences .form-table{margin:0;width:100%}
#ps-preferences .form-table tr+tr>*{border-top:1px solid #e5ebf2}
#ps-preferences .form-table th{color:#172e4b;font-size:14px;line-height:1.55}
#ps-preferences .form-table td{line-height:1.55;color:#2a4059}
#ps-preferences .form-table .description{color:#475b71;font-size:13px;margin-top:7px;line-height:1.6}
#ps-preferences :is(select,input[type=text],input[type=password],textarea){max-width:100%;border:1px solid #95a9bf;border-radius:6px;min-height:36px}
#ps-preferences .form-table tr.ps-edited>th{box-shadow:inset 3px 0 #d8671c;background:#fff8f2}
#ps-preferences .ps-edited>th{padding-inline-start:10px}
#ps-preferences #pagesathi-settings-form>p.submit{position:sticky;bottom:8px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;z-index:5;background:#fff;padding:12px 16px;border:1px solid #ccd9e7;border-radius:12px;margin:14px 0 0;box-shadow:0 4px 16px #172e4b0d}
#ps-preferences #submit{background:#ff914a;color:#15263a;border:0;font-weight:650;border-radius:7px;min-height:40px;padding:5px 20px}
#ps-preferences #submit:hover{background:#ffae74}
#ps-preferences #ps-state{color:#803900;font-weight:600}
#ps-preferences :focus-visible{outline:2px solid #1366ae;outline-offset:2px}
#ps-preferences tr{scroll-margin-block:100px}
@media(max-width:782px){#ps-preferences{margin:14px 10px 32px 0}#ps-preferences .ps-head{padding:16px}#ps-preferences .ps-find{width:100%}#ps-preferences .form-table :is(td,th){box-sizing:border-box;width:100%;padding-inline:4px}#ps-preferences .form-table th{padding-top:14px}#ps-preferences #pagesathi-settings-tabs-wrapper a{font-size:13px;padding:9px}}
</style>
<div class="ps-head">
	<div>
		<h1><?php esc_html_e( 'PageSathi Settings', 'pagesathi' ); ?></h1>
		<p><?php esc_html_e( 'Save changes from all tabs together.', 'pagesathi' ); ?></p>
	</div>
	<div class="ps-find" hidden>
		<label class="screen-reader-text" for="ps-search"><?php esc_html_e( 'Search settings', 'pagesathi' ); ?></label>
		<input type="search" id="ps-search" autocomplete="off" placeholder="<?php esc_attr_e( 'Search settings…', 'pagesathi' ); ?>" aria-controls="ps-hits">
		<div id="ps-hits"></div>
	</div>
</div>
<hr class="wp-header-end">
<script>
document.addEventListener('DOMContentLoaded', function () {
	const root = document.getElementById('ps-preferences');
	const form = root.querySelector('#pagesathi-settings-form');
	const tabs = Array.from(root.querySelectorAll('#pagesathi-settings-tabs-wrapper a'));
	const search = root.querySelector('#ps-search');
	const hits = root.querySelector('#ps-hits');
	const save = form.querySelector('p.submit');
	if (!tabs.length || !save) return;
	const state = document.createElement('span');
	state.id = 'ps-state';
	state.setAttribute('role','status');
	save.append(state);
	const items = [];
	const fields = [];
	function markTab() {
		for (const tab of tabs) {
			if (tab.classList.contains('nav-tab-active')) tab.setAttribute('aria-current','page');
			else tab.removeAttribute('aria-current');
		}
	}
	new MutationObserver(markTab).observe(tabs[0].parentElement,{subtree:true,attributes:true,attributeFilter:['class']});
	markTab();
	const value = el => el.type === 'checkbox' || el.type === 'radio' ? el.checked : el.value;
	for (const tab of tabs) {
		const panel = document.getElementById(tab.hash.slice(1));
		if (!panel) continue;
		panel.setAttribute('aria-labelledby',tab.id);
		tab.setAttribute('aria-controls',panel.id);
		for (const row of panel.querySelectorAll('tr')) {
			const heading = row.querySelector('th');
			const controls = Array.from(row.querySelectorAll('select,textarea,input:not([type="hidden"])'));
			if (!heading || !controls.length) continue;
			const title = row.querySelector('#pagesathi_google_maps_api_key') ? 'Google Maps API Key' : heading.textContent.trim().replace(/\s+/g,' ');
			if (!title) continue;
			if (!heading.id) heading.id = 'ps-label-' + items.length;
			const section = row.closest('table').previousElementSibling;
			const group = section?.matches('h2') ? section.textContent : '';
			const keys = controls.map(el=>el.name.replace(/^pagesathi_/, '').replace(/[_-]/g,' ')).join(' ');
			items.push({row,tab,title,controls,keywords:group + ' ' + keys});
			for (const el of controls) {
				if (!el.labels?.length && !el.hasAttribute('aria-label') && !el.hasAttribute('aria-labelledby')) el.setAttribute('aria-labelledby',heading.id);
				fields.push({row,el,initial:value(el)});
			}
		}
	}
	function changed() {
		const edited = new Set(fields.filter(f=>value(f.el)!==f.initial).map(f=>f.row));
		for (const item of items) item.row.classList.toggle('ps-edited',edited.has(item.row));
		state.textContent = edited.size ? <?php echo wp_json_encode( __( 'Unsaved changes', 'pagesathi' ) ); ?> + ' (' + edited.size + ')' : '';
	}
	form.addEventListener('input',changed);
	form.addEventListener('change',changed);
	search.parentElement.hidden = false;
	function clear() { hits.replaceChildren(); search.value = ''; }
	search.addEventListener('input',function(){
		hits.replaceChildren();
		const q = this.value.trim().toLowerCase();
		if (!q) return;
		for (const tab of tabs) {
			if (!tab.textContent.toLowerCase().includes(q)) continue;
			const jump = document.createElement('button');
			jump.type = 'button';
			jump.textContent = tab.textContent + ' →';
			jump.onclick = function(){ clear(); tab.click(); };
			hits.append(jump);
		}
		for (const item of items) {
			const text = item.tab.textContent + ' ' + item.title + ' ' + item.keywords;
			if (!q.split(/\s+/).every(word=>text.toLowerCase().includes(word))) continue;
			const result = document.createElement('button');
			result.type = 'button';
			result.textContent = item.title + ' · ' + item.tab.textContent;
			result.onclick = function(){
				clear();
				item.tab.click();
				const control = item.controls.find(el=>!el.disabled && el.getClientRects().length);
				if (control) control.focus({preventScroll:true});
				item.row.scrollIntoView({block:'center'});
			};
			hits.append(result);
		}
		if (!hits.children.length) {
			const msg = document.createElement('span');
			msg.textContent = <?php echo wp_json_encode( __( 'No matching settings', 'pagesathi' ) ); ?>;
			hits.append(msg);
		}
	});
	search.parentElement.addEventListener('keydown',function(e){
		if (e.key==='Escape') { clear(); search.focus(); }
		if (e.target===search && e.key==='Enter') hits.querySelector('button')?.click();
	});
	document.addEventListener('click',e=>{ if (!search.parentElement.contains(e.target)) clear(); });
});
</script>
