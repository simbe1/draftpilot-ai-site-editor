/* DraftPilot AI admin dashboard */
(function () {
	'use strict';

	var api = window.wp.apiFetch;
	var __ = window.wp.i18n.__;
	var el = document.getElementById('simbe-generate');
	var brief = document.getElementById('simbe-brief');
	var status = document.getElementById('simbe-status');
	var wrap = document.getElementById('simbe-progress-wrap');
	var bar = document.getElementById('simbe-progress-bar');
	var message = document.getElementById('simbe-progress-message');
	var pagesBox = document.getElementById('simbe-pages');
	var polling = null;
	var pollStarted = 0;
	var POLL_INTERVAL = 2000;
	var POLL_TIMEOUT = 900000;

	/* Build an element. Text is always assigned as text content, never markup. */
	function node(tag, attrs, children) {
		var elem = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (key) {
				if (key === 'class') {
					elem.className = attrs[key];
				} else if (key === 'text') {
					elem.textContent = attrs[key];
				} else if (attrs[key] !== null && attrs[key] !== undefined) {
					elem.setAttribute(key, attrs[key]);
				}
			});
		}
		(children || []).forEach(function (child) {
			if (child) {
				elem.appendChild(child);
			}
		});
		return elem;
	}

	function hint(text) {
		return node('p', { class: 'simbe-hint', text: text });
	}

	function setStatus(text, cls) {
		if (!status) { return; }
		status.textContent = text || '';
		status.className = 'simbe-status' + (cls ? ' ' + cls : '');
	}

	function showProgress(p, msg) {
		wrap.hidden = false;
		bar.style.width = p + '%';
		message.textContent = msg || '';
	}

	function loadPages() {
		api({ path: '/draftpilot-ai/v1/pages' })
			.then(function (data) {
				if (!data.pages || !data.pages.length) {
					pagesBox.textContent = '';
					pagesBox.appendChild(hint(__('No generated pages yet.', 'draftpilot-ai-site-editor')));
					return;
				}
				var list = node('ul', { class: 'simbe-page-list' });
				data.pages.forEach(function (page) {
					var statusLabel = page.status === 'publish' ? 'published' : page.status;
					var meta = node('span', { class: 'simbe-page-meta' }, [
						document.createTextNode(statusLabel),
						document.createTextNode(' · '),
						node('a', { href: page.view_url, target: '_blank', rel: 'noopener', text: __('view', 'draftpilot-ai-site-editor') }),
						document.createTextNode(' · '),
						node('a', { href: page.edit_url, text: __('edit with drag & drop', 'draftpilot-ai-site-editor') })
					]);
					list.appendChild(node('li', null, [
						node('a', { href: page.edit_url, text: page.title }),
						meta
					]));
				});
				pagesBox.textContent = '';
				pagesBox.appendChild(list);
			})
			.catch(function () {
				pagesBox.textContent = '';
				pagesBox.appendChild(hint(__('Could not load pages.', 'draftpilot-ai-site-editor')));
			});
	}

	function stopPolling() {
		if (polling) {
			clearInterval(polling);
			polling = null;
		}
	}

	function poll(jobId) {
		stopPolling();
		pollStarted = Date.now();
		polling = setInterval(function () {
			if (Date.now() - pollStarted > POLL_TIMEOUT) {
				stopPolling();
				el.disabled = false;
				setStatus(__('Generation timed out. Check the pages tab.', 'draftpilot-ai-site-editor'), 'error');
				return;
			}
			api({ path: '/draftpilot-ai/v1/job/' + encodeURIComponent(jobId) })
				.then(function (data) {
					var job = data.job || {};
					if (job.status === 'done') {
						stopPolling();
						showProgress(100, job.message);
						setStatus('', '');
						el.disabled = false;
						loadPages();
					} else if (job.status === 'error') {
						stopPolling();
						showProgress(100, job.message);
						setStatus(job.message, 'error');
						el.disabled = false;
					} else if (job.status === 'running' || job.status === 'queued') {
						showProgress(job.progress || 0, job.message);
					}
				})
				.catch(function () {
					stopPolling();
					el.disabled = false;
				});
		}, POLL_INTERVAL);
	}

	if (el && brief) {
		el.addEventListener('click', function () {
			var text = (brief.value || '').trim();
			if (!text) {
				brief.focus();
				return;
			}
			el.disabled = true;
			showProgress(2, __('Starting…', 'draftpilot-ai-site-editor'));
			setStatus('');

			api({
				path: '/draftpilot-ai/v1/generate-site',
				method: 'POST',
				data: { brief: text }
			})
				.then(function (data) {
					if (data.success && data.job_id) {
						poll(data.job_id);
					} else {
						setStatus((data && data.message) || __('Could not start.', 'draftpilot-ai-site-editor'), 'error');
						el.disabled = false;
					}
				})
				.catch(function (err) {
					var msg = (err && err.message) || __('Could not start generation.', 'draftpilot-ai-site-editor');
					setStatus(msg, 'error');
					el.disabled = false;
				});
		});
	}

	if (pagesBox) {
		loadPages();
	}

	var deletePagesBtn = document.getElementById('simbe-delete-pages');
	if (deletePagesBtn) {
		deletePagesBtn.addEventListener('click', function () {
			if (!window.confirm(__('Delete all generated pages permanently? This cannot be undone.', 'draftpilot-ai-site-editor'))) {
				return;
			}
			deletePagesBtn.disabled = true;
			api({
				path: '/draftpilot-ai/v1/pages/delete-all',
				method: 'POST'
			})
				.then(function (data) {
					if (data.success) {
						loadPages();
						setStatus((data && data.message) || __('Generated pages deleted.', 'draftpilot-ai-site-editor'), 'ok');
					} else {
						setStatus((data && data.message) || __('Could not delete pages.', 'draftpilot-ai-site-editor'), 'error');
					}
				})
				.catch(function () {
					setStatus(__('Could not delete pages.', 'draftpilot-ai-site-editor'), 'error');
				})
				.then(function () {
					deletePagesBtn.disabled = false;
				});
		});
	}

	document.addEventListener('click', function (e) {
		var btn = e.target && e.target.closest ? e.target.closest('.simbe-trash-page') : null;
		if (!btn) { return; }
		e.preventDefault();
		var id = btn.getAttribute('data-page-id');
		if (!id) { return; }
		if (!window.confirm(__('Move this page to trash?', 'draftpilot-ai-site-editor'))) {
			return;
		}
		btn.disabled = true;
		api({
			path: '/draftpilot-ai/v1/pages/trash',
			method: 'POST',
			data: { page_id: id }
		})
			.then(function (data) {
				if (data.success) {
					var row = btn.closest('.simbe-table-row');
					if (row && row.parentNode) {
						row.parentNode.removeChild(row);
					}
					if (!document.querySelectorAll('.simbe-table .simbe-table-row:not(.simbe-table-head)').length) {
						window.location.reload();
					}
				} else {
					window.alert((data && data.message) || __('Could not trash the page.', 'draftpilot-ai-site-editor'));
				}
			})
			.catch(function () {
				window.alert(__('Could not trash the page.', 'draftpilot-ai-site-editor'));
			})
			.then(function () {
				btn.disabled = false;
			});
	});

	/* ---- Nav menu tab ---- */

	var menuForm = document.getElementById('simbe-menu-form');
	var menuResult = document.getElementById('simbe-menu-result');
	var menuList = document.getElementById('simbe-menu-list');
	var menuBuild = document.getElementById('simbe-menu-build');

	function setMenuResult(text, cls, link) {
		if (!menuResult) { return; }
		menuResult.textContent = '';
		menuResult.className = 'simbe-status' + (cls ? ' ' + cls : '');
		if (text) {
			menuResult.appendChild(document.createTextNode(text));
		}
		if (link && link.url) {
			menuResult.appendChild(document.createTextNode(' '));
			menuResult.appendChild(node('a', { href: link.url, target: '_blank', rel: 'noopener', text: link.label }));
		}
	}

	function loadMenus() {
		if (!menuList) { return; }
		api({ path: '/draftpilot-ai/v1/nav-menu' })
			.then(function (data) {
				if (!data.menus || !data.menus.length) {
					menuList.textContent = '';
					menuList.appendChild(hint(__('No menus yet. Create one with the form.', 'draftpilot-ai-site-editor')));
					return;
				}
				var frag = document.createDocumentFragment();
				data.menus.forEach(function (menu) {
					var loc = menu.used_in && menu.used_in.length ? ' · ' + menu.used_in.join(', ') : '';
					var meta = node('div', { class: 'simbe-menu-item-meta' });
					meta.appendChild(document.createTextNode(menu.count + ' ' + __('items', 'draftpilot-ai-site-editor') + loc));
					var name = node('div', { class: 'simbe-menu-item-name' }, [
						node('a', { href: menu.edit_url, text: menu.name }),
						meta
					]);
					frag.appendChild(node('div', { class: 'simbe-menu-item' }, [
						name,
						node('a', { class: 'simbe-btn simbe-btn-small simbe-btn-secondary', href: menu.edit_url, text: __('Edit', 'draftpilot-ai-site-editor') })
					]));
				});
				menuList.textContent = '';
				menuList.appendChild(frag);
			})
			.catch(function () {
				menuList.textContent = '';
				menuList.appendChild(hint(__('Could not load menus.', 'draftpilot-ai-site-editor')));
			});
	}

	if (menuForm) {
		var checkTools = menuForm.querySelectorAll('a[data-simbe-check]');
		Array.prototype.forEach.call(checkTools, function (link) {
			link.addEventListener('click', function (e) {
				e.preventDefault();
				var group = link.getAttribute('data-simbe-check');
				var check = link.getAttribute('data-check') === '1';
				Array.prototype.forEach.call(
					menuForm.querySelectorAll('input[data-simbe-check="' + group + '"]'),
					function (box) {
						box.checked = check;
					}
				);
			});
		});

		menuForm.addEventListener('submit', function (e) {
			e.preventDefault();
			var checked = menuForm.querySelectorAll('input[type="checkbox"]:checked');
			var ids = Array.prototype.map.call(checked, function (c) { return parseInt(c.value, 10); });
			if (!ids.length) {
				setMenuResult(__('Select at least one page for the menu.', 'draftpilot-ai-site-editor'), 'error');
				return;
			}
			var nameInput = document.getElementById('simbe-menu-name');
			var locationInput = document.getElementById('simbe-menu-location');
			var name = ((nameInput && nameInput.value) || 'DraftPilot Site').trim();
			var location = locationInput ? locationInput.value : '';
			if (menuBuild) { menuBuild.disabled = true; }
			setMenuResult(__('Building menu…', 'draftpilot-ai-site-editor'));

			api({
				path: '/draftpilot-ai/v1/nav-menu',
				method: 'POST',
				data: { name: name, location: location, page_ids: ids }
			})
				.then(function (data) {
					if (data.success) {
						setMenuResult(__('Menu updated!', 'draftpilot-ai-site-editor'), 'ok', {
							url: data.edit_url,
							label: __('Edit menu', 'draftpilot-ai-site-editor')
						});
						loadMenus();
					} else {
						setMenuResult((data && data.message) || __('Could not update menu.', 'draftpilot-ai-site-editor'), 'error');
					}
				})
				.catch(function (err) {
					setMenuResult((err && err.message) || __('Could not update menu.', 'draftpilot-ai-site-editor'), 'error');
				})
				.then(function () {
					if (menuBuild) { menuBuild.disabled = false; }
				});
		});
	}

	loadMenus();
})();
