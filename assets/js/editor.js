(function (wp) {
	const { __ } = wp.i18n;
	const { Fragment, useMemo, useState, useEffect } = wp.element;
	const { PluginSidebar, PluginSidebarMoreMenuItem } = wp.editPost;
	const { PanelBody, ToggleControl, SelectControl, TextControl, TextareaControl, Notice } = wp.components;
	const { registerPlugin } = wp.plugins;
	const { withSelect, withDispatch } = wp.data;
	const { createHigherOrderComponent } = wp.compose;
	const { addFilter } = wp.hooks;
	const apiFetch = wp.apiFetch;

	addFilter('blocks.registerBlockType', 'scem/add-attributes', function (settings) {
		settings.attributes = Object.assign({}, settings.attributes, {
			scemRuleEnabled: { type: 'boolean', default: false },
			scemRule: { type: 'object', default: {} },
		});
		return settings;
	});

	const Sidebar = withSelect(function (select) {
		const block = select('core/block-editor').getSelectedBlock();
		return { block: block };
	})(withDispatch(function (dispatch) {
		return {
			updateBlockAttrs: function (clientId, attrs) {
				dispatch('core/block-editor').updateBlockAttributes(clientId, attrs);
			}
		};
	})(function ({ block, updateBlockAttrs }) {
		const currentRule = block && block.attributes.scemRule ? block.attributes.scemRule : {};
		const [preview, setPreview] = useState('');
		const [state, setState] = useState('');

		const updateRule = function (nextRule) {
			if (!block) return;
			updateBlockAttrs(block.clientId, { scemRule: Object.assign({}, currentRule, nextRule) });
		};

		const sourceContent = useMemo(function () {
			if (!block) return '';
			if (block.attributes && typeof block.attributes.content === 'string') {
				return block.attributes.content;
			}
			return '<em>' + __('Preview content from selected block', 'smart-content-expiry-manager') + '</em>';
		}, [block]);

		useEffect(function () {
			if (!block || !block.attributes.scemRuleEnabled) {
				setPreview('');
				setState('');
				return;
			}

			apiFetch({
				url: SCEMEditor.restUrl,
				method: 'POST',
				headers: { 'X-WP-Nonce': SCEMEditor.nonce },
				data: { content: sourceContent, rule: currentRule }
			}).then(function (res) {
				setPreview(res.content || '');
				setState(res.state || '');
			});
		}, [block, sourceContent, JSON.stringify(currentRule)]);

		if (!block) {
			return wp.element.createElement(Notice, { status: 'info', isDismissible: false }, __('Select a block to configure expiry rules.', 'smart-content-expiry-manager'));
		}

		return wp.element.createElement(Fragment, {},
			wp.element.createElement(PanelBody, { title: __('Smart Expiry', 'smart-content-expiry-manager'), initialOpen: true },
				wp.element.createElement(ToggleControl, {
					label: __('Enable expiration for this block', 'smart-content-expiry-manager'),
					checked: !!block.attributes.scemRuleEnabled,
					onChange: function (value) {
						updateBlockAttrs(block.clientId, { scemRuleEnabled: value });
					}
				}),
				block.attributes.scemRuleEnabled && wp.element.createElement(Fragment, {},
					wp.element.createElement(TextControl, {
						label: __('Start (YYYY-MM-DD HH:MM)', 'smart-content-expiry-manager'),
						value: currentRule.start || '',
						onChange: function (value) { updateRule({ start: value }); }
					}),
					wp.element.createElement(TextControl, {
						label: __('End (YYYY-MM-DD HH:MM)', 'smart-content-expiry-manager'),
						value: currentRule.end || '',
						onChange: function (value) { updateRule({ end: value }); }
					}),
					wp.element.createElement(ToggleControl, {
						label: __('Show only between start and end', 'smart-content-expiry-manager'),
						checked: !!currentRule.showBetween,
						onChange: function (value) { updateRule({ showBetween: value }); }
					}),
					wp.element.createElement(SelectControl, {
						label: __('On expiry', 'smart-content-expiry-manager'),
						value: currentRule.action || 'hide',
						options: [
							{ label: __('Hide content', 'smart-content-expiry-manager'), value: 'hide' },
							{ label: __('Replace content', 'smart-content-expiry-manager'), value: 'replace' }
						],
						onChange: function (value) { updateRule({ action: value }); }
					}),
					(currentRule.action || 'hide') === 'replace' && wp.element.createElement(Fragment, {},
						wp.element.createElement(SelectControl, {
							label: __('Replacement type', 'smart-content-expiry-manager'),
							value: currentRule.replacementType || 'custom',
							options: [
								{ label: __('Custom content', 'smart-content-expiry-manager'), value: 'custom' },
								{ label: __('Saved block (reusable)', 'smart-content-expiry-manager'), value: 'block' },
								{ label: __('Template', 'smart-content-expiry-manager'), value: 'template' }
							],
							onChange: function (value) { updateRule({ replacementType: value }); }
						}),
						(currentRule.replacementType || 'custom') === 'custom' && wp.element.createElement(TextareaControl, {
							label: __('Replacement content', 'smart-content-expiry-manager'),
							value: currentRule.customReplacement || '',
							onChange: function (value) { updateRule({ customReplacement: value }); }
						}),
						(currentRule.replacementType === 'template' || currentRule.replacementType === 'block') && wp.element.createElement(TextControl, {
							label: __('Template/Block Post ID', 'smart-content-expiry-manager'),
							value: currentRule.templateId || '',
							onChange: function (value) { updateRule({ templateId: parseInt(value || '0', 10) }); }
						})
					),
					wp.element.createElement('p', {}, __('Site timezone: ', 'smart-content-expiry-manager') + SCEMEditor.timezone),
					state && wp.element.createElement(Notice, { status: 'info', isDismissible: false }, __('Live state: ', 'smart-content-expiry-manager') + state),
					preview && wp.element.createElement('div', { className: 'scem-preview', dangerouslySetInnerHTML: { __html: preview } })
				)
			)
		);
	}));

	registerPlugin('scem-sidebar', {
		render: function () {
			return wp.element.createElement(Fragment, {},
				wp.element.createElement(PluginSidebarMoreMenuItem, { target: 'scem-sidebar' }, __('Smart Expiry', 'smart-content-expiry-manager')),
				wp.element.createElement(PluginSidebar, { name: 'scem-sidebar', title: __('Smart Expiry', 'smart-content-expiry-manager') }, wp.element.createElement(Sidebar))
			);
		}
	});

	const withBadge = createHigherOrderComponent(function (BlockEdit) {
		return function (props) {
			return wp.element.createElement(Fragment, {},
				props.attributes.scemRuleEnabled && wp.element.createElement('div', { className: 'scem-editor-badge' }, __('Smart Expiry enabled', 'smart-content-expiry-manager')),
				wp.element.createElement(BlockEdit, props)
			);
		};
	}, 'withBadge');

	addFilter('editor.BlockEdit', 'scem/badge', withBadge);
})(window.wp);
