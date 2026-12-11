/**
 * DraftPilot AI — "Add section" sidebar panel for the block editor.
 */
(function () {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useSelect = wp.data.useSelect;
	var registerPlugin = wp.plugins.registerPlugin;
	var PluginSidebar = wp.editor.PluginSidebar;
	var TextareaControl = wp.components.TextareaControl;
	var Button = wp.components.Button;
	var Notice = wp.components.Notice;
	var api = wp.apiFetch;
	var __ = wp.i18n.__;

	var cfg = window.draftPilotAiEditor || {};

	function Panel() {
		var post = useSelect(function (select) {
			return select('core/editor').getCurrentPost();
		}, []);

		var isDirty = useSelect(function (select) {
			return select('core/editor').isEditedPostDirty();
		}, []);

		var postId = post && post.id ? post.id : 0;
		var isPage = post && post.type ? post.type === 'page' : false;

		var promptState = useState('');
		var prompt = promptState[0], setPrompt = promptState[1];
		var busyState = useState(false);
		var busy = busyState[0], setBusy = busyState[1];
		var noticeState = useState(null);
		var notice = noticeState[0], setNotice = noticeState[1];

		if (!cfg.isConfigured) {
			return el(PluginSidebar, { name: 'draftpilot-ai', title: 'DraftPilot AI' },
				el(Notice, { status: 'warning', isDismissible: false },
					el('p', null,
						__('Connect an AI provider to use AI editing.', 'draftpilot-ai-site-editor'),
						' ',
						el('a', { href: cfg.settingsUrl }, __('Settings →', 'draftpilot-ai-site-editor'))
					)
				)
			);
		}

		if (!postId || !isPage) {
			return el(PluginSidebar, { name: 'draftpilot-ai', title: 'DraftPilot AI' },
				el(Notice, { status: 'info', isDismissible: false },
					el('p', null, __('Open a Page to add AI sections.', 'draftpilot-ai-site-editor'))
				)
			);
		}

		function run() {
			var text = (prompt || '').trim();
			if (!text || busy) { return; }
			if (isDirty) {
				setNotice({ type: 'warning', message: __('Save the page first. The editor would otherwise overwrite the new section on its next save.', 'draftpilot-ai-site-editor') });
				return;
			}
			setBusy(true);
			setNotice(null);

			api({
				path: '/draftpilot-ai/v1/add-section',
				method: 'POST',
				data: { page_id: postId, prompt: text }
			})
				.then(function (data) {
					setBusy(false);
					if (data.success) {
						setPrompt('');
						setNotice({ type: 'success', message: __('Section added. Reloading the editor…', 'draftpilot-ai-site-editor') });
						/* The new section only exists on the server; reload so the
						   editor and any autosave work from the updated content. */
						window.setTimeout(function () { window.location.reload(); }, 900);
					} else {
						setNotice({ type: 'error', message: data.message || __('Could not add section.', 'draftpilot-ai-site-editor') });
					}
				})
				.catch(function (err) {
					setBusy(false);
					setNotice({ type: 'error', message: (err && err.message) || __('Could not add section.', 'draftpilot-ai-site-editor') });
				});
		}

		return el(PluginSidebar,
			{ name: 'draftpilot-ai', title: 'DraftPilot AI' },
			el('div', { className: 'simbe-panel' },
				el('p', { className: 'simbe-panel-hint' },
					__('Describe a section and AI will add it to this page, e.g. "add an FAQ section" or "add a pricing section with 3 plans".', 'draftpilot-ai-site-editor')
				),
				isDirty ? el(Notice, { status: 'warning', isDismissible: false },
					el('p', null, __('Save the page before adding a section, so your unsaved changes and the new section cannot overwrite each other.', 'draftpilot-ai-site-editor'))
				) : null,
				el(TextareaControl, {
					label: __('What to add', 'draftpilot-ai-site-editor'),
					value: prompt,
					rows: 3,
					placeholder: __('Add a testimonials section…', 'draftpilot-ai-site-editor'),
					onChange: setPrompt,
					disabled: busy
				}),
				el(Button, {
					variant: 'primary',
					isBusy: busy,
					disabled: busy || isDirty || !(prompt || '').trim(),
					onClick: run
				}, busy ? __('Generating…', 'draftpilot-ai-site-editor') : __('Add section', 'draftpilot-ai-site-editor')),
				notice ? el(Notice, { status: notice.type, isDismissible: false }, el('p', null, notice.message)) : null
			)
		);
	}

	registerPlugin('draftpilot-ai', {
		icon: 'superhero',
		render: function () {
			return el(Panel, null);
		}
	});
})();
