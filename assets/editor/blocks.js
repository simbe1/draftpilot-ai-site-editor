/**
 * DraftPilot AI designer blocks — editor registration (plain JS, no build step).
 * Field schemas mirror includes/class-simbe-registry.php designer_fields().
 */
(function () {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var registerBlockType = wp.blocks.registerBlockType;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var SelectControl = wp.components.SelectControl;
	var CheckboxControl = wp.components.CheckboxControl;
	var Button = wp.components.Button;
	var PanelBody = wp.components.PanelBody;
	var __ = wp.i18n.__;

	var BLOCKS = {
		'simbe/hero': {
			icon: 'format-image',
			title: __('Hero', 'draftpilot-ai-site-editor'),
			fields: [
				{ name: 'eyebrow', label: __('Eyebrow', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'title', label: __('Title', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'subtitle', label: __('Subtitle', 'draftpilot-ai-site-editor'), type: 'textarea' },
				{ name: 'primary_label', label: __('Button label', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'primary_url', label: __('Button URL', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'secondary_label', label: __('Secondary label', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'secondary_url', label: __('Secondary URL', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'align', label: __('Align', 'draftpilot-ai-site-editor'), type: 'select', options: [{ value: 'center', label: 'Center' }, { value: 'left', label: 'Left' }] },
				{ name: 'background', label: __('Background', 'draftpilot-ai-site-editor'), type: 'select', options: [{ value: 'light', label: 'Light' }, { value: 'accent', label: 'Accent' }, { value: 'dark', label: 'Dark' }] }
			]
		},
		'simbe/features': {
			icon: 'grid-view',
			title: __('Features', 'draftpilot-ai-site-editor'),
			fields: [
				{ name: 'title', label: __('Title', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'subtitle', label: __('Subtitle', 'draftpilot-ai-site-editor'), type: 'textarea' },
				{ name: 'columns', label: __('Features', 'draftpilot-ai-site-editor'), type: 'repeat', addLabel: __('Add feature', 'draftpilot-ai-site-editor'), fields: [
					{ name: 'icon', label: __('Icon (emoji or short label)', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'title', label: __('Title', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'text', label: __('Text', 'draftpilot-ai-site-editor'), type: 'textarea' }
				] }
			]
		},
		'simbe/pricing': {
			icon: 'money-alt',
			title: __('Pricing', 'draftpilot-ai-site-editor'),
			fields: [
				{ name: 'title', label: __('Title', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'subtitle', label: __('Subtitle', 'draftpilot-ai-site-editor'), type: 'textarea' },
				{ name: 'plans', label: __('Plans', 'draftpilot-ai-site-editor'), type: 'repeat', addLabel: __('Add plan', 'draftpilot-ai-site-editor'), fields: [
					{ name: 'name', label: __('Plan name', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'price', label: __('Price', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'period', label: __('Period', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'features', label: __('Features', 'draftpilot-ai-site-editor'), type: 'repeat', addLabel: __('Add feature', 'draftpilot-ai-site-editor'), itemLabel: 'Feature', fields: [
						{ name: 'item', label: __('Feature', 'draftpilot-ai-site-editor'), type: 'text' }
					] },
					{ name: 'cta', label: __('Button text', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'cta_url', label: __('Button URL', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'featured', label: __('Featured plan', 'draftpilot-ai-site-editor'), type: 'bool' }
				] }
			]
		},
		'simbe/testimonials': {
			icon: 'format-quote',
			title: __('Testimonials', 'draftpilot-ai-site-editor'),
			fields: [
				{ name: 'title', label: __('Title', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'items', label: __('Quotes', 'draftpilot-ai-site-editor'), type: 'repeat', addLabel: __('Add quote', 'draftpilot-ai-site-editor'), fields: [
					{ name: 'quote', label: __('Quote', 'draftpilot-ai-site-editor'), type: 'textarea' },
					{ name: 'name', label: __('Name', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'role', label: __('Role', 'draftpilot-ai-site-editor'), type: 'text' }
				] }
			]
		},
		'simbe/faq': {
			icon: 'editor-help',
			title: __('FAQ', 'draftpilot-ai-site-editor'),
			fields: [
				{ name: 'title', label: __('Title', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'items', label: __('Questions', 'draftpilot-ai-site-editor'), type: 'repeat', addLabel: __('Add question', 'draftpilot-ai-site-editor'), fields: [
					{ name: 'question', label: __('Question', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'answer', label: __('Answer', 'draftpilot-ai-site-editor'), type: 'textarea' }
				] }
			]
		},
		'simbe/cta': {
			icon: 'megaphone',
			title: __('Call to Action', 'draftpilot-ai-site-editor'),
			fields: [
				{ name: 'title', label: __('Title', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'text', label: __('Text', 'draftpilot-ai-site-editor'), type: 'textarea' },
				{ name: 'button_label', label: __('Button label', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'button_url', label: __('Button URL', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'background', label: __('Background', 'draftpilot-ai-site-editor'), type: 'select', options: [{ value: 'accent', label: 'Accent' }, { value: 'dark', label: 'Dark' }, { value: 'light', label: 'Light' }] }
			]
		},
		'simbe/stats': {
			icon: 'chart-bar',
			title: __('Stats', 'draftpilot-ai-site-editor'),
			fields: [
				{ name: 'title', label: __('Title', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'items', label: __('Stats', 'draftpilot-ai-site-editor'), type: 'repeat', addLabel: __('Add stat', 'draftpilot-ai-site-editor'), fields: [
					{ name: 'value', label: __('Value', 'draftpilot-ai-site-editor'), type: 'text' },
					{ name: 'label', label: __('Label', 'draftpilot-ai-site-editor'), type: 'text' }
				] }
			]
		},
		'simbe/contact': {
			icon: 'email',
			title: __('Contact', 'draftpilot-ai-site-editor'),
			fields: [
				{ name: 'title', label: __('Title', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'text', label: __('Text', 'draftpilot-ai-site-editor'), type: 'textarea' },
				{ name: 'email', label: __('Email', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'phone', label: __('Phone', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'address', label: __('Address', 'draftpilot-ai-site-editor'), type: 'text' },
				{ name: 'button_label', label: __('Button label', 'draftpilot-ai-site-editor'), type: 'text' }
			]
		}
	};

	function attributesFrom(fields) {
		var attrs = {};
		fields.forEach(function (field) {
			switch (field.type) {
				case 'bool':
					attrs[field.name] = { type: 'boolean', default: false };
					break;
				case 'repeat':
					attrs[field.name] = { type: 'array', default: [] };
					break;
				case 'select':
					attrs[field.name] = { type: 'string', default: field.options && field.options.length ? field.options[0].value : '' };
					break;
				default:
					attrs[field.name] = { type: 'string', default: '' };
			}
		});
		return attrs;
	}

	function Repeater(props) {
		var spec = props.spec;
		var items = props.value || [];
		var onChange = props.onChange;

		function updateItem(i, k, v) {
			var copy = items.slice();
			var obj = Object.assign({}, copy[i] || {});
			obj[k] = v;
			copy[i] = obj;
			onChange(copy);
		}

		function addItem() {
			onChange(items.concat([{}]));
		}

		function removeItem(i) {
			var copy = items.slice();
			copy.splice(i, 1);
			onChange(copy);
		}

		var rows = items.map(function (item, i) {
			var controls = (spec.fields || []).map(function (f) {
				return el(Field, {
					key: 'f' + i + '-' + f.name,
					field: f,
					value: (item && item[f.name] !== undefined) ? item[f.name] : undefined,
					onChange: function (v) { updateItem(i, f.name, v); }
				});
			});
			return el('div', { key: i, className: 'simbe-repeat-item' },
				controls,
				el(Button, { size: 'small', isDestructive: true, variant: 'tertiary', onClick: function () { removeItem(i); } }, __('Remove', 'draftpilot-ai-site-editor'))
			);
		});

		return el(Fragment, null, rows, el(Button, { size: 'small', variant: 'secondary', onClick: addItem }, spec.addLabel || __('Add item', 'draftpilot-ai-site-editor')));
	}

	function Field(props) {
		var field = props.field;
		var value = props.value;
		var onChange = props.onChange;
		var label = field.label || field.name;

		switch (field.type) {
			case 'textarea':
				return el(TextareaControl, { label: label, value: value || '', onChange: onChange, rows: 3 });
			case 'select':
				return el(SelectControl, { label: label, value: value || '', options: field.options || [], onChange: onChange });
			case 'bool':
				return el(CheckboxControl, { label: label, checked: !!value, onChange: onChange });
			case 'repeat':
				return el(Repeater, { spec: field, value: value, onChange: onChange });
			case 'text':
			default:
				return el(TextControl, { label: label, value: value || '', onChange: onChange });
		}
	}

	function Edit(props) {
		var attrs = props.attributes;
		var setAttributes = props.setAttributes;
		var blockProps = useBlockProps();
		var config = BLOCKS[props.name];

		function set(name, value) {
			var o = {};
			o[name] = value;
			setAttributes(o);
		}

		var controls = config.fields.map(function (f) {
			return el(Field, { key: f.name, field: f, value: attrs[f.name], onChange: function (v) { set(f.name, v); } });
		});

		var previewTitle = attrs.title || attrs.eyebrow || '';
		var previewText = attrs.subtitle || attrs.text || '';

		return el(Fragment, null,
			el(InspectorControls, null,
				el(PanelBody, { title: __('Content', 'draftpilot-ai-site-editor'), initialOpen: true }, controls)
			),
			el('div', Object.assign({}, blockProps, { className: (blockProps.className || '') + ' simbe-block-preview' }),
				el('div', { className: 'simbe-block-preview-label' }, config.title),
				el('div', { className: 'simbe-block-preview-title' }, previewTitle || __('(empty)', 'draftpilot-ai-site-editor')),
				previewText ? el('div', { className: 'simbe-block-preview-text' }, previewText) : null
			)
		);
	}

	Object.keys(BLOCKS).forEach(function (name) {
		registerBlockType(name, {
			apiVersion: 3,
			title: BLOCKS[name].title,
			category: 'simbe-ai',
			icon: BLOCKS[name].icon,
			keywords: ['draftpilot', 'ai'],
			attributes: attributesFrom(BLOCKS[name].fields),
			supports: {
				html: false,
				align: false,
				color: false
			},
			edit: Edit,
			save: function () { return null; }
		});
	});
})();
